#!/usr/bin/env bash
# Installer NetMon untuk server dengan aaPanel / BT Panel.
# Pemakaian (sebagai root, dari folder hasil clone):
#   bash deploy/install-aapanel.sh /www/wwwroot/mon.snetwifi.com https://mon.snetwifi.com
set -euo pipefail

TARGET="${1:-/www/wwwroot/mon.snetwifi.com}"
APP_URL="${2:-https://mon.snetwifi.com}"
SRC="$(cd "$(dirname "$0")/.." && pwd)"
WEBUSER="www"
id "$WEBUSER" >/dev/null 2>&1 || WEBUSER="www-data"

[ "$(id -u)" -eq 0 ] || { echo "Jalankan sebagai root (sudo -i)"; exit 1; }

# ---- Cari PHP >= 8.3 (aaPanel: /www/server/php/8x/bin/php) ----
PHP=""
for v in 85 84 83; do
  [ -x "/www/server/php/$v/bin/php" ] && { PHP="/www/server/php/$v/bin/php"; break; }
done
[ -z "$PHP" ] && command -v php >/dev/null && PHP="$(command -v php)"
[ -n "$PHP" ] || { echo "PHP 8.3+ tidak ditemukan. Install PHP 8.3 atau 8.4 dari App Store aaPanel."; exit 1; }
"$PHP" -r 'exit(version_compare(PHP_VERSION,"8.3.0",">=")?0:1);' || { echo "Butuh PHP >= 8.3 (sekarang $("$PHP" -r 'echo PHP_VERSION;'))"; exit 1; }
echo "[*] PHP: $PHP ($("$PHP" -r 'echo PHP_VERSION;'))"

# ---- Cek ekstensi & fungsi yang sering dimatikan aaPanel ----
MISSING=""
# Ambil daftar modul sekali saja (pipe + grep -q + pipefail bisa gagal acak karena SIGPIPE)
MODS="$("$PHP" -m 2>/dev/null | tr 'A-Z' 'a-z' || true)"
for ext in pdo_sqlite sqlite3 mbstring openssl tokenizer xml ctype fileinfo curl; do
  printf '%s\n' "$MODS" | grep -qx "$ext" || MISSING="$MISSING $ext"
done
DISABLED="$("$PHP" -r 'echo ini_get("disable_functions");')"
BAD=""
for fn in proc_open putenv exec stream_socket_client symlink; do
  echo ",$DISABLED," | grep -q ",$fn," && BAD="$BAD $fn"
done
if [ -n "$MISSING$BAD" ]; then
  PHPVER="$("$PHP" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
  echo "[!] Perbaiki dulu di aaPanel → App Store → PHP $PHPVER → Setting:"
  [ -n "$MISSING" ] && echo "    - Install extensions:$MISSING"
  [ -n "$BAD" ] && echo "    - Disabled functions, hapus dari daftar:$BAD"
  echo "    Lalu jalankan script ini lagi."
  exit 1
fi

# ---- Composer ----
COMPOSER="$(command -v composer || true)"
if [ -z "$COMPOSER" ]; then
  echo "[*] Memasang composer..."
  curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
  "$PHP" /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer --quiet
  COMPOSER=/usr/local/bin/composer
fi

# ---- Salin kode ke folder situs ----
mkdir -p "$TARGET"
if [ -f "$TARGET/.user.ini" ]; then chattr -i "$TARGET/.user.ini" 2>/dev/null || true; fi
# hapus file bawaan aaPanel
rm -f "$TARGET/index.html" "$TARGET/404.html" "$TARGET/.htaccess" "$TARGET/.user.ini"
if [ "$SRC" != "$TARGET" ]; then
  echo "[*] Menyalin kode ke $TARGET ..."
  # pola diawali ./ supaya hanya folder di root yang dikecualikan (public/assets/vendor tetap ikut)
  tar -C "$SRC" --exclude=./.git --exclude=./vendor --exclude=./.env --exclude='./database/*.sqlite' -cf - . | tar -C "$TARGET" -xf -
fi
cd "$TARGET"
[ -f public/assets/vendor/chart.umd.min.js ] || { echo "[!] public/assets/vendor/chart.umd.min.js tidak ada, salin ulang gagal"; exit 1; }

echo "[*] composer install..."
COMPOSER_ALLOW_SUPERUSER=1 "$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction

# ---- .env ----
if [ ! -f .env ]; then
  cp .env.example .env
  sed -i "s|^APP_ENV=.*|APP_ENV=production|; s|^APP_DEBUG=.*|APP_DEBUG=false|; s|^APP_URL=.*|APP_URL=$APP_URL|" .env
  "$PHP" artisan key:generate --force
  NEW_ENV=1
fi
mkdir -p database && touch database/database.sqlite

"$PHP" artisan migrate --force
[ "${NEW_ENV:-0}" = 1 ] && "$PHP" artisan db:seed --force
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache

chown -R "$WEBUSER:$WEBUSER" "$TARGET"
chmod -R ug+rwX storage bootstrap/cache database

# ---- Cron scheduler ----
CRON="* * * * * cd $TARGET && $PHP artisan schedule:run >> /dev/null 2>&1"
if command -v crontab >/dev/null 2>&1; then
  ( crontab -u "$WEBUSER" -l 2>/dev/null | grep -v "$TARGET && .*schedule:run" || true ; echo "$CRON" ) | crontab -u "$WEBUSER" -
  echo "[*] Cron scheduler dipasang untuk user $WEBUSER"
else
  echo "[!] crontab tidak ada. Tambahkan manual di aaPanel → Cron → Shell Script (tiap 1 menit):"
  echo "    $CRON"
fi

cat <<EOF

[✓] NetMon terpasang di $TARGET

LANGKAH TERAKHIR di aaPanel → Website → mon.snetwifi.com → Conf/Setting:
  1. Site directory  → Running directory: /public   (Save)
     dan MATIKAN "Anti-XSS attack (open_basedir)"
  2. URL rewrite     → pilih template "laravel5"     (Save)
  3. SSL             → Let's Encrypt (opsional, disarankan)

Buka $APP_URL  (monitor publik)  dan $APP_URL/login
Login awal: admin / admin123  → segera ganti di menu Akun Admin.
EOF
