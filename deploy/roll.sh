#!/usr/bin/env bash
# A new version on many web servers, and nobody notices: new tables first, then one server after the other.
set -euo pipefail
cd "$(dirname "$0")"
new="${1:?Which image?}"
old="$(docker inspect --format '{{.Config.Image}}' "$(TSHALA_IMAGE=any docker compose -f compose.many.yml --env-file .env.many ps -q web-a)")"
dc() { TSHALA_IMAGE="$1" docker compose -f compose.many.yml --env-file .env.many "${@:2}"; }
docker image inspect "$new" >/dev/null 2>&1 || docker pull -q "$new"
# Only adding. The old version goes on working with the new tables.
dc "$new" run --rm -T --no-deps web-a migrate --force
for one in web-a web-b web-c; do
	if ! dc "$new" up -d --no-deps --wait --wait-timeout 120 "$one"; then
		echo "$one does not work with the new version. Going back."
		for back in web-a web-b web-c; do dc "$old" up -d --no-deps --wait "$back"; done
		exit 1
	fi
	echo "$one has the new version"
	sleep 4 # until the front sees it again
done
dc "$new" up -d --no-deps worker clock
echo "Live: $new"
