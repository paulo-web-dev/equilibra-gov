#!/usr/bin/env bash
# Deploy (or redeploy) Equilibra.gov on the server: pull, build, migrate,
# caches, restart the web container, the worker and the scheduler.
# Run from anywhere: ./deploy/deploy.sh   (needs .env next to compose.prod.yml)
set -euo pipefail

cd "$(dirname "$0")/.."
COMPOSE=(docker compose -f compose.prod.yml)

[ -f .env ] || { echo "Falta o .env (copie de .env.production.example)." >&2; exit 1; }

echo "==> git pull"
git pull --ff-only

echo "==> build"
"${COMPOSE[@]}" build app

echo "==> banco"
"${COMPOSE[@]}" up -d db

echo "==> migrate"
"${COMPOSE[@]}" run --rm --no-deps app php artisan migrate --force

echo "==> containers (web, worker, scheduler)"
"${COMPOSE[@]}" up -d --remove-orphans app worker scheduler
# Running workers finish the current job, then exit and are restarted with the new code.
"${COMPOSE[@]}" exec -T app php artisan queue:restart

echo "==> health"
port=$(grep -E '^APP_PORT=' .env | cut -d= -f2); port=${port:-8090}
for i in $(seq 1 30); do
  if curl -fsS "http://127.0.0.1:${port}/up" > /dev/null; then
    echo "OK: http://127.0.0.1:${port}/up ($(git rev-parse --short HEAD))"
    exit 0
  fi
  sleep 2
done
echo "A aplicação não respondeu em /up. Veja: ${COMPOSE[*]} logs app --tail 100" >&2
exit 1
