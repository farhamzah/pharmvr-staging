<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Tests\Support\TestDatabaseGuard;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $projectRoot = dirname(__DIR__);
        TestDatabaseGuard::assertProjectPreflight($projectRoot);

        $app = require $projectRoot.'/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        $databaseManager = $app->make('db');
        $establishedConnections = [];
        foreach ($databaseManager->getConnections() as $connection) {
            $establishedConnections[] = $connection->getConfig();
        }

        TestDatabaseGuard::assertResolvedConfiguration(
            $app->make('config')->all(),
            $establishedConnections
        );

        return $app;
    }

    protected function setUp(): void
    {
        TestDatabaseGuard::assertProjectPreflight(dirname(__DIR__));

        parent::setUp();

        Http::preventStrayRequests();
        $this->withoutVite();
    }
}
