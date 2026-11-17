#!/bin/sh
set -e

# Права на writable-каталоги (fpm/cli ходят от www-data)
mkdir -p /var/www/html/storage/framework/cache/data
mkdir -p /var/www/html/storage/framework/sessions
mkdir -p /var/www/html/storage/framework/views
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache /var/www/html/database

# sqlite-файл держим вне смонтированного кода: volume <svc>-db теперь на /data,
# так что файл надо создать и отдать www-data до миграций
if [ "$DB_CONNECTION" = "sqlite" ] && [ -n "$DB_DATABASE" ]; then
    mkdir -p "$(dirname "$DB_DATABASE")"
    [ -f "$DB_DATABASE" ] || touch "$DB_DATABASE"
    chown -R www-data:www-data "$(dirname "$DB_DATABASE")"
fi

# Генерация ключа, если не задан
if [ -z "$APP_KEY" ]; then
    php artisan key:generate --force
fi

# Миграции (переход в www-data, чтобы sqlite создался от правильного владельца)
su -s /bin/sh www-data -c "php artisan migrate --force"

# Кэширование (для прод)
php artisan config:cache --ansi || true
php artisan route:cache --ansi || true

# CLI-роль: поднимаем все воркеры через supervisord
if [ "$RUN_MODE" = "cli" ]; then
    exec supervisord -c "${SUPERVISORD_CONF:-/etc/supervisord.conf}"
fi

# По умолчанию (HTTP) — то, что передано в CMD
exec "$@"
