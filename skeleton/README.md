# {{service_name}}

RPC service built on `atlanticf/phpserver` (`text-rpc/1`).

## Run on host (Linux, PHP >= 8.3 with `pcntl`, `posix`, `sockets`)

```sh
# Single-process worker (debug logs on stdout)
composer worker

# Prefork master + admin port (127.0.0.1:9000 / 127.0.0.1:9100)
composer serve
```

Call the sample method from another terminal:

```sh
php vendor/bin/phpserver-rpc 127.0.0.1:9000 Ping.say '{"message":"hello"}' -v
```

Run checks:

```sh
composer test
composer analyse
composer cs
```

## Run with Docker

```sh
# Development loop (auto-restarts on file changes)
docker compose watch

# Call the running container
docker compose exec app php vendor/bin/phpserver-rpc 127.0.0.1:9000 Ping.say '{"message":"hello"}' -v

# Run checks inside the dev image
docker compose run --rm app sh -c "composer test && composer analyse && composer cs"

# Build and verify the non-root production runtime image
docker compose --profile prod up --build
```

Admin probes (when running `serve` or `runtime`):

```sh
curl -sS http://127.0.0.1:9100/healthz
curl -sS http://127.0.0.1:9100/readyz
curl -sS http://127.0.0.1:9100/status
curl -sS http://127.0.0.1:9100/metrics
```
