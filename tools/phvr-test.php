<?php

declare(strict_types=1);

use Tests\Support\TestDatabaseGuard;

$projectRoot = realpath(dirname(__DIR__));
if ($projectRoot === false) {
    fwrite(STDERR, "PHVR test preflight failed: project root is unavailable.\n");
    exit(2);
}

require $projectRoot.'/vendor/autoload.php';

try {
    TestDatabaseGuard::assertProjectPreflight($projectRoot);
} catch (Throwable $exception) {
    fwrite(STDERR, "PHVR test preflight failed: {$exception->getMessage()}\n");
    exit(2);
}

$command = escapeshellarg(PHP_BINARY).' '.escapeshellarg($projectRoot.'/vendor/bin/phpunit');
foreach (array_slice($argv, 1) as $argument) {
    $command .= ' '.escapeshellarg($argument);
}

passthru($command, $exitCode);
exit($exitCode);
