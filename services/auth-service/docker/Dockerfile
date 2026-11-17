FROM php:8.5-fpm AS build

ARG SERVICE_NAME

RUN apt-get update && apt-get install -y --no-install-recommends \
        unzip git \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY services/${SERVICE_NAME}/composer.json \
     services/${SERVICE_NAME}/composer.lock \
     services/${SERVICE_NAME}/symfony.lock \
     ./

RUN composer install --no-scripts --no-interaction --prefer-dist --optimize-autoloader

COPY services/${SERVICE_NAME}/config ./config
COPY services/${SERVICE_NAME}/src ./src
COPY services/${SERVICE_NAME}/public ./public
COPY services/${SERVICE_NAME}/bin ./bin
COPY services/${SERVICE_NAME}/migrations ./migrations
COPY services/${SERVICE_NAME}/tests ./tests
COPY services/${SERVICE_NAME}/phpunit.dist.xml ./phpunit.dist.xml

COPY services/${SERVICE_NAME}/.env.dist ./.env

FROM php:8.5-fpm AS runtime

ARG SERVICE_NAME
ENV SERVICE_NAME=${SERVICE_NAME}

RUN apt-get update && apt-get install -y --no-install-recommends sqlite3 \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=build /app /var/www/html
COPY docker/php-fpm.d/www.conf /usr/local/etc/php-fpm.d/www.conf
COPY --from=build /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

RUN mkdir -p var/cache var/log var/data .phpunit.cache \
    && chown -R www-data:www-data var .phpunit.cache

COPY services/${SERVICE_NAME}/docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 9000
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]

FROM nginx:alpine AS nginx

ARG SERVICE_NAME

COPY docker/nginx.conf /etc/nginx/conf.d/default.conf.tmp
RUN sed -i "s/__FPM_HOST__/${SERVICE_NAME}_fpm/g" /etc/nginx/conf.d/default.conf.tmp \
    && mv /etc/nginx/conf.d/default.conf.tmp /etc/nginx/conf.d/default.conf

COPY --from=build /app/public /var/www/html/public

EXPOSE 80
