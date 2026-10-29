<?php

// Test-only adapter for the existing, read-only dependency directory junction.
// Rebind project classes: Composer's generated maps belong to the original Q checkout.
$experimentRoot = dirname(__DIR__, 3);
require_once $experimentRoot.'/tests/Support/TestDatabaseGuard.php';
\Tests\Support\TestDatabaseGuard::assertProjectPreflight($experimentRoot);
$loader = require $experimentRoot.'/vendor/autoload.php';
$oldRoot = dirname(realpath($experimentRoot.'/vendor'));
$oldPrefix = str_replace('\\', '/', $oldRoot).'/';
$map = [];
foreach ($loader->getClassMap() as $class => $file) {
    $normalized = str_replace('\\', '/', realpath($file) ?: $file);
    if (str_starts_with($normalized, $oldPrefix) && !str_starts_with($normalized, $oldPrefix.'vendor/')) {
        $map[$class] = $experimentRoot.'/'.substr($normalized, strlen($oldPrefix));
    }
}
$loader->addClassMap($map);
foreach (['App\\' => 'app', 'Tests\\' => 'tests', 'Database\\Factories\\' => 'database/factories', 'Database\\Seeders\\' => 'database/seeders'] as $prefix => $directory) {
    $loader->setPsr4($prefix, [$experimentRoot.'/'.$directory]);
}
foreach ([\App\Services\AuthService::class, \App\Models\User::class, \Tests\TestCase::class] as $class) {
    $resolved = str_replace('\\', '/', (new ReflectionClass($class))->getFileName());
    if (!str_starts_with($resolved, str_replace('\\', '/', realpath($experimentRoot)).'/')) {
        throw new RuntimeException('Experiment class resolved outside isolated worktree: '.$class.' at '.$resolved);
    }
}
