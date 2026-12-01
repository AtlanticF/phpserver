# syntax=docker/dockerfile:1
#
# Shared base images for atlanticf/phpserver business services.
#
# Targets:
#   runtime-base : php:<version>-cli-alpine + pcntl/sockets + non-root uid 10001.
#                  Contains no phpserver PHP source (services lock versions in composer.lock).
#   dev-base     : runtime-base + git/unzip + Composer 2 + global `phpserver-init` CLI
#                  for one-command project creation without host PHP or Composer.
#
# Single-arch build:
#   docker build -f docker/base.Dockerfile --target runtime-base \
#     --build-arg PHP_VERSION=8.4 -t phpserver-base:php8.4-alpine .
#   docker build -f docker/base.Dockerfile --target dev-base \
#     --build-arg PHP_VERSION=8.4 -t phpserver-base:php8.4-dev .
#
# Multi-arch build:
#   docker buildx build --platform linux/amd64,linux/arm64 \
#     -f docker/base.Dockerfile --target runtime-base \
#     --build-arg PHP_VERSION=8.4 -t ghcr.io/atlanticf/phpserver-base:php8.4-alpine .

ARG PHP_VERSION=8.4

FROM php:${PHP_VERSION}-cli-alpine AS runtime-base

# posix is compiled into php:*-cli-alpine. pcntl and sockets are not.
RUN set -eux; \
    apk add --no-cache --virtual .build-deps ${PHPIZE_DEPS} linux-headers; \
    docker-php-ext-install -j"$(nproc)" pcntl sockets; \
    apk del .build-deps; \
    addgroup -g 10001 -S phpserver; \
    adduser -S -D -H -u 10001 -G phpserver -h /app phpserver; \
    php -m | grep -qx pcntl; \
    php -m | grep -qx posix; \
    php -m | grep -qx sockets

WORKDIR /app

FROM runtime-base AS dev-base

RUN apk add --no-cache git unzip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Keep Composer cache writable under `docker run -u "$(id -u):$(id -g)"`.
ENV COMPOSER_HOME=/tmp/composer \
    COMPOSER_ROOT_VERSION=dev-main

# Install only the scaffold CLI and skeleton under /opt/phpserver so /app stays clean.
COPY composer.json /opt/phpserver/composer.json
COPY bin/phpserver-init /opt/phpserver/bin/phpserver-init
COPY src/Scaffold /opt/phpserver/src/Scaffold
COPY skeleton /opt/phpserver/skeleton

RUN set -eux; \
    mkdir -p /opt/phpserver/examples; \
    cd /opt/phpserver; \
    composer dump-autoload --no-dev --optimize --no-interaction; \
    chmod +x /opt/phpserver/bin/phpserver-init; \
    ln -s /opt/phpserver/bin/phpserver-init /usr/local/bin/phpserver-init; \
    phpserver-init --help >/dev/null
