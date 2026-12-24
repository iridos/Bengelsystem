<?php
// kalender-neu.php -- selbstgeschriebener Kalender (ersetzt den dhtmlx-Scheduler)
//
// Datenquellen (JSON, unveraendert):
//   standard:  data/api-full.php    -- alle Schichten aller Helfer (wie Kalender-all.php)
//   ?eigene=1: data/api-helfer.php  -- nur die eigenen Schichten
//
// Ansichten: Tag, 2-Tage (Fenster ab aktueller Position), Con (Con-Zeitraum,
//            Sprung zum Con-Beginn), Woche, Monat. Keine externen Bibliotheken
//            ausser jQuery.
//
// Nachtdienste: Ende wird korrekt angezeigt (Mitternacht = "24:00"),
// Anteile nach Mitternacht erscheinen als Fortsetzungs-Chip oben in der
// Spalte des Folgetags.
// Mehrtagesdienste (>= 24 h, z.B. Bereitschaften) erscheinen als Balken in
// einer Ganztägig-Leiste ueber dem Raster -- nur so bleiben die Tagespalten
// bei ~50 Schichten/Tag lesbar. Klick auf den Leisten-Titel klappt die
// Leiste zu/auf; zugeklappt sind die Mehrtagesdienste ausgeblendet (sie
// werden nicht ins Raster gemischt).

require_once 'konfiguration.php';
SESSION_START();
require 'SQL.php';
$db_link = ConnectDB();
require '_login.php';
require '_zeitbereich.php';

$eigene = isset($_GET['eigene']) && $_GET['eigene'] == '1';
$kalender_api = $eigene ? 'data/api-helfer.php' : 'data/api-full.php';
$zurueck_link = $eigene ? 'index.php' : 'Admin.php';
?>
<!DOCTYPE html>
<html lang="de">
<head>
<title>Kalender</title>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script src="<?php echo JQUERY; ?>" type="text/javascript"></script>
<style>
:root{
  --kln-zeile:34px;   /* Pixel pro Stunde (muss zu ZEILE_H im JS passen) */
  --kln-border:#e2e2e2;
  --kln-muted:#6b7280;
  --kln-akzent:#1a5fb4;
}
*{box-sizing:border-box}
html,body{margin:0;padding:0;height:100%}
body{display:flex;flex-direction:column;font:14px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#1f2430;background:#fff}
button{font:inherit;cursor:pointer}
.kln-kopfzeile{display:flex;align-items:center;gap:10px;padding:6px 10px;border-bottom:1px solid var(--kln-border)}
.kln-kopfzeile b{font-size:15px}
.kln-btn{border:1px solid #c9cfd6;background:#fff;border-radius:6px;padding:3px 10px}
.kln-btn:hover{background:#f0f4f8}
.kln-btn.aktiv{background:var(--kln-akzent);border-color:var(--kln-akzent);color:#fff}
.kln-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:6px 10px;padding:8px 10px;border-bottom:1px solid var(--kln-border);background:#fafbfc}
.kln-bereich{font-weight:600;min-width:200px;text-align:center}
.kln-input{border:1px solid #c9cfd6;border-radius:6px;padding:3px 8px;width:170px}
.kln-legende{display:inline-flex;align-items:center;gap:4px;color:var(--kln-muted);font-size:12px}
.kln-dot{display:inline-block;width:10px;height:10px;border-radius:50%;margin-left:8px}
.kln-anzahl{color:var(--kln-muted);font-size:12px;margin-left:auto}
.kln-main{flex:1;overflow:auto;position:relative}
.kln-hinweis{padding:30px;color:var(--kln-muted)}

/* Kopfzeile des Rasters (Wochentage) */
.kln-header{display:flex;position:sticky;top:0;z-index:5;background:#fff;border-bottom:1px solid var(--kln-border)}
.kln-gutterkopf{flex:none;width:52px;border-right:1px solid var(--kln-border)}
.kln-tagkopf{flex:1;min-width:118px;padding:4px 6px;text-align:center;border-right:1px solid var(--kln-border);cursor:pointer}
.kln-tagkopf:last-child{border-right:none}
.kln-tagkopf:hover{background:#f6f8fa}
.kln-tagkopf.kln-statisch{cursor:default}
.kln-tagkopf.kln-statisch:hover{background:none}
.kln-tagkopf.heute .kln-tagkopf-name{color:var(--kln-akzent)}
.kln-tagkopf-name{font-weight:600}
.kln-tagkopf-datum{font-size:12px;color:var(--kln-muted)}

/* Tages-/Wochenraster */
.kln-grid{display:flex}
.kln-gutter{flex:none;width:52px;position:relative;border-right:1px solid var(--kln-border)}
.kln-stunde{position:absolute;right:6px;font-size:11px;color:var(--kln-muted);transform:translateY(-50%)}
.kln-tag{flex:1;min-width:118px;position:relative;border-right:1px solid var(--kln-border);
  background:repeating-linear-gradient(to bottom,var(--kln-border) 0,var(--kln-border) 1px,transparent 1px,var(--kln-zeile))}
.kln-tag:last-child{border-right:none}
.kln-block{position:absolute;border-radius:5px;padding:1px 5px;font-size:12px;line-height:1.3;overflow:hidden;cursor:pointer;box-shadow:0 1px 2px rgba(0,0,0,.25);z-index:2}
.kln-block:hover{filter:brightness(1.12);z-index:3}
.kln-block-zeit{font-size:11px;opacity:.9;white-space:nowrap;padding-right:32px}
.kln-block-titel{font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.kln-block-count{position:absolute;top:1px;right:4px;font-size:11px;opacity:.9}
.kln-block-namen{font-size:11px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;opacity:.95}
.kln-kurz .kln-block-titel,.kln-kurz .kln-block-namen{display:none}
.kln-chip{position:absolute;left:2px;right:2px;background:#fff;border:1px dashed #999;border-radius:4px;padding:0 5px;font-size:11px;line-height:1.6;cursor:pointer;z-index:4;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.kln-chip:hover{background:#f6f8fa}
.kln-chip-zeit{font-weight:600;margin-right:5px}
.kln-dim{opacity:.15}

/* Ganztägig-Leiste für Mehrtagesdienste (>= 24 h) */
.kln-ganztag{border-bottom:1px solid var(--kln-border);background:#fafbfc}
.kln-ganztag-zeile{display:flex}
.kln-ganztag-kopf{display:flex;align-items:center;gap:6px;padding:2px 8px;font-size:12px;color:var(--kln-muted);cursor:pointer;user-select:none}
.kln-ganztag-kopf:hover{color:var(--kln-akzent)}
.kln-ganztag-pfeil{display:inline-block;width:12px}
.kln-ganztag-gutter{flex:none;width:52px;border-right:1px solid var(--kln-border)}
.kln-ganztag-flaeche{flex:1;position:relative;min-width:0}

/* Chip-Zone: Nachtdienst-Fortsetzungen ueber dem Raster */
.kln-chipzone{display:flex;border-bottom:1px solid var(--kln-border);background:#fafbfc}
.kln-chipzone-spalte{flex:1;min-width:118px;position:relative;border-right:1px solid var(--kln-border)}
.kln-chipzone-spalte:last-child{border-right:none}
.kln-ganztag-bar{position:absolute;border-radius:4px;padding:0 5px;font-size:11px;line-height:1.6;cursor:pointer;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;box-shadow:0 1px 2px rgba(0,0,0,.25)}
.kln-ganztag-bar:hover{filter:brightness(1.12)}
.kln-ganztag-count{float:right;opacity:.9;margin-left:4px}

/* Monatsansicht */
.kln-monat{display:grid;grid-template-columns:repeat(7,1fr)}
.kln-mzelle{min-height:96px;border-right:1px solid var(--kln-border);border-bottom:1px solid var(--kln-border);padding:2px}
.kln-mzelle.andere{background:#fafbfc}
.kln-mzelle.andere .kln-mzahl{color:#bbb}
.kln-mzelle.heute{outline:2px solid var(--kln-akzent);outline-offset:-2px}
.kln-mzahl{font-size:12px;color:var(--kln-muted);text-align:right;cursor:pointer;padding:0 2px}
.kln-mzahl:hover{color:var(--kln-akzent)}
.kln-mchip{border-radius:4px;padding:0 4px;font-size:11px;line-height:1.5;margin:1px 0;cursor:pointer;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.kln-mchip:hover{filter:brightness(1.1)}
.kln-mchip-laeuft{border:1px dashed}
.kln-mehr{font-size:11px;color:var(--kln-muted);cursor:pointer;padding-left:4px}
.kln-mehr:hover{color:var(--kln-akzent)}

/* Detail-Popup */
.kln-popup{position:fixed;z-index:50;max-width:360px;max-height:80vh;overflow:auto;background:#fff;border:1px solid #c9cfd6;border-radius:8px;box-shadow:0 10px 28px rgba(0,0,0,.2);padding:10px 12px}
.kln-popup h3{margin:0 26px 6px 0;font-size:15px}
.kln-popup-x{position:absolute;top:4px;right:6px;border:none;background:none;font-size:16px;color:var(--kln-muted)}
.kln-popup-zeile{margin:4px 0}
.kln-popup-label{font-weight:600;margin-right:4px}
.kln-popup-wert{white-space:pre-line}

/* Hover-Tooltip (fuer schmale Blöcke, z.B. Con-Ansicht) */
.kln-tooltip{position:fixed;z-index:60;max-width:320px;background:#222a33;color:#fff;border-radius:6px;padding:6px 9px;font-size:12px;line-height:1.4;pointer-events:none;box-shadow:0 4px 14px rgba(0,0,0,.3)}
.kln-tooltip-titel{font-weight:600}
.kln-tooltip-namen{color:#c3cbd4;margin-top:2px}
</style>
</head>
<body>

<div class="kln-kopfzeile">
  <button type="button" name="BackHelferdaten" onclick="window.location.href='<?php echo $zurueck_link; ?>';"><b>&larrhk;</b></button>
  <b>Kalender<?php echo $eigene ? ' &ndash; eigene Schichten' : ''; ?></b>
</div>

<div class="kln-toolbar">
  <button type="button" id="kln-heute" class="kln-btn">Heute</button>
  <button type="button" id="kln-vorher" class="kln-btn" title="Zur&uuml;ck">&larr;</button>
  <button type="button" id="kln-weiter" class="kln-btn" title="Weiter">&rarr;</button>
  <span id="kln-bereich" class="kln-bereich"></span>
  <span class="kln-ansichten">
    <button type="button" class="kln-btn kln-viewbtn" data-view="tag">Tag</button>
    <button type="button" class="kln-btn kln-viewbtn" data-view="prep">2-Tage</button>
    <button type="button" class="kln-btn kln-viewbtn" data-view="con">Con</button>
    <button type="button" class="kln-btn kln-viewbtn" data-view="woche">Woche</button>
    <button type="button" class="kln-btn kln-viewbtn" data-view="monat">Monat</button>
  </span>
  <input type="text" id="kln-filter" class="kln-input" placeholder="Filtern (Titel/Name)">
  <input type="text" id="kln-farbe" class="kln-input" placeholder="Einf&auml;rben">
  <span class="kln-legende">
    <span class="kln-dot" style="background:#005d00"></span> voll
    <span class="kln-dot" style="background:#dd9000"></span> teilweise
    <span class="kln-dot" style="background:#4d0000"></span> unbesetzt
  </span>
  <span id="kln-anzahl" class="kln-anzahl"></span>
</div>

<div id="kln-main" class="kln-main"></div>
<div id="kln-popup" class="kln-popup" hidden></div>
<div id="kln-tooltip" class="kln-tooltip" hidden></div>

<script>
var KLN = {
  api: <?php echo json_encode($kalender_api); ?>,
  confStart: <?php echo json_encode($start_date->format('Y-m-d')); ?>,
  confTage: <?php echo (int)TAGE_DAUER; ?>
};
</script>
<script>
'use strict';
$(function () {

  // ---- Konfiguration -------------------------------------------------------
  var ZEILE_H = 34;        // Pixel pro Stunde (muss zu --kln-zeile im CSS passen)
  var RASTER_START = 7;    // erste Stunde; wird abgesenkt, wenn Schichten frueher beginnen
  var RASTER_ENDE = 24;    // letzte Stunde

  var VIEWS = {
    tag:   { tage: 1 },
    prep:  { tage: 2 },              // 2-Tage-Fenster ab Anker
    con:   { tage: KLN.confTage },   // Con-Dauer aus TAGE_DAUER
    woche: { tage: 7 }
  };

  var state = {
    view: 'con',                          // Start wie im alten Kalender: Con-Ansicht
    anchor: parseDatum(KLN.confStart),    // Con-Beginn
    monat: null,                          // erster des Monats (Monatsansicht)
    filter: '',
    farbe: '',
    streifenOffen: true,
    events: [],
    geladen: false,
    fehler: null
  };

  // ---- Hilfsfunktionen -----------------------------------------------------
  function parseDatum(s) { return new Date(String(s).replace(' ', 'T')); }

  function startTag(d) { var x = new Date(d); x.setHours(0, 0, 0, 0); return x; }

  function addTage(d, n) { var x = new Date(d); x.setDate(x.getDate() + n); return x; }

  function ersterDesMonats(d) { return new Date(d.getFullYear(), d.getMonth(), 1); }

  function minuten(d) { return d.getHours() * 60 + d.getMinutes(); }

  // Minuten seit Beginn des angezeigten Tages; Mitternacht des Folgetags = 1440.
  // (minuten() allein liest 00:00 als 0 und wuerde Segmente, die bis
  // Mitternacht gehen, faelschlich als "vor Rasterbeginn" einordnen)
  function minutenSeit(d, tagStart) {
    var tage = Math.round((startTag(d) - tagStart) / 86400000);
    return tage * 1440 + minuten(d);
  }

  function pad2(n) { return (n < 10 ? '0' : '') + n; }

  function uhr(d) { return pad2(d.getHours()) + ':' + pad2(d.getMinutes()); }

  // Mitternacht als Ende = "24:00" (Fix fuer den alten Nacht-Dienst-Bug)
  function uhrEnde(d) {
    return (d.getHours() === 0 && d.getMinutes() === 0 && d.getSeconds() === 0) ? '24:00' : uhr(d);
  }

  function datumDE(d) { return pad2(d.getDate()) + '.' + pad2(d.getMonth() + 1) + '.' + d.getFullYear(); }

  function datumSchluessel(d) { return d.getFullYear() + '-' + d.getMonth() + '-' + d.getDate(); }

  function wochentag(d, lang) {
    return new Intl.DateTimeFormat('de-DE', { weekday: lang ? 'long' : 'short' }).format(d);
  }

  function monatName(d) { return new Intl.DateTimeFormat('de-DE', { month: 'long' }).format(d); }

  // Ende vor Mitternacht-Abbruch: Schicht, die um 00:00 endet, beruehrt den
  // Folgetag nicht (sonst wuerde ein 0-Minuten-Segment entstehen).
  function effEnde(ev) { return ev.endMitternacht ? new Date(ev.end.getTime() - 1) : ev.end; }

  // ---- Events vorbereiten --------------------------------------------------
  function gueltigeFarbe(c) {
    if (typeof c !== 'string') return null;
    // Hexfarben und CSS-Farbnamen (nur Buchstaben) - alles andere wird
    // abgelehnt, damit nichts Steuerzeichen-haltiges in style= landet.
    // Die API schickt selbst nur #005d00/#dd9000/#4d0000 und white/black;
    // der Regex ist bewusst grosszuegig, damit neue legitime Werte durchgehen.
    return (/^#[0-9a-fA-F]{3,8}$/.test(c) || /^[a-zA-Z]+$/.test(c)) ? c : null;
  }

  function eventVerarbeiten(r) {
    var start = parseDatum(r.start_date);
    var end = parseDatum(r.end_date);
    if (isNaN(start) || isNaN(end) || end <= start) return null;
    var titel = r.text || '';
    var ist = null, soll = null;
    var m = titel.match(/\((\d+)\s*\/\s*(\d+)\)\s*$/);
    if (m) { ist = +m[1]; soll = +m[2]; titel = titel.slice(0, m.index).trim(); }
    // Fallback neutralgrau statt "unbesetzt"-Rot: ein gefilterter oder
    // ungueltiger Farbwert soll keine falsche Besetzungsaussage treffen
    var farbe = gueltigeFarbe(r.color) || '#6b7280';
    var textFarbe = gueltigeFarbe(r.textColor) || '#ffffff';
    return {
      id: r.id,
      start: start,
      end: end,
      endMitternacht: (end.getHours() === 0 && end.getMinutes() === 0 && end.getSeconds() === 0),
      titel: titel,
      ist: ist,
      soll: soll,
      namen: (r.Name || '').split('\n').filter(function (x) { return x !== ''; }),
      kontakt: (r.Kontakt || '').split('\n').filter(function (x) { return x !== ''; }),
      info: r.Info || '',
      farbe: farbe,
      textFarbe: textFarbe,
      farbeOriginal: farbe,
      textFarbeOriginal: textFarbe
    };
  }

  // ---- Filtern und Einfärben ----------------------------------------------
  function sichtbarFilter(ev) {
    if (!state.filter) return true;
    var f = state.filter.toLowerCase();
    return ev.titel.toLowerCase().indexOf(f) !== -1 ||
           ev.namen.join('\n').toLowerCase().indexOf(f) !== -1;
  }

  function wendeFarbfilter() {
    var f = state.farbe.toLowerCase();
    for (var i = 0; i < state.events.length; i++) {
      var ev = state.events[i];
      ev.farbe = ev.farbeOriginal;
      ev.textFarbe = ev.textFarbeOriginal;
      if (f.length > 1 && ev.titel.toLowerCase().indexOf(f) !== -1) {
        ev.farbe = '#1a5fb4';
        ev.textFarbe = '#ffffff';
      } else if (f.length > 2 && ev.namen.join('\n').toLowerCase().indexOf(f) !== -1) {
        ev.farbe = '#7cb3e8';
        ev.textFarbe = '#1f2430';
      }
    }
  }

  // ---- Bereich / Daten -----------------------------------------------------
  function ereignisseImBereich(start, ende) {
    var liste = [];
    for (var i = 0; i < state.events.length; i++) {
      var ev = state.events[i];
      if (ev.start < ende && effEnde(ev) > start) liste.push(ev);
    }
    return liste;
  }

  // ---- Raster (Tag / 2-Tage / Con / Woche) ------------------------------
  function rendereRaster(bereich) {
    var start = bereich.start, tage = bereich.tage;
    var ende = addTage(start, tage);
    var evs = ereignisseImBereich(start, ende);

    // Mehrtagesdienste (>= 24 h) in die Ganztägig-Leiste; zugeklappt werden
    // sie gar nicht gezeigt ("oben oder gar nicht"), nicht ins Raster mischen
    var alleMehr = [], rasterEvs = [];
    for (var i = 0; i < evs.length; i++) {
      if ((evs[i].end - evs[i].start) >= 24 * 3600000) alleMehr.push(evs[i]);
      else rasterEvs.push(evs[i]);
    }
    var streifen = alleMehr.length ? baueGanztagStreifen(alleMehr, start, tage) : null;

    var gs = RASTER_START;
    for (var i = 0; i < rasterEvs.length; i++) {
      if (rasterEvs[i].start >= start && rasterEvs[i].start.getHours() < gs) gs = rasterEvs[i].start.getHours();
    }
    var gesamtMin = (RASTER_ENDE - gs) * 60;
    var hoehe = (RASTER_ENDE - gs) * ZEILE_H;

    // Segmente je Tag vorab berechnen: die Chip-Zone braucht die hoechste
    // Chip-Anzahl ueber alle Tage, damit alle Spalten gleich hoch sind
    var tagesSegmente = [];
    var maxChips = 0;
    for (var sg2 = 0; sg2 < tage; sg2++) {
      var segs = segmentiereTag(addTage(start, sg2), rasterEvs, gs);
      if (segs.chipSegs.length > maxChips) maxChips = segs.chipSegs.length;
      tagesSegmente.push(segs);
    }

    var heute = datumSchluessel(new Date());
    var kopf = $('<div class="kln-header">');
    kopf.append($('<div class="kln-gutterkopf">'));
    for (var t = 0; t < tage; t++) {
      (function (d) {
        kopf.append(
          $('<div class="kln-tagkopf' + (datumSchluessel(d) === heute ? ' heute' : '') + '">')
            .append($('<div class="kln-tagkopf-name">').text(wochentag(d, true)))
            .append($('<div class="kln-tagkopf-datum">').text(datumDE(d)))
            .on('click', function () { state.view = 'tag'; state.anchor = startTag(d); render(); })
        );
      })(addTage(start, t));
    }

    // Chip-Zone: eigene Zeile ueber dem Raster fuer die Nachtdienst-
    // Fortsetzungen, damit sie keine Morgenblöcke verdecken
    var chipZone = null;
    if (maxChips > 0) {
      chipZone = $('<div class="kln-chipzone">');
      chipZone.append($('<div class="kln-gutter">').css('height', (maxChips * 22 + 4) + 'px'));
      for (var cz = 0; cz < tage; cz++) {
        var zoneSpalte = $('<div class="kln-chipzone-spalte">').css('height', (maxChips * 22 + 4) + 'px');
        for (var c = 0; c < tagesSegmente[cz].chipSegs.length; c++) {
          zoneSpalte.append(baueChip(tagesSegmente[cz].chipSegs[c].ev, c));
        }
        chipZone.append(zoneSpalte);
      }
    }

    var raster = $('<div class="kln-grid">');
    var gutter = $('<div class="kln-gutter">').css('height', hoehe + 'px');
    for (var h = gs; h < RASTER_ENDE; h++) {
      gutter.append($('<div class="kln-stunde">').css('top', ((h - gs) * ZEILE_H) + 'px').text(h + ':00'));
    }
    raster.append(gutter);

    for (var rs = 0; rs < tage; rs++) {
      raster.append(baueTagSpalte(tagesSegmente[rs], gs, gesamtMin, hoehe));
    }

    // Auf schmalen Bildschirmen alle Zeilen gemeinsam scrollen lassen:
    // gleiche Mindestbreite fuer Kopf, Chip-Zone, Leiste und Raster
    var mindestBreite = (52 + tage * 118) + 'px';
    kopf.css('min-width', mindestBreite);
    raster.css('min-width', mindestBreite);
    if (chipZone) chipZone.css('min-width', mindestBreite);
    if (streifen) streifen.css('min-width', mindestBreite);

    // Zaehlung nur, was auch gezeigt wird (zugeklappte Leiste zaehlt nicht mit)
    var sichtbare = state.streifenOffen ? evs : rasterEvs;
    var gefiltert = sichtbare.filter(sichtbarFilter).length;
    return { kopf: kopf, streifen: streifen, chipZone: chipZone, raster: raster, anzahl: sichtbare.length, gefiltert: gefiltert };
  }

  // Segmentiert die Events eines Tages: Raster-Segmente (sichtbare Blöcke)
  // und Chip-Segmente (Anteile vor Rasterbeginn, z.B. Nachtdienst-Fortsetzungen)
  function segmentiereTag(tagStart, evs, gs) {
    var tagEnde = addTage(tagStart, 1);
    var rasterSegs = [], chipSegs = [];
    for (var i = 0; i < evs.length; i++) {
      var ev = evs[i];
      var eEnde = effEnde(ev);
      var von = ev.start > tagStart ? ev.start : tagStart;
      var bis = eEnde < tagEnde ? eEnde : tagEnde;
      if (bis <= von) continue;
      if (minutenSeit(bis, tagStart) <= gs * 60) {
        chipSegs.push({ ev: ev, von: von, bis: bis, tagStart: tagStart });
      } else {
        rasterSegs.push({ ev: ev, von: von, bis: bis, tagStart: tagStart });
      }
    }
    return { rasterSegs: rasterSegs, chipSegs: chipSegs };
  }

  function baueTagSpalte(segs, gs, gesamtMin, hoehe) {
    var spalte = $('<div class="kln-tag">').css('height', hoehe + 'px');

    // ueberlappende Schichten nebeneinander anordnen (Spurenverteilung) -
    // nur ueber die Raster-Segmente; Chip-Segmente liegen vor Rasterbeginn
    // und duerfen die Spaltenbreite nicht beeinflussen
    var rasterSegs = segs.rasterSegs;
    rasterSegs.sort(function (a, b) { return a.von - b.von || (b.bis - b.von) - (a.bis - a.von); });
    var spurEnden = [];
    for (var j = 0; j < rasterSegs.length; j++) {
      var spur = -1;
      for (var s = 0; s < spurEnden.length; s++) {
        if (spurEnden[s] <= rasterSegs[j].von) { spur = s; break; }
      }
      if (spur === -1) { spur = spurEnden.length; spurEnden.push(rasterSegs[j].bis); }
      spurEnden[spur] = rasterSegs[j].bis;
      rasterSegs[j].spur = spur;
    }
    var spuren = Math.max(1, spurEnden.length);

    for (var k = 0; k < rasterSegs.length; k++) {
      spalte.append(baueBlock(rasterSegs[k], gs, gesamtMin, spuren));
    }
    return spalte;
  }

  function baueBlock(sg, gs, gesamtMin, spuren) {
    var ev = sg.ev;
    var vonMin = Math.max(0, minutenSeit(sg.von, sg.tagStart) - gs * 60);
    var bisMin = Math.min(gesamtMin, minutenSeit(sg.bis, sg.tagStart) - gs * 60);
    // Minuten in Pixel umrechnen (ZEILE_H Pixel pro Stunde)
    var blockH = Math.max(14, (bisMin - vonMin) / 60 * ZEILE_H);
    var zeit = uhr(ev.start) + ' \u2013 ' + uhrEnde(ev.end);

    var block = $('<div class="kln-block' + (blockH < 30 ? ' kln-kurz' : '') + '">')
      .css({
        top: (vonMin / 60 * ZEILE_H) + 'px',
        height: blockH + 'px',
        left: (sg.spur * 100 / spuren) + '%',
        width: 'calc(' + (100 / spuren) + '% - 2px)',
        background: ev.farbe,
        color: ev.textFarbe
      })
      .toggleClass('kln-dim', !sichtbarFilter(ev));
    aktiviere(block, ev);

    block.append($('<div class="kln-block-zeit">').text(zeit));
    if (ev.ist !== null) block.append($('<span class="kln-block-count">').text(ev.ist + '/' + ev.soll));
    block.append($('<div class="kln-block-titel">').text(ev.titel));
    if (blockH >= 52 && ev.namen.length) {
      block.append($('<div class="kln-block-namen">').text(ev.namen.join(', ')));
    }
    return block;
  }

  // Fortsetzungs-Chip fuer Nachtdienst-Anteile vor Rasterbeginn
  function baueChip(ev, nr) {
    var zeit = uhr(ev.start) + ' \u2013 ' + uhrEnde(ev.end);
    var chip = $('<div class="kln-chip">')
      .css({ top: (nr * 22) + 'px', borderColor: ev.farbe })
      .toggleClass('kln-dim', !sichtbarFilter(ev));
    aktiviere(chip, ev);
    chip.append($('<span class="kln-chip-zeit">').text(zeit));
    chip.append($('<span>').text(ev.titel));
    return chip;
  }

  // ---- Ganztägig-Leiste (Mehrtagesdienste >= 24 h) ------------------------
  // Jede Schicht wird ein ueber ihre Tagespalten gespannter Balken; die
  // Balken werden wie im Raster auf Spuren verteilt. Ränder außerhalb des
  // angezeigten Bereichs werden abgeschnitten.
  function baueGanztagStreifen(mehr, start, tage) {
    var wrapper = $('<div class="kln-ganztag">');
    var kopf = $('<div class="kln-ganztag-kopf">')
      .attr('title', state.streifenOffen ? 'Leiste zuklappen' : 'Leiste ausklappen')
      .attr('tabindex', '0')
      .attr('role', 'button')
      .attr('aria-expanded', state.streifenOffen ? 'true' : 'false')
      .attr('aria-controls', 'kln-ganztag-inhalt')
      .on('click', function () { state.streifenOffen = !state.streifenOffen; render(); })
      .on('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          state.streifenOffen = !state.streifenOffen;
          render();
        }
      });
    kopf.append($('<span class="kln-ganztag-pfeil">').text(state.streifenOffen ? '\u25BE' : '\u25B8'));
    kopf.append($('<span>').text('Mehrtagesdienste (' + mehr.length + ')'));
    wrapper.append(kopf);
    if (!state.streifenOffen) return wrapper;

    var balken = [];
    for (var i = 0; i < mehr.length; i++) {
      var ev = mehr[i];
      var colVon = Math.round((startTag(ev.start) - start) / 86400000);
      var colBis = Math.round((startTag(effEnde(ev)) - start) / 86400000) + 1; // exklusiv
      if (colVon < 0) colVon = 0;
      if (colBis > tage) colBis = tage;
      if (colBis > colVon) balken.push({ ev: ev, colVon: colVon, colBis: colBis });
    }

    balken.sort(function (a, b) { return a.colVon - b.colVon || (b.colBis - b.colVon) - (a.colBis - a.colVon); });
    var spurEnden = [];
    for (var j = 0; j < balken.length; j++) {
      var spur = -1;
      for (var s = 0; s < spurEnden.length; s++) {
        if (spurEnden[s] <= balken[j].colVon) { spur = s; break; }
      }
      if (spur === -1) { spur = spurEnden.length; spurEnden.push(0); }
      spurEnden[spur] = balken[j].colBis;
      balken[j].spur = spur;
    }
    var zeilen = Math.max(1, spurEnden.length);

    // eigene Flex-Zeile fuer Balken, damit der Titel darueber liegt und
    // die Balken bündig mit den Tagespalten des Rasters beginnen
    var zeile = $('<div class="kln-ganztag-zeile">');
    zeile.append($('<div class="kln-ganztag-gutter">'));
    var flaeche = $('<div class="kln-ganztag-flaeche">').attr('id', 'kln-ganztag-inhalt')
      .css('height', (zeilen * 20 + 4) + 'px');
    for (var k = 0; k < balken.length; k++) {
      flaeche.append(baueGanztagBar(balken[k], tage));
    }
    zeile.append(flaeche);
    wrapper.append(zeile);
    return wrapper;
  }

  function baueGanztagBar(b, tage) {
    var ev = b.ev;
    var bar = $('<div class="kln-ganztag-bar">')
      .css({
        top: (b.spur * 20 + 2) + 'px',
        left: (b.colVon * 100 / tage) + '%',
        width: 'calc(' + ((b.colBis - b.colVon) * 100 / tage) + '% - 2px)',
        background: ev.farbe,
        color: ev.textFarbe
      })
      .toggleClass('kln-dim', !sichtbarFilter(ev));
    aktiviere(bar, ev);
    bar.append($('<span class="kln-ganztag-titel">').text(ev.titel));
    if (ev.ist !== null) bar.append($('<span class="kln-ganztag-count">').text(ev.ist + '/' + ev.soll));
    return bar;
  }

  // ---- Monatsansicht -------------------------------------------------------
  function rendereMonat() {
    var erster = state.monat;
    var start = addTage(erster, -((erster.getDay() + 6) % 7)); // Montag vor dem 1.
    var kopf = $('<div class="kln-header">');
    var tagnamen = ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];
    for (var n = 0; n < tagnamen.length; n++) {
      kopf.append($('<div class="kln-tagkopf kln-statisch">').text(tagnamen[n]));
    }

    var raster = $('<div class="kln-monat">');
    var heute = datumSchluessel(new Date());
    var monat = erster.getMonth();
    var monatsEnde = new Date(erster.getFullYear(), erster.getMonth() + 1, 1);

    // Zaehlung ueber den ganzen Monat; Mehrtagesdienste zaehlen einmal,
    // nicht fuer jeden Tag, auf dem sie erscheinen
    var imMonat = state.events.filter(function (ev) {
      return ev.start < monatsEnde && effEnde(ev) > erster;
    });
    var anzahl = imMonat.length;
    var gefiltert = imMonat.filter(sichtbarFilter).length;

    for (var i = 0; i < 42; i++) {
      (function (d) {
        var zelle = $('<div class="kln-mzelle' + (d.getMonth() === monat ? '' : ' andere') +
                      (datumSchluessel(d) === heute ? ' heute' : '') + '">');
        zelle.append($('<div class="kln-mzahl">').text(d.getDate())
          .on('click', function () { state.view = 'tag'; state.anchor = startTag(d); render(); }));
        if (d.getMonth() === monat) {
          var tagBeginn = startTag(d), tagSchluss = addTage(d, 1);
          // Alle Schichten, die den Tag beruehren - auch Uebernacht- und
          // Mehrtagesdienste, nicht nur die, die an dem Tag beginnen
          var tagesEvs = state.events.filter(function (ev) {
            return ev.start < tagSchluss && effEnde(ev) > tagBeginn;
          });
          // eigene Schichten des Tages zuerst (nach Startzeit),
          // laufende Mehrtagesdienste dahinter
          tagesEvs.sort(function (a, b) {
            var aLaeuft = a.start < tagBeginn ? 1 : 0;
            var bLaeuft = b.start < tagBeginn ? 1 : 0;
            return aLaeuft - bLaeuft || a.start - b.start;
          });
          var sichtbare = tagesEvs.filter(sichtbarFilter);
          sichtbare.slice(0, 3).forEach(function (ev) {
            var laeuft = ev.start < tagBeginn;
            var mchip = $('<div class="kln-mchip' + (laeuft ? ' kln-mchip-laeuft' : '') + '">')
              .css({ background: ev.farbe, color: ev.textFarbe })
              .text(laeuft ? ev.titel : uhr(ev.start) + ' ' + ev.titel);
            aktiviere(mchip, ev);
            zelle.append(mchip);
          });
          if (sichtbare.length > 3) {
            zelle.append($('<div class="kln-mehr">').text('+' + (sichtbare.length - 3) + ' weitere')
              .on('click', function () { state.view = 'tag'; state.anchor = startTag(d); render(); }));
          }
        }
        raster.append(zelle);
      })(addTage(start, i));
    }
    // Auf schmalen Bildschirmen mit dem Monatsraster mitscrollen
    var mindestBreite = (7 * 118) + 'px';
    kopf.css('min-width', mindestBreite);
    raster.css('min-width', mindestBreite);
    return { kopf: kopf, raster: raster, anzahl: anzahl, gefiltert: gefiltert };
  }

  // ---- Detail-Popup --------------------------------------------------------
  function popupZeile(label, wert) {
    return $('<div class="kln-popup-zeile">')
      .append($('<span class="kln-popup-label">').text(label + ':'))
      .append($('<span class="kln-popup-wert">').text(wert));
  }

  function formatiereZeitraum(ev) {
    var gleicherTag = ev.endMitternacht || datumSchluessel(ev.start) === datumSchluessel(ev.end);
    if (gleicherTag) {
      return wochentag(ev.start, true) + ', ' + datumDE(ev.start) + ', ' +
             uhr(ev.start) + ' \u2013 ' + uhrEnde(ev.end);
    }
    return wochentag(ev.start, false) + ' ' + datumDE(ev.start) + ' ' + uhr(ev.start) +
           ' \u2013 ' + wochentag(ev.end, false) + ' ' + datumDE(ev.end) + ' ' + uhrEnde(ev.end);
  }

  var popupZuvorFokussiert = null;

  function oeffnePopup(ev, el) {
    verbergeTooltip();
    popupZuvorFokussiert = document.activeElement;
    var p = $('#kln-popup').empty();
    p.append($('<button type="button" class="kln-popup-x">').text('\u00D7')
      .attr('aria-label', 'Schliessen').on('click', schliessePopupUndFokussiere));
    p.append($('<h3>').text(ev.titel));
    p.append(popupZeile('Zeit', formatiereZeitraum(ev)));
    if (ev.ist !== null) p.append(popupZeile('Besetzung', ev.ist + '/' + ev.soll));
    if (ev.namen.length) p.append(popupZeile('Helfer', ev.namen.join('\n')));
    if (ev.kontakt.length) {
      // Format aus der API: "Name+Handy" - das erste + ist der Trenner,
      // weitere + gehoeren zur Nummer (z.B. "+49..."). replace() ohne Regex
      // ersetzt nur das erste Vorkommen, der Nummern-Praefix bleibt erhalten.
      p.append(popupZeile('Kontakt', ev.kontakt.map(function (k) { return k.replace('+', ': '); }).join('\n')));
    }
    if (ev.info) p.append(popupZeile('Info', ev.info));
    p.prop('hidden', false);

    // el ist ein jQuery-Objekt - getBoundingClientRect haengt am
    // DOM-Element, nicht am jQuery-Objekt
    var knoten = el[0] || el;
    var r = knoten.getBoundingClientRect();
    var pw = p.outerWidth(), ph = p.outerHeight();
    var left = r.right + 8, top = r.top;
    if (left + pw > window.innerWidth - 8) left = Math.max(8, r.left - pw - 8);
    if (top + ph > window.innerHeight - 8) top = Math.max(8, window.innerHeight - ph - 8);
    p.css({ left: left + 'px', top: top + 'px' });

    // Fokus in den Dialog, damit Esc und Tab ohne Maus funktionieren
    p.attr('role', 'dialog');
    p.attr('tabindex', '-1');
    p[0].focus();
  }

  function schliessePopup() { $('#kln-popup').prop('hidden', true); }

  // Esc / Schliessen-Knopf: Fokus zurueck auf das ausloesende Element;
  // das automatische Schließen (Scrollen, Klick daneben) holt den Fokus
  // nicht zurueck, das wuerde die Ansicht springen lassen
  function schliessePopupUndFokussiere() {
    schliessePopup();
    if (popupZuvorFokussiert && popupZuvorFokussiert.focus) popupZuvorFokussiert.focus();
    popupZuvorFokussiert = null;
  }

  // ---- Hover-Tooltip -------------------------------------------------------
  // Wichtig in dichten Ansichten (Con): die Blöcke sind zu schmal für
  // Text, der Tooltip zeigt Dienstname, Zeit, Besetzung und Helfer.
  function zeigeTooltip(ev, e) {
    var t = $('#kln-tooltip').empty();
    t.append($('<div class="kln-tooltip-titel">').text(ev.titel));
    t.append($('<div>').text(uhr(ev.start) + ' \u2013 ' + uhrEnde(ev.end) +
                   (ev.ist !== null ? ' \u00b7 ' + ev.ist + '/' + ev.soll : '')));
    if (ev.namen.length) t.append($('<div class="kln-tooltip-namen">').text(ev.namen.join(', ')));
    t.prop('hidden', false);
    positioniereTooltip(e);
  }

  function positioniereTooltip(e) {
    var t = $('#kln-tooltip');
    if (t.prop('hidden')) return;
    var abstand = 12;
    var left = e.clientX + abstand, top = e.clientY + abstand;
    var w = t.outerWidth(), h = t.outerHeight();
    if (left + w > window.innerWidth - 8) left = e.clientX - w - abstand;
    if (top + h > window.innerHeight - 8) top = e.clientY - h - abstand;
    t.css({ left: left + 'px', top: top + 'px' });
  }

  function verbergeTooltip() { $('#kln-tooltip').prop('hidden', true); }

  // Klick, Tastatur und Hover-Tooltip fuer alle Kalender-Elemente
  // (Bloecke, Chips, Leisten-Balken, Monats-Chips)
  function aktiviere(el, ev) {
    return el
      .attr('tabindex', '0')
      .attr('role', 'button')
      .attr('aria-label', ev.titel + ', ' + formatiereZeitraum(ev))
      .on('click', function (e) { e.stopPropagation(); oeffnePopup(ev, el); })
      .on('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); oeffnePopup(ev, el); }
      })
      .on('mouseenter', function (e) { zeigeTooltip(ev, e); })
      .on('mousemove', function (e) { positioniereTooltip(e); })
      .on('mouseleave', verbergeTooltip);
  }

  // ---- Beschriftung / Status ----------------------------------------------
  function bereichsLabel() {
    if (state.view === 'monat') {
      return monatName(state.monat) + ' ' + state.monat.getFullYear();
    }
    var start = startTag(state.anchor);
    var ende = addTage(start, VIEWS[state.view].tage - 1);
    if (datumSchluessel(start) === datumSchluessel(ende)) {
      return wochentag(start, true) + ', ' + datumDE(start);
    }
    if (start.getMonth() === ende.getMonth() && start.getFullYear() === ende.getFullYear()) {
      return pad2(start.getDate()) + '. \u2013 ' + pad2(ende.getDate()) + '. ' +
             monatName(ende) + ' ' + ende.getFullYear();
    }
    if (start.getFullYear() === ende.getFullYear()) {
      return start.getDate() + '. ' + monatName(start) + ' \u2013 ' +
             ende.getDate() + '. ' + monatName(ende) + ' ' + ende.getFullYear();
    }
    return datumDE(start) + ' \u2013 ' + datumDE(ende);
  }

  function anzahlText(e) {
    if (e.gefiltert === e.anzahl) return e.anzahl + ' Schichten';
    return e.gefiltert + ' von ' + e.anzahl + ' Schichten';
  }

  // ---- Rendern -------------------------------------------------------------
  function render() {
    wendeFarbfilter();
    var main = $('#kln-main').empty();
    var ergebnis = null;

    if (state.fehler) {
      main.append($('<div class="kln-hinweis">').text(state.fehler));
    } else if (!state.geladen) {
      main.append($('<div class="kln-hinweis">').text('Lade Schichten ...'));
    } else if (state.view === 'monat') {
      ergebnis = rendereMonat();
      main.append(ergebnis.kopf, ergebnis.raster);
    } else {
      ergebnis = rendereRaster({ start: startTag(state.anchor), tage: VIEWS[state.view].tage });
      main.append(ergebnis.kopf);
      if (ergebnis.streifen) main.append(ergebnis.streifen);
      if (ergebnis.chipZone) main.append(ergebnis.chipZone);
      main.append(ergebnis.raster);
      if (ergebnis.anzahl === 0) {
        main.append($('<div class="kln-hinweis">').text('Keine Schichten in diesem Zeitraum.'));
      }
    }

    $('#kln-bereich').text(ergebnis ? bereichsLabel() : '');
    $('#kln-anzahl').text(ergebnis ? anzahlText(ergebnis) : '');
    $('.kln-viewbtn').removeClass('aktiv').filter('[data-view="' + state.view + '"]').addClass('aktiv');
  }

  // ---- Bedienung -----------------------------------------------------------
  $('#kln-heute').on('click', function () {
    var jetzt = new Date();
    state.anchor = startTag(jetzt);
    state.monat = ersterDesMonats(jetzt);
    render();
  });

  function blaettere(richtung) {
    if (state.view === 'monat') {
      state.monat.setMonth(state.monat.getMonth() + richtung);
      // Anchor mitfuehren, damit ein spaeterer Ansichtswechsel dort weitermacht
      state.anchor = startTag(state.monat);
    } else {
      state.anchor = addTage(state.anchor, richtung * VIEWS[state.view].tage);
    }
    render();
  }
  $('#kln-vorher').on('click', function () { blaettere(-1); });
  $('#kln-weiter').on('click', function () { blaettere(1); });

  $('.kln-viewbtn').on('click', function () {
    var v = this.getAttribute('data-view');
    // Con springt zum Con-Beginn (wie "Heute" zu heute); alle anderen
    // Ansichten bleiben an der aktuellen Position (state.anchor).
    if (v === 'con') state.anchor = parseDatum(KLN.confStart);
    if (v === 'monat') state.monat = ersterDesMonats(state.anchor);
    state.view = v;
    render();
  });

  $('#kln-filter').on('input', function () { state.filter = this.value.trim(); render(); });
  $('#kln-farbe').on('input', function () { state.farbe = this.value.trim(); render(); });

  $(document).on('keydown', function (e) { if (e.key === 'Escape') schliessePopupUndFokussiere(); });
  $(document).on('click', function (e) {
    if (!$(e.target).closest('#kln-popup, .kln-block, .kln-chip, .kln-mchip').length) schliessePopup();
  });
  $('#kln-main').on('scroll', function () { schliessePopup(); verbergeTooltip(); });
  $(window).on('resize', function () { schliessePopup(); verbergeTooltip(); });

  // ---- Laden ---------------------------------------------------------------
  $.getJSON(KLN.api)
    .done(function (roh) {
      state.events = (roh || []).map(eventVerarbeiten).filter(function (x) { return x !== null; });
      state.geladen = true;
      render();
    })
    .fail(function (xhr, status) {
      state.fehler = status === 'parsererror'
        ? 'Fehler beim Laden der Schichten (leere Antwort - evtl. nicht eingeloggt).'
        : 'Fehler beim Laden der Schichten (' + status + ').';
      state.geladen = true;
      render();
    });

});
</script>
</body>
</html>
