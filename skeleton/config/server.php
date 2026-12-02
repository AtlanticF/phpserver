<?php

declare(strict_types=1);

use {{namespace}}\AppWorker;

return [
    'log' => [
        'level' => 'info',
        'json' => false,
        'timezone' => 'UTC',
    ],
    'admin' => [
        'enabled' => true,
        'listen' => '127.0.0.1:9100',
        'metrics' => true,
    ],
    'workers' => [
        'App' => [
            'listen' => '127.0.0.1:9000',
            'worker_class' => AppWorker::class,
            'bootstrap' => dirname(__DIR__) . '/bootstrap.php',
            'child_count' => 2,
        ],
    ],
];
