'use strict';
// Prueft die Mitternachts-Korrektur (minutenSeit) direkt im Kalender-JS.
// Aufruf: node tests/kalender-neu-minuten-test.js <bundle-js>
const fs = require('fs');
const src = fs.readFileSync(process.argv[2], 'utf8');

function extrahiere(name, args) {
  const re = new RegExp('function ' + name + '\\(' + args + '\\) \\{[^}]*\\}');
  const m = src.match(re);
  if (!m) throw new Error(name + ' nicht gefunden');
  return m[0];
}

const startTag = eval('(' + extrahiere('startTag', 'd') + ')');
const minuten = eval('(' + extrahiere('minuten', 'd') + ')');
const minutenSeit = eval('(' + extrahiere('minutenSeit', 'd, tagStart') + ')');

const tag = new Date(2027, 4, 7);          // Fr 7.5.2027 00:00
const folgetagMitternacht = new Date(2027, 4, 8, 0, 0);
const pruefe = (label, ist, soll) => {
  if (ist !== soll) throw new Error(label + ': ist ' + ist + ', soll ' + soll);
  console.log('OK', label, '=', ist);
};

pruefe('Mitternacht des Folgetags (war frueher 0!)', minutenSeit(folgetagMitternacht, tag), 1440);
pruefe('06:00 (Fortsetzungs-Chip vor Rasterbeginn)', minutenSeit(new Date(2027, 4, 7, 6, 0), tag), 360);
pruefe('22:00 (Nachtdienst-Beginn)', minutenSeit(new Date(2027, 4, 7, 22, 0), tag), 1320);
pruefe('17:00 (Helfer-491-Schicht)', minutenSeit(new Date(2027, 4, 7, 17, 0), tag), 1020);

// Klassifikation: Segment bis Mitternacht muss ein Block sein (gs = 7)
const gs = 7;
if (minutenSeit(folgetagMitternacht, tag) <= gs * 60) throw new Error('Segment bis Mitternacht faelschlich als Chip eingestuft');
console.log('OK Segment 00:00-24:00 wird als Block gerendert (nicht als Chip)');
