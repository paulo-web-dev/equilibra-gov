#!/usr/bin/env bash
# Daily backup of Equilibra.gov: MySQL dump + uploaded documents (storage/app).
# Keeps BACKUP_KEEP_DAYS days (default 14) in BACKUP_DIR (default ~/backups/equilibragov).
# Cron (user crontab, 03:15):  15 3 * * * /home/ubuntu/equilibragov/deploy/backup.sh >> /home/ubuntu/backups/equilibragov/backup.log 2>&1
set -euo pipefail

cd "$(dirname "$0")/.."
COMPOSE=(docker compose -f compose.prod.yml)
BACKUP_DIR=${BACKUP_DIR:-$HOME/backups/equilibragov}
KEEP=${BACKUP_KEEP_DAYS:-14}
stamp=$(date +%Y%m%d-%H%M%S)
mkdir -p "$BACKUP_DIR"
umask 077

db=$(grep -E '^DB_DATABASE=' .env | cut -d= -f2)

echo "[$(date -Is)] banco ${db}"
"${COMPOSE[@]}" exec -T db sh -c 'exec mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines --triggers --no-tablespaces "$MYSQL_DATABASE"' \
  | gzip -9 > "$BACKUP_DIR/db-$stamp.sql.gz.part"
mv "$BACKUP_DIR/db-$stamp.sql.gz.part" "$BACKUP_DIR/db-$stamp.sql.gz"

echo "[$(date -Is)] documentos (storage/app)"
"${COMPOSE[@]}" exec -T app tar czf - -C /var/www/html/storage app > "$BACKUP_DIR/storage-$stamp.tar.gz.part"
mv "$BACKUP_DIR/storage-$stamp.tar.gz.part" "$BACKUP_DIR/storage-$stamp.tar.gz"

find "$BACKUP_DIR" -maxdepth 1 -type f \( -name 'db-*.sql.gz' -o -name 'storage-*.tar.gz' \) -mtime +"$KEEP" -delete
ls -lh "$BACKUP_DIR" | tail -n 4
