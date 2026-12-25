<?php
// kalender-neu.php -- selbstgeschriebener Kalender (ersetzt den dhtmlx-Scheduler)
//
// Datenquellen (JSON, unveraendert):
//   standard:  data/api-full.php    -- alle Schichten aller Helfer (wie Kalender-all.php)
//   ?eigene=1: data/api-helfer.php  -- nur die eigenen Schichten
//
// Ansichten: Tag, 2-Tage (Fenster ab aktueller Position), Con (Con-Zeitraum,
//            Sprung zum Con-Beginn), Woche, Monat. Keine externen Bibliotheken
//            ausser jQuery. Das Kalender-JS liegt in js/kalender-neu.js;
//            hier steht nur der vom PHP gerenderte KLN-Konfig-Block.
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
#kln-bereichsfilter{width:auto}
.kln-check{display:inline-flex;align-items:center;gap:4px;color:var(--kln-muted);font-size:12px;white-space:nowrap}
.kln-check input{margin:0}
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
  <select id="kln-bereichsfilter" class="kln-input" aria-label="Bereich filtern"><option value="">Alle Bereiche</option></select>
  <label class="kln-check"><input type="checkbox" id="kln-luecken"> nur L&uuml;cken</label>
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
<script src="js/kalender-neu.js?v=<?php echo filemtime(__DIR__ . '/js/kalender-neu.js'); ?>" type="text/javascript"></script>
</body>
</html>
