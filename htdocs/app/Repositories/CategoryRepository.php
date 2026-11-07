<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Categories belong to one user. Every method takes the user id first and
 * every query filters on it: no category is ever read or written without it.
 */
final class CategoryRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /** @return list<array<string, mixed>> */
    public function forUser(int $userId, ?string $kind = null): array
    {
        $sql = 'SELECT * FROM categories WHERE user_id = ? AND archived_at IS NULL';
        $params = [$userId];
        if ($kind !== null) {
            $sql .= ' AND kind = ?';
            $params[] = $kind;
        }
        $stmt = $this->db->prepare($sql . ' ORDER BY kind, position, id');
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function countForUser(int $userId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM categories WHERE user_id = ?');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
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
}
