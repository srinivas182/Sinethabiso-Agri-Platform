#!/usr/bin/env bash
# Makes and signs a release. Run it on the computer of a person, never on a server: the secret key stays there.
#   One time:   make-release.sh key ~/tshala-keys/asha
#   Each time:  make-release.sh make 0.22.1 ghcr.io/owner/tshala@sha256:... BUILD notes.txt > draft.json
#               make-release.sh sign draft.json asha ~/tshala-keys/asha.key > release.json      (again for a second person)
# notes.txt has one sentence on each line, in words that a customer knows.
set -euo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
case "${1:-}" in
	key)
		umask 077
		[ ! -e "$2.key" ] || { echo "This key is there already." >&2; exit 1; }
		# A word that only this person knows locks the key. NO_LOCK is only for tests.
		if [ -n "${NO_LOCK:-}" ]; then openssl genpkey -algorithm ed25519 -out "$2.key"; else openssl genpkey -algorithm ed25519 -aes-256-cbc -out "$2.key"; fi
		openssl pkey -in "$2.key" -pubout -out "$2.pem"
		echo "Put $2.pem on the page Releases. Keep $2.key where nobody else comes, with a copy on paper or a stick." >&2
		;;
	make)
		version="$2" image="$3" build="$4" notes="${5:-/dev/null}"
		[[ "$version" =~ ^([0-9]{1,3})\.([0-9]{1,3})\.([0-9]{1,3})(-rc\.([0-9]{1,2}))?$ ]] || { echo "A version is like 0.22.1 or 1.0.0-rc.1" >&2; exit 1; }
		number=$((BASH_REMATCH[1] * 1000000 + BASH_REMATCH[2] * 1000 + BASH_REMATCH[3]))
		# A version that is still tried comes just before the real one.
		[ -z "${BASH_REMATCH[5]}" ] || number=$((number - 100 + BASH_REMATCH[5]))
		names=(compose.yml tshala)
		for key in "${TRUST:-$here/trust}"/*.pem; do [ -f "$key" ] && names+=("trust/$(basename "$key")"); done
		prints='{}' files='{}'
		for name in "${names[@]}"; do
			path="$here/$name"; [[ "$name" == trust/* ]] && path="${TRUST:-$here/trust}/$(basename "$name")"
			prints="$(jq -c --arg n "$name" --arg p "$(sha256sum "$path" | cut -d' ' -f1)" '.[$n]=$p' <<< "$prints")"
			files="$(jq -c --arg n "$name" --arg c "$(base64 -w0 "$path")" '.[$n]=$c' <<< "$files")"
		done
		manifest="$(jq -cn --arg v "$version" --argjson n "$number" --arg i "$image" --arg b "$build" --argjson from "${FROM:-0}" --arg ends "$(date -u -d "+${DAYS:-120} days" +%F)" --arg made "$(date -u +%FT%TZ)" --argjson urgent "${URGENT:-false}" --argjson space "${SPACE_MB:-4000}" --argjson files "$prints" --rawfile notes "$notes" \
			'{format:1,version:$v,number:$n,build:$b,image:$i,from:$from,ends:$ends,made:$made,urgent:$urgent,space_mb:$space,files:$files,notes:($notes | split("\n") | map(select(. != "")))}')"
		jq -n --arg m "$(printf '%s' "$manifest" | base64 -w0)" --argjson f "$files" '{manifest:$m,signatures:{},files:$f}'
		;;
	sign)
		tmp="$(mktemp -d)"; trap 'rm -rf "$tmp"' EXIT
		jq -r .manifest "$2" | base64 -d > "$tmp/manifest"
		echo "You sign: $(jq -r '"\(.version), \(.image)"' "$tmp/manifest")" >&2
		openssl pkeyutl -sign -inkey "$4" -rawin -in "$tmp/manifest" -out "$tmp/sig"
		jq --arg id "$3" --arg s "$(base64 -w0 "$tmp/sig")" '.signatures[$id]=$s' "$2"
		;;
	*) sed -n '2,7p' "$0" | sed 's/^# *//' ;;
esac
