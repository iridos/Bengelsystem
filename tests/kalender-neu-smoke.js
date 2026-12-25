'use strict';
// Smoke-Test: fuehrt das Kalender-JS in node aus.
// jQuery wird durch eine minimale Stub-Implementierung ersetzt, die
// Event-Handler registriert und $.getJSON mit echten API-Daten bedient.
// Aufruf: node tests/kalender-neu-smoke.js <api-json> <bundle-js>
//         (Bundle baut tests/run-kalender-neu-tests.sh)
const fs = require('fs');

const API_DATA = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));

// synthetische Testfaelle: Nachtdienst ueber Mitternacht + Schicht, die um 24:00 endet
API_DATA.push({
  id: 900001, start_date: '2027-05-06 22:00:00', end_date: '2027-05-07 06:00:00',
  text: 'Nachtdienst Test [Halle](0/2)', Name: 'Testa\nTestb',
  Kontakt: 'Testa+0170\nTestb+0171', Info: 'Ueber Mitternacht',
  color: '#4d0000', textColor: 'white'
});
API_DATA.push({
  id: 900002, start_date: '2027-05-06 22:00:00', end_date: '2027-05-07 00:00:00',
  text: 'Bis-Mitternacht Test [Halle](2/2)', Name: 'Testc',
  Kontakt: 'Testc+0172', Info: '', color: '#005d00', textColor: 'white'
});

const handlers = {};
const cssAufrufe = [];
const anzahlTexte = [];

// Bereich eines API-Events: [Wo] am Titelende, nach Abtrennen von (Ist/Soll)
function bereichVon(text) {
  const t = String(text || '').replace(/\(\d+\s*\/\s*\d+\)\s*$/, '');
  const m = t.match(/\[([^\]]*)\]\s*$/);
  return m ? m[1].trim() : '';
}

// Whitelist der jQuery-Methoden, die der Kalender auf Stub-Objekten aufruft.
// Alles andere wirft - genau so findet der Smoke-Test Fehler wie
// getBoundingClientRect() auf einem jQuery-Objekt statt auf el[0].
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
      if (prop === 'css') {
        return (obj) => {
          if (obj && typeof obj === 'object' && obj.top !== undefined && obj.height !== undefined) {
            cssAufrufe.push(obj);
          }
          return proxy;
        };
      }
      if (prop === 'text') {
        return (arg) => {
          if (target._sel === '#kln-anzahl') anzahlTexte.push(String(arg));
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

eval(fs.readFileSync(process.argv[3], 'utf8'));

setTimeout(() => {
  const viewBtn = handlers['.kln-viewbtn'];
  if (!viewBtn) throw new Error('View-Button-Handler nicht registriert');
  for (const v of ['tag', 'prep', 'con', 'woche', 'monat', 'con']) {
    viewBtn.click.call({ getAttribute: () => v });
  }
  handlers['#kln-vorher'].click();
  handlers['#kln-weiter'].click();
  handlers['#kln-heute'].click();
  handlers['#kln-filter'].input.call({ value: 'Kasse' });
  handlers['#kln-farbe'].input.call({ value: 'Hilfe' });
  handlers['#kln-filter'].input.call({ value: '' });
  handlers['#kln-farbe'].input.call({ value: '' });
  const kopfKey = Object.keys(handlers).find(k => k.indexOf('kln-ganztag-kopf') !== -1);
  if (!kopfKey) throw new Error('Leisten-Kopf nicht registriert');
  handlers[kopfKey].click();  // Leiste zuklappen
  handlers[kopfKey].click();  // und wieder aufklappen
  const blockKey = Object.keys(handlers).find(k => k.indexOf('kln-block') !== -1);
  if (!blockKey || !handlers[blockKey].mouseenter || !handlers[blockKey].keydown) {
    throw new Error('Tooltip-/Tastatur-Handler fehlt an Blocks');
  }
  // Regression: Klick auf einen Block muss oeffnePopup fehlerfrei
  // durchlaufen (Positionierung ueber el[0].getBoundingClientRect)
  handlers[blockKey].click.call({}, { stopPropagation: function () {} });
  // Regression: Blockhoehen muessen in Pixel sein (Minuten * ZEILE_H / 60).
  // Vor dem Fix liefen Bloecke mit Minuten-als-Pixel weit uebers Raster
  // hinaus (816px = 24 h * 34 px ist das absolute Maximum).
  for (const c of cssAufrufe) {
    if (parseFloat(c.top) + parseFloat(c.height) > 816.5) {
      throw new Error('Block laeuft uebers Raster: top=' + c.top + ' height=' + c.height);
    }
  }
  // Filter-Verhalten: zurueck zur Con-Ansicht (gefuelltes Fenster), dann
  // Bereichs- und Luecken-Filter bedienen und den Zaehler pruefen
  viewBtn.click.call({ getAttribute: () => 'con' });
  const letzterAnzahl = () => anzahlTexte[anzahlTexte.length - 1];
  const basisM = /^(\d+) Schichten$/.exec(letzterAnzahl());
  if (!basisM) throw new Error('Basis-Zaehler unerwartet: "' + letzterAnzahl() + '"');
  const gesamt = parseInt(basisM[1], 10);
  handlers['#kln-bereichsfilter'].change.call({ value: '__kein-treffer__' });
  if (letzterAnzahl() !== '0 Schichten') {
    throw new Error('Bereichsfilter ohne Treffer liefert nicht 0: ' + letzterAnzahl());
  }
  handlers['#kln-bereichsfilter'].change.call({ value: '' });
  if (letzterAnzahl() !== basisM[0]) throw new Error('Bereichs-Reset fehlgeschlagen: ' + letzterAnzahl());
  if (gesamt > 0) {
    handlers['#kln-luecken'].change.call({ checked: true });
    const luecke = parseInt(letzterAnzahl(), 10);
    if (!(luecke < gesamt)) throw new Error('Luecken-Filter reduziert nicht: ' + letzterAnzahl());
    handlers['#kln-luecken'].change.call({ checked: false });
    if (letzterAnzahl() !== basisM[0]) throw new Error('Luecken-Reset fehlgeschlagen: ' + letzterAnzahl());
  }
  const zaehler = {};
  for (const r of API_DATA) {
    const w = bereichVon(r.text);
    if (w) zaehler[w] = (zaehler[w] || 0) + 1;
  }
  const haeufigster = Object.keys(zaehler).sort((a, b) => zaehler[b] - zaehler[a])[0];
  if (haeufigster && gesamt > 0) {
    handlers['#kln-bereichsfilter'].change.call({ value: haeufigster });
    const rest = parseInt(letzterAnzahl(), 10);
    if (!(rest < gesamt)) {
      throw new Error('Bereichsfilter "' + haeufigster + '" reduziert nicht: ' + letzterAnzahl());
    }
    handlers['#kln-bereichsfilter'].change.call({ value: '' });
    if (letzterAnzahl() !== basisM[0]) throw new Error('Bereichs-Reset (2) fehlgeschlagen: ' + letzterAnzahl());
  }
  console.log('Blockhoehen geprueft (' + cssAufrufe.length + ' Bloecke, keine ueberschreitet das Raster)');
  console.log('SMOKE OK -', API_DATA.length, 'Events, alle Ansichten, Filter und Popup ohne Fehler');
}, 50);
