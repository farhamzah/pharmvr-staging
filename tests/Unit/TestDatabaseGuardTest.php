<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\TestDatabaseGuard;

class TestDatabaseGuardTest extends TestCase
{
    public function test_it_accepts_only_the_complete_disposable_profile(): void
    {
        TestDatabaseGuard::assertSafeEnvironment(self::safeEnvironment());
        $this->addToAssertionCount(1);
    }

    #[DataProvider('unsafeConfigurations')]
    public function test_it_rejects_unsafe_environment_configuration(array $environment): void
    {
        $this->expectException(RuntimeException::class);
        TestDatabaseGuard::assertSafeEnvironment($environment);
    }

    #[DataProvider('unsafePreflightStates')]
    public function test_preflight_rejects_checkout_files_cache_and_environment_conflicts(array $override): void
    {
        $state = [
            'is_git_checkout' => true,
            'environment_files' => [],
            'config_cache_files' => [],
            'environment_sources' => ['process' => []],
            'phpunit_environment' => self::safeEnvironment(),
        ];

        $this->expectException(RuntimeException::class);
        TestDatabaseGuard::assertPreflightState(array_replace($state, $override));
    }

    #[DataProvider('unsafeResolvedConfigurations')]
    public function test_resolved_configuration_rejects_every_non_memory_connection(
        array $configuration,
        array $establishedConnections = []
    ): void {
        $this->expectException(RuntimeException::class);
        TestDatabaseGuard::assertResolvedConfiguration($configuration, $establishedConnections);
    }

    public function test_unsafe_resolved_configuration_is_rejected_before_the_connection_callback(): void
    {
        $called = false;
        $configuration = self::resolvedConfiguration();
        $configuration['database']['connections']['sqlite']['database'] = 'database/testing.sqlite';

        try {
            TestDatabaseGuard::verifyBeforeConnection(
                $configuration,
                [],
                function () use (&$called): void {
                    $called = true;
                }
            );
            $this->fail('Unsafe configuration should have failed closed.');
        } catch (RuntimeException) {
            $this->assertFalse($called);
        }
    }

    public function test_safe_resolved_configuration_allows_the_connection_callback(): void
    {
        $called = false;
        TestDatabaseGuard::verifyBeforeConnection(
            self::resolvedConfiguration(),
            [['driver' => 'sqlite', 'database' => ':memory:', 'url' => null]],
            function () use (&$called): void {
                $called = true;
            }
        );

        $this->assertTrue($called);
    }

    public static function unsafeConfigurations(): array
    {
        $safe = self::safeEnvironment();

        return [
            'non-testing environment' => [array_replace($safe, ['APP_ENV' => 'local'])],
            'persistent sqlite file' => [array_replace($safe, ['DB_DATABASE' => 'database/testing.sqlite'])],
            'mysql connection' => [array_replace($safe, ['DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'pharmvr_test'])],
            'persistent cache' => [array_replace($safe, ['CACHE_STORE' => 'database'])],
            'persistent session' => [array_replace($safe, ['SESSION_DRIVER' => 'database'])],
            'async queue' => [array_replace($safe, ['QUEUE_CONNECTION' => 'database'])],
            'network mailer' => [array_replace($safe, ['MAIL_MAILER' => 'smtp'])],
            'database url present' => [$safe + ['DB_URL' => 'mysql://invalid.invalid/blocked']],
            'named database host present' => [$safe + ['DB_ANALYTICS_HOST' => 'invalid.invalid']],
        ];
    }

    public static function unsafePreflightStates(): array
    {
        $safe = self::safeEnvironment();

        return [
            'not a git checkout' => [['is_git_checkout' => false]],
            'local env file' => [['environment_files' => ['C:/isolated/.env']]],
            'testing env file' => [['environment_files' => ['C:/isolated/.env.testing']]],
            'cached config' => [['config_cache_files' => ['C:/isolated/bootstrap/cache/config.php']]],
            'custom config cache path' => [['environment_sources' => ['process' => ['APP_CONFIG_CACHE' => 'C:/cached.php']]]],
            'process overrides database' => [['environment_sources' => ['process' => ['DB_CONNECTION' => 'mysql']]]],
            'server overrides application env' => [['environment_sources' => ['_SERVER' => ['APP_ENV' => 'production']]]],
            'extra process database url' => [['environment_sources' => ['process' => ['DB_REPORTING_URL' => 'mysql://invalid.invalid']]]],
            'extra env database host' => [['environment_sources' => ['_ENV' => ['DB_ANALYTICS_HOST' => 'invalid.invalid']]]],
            'unsafe phpunit value' => [['phpunit_environment' => array_replace($safe, ['DB_DATABASE' => 'testing.sqlite'])]],
        ];
    }

    public static function unsafeResolvedConfigurations(): array
    {
        $safe = self::resolvedConfiguration();
        $mysql = $safe;
        $mysql['database']['default'] = 'mysql';
        $mysql['database']['connections']['mysql'] = ['driver' => 'mysql', 'database' => 'test', 'url' => null];
        $fileSqlite = $safe;
        $fileSqlite['database']['connections']['sqlite']['database'] = 'database/testing.sqlite';
        $databaseCache = $safe;
        $databaseCache['cache']['default'] = 'database';

        return [
            'mysql default' => [$mysql],
            'sqlite file' => [$fileSqlite],
            'database cache' => [$databaseCache],
            'unsafe already established connection' => [$safe, [['driver' => 'mysql', 'database' => 'test', 'url' => null]]],
        ];
    }

    private static function safeEnvironment(): array
    {
        return [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
        ];
    }

    private static function resolvedConfiguration(): array
    {
        return [
            'app' => ['env' => 'testing'],
            'database' => [
                'default' => 'sqlite',
                'connections' => [
                    'sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'url' => null],
                ],
            ],
            'cache' => ['default' => 'array'],
            'session' => ['driver' => 'array'],
            'queue' => ['default' => 'sync'],
            'mail' => ['default' => 'array'],
        ];
    }
}
