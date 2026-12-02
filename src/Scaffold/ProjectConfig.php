<?php

declare(strict_types=1);

namespace PhpServer\Scaffold;

/**
 * Validated inputs for scaffolding a business service project.
 *
 * @internal
 */
final readonly class ProjectConfig
{
    public const string DEFAULT_NAMESPACE = 'App';

    public const string DEFAULT_PHPSERVER_CONSTRAINT = 'dev-main';

    public const string DEFAULT_PHPSERVER_REPOSITORY = 'https://github.com/AtlanticF/phpserver';

    public const string DEFAULT_BASE_IMAGE = 'php:8.4-cli-alpine';

    public const string DEFAULT_COMPOSER_BIN = 'composer';

    public function __construct(
        public string $targetDir,
        public string $serviceName,
        public string $packageName,
        public string $namespace = self::DEFAULT_NAMESPACE,
        public string $phpserverConstraint = self::DEFAULT_PHPSERVER_CONSTRAINT,
        public ?string $phpserverRepository = self::DEFAULT_PHPSERVER_REPOSITORY,
        public string $baseImage = self::DEFAULT_BASE_IMAGE,
        public bool $install = true,
        public string $composerBin = self::DEFAULT_COMPOSER_BIN,
    ) {
        if (trim($targetDir) === '' || strpbrk($targetDir, "\r\n") !== false) {
            throw new \InvalidArgumentException('target directory must be a non-empty single-line path');
        }
        if (preg_match('/^[a-z][a-z0-9-]{0,62}$/', $serviceName) !== 1) {
            throw new \InvalidArgumentException(
                'service name must match [a-z][a-z0-9-]{0,62} (kebab-case)',
            );
        }
        if (preg_match('/^[a-z0-9](?:[_.-]?[a-z0-9]+)*\/[a-z0-9](?:[_.-]?[a-z0-9]+)*$/', $packageName) !== 1) {
            throw new \InvalidArgumentException(
                'package name must be a valid Composer name such as app/' . $serviceName,
            );
        }
        if (!self::isValidNamespace($namespace)) {
            throw new \InvalidArgumentException(
                'namespace must be a valid PSR-4 PHP namespace such as App or Acme\\Order',
            );
        }
        if (trim($phpserverConstraint) === '' || strpbrk($phpserverConstraint, "\r\n") !== false) {
            throw new \InvalidArgumentException('phpserver version constraint must be a non-empty single line');
        }
        if ($phpserverRepository !== null && (trim($phpserverRepository) === '' || strpbrk($phpserverRepository, "\r\n") !== false)) {
            throw new \InvalidArgumentException('phpserver repository must be a non-empty single line or none');
        }
        if (trim($baseImage) === '' || preg_match('/\s/', $baseImage) === 1) {
            throw new \InvalidArgumentException('base image must be a valid Docker image reference without whitespace');
        }
        if (trim($composerBin) === '' || strpbrk($composerBin, "\r\n") !== false) {
            throw new \InvalidArgumentException('composer binary must be a non-empty single line');
        }
    }

    public static function deriveServiceName(string $targetDir): string
    {
        $trimmed = rtrim($targetDir, "/\\");
        if ($trimmed === '' || $trimmed === '.') {
            $cwd = getcwd();
            $trimmed = is_string($cwd) ? $cwd : 'phpserver-app';
        }
        $base = basename($trimmed);
        $slug = strtolower($base);
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');
        if ($slug === '' || preg_match('/^[a-z]/', $slug) !== 1) {
            $slug = 'app-' . ($slug !== '' ? $slug : 'service');
        }

        return substr($slug, 0, 63);
    }

    private static function isValidNamespace(string $namespace): bool
    {
        if ($namespace === '' || str_starts_with($namespace, '\\') || str_ends_with($namespace, '\\')) {
            return false;
        }
        foreach (explode('\\', $namespace) as $segment) {
            if (preg_match('/^[A-Z][A-Za-z0-9_]*$/', $segment) !== 1) {
                return false;
            }
        }

        return true;
    }
}
