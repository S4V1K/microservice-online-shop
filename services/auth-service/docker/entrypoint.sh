#!/bin/sh
set -e

mkdir -p var/cache var/log var/data .phpunit.cache

chown -R www-data:www-data var .phpunit.cache

su -s /bin/sh www-data -c "php bin/console doctrine:migrations:migrate --no-interaction"

su -s /bin/sh www-data -c "php bin/console cache:clear --no-interaction"

exec "$@"
