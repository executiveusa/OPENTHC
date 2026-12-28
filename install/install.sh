#!/bin/bash
# Set up a shop on a new server. Needs Docker, and a web address already pointed at this server.
set -euo pipefail
cd "$(dirname "$0")"
umask 077

ask() { # ask VARIABLE "Question" [secret]
	[ -n "${!1:-}" ] && return
	if [ "${3:-}" ]; then read -rsp "$2: " "$1"; echo; else read -rp "$2: " "$1"; fi
}

if [ ! -f .env ]; then
	ask SMOKE_DOMAIN "Web address, such as shop.example.com"
	printf 'SMOKE_DOMAIN=%s\nSMOKE_SQL_PASS=%s\n' "$SMOKE_DOMAIN" "$(head -c 32 /dev/urandom | base64 | tr -dc A-Za-z0-9)" >.env
fi
mkdir -p backups
docker compose up -d --build --wait

ask SHOP_NAME "Shop name"
ask SHOP_DSHS "DSHS registration number"
ask OWNER_NAME "Owner’s name"
ask OWNER_EMAIL "Owner’s email"
ask SMOKE_ADMIN_PASS "Owner’s password, 10 or more characters" secret
ask SMOKE_PIN "Owner’s register code, 6 to 8 digits" secret
export SMOKE_ADMIN_PASS SMOKE_PIN
docker compose exec -T -e SMOKE_ADMIN_PASS -e SMOKE_PIN web php bin/setup.php --name="$SHOP_NAME" --dshs="$SHOP_DSHS" --cashier="$OWNER_NAME" --email="$OWNER_EMAIL"
docker compose exec -T backup sh /backup.sh
echo "Open https://$(sed -n 's/^SMOKE_DOMAIN=//p' .env)"
