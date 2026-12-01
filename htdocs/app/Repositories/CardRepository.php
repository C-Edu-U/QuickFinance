<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/** Cards belong to one user and draw from one of that user's accounts. */
final class CardRepository
{
    private const SELECT = 'SELECT k.*, a.name AS account_name, a.currency_code, a.archived_at AS account_archived_at
                            FROM cards k JOIN accounts a ON a.id = k.account_id AND a.user_id = k.user_id';

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /** @return list<array<string, mixed>> */
    public function forUser(int $userId, bool $archived = false): array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE k.user_id = ? AND k.archived_at IS ' . ($archived ? 'NOT NULL' : 'NULL')
            . ' ORDER BY k.name');
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function find(int $userId, int $id): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE k.user_id = ? AND k.id = ?');
        $stmt->execute([$userId, $id]);
        return $stmt->fetch() ?: null;
    }

    public function nameTaken(int $userId, string $name, ?int $exceptId = null): bool
    {
        $stmt = $this->db->prepare('SELECT id FROM cards WHERE user_id = ? AND name = ?');
        $stmt->execute([$userId, $name]);
        $id = $stmt->fetchColumn();
        return $id !== false && (int) $id !== $exceptId;
    }

    /** @param array{account_id: int, name: string, kind: string, last4: ?string} $data */
    public function create(int $userId, array $data): int
    {
        $this->db->prepare('INSERT INTO cards (user_id, account_id, name, kind, last4) VALUES (?, ?, ?, ?, ?)')
            ->execute([$userId, $data['account_id'], $data['name'], $data['kind'], $data['last4']]);
        return (int) $this->db->lastInsertId();
    }

    /** @param array{account_id: int, name: string, kind: string, last4: ?string} $data */
    public function update(int $userId, int $id, array $data): void
    {
        $this->db->prepare('UPDATE cards SET account_id = ?, name = ?, kind = ?, last4 = ? WHERE user_id = ? AND id = ?')
            ->execute([$data['account_id'], $data['name'], $data['kind'], $data['last4'], $userId, $id]);
    }

    public function archive(int $userId, int $id): void
    {
        $this->db->prepare('UPDATE cards SET archived_at = UTC_TIMESTAMP() WHERE user_id = ? AND id = ? AND archived_at IS NULL')
            ->execute([$userId, $id]);
    }

    public function restore(int $userId, int $id): void
    {
        $this->db->prepare('UPDATE cards SET archived_at = NULL WHERE user_id = ? AND id = ?')->execute([$userId, $id]);
    }

    /** Whether any movement mentions the card; used ones can only be archived. */
    public function isInUse(int $userId, int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM operations WHERE user_id = ? AND card_id = ? LIMIT 1');
        $stmt->execute([$userId, $id]);
        return $stmt->fetchColumn() !== false;
    }

    public function delete(int $userId, int $id): void
    {
        $this->db->prepare('DELETE FROM cards WHERE user_id = ? AND id = ?')->execute([$userId, $id]);
    }
}
