# syntax=docker/dockerfile:1
ARG FRANKENPHP_TAG=1.13-php8.5-trixie

# ---- base ----
FROM dunglas/frankenphp:${FRANKENPHP_TAG} AS base

WORKDIR /app

# The kernel compiles its directories into the container, so the image fixes this one for every stage.
ENV APP_SHARE_DIR=var/share

RUN install-php-extensions amqp apcu intl opcache pcntl pdo_pgsql redis zip

COPY docker/frankenphp/Caddyfile /etc/frankenphp/Caddyfile
COPY docker/php/conf.d/app.ini $PHP_INI_DIR/conf.d/app.ini

HEALTHCHECK --start-period=30s --interval=10s --timeout=5s --retries=5 \
    CMD curl -f http://localhost:2019/metrics || exit 1

CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]

# ---- dev ----
FROM base AS dev

ARG UID=1000
ARG GID=1000

ENV XDEBUG_MODE=off

RUN cp $PHP_INI_DIR/php.ini-development $PHP_INI_DIR/php.ini \
    && install-php-extensions @composer-2 xdebug

COPY docker/php/conf.d/app.dev.ini $PHP_INI_DIR/conf.d/app.dev.ini

RUN groupadd --gid ${GID} app \
    && useradd --uid ${UID} --gid ${GID} --create-home --shell /bin/bash app \
    && setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R app:app /app /data/caddy /config/caddy

USER app

# ---- build ----
# Composer and the sources the image does not keep stay in this stage.
FROM base AS build

ENV APP_ENV=prod

RUN install-php-extensions @composer-2

COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-autoloader --no-scripts --no-progress --prefer-dist

COPY . .
# The cache is warmed with the development defaults of .env; then --empty compiles a .env.local.php
# without any of them and .env is removed, so every setting comes from the environment the image runs in.
RUN rm -rf docker \
    && mkdir -p var \
    && composer dump-autoload --classmap-authoritative --no-dev \
    && composer run-script --no-dev post-install-cmd \
    && composer dump-env prod --empty \
    && rm .env

# ---- prod ----
FROM base AS prod

ENV APP_ENV=prod

# The extensions are built in base; their compiler and installers leave the image that runs.
RUN cp $PHP_INI_DIR/php.ini-production $PHP_INI_DIR/php.ini \
    && apt-get purge --yes --auto-remove $PHPIZE_DEPS \
    && rm -rf /var/lib/apt/lists/* \
    && rm -f /usr/local/bin/install-php-extensions /usr/local/bin/docker-php-ext-* /usr/local/bin/docker-php-source \
        /usr/local/bin/pecl /usr/local/bin/pear /usr/local/bin/peardev /usr/local/bin/phpize /usr/local/bin/php-config

COPY docker/php/conf.d/app.prod.ini $PHP_INI_DIR/conf.d/app.prod.ini

RUN groupadd --gid 1000 app \
    && useradd --uid 1000 --gid 1000 --create-home --shell /bin/bash app \
    && setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R app:app /data/caddy /config/caddy

COPY --from=build --exclude=var /app /app
COPY --from=build --chown=app:app /app/var /app/var

USER app
