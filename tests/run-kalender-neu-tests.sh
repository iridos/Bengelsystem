#!/bin/bash
# Kalender-Tests (kalender-neu.php + js/kalender-neu.js).
# Benoetigt den laufenden Dev-Server:  php -S 127.0.0.1:8080 -t html
# und geladene Testdaten (bengelsystem_sampledata.sql, siehe AGENTS.md).
#
# Ablauf: lint -> Seite + API mit Wegwerf-Session holen -> Bundle aus
# gerendertem KLN-Bootstrap + Kalender-JS bauen -> drei Node-Tests.
set -e
cd "$(dirname "$0")/.."

BASIS=http://127.0.0.1:8080
SESSNAME=kalendertestagent0123456789abcdef
SESSDIR=$(php -r '$p = ini_get("session.save_path"); echo $p !== "" && $p !== false ? $p : sys_get_temp_dir();')
SESS="$SESSDIR/sess_$SESSNAME"
SEITE=/tmp/kln-page.html
BOOTSTRAP=/tmp/kln-bootstrap.js
BUNDLE=/tmp/kln-bundle.js
API=/tmp/kln-api.json

raeumAuf() { rm -f "$SESS" "$SEITE" "$BOOTSTRAP" "$BUNDLE" "$API"; }
trap raeumAuf EXIT

php -l html/kalender-neu.php
node --check html/js/kalender-neu.js

CODE=$(curl -s -o /dev/null -w '%{http_code}' --max-time 5 "$BASIS/index.php")
if [ "$CODE" != "200" ]; then
  echo "Dev-Server nicht erreichbar (HTTP $CODE). Starten mit: php -S 127.0.0.1:8080 -t html" >&2
  exit 1
fi

# Wegwerf-Session (Test-Helfer, nur lokal -- siehe AGENTS.md)
printf 'HelferID|i:72;HelferName|s:4:"Test";HelferEmail|s:9:"t@x.local";AdminStatus|i:0;AdminID|i:-1;HelferLevel|i:1;AliasHelferID|i:72;AliasHelferName|s:4:"Test";' > "$SESS"

curl -s -b "PHPSESSID=$SESSNAME" "$BASIS/kalender-neu.php" > "$SEITE"
curl -s -b "PHPSESSID=$SESSNAME" "$BASIS/data/api-full.php" > "$API"
grep -q 'kln-main' "$SEITE"

# Bundle: gerendeter KLN-Bootstrap (echte Konfig-Werte) + Kalender-JS.
# Erwartet: Inline-<script>-Bloecke stehen allein auf ihrer Zeile
# (Attribute am oeffnenden Tag sind erlaubt). Die externen Tags (jquery,
# kalender-neu.js) sind Einzeiler "open+close" und werden nicht erwischt.
awk '/^<script( [^>]*)?>$/{f=1;next} /^<\/script>$/{f=0} f' "$SEITE" > "$BOOTSTRAP"
grep -q 'var KLN' "$BOOTSTRAP" || { echo 'KLN-Bootstrap fehlt in der gerenderten Seite' >&2; exit 1; }
cat "$BOOTSTRAP" html/js/kalender-neu.js > "$BUNDLE"

node tests/kalender-neu-minuten-test.js "$BUNDLE"
node tests/kalender-neu-smoke.js "$API" "$BUNDLE"
node tests/kalender-neu-anchor-test.js "$API" "$BUNDLE"
