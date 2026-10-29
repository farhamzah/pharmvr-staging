<?php

require __DIR__.'/offline-bootstrap.php';
chdir($experimentRoot);
if (($argv[1] ?? '') === 'runtime') {
    $origins = [];
    foreach ([\App\Services\AuthService::class, \App\Http\Middleware\EnsureActiveApiAccount::class, \App\Models\User::class, \Tests\TestCase::class] as $class) {
        $origins[$class] = (new ReflectionClass($class))->getFileName();
    }
    echo json_encode(['php' => PHP_VERSION, 'ini_loaded' => php_ini_loaded_file(),
        'pdo_drivers' => PDO::getAvailableDrivers(), 'extensions' => get_loaded_extensions(),
        'allow_url_fopen' => ini_get('allow_url_fopen'), 'disable_functions' => ini_get('disable_functions'),
        'class_origins' => $origins, 'installed' => [
            'laravel/framework' => \Composer\InstalledVersions::getPrettyVersion('laravel/framework'),
            'laravel/sanctum' => \Composer\InstalledVersions::getPrettyVersion('laravel/sanctum'),
            'phpunit/phpunit' => \Composer\InstalledVersions::getPrettyVersion('phpunit/phpunit'),
        ]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
    exit(0);
}
if (($argv[1] ?? '') === 'routes') {
    $app = require $experimentRoot.'/bootstrap/app.php';
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    \Tests\Support\TestDatabaseGuard::assertResolvedConfiguration($app['config']->all());
    $routes = [];
    foreach ($app['router']->getRoutes() as $route) {
        $routes[] = ['uri' => $route->uri(), 'methods' => $route->methods(), 'action' => $route->getActionName(),
            'middleware' => $route->gatherMiddleware(), 'excluded' => $route->excludedMiddleware(),
            'resolved' => $app['router']->gatherRouteMiddleware($route),
            'resolved_without_exclusions' => $app['router']->resolveMiddleware($route->gatherMiddleware(), [])];
    }
    echo json_encode($routes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
    exit(0);
}
exit((new \PHPUnit\TextUI\Application())->run([
    $argv[0], '--configuration', $experimentRoot.'/phpunit.xml',
    '--bootstrap', __DIR__.'/offline-bootstrap.php', '--do-not-cache-result',
    ...array_slice($argv, 1),
]));
