#!/usr/bin/env bash
# Puts a new version on this server. Backup first, then tables, then the new version.
# When the new version does not answer, the old one comes back by itself.
set -euo pipefail
cd /opt/tshala
new="${1:?Which image?}"
old="$(cat current 2>/dev/null || true)"
export TSHALA_IMAGE="$new"
dc() { docker compose --env-file .env -f compose.yml "$@"; }

docker pull -q "$new"
dc up -d --wait db memory
if [ -n "$old" ]; then
	file="backups/$(date -u +%Y%m%d-%H%M%S).dump"
	dc exec -T db pg_dump -U tshala -Fc tshala > "$file"
	[ -s "$file" ] || { echo "The backup is empty. Stopped."; exit 1; }
	ls -1t backups/*.dump | tail -n +15 | xargs -r rm --
fi
# Tables are only ever added to in one release, so the old version still works with them.
dc run --rm --no-deps web migrate --force

answers() {
	address="$(grep '^SERVER_NAME=' .env | cut -d= -f2)"
	for _ in $(seq 1 30); do
		if curl -fsS -m 5 --resolve "$address:443:127.0.0.1" "https://$address/status" | grep -q "\"build\":\"$1\""; then return 0; fi
		sleep 3
	done
	return 1
}

dc up -d --remove-orphans
if answers "${new##*:}"; then
	echo "$new" > current
	docker image prune -af --filter "until=168h" >/dev/null
	echo "Live: $new"
else
	echo "The new version does not answer."
	dc logs --tail=60 web
	if [ -n "$old" ]; then
		TSHALA_IMAGE="$old" docker compose --env-file .env -f compose.yml up -d
		echo "The old version is back: $old"
	fi
	exit 1
fi
