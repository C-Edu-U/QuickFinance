<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Categories belong to one user. Every method takes the user id first and
 * every query filters on it: no category is ever read or written without it.
 * A category of another user is simply "not found".
 */
final class CategoryRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /** @return list<array<string, mixed>> active categories */
    public function forUser(int $userId, ?string $kind = null): array
    {
        return $this->select($userId, $kind, archived: false);
    }

    /** @return list<array<string, mixed>> */
    public function archivedForUser(int $userId, ?string $kind = null): array
    {
        return $this->select($userId, $kind, archived: true);
    }

    /** @return array<string, mixed>|null */
    public function find(int $userId, int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM categories WHERE user_id = ? AND id = ?');
        $stmt->execute([$userId, $id]);
        return $stmt->fetch() ?: null;
    }

    public function countForUser(int $userId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM categories WHERE user_id = ?');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    /** @return list<string> group names in use, for suggestions */
    public function groups(int $userId): array
    {
        $stmt = $this->db->prepare(
            "SELECT DISTINCT group_name FROM categories WHERE user_id = ? AND group_name <> '' ORDER BY group_name"
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Same kind, same name (the column collation ignores case and accents). */
    public function nameTaken(int $userId, string $kind, string $name, ?int $exceptId = null): bool
    {
        $stmt = $this->db->prepare('SELECT id FROM categories WHERE user_id = ? AND kind = ? AND name = ?');
        $stmt->execute([$userId, $kind, $name]);
        $id = $stmt->fetchColumn();
        return $id !== false && (int) $id !== $exceptId;
    }

    /** @param array{kind: string, name: string, icon: string, color: string, group_name: string} $data */
    public function create(int $userId, array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO categories (user_id, kind, name, icon, color, group_name, position)
             SELECT ?, ?, ?, ?, ?, ?, COALESCE(MAX(position), 0) + 1 FROM categories WHERE user_id = ? AND kind = ?'
        );
        $stmt->execute([$userId, $data['kind'], $data['name'], $data['icon'], $data['color'], $data['group_name'], $userId, $data['kind']]);
        return (int) $this->db->lastInsertId();
    }

    /** @param array{name: string, icon: string, color: string, group_name: string} $data  kind never changes */
    public function update(int $userId, int $id, array $data): void
    {
        $this->db->prepare(
            'UPDATE categories SET name = ?, icon = ?, color = ?, group_name = ? WHERE user_id = ? AND id = ?'
        )->execute([$data['name'], $data['icon'], $data['color'], $data['group_name'], $userId, $id]);
    }

    public function archive(int $userId, int $id): void
    {
        $this->db->prepare('UPDATE categories SET archived_at = UTC_TIMESTAMP() WHERE user_id = ? AND id = ? AND archived_at IS NULL')
            ->execute([$userId, $id]);
    }

    public function restore(int $userId, int $id): void
    {
        $this->db->prepare('UPDATE categories SET archived_at = NULL WHERE user_id = ? AND id = ?')->execute([$userId, $id]);
    }

    public function delete(int $userId, int $id): void
    {
        $this->db->prepare('DELETE FROM categories WHERE user_id = ? AND id = ?')->execute([$userId, $id]);
    }

    /** Whether any movement uses the category; used ones can only be archived. */
    public function isInUse(int $userId, int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM entries WHERE user_id = ? AND category_id = ? LIMIT 1');
        $stmt->execute([$userId, $id]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Inserts the default set. Existing names are skipped, so running it
     * twice is harmless.
     *
     * @param array<string, list<array{0: string, 1: string, 2: string, 3: string}>> $defaults
     */
    public function seedDefaults(int $userId, array $defaults): void
    {
        $stmt = $this->db->prepare(
            'INSERT IGNORE INTO categories (user_id, kind, name, icon, color, group_name, position)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($defaults as $kind => $rows) {
            foreach (array_values($rows) as $i => [$name, $icon, $color, $group]) {
                $stmt->execute([$userId, $kind, $name, $icon, $color, $group, $i + 1]);
            }
        }
    }

    /** @return list<array<string, mixed>> */
    private function select(int $userId, ?string $kind, bool $archived): array
    {
        $sql = 'SELECT * FROM categories WHERE user_id = ? AND archived_at IS ' . ($archived ? 'NOT NULL' : 'NULL');
        $params = [$userId];
        if ($kind !== null) {
            $sql .= ' AND kind = ?';
            $params[] = $kind;
        }
        $stmt = $this->db->prepare($sql . ' ORDER BY kind, position, id');
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
