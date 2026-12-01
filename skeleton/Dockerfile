# syntax=docker/dockerfile:1
#
# Multi-stage Dockerfile for {{service_name}}.
#
# Build development / CI image:
#   docker build --target dev -t {{service_name}}:dev .
#
# Build production runtime image:
#   docker build --target runtime -t {{service_name}}:runtime .
#
# Reuse the prebuilt base image (skips compiling pcntl/sockets):
#   docker build --target runtime \
#     --build-arg PHPSERVER_BASE_IMAGE=ghcr.io/atlanticf/phpserver-base:php8.4-alpine \
#     -t {{service_name}}:runtime .

ARG PHPSERVER_BASE_IMAGE={{base_image}}

FROM ${PHPSERVER_BASE_IMAGE} AS base

RUN set -eux; \
    if ! php -m | grep -qx pcntl || ! php -m | grep -qx sockets; then \
        apk add --no-cache --virtual .build-deps ${PHPIZE_DEPS} linux-headers; \
        docker-php-ext-install -j"$(nproc)" pcntl sockets; \
        apk del .build-deps; \
    fi; \
    if ! id -u 10001 >/dev/null 2>&1; then \
        addgroup -g 10001 -S phpserver; \
        adduser -S -D -H -u 10001 -G phpserver -h /app phpserver; \
    fi; \
    php -m | grep -qx pcntl; \
    php -m | grep -qx posix; \
    php -m | grep -qx sockets

# Add service-specific PHP extensions here so dev and runtime stay identical.
# RUN docker-php-ext-install -j"$(nproc)" pdo_mysql

WORKDIR /app

FROM base AS dev

RUN if ! command -v git >/dev/null 2>&1 || ! command -v unzip >/dev/null 2>&1; then \
        apk add --no-cache git unzip; \
    fi
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_HOME=/tmp/composer

COPY composer.json composer.lock* ./
RUN composer install --no-interaction --prefer-dist --no-progress --no-scripts

COPY . .

CMD ["sh", "-c", "composer test && composer analyse && composer cs"]

FROM base AS vendor-prod

RUN if ! command -v git >/dev/null 2>&1 || ! command -v unzip >/dev/null 2>&1; then \
        apk add --no-cache git unzip; \
    fi
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_HOME=/tmp/composer

COPY composer.json composer.lock* ./
RUN composer install --no-dev --classmap-authoritative \
    --no-interaction --prefer-dist --no-progress --no-scripts

FROM base AS runtime

# No HEALTHCHECK. Kubernetes probes hit the admin port (/healthz, /readyz).
COPY --from=vendor-prod --chown=10001:10001 /app/vendor ./vendor
COPY --chown=10001:10001 config ./config
COPY --chown=10001:10001 src ./src
COPY --chown=10001:10001 bootstrap.php ./bootstrap.php

USER 10001:10001

ENV PHPSERVER_LISTEN=0.0.0.0:9000 \
    PHPSERVER_ADMIN_LISTEN=0.0.0.0:9100 \
    PHPSERVER_LOG_JSON=true

EXPOSE 9000 9100

STOPSIGNAL SIGTERM

ENTRYPOINT ["php", "/app/vendor/bin/serverd"]
CMD ["start", "--foreground", "-c", "config/server.php"]
