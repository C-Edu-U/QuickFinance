<?php

/*
 * QuickFinance database backup, as SQL (see App\Services\DatabaseBackup).
 *
 *   docker compose exec app php /var/www/bin/backup.php                 to backups/, gzipped
 *   docker compose exec app php /var/www/bin/backup.php --rates         exchange rates included
 *   docker compose exec -T app php /var/www/bin/backup.php --stdout > file.sql
 *
 * On InfinityFree (no shell) the administrator downloads the same file from
 * Preferences › Data › Backup. Restore into an empty database with
 * phpMyAdmin › Import, or: mysql -u USER -p DATABASE < file.sql
 */

declare(strict_types=1);

use App\Services\DatabaseBackup;

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}

require dirname(__DIR__) . '/htdocs/app/bootstrap.php';

$withRates = in_array('--rates', $argv, true);
$backup = new DatabaseBackup();

if (in_array('--stdout', $argv, true)) {
    $backup->write(static function (string $piece): void { echo $piece; }, $withRates);
    exit(0);
}

$dir = dirname(__DIR__) . '/backups';
if (!is_dir($dir) && !mkdir($dir, 0770, true)) {
    fwrite(STDERR, "Cannot create {$dir}\n");
    exit(1);
}
$gzip = DatabaseBackup::canCompress();
$path = $dir . '/' . $backup->filename($gzip);
$file = fopen($path, 'wb');
$backup->write(static function (string $piece) use ($file): void { fwrite($file, $piece); }, $withRates, $gzip);
fclose($file);
echo 'Backup written: backups/' . basename($path) . ' (' . number_format(filesize($path) / 1024, 0) . " KB)\n";
