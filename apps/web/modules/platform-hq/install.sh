#!/usr/bin/env bash
# Makes a fresh Ubuntu 24.04 server into the platform of one customer. Takes some minutes and asks nothing.
# The public keys below come from our team now, one time. After that only a release that fits them is ever put in.
set -euo pipefail
umask 077
#@VALUES@
home="${TSHALA_HOME:-/opt/tshala}"
say() { echo; echo "== $*"; }
[ "$(id -u)" = 0 ] || { echo "Run it with sudo."; exit 1; }
[ ! -e "$home/current" ] || { echo "The platform is here already, in $home."; exit 1; }

say "1 of 5: the tools"
if [ -z "${TSHALA_TOOLS_READY:-}" ]; then
	export DEBIAN_FRONTEND=noninteractive
	apt-get update -q && apt-get install -yq ca-certificates curl openssl jq age rclone ufw unattended-upgrades
	command -v docker >/dev/null || curl -fsSL https://get.docker.com | sh
	ufw allow OpenSSH && ufw allow 80/tcp && ufw allow 443 && ufw --force enable
fi

say "2 of 5: the secrets of this server. They are made here and never leave it"
mkdir -p "$home"/{backups,extensions,keys,state,trust}
chmod 755 "$home" "$home/extensions"
#@TRUST@
if [ ! -f "$home/.env" ]; then
	cat > "$home/.env" <<ENV
APP_NAME=Tshala
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:$(openssl rand -base64 32)
APP_URL=https://$ADDRESS
SERVER_NAME=$ADDRESS
TSHALA_CUSTOMER="$CUSTOMER"
TSHALA_COUNTRY="$COUNTRY"
LOG_CHANNEL=stderr
LOG_LEVEL=info
DB_CONNECTION=pgsql
DB_HOST=db
DB_PORT=5432
DB_DATABASE=tshala
DB_USERNAME=tshala
DB_PASSWORD=$(openssl rand -hex 24)
REDIS_CLIENT=phpredis
REDIS_HOST=memory
REDIS_PASSWORD=$(openssl rand -hex 24)
SESSION_DRIVER=redis
SESSION_SECURE_COOKIE=true
SESSION_ENCRYPT=true
CACHE_STORE=redis
QUEUE_CONNECTION=redis
ENV
fi
if [ ! -f "$home/keys/backup.key" ]; then
	age-keygen -o "$home/keys/backup.key" 2>/dev/null
	age-keygen -y "$home/keys/backup.key" > "$home/keys/backup.pub"
fi

say "3 of 5: our team gets to know this server"
if [ -f "$home/care.env" ]; then
	token="$(grep '^HQ_TOKEN=' "$home/care.env" | cut -d= -f2)"
else
	token="$(curl -fsS ${CARE_CURL:-} -X POST -H 'Content-Type: application/json' -d "{\"code\":\"$CODE\"}" "$HQ/api/v1/care/begin" | jq -r .token)"
	[ "$token" ] && [ "$token" != null ] || { echo "Our team did not answer. Run this again in a moment."; exit 1; }
	cat > "$home/care.env" <<ENV
HQ_URL=$HQ
HQ_TOKEN=$token
# Where the copies go that are not on this server. A place of rclone, like spaces:tshala-backups, set up in rclone.conf
BACKUP_TO="${BACKUP_TO:-}"
# How many of our keys must have signed a release
TRUST_NEEDED=1
${CARE_MORE:-}
ENV
fi
touch "$home/rclone.conf"

say "4 of 5: the newest version, when its signature is right"
# For this first time we look by hand. From then on the caretaker does it.
first="$home/state/release"; mkdir -p "$first"
ask() { curl -fsS ${CARE_CURL:-} -H "Authorization: Bearer $token" -H 'Accept: application/json' "$@"; }
ask -X POST -H 'Content-Type: application/json' -d '{"version":"0.0.0","number":0,"build":"none","go":"now","hold":null,"modules":[],"checks":[],"backup":null,"practice":null,"free_gb":null,"last":null}' "$HQ/api/v1/care/hello" > "$first/answer.json"
[ "$(jq -r '.release.number // empty' "$first/answer.json")" ] || { echo "There is no release for this customer yet. Open one on the page Releases, and run this again."; exit 1; }
jq -r .release.manifest "$first/answer.json" | base64 -d > "$first/manifest.json"
good=no
for key in "$home"/trust/*.pem; do
	id="$(basename "$key" .pem)"
	jq -r --arg id "$id" '.release.signatures[$id] // empty' "$first/answer.json" | base64 -d > "$first/$id.sig"
	if [ -s "$first/$id.sig" ] && openssl pkeyutl -verify -pubin -inkey "$key" -rawin -in "$first/manifest.json" -sigfile "$first/$id.sig" >/dev/null 2>&1; then good=yes; fi
done
[ $good = yes ] || { echo "The signature is not right. Nothing was put in."; exit 1; }
number="$(jq -r .number "$first/manifest.json")"
for name in compose.yml tshala; do
	ask "$HQ/api/v1/care/releases/$number/$name" -o "$home/$name"
	echo "$(jq -r --arg n "$name" '.files[$n]' "$first/manifest.json")  $home/$name" | sha256sum -c --quiet
done
chmod 755 "$home/tshala"
TSHALA_HOME="$home" "$home/tshala" first

say "5 of 5: the clock for updates and backups"
if [ -z "${TSHALA_TOOLS_READY:-}" ]; then
	cat > /etc/systemd/system/tshala-care.service <<UNIT
[Unit]
Description=Caretaker of the platform: updates and backups
After=docker.service network-online.target
[Service]
Type=oneshot
ExecStart=$home/tshala round
TimeoutStartSec=3h
UNIT
	cat > /etc/systemd/system/tshala-care.timer <<UNIT
[Unit]
Description=Every ten minutes
[Timer]
OnBootSec=3min
OnUnitInactiveSec=10min
RandomizedDelaySec=60
[Install]
WantedBy=timers.target
UNIT
	systemctl daemon-reload && systemctl enable --now tshala-care.timer
	ln -sf "$home/tshala" /usr/local/bin/tshala
fi
echo
echo "The platform is ready: https://$ADDRESS"
echo "1. Make the first owner:"
echo "   cd $home && TSHALA_IMAGE=\$(cat current) docker compose exec web php artisan tshala:owner you@example.com \"Your name\""
echo "2. Keep a copy of $home/keys/backup.key outside of this server. Without it nobody can open a backup."
echo "3. Write in $home/care.env where the copies of the backups go (BACKUP_TO)."
