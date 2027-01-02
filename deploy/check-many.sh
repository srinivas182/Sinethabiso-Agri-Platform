#!/usr/bin/env bash
# Many servers with real containers, in the checks on GitHub: shared sign-in and files, a copy of the database,
# a server that dies, a new version without a stop, and a broken version that goes back.
set -euo pipefail
cd "$(dirname "$0")"
work="$(mktemp -d)" image=tshala:check
say() { echo; echo "######## $*"; }
is() { [ "$1" = "$2" ] || { echo "WRONG, $3: \"$1\" and not \"$2\""; exit 1; }; echo "ok: $3"; }
dc() { TSHALA_IMAGE="$image" docker compose -f compose.many.yml --env-file .env.many "$@"; }
at() { dc exec -T -e XDG_CONFIG_HOME=/tmp "$1" php artisan tinker --execute "$2" | tail -1 | tr -d '\r'; }
site=https://localhost:38443
cat > .env.many <<X
PUBLIC_NAME=localhost
HTTP_PORT=38080
HTTPS_PORT=38443
COPY_PASSWORD=check-copy
FILES_PASSWORD=check-files
APP_ENV=production
APP_KEY=base64:$(openssl rand -base64 32)
APP_URL=$site
SERVER_NAME=:80
TRUSTED_PROXIES=10.0.0.0/8,172.16.0.0/12,192.168.0.0/16
LOG_CHANNEL=stderr
DB_CONNECTION=pgsql
DB_HOST=db
DB_COPY_HOST=db-copy
DB_DATABASE=tshala
DB_USERNAME=tshala
DB_PASSWORD=check
REDIS_HOST=memory
REDIS_PASSWORD=check
SESSION_DRIVER=redis
CACHE_STORE=redis
QUEUE_CONNECTION=redis
TSHALA_SECOND_STEP=false
FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=tshala
AWS_SECRET_ACCESS_KEY=check-files
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=tshala
AWS_ENDPOINT=http://files:7070
AWS_USE_PATH_STYLE_ENDPOINT=true
X
end() {
	local code=$?
	[ "$code" = 0 ] || { dc ps -a; dc logs --tail=40; }
	dc down -v >/dev/null 2>&1
	exit "$code"
}
trap end EXIT

say "Start: front, three web servers, two workers, the clock, the database, its copy, the memory, the files"
dc up -d --wait db memory files
dc exec -T files mkdir -p /data/tshala
dc run --rm -T --no-deps web-a migrate --force >/dev/null
dc up -d --wait
for _ in $(seq 1 30); do curl -fsSk "$site/status" >/dev/null 2>&1 && break; sleep 1; done
curl -fsSk "$site/status"; echo

say "One sign-in counts on every server"
at web-a 'App\Models\User::create(["name" => "Asha", "email" => "asha@example.com", "password" => "a-long-test-password", "is_staff" => true]);' >/dev/null
jar="$work/jar"
curl -fsSk -c "$jar" -o /dev/null "$site/sign-in"
token="$(awk '$6 == "XSRF-TOKEN" { print $7 }' "$jar" | python3 -c 'import sys, urllib.parse; print(urllib.parse.unquote(sys.stdin.read().strip()))')"
curl -fsSk -b "$jar" -c "$jar" -o /dev/null -H "X-XSRF-TOKEN: $token" --data-urlencode email=asha@example.com --data-urlencode password=a-long-test-password "$site/sign-in"
for one in web-a web-b web-c; do
	# Straight to each server, past the front, with the same cookies.
	cookies="$(awk '/^#HttpOnly_|^[^#]/ && NF >= 7 { printf "%s=%s; ", $6, $7 }' "$jar")"
	is "$(dc exec -T "$one" curl -s -o /dev/null -w '%{http_code}' -H "Cookie: $cookies" -H 'X-Forwarded-Proto: https' -H 'Host: localhost:38443' http://localhost/home)" 200 "$one knows who signed in"
done

say "One photo for every server, and a copy of the database that follows"
at web-a 'Storage::put("photo.txt", "a photo");' >/dev/null
is "$(at web-c 'echo Storage::get("photo.txt");')" "a photo" "the photo came from another server"
where='echo json_encode(App\Platform\Database\Copy::db()->selectOne("select pg_is_in_recovery() as copy, (select count(*) from users) as users"));'
is "$(at web-b "$where")" '{"copy":true,"users":1}' "the sums are read from the copy, and it is up to date"
dc stop db-copy >/dev/null 2>&1
is "$(at web-b "$where")" '{"copy":false,"users":1}' "without the copy, the first database answers"
dc up -d --wait db-copy >/dev/null 2>&1

visitors() { # Four people who never stop looking. Who is signed in sees the page, and the door sends such a person on. Anything else is a fault.
	for n in 1 2 3 4; do
		( while [ -e "$work/on" ]; do curl -sk -m 30 -b "$jar" -o /dev/null -w '%{http_code} %{redirect_url}\n' "$site/$([ $((n % 2)) = 0 ] && echo home || echo sign-in)" >> "$work/seen.$n" || true; done ) &
	done
}
seen() { rm "$work/on"; sleep 3; cat "$work"/seen.* > "$work/all"; rm "$work"/seen.*; sort "$work/all" | uniq -c; }
bad() { grep -vcE "^(200 |302 $site/home)\$" "$work/all" || true; }

say "A new version, while people look"
printf 'FROM tshala:check\nENV APP_BUILD=new\n' > "$work/new"
printf 'FROM tshala:check\nENV APP_BUILD=broken\nUSER root\nRUN rm /app/public/frankenphp-worker.php\nUSER tshala\n' > "$work/broken"
for n in new broken; do docker buildx build --builder default -q -t "tshala:many-$n" -f "$work/$n" "$work" >/dev/null; done
touch "$work/on"; visitors
bash roll.sh tshala:many-new; image=tshala:many-new
seen; is "$(bad)" 0 "nobody saw a fault"
[ "$(wc -l < "$work/all")" -gt 100 ] || { echo "Too few pages to say anything"; exit 1; }
is "$(curl -fsSk "$site/status" | python3 -c 'import json, sys; print(json.load(sys.stdin)["build"])')" new "the new version runs"

say "A broken version, while people look"
touch "$work/on"; visitors
bash roll.sh tshala:many-broken && exit 1
seen; is "$(bad)" 0 "nobody saw a fault"
is "$(curl -fsSk "$site/status" | python3 -c 'import json, sys; print(json.load(sys.stdin)["build"])')" new "the good version still runs"

say "A server dies, while people look"
touch "$work/on"; visitors; sleep 3
dc kill -s KILL web-b >/dev/null 2>&1; sleep 10
seen; echo "pages that failed: $(bad)"
[ "$(bad)" -le 2 ] || exit 1
echo; echo "All good."
