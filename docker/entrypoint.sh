#!/bin/sh
# Zonely container entrypoint: serve | queue | scheduler | <any command>
set -e
cd /var/www/html
mkdir -p storage/app/public storage/app/private storage/framework/cache/data \
         storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

# APP_KEY is generated once and kept in the storage volume, so encrypted data survives rebuilds.
if [ -z "$APP_KEY" ]; then
  KEYFILE=storage/app/.app-key
  if [ ! -s "$KEYFILE" ]; then
    php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$KEYFILE.tmp" && mv "$KEYFILE.tmp" "$KEYFILE"
  fi
  APP_KEY="$(cat "$KEYFILE")"; export APP_KEY
fi
# Also write it to .env so "docker compose exec app php artisan ..." commands see the same key.
printf 'APP_KEY=%s\n' "$APP_KEY" > .env

export PGPASSWORD="$DB_PASSWORD"
until pg_isready -h "$DB_HOST" -p "${DB_PORT:-5432}" -U "$DB_USERNAME" -q; do
  echo "Waiting for PostgreSQL..."; sleep 1
done

case "$1" in
  serve)
    php artisan migrate --force
    USERS="$(psql -h "$DB_HOST" -p "${DB_PORT:-5432}" -U "$DB_USERNAME" -d "$DB_DATABASE" -tAc 'SELECT count(*) FROM users')"
    if [ "$USERS" = "0" ]; then
      echo "First start: loading demo data..."
      php artisan db:seed --force
      php artisan db:seed --class=PrototypeSeeder --force
      # Send all platform and webmail mail to Mailpit (http://localhost:8025) - nothing leaves your PC.
      php artisan tinker --execute '\App\Services\Mail\SmtpSettings::save(["enabled"=>true,"host"=>"mailpit","port"=>1025,"encryption"=>"none","username"=>"","from_address"=>"no-reply@zonely.local","from_name"=>"Zonely (local)"], null);'
    fi
    [ -e public/storage ] || php artisan storage:link
    echo "Zonely is running: ${APP_URL:-http://localhost:8000}"
    exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload
    ;;
  queue)
    exec php artisan queue:work --tries=3 --sleep=1
    ;;
  scheduler)
    exec php artisan schedule:work
    ;;
  *)
    exec "$@"
    ;;
esac
