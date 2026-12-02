<?php

declare(strict_types=1);

namespace PhpServer\Tests\Fixture\Discovery\Clash;

final class PingHandler
{
    /**
     * @param array<array-key, mixed>|null $params
     */
    public function say(?array $params, string $traceId): string
    {
        return 'a';
    }
}
