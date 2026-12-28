#!/bin/bash
# Put a backup back: ./restore.sh backups/smoke-2026-12-28-031500.dump
# What's there now is saved first.
set -euo pipefail
file=$(realpath "${1:?Which backup file?}")
cd "$(dirname "$0")"
read -rp "This replaces everything in the register with $(basename "$file"). Type RESTORE to go on: " yes
[ "$yes" = RESTORE ] || exit 1
docker compose exec -T backup sh /backup.sh
docker compose stop web
docker compose exec -T db pg_restore -U smoke -d smoke --clean --if-exists --no-owner --single-transaction <"$file"
docker compose up -d --wait
