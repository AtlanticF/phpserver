<?php

declare(strict_types=1);

namespace PhpServer\Tests\Fixture\Discovery\NeedsArgs;

final class PaidHandler
{
    public function __construct(private string $token) {}

    /**
     * @param array<array-key, mixed>|null $params
     */
    public function pay(?array $params, string $traceId): string
    {
        return $this->token;
    }
}
