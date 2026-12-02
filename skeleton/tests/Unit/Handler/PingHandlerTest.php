<?php

declare(strict_types=1);

namespace {{namespace}}\Tests\Unit\Handler;

use {{namespace}}\Handler\PingHandler;
use PhpServer\Exception\BusinessException;
use PHPUnit\Framework\TestCase;

final class PingHandlerTest extends TestCase
{
    public function testSayReturnsMessageAndTraceId(): void
    {
        $handler = new PingHandler();

        self::assertSame(
            [
                'service' => '{{service_name}}',
                'pong' => 'hello',
                'trace_id' => 'trace-1',
            ],
            $handler->say(['message' => 'hello'], 'trace-1'),
        );
    }

    public function testSayDefaultsToPongWhenParamsEmpty(): void
    {
        $handler = new PingHandler();

        self::assertSame(
            [
                'service' => '{{service_name}}',
                'pong' => 'pong',
                'trace_id' => 'trace-2',
            ],
            $handler->say([], 'trace-2'),
        );
    }

    public function testSayRejectsBlankMessageWithBusinessException(): void
    {
        $handler = new PingHandler();

        try {
            $handler->say(['message' => '   '], 'trace-3');
            self::fail('Expected BusinessException');
        } catch (BusinessException $exception) {
            $error = $exception->agentError();
            self::assertSame(1001, $error->code);
            self::assertSame('EMPTY_MESSAGE', $error->reason);
            self::assertSame('message', $error->param);
        }
    }
}
