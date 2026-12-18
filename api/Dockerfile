# This image runs the API. PHP-FPM runs as its own user.
FROM php:8.5.13-fpm@sha256:d553ecd923f2c205b416b0823015d9dc1553ac6f45cc9eda534eccb5fa7fd1d9 AS base

RUN docker-php-ext-install pdo_mysql \
 && useradd --system --uid 10001 --home-dir /app --shell /usr/sbin/nologin tracexact \
 && mkdir -p /app \
 && chown tracexact:tracexact /app

# The image's production settings keep errors off the page and in the log.
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY php/tracexact.ini $PHP_INI_DIR/conf.d/tracexact.ini

# PHP-FPM listens for nginx on port 9000. A plain user can't switch to another user.
# The pool's user lines are commented out.
RUN sed -i -e 's/^user = /;user = /' -e 's/^group = /;group = /' /usr/local/etc/php-fpm.d/www.conf

WORKDIR /app

# The development image adds Composer and the unzip it needs. Compose mounts the code into /app.
FROM base AS dev
RUN apt-get update \
 && apt-get install -y --no-install-recommends unzip \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2.11.2@sha256:cd3a90dc5624c59a2f9ddf80dad08569f06416db31de519024f249d63bca554b /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_HOME=/tmp/composer
USER tracexact
# The start script checks the secret and runs new migrations before PHP-FPM starts.
CMD ["sh", "/app/bin/start.sh"]
