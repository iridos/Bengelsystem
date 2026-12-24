#!/usr/bin/env bash
# Bengelsystem preflight check. Run as REGULAR USER:
#   bootstrap/check.sh
# Prints what is present and what is missing; exit 0 = ready to run.
set -u
cd "$(dirname "$0")/.."
FAIL=0
ok()   { printf '  ok       %s\n' "$*"; }
miss() { printf '  MISSING  %s\n' "$*"; FAIL=1; }

echo "php:"
if command -v php >/dev/null 2>&1; then
    ok "php $(php -r 'echo PHP_VERSION;')"
    for EXT in mysqli pdo_mysql openssl; do
        if php -m | grep -qi "^$EXT"; then ok "php extension $EXT"
        else miss "php extension $EXT   -> sudo bootstrap/install-php_debian.sh"; fi
    done
else
    miss "php            -> sudo bootstrap/install-php_debian.sh"
fi

echo "mariadb:"
if command -v mariadb >/dev/null 2>&1; then ok "mariadb client"
else miss "mariadb client -> sudo bootstrap/install-mariadb_debian.sh"; fi
if pgrep -x mariadbd >/dev/null 2>&1; then ok "mariadb server running"
else miss "mariadb server -> sudo bootstrap/install-mariadb_debian.sh"; fi

echo "configuration:"
if [ -f bengelsystem_konfiguration.php ]; then
    ok "bengelsystem_konfiguration.php"
    LOGFILE=$(php -r 'require "bengelsystem_konfiguration.php"; echo LOGFILE;' 2>/dev/null)
    if [ -n "$LOGFILE" ] && [ -w "$LOGFILE" ]; then ok "logfile writable: $LOGFILE"
    else miss "logfile not writable: ${LOGFILE:-?}  -> create it (see INSTALL.rst)"; fi
else
    miss "bengelsystem_konfiguration.php -> cp bengelsystem_konfiguration.php.template bengelsystem_konfiguration.php"
fi

echo "database:"
if [ -f bengelsystem_konfiguration.php ] && php -m | grep -qi '^mysqli'; then
    php bootstrap/check-db.php || FAIL=1
else
    miss "cannot check database yet (needs konfiguration.php and mysqli)"
fi

echo "js libraries:"
if [ -f html/js/jquery-3.7.1.min.js ]; then ok "jquery"
else miss "html/js/jquery-3.7.1.min.js -> see INSTALL.rst"; fi
if [ -f html/scheduler/codebase/dhtmlxscheduler.js ]; then ok "dhtmlx scheduler"
else miss "html/scheduler -> see INSTALL.rst"; fi

echo
if [ "$FAIL" -eq 0 ]; then echo "=> ready"; else echo "=> not ready, fix the MISSING items above"; fi
exit "$FAIL"
