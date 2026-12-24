#!/usr/bin/env bash
# Installs PHP CLI and the PHP mysql extensions (Debian/Ubuntu). Run with sudo.
set -euo pipefail
apt-get update
apt-get install -y php-cli php-mysql
php -m | grep -iE 'mysqli|pdo_mysql'
