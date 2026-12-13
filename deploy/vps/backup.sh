#!/usr/bin/env bash
# Zonely - nightly backup: PostgreSQL dump + .env + storage/app. Keeps 14 days.
# Installed by install.sh as /usr/local/bin/zonely-backup (cron 03:30). Run by hand any time.
set -euo pipefail
APP_DIR="${APP_DIR:-/var/www/zonely}"
DEST="${BACKUP_DIR:-/var/backups/zonely}"
KEEP_DAYS="${KEEP_DAYS:-14}"
STAMP="$(date +%F-%H%M)"
DB_NAME="$(grep '^DB_DATABASE=' "$APP_DIR/.env" | cut -d= -f2)"
mkdir -p "$DEST"; chmod 700 "$DEST"
sudo -u postgres pg_dump -Fc "$DB_NAME" > "$DEST/db-$STAMP.dump"
tar -czf "$DEST/files-$STAMP.tar.gz" -C "$APP_DIR" .env storage/app
chmod 600 "$DEST"/*-"$STAMP".*
find "$DEST" -type f -mtime +"$KEEP_DAYS" -delete
echo "$(date '+%F %T') backup ok: $DEST/db-$STAMP.dump $DEST/files-$STAMP.tar.gz"
