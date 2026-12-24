#!/usr/bin/env bash
# Creates the Bengelsystem database and user, and writes the generated
# password into bengelsystem_konfiguration.php (MYSQL_KENNWORT).
# Needs root on Debian (the mariadb admin account uses unix_socket auth).
# Re-running is safe; DB_PASS=... sets the password instead of generating one.
set -euo pipefail
cd "$(dirname "$0")/.."
if [ ! -f bengelsystem_konfiguration.php ]; then
    echo "Please run first: cp bengelsystem_konfiguration.php.template bengelsystem_konfiguration.php"
    exit 1
fi
DB_NAME=$(php -r 'require "bengelsystem_konfiguration.php"; echo MYSQL_DATENBANK;')
DB_USER=$(php -r 'require "bengelsystem_konfiguration.php"; echo MYSQL_BENUTZER;')
DB_PASS="${DB_PASS:-$(openssl rand -hex 16)}"

mariadb <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
FLUSH PRIVILEGES;
SQL

sed -i "s|define('MYSQL_KENNWORT',.*|define('MYSQL_KENNWORT', '$DB_PASS');|" bengelsystem_konfiguration.php
if [ -n "${SUDO_USER:-}" ]; then chown "$SUDO_USER:" bengelsystem_konfiguration.php; fi
echo "database '$DB_NAME' and user '$DB_USER' created; password written to bengelsystem_konfiguration.php"
