<?php

namespace Tests\Support;

use RuntimeException;

final class TestDatabaseGuard
{
    private const EXPECTED_ENVIRONMENT = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => ':memory:',
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
        'MAIL_MAILER' => 'array',
    ];

    /** @param array<string, mixed> $environment */
    public static function assertSafeEnvironment(array $environment): void
    {
        foreach (self::EXPECTED_ENVIRONMENT as $key => $expected) {
            if ((string) ($environment[$key] ?? '') !== $expected) {
                throw new RuntimeException("Unsafe test database configuration: {$key} is not approved.");
            }
        }

        foreach ($environment as $key => $value) {
            if (is_string($key)
                && str_starts_with($key, 'DB_')
                && ! in_array($key, ['DB_CONNECTION', 'DB_DATABASE'], true)
                && trim((string) $value) !== '') {
                throw new RuntimeException('Unsafe test database configuration: additional database settings are not allowed.');
            }
        }
    }

    public static function assertProjectPreflight(string $projectRoot): void
    {
        $root = realpath($projectRoot);
        if ($root === false) {
            throw new RuntimeException('Unsafe test runner: project root cannot be resolved.');
        }

        $phpunitPath = $root.DIRECTORY_SEPARATOR.'phpunit.xml';
        $gitPath = $root.DIRECTORY_SEPARATOR.'.git';
        $phpunitEnvironment = self::phpunitEnvironment($phpunitPath);
        $environmentFiles = array_values(array_filter([
            $root.DIRECTORY_SEPARATOR.'.env',
            $root.DIRECTORY_SEPARATOR.'.env.testing',
        ], 'is_file'));
        $configCacheFiles = array_values(array_filter([
            $root.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'cache'.DIRECTORY_SEPARATOR.'config.php',
        ], 'is_file'));

        self::assertPreflightState([
            'is_git_checkout' => is_file($gitPath) || is_dir($gitPath),
            'environment_files' => $environmentFiles,
            'config_cache_files' => $configCacheFiles,
            'environment_sources' => self::environmentSources(),
            'phpunit_environment' => $phpunitEnvironment,
        ]);
    }

    /** @param array<string, mixed> $state */
    public static function assertPreflightState(array $state): void
    {
        if (($state['is_git_checkout'] ?? false) !== true) {
            throw new RuntimeException('Unsafe test runner: checkout identity is not verifiable.');
        }

        if (($state['environment_files'] ?? []) !== []) {
            throw new RuntimeException('Unsafe test runner: local environment files are not allowed.');
        }

        if (($state['config_cache_files'] ?? []) !== []) {
            throw new RuntimeException('Unsafe test runner: cached Laravel configuration is not allowed.');
        }

        $sources = $state['environment_sources'] ?? [];
        $phpunitEnvironment = $state['phpunit_environment'] ?? [];
        self::assertSafeEnvironmentSources($sources, $phpunitEnvironment);
    }

    /**
     * @param array<string, array<string, mixed>> $sources
     * @param array<string, mixed> $phpunitEnvironment
     */
    public static function assertSafeEnvironmentSources(array $sources, array $phpunitEnvironment): void
    {
        foreach (self::EXPECTED_ENVIRONMENT as $key => $expected) {
            if ((string) ($phpunitEnvironment[$key] ?? '') !== $expected) {
                throw new RuntimeException("Unsafe test runner: phpunit.xml must set {$key} to the approved value.");
            }
        }

        foreach ($sources as $source) {
            foreach ($source as $key => $value) {
                if (! is_string($key)
                    || ! is_scalar($value)
                    || $value === false
                    || trim((string) $value) === '') {
                    continue;
                }

                if ($key === 'APP_CONFIG_CACHE') {
                    throw new RuntimeException('Unsafe test runner: APP_CONFIG_CACHE override is not allowed.');
                }

                if (array_key_exists($key, self::EXPECTED_ENVIRONMENT)
                    && (string) $value !== self::EXPECTED_ENVIRONMENT[$key]) {
                    throw new RuntimeException("Unsafe test runner: conflicting {$key} source.");
                }

                if (str_starts_with($key, 'DB_')
                    && ! in_array($key, ['DB_CONNECTION', 'DB_DATABASE'], true)) {
                    throw new RuntimeException('Unsafe test runner: additional database configuration is not allowed.');
                }
            }
        }

        self::assertSafeEnvironment($phpunitEnvironment);
    }

    /**
     * @param array<string, mixed> $configuration
     * @param array<string, array<string, mixed>> $establishedConnections
     */
    public static function assertResolvedConfiguration(
        array $configuration,
        array $establishedConnections = []
    ): void {
        $default = $configuration['database']['default'] ?? null;
        $connection = $configuration['database']['connections'][$default] ?? [];

        if (($configuration['app']['env'] ?? null) !== 'testing'
            || $default !== 'sqlite'
            || ($connection['driver'] ?? null) !== 'sqlite'
            || ($connection['database'] ?? null) !== ':memory:'
            || trim((string) ($connection['url'] ?? '')) !== ''
            || ($configuration['cache']['default'] ?? null) !== 'array'
            || ($configuration['session']['driver'] ?? null) !== 'array'
            || ($configuration['queue']['default'] ?? null) !== 'sync'
            || ($configuration['mail']['default'] ?? null) !== 'array') {
            throw new RuntimeException('Unsafe resolved test configuration.');
        }

        foreach ($establishedConnections as $established) {
            if (($established['driver'] ?? null) !== 'sqlite'
                || ($established['database'] ?? null) !== ':memory:'
                || trim((string) ($established['url'] ?? '')) !== '') {
                throw new RuntimeException('Unsafe established database connection detected.');
            }
        }
    }

    public static function verifyBeforeConnection(
        array $configuration,
        array $establishedConnections,
        callable $connectionOperation
    ): mixed {
        self::assertResolvedConfiguration($configuration, $establishedConnections);

        return $connectionOperation();
    }

    /** @return array<string, array<string, mixed>> */
    public static function environmentSources(): array
    {
        $process = getenv();

        return [
            'process' => is_array($process) ? $process : [],
            '_ENV' => $_ENV,
            '_SERVER' => $_SERVER,
        ];
    }

    /** @return array<string, string> */
    private static function phpunitEnvironment(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException('Unsafe test runner: phpunit.xml is missing.');
        }

        $xml = simplexml_load_file($path);
        if ($xml === false) {
            throw new RuntimeException('Unsafe test runner: phpunit.xml cannot be parsed.');
        }

        $environment = [];
        foreach ($xml->php->env as $entry) {
            $environment[(string) $entry['name']] = (string) $entry['value'];
        }

        return $environment;
    }
}
