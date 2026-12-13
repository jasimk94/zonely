#!/usr/bin/env bash
# Zonely - deploy a new release ZIP on a VPS installed with install.sh.
# Usage (as root):  bash update.sh /root/zonely-release.zip
# Keeps .env and storage/, takes a backup first, runs migrations, restarts workers.
set -euo pipefail
ZIP="${1:-}"; APP_DIR="${APP_DIR:-/var/www/zonely}"; APP_USER=zonely; PHP=8.3
svc() { if [ -d /run/systemd/system ]; then systemctl "$1" "$2"; else service "$2" "$1"; fi; }
[ "$(id -u)" -eq 0 ] || { echo "run as root"; exit 1; }
[ -n "$ZIP" ] && [ -f "$ZIP" ] || { echo "usage: bash update.sh /path/zonely-release.zip"; exit 1; }
[ -f "$APP_DIR/artisan" ] && [ -f "$APP_DIR/.env" ] || { echo "$APP_DIR is not an installed Zonely"; exit 1; }
art() { sudo -u "$APP_USER" -H php "$APP_DIR/artisan" "$@"; }

TMP="$(mktemp -d)"; unzip -q "$ZIP" -d "$TMP"
SRC="$TMP/zonely"; [ -f "$SRC/artisan" ] || SRC="$TMP"
[ -f "$SRC/artisan" ] || { echo "ZIP does not contain the app"; exit 1; }

echo "==> Backup";            /usr/local/bin/zonely-backup || { echo "backup failed - aborting"; exit 1; }
echo "==> Maintenance mode";  art down --retry=60 || true
echo "==> Copying files"
rsync -a --delete --exclude='.env' --exclude='storage/' --exclude='public/storage' "$SRC/" "$APP_DIR/"
rm -rf "$TMP"
chown -R "$APP_USER:$APP_USER" "$APP_DIR"; chmod 640 "$APP_DIR/.env"; chmod 755 "$APP_DIR/artisan"
echo "==> Migrations and cache"
art migrate --force
art optimize:clear >/dev/null
art optimize
echo "==> Restarting PHP-FPM and queue workers"
svc reload "php$PHP-fpm"
art queue:restart
supervisorctl restart 'zonely-queue:*' >/dev/null || true
art up
echo "==> Updated."
