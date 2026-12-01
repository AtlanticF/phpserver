<?php

declare(strict_types=1);

namespace PhpServer\Tests\Unit\Scaffold;

use PhpServer\Scaffold\ProjectConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProjectConfigTest extends TestCase
{
    public function testDeriveServiceNameNormalizesPathBasename(): void
    {
        self::assertSame('order-service', ProjectConfig::deriveServiceName('/tmp/Order_Service/'));
        self::assertSame('my-app-2', ProjectConfig::deriveServiceName('my.app 2'));
        self::assertSame('app-123service', ProjectConfig::deriveServiceName('123service'));
    }

    public function testValidCustomConfigConstructs(): void
    {
        $config = new ProjectConfig(
            targetDir: '/tmp/billing-rpc',
            serviceName: 'billing-rpc',
            packageName: 'acme/billing-rpc',
            namespace: 'Acme\\Billing',
            phpserverConstraint: '^1.1',
            phpserverRepository: null,
            baseImage: 'ghcr.io/atlanticf/phpserver-base:php8.4-alpine',
            install: false,
        );

        self::assertSame('billing-rpc', $config->serviceName);
        self::assertSame('acme/billing-rpc', $config->packageName);
        self::assertSame('Acme\\Billing', $config->namespace);
        self::assertNull($config->phpserverRepository);
        self::assertFalse($config->install);
    }

    /**
     * @return iterable<string, array{callable(): ProjectConfig}>
     */
    public static function invalidConfigs(): iterable
    {
        yield 'empty target dir' => [
            static fn(): ProjectConfig => new ProjectConfig('', 'order', 'app/order'),
        ];
        yield 'uppercase service name' => [
            static fn(): ProjectConfig => new ProjectConfig('/tmp/a', 'Order', 'app/order'),
        ];
        yield 'service name starts with digit' => [
            static fn(): ProjectConfig => new ProjectConfig('/tmp/a', '1order', 'app/order'),
        ];
        yield 'package without vendor' => [
            static fn(): ProjectConfig => new ProjectConfig('/tmp/a', 'order', 'order'),
        ];
        yield 'lowercase namespace' => [
            static fn(): ProjectConfig => new ProjectConfig('/tmp/a', 'order', 'app/order', 'app'),
        ];
        yield 'leading backslash namespace' => [
            static fn(): ProjectConfig => new ProjectConfig('/tmp/a', 'order', 'app/order', '\\App'),
        ];
        yield 'base image with whitespace' => [
            static fn(): ProjectConfig => new ProjectConfig(
                '/tmp/a',
                'order',
                'app/order',
                baseImage: 'php:8.4 alpine',
            ),
        ];
    }

    /**
     * @param callable(): ProjectConfig $factory
     */
    #[DataProvider('invalidConfigs')]
    public function testInvalidConfigThrowsInvalidArgumentException(callable $factory): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $factory();
    }
}
