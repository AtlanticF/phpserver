<?php

declare(strict_types=1);

namespace PhpServer\Worker;

/**
 * Registers handler methods by scanning a directory.
 *
 * A public method is a handler when it is declared on that class and its
 * signature is `(?array $params, string $traceId)`. `PingHandler::say` is
 * registered as `Ping.say`. A trailing `Handler` or `Api` is removed from the
 * class name. The class must be constructable with no arguments.
 *
 * The scan runs when the worker process starts. Call it from bootstrap.
 *
 * @api
 */
final class HandlerDiscovery
{
    public static function register(RpcWorker $worker, string $directory, string $namespace): void
    {
        $root = rtrim($directory, "/\\");
        if ($root === '' || !is_dir($root)) {
            throw new \RuntimeException('handler directory is not a directory: ' . $directory);
        }
        $prefix = trim($namespace, '\\');
        if ($prefix === '') {
            throw new \InvalidArgumentException('handler namespace must not be empty');
        }

        /** @var array<string, \Closure(?array<array-key, mixed>, string): mixed> $handlers */
        $handlers = [];
        /** @var array<string, string> $owners */
        $owners = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile() || !str_ends_with($file->getFilename(), '.php')) {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($root) + 1);
            $relative = substr(str_replace('\\', '/', $relative), 0, -4);
            $class = $prefix . '\\' . str_replace('/', '\\', $relative);
            if (!class_exists($class)) {
                throw new \RuntimeException('handler file is not autoloadable: ' . $class);
            }
            $reflection = new \ReflectionClass($class);
            if ($reflection->isAbstract() || !$reflection->isInstantiable()) {
                continue;
            }
            $constructor = $reflection->getConstructor();
            if ($constructor instanceof \ReflectionMethod && $constructor->getNumberOfRequiredParameters() > 0) {
                throw new \RuntimeException('handler constructor must not require arguments: ' . $class);
            }
            $instance = $reflection->newInstance();
            $name = self::serviceName($reflection->getShortName());
            foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== $class || !self::isHandler($method)) {
                    continue;
                }
                $rpc = $name . '.' . $method->getName();
                if (isset($handlers[$rpc])) {
                    throw new \RuntimeException(
                        'duplicate handler method ' . $rpc . ' from ' . $owners[$rpc] . ' and ' . $class,
                    );
                }
                $handlers[$rpc] = $method->getClosure($instance);
                $owners[$rpc] = $class;
            }
        }

        ksort($handlers);
        foreach ($handlers as $rpc => $handler) {
            $worker->on($rpc, $handler);
        }
    }

    private static function serviceName(string $short): string
    {
        foreach (['Handler', 'Api'] as $suffix) {
            if (str_ends_with($short, $suffix) && strlen($short) > strlen($suffix)) {
                return substr($short, 0, -strlen($suffix));
            }
        }

        return $short;
    }

    private static function isHandler(\ReflectionMethod $method): bool
    {
        if ($method->isStatic() || $method->isConstructor() || str_starts_with($method->getName(), '__')) {
            return false;
        }
        $params = $method->getParameters();
        if (count($params) !== 2) {
            return false;
        }
        $paramsType = $params[0]->getType();
        $traceType = $params[1]->getType();
        if (!$paramsType instanceof \ReflectionNamedType || !$traceType instanceof \ReflectionNamedType) {
            return false;
        }

        return $paramsType->getName() === 'array'
            && $paramsType->allowsNull()
            && $traceType->getName() === 'string'
            && !$traceType->allowsNull();
    }
}
