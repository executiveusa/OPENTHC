#!/bin/bash
# Run the register on this computer for a demo. Not for a real shop.
cd "$(dirname "$0")/.." || exit 1
[ -d "${SMOKE_SESSIONS:=/tmp/smoke-sessions}" ] || mkdir -m 700 "$SMOKE_SESSIONS"
exec php -d display_errors=0 -d log_errors=1 -d session.save_path="$SMOKE_SESSIONS" \
	-d session.cookie_httponly=1 -d session.cookie_samesite=Lax -S "${1:-127.0.0.1:8080}" -t webroot bin/router.php
