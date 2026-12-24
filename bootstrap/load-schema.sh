#!/usr/bin/env bash
# Loads bengelsystem_schema.sql and seeds helper levels plus an admin account.
# Runs as REGULAR USER with the credentials from bengelsystem_konfiguration.php.
# Re-running leaves existing tables and the admin password alone;
# FORCE_SCHEMA=1 reloads the schema and DROPS ALL DATA.
# ADMIN_PASS=... sets the admin password instead of generating one.
set -euo pipefail
cd "$(dirname "$0")/.."
if [ ! -f bengelsystem_konfiguration.php ]; then
    echo "Please run first: cp bengelsystem_konfiguration.php.template bengelsystem_konfiguration.php"
    exit 1
fi
val() { php -r 'require "bengelsystem_konfiguration.php"; echo constant($argv[1]);' "$1"; }
DB_HOST=$(val MYSQL_HOST)
DB_USER=$(val MYSQL_BENUTZER)
DB_NAME=$(val MYSQL_DATENBANK)
export MYSQL_PWD=$(val MYSQL_KENNWORT)
M="mariadb -h $DB_HOST -u $DB_USER"

TABLES=$($M -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB_NAME';")
if [ "$TABLES" -eq 0 ] || [ "${FORCE_SCHEMA:-0}" = "1" ]; then
    if [ "$TABLES" -gt 0 ]; then
        echo "FORCE_SCHEMA=1: reloading schema, existing data is dropped"
    fi
    echo "loading bengelsystem_schema.sql"
    $M "$DB_NAME" < bengelsystem_schema.sql
else
    echo "database already has $TABLES tables, skipping schema (FORCE_SCHEMA=1 to reload)"
fi

echo "seeding helper levels"
$M "$DB_NAME" <<'SQL'
INSERT INTO HelferLevel (HelferLevel, HelferLevelBeschreibung, linkcode) VALUES
    (1, 'Helfer', NULL),
    (2, 'Leiter', NULL)
ON DUPLICATE KEY UPDATE HelferLevelBeschreibung = VALUES(HelferLevelBeschreibung);
SQL

ADMINS=$($M -N "$DB_NAME" -e "SELECT COUNT(*) FROM Helfer WHERE Admin = 1;")
if [ "$ADMINS" -eq 0 ]; then
    echo "seeding admin account"
    ADMIN_EMAIL="${ADMIN_EMAIL:-admin@admin.de}"
    ADMIN_PASS="${ADMIN_PASS:-$(openssl rand -hex 12)}"
    # The application hashes passwords as "€" . password . "ß" before storing
    # (see CreateHelfer/HelferLogin in html/SQL.php); the seed must match.
    ADMIN_HASH=$(php -r 'echo password_hash("€" . $argv[1] . "ß", PASSWORD_DEFAULT);' "$ADMIN_PASS")
    printf 'INSERT INTO Helfer (Name, Email, Handy, Status, BildFile, DoReport, Passwort, HelferLevel, Admin) VALUES ("Admin", "%s", "", 1, "", 0, "%s", 1, 1);\n' "$ADMIN_EMAIL" "$ADMIN_HASH" | $M "$DB_NAME"
    {
        echo "Bengelsystem seed - $(date)"
        echo "admin login: $ADMIN_EMAIL  password: $ADMIN_PASS"
    } > bootstrap-credentials.txt
    chmod 600 bootstrap-credentials.txt
    echo
    echo "admin account: $ADMIN_EMAIL / $ADMIN_PASS  (also in bootstrap-credentials.txt)"
else
    echo "admin account already present, leaving it alone"
fi
