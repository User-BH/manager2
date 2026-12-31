#!/usr/bin/env bash
#
# محیط زنده‌ی محلی روی داکر (compose.live.yaml): سایت اصلی و پیش‌نمایش با MySQL، مثل سرور.
#
#   bash scripts/live.sh up        ساخت و بالا آوردن؛ بار اول دیتابیس و حساب‌های آزمایشی را هم می‌سازد
#   bash scripts/live.sh update    کد تازه را می‌برد و مهاجرت‌ها را اجرا می‌کند؛ داده می‌ماند
#   bash scripts/live.sh errors    خطاهای ثبت‌شده‌ی هر دو سایت
#   bash scripts/live.sh artisan site|preview <دستور>
#   bash scripts/live.sh down      خاموش‌کردن؛ داده می‌ماند
#
# رمزها همین‌جا ساخته می‌شوند و در docker/live/*.env می‌مانند (در git نیستند).
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
export MSYS_NO_PATHCONV=1

L=docker/live
random() { openssl rand -hex 16; }

write_env() { # name app_env port database template
    [ -f "$L/$1.env" ] && return 0
    {
        grep -vE '^(APP_KEY|APP_URL|DB_|SESSION_SECURE_COOKIE|SESSION_DOMAIN|TRUSTED_HOSTS|PREVIEW_|MAIL_MAILER|SMS_DRIVER|SUBSCRIPTION_GATEWAY|PAYMENT_SANDBOX)' "$5"
        echo "APP_KEY=base64:$(openssl rand -base64 32)"
        echo "APP_URL=http://localhost:$3"
        printf 'DB_CONNECTION=mysql\nDB_HOST=database\nDB_PORT=3306\nDB_DATABASE=%s\nDB_USERNAME=root\nDB_PASSWORD=%s\n' "$4" "$LIVE_DB_PASSWORD"
        echo "DB_QUEUE_RETRY_AFTER=1020"
        echo "SESSION_SECURE_COOKIE=false" # این‌جا HTTPS نیست
        echo "MAIL_MAILER=log"
        echo "SMS_DRIVER=log"
        if [ "$2" = preview ]; then
            printf 'PREVIEW_ACCESS_KEY=%s\nPREVIEW_PRODUCTION_DATABASE=live_site\n' "$(random)"
            printf 'PAYMENT_SANDBOX_ENABLED=true\nSUBSCRIPTION_GATEWAY=sandbox\nSUBSCRIPTION_GATEWAY_SANDBOX=true\n'
        fi
    } > "$L/$1.env"
}

[ -f "$L/db.env" ] || echo "LIVE_DB_PASSWORD=$(random)" > "$L/db.env"
# shellcheck disable=SC1091
. "$L/db.env"
write_env site production 8088 live_site .env.production.example
write_env preview preview 8089 live_preview .env.preview.example

dc() { docker compose --env-file "$L/db.env" -f compose.live.yaml "$@"; }
artisan() { local app="$1"; shift; dc exec -T -u www-data "$app" php artisan "$@"; }

build() {
    [ -f vendor/autoload.php ] || { echo "vendor نیست: composer install"; exit 1; }
    [ -f public/build/manifest.json ] || { echo "public/build نیست: npm run build"; exit 1; }
    dc build -q site web
    dc up -d
    for db in live_site live_preview; do
        dc exec -T database sh -c "mysql -uroot -p\"\$MYSQL_ROOT_PASSWORD\" -e 'CREATE DATABASE IF NOT EXISTS $db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci' 2>/dev/null"
    done
    for app in site preview; do
        dc exec -T "$app" sh -c 'mkdir -p storage/app/private storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views && chown -R www-data:www-data storage'
        artisan "$app" migrate --force --no-interaction | tail -1
        # پوشه‌ی storage با هر بیلد تازه است؛ مقاله‌ها و تصویرهایشان مثلِ استقرارِ واقعی وارد می‌شوند
        artisan "$app" blog:import --no-interaction | tail -1
        artisan "$app" optimize >/dev/null
        artisan "$app" queue:restart >/dev/null
    done
}

case "${1:-}" in
    up)
        build
        if [ ! -f "$L/accounts.txt" ]; then
            artisan preview preview:reset --force --no-interaction | tee "$L/accounts.txt"
        fi
        echo
        echo "سایت اصلی:   http://localhost:8088"
        echo "پیش‌نمایش:    http://localhost:8089/?preview_access=$(sed -n 's/^PREVIEW_ACCESS_KEY=//p' "$L/preview.env")"
        echo "حساب‌ها:      $L/accounts.txt"
        ;;
    update) build ;;
    errors) for app in site preview; do echo "== $app"; dc exec -T "$app" sh -c 'grep -hE "\.(ERROR|CRITICAL)" storage/logs/laravel*.log 2>/dev/null | cut -c1-400 | tail -20' || true; done ;;
    artisan) shift; artisan "$@" ;;
    down) dc down ;;
    *) sed -n '3,12p' "$0" | sed 's/^# \{0,1\}//'; exit 1 ;;
esac
