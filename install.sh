#!/bin/bash
# Instalare GETA pe Debian 12/13 sau Ubuntu 22.04/24.04 (server ori container LXC).
#   sudo ./install.sh --domain registratura.firma.ro --company "Firma SRL" [--admin admin] [--admin-name "Administrator"]
#                     [--behind-proxy IP]   TLS-ul se termină pe reverse proxy; nginx ascultă doar pe portul 80
#                     [--cert fullchain.pem --key privkey.pem]   altfel se generează un certificat autosemnat
# Rularea repetată actualizează codul și păstrează datele și configurația.
set -euo pipefail
DOMAIN=""; COMPANY="Compania mea"; ADMIN="admin"; ADMIN_NAME="Administrator"; PROXY=""; CERT=""; KEY=""
while [ $# -gt 0 ]; do case "$1" in
  --domain) DOMAIN="$2"; shift 2;; --company) COMPANY="$2"; shift 2;; --admin) ADMIN="$2"; shift 2;; --admin-name) ADMIN_NAME="$2"; shift 2;;
  --behind-proxy) PROXY="$2"; shift 2;; --cert) CERT="$2"; shift 2;; --key) KEY="$2"; shift 2;; *) echo "Opțiune necunoscută: $1"; exit 1;; esac; done
[ "$(id -u)" = 0 ] || { echo "Rulează ca root."; exit 1; }
[[ "$DOMAIN" =~ ^[A-Za-z0-9.-]+$ ]] || { echo "Lipsește --domain registratura.firma.ro"; exit 1; }
[ -z "$PROXY" ] || [[ "$PROXY" =~ ^[0-9a-fA-F.:]+$ ]] || { echo "--behind-proxy primește o adresă IP"; exit 1; }
SRC="$(cd "$(dirname "$0")" && pwd)"; APP=/opt/registratura; DB=registratura

echo "== Pachete"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -y -q nginx mariadb-server php-fpm php-cli php-mysql php-mbstring php-intl php-zip php-xml php-gd php-ldap poppler-utils tesseract-ocr tesseract-ocr-ron cron openssl
PHPV=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
php -r 'exit(PHP_VERSION_ID >= 80100 ? 0 : 1);' || { echo "Este nevoie de PHP 8.1 sau mai nou (găsit $PHPV)."; exit 1; }
svc() { if [ -d /run/systemd/system ]; then systemctl enable -q "$1" 2>/dev/null || true; systemctl "$2" "$1"; else service "$1" "$2"; fi; }
svc mariadb start

echo "== Cod în $APP"
mkdir -p "$APP"
APPLIED=$(ls "$APP/sql/migrations" 2>/dev/null || true)   # migrările versiunii instalate deja
mkdir -p "$APP"/config "$APP"/storage/{files,sessions,logs}
cp "$SRC/config/config.sample.php" "$APP/config/"

echo "== Bază de date"
mariadb -e "CREATE DATABASE IF NOT EXISTS $DB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
FRESH=0
if [ -z "$(mariadb -N -e "SELECT 1 FROM information_schema.tables WHERE table_schema='$DB' AND table_name='audit_head'")" ]; then
  FRESH=1; mariadb "$DB" < "$SRC/sql/schema.sql"; mariadb "$DB" < "$SRC/sql/seed.sql"
fi
# doar migrările noi: rerularea celor vechi ar reda drepturile retrase între timp
for f in "$SRC"/sql/migrations/*.sql; do
  if [ -f "$f" ] && { [ $FRESH = 1 ] || ! grep -qxF "${f##*/}" <<< "$APPLIED"; }; then mariadb "$DB" < "$f"; fi
done
# codul se copiază după migrări: o migrare eșuată nu ajunge în lista celor aplicate și se reia la rularea următoare
for d in public src views sql bin docs; do rm -rf "${APP:?}/$d"; cp -r "$SRC/$d" "$APP/"; done
if [ ! -f "$APP/config/config.php" ]; then
  [ $FRESH = 1 ] || { echo "Baza de date există, dar config.php lipsește. Restaurează config.php din backup (conține app_key)."; exit 1; }
  DBPASS=$(openssl rand -hex 24)
  mariadb -e "CREATE OR REPLACE USER '$DB'@'localhost' IDENTIFIED BY '$DBPASS'"
  # doar date: fără ALTER, DROP sau TRIGGER, deci aplicația nu poate dezactiva protecția auditului
  mariadb -e "GRANT SELECT, INSERT, UPDATE, DELETE ON $DB.* TO '$DB'@'localhost'"
  # REPLACE și TRUNCATE nu trec: lipsește DROP, iar trigger-ele blochează DELETE
  DBPASS="$DBPASS" APPKEY=$(openssl rand -hex 32) DOMAIN="$DOMAIN" PROXY="$PROXY" php -r '
    $s = file_get_contents($argv[1]); $q = fn($v) => var_export($v, true);
    $s = str_replace(["\x27https://registratura.example.ro\x27", "\x27pass\x27 => \x27\x27]", "\x27app_key\x27         => \x27\x27", "\x27trusted_proxies\x27 => []", "registratura@example.ro"],
      [$q("https://" . getenv("DOMAIN")), "\x27pass\x27 => " . $q(getenv("DBPASS")) . "]", "\x27app_key\x27         => " . $q(getenv("APPKEY")), "\x27trusted_proxies\x27 => " . (getenv("PROXY") ? "[" . $q(getenv("PROXY")) . "]" : "[]"), "registratura@" . getenv("DOMAIN")], $s);
    file_put_contents($argv[2], $s);' "$SRC/config/config.sample.php" "$APP/config/config.php"
fi
chown -R root:root "$APP"; find "$APP"/{public,src,views,sql,bin,docs} -type d -exec chmod 755 {} +; find "$APP"/{public,src,views,sql,docs} -type f -exec chmod 644 {} +
chmod 755 "$APP"/bin/*; chown -R root:www-data "$APP/config"; chmod 750 "$APP/config"; chmod 640 "$APP"/config/*.php
chown -R www-data:www-data "$APP/storage"; chmod 750 "$APP/storage"; chmod 700 "$APP/storage/sessions"

echo "== PHP-FPM"
MB=$(php -r '$c = require "/opt/registratura/config/config.php"; echo (int) $c["max_upload_mb"];')
cat > "/etc/php/$PHPV/fpm/pool.d/registratura.conf" <<POOL
[registratura]
user = www-data
group = www-data
listen = /run/php/registratura.sock
listen.owner = www-data
listen.group = www-data
pm = ondemand
pm.max_children = 20
pm.process_idle_timeout = 30s
php_admin_value[upload_max_filesize] = ${MB}M
php_admin_value[post_max_size] = $((MB * 4 + 8))M
php_admin_value[max_file_uploads] = 20
php_admin_value[memory_limit] = 256M
php_admin_value[max_execution_time] = 180
php_admin_value[open_basedir] = $APP:/tmp:/dev/null
php_admin_flag[expose_php] = off
php_admin_flag[allow_url_fopen] = off
POOL
svc "php$PHPV-fpm" restart

echo "== nginx"
BODY=$((MB * 4 + 8))
if [ -n "$PROXY" ]; then
  LISTEN="listen 80; listen [::]:80;"; REDIR=""; TLS="    # TLS se termină pe $PROXY; doar proxy-ul are acces
    allow $PROXY; allow 127.0.0.1; deny all;"
else
  mkdir -p /etc/ssl/registratura
  if [ -n "$CERT" ]; then cp "$CERT" /etc/ssl/registratura/fullchain.pem; cp "$KEY" /etc/ssl/registratura/privkey.pem
  elif [ ! -f /etc/ssl/registratura/fullchain.pem ]; then
    openssl req -x509 -newkey rsa:2048 -nodes -days 825 -subj "/CN=$DOMAIN" -addext "subjectAltName=DNS:$DOMAIN" -keyout /etc/ssl/registratura/privkey.pem -out /etc/ssl/registratura/fullchain.pem 2>/dev/null
  fi
  chmod 600 /etc/ssl/registratura/privkey.pem
  LISTEN="listen 443 ssl http2; listen [::]:443 ssl http2;"
  REDIR="server { listen 80; listen [::]:80; server_name $DOMAIN; return 301 https://$DOMAIN\$request_uri; }"
  TLS="    ssl_certificate /etc/ssl/registratura/fullchain.pem;
    ssl_certificate_key /etc/ssl/registratura/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;"
fi
# fără IPv6 în kernel, nginx nu pornește cu listen [::], inclusiv în site-ul implicit
[ -f /proc/net/if_inet6 ] || { rm -f /etc/nginx/sites-enabled/default; LISTEN=$(sed -E 's/listen \[::\][^;]*;//' <<<"$LISTEN"); REDIR=$(sed -E 's/listen \[::\][^;]*;//' <<<"$REDIR"); }
if [ -f /etc/nginx/sites-available/registratura ] && [ -z "$PROXY$CERT" ]; then
  echo "Păstrez configurația nginx existentă."
else
cat > /etc/nginx/sites-available/registratura <<NGX
$REDIR
server {
    $LISTEN
    server_name $DOMAIN;
$TLS
    root $APP/public;
    client_max_body_size ${BODY}m;
    server_tokens off;
    access_log /var/log/nginx/registratura.access.log;
    error_log /var/log/nginx/registratura.error.log;

    location /assets/ { expires 30d; add_header Cache-Control "public, immutable"; add_header X-Content-Type-Options nosniff; }
    location / {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $APP/public/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
        fastcgi_pass unix:/run/php/registratura.sock;
        fastcgi_read_timeout 200s;
    }
}
NGX
fi
ln -sf ../sites-available/registratura /etc/nginx/sites-enabled/registratura
nginx -t -q
svc nginx restart

echo "== Sarcini programate"
cat > /etc/cron.d/registratura <<CRON
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
* * * * * www-data php $APP/bin/console.php worker >/dev/null 2>&1
30 1 * * * root $APP/bin/backup.sh >> /var/log/registratura-backup.log 2>&1
CRON
chmod 644 /etc/cron.d/registratura
cat > /etc/logrotate.d/registratura <<ROT
$APP/storage/logs/*.log /var/log/registratura-backup.log { su root root
 weekly
 rotate 12
 compress
 missingok
 notifempty
 copytruncate }
ROT
svc cron restart || true

echo
# după conturi, nu după FRESH: o instalare întreruptă se reia corect
if [ "$(mariadb -N -e "SELECT COUNT(*) FROM $DB.users")" = 0 ]; then
  COMPANY="$COMPANY" php -r '$c = require "/opt/registratura/config/config.php"; $p = new PDO($c["db"]["dsn"], $c["db"]["user"], $c["db"]["pass"]); $p->prepare("UPDATE settings SET value=? WHERE name=\"company_name\"")->execute([getenv("COMPANY")]);'
  runuser -u www-data -- php "$APP/bin/console.php" create-admin "$ADMIN" "$ADMIN_NAME"
else echo "Actualizare terminată; datele au fost păstrate."; fi
echo "Adresă: https://$DOMAIN"
