<?php

declare(strict_types=1);

namespace PhpServer\Tests\Unit\Scaffold;

use PhpServer\Scaffold\Generator;
use PhpServer\Scaffold\ProjectConfig;
use PHPUnit\Framework\TestCase;

final class GeneratorTest extends TestCase
{
    /** @var list<string> */
    private array $cleanup = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $dir) {
            self::removeTree($dir);
        }
        $this->cleanup = [];
    }

    public function testGeneratesAllFilesWithoutLeftoverPlaceholders(): void
    {
        $target = $this->tempDir('gen-basic');
        $config = new ProjectConfig(
            targetDir: $target,
            serviceName: 'billing-rpc',
            packageName: 'acme/billing-rpc',
            namespace: 'Zeta\\Billing',
            phpserverConstraint: '^1.1',
            phpserverRepository: null,
            baseImage: 'ghcr.io/atlanticf/phpserver-base:php8.4-alpine',
            install: false,
        );

        $files = (new Generator())->generate($config);

        self::assertContains('composer.json', $files);
        self::assertContains('Dockerfile', $files);
        self::assertContains('compose.yaml', $files);
        self::assertContains('bootstrap.php', $files);
        self::assertContains('config/server.php', $files);
        self::assertContains('src/AppWorker.php', $files);
        self::assertContains('src/Handler/PingHandler.php', $files);
        self::assertContains('tests/Unit/Handler/PingHandlerTest.php', $files);
        self::assertContains('deploy/k8s/deployment.yaml', $files);
        self::assertContains('deploy/k8s/service.yaml', $files);

        foreach ($files as $relative) {
            $contents = file_get_contents($target . '/' . $relative);
            self::assertIsString($contents);
            self::assertStringNotContainsString('{{', $contents, 'Unreplaced placeholder in ' . $relative);
            self::assertStringNotContainsString('}}', $contents, 'Unreplaced placeholder in ' . $relative);
        }

        /** @var array<string, mixed> $composer */
        $composer = json_decode((string) file_get_contents($target . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('acme/billing-rpc', $composer['name']);
        self::assertSame('project', $composer['type']);
        self::assertArrayNotHasKey('repositories', $composer);
        self::assertArrayHasKey('autoload', $composer);
        self::assertIsArray($composer['autoload']);
        self::assertSame(['Zeta\\Billing\\' => 'src/'], $composer['autoload']['psr-4'] ?? null);
        self::assertArrayHasKey('autoload-dev', $composer);
        self::assertIsArray($composer['autoload-dev']);
        self::assertSame(['Zeta\\Billing\\Tests\\' => 'tests/'], $composer['autoload-dev']['psr-4'] ?? null);

        $dockerfile = (string) file_get_contents($target . '/Dockerfile');
        self::assertStringContainsString(
            'ARG PHPSERVER_BASE_IMAGE=ghcr.io/atlanticf/phpserver-base:php8.4-alpine',
            $dockerfile,
        );

        // Imports in PingHandlerTest must be alphabetically sorted even when custom namespace starts with Z.
        $testFile = (string) file_get_contents($target . '/tests/Unit/Handler/PingHandlerTest.php');
        self::assertStringContainsString(
            "use PhpServer\\Exception\\BusinessException;\nuse PHPUnit\\Framework\\TestCase;\nuse Zeta\\Billing\\Handler\\PingHandler;",
            $testFile,
        );
    }

    public function testLocalDirectoryRepositoryConfiguresPathRepository(): void
    {
        $target = $this->tempDir('gen-path-repo');
        $repoRoot = dirname(__DIR__, 3);
        $config = new ProjectConfig(
            targetDir: $target,
            serviceName: 'local-svc',
            packageName: 'app/local-svc',
            phpserverRepository: $repoRoot,
            install: false,
        );

        (new Generator())->generate($config);

        /** @var array<string, mixed> $composer */
        $composer = json_decode((string) file_get_contents($target . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([
            [
                'type' => 'path',
                'url' => realpath($repoRoot),
                'options' => [
                    'symlink' => false,
                    'versions' => [
                        'atlanticf/phpserver' => ProjectConfig::DEFAULT_PHPSERVER_CONSTRAINT,
                    ],
                ],
            ],
        ], $composer['repositories'] ?? null);
    }

    public function testUrlRepositoryConfiguresVcsRepository(): void
    {
        $target = $this->tempDir('gen-vcs-repo');
        $config = new ProjectConfig(
            targetDir: $target,
            serviceName: 'vcs-svc',
            packageName: 'app/vcs-svc',
            install: false,
        );

        (new Generator())->generate($config);

        /** @var array<string, mixed> $composer */
        $composer = json_decode((string) file_get_contents($target . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([
            [
                'type' => 'vcs',
                'url' => ProjectConfig::DEFAULT_PHPSERVER_REPOSITORY,
            ],
        ], $composer['repositories'] ?? null);
    }

    public function testRejectsNonEmptyTargetDirectory(): void
    {
        $target = $this->tempDir('gen-non-empty');
        mkdir($target, 0o755, true);
        file_put_contents($target . '/keep.txt', 'hello');

        $config = new ProjectConfig(
            targetDir: $target,
            serviceName: 'demo',
            packageName: 'app/demo',
            install: false,
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('not empty');

        (new Generator())->generate($config);
    }

    private function tempDir(string $prefix): string
    {
        $path = sys_get_temp_dir() . '/phpserver-' . $prefix . '-' . bin2hex(random_bytes(6));
        $this->cleanup[] = $path;

        return $path;
    }

    private static function removeTree(string $path): void
    {
        if (!file_exists($path)) {
            return;
        }
        if (is_file($path) || is_link($path)) {
            @unlink($path);

            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $item) {
            if (!$item instanceof \SplFileInfo) {
                continue;
            }
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($path);
    }
}
