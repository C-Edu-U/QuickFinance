<?php

/*
 * Builds what goes to the host (see docs/DEPLOY.md):
 *
 *   docker compose exec app php /var/www/bin/release.php [--out=build]
 *
 *   build/htdocs/                       the files to upload into the host's htdocs/
 *   build/quickfinance-VERSION.zip      the same, zipped (the host's file manager can extract it)
 *   build/install.sql                   every migration in order, for a first install (phpMyAdmin › Import)
 *   build/migrations/                   each migration on its own, for upgrades
 *   build/MANIFEST.txt                  every file with its SHA-256
 *
 * Left out: app/config.php (the host keeps its own), logs, temporary files,
 * dotfiles other than .htaccess. app/release.php records the version, the
 * commit and the migrations this build expects; /health compares them with
 * the database.
 */

declare(strict_types=1);

use App\Support\Zip;

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}

require dirname(__DIR__) . '/htdocs/app/bootstrap.php';

$root = dirname(__DIR__);
$outArg = array_values(array_filter($argv, static fn ($a) => str_starts_with($a, '--out=')))[0] ?? '--out=build';
$out = substr($outArg, 6);
$out = str_starts_with($out, '/') ? $out : $root . '/' . $out;
$version = trim((string) file_get_contents($root . '/htdocs/app/VERSION'));
$commit = gitCommit($root . '/.git');

/** The checked-out commit, read from .git directly (the container has no git). */
function gitCommit(string $git): string
{
    $head = trim((string) @file_get_contents($git . '/HEAD'));
    if (preg_match('/^[0-9a-f]{40}$/', $head)) {
        return substr($head, 0, 7);
    }
    if (!str_starts_with($head, 'ref: ')) {
        return 'unknown';
    }
    $ref = substr($head, 5);
    $sha = trim((string) @file_get_contents($git . '/' . $ref));
    if ($sha === '' && preg_match('/^([0-9a-f]{40}) ' . preg_quote($ref, '/') . '$/m', (string) @file_get_contents($git . '/packed-refs'), $m)) {
        $sha = $m[1];
    }
    return $sha !== '' ? substr($sha, 0, 7) : 'unknown';
}

/** Removes a build folder this script made before (never anything else). */
function clearDir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($dir);
}

/** Whether a path (relative to htdocs/) belongs in the upload. */
function shipped(string $rel): bool
{
    $base = basename($rel);
    if ($rel === 'app/config.php' || $rel === 'app/release.php' || str_starts_with($rel, 'assets/tmp-')) {
        return false;
    }
    if (str_starts_with($rel, 'storage/logs/')) {
        return $base === '.gitkeep';
    }
    return !str_starts_with($base, '.') || $base === '.htaccess' || $base === '.gitkeep';
}

if (is_file($out . '/MANIFEST.txt') || !is_dir($out)) {
    clearDir($out);
} else {
    fwrite(STDERR, "{$out} exists and is not a previous build; choose another --out.\n");
    exit(1);
}
mkdir($out . '/htdocs', 0775, true);

// Files
$source = $root . '/htdocs';
$files = [];
$items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
foreach ($items as $item) {
    if (!$item->isFile()) {
        continue;
    }
    $rel = str_replace('\\', '/', substr($item->getPathname(), strlen($source) + 1));
    if (shipped($rel)) {
        $files[] = $rel;
    }
}
sort($files, SORT_STRING);

$migrations = glob($root . '/database/migrations/*.sql') ?: [];
sort($migrations, SORT_STRING);
$names = array_map(static fn ($f) => basename($f, '.sql'), $migrations);

foreach ($files as $rel) {
    $target = $out . '/htdocs/' . $rel;
    if (!is_dir(dirname($target))) {
        mkdir(dirname($target), 0775, true);
    }
    copy($source . '/' . $rel, $target);
}
$manifest = "<?php\n\n// Written by bin/release.php: what this build is and the migrations it expects.\nreturn " . var_export([
    'version'    => $version,
    'commit'     => $commit,
    'built'      => gmdate('Y-m-d H:i') . ' UTC',
    'migrations' => $names,
], true) . ";\n";
file_put_contents($out . '/htdocs/app/release.php', $manifest);
$files[] = 'app/release.php';
sort($files, SORT_STRING);

// Database
mkdir($out . '/migrations');
$install = "-- QuickFinance {$version} ({$commit}): first install.\n"
    . "-- Import into an empty database with phpMyAdmin › Import. For an upgrade, import only\n"
    . "-- the files in migrations/ that are not yet listed in the schema_migrations table.\n\n";
foreach ($migrations as $file) {
    $sql = (string) file_get_contents($file);
    copy($file, $out . '/migrations/' . basename($file));
    $install .= '-- ' . basename($file) . "\n" . rtrim($sql) . "\n\n";
}
file_put_contents($out . '/install.sql', $install);

// Zip and manifest
$zip = new Zip();
$lines = [];
foreach ($files as $rel) {
    $data = (string) file_get_contents($out . '/htdocs/' . $rel);
    $zip->add($rel, $data);
    $lines[] = hash('sha256', $data) . '  ' . $rel;
}
$zipName = "quickfinance-{$version}.zip";
file_put_contents($out . '/' . $zipName, $zip->build());
file_put_contents($out . '/MANIFEST.txt', "QuickFinance {$version} ({$commit})\n\n" . implode("\n", $lines) . "\n");

$size = static fn (string $p): string => number_format(filesize($p) / 1024, 0) . ' KB';
echo "QuickFinance {$version} ({$commit})\n"
    . '  htdocs/        ' . count($files) . " files\n"
    . "  {$zipName}  " . $size($out . '/' . $zipName) . "\n"
    . '  install.sql    ' . count($migrations) . ' migrations, ' . $size($out . '/install.sql') . "\n"
    . "Next: docs/DEPLOY.md\n";
