# SIVA API image: one image, three processes (PRD 17 M3).
#   web        nginx + php-fpm (default command)
#   worker     php artisan queue:work
#   scheduler  php artisan schedule:work
# Pick the process with the container command, e.g. `docker run siva-api worker`.

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-scripts

FROM alpine:3.25 AS app

# PHP 8.5 from Alpine packages (no compiling): pdo_pgsql for the database, bcmath for money and
# metrics, sodium for Ed25519 signatures, pcntl for queue job timeouts; opcache is built into 8.5.
RUN apk add --no-cache nginx supervisor su-exec tzdata \
        php85 php85-fpm php85-pdo php85-pdo_pgsql php85-bcmath php85-intl php85-pcntl php85-sodium \
        php85-mbstring php85-tokenizer php85-ctype php85-dom php85-xml php85-xmlwriter php85-simplexml \
        php85-fileinfo php85-session php85-curl php85-openssl php85-phar php85-iconv php85-posix \
    && ln -sf /usr/bin/php85 /usr/bin/php \
    && ln -sf /usr/sbin/php-fpm85 /usr/sbin/php-fpm \
    && (addgroup -S -g 82 www-data 2>/dev/null || true) \
    && (adduser -S -D -H -u 82 -G www-data www-data 2>/dev/null || true)

COPY docker/php.ini /etc/php85/conf.d/zz-siva.ini
COPY docker/www.conf /etc/php85/php-fpm.d/zz-siva.conf
COPY docker/nginx.conf /etc/nginx/http.d/default.conf
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/entrypoint.sh /usr/local/bin/siva-entrypoint

WORKDIR /var/www/html
COPY --from=vendor --chown=www-data:www-data /app /var/www/html

RUN chmod +x /usr/local/bin/siva-entrypoint \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    PORT=8080

EXPOSE 8080
ENTRYPOINT ["siva-entrypoint"]
CMD ["web"]
