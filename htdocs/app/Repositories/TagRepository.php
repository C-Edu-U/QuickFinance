<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/** Tags belong to one user and are created the first time they are used. */
final class TagRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /** @return list<string> the user's tag names, for suggestions */
    public function names(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT name FROM tags WHERE user_id = ? ORDER BY name');
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Ids for these names, creating the missing ones. Matching ignores case
     * and accents (column collation), so "Viaje" reuses "viaje".
     *
     * @param list<string> $names
     * @return list<int>
     */
    public function idsFor(int $userId, array $names): array
    {
        $find = $this->db->prepare('SELECT id FROM tags WHERE user_id = ? AND name = ?');
        $insert = $this->db->prepare('INSERT INTO tags (user_id, name) VALUES (?, ?)');
        $ids = [];
        foreach ($names as $name) {
            $find->execute([$userId, $name]);
            $id = $find->fetchColumn();
            if ($id === false) {
                $insert->execute([$userId, $name]);
                $id = $this->db->lastInsertId();
            }
            $ids[] = (int) $id;
        }
        return array_values(array_unique($ids));
    }

    /** @param list<int> $tagIds */
    public function setForOperation(int $operationId, array $tagIds): void
    {
        $this->db->prepare('DELETE FROM operation_tags WHERE operation_id = ?')->execute([$operationId]);
        $stmt = $this->db->prepare('INSERT INTO operation_tags (operation_id, tag_id) VALUES (?, ?)');
        foreach ($tagIds as $tagId) {
            $stmt->execute([$operationId, $tagId]);
        }
    }
}
