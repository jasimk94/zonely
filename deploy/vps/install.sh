#!/usr/bin/env bash
# Zonely - one-shot VPS installer for Ubuntu 22.04/24.04 (Nginx + PHP 8.3-FPM + PostgreSQL + Redis + Supervisor).
#
# Usage (as root, on a fresh server):
#   apt-get update && apt-get install -y unzip
#   unzip zonely-release.zip -d /root
#   DOMAIN=example.com ADMIN_EMAIL=you@example.com CERTBOT_EMAIL=you@example.com \
#     bash /root/zonely/deploy/vps/install.sh
# (You can also pass the ZIP path as the first argument instead of unzipping first.)
#
# Optional variables:
#   APP_DIR=/var/www/zonely   install folder
#   WITH_WWW=1                also serve and certify www.DOMAIN (its DNS record must exist)
#   CERTBOT_EMAIL=...         request a free Let's Encrypt certificate (DNS must already point here)
#   ADMIN_EMAIL=...           create the super-admin (you will be asked for a password)
#   ENABLE_UFW=1              enable the firewall (allows SSH on port 22, HTTP, HTTPS)
#
# Safe to re-run: it never drops the database, never overwrites an existing .env and
# never deletes storage/. Generated passwords are written to /root/zonely-credentials.txt (mode 600).
set -euo pipefail

ZIP="${1:-}"
DOMAIN="${DOMAIN:-}"
APP_DIR="${APP_DIR:-/var/www/zonely}"
APP_USER=zonely
DB_NAME=zonely
DB_USER=zonely
PHP=8.3
HERE="$(cd "$(dirname "$0")" && pwd)"

die() { echo "ERROR: $*" >&2; exit 1; }
log() { echo -e "\n==> $*"; }
svc() { # systemctl on a normal server, `service` in containers without systemd
  if [ -d /run/systemd/system ]; then systemctl "$1" "$2"; else service "$2" "$1"; fi
}

[ "$(id -u)" -eq 0 ] || die "run as root (sudo -i)"
[ -n "$DOMAIN" ] || die "set DOMAIN=your-domain.com"
[[ "$DOMAIN" =~ ^[A-Za-z0-9.-]+$ ]] || die "DOMAIN looks invalid"
BUNDLE="$(cd "$HERE/../.." && pwd)"   # the extracted release this script came from
if [ ! -f "$APP_DIR/artisan" ] && [ -z "$ZIP" ] && [ ! -f "$BUNDLE/artisan" ]; then
  die "unzip the release first, or pass the ZIP path: bash install.sh /root/zonely-release.zip"
fi
[ -z "$ZIP" ] || [ -f "$ZIP" ] || die "ZIP not found: $ZIP"
SERVER_NAMES="$DOMAIN"; [ "${WITH_WWW:-0}" = 1 ] && SERVER_NAMES="$DOMAIN www.$DOMAIN"

log "1/10 Installing system packages"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -y -q software-properties-common ca-certificates curl unzip rsync cron
if ! apt-cache show "php$PHP-fpm" >/dev/null 2>&1; then   # Ubuntu 22.04 ships PHP 8.1
  add-apt-repository -y ppa:ondrej/php && apt-get update -q
fi
apt-get install -y -q nginx postgresql postgresql-contrib redis-server supervisor \
  "php$PHP-fpm" "php$PHP-cli" "php$PHP-pgsql" "php$PHP-redis" "php$PHP-mbstring" "php$PHP-xml" \
  "php$PHP-curl" "php$PHP-gd" "php$PHP-zip" "php$PHP-intl" "php$PHP-bcmath" \
  certbot python3-certbot-nginx

log "2/10 App user and files"
id "$APP_USER" >/dev/null 2>&1 || useradd --system --create-home --home-dir "/home/$APP_USER" --shell /bin/bash "$APP_USER"
if [ ! -f "$APP_DIR/artisan" ]; then
  TMP=""
  if [ -n "$ZIP" ]; then
    TMP="$(mktemp -d)"; unzip -q "$ZIP" -d "$TMP"
    SRC="$TMP/zonely"; [ -f "$SRC/artisan" ] || SRC="$TMP"
  else
    SRC="$BUNDLE"
  fi
  [ -f "$SRC/artisan" ] || die "the release does not contain the app (artisan not found)"
  mkdir -p "$APP_DIR"; rsync -a --exclude='.env' "$SRC/" "$APP_DIR/"; [ -z "$TMP" ] || rm -rf "$TMP"
else
  echo "   $APP_DIR already exists - keeping its files (use update.sh for new releases)"
fi
mkdir -p "$APP_DIR"/storage/{app/public,app/private,framework/{cache/data,sessions,views},logs} "$APP_DIR/bootstrap/cache"

CRED=/root/zonely-credentials.txt
touch "$CRED"; chmod 600 "$CRED"
getcred() { grep -E "^$1=" "$CRED" | cut -d= -f2- || true; }
gen() { head -c 1024 /dev/urandom | LC_ALL=C tr -dc 'A-Za-z0-9' | cut -c1-"${1:-32}"; }

log "3/10 PostgreSQL database"
svc start postgresql >/dev/null 2>&1 || true
DB_PASS="$(getcred DB_PASSWORD)"; [ -n "$DB_PASS" ] || { DB_PASS="$(gen 32)"; echo "DB_PASSWORD=$DB_PASS" >> "$CRED"; }
if sudo -u postgres psql -tAc "SELECT 1 FROM pg_roles WHERE rolname='$DB_USER'" | grep -q 1; then
  sudo -u postgres psql -qc "ALTER ROLE $DB_USER WITH LOGIN PASSWORD '$DB_PASS';"
else
  sudo -u postgres psql -qc "CREATE ROLE $DB_USER WITH LOGIN PASSWORD '$DB_PASS';"
fi
sudo -u postgres psql -tAc "SELECT 1 FROM pg_database WHERE datname='$DB_NAME'" | grep -q 1 \
  || sudo -u postgres createdb -O "$DB_USER" -E UTF8 -T template0 "$DB_NAME"

log "4/10 Redis (local only, password protected)"
REDIS_PASS="$(getcred REDIS_PASSWORD)"; [ -n "$REDIS_PASS" ] || { REDIS_PASS="$(gen 40)"; echo "REDIS_PASSWORD=$REDIS_PASS" >> "$CRED"; }
RCONF=/etc/redis/redis.conf
sed -i -E 's/^#? *requirepass .*/# requirepass (set below by zonely installer)/' "$RCONF"
sed -i '/^# zonely-begin/,/^# zonely-end/d' "$RCONF"
printf '# zonely-begin\nbind 127.0.0.1 -::1\nrequirepass %s\nmaxmemory-policy noeviction\n# zonely-end\n' "$REDIS_PASS" >> "$RCONF"
svc restart redis-server

log "5/10 Application .env"
ENVF="$APP_DIR/.env"
if [ ! -f "$ENVF" ]; then
  cp "$APP_DIR/.env.vps.example" "$ENVF"
  sed -i "s|^APP_URL=.*|APP_URL=https://$DOMAIN|; s|^DB_PASSWORD=.*|DB_PASSWORD=$DB_PASS|; s|^REDIS_PASSWORD=.*|REDIS_PASSWORD=$REDIS_PASS|" "$ENVF"
  sed -i "s|^MAIL_USERNAME=.*|MAIL_USERNAME=|; s|^MAIL_FROM_ADDRESS=.*|MAIL_FROM_ADDRESS=no-reply@$DOMAIN|" "$ENVF"
  [ -n "${CERTBOT_EMAIL:-}" ] || sed -i "s|^APP_URL=https://|APP_URL=http://|; s|^SESSION_SECURE_COOKIE=.*|SESSION_SECURE_COOKIE=false|" "$ENVF"
else
  echo "   keeping existing .env"
  sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=$DB_PASS|; s|^REDIS_PASSWORD=.*|REDIS_PASSWORD=$REDIS_PASS|" "$ENVF"
fi
chown -R "$APP_USER:$APP_USER" "$APP_DIR"
chmod 640 "$ENVF"
find "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" -type d -exec chmod 775 {} +
chmod 755 "$APP_DIR/artisan"

art() { sudo -u "$APP_USER" -H php "$APP_DIR/artisan" "$@"; }
log "6/10 Laravel install (key, migrations, roles/plans, cache)"
grep -q '^APP_KEY=base64:' "$ENVF" || art key:generate --force
art migrate --force
art db:seed --force
[ -e "$APP_DIR/public/storage" ] || art storage:link
art optimize:clear >/dev/null
art optimize

log "7/10 PHP-FPM pool"
sed "s|/var/www/zonely|$APP_DIR|g" "$HERE/php-fpm-zonely.conf" > "/etc/php/$PHP/fpm/pool.d/zonely.conf"
sed -i -E 's/^;?opcache.enable=.*/opcache.enable=1/; s/^;?opcache.memory_consumption=.*/opcache.memory_consumption=192/; s/^;?opcache.max_accelerated_files=.*/opcache.max_accelerated_files=20000/' "/etc/php/$PHP/fpm/php.ini"
"php-fpm$PHP" -t
svc restart "php$PHP-fpm"

log "8/10 Nginx site"
sed "s|/var/www/zonely|$APP_DIR|g; s|server_name example.com www.example.com;|server_name $SERVER_NAMES;|" "$HERE/nginx-zonely.conf" > /etc/nginx/sites-available/zonely
[ -s /proc/net/if_inet6 ] || sed -i '/listen \[::\]:80;/d' /etc/nginx/sites-available/zonely   # server without IPv6
ln -sf /etc/nginx/sites-available/zonely /etc/nginx/sites-enabled/zonely
rm -f /etc/nginx/sites-enabled/default
nginx -t
svc restart nginx

log "9/10 Queue workers (Supervisor) and scheduler (cron)"
sed "s|/var/www/zonely|$APP_DIR|g" "$HERE/supervisor-zonely.conf" > /etc/supervisor/conf.d/zonely.conf
sed "s|/var/www/zonely|$APP_DIR|g" "$HERE/zonely.cron" > /etc/cron.d/zonely; chmod 644 /etc/cron.d/zonely
sed "s|/var/www/zonely|$APP_DIR|g" "$HERE/backup.sh" > /usr/local/bin/zonely-backup; chmod 750 /usr/local/bin/zonely-backup
echo "30 3 * * * root /usr/local/bin/zonely-backup >> /var/log/zonely-backup.log 2>&1" > /etc/cron.d/zonely-backup; chmod 644 /etc/cron.d/zonely-backup
svc restart cron >/dev/null 2>&1 || true
svc start supervisor >/dev/null 2>&1 || true
supervisorctl reread >/dev/null; supervisorctl update >/dev/null; supervisorctl restart 'zonely-queue:*' >/dev/null || true
supervisorctl status 'zonely-queue:*' || true

log "10/10 Firewall, HTTPS and admin"
if [ "${ENABLE_UFW:-0}" = 1 ]; then
  apt-get install -y -q ufw
  ufw allow OpenSSH; ufw allow 'Nginx Full'; ufw --force enable
fi
if [ -n "${CERTBOT_EMAIL:-}" ]; then
  CB_ARGS=(-d "$DOMAIN"); [ "${WITH_WWW:-0}" = 1 ] && CB_ARGS+=(-d "www.$DOMAIN")
  if certbot --nginx "${CB_ARGS[@]}" -m "$CERTBOT_EMAIL" --agree-tos -n --redirect; then
    sed -i "s|^APP_URL=http://|APP_URL=https://|; s|^SESSION_SECURE_COOKIE=.*|SESSION_SECURE_COOKIE=true|" "$ENVF"
    art optimize >/dev/null
  else
    echo "   certbot failed - check that $DOMAIN points to this server, then run: certbot --nginx -d $DOMAIN --redirect"
  fi
fi
if [ -n "${ADMIN_EMAIL:-}" ]; then
  art app:create-admin "$ADMIN_EMAIL" --name="Administrator"
fi

log "Done."
echo "   Site:         $(grep '^APP_URL=' "$ENVF" | cut -d= -f2)"
echo "   App folder:   $APP_DIR   (logs: $APP_DIR/storage/logs)"
echo "   Credentials:  $CRED (database and Redis passwords; keep it private)"
echo "   Next:         log in, enable 2FA, then set SMTP / Cloudflare / bKash (see docs/DEPLOYMENT-VPS-POSTGRESQL.md)"
