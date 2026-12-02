<?php

declare(strict_types=1);

namespace PhpServer\Tests\Unit\Worker;

use PhpServer\Config\WorkerConfig;
use PhpServer\Event\SelectLoop;
use PhpServer\Metrics\Counters;
use PhpServer\Support\SystemClock;
use PhpServer\Tests\Support\MemoryLogger;
use PhpServer\Worker\HandlerDiscovery;
use PhpServer\Worker\RpcWorker;
use PHPUnit\Framework\TestCase;

final class HandlerDiscoveryTest extends TestCase
{
    public function testRegistersMatchingMethodsAndSkipsTheRest(): void
    {
        $worker = $this->worker();
        HandlerDiscovery::register(
            $worker,
            dirname(__DIR__, 2) . '/Fixture/Discovery/Ok',
            'PhpServer\\Tests\\Fixture\\Discovery\\Ok',
        );

        $handlers = $this->handlers($worker);
        self::assertSame(['Ping.say'], array_keys($handlers));
        self::assertSame('pong', $handlers['Ping.say'](null, 'trace-1'));
    }

    public function testDuplicateServiceNameFails(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('duplicate handler method Ping.say');

        HandlerDiscovery::register(
            $this->worker(),
            dirname(__DIR__, 2) . '/Fixture/Discovery/Clash',
            'PhpServer\\Tests\\Fixture\\Discovery\\Clash',
        );
    }

    public function testRequiredConstructorFails(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('handler constructor must not require arguments');

        HandlerDiscovery::register(
            $this->worker(),
            dirname(__DIR__, 2) . '/Fixture/Discovery/NeedsArgs',
            'PhpServer\\Tests\\Fixture\\Discovery\\NeedsArgs',
        );
    }

    public function testMissingDirectoryFails(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('handler directory is not a directory');

        HandlerDiscovery::register($this->worker(), dirname(__DIR__) . '/no-such-handlers', 'App\\Handler');
    }

    private function worker(): RpcWorker
    {
        return new class (
            new WorkerConfig(
                name: 'App',
                listen: '127.0.0.1:9',
                host: '127.0.0.1',
                port: 9,
                workerClass: RpcWorker::class,
                bootstrap: '',
                childCount: 1,
                backlog: 16,
                maxConnections: 8,
                recvTimeout: 30.0,
                sendTimeout: 30.0,
                idleTimeout: 60.0,
                processTimeout: 30.0,
                maxBodyBytes: 64,
                maxFrameBytes: 324,
                pipelineBacklog: 32,
                maxRequests: 0,
                maxWorkTime: 0.0,
                recycleStagger: 0.0,
            ),
            new MemoryLogger(),
            new SelectLoop(new SystemClock()),
            new SystemClock(),
            new Counters(),
        ) extends RpcWorker {};
    }

    /**
     * @return array<string, \Closure(?array<array-key, mixed>, string): mixed>
     */
    private function handlers(RpcWorker $worker): array
    {
        $value = (new \ReflectionProperty(RpcWorker::class, 'handlers'))->getValue($worker);
        self::assertIsArray($value);

        /** @var array<string, \Closure(?array<array-key, mixed>, string): mixed> $value */
        return $value;
    }
}
