'use strict';
// Anchor-Test: prueft das Verhalten der Ansichts-Buttons.
//  - "2-Tage" muss an der aktuellen Position bleiben (nicht zum Con-Beginn
//    zurueckspringen), auch nachdem man woandershin geblaettert hat.
//  - "Con" springt zum Con-Beginn (wie "Heute" zu heute).
// Die Erwartungen werden aus dem gerenderten KLN-Bootstrap abgeleitet
// (confStart/confTage kommen aus der Konfiguration) -- der Test bricht also
// nicht, wenn die Con auf ein anderes Datum rutscht.
// Aufruf: node tests/kalender-neu-anchor-test.js <api-json> <bundle-js>
const fs = require('fs');

const API_DATA = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
const bundle = fs.readFileSync(process.argv[3], 'utf8');

// KLN-Bootstrap ist ein JS-Objekt-Literal (kein JSON) -- Werte per Regex
// aus dem gerenderten Block lesen.
const confStartM = bundle.match(/confStart:\s*"([^"]+)"/);
const confTageM = bundle.match(/confTage:\s*(\d+)/);
if (!confStartM || !confTageM) throw new Error('KLN-Bootstrap nicht im Bundle gefunden');
const KLN = { confStart: confStartM[1], confTage: parseInt(confTageM[1], 10) };

const anfang = new Date(KLN.confStart + 'T00:00:00');
const p2 = (n) => String(n).padStart(2, '0');
const tagPlus = (n) => { const d = new Date(anfang); d.setDate(d.getDate() + n); return d; };
// Bereichs-Label eines Zeitraums beginnt mit "TT. – TT." (siehe bereichsLabel())
const bereichRegex = (a, b) =>
  new RegExp('^' + p2(a.getDate()) + '\\. \\u2013 ' + p2(b.getDate()) + '\\.');

const handlers = {};
const bereichTexte = [];

const jqMethoden = ['attr', 'css', 'on', 'text', 'append', 'empty', 'prop', 'toggleClass',
  'removeClass', 'addClass', 'filter', 'closest', 'outerWidth', 'outerHeight'];

function makeDomKnoten() {
  return {
    getBoundingClientRect: function () {
      return { left: 100, top: 150, right: 220, bottom: 210, width: 120, height: 60 };
    },
    focus: function () {}
  };
}

function makeEl(sel) {
  const t = function () { return proxy; };
  t._sel = sel;
  let proxy;
  proxy = new Proxy(t, {
    apply() { return proxy; },
    get(target, prop) {
      if (prop === '_sel') return target._sel;
      if (typeof prop === 'symbol') return () => proxy;
      if (prop === '0') return makeDomKnoten();
      if (prop === 'on') {
        return (ev, cb) => {
          handlers[target._sel] = handlers[target._sel] || {};
          handlers[target._sel][ev] = cb;
          return proxy;
        };
      }
      if (prop === 'text') {
        return (arg) => {
          if (target._sel === '#kln-bereich') bereichTexte.push(String(arg));
          return proxy;
        };
      }
      if (jqMethoden.indexOf(prop) === -1) {
        throw new Error('Keine jQuery-Methode: ' + String(prop) + ' (an "' + target._sel + '")');
      }
      if (prop === 'outerWidth') return () => 220;
      if (prop === 'outerHeight') return () => 140;
      return () => proxy;
    }
  });
  return proxy;
}

const $ = new Proxy(function () {}, {
  apply(t, thisArg, args) {
    if (typeof args[0] === 'function') { args[0](); return undefined; }
    return makeEl(String(args[0]));
  },
  get(t, prop) {
    if (prop === 'getJSON') {
      return () => {
        const p = {};
        p.done = (cb) => { process.nextTick(() => cb(API_DATA)); return p; };
        p.fail = () => p;
        return p;
      };
    }
    return makeEl('$.' + String(prop));
  }
});

global.$ = $;
global.document = {};
global.window = { innerWidth: 1280, innerHeight: 900 };

eval(bundle);

setTimeout(() => {
  const viewBtn = handlers['.kln-viewbtn'];
  if (!viewBtn) throw new Error('View-Button-Handler nicht registriert');
  const klick = (v) => viewBtn.click.call({ getAttribute: () => v });
  const letztesLabel = () => bereichTexte[bereichTexte.length - 1];
  const pruefe = (was, re) => {
    if (!re.test(letztesLabel())) {
      throw new Error(was + ': Label "' + letztesLabel() + '" passt nicht zu ' + re);
    }
  };

  // Start: Con-Ansicht, Anker = Con-Beginn
  klick('tag');                                   // Tag-Ansicht am Con-Beginn
  pruefe('Tag am Con-Beginn', new RegExp(p2(anfang.getDate()) + '\\.'));
  handlers['#kln-weiter'].click();                // +1 Tag
  handlers['#kln-weiter'].click();                // +2 Tage
  handlers['#kln-weiter'].click();                // +3 Tage
  pruefe('Nach 3x Weiter', new RegExp(p2(tagPlus(3).getDate()) + '\\.'));
  klick('prep');                                  // 2-Tage: MUSS hier bleiben
  pruefe('2-Tage bleibt an Position', bereichRegex(tagPlus(3), tagPlus(4)));
  klick('con');                                   // Con: Sprung zum Con-Beginn
  pruefe('Con springt zum Con-Beginn', bereichRegex(anfang, tagPlus(KLN.confTage - 1)));
  klick('prep');                                  // 2-Tage ab Con-Beginn
  pruefe('2-Tage ab Con-Beginn', bereichRegex(anfang, tagPlus(1)));
  console.log('ANCHOR OK -', JSON.stringify(bereichTexte));
}, 50);
