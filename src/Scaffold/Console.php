<?php

declare(strict_types=1);

namespace PhpServer\Scaffold;

/**
 * `bin/phpserver-init`. Scaffolds a new phpserver business service and installs dependencies.
 *
 * @internal
 */
final class Console
{
    public const int EXIT_OK = 0;

    public const int EXIT_ERROR = 1;

    public const int EXIT_USAGE = 64;

    public const string HELP = <<<'HELP'
        Usage:
          phpserver-init <directory> [options]

        Options:
          -h, --help                         Show this help and exit
          --name=<service>                   Service name in kebab-case (default: derived from directory)
          --package=<vendor/name>            Composer package name (default: app/<service>)
          --namespace=<Namespace>            Root PSR-4 namespace (default: App)
          --phpserver-version=<constraint>   atlanticf/phpserver version constraint (default: dev-main)
          --phpserver-repo=<url|path|none>   Composer repository for atlanticf/phpserver
                                             (default: https://github.com/AtlanticF/phpserver; "none" uses Packagist)
          --base-image=<image>               Default PHPSERVER_BASE_IMAGE in Dockerfile (default: php:8.4-cli-alpine)
          --no-install                       Generate project files without running composer install

        Exit codes:
          0   project created
          1   filesystem or composer error
          64  usage error

        HELP;

    public function __construct(
        private readonly Generator $generator = new Generator(),
    ) {}

    /**
     * @param list<string> $argv
     */
    public function run(array $argv): int
    {
        try {
            return $this->execute($argv);
        } catch (\InvalidArgumentException $exception) {
            fwrite(STDERR, 'phpserver-init: ' . $exception->getMessage() . "\n");

            return self::EXIT_USAGE;
        } catch (\Throwable $exception) {
            fwrite(STDERR, 'phpserver-init: ' . $exception->getMessage() . "\n");

            return self::EXIT_ERROR;
        }
    }

    /**
     * @param list<string> $argv
     */
    private function execute(array $argv): int
    {
        $parsed = $this->parse(array_slice($argv, 1));
        if ($parsed['help']) {
            fwrite(STDOUT, self::HELP);

            return self::EXIT_OK;
        }

        $config = $parsed['config'];
        $files = $this->generator->generate($config);
        fwrite(STDOUT, sprintf("Created %s (%d files)\n", $config->targetDir, count($files)));

        if ($config->install) {
            fwrite(STDOUT, "Installing Composer dependencies...\n");
            $this->generator->installDependencies($config);
        }

        fwrite(STDOUT, "\nNext steps:\n");
        fwrite(STDOUT, '  cd ' . $config->targetDir . "\n");
        if (!$config->install) {
            fwrite(STDOUT, "  composer install\n");
        }
        fwrite(STDOUT, "  # Host (Linux, PHP >= 8.3 with pcntl/posix/sockets):\n");
        fwrite(STDOUT, "  composer worker\n");
        fwrite(STDOUT, "  # Or Docker (no host PHP required):\n");
        fwrite(STDOUT, "  docker compose watch\n");

        return self::EXIT_OK;
    }

    /**
     * @param list<string> $args
     *
     * @return array{help: true, config: null}|array{help: false, config: ProjectConfig}
     */
    private function parse(array $args): array
    {
        $help = false;
        $serviceName = null;
        $packageName = null;
        $namespace = ProjectConfig::DEFAULT_NAMESPACE;
        $phpserverConstraint = ProjectConfig::DEFAULT_PHPSERVER_CONSTRAINT;
        $phpserverRepository = ProjectConfig::DEFAULT_PHPSERVER_REPOSITORY;
        $baseImage = ProjectConfig::DEFAULT_BASE_IMAGE;
        $install = true;
        $positionals = [];

        $count = count($args);
        for ($index = 0; $index < $count; ++$index) {
            $arg = $args[$index];
            if ($arg === '--') {
                for ($rest = $index + 1; $rest < $count; ++$rest) {
                    $positionals[] = $args[$rest];
                }
                break;
            }
            if ($arg === '-h' || $arg === '--help') {
                $help = true;
                continue;
            }
            if ($arg === '--no-install') {
                $install = false;
                continue;
            }
            if ($arg === '--name' || str_starts_with($arg, '--name=')) {
                $serviceName = $this->optionValue($args, $index, '--name');
                continue;
            }
            if ($arg === '--package' || str_starts_with($arg, '--package=')) {
                $packageName = $this->optionValue($args, $index, '--package');
                continue;
            }
            if ($arg === '--namespace' || str_starts_with($arg, '--namespace=')) {
                $namespace = $this->optionValue($args, $index, '--namespace');
                continue;
            }
            if ($arg === '--phpserver-version' || str_starts_with($arg, '--phpserver-version=')) {
                $phpserverConstraint = $this->optionValue($args, $index, '--phpserver-version');
                continue;
            }
            if ($arg === '--phpserver-repo' || str_starts_with($arg, '--phpserver-repo=')) {
                $repo = $this->optionValue($args, $index, '--phpserver-repo');
                $phpserverRepository = strtolower($repo) === 'none' ? null : $repo;
                continue;
            }
            if ($arg === '--base-image' || str_starts_with($arg, '--base-image=')) {
                $baseImage = $this->optionValue($args, $index, '--base-image');
                continue;
            }
            if (str_starts_with($arg, '-')) {
                throw new \InvalidArgumentException('unknown option ' . $arg);
            }
            $positionals[] = $arg;
        }

        if ($help) {
            return ['help' => true, 'config' => null];
        }
        if (count($positionals) !== 1 || $positionals[0] === '') {
            throw new \InvalidArgumentException('give exactly one target directory');
        }

        $targetDir = $positionals[0];
        $resolvedService = $serviceName ?? ProjectConfig::deriveServiceName($targetDir);
        $resolvedPackage = $packageName ?? ('app/' . $resolvedService);

        return [
            'help' => false,
            'config' => new ProjectConfig(
                targetDir: $targetDir,
                serviceName: $resolvedService,
                packageName: $resolvedPackage,
                namespace: $namespace,
                phpserverConstraint: $phpserverConstraint,
                phpserverRepository: $phpserverRepository,
                baseImage: $baseImage,
                install: $install,
            ),
        ];
    }

    /**
     * @param list<string> $args
     */
    private function optionValue(array $args, int &$index, string $name): string
    {
        $arg = $args[$index];
        $prefix = $name . '=';
        if (str_starts_with($arg, $prefix)) {
            $value = substr($arg, strlen($prefix));
            if ($value === '') {
                throw new \InvalidArgumentException($name . ' needs a value');
            }

            return $value;
        }
        ++$index;
        if (!isset($args[$index]) || str_starts_with($args[$index], '-')) {
            throw new \InvalidArgumentException($name . ' needs a value');
        }

        return $args[$index];
    }
}
