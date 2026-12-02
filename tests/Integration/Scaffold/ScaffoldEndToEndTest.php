<?php

declare(strict_types=1);

namespace PhpServer\Tests\Integration\Scaffold;

use PHPUnit\Framework\TestCase;

final class ScaffoldEndToEndTest extends TestCase
{
    /** @var list<string> */
    private array $cleanup = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $dir) {
            self::removeTree($dir);
        }
        $this->cleanup = [];
    }

    public function testHelpAndUsageErrors(): void
    {
        $root = dirname(__DIR__, 3);

        $help = $this->runCommand([PHP_BINARY, $root . '/bin/phpserver-init', '--help'], $root);
        self::assertSame(0, $help['code']);
        self::assertStringContainsString('phpserver-init <directory>', $help['stdout']);

        $missing = $this->runCommand([PHP_BINARY, $root . '/bin/phpserver-init'], $root);
        self::assertSame(64, $missing['code']);
        self::assertStringContainsString('target directory', $missing['stderr']);

        $unknown = $this->runCommand([PHP_BINARY, $root . '/bin/phpserver-init', '--bogus', 'demo'], $root);
        self::assertSame(64, $unknown['code']);
        self::assertStringContainsString('unknown option', $unknown['stderr']);
    }

    public function testCreateInstallCheckAndRunGeneratedService(): void
    {
        $root = dirname(__DIR__, 3);
        $target = $this->tempDir('order-service');

        // 1. One command creates the project and installs all dependencies.
        $init = $this->runCommand([
            PHP_BINARY,
            $root . '/bin/phpserver-init',
            $target,
            '--name=order-service',
            '--package=acme/order-service',
            '--namespace=Acme\\Order',
            '--phpserver-repo=' . $root,
        ], $root);
        self::assertSame(0, $init['code'], "init failed:\n" . $init['stdout'] . "\n" . $init['stderr']);
        self::assertFileExists($target . '/vendor/autoload.php');
        self::assertFileExists($target . '/vendor/bin/serverd');
        self::assertFileExists($target . '/vendor/bin/worker');
        self::assertFileExists($target . '/vendor/bin/phpserver-rpc');

        // 2. Generated project passes Composer validation, tests, PHPStan max, and PER-CS style check.
        foreach ([
            ['composer', 'validate', '--strict'],
            ['composer', 'test'],
            ['composer', 'analyse'],
            ['composer', 'cs'],
        ] as $cmd) {
            $result = $this->runCommand($cmd, $target);
            self::assertSame(
                0,
                $result['code'],
                implode(' ', $cmd) . " failed:\n" . $result['stdout'] . "\n" . $result['stderr'],
            );
        }

        // 3. Boot generated service with its own vendor/bin/serverd, probe admin /readyz,
        //    send RPC calls via its own vendor/bin/phpserver-rpc, and drain cleanly on SIGTERM.
        $rpcAddr = '127.0.0.1:' . self::freePort();
        $adminAddr = '127.0.0.1:' . self::freePort();

        /** @var array<string, string> $env */
        $env = [];
        foreach (getenv() as $key => $value) {
            $env[(string) $key] = (string) $value;
        }
        $env['PHPSERVER_LISTEN'] = $rpcAddr;
        $env['PHPSERVER_ADMIN_LISTEN'] = $adminAddr;
        $env['PHPSERVER_CHILD_COUNT'] = '1';

        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, $target . '/vendor/bin/serverd', 'start', '--foreground', '-c', 'config/server.php'],
            [
                0 => ['file', '/dev/null', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            $target,
            $env,
        );
        self::assertTrue(is_resource($process), 'could not launch generated serverd');
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        try {
            $ready = self::waitForReadyz($adminAddr, $process, $pipes[1], $pipes[2]);
            self::assertTrue($ready, 'generated service did not become ready on ' . $adminAddr);

            // Happy-path RPC call.
            $call = $this->runCommand([
                PHP_BINARY,
                $target . '/vendor/bin/phpserver-rpc',
                $rpcAddr,
                'Ping.say',
                '{"message":"hello"}',
                '--trace-id=scaffold-1',
            ], $target);
            self::assertSame(0, $call['code'], $call['stderr']);
            self::assertSame(
                ['service' => 'order-service', 'pong' => 'hello', 'trace_id' => 'scaffold-1'],
                json_decode(trim($call['stdout']), true, 512, JSON_THROW_ON_ERROR),
            );

            // BusinessException path returns structured AgentError.
            $bad = $this->runCommand([
                PHP_BINARY,
                $target . '/vendor/bin/phpserver-rpc',
                $rpcAddr,
                'Ping.say',
                '{"message":""}',
                '--raw',
            ], $target);
            self::assertSame(1, $bad['code']);
            self::assertStringContainsString('EMPTY_MESSAGE', $bad['stdout']);

            // Graceful SIGTERM drain exits 0.
            $status = proc_get_status($process);
            posix_kill($status['pid'], SIGTERM);
            $exitCode = self::waitForExit($process, 5_000_000_000);
            self::assertSame(0, $exitCode);
        } finally {
            $status = proc_get_status($process);
            if ($status['running']) {
                posix_kill($status['pid'], SIGKILL);
                self::waitForExit($process, 2_000_000_000);
            }
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }
    }

    /**
     * @param list<string> $command
     *
     * @return array{code: int, stdout: string, stderr: string}
     */
    private function runCommand(array $command, string $cwd): array
    {
        $pipes = [];
        $process = proc_open($command, [
            0 => ['file', '/dev/null', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, $cwd);
        if (!is_resource($process)) {
            self::fail('proc_open failed for: ' . implode(' ', $command));
        }

        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);

        return ['code' => $code, 'stdout' => $stdout, 'stderr' => $stderr];
    }

    /**
     * @param resource $process
     * @param resource $stdout
     * @param resource $stderr
     */
    private static function waitForReadyz(string $adminAddr, mixed $process, mixed $stdout, mixed $stderr): bool
    {
        $deadline = hrtime(true) + 5_000_000_000;
        while (hrtime(true) < $deadline) {
            stream_get_contents($stdout);
            stream_get_contents($stderr);
            $status = proc_get_status($process);
            if (!$status['running']) {
                return false;
            }
            $errno = 0;
            $errstr = '';
            $sock = @stream_socket_client('tcp://' . $adminAddr, $errno, $errstr, 0.2);
            if (is_resource($sock)) {
                fwrite($sock, "GET /readyz HTTP/1.1\r\nHost: localhost\r\nConnection: close\r\n\r\n");
                $response = (string) stream_get_contents($sock);
                fclose($sock);
                if (str_contains($response, '200 OK')) {
                    return true;
                }
            }
            usleep(50_000);
        }

        return false;
    }

    /**
     * @param resource $process
     */
    private static function waitForExit(mixed $process, int $timeoutNs): int
    {
        $deadline = hrtime(true) + $timeoutNs;
        while (hrtime(true) < $deadline) {
            $status = proc_get_status($process);
            if (!$status['running']) {
                return $status['exitcode'];
            }
            usleep(20_000);
        }

        return -1;
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if (!is_resource($socket)) {
            self::fail('could not allocate ephemeral port: ' . $errstr);
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $pos = strrpos($name, ':');
        if ($pos === false) {
            self::fail('unexpected socket name: ' . $name);
        }

        return (int) substr($name, $pos + 1);
    }

    private function tempDir(string $prefix): string
    {
        $path = sys_get_temp_dir() . '/phpserver-' . $prefix . '-' . bin2hex(random_bytes(6));
        $this->cleanup[] = $path;

        return $path;
    }

    private static function removeTree(string $path): void
    {
        if (!file_exists($path)) {
            return;
        }
        if (is_file($path) || is_link($path)) {
            @unlink($path);

            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $item) {
            if (!$item instanceof \SplFileInfo) {
                continue;
            }
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($path);
    }
}
