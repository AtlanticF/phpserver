# Project Scaffolding and Docker

`bin/phpserver-init` creates a new business RPC service from `skeleton/` and runs `composer install` in a single command. The generated project has one environment-agnostic codebase and config that works both directly on a Linux host and inside Docker / Kubernetes.

## One-command project creation

### On Docker (recommended — no host PHP or Composer required)

Works on macOS, Windows, and clean Linux hosts. The `dev` base image ships PHP 8.4 (`pcntl`, `posix`, `sockets`), Composer 2, `git`, `unzip`, and `phpserver-init`:

```sh
docker run --rm -it -u "$(id -u):$(id -g)" -v "$PWD":/work -w /work \
  ghcr.io/atlanticf/phpserver-base:php8.4-dev \
  phpserver-init my-service
```

### On a Linux host (PHP >= 8.3 with `pcntl`, `posix`, `sockets` and Composer)

From this repository or after installing `atlanticf/phpserver`:

```sh
php bin/phpserver-init my-service
```

Common options:

```sh
php bin/phpserver-init order-service \
  --package=acme/order-service \
  --namespace='Acme\Order' \
  --base-image=ghcr.io/atlanticf/phpserver-base:php8.4-alpine
```

- `--phpserver-repo=<url|path|none>`: defaults to the GitHub VCS repository until a Packagist tag is published. Pass a local checkout path for offline/local development, or `none` to resolve from Packagist.
- `--phpserver-version=<constraint>`: defaults to `dev-main`.
- `--no-install`: render files without running `composer install`.

Exit codes: `0` created, `1` filesystem or Composer error, `64` usage error.

## Host vs. Docker

The generated files do not split into separate host and Docker templates:

- `config/server.php` binds `127.0.0.1:9000` (RPC) and `127.0.0.1:9100` (admin) with readable text logs (`log.json => false`). This keeps host runs safe and easy to inspect.
- In containers, `Dockerfile` overrides only environment variables:
  - `PHPSERVER_LISTEN=0.0.0.0:9000`
  - `PHPSERVER_ADMIN_LISTEN=0.0.0.0:9100`
  - `PHPSERVER_LOG_JSON=true`

## Docker architecture

Docker is decoupled into two layers:

### 1. Shared base images (`docker/base.Dockerfile`)

Built for `linux/amd64` and `linux/arm64` on PHP 8.3 and 8.4 (`.github/workflows/images.yml`):

- `ghcr.io/atlanticf/phpserver-base:php8.4-alpine` (`runtime-base`): `php:8.4-cli-alpine` with `pcntl` and `sockets` precompiled (`posix` is built in) and non-root user `phpserver` (`uid/gid 10001`). Contains **no** `atlanticf/phpserver` PHP source — each service locks its own framework version in `composer.lock`.
- `ghcr.io/atlanticf/phpserver-base:php8.4-dev` (`dev-base`): extends `runtime-base` with `git`, `unzip`, Composer 2 (`COMPOSER_HOME=/tmp/composer`), and global `phpserver-init` under `/opt/phpserver` so `/app` stays clean.

### 2. Business service multi-stage `Dockerfile` (`skeleton/Dockerfile`)

Each generated service has four stages:

| Stage | Purpose |
| --- | --- |
| `base` | Runtime base (`ARG PHPSERVER_BASE_IMAGE`, defaults to `php:8.4-cli-alpine`). Skips compiling `pcntl`/`sockets` when using `ghcr.io/atlanticf/phpserver-base`. Add service-specific PHP extensions here so `dev` and `runtime` stay identical. |
| `dev` | Adds Composer and installs `require-dev`. Used by `compose.yaml` and CI (`composer test && composer analyse && composer cs`). |
| `vendor-prod` | Runs `composer install --no-dev --classmap-authoritative` in a build-only stage so Composer and build tools never enter the final image. |
| `runtime` | Copies `vendor/`, `config/`, `src/`, and `bootstrap.php` with `--chown=10001:10001`, runs as `USER 10001:10001`, sets `STOPSIGNAL SIGTERM`, and uses `ENTRYPOINT ["php", "/app/vendor/bin/serverd"]` with `CMD ["start", "--foreground", "-c", "config/server.php"]`. |

Key runtime choices:

- **PID 1 graceful drain**: exec-form `ENTRYPOINT` makes `serverd` PID 1 so `SIGTERM` triggers `/readyz` 503 and in-flight drain before the 5s timeout (`terminationGracePeriodSeconds: 10`).
- **No `tini` by default**: `Master` reaps its forked workers via `SIGCHLD` on the event loop. Only add `--init` / `tini` if business handlers spawn external child processes.
- **`readOnlyRootFilesystem: true` ready**: no PID file, logs on stdout, no local writable state required.
- **No `HEALTHCHECK`**: Kubernetes probes hit the admin port (`/healthz`, `/readyz`).

## Local development loop

With Docker Compose:

```sh
docker compose watch
docker compose exec app php vendor/bin/phpserver-rpc 127.0.0.1:9000 Ping.say '{"message":"hello"}' -v
docker compose run --rm app sh -c "composer test && composer analyse && composer cs"
docker compose --profile prod up --build
```

`compose.yaml` runs a single foreground worker (`vendor/bin/worker -c config/server.php App -v`). The project directory is bind-mounted at `/app`, with an anonymous volume keeping the image's `vendor/`. `develop.watch` uses `restart` for `src/`, `config/`, and `bootstrap.php`. `sync` is not used there: Compose does not monitor a watch path that a bind mount already covers. `restart` reloads the worker after the host file changes. `composer.lock` still uses `rebuild`. No `ext-inotify` is required.

`bootstrap.php` calls `HandlerDiscovery::register()` on `src/Handler`. A public method `(?array $params, string $traceId)` on `PingHandler` is registered as `Ping.say`. A `Handler` or `Api` suffix is removed from the class name. The process scans again each time it starts, including after `docker compose watch` restarts it.

On a Linux host:

```sh
composer worker
php vendor/bin/phpserver-rpc 127.0.0.1:9000 Ping.say '{"message":"hello"}' -v
composer test && composer analyse && composer cs
```
