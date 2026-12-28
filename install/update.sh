#!/bin/bash
# Back up, get the latest version and security fixes, restart
set -euo pipefail
cd "$(dirname "$0")"
docker compose exec -T backup sh /backup.sh
git pull --ff-only
docker compose pull --ignore-buildable
docker compose build --pull --no-cache
docker compose up -d --wait
