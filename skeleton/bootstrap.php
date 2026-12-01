<?php

declare(strict_types=1);

use {{namespace}}\AppWorker;
use {{namespace}}\Handler\PingHandler;

$ping = new PingHandler();

return static function (AppWorker $worker) use ($ping): void {
    $worker->on('Ping.say', $ping->say(...));
};
