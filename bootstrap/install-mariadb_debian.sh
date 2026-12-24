#!/usr/bin/env bash
# Installs and starts the MariaDB server (Debian/Ubuntu). Run with sudo.
set -euo pipefail
apt-get update
apt-get install -y mariadb-server
systemctl enable --now mariadb
