<?php

/*
 * Test runner. No dependencies: runs inside the app container against the
 * real app (Apache on localhost) and the local database.
 *
 *   docker compose exec app php /var/www/tests/run.php            all tests
 *   docker compose exec app php /var/www/tests/run.php remember   names containing "remember"
 *
 * Test files are tests/*Test.php and register cases with test('name', fn).
 * Test users live under @tests.example and are removed before and after.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}

require dirname(__DIR__) . '/htdocs/app/bootstrap.php';
require __DIR__ . '/support/TestCase.php';
require __DIR__ . '/support/HttpClient.php';
require __DIR__ . '/support/Fixtures.php';

use Tests\Support\Fixtures;

foreach (glob(__DIR__ . '/*Test.php') ?: [] as $file) {
    require $file;
}

$filter = $argv[1] ?? '';
$cases = array_filter(Tests\Support\registry(), static fn (string $name) => $filter === '' || stripos($name, $filter) !== false, ARRAY_FILTER_USE_KEY);

$passed = 0;
$failed = [];
$start = microtime(true);

foreach ($cases as $name => $case) {
    Fixtures::reset();
    $t = microtime(true);
    try {
        $case();
        $passed++;
        $took = microtime(true) - $t;
        // Slow tests show their time, so a regression is easy to spot.
        echo "  \033[32m✓\033[0m {$name}" . ($took >= 2 ? sprintf(" \033[33m(%.1fs)\033[0m", $took) : '') . "\n";
    } catch (Throwable $e) {
        $failed[$name] = $e;
        echo "  \033[31m✗ {$name}\033[0m\n      " . $e->getMessage() . "\n";
    }
}
Fixtures::reset();

$seconds = number_format(microtime(true) - $start, 1);
echo "\n  {$passed} passed, " . count($failed) . " failed ({$seconds}s)\n";

foreach ($failed as $name => $e) {
    if (!$e instanceof Tests\Support\AssertionFailed) {
        echo "\n--- {$name}\n{$e}\n";
    }
}
exit($failed === [] ? 0 : 1);
