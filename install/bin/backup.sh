#!/bin/sh
# Back up the shop now, or every night with: backup.sh nightly
set -eu
export PGHOST=db PGUSER=smoke PGDATABASE=smoke PGPASSWORD="$SMOKE_SQL_PASS"

one() {
	part="/backups/.part-$$-$(hostname)"
	trap 'rm -f "$part"' EXIT
	pg_dump -Fc -f "$part"
	pg_restore -l "$part" >/dev/null # a file that can't be read is not a backup
	# Never write over another backup, even one made in the same second
	while name="smoke-$(date +%Y-%m-%d-%H%M%S).dump"; ! ln "$part" "/backups/$name" 2>/dev/null; do
		[ -e "/backups/$name" ] || { echo "Can't write to the backups folder" >&2; exit 1; }
		sleep 1
	done
	chmod 600 "/backups/$name"
	find /backups -name 'smoke-*.dump' -mtime "+${SMOKE_BACKUP_DAYS:-30}" -delete
	psql -qc "INSERT INTO base_option (key, val) VALUES ('texas/backup_at', to_jsonb(now())) ON CONFLICT (key) DO UPDATE SET val = EXCLUDED.val"
	echo "Backed up to $name"
}

if [ "${1:-}" != nightly ]; then
	one
	exit
fi
while :; do
	# 3:15 in the morning, shop time
	now=$(date +%s)
	next=$(date -d "$(date +%Y-%m-%d) 03:15:00" +%s)
	[ "$next" -gt "$now" ] || next=$((next + 86400))
	sleep $((next - now))
	# In its own shell: "set -e" stays on, and one bad night doesn't end the loop
	sh "$0" || echo "BACKUP FAILED"
done
