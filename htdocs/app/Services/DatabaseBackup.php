<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * The whole database as SQL: every table's structure and rows, in a file
 * phpMyAdmin (Import) or the mysql client can load into an empty database.
 * The host has no shell and no cron, so this is how the administrator keeps
 * copies: downloaded from Preferences, or written by bin/backup.php.
 *
 * Rows are read unbuffered and written in batches, gzip-compressed on the
 * way when zlib is there, so memory stays flat however large the tables.
 * Exchange rates can be left out: they are public, take most of the space,
 * and the app fetches them again (your own rates are kept either way).
 */
final class DatabaseBackup
{
    /** Tables whose rows can be fetched again from the rate source. */
    public const RATE_TABLES = ['exchange_rates', 'rate_fetches'];
    private const BATCH = 200;

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    public static function canCompress(): bool
    {
        return function_exists('deflate_init');
    }

    public function filename(bool $gzip): string
    {
        return 'quickfinance-backup-' . (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d-His') . '.sql' . ($gzip ? '.gz' : '');
    }

    /**
     * Writes the backup through $emit, compressed when $gzip.
     *
     * @param callable(string): void $emit
     */
    public function write(callable $emit, bool $withRates = false, bool $gzip = false): void
    {
        $out = $emit;
        $context = $gzip && self::canCompress() ? deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]) : null;
        if ($context !== null) {
            $out = static function (string $piece) use ($emit, $context): void {
                $packed = deflate_add($context, $piece, ZLIB_NO_FLUSH);
                if ($packed !== '') {
                    $emit($packed);
                }
            };
        }

        $version = (string) $this->db->query('SELECT VERSION()')->fetchColumn();
        $out("-- QuickFinance database backup\n"
            . '-- Made ' . (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s') . " UTC from {$version}\n"
            . ($withRates ? '' : "-- Exchange rates left out (fetched again by the app); your own rates are included.\n")
            . "-- Restore: import into an empty database (phpMyAdmin › Import, or mysql < file).\n\n"
            . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET UNIQUE_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n");

        foreach ($this->tables() as $table) {
            $create = $this->db->query('SHOW CREATE TABLE `' . $table . '`')->fetch(PDO::FETCH_NUM)[1];
            $out("-- {$table}\nDROP TABLE IF EXISTS `{$table}`;\n{$create};\n");
            if ($withRates || !in_array($table, self::RATE_TABLES, true)) {
                $this->rows($table, $out);
            }
            $out("\n");
        }
        $out("SET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n-- End of backup\n");

        if ($context !== null) {
            $emit(deflate_add($context, '', ZLIB_FINISH));
        }
    }

    /** @return list<string> base tables, in name order */
    public function tables(): array
    {
        $tables = [];
        foreach ($this->db->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as [$name, $type]) {
            if ($type === 'BASE TABLE') {
                $tables[] = (string) $name;
            }
        }
        sort($tables);
        return $tables;
    }

    /** @param callable(string): void $out */
    private function rows(string $table, callable $out): void
    {
        $buffered = $this->db->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
        $this->db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        try {
            $stmt = $this->db->query('SELECT * FROM `' . $table . '`');
            $columns = null;
            $values = [];
            while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
                $columns ??= '(`' . implode('`, `', array_keys($row)) . '`)';
                $values[] = '(' . implode(', ', array_map(fn ($v) => $v === null ? 'NULL' : $this->db->quote((string) $v), $row)) . ')';
                if (count($values) === self::BATCH) {
                    $out("INSERT INTO `{$table}` {$columns} VALUES\n" . implode(",\n", $values) . ";\n");
                    $values = [];
                }
            }
            if ($values !== []) {
                $out("INSERT INTO `{$table}` {$columns} VALUES\n" . implode(",\n", $values) . ";\n");
            }
            $stmt->closeCursor();
        } finally {
            $this->db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $buffered);
        }
    }
}
