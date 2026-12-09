#!/usr/bin/env bash
# Dijalankan di server, sekali: membuat rahasia acak. Tidak menimpa berkas yang sudah ada.
set -euo pipefail
umask 077
dir=/srv/bengkelpro
domain=${DOMAIN:?set DOMAIN}
mkdir -p "$dir"
[ -f "$dir/.env" ] && { echo "$dir/.env sudah ada; dibiarkan."; exit 0; }
db_password=$(openssl rand -hex 24)
cat > "$dir/db.env" <<ENV
MYSQL_DATABASE=bengkelpro
MYSQL_USER=bengkelpro
MYSQL_PASSWORD=$db_password
MYSQL_ROOT_PASSWORD=$(openssl rand -hex 24)
ENV
cat > "$dir/.env" <<ENV
APP_NAME=BengkelPro
APP_ENV=production
APP_KEY=base64:$(openssl rand -base64 32)
APP_DEBUG=false
APP_URL=https://$domain
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id
APP_FALLBACK_LOCALE=id
DB_CONNECTION=mysql
DB_HOST=db
DB_PORT=3306
DB_DATABASE=bengkelpro
DB_USERNAME=bengkelpro
DB_PASSWORD=$db_password
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SANCTUM_STATEFUL_DOMAINS=$domain
TRUSTED_PROXIES=*
CACHE_STORE=database
QUEUE_CONNECTION=database
LOG_CHANNEL=stderr
LOG_LEVEL=info
MAIL_MAILER=sandbox
# Demo publik: data fiktif, pesan hanya disimulasikan, direset 03:00
DEMO_MODE=true
MESSENGER_DRIVER=sandbox
WHATSAPP_APP_SECRET=$(openssl rand -hex 24)
WHATSAPP_VERIFY_TOKEN=$(openssl rand -hex 12)
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=bengkelpro
REVERB_APP_KEY=$(openssl rand -hex 16)
REVERB_APP_SECRET=$(openssl rand -hex 32)
REVERB_HOST=reverb
REVERB_PORT=8080
REVERB_SCHEME=http
REVERB_PUBLIC_HOST=$domain
REVERB_PUBLIC_PORT=443
REVERB_PUBLIC_SCHEME=https
ENV
echo "Dibuat: $dir/.env dan $dir/db.env"
