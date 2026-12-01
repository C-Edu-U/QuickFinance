<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/** Saved transaction views, per user. Every query filters on user_id. */
final class SavedViewRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /** @return list<array<string, mixed>> */
    public function forUser(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM saved_views WHERE user_id = ? ORDER BY name');
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function find(int $userId, int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM saved_views WHERE user_id = ? AND id = ?');
        $stmt->execute([$userId, $id]);
        return $stmt->fetch() ?: null;
    }

    public function count(int $userId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM saved_views WHERE user_id = ?');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    public function nameTaken(int $userId, string $name): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM saved_views WHERE user_id = ? AND name = ?');
        $stmt->execute([$userId, $name]);
        return $stmt->fetchColumn() !== false;
    }

    public function create(int $userId, string $name, string $query): int
    {
        $this->db->prepare('INSERT INTO saved_views (user_id, name, query) VALUES (?, ?, ?)')->execute([$userId, $name, $query]);
        return (int) $this->db->lastInsertId();
    }

    public function delete(int $userId, int $id): void
    {
        $this->db->prepare('DELETE FROM saved_views WHERE user_id = ? AND id = ?')->execute([$userId, $id]);
    }
}
