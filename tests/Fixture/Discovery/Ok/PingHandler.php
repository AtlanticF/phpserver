<?php

declare(strict_types=1);

namespace PhpServer\Tests\Fixture\Discovery\Ok;

final class PingHandler
{
    /**
     * @param array<array-key, mixed>|null $params
     */
    public function say(?array $params, string $traceId): string
    {
        return 'pong';
    }

    /**
     * @param array<array-key, mixed> $params
     */
    public function raw(array $params, string $traceId): string
    {
        return 'skipped';
    }

    public function label(): string
    {
        return 'skipped';
    }
}
