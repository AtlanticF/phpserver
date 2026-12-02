<?php

declare(strict_types=1);

namespace {{namespace}}\Handler;

use PhpServer\Exception\AgentError;
use PhpServer\Exception\BusinessException;

final class PingHandler
{
    /**
     * @param array<array-key, mixed>|null $params
     *
     * @return array{service: string, pong: string, trace_id: string}
     */
    public function say(?array $params, string $traceId): array
    {
        $message = $this->extractMessage($params);
        if ($message === '') {
            throw new BusinessException(new AgentError(
                code: 1001,
                message: 'Message must not be empty',
                reason: 'EMPTY_MESSAGE',
                domain: '{{service_name}}',
                param: 'message',
                hint: 'Pass a non-empty message string.',
            ));
        }

        return [
            'service' => '{{service_name}}',
            'pong' => $message,
            'trace_id' => $traceId,
        ];
    }

    /**
     * @param array<array-key, mixed>|null $params
     */
    private function extractMessage(?array $params): string
    {
        if ($params === null || $params === []) {
            return 'pong';
        }

        $raw = array_is_list($params) ? ($params[0] ?? '') : ($params['message'] ?? '');

        return is_scalar($raw) ? trim((string) $raw) : '';
    }
}
