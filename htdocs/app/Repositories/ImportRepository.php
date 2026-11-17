<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/** CSV imports of one user; JSON columns are decoded on the way out. */
final class ImportRepository
{
    private const SUMMARY = 'id, filename, status, row_count, next_row, imported, skipped, failed, created_at, finished_at, undone_at';

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /** @return list<array<string, mixed>> newest first, without the file's cells */
    public function recent(int $userId, int $limit = 10): array
    {
        $stmt = $this->db->prepare('SELECT ' . self::SUMMARY . ' FROM imports WHERE user_id = ? AND status <> \'draft\' ORDER BY id DESC LIMIT ?');
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null the open draft, if any */
    public function draft(int $userId): ?array
    {
        $stmt = $this->db->prepare('SELECT ' . self::SUMMARY . ' FROM imports WHERE user_id = ? AND status = \'draft\' ORDER BY id DESC LIMIT 1');
        $stmt->execute([$userId]);
        return $stmt->fetch() ?: null;
    }

    /** @return array<string, mixed>|null with data, settings, queue and report decoded */
    public function find(int $userId, int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM imports WHERE user_id = ? AND id = ?');
        $stmt->execute([$userId, $id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        foreach (['data', 'settings', 'queue', 'report'] as $column) {
            $row[$column] = $row[$column] === null ? null : json_decode((string) $row[$column], true);
        }
        return $row;
    }

    /**
     * A new draft; an older draft of the user's is dropped (one file at a time).
     *
     * @param list<list<string>> $rows
     * @param array<string, mixed> $settings
     */
    public function createDraft(int $userId, string $filename, array $rows, array $settings): int
    {
        $this->db->prepare("DELETE FROM imports WHERE user_id = ? AND status = 'draft'")->execute([$userId]);
        $this->db->prepare('INSERT INTO imports (user_id, filename, row_count, data, settings) VALUES (?, ?, ?, ?, ?)')
            ->execute([$userId, $filename, count($rows), self::encode($rows), self::encode($settings)]);
        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $settings */
    public function saveSettings(int $userId, int $id, array $settings): void
    {
        $this->db->prepare("UPDATE imports SET settings = ? WHERE user_id = ? AND id = ? AND status = 'draft'")
            ->execute([self::encode($settings), $userId, $id]);
    }

    /**
     * Draft → running, with what to import fixed. False if it was not a draft
     * any more (started twice).
     *
     * @param array<string, mixed> $settings
     * @param list<int> $queue
     * @param list<array{line: int, message: string}> $report
     */
    public function start(int $userId, int $id, array $settings, array $queue, int $skipped, array $report): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE imports SET status = 'running', settings = ?, queue = ?, next_row = 0, skipped = ?, failed = ?, report = ?
              WHERE user_id = ? AND id = ? AND status = 'draft'"
        );
        $stmt->execute([self::encode($settings), self::encode($queue), $skipped, count($report), self::encode($report), $userId, $id]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Takes the next rows of the queue for this request. Moving next_row only
     * if nobody moved it first means two tabs never import the same rows.
     */
    public function claim(int $userId, int $id, int $from, int $count): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE imports SET next_row = ? WHERE user_id = ? AND id = ? AND status = 'running' AND next_row = ?"
        );
        $stmt->execute([$from + $count, $userId, $id, $from]);
        return $stmt->rowCount() === 1;
    }

    /** @param list<array{line: int, message: string}> $failures */
    public function record(int $userId, int $id, int $imported, array $failures, bool $finished): void
    {
        $import = $this->find($userId, $id);
        $report = array_slice(array_merge($import['report'] ?? [], $failures), 0, 1000);
        $sql = 'UPDATE imports SET imported = imported + ?, failed = failed + ?, report = ?'
            . ($finished ? ", status = 'done', finished_at = UTC_TIMESTAMP(), data = NULL, queue = NULL" : '')
            . ' WHERE user_id = ? AND id = ?';
        $this->db->prepare($sql)->execute([$imported, count($failures), self::encode($report), $userId, $id]);
    }

    /** Deletes the movements an import created; the record stays, marked undone. Returns how many. */
    public function undo(int $userId, int $id): int
    {
        $stmt = $this->db->prepare('DELETE FROM operations WHERE user_id = ? AND import_id = ?');
        $stmt->execute([$userId, $id]);
        $this->db->prepare("UPDATE imports SET status = 'undone', undone_at = UTC_TIMESTAMP() WHERE user_id = ? AND id = ?")
            ->execute([$userId, $id]);
        return $stmt->rowCount();
    }

    /** Movements of this import still in the ledger. */
    public function movementCount(int $userId, int $id): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM operations WHERE user_id = ? AND import_id = ?');
        $stmt->execute([$userId, $id]);
        return (int) $stmt->fetchColumn();
    }

    public function deleteDraft(int $userId, int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM imports WHERE user_id = ? AND id = ? AND status = 'draft'");
        $stmt->execute([$userId, $id]);
        return $stmt->rowCount() === 1;
    }

    private static function encode(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
