#!/usr/bin/env bash
# First installation of Equilibra.gov on the server (homologation), from the
# cloned repository. Creates .env with secrets generated here (never in git),
# builds, migrates, loads reference data + demonstration seeders and starts.
# Safe to re-run: an existing .env is kept, seeders are idempotent.
set -euo pipefail

cd "$(dirname "$0")/.."
COMPOSE=(docker compose -f compose.prod.yml)

if [ ! -f .env ]; then
  echo "==> criando .env com segredos gerados neste servidor"
  cp .env.production.example .env
  chmod 600 .env
  sed -i "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" .env
  sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=$(openssl rand -hex 24)|" .env
  sed -i "s|^DB_ROOT_PASSWORD=.*|DB_ROOT_PASSWORD=$(openssl rand -hex 24)|" .env
  sed -i "s|^EQUILIBRA_DEMO_PASSWORD=.*|EQUILIBRA_DEMO_PASSWORD=Demo-$(openssl rand -hex 6)|" .env
else
  echo "==> .env já existe: mantido"
fi

echo "==> build"
"${COMPOSE[@]}" build app

echo "==> banco (aguardando ficar pronto)"
"${COMPOSE[@]}" up -d --wait db

echo "==> migrate"
"${COMPOSE[@]}" run --rm --no-deps app php artisan migrate --force

echo "==> dados de referência + demonstração (Monções, Brilho Limpeza, super_admin)"
"${COMPOSE[@]}" run --rm --no-deps app php artisan db:seed --force
"${COMPOSE[@]}" run --rm --no-deps app php artisan db:seed --force --class=DemoMoncoesSeeder
"${COMPOSE[@]}" run --rm --no-deps app php artisan db:seed --force --class=DemoCompanySeeder

echo "==> subindo web, worker e scheduler"
"${COMPOSE[@]}" up -d --wait app worker scheduler
"${COMPOSE[@]}" ps

port=$(grep -E '^APP_PORT=' .env | cut -d= -f2); port=${port:-8090}
curl -fsS "http://127.0.0.1:${port}/up" > /dev/null && echo "OK: http://127.0.0.1:${port}/up"

grep -q '^ANTHROPIC_API_KEY=.\+' .env || echo "Falta a ANTHROPIC_API_KEY no .env (cole e rode: docker compose -f compose.prod.yml up -d --force-recreate app worker scheduler)."
echo "Senha dos usuários de demonstração: grep EQUILIBRA_DEMO_PASSWORD .env"
