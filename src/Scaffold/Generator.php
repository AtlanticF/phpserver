<?php

declare(strict_types=1);

namespace PhpServer\Scaffold;

/**
 * Renders the project skeleton into a target directory and optionally runs `composer install`.
 *
 * @internal
 */
final class Generator
{
    private readonly string $skeletonDir;

    public function __construct(?string $skeletonDir = null)
    {
        $this->skeletonDir = $skeletonDir ?? dirname(__DIR__, 2) . '/skeleton';
    }

    /**
     * @return list<string> relative paths of generated files
     */
    public function generate(ProjectConfig $config): array
    {
        if (!is_dir($this->skeletonDir)) {
            throw new \RuntimeException('skeleton directory not found: ' . $this->skeletonDir);
        }

        $targetDir = $config->targetDir;
        $this->prepareTargetDirectory($targetDir);

        $replacements = $this->replacements($config);
        $generated = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->skeletonDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $item) {
            if (!$item instanceof \SplFileInfo) {
                continue;
            }
            $sourcePath = $item->getPathname();
            $relative = substr($sourcePath, strlen($this->skeletonDir) + 1);
            $relative = str_replace('\\', '/', $relative);
            $destPath = $targetDir . DIRECTORY_SEPARATOR . $relative;

            if ($item->isDir()) {
                if (!is_dir($destPath) && !mkdir($destPath, 0o755, true) && !is_dir($destPath)) {
                    throw new \RuntimeException('cannot create directory: ' . $destPath);
                }
                continue;
            }

            $parent = dirname($destPath);
            if (!is_dir($parent) && !mkdir($parent, 0o755, true) && !is_dir($parent)) {
                throw new \RuntimeException('cannot create directory: ' . $parent);
            }

            $contents = file_get_contents($sourcePath);
            if (!is_string($contents)) {
                throw new \RuntimeException('cannot read skeleton file: ' . $sourcePath);
            }

            $rendered = strtr($contents, $replacements);
            if (str_ends_with($relative, '.php')) {
                $rendered = self::sortPhpImports($rendered);
            }

            if (file_put_contents($destPath, $rendered) === false) {
                throw new \RuntimeException('cannot write file: ' . $destPath);
            }
            $perms = $item->getPerms();
            if (($perms & 0o111) !== 0) {
                @chmod($destPath, 0o755);
            }

            $generated[] = $relative;
        }

        sort($generated);

        return $generated;
    }

    /**
     * @param resource|null $stdout
     * @param resource|null $stderr
     */
    public function installDependencies(
        ProjectConfig $config,
        mixed $stdout = null,
        mixed $stderr = null,
    ): void {
        $command = [
            $config->composerBin,
            'install',
            '--no-interaction',
            '--prefer-dist',
            '--no-progress',
        ];

        $descriptors = [
            0 => ['file', '/dev/null', 'r'],
            1 => is_resource($stdout) ? $stdout : (defined('STDOUT') ? STDOUT : ['file', '/dev/null', 'w']),
            2 => is_resource($stderr) ? $stderr : (defined('STDERR') ? STDERR : ['file', '/dev/null', 'w']),
        ];

        $pipes = [];
        $process = @proc_open($command, $descriptors, $pipes, $config->targetDir);
        if (!is_resource($process)) {
            throw new \RuntimeException('failed to launch ' . $config->composerBin . ' install');
        }

        $exitCode = proc_close($process);
        if ($exitCode !== 0) {
            throw new \RuntimeException('composer install failed with exit code ' . $exitCode);
        }
    }

    private function prepareTargetDirectory(string $targetDir): void
    {
        if (file_exists($targetDir)) {
            if (!is_dir($targetDir)) {
                throw new \RuntimeException('target path exists and is not a directory: ' . $targetDir);
            }
            $entries = scandir($targetDir);
            if (!is_array($entries)) {
                throw new \RuntimeException('cannot read target directory: ' . $targetDir);
            }
            $nonDots = array_values(array_diff($entries, ['.', '..']));
            if ($nonDots !== []) {
                throw new \RuntimeException('target directory is not empty: ' . $targetDir);
            }

            return;
        }

        if (!mkdir($targetDir, 0o755, true) && !is_dir($targetDir)) {
            throw new \RuntimeException('cannot create target directory: ' . $targetDir);
        }
    }

    /**
     * @return array<string, string>
     */
    private function replacements(ProjectConfig $config): array
    {
        return [
            '{{service_name}}' => $config->serviceName,
            '{{package_name}}' => $config->packageName,
            '{{namespace}}' => $config->namespace,
            '{{namespace_json}}' => str_replace('\\', '\\\\', $config->namespace),
            '{{phpserver_constraint}}' => $config->phpserverConstraint,
            '{{repositories_section}}' => $this->repositoriesSection(
                $config->phpserverRepository,
                $config->phpserverConstraint,
            ),
            '{{base_image}}' => $config->baseImage,
        ];
    }

    private function repositoriesSection(?string $repository, string $constraint): string
    {
        if ($repository === null) {
            return '';
        }

        $resolvedPath = realpath($repository);
        if ($resolvedPath !== false && is_dir($resolvedPath)) {
            $pathVersion = str_starts_with($constraint, 'dev-') ? $constraint : ProjectConfig::DEFAULT_PHPSERVER_CONSTRAINT;
            $entry = [
                'type' => 'path',
                'url' => $resolvedPath,
                'options' => [
                    'symlink' => false,
                    'versions' => [
                        'atlanticf/phpserver' => $pathVersion,
                    ],
                ],
            ];
        } else {
            $entry = [
                'type' => 'vcs',
                'url' => $repository,
            ];
        }

        $encoded = json_encode([$entry], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $indented = str_replace("\n", "\n    ", $encoded);

        return '"repositories": ' . $indented . ",\n    ";
    }

    private static function sortPhpImports(string $source): string
    {
        $lines = explode("\n", $source);
        $count = count($lines);
        $index = 0;

        while ($index < $count) {
            if (!self::isSimpleUseLine($lines[$index])) {
                ++$index;
                continue;
            }
            $start = $index;
            while ($index < $count && self::isSimpleUseLine($lines[$index])) {
                ++$index;
            }
            if ($index - $start > 1) {
                $block = array_slice($lines, $start, $index - $start);
                usort($block, static fn(string $a, string $b): int => strcasecmp($a, $b));
                array_splice($lines, $start, $index - $start, $block);
            }
        }

        return implode("\n", $lines);
    }

    private static function isSimpleUseLine(string $line): bool
    {
        return preg_match('/^use [A-Za-z_][A-Za-z0-9_\\\\]*;$/', $line) === 1;
    }
}
