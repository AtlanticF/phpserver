<?php

declare(strict_types=1);

use PhpServer\Worker\HandlerDiscovery;
use {{namespace}}\AppWorker;

return static function (AppWorker $worker): void {
    HandlerDiscovery::register($worker, __DIR__ . '/src/Handler', '{{namespace}}\\Handler');
};
