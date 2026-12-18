#!/usr/bin/env bash
# Deploy / update WASSER.MARKET (Laravel) on a Docker host.
# Idempotent: first run clones and creates secrets, later runs update.
#
#   curl -fsSL https://raw.githubusercontent.com/g2istudio/wasser.m/laravel/deploy/server-deploy.sh -o /root/wasser-deploy.sh
#   nohup bash /root/wasser-deploy.sh > /var/log/wasser-deploy.log 2>&1 &
#   tail -f /var/log/wasser-deploy.log
set -euo pipefail

DIR="${WASSER_DIR:-/opt/wasser-market}"
BRANCH="${WASSER_BRANCH:-laravel}"
REPO="${WASSER_REPO:-https://github.com/g2istudio/wasser.m.git}"
PORT="${WASSER_HTTP_PORT:-8090}"
PUBLIC_URL="${WASSER_APP_URL:-http://$(hostname -I | awk '{print $1}'):${PORT}}"

echo "==> $(date -Is) deploying $BRANCH into $DIR"

if [ ! -d "$DIR/.git" ]; then
  git clone --branch "$BRANCH" --depth 1 "$REPO" "$DIR"
else
  git -C "$DIR" fetch --depth 1 origin "$BRANCH"
  git -C "$DIR" reset --hard "origin/$BRANCH"
fi
cd "$DIR"

if [ ! -f .env.docker ]; then
  echo "==> creating .env.docker with fresh secrets"
  cp .env.docker.example .env.docker
  sed -i \
    -e "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" \
    -e "s|^APP_URL=.*|APP_URL=${PUBLIC_URL}|" \
    -e "s|^DB_PASSWORD=.*|DB_PASSWORD=$(openssl rand -hex 16)|" \
    -e "s|^DB_ROOT_PASSWORD=.*|DB_ROOT_PASSWORD=$(openssl rand -hex 16)|" \
    -e "s|^WASSER_HTTP_PORT=.*|WASSER_HTTP_PORT=${PORT}|" \
    -e "s|^WASSER_IMPORT_API_KEY=.*|WASSER_IMPORT_API_KEY=$(openssl rand -hex 12)|" \
    -e "s|^WASSER_IMPORT_API_SECRET=.*|WASSER_IMPORT_API_SECRET=$(openssl rand -hex 32)|" \
    .env.docker
  chmod 600 .env.docker
fi

COMPOSE=(docker compose --env-file .env.docker)
docker build --network host -t wasser-market-app:latest .
"${COMPOSE[@]}" up -d

echo "==> waiting for the app to become healthy"
for i in $(seq 1 60); do
  status=$(docker inspect -f '{{.State.Health.Status}}' "$("${COMPOSE[@]}" ps -q app)" 2>/dev/null || echo starting)
  [ "$status" = healthy ] && break
  sleep 5
done
echo "app: $status"

# Import the legacy site only into an empty database (or when forced):
# after the first import the database is the source of truth and admin
# edits must not be overwritten on every deploy.
count=$("${COMPOSE[@]}" exec -T app php artisan tinker --execute 'echo \App\Models\Product::count();' 2>/dev/null | tr -dc '0-9' || echo 0)
if [ "${count:-0}" = "0" ] || [ "${WASSER_REIMPORT:-0}" = "1" ]; then
  "${COMPOSE[@]}" exec -T app php artisan wasser:import-legacy
else
  echo "==> database has ${count} products, skipping legacy import (set WASSER_REIMPORT=1 to force)"
  "${COMPOSE[@]}" exec -T app php artisan wasser:normalize-categories
fi
"${COMPOSE[@]}" exec -T app php artisan wasser:backfill-price-history
"${COMPOSE[@]}" exec -T app php artisan wasser:seed-crawl-sources
"${COMPOSE[@]}" exec -T app php artisan wasser:seed-installers
"${COMPOSE[@]}" exec -T app php artisan optimize

code=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:${PORT}/")
echo "==> $(date -Is) done. GET / on port ${PORT} -> HTTP ${code}"
"${COMPOSE[@]}" ps
