FROM php:8.5-fpm-alpine

# Extensions installer (pinned major), then only the extensions we need.
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql redis intl bcmath pcntl zip opcache sodium gmp gd \
    && apk add --no-cache git unzip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini

# Run as an unprivileged user whose UID matches the host user (no root in the app container).
ARG UID=1000
ARG GID=1000
RUN addgroup -g ${GID} app 2>/dev/null || true \
    && adduser -D -u ${UID} -G $(getent group ${GID} | cut -d: -f1) app 2>/dev/null || true \
    && sed -i "s/^user = .*/user = app/; s/^group = .*/group = app/" /usr/local/etc/php-fpm.d/www.conf

WORKDIR /var/www/html
USER app
