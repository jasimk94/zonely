#!/usr/bin/env bash
# Builds a shared-hosting release ZIP (vendor + compiled assets included, no secrets).
# Usage: deploy/make-release.sh [output.zip]
set -euo pipefail
cd "$(dirname "$0")/.."
OUT="${1:-$PWD/zonely-release.zip}"
STAGE="$(mktemp -d)/zonely"
npm ci --silent && npm run build --silent
mkdir -p "$STAGE"
git ls-files -z | grep -zv -E '^(tests/|\.github/|phpunit\.xml|node_modules/|CLAUDE\.md|AGENTS\.md|\.styleci\.yml)' | xargs -0 -I{} cp --parents {} "$STAGE"
cp -r public/build "$STAGE/public/"
( cd "$STAGE" && composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-scripts --quiet && composer dump-autoload --optimize --no-dev --quiet )
find "$STAGE/vendor" -name .git -type d -prune -exec rm -rf {} +
rm -f "$STAGE/.env" "$STAGE/public/hot" "$STAGE/public/storage"
mkdir -p "$STAGE"/storage/{app/public,app/private,framework/{cache/data,sessions,views,testing},logs} "$STAGE/bootstrap/cache"
rm -f "$OUT"; ( cd "$(dirname "$STAGE")" && zip -qr -X "$OUT" zonely )
echo "Release written to $OUT"
