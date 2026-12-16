<?php

declare(strict_types=1);
use Vconnect\IntegrityChecker\Tests\Support\TestApplication;

/**
 * PHPUnit bootstrap (unit + integration).
 *
 * Does not load project bootstrap.php / define App() — production CLI entry points do that.
 * Integration tests go through {@see TestApplication}
 * for container / sandbox isolation (no production Application::reset()).
 *
 * System tests exec bin/* and therefore use the real bootstrap + App() path.
 */

$sandboxPath = __DIR__ . '/sandbox';

// Install the sandbox from its committed composer.lock when vendor/ is missing (fresh clone, CI).
// Platform reqs are ignored: the sandbox is only read by the analyzer, its code is never executed.
if (file_exists($sandboxPath . '/composer.json') && !file_exists($sandboxPath . '/vendor/autoload.php')) {
    echo "Running composer install in sandbox..." . PHP_EOL;
    $command = sprintf(
        'composer install --working-dir=%s --no-interaction --no-progress --no-dev --ignore-platform-reqs 2>&1',
        escapeshellarg($sandboxPath)
    );
    exec($command, $output, $returnVar);

    if ($returnVar !== 0) {
        echo "Composer install failed in sandbox!" . PHP_EOL;
        echo implode(PHP_EOL, $output) . PHP_EOL;
        exit(1);
    }

    echo "Composer install completed successfully in sandbox." . PHP_EOL;
}

require_once __DIR__ . '/../vendor/autoload.php';
