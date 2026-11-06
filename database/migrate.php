<?php

/*
 * Runs pending SQL migrations in database/migrations, in file-name order.
 *
 *   docker compose exec app php /var/www/database/migrate.php          run pending
 *   docker compose exec app php /var/www/database/migrate.php --status list state
 *
 * Production (InfinityFree has no shell): import the same files in
 * phpMyAdmin, in order, skipping those already listed in schema_migrations.
 *
 * File rules:
 *   - Named NNNN_description.sql; never edit a file once it has run anywhere.
 *   - Each statement ends with ';' at the end of a line.
 *   - The last statement records the file:
 *       INSERT IGNORE INTO schema_migrations (version) VALUES ('NNNN_description');
 */

declare(strict_types=1);

use App\Core\Config;
use App\Core\Database;

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}

$root = dirname(__DIR__);
require $root . '/htdocs/app/autoload.php';

Config::load($root . '/htdocs/app');
$pdo = Database::connection();

$applied = [];
try {
    $applied = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException) {
    // First run: the table is created by migration 0001.
}
$applied = array_flip($applied);

$files = glob(__DIR__ . '/migrations/*.sql') ?: [];
sort($files, SORT_STRING);

$statusOnly = in_array('--status', $argv, true);
$ran = 0;

foreach ($files as $file) {
    $version = basename($file, '.sql');

    if (isset($applied[$version])) {
        if ($statusOnly) {
            echo "  applied  {$version}\n";
        }
        continue;
    }
    if ($statusOnly) {
        echo "  pending  {$version}\n";
        continue;
    }

    echo "  running  {$version} … ";
    $sql = (string) file_get_contents($file);

    // Split on ';' at the end of a line; strip full-line comments first.
    $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
    $statements = array_filter(array_map('trim', preg_split('/;\s*$/m', $sql) ?: []));

    try {
        foreach ($statements as $statement) {
            $pdo->exec($statement);
        }
        $pdo->prepare('INSERT IGNORE INTO schema_migrations (version) VALUES (?)')->execute([$version]);
    } catch (PDOException $e) {
        echo "FAILED\n\n" . $e->getMessage() . "\n";
        exit(1);
    }

    echo "done\n";
    $ran++;
}

if (!$statusOnly) {
    echo $ran === 0 ? "  Nothing to migrate.\n" : "  {$ran} migration(s) applied.\n";
}
