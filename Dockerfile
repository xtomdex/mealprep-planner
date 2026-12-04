# syntax=docker/dockerfile:1

# ---- vendor: the dependencies, without an autoloader ------------------------
# Composer, its cache and git stay in this stage. /app ends up with
# composer.json, composer.lock and vendor/ only, and it becomes the dependency
# layer of the runtime image.
FROM composer:2 AS vendor

WORKDIR /app

# Only the two files that decide what is installed: this stage is rebuilt when
# the lock changes, not on every source change.
# - Plugins are off here: Flex would look for symfony.lock and apply recipes.
# - Platform checks are off here: this image is not the one that runs the code.
#   The runtime stage checks the real extensions instead.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-plugins --no-autoloader \
        --prefer-dist --no-progress --no-interaction --ignore-platform-reqs

# ---- app: the code and the autoloader that lists its classes ----------------
# The classmap names every class in src/, so it changes with the code and
# belongs to the code layer, not to the dependency layer.
FROM vendor AS app

# Plugins are on here: symfony/runtime writes vendor/autoload_runtime.php.
COPY bin ./bin
COPY config ./config
COPY migrations ./migrations
COPY public ./public
COPY src ./src
RUN composer dump-autoload --classmap-authoritative --no-dev --no-scripts --no-interaction

# /out is what the runtime image adds on top of the dependencies: the code and
# the files dump-autoload wrote. The cp fails the build if Composer stops
# writing one of them.
RUN mkdir -p /out/vendor/composer \
    && cp -a bin config migrations public src /out/ \
    && cp -a vendor/autoload.php vendor/autoload_runtime.php /out/vendor/ \
    && cp -a vendor/composer/ClassLoader.php vendor/composer/LICENSE \
        vendor/composer/autoload_*.php vendor/composer/platform_check.php \
        /out/vendor/composer/

# ---- runtime: PHP-FPM, two extensions and the app ---------------------------
FROM php:8.5-fpm-alpine3.23 AS runtime

# - pdo_pgsql needs libpq at run time; its headers are removed in the same
#   layer, or they would stay in the image.
# - fcgi is the probe for HEALTHCHECK.
# - opcache and mbstring are built into the base image. No intl: the app does
#   not use it, Symfony's polyfills cover symfony/string, and ICU is large.
# - The base image gives www-data two empty directories; they are not needed.
# DL3018: Alpine deletes old package versions, so a pinned version breaks the
# build later; the base image tag already fixes the Alpine branch.
# SC2086: $PHPIZE_DEPS is a list and has to be split into words.
# hadolint ignore=DL3018,SC2086
RUN apk add --no-cache fcgi libpq \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS libpq-dev \
    && docker-php-ext-install -j"$(nproc)" bcmath pdo_pgsql \
    && apk del .build-deps \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && rmdir /var/www/html \
    && chown root:root /home/www-data

COPY docker/php/app.ini $PHP_INI_DIR/conf.d/zz-app.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/www.conf

# No .env file in the image: settings come only from real environment
# variables, so a missing DATABASE_URL is an error, not a dev default.
ENV APP_ENV=prod \
    APP_DEBUG=0 \
    APP_SHARE_DIR=var/share \
    DEFAULT_URI=http://localhost \
    APP_RUNTIME_OPTIONS='{"disable_dotenv":true}'

WORKDIR /app

# Two layers, owned by root so the app cannot change its own code:
# the dependencies first, rebuilt only when composer.lock changes; then the
# code with its autoloader, which is all that a code change rebuilds and ships.
COPY --from=vendor /app ./

# Fails the build when an extension the dependencies need is missing here.
# It reads only what Composer installed, so it runs before the code is copied
# and a code change does not repeat it.
# Composer is mounted for this one command and is not part of the image.
RUN --mount=type=bind,from=composer:2,source=/usr/bin/composer,target=/usr/local/bin/composer \
    COMPOSER_CACHE_DIR=/dev/null composer check-platform-reqs --no-dev --no-plugins \
    && install -d -o www-data -g www-data var

COPY --from=app /out ./

# www-data, as a number: a host can tell that this is not root without reading
# the image's /etc/passwd.
USER 82:82

# Needs no database. Doctrine only needs the variable to exist, so this command
# alone gets a placeholder; the real value is read when the container starts.
RUN DATABASE_URL=postgresql://build-placeholder php bin/console cache:warmup

# FPM answers /ping from a worker, so this also fails when the pool is stuck.
# It does not check the database: restarting PHP would not repair PostgreSQL.
# DL3025: the probe needs a shell for its variables and the pipe.
# hadolint ignore=DL3025
HEALTHCHECK --interval=10s --timeout=3s --start-period=5s --retries=3 \
    CMD SCRIPT_NAME=/ping SCRIPT_FILENAME=/ping REQUEST_METHOD=GET \
        cgi-fcgi -bind -connect 127.0.0.1:9000 | grep -q pong

CMD ["php-fpm"]
