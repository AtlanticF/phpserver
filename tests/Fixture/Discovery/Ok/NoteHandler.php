<?php

declare(strict_types=1);

namespace PhpServer\Tests\Fixture\Discovery\Ok;

abstract class NoteHandler
{
    /**
     * @param array<array-key, mixed>|null $params
     */
    public function read(?array $params, string $traceId): string
    {
        return 'no';
    }
}
