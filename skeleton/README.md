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

Add a method by creating a class under `src/Handler`. `PingHandler::say(?array $params, string $traceId)` is exposed as `Ping.say`. A class ending in `Api` drops that suffix the same way (`OrderApi::get` is `Order.get`). The method must take `(?array $params, string $traceId)` and the class must have no required constructor arguments. Other public methods are ignored. `bootstrap.php` scans this directory when the process starts, so a new file is picked up on the next start.

`docker compose watch` restarts the worker when `src/`, `config/`, or `bootstrap.php` changes. The project directory is bind-mounted, so the new file is already in the container before the restart.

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
