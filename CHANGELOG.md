# Changelog

库版本遵循 SemVer。text-rpc 协议版本单独记录，不跟库版本绑在一起。

## Unreleased

### 库

- `HandlerDiscovery` 扫描目录，把 `(?array $params, string $traceId)` 的公开方法注册成 RPC。`PingHandler::say` 是 `Ping.say`，`OrderApi::get` 是 `Order.get`。脚手架的 `bootstrap.php` 扫描 `src/Handler`。
- 脚手架的 `compose.yaml` 对 `src/`、`config/`、`bootstrap.php` 使用 `restart`。项目目录已经 bind mount，`sync` 不会监听这些路径。

### text-rpc 协议

## 1.1.0

### 库

- 包名是 `atlanticf/phpserver`。`v1.1.0` 是这个包名的第一个 git 标签。`v1.0.0` 仍是旧包名 `phpserver/phpserver`，不要用它安装本库。`composer.json` 不写 `version`，`dev-main` 的分支别名仍是 `1.1.x-dev`。发行包用 `.gitattributes` 的 `export-ignore` 去掉测试和 CI。
- 四个命令：`serverd`、`worker`、`phpserver-rpc`、`phpserver-init`。`phpserver-init` 一条命令生成业务服务并执行 `composer install`。模板在 `skeleton/`，同一套配置可在 Linux 宿主机或 Docker 里运行。共享基础镜像见 `docker/base.Dockerfile`。
- `bin/serverd`、`bin/worker`、`bin/phpserver-rpc` 优先加载使用方项目的 Composer autoload，这样本地 path 仓库里的业务类能被加载。
- Handler 可以抛 `AgentFailure`（现成的是 `BusinessException`）。worker 把它编成业务 `ERR`，`data` 里是 `reason`、`domain`、`retryable`，以及可选的 `param` 和 `hint`。其它异常仍是 `-32603`。
- `Server::VERSION` 为 `1.1.0`。

### text-rpc 协议

- 无变更。业务错误（`code >= 1`）的 `data` 对象约定仍见 `docs/protocol-text-rpc.md` §6.1。线协议版本仍是 `text-rpc/1`。

## 1.0.0

### 库

- M1：Composer 骨架、CI、配置加载与校验、stdout 日志（文本 / JSON 行、request-id）、时钟、异常层级。
- M2：`stream_select` 事件循环（读/写、定时器最小堆、信号）。没有流可等时用 `time_nanosleep`，不放占位 FD。
- M3：text-rpc/1 帧编解码、阻塞客户端、`bin/phpserver-rpc`。
- M4：单进程 worker（`dealInput` / `dealProcess`）、进程内计数器、`bin/worker`、Echo 与 Rpc 示例。
- M5：prefork master、`bin/serverd`、worker 与 master 之间的定长 IPC。
- M6：master 上的 admin HTTP（`/healthz`、`/readyz`、`/status`、`/metrics`）和可选的限流钩子。限流默认关闭。
- M7：`benchmarks/`（HTTP 说明和复用官方客户端的 `bench.php`）、运行时镜像（uid 10001，拷入 `examples/`，入口是 `serverd start --foreground`）、`deploy/k8s/`。`Server::VERSION` 为 `1.0.0`。
- Docker：默认开发镜像（`php:8.4-cli-alpine`）跑 `composer test`、`analyse`、`cs`。`runtime` 目标是可运行的 Echo 服务，不是占位。

### text-rpc 协议

- `text-rpc/1` 规格见 `docs/protocol-text-rpc.md`。库实现了帧、JSON body（codec `json`，心跳 codec `-`）、阻塞客户端和 prefork 服务端。协议版本是 `text-rpc/1`，不跟库的 `1.0.0` 补丁号绑在一起。
