#!/usr/bin/env bash
# Run ONE time, as root, on a fresh Ubuntu 24.04 server:
#   bash server-setup.sh test.example.com
set -euo pipefail
address="${1:?Write the web address of this server, like test.example.com}"
folder=/opt/tshala

apt-get update -q && apt-get install -yq ca-certificates curl openssl jq age rclone ufw unattended-upgrades
command -v docker >/dev/null || curl -fsSL https://get.docker.com | sh
ufw allow OpenSSH && ufw allow 80/tcp && ufw allow 443 && ufw --force enable

id tshala >/dev/null 2>&1 || useradd --create-home --shell /bin/bash tshala
usermod -aG docker tshala
install -d -o tshala -g tshala -m 750 "$folder" "$folder/backups" "$folder/extensions" "$folder/keys" "$folder/trust"
install -d -o tshala -g tshala -m 700 /home/tshala/.ssh

if [ ! -f "$folder/.env" ]; then
	umask 077
	cat > "$folder/.env" <<ENV
APP_NAME=Tshala
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:$(openssl rand -base64 32)
APP_URL=https://$address
SERVER_NAME=$address
TSHALA_CUSTOMER="Test platform"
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
	chown tshala:tshala "$folder/.env"
fi

if [ ! -f "$folder/keys/backup.key" ]; then
	age-keygen -o "$folder/keys/backup.key" 2>/dev/null && age-keygen -y "$folder/keys/backup.key" > "$folder/keys/backup.pub"
	touch "$folder/rclone.conf" && chown -R tshala:tshala "$folder/keys" "$folder/rclone.conf"
fi
cat > /etc/cron.d/tshala-care <<CRON
*/10 * * * * tshala $folder/tshala round >> $folder/state/care.log 2>&1
CRON
key=/home/tshala/.ssh/deploy
if [ ! -f "$key" ]; then
	ssh-keygen -q -t ed25519 -N '' -C tshala-deploy -f "$key"
	cat "$key.pub" >> /home/tshala/.ssh/authorized_keys
	chown -R tshala:tshala /home/tshala/.ssh && chmod 600 /home/tshala/.ssh/authorized_keys
fi
echo
echo "The server is ready. In GitHub: Settings, Environments, test, add these secrets:"
echo "  SSH_HOST         $address"
echo "  SSH_KEY          the whole text of $key   (show it with: cat $key)"
echo "  SSH_KNOWN_HOSTS  $address $(cut -d' ' -f1,2 /etc/ssh/ssh_host_ed25519_key.pub)"
echo "Keep a copy of $folder/.env in a safe place. Without APP_KEY the saved keys cannot be read again."
