<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/** "Remember me" tokens. Only a SHA-256 of the validator is ever stored. */
final class RememberTokenRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    public function create(int $userId, string $selector, string $validatorHash, int $lifetimeDays): void
    {
        $this->db->prepare(
            'INSERT INTO remember_tokens (user_id, selector, validator_hash, expires_at)
             VALUES (?, ?, ?, UTC_TIMESTAMP() + INTERVAL ? DAY)'
        )->execute([$userId, $selector, $validatorHash, $lifetimeDays]);
    }

    /** @return array<string, mixed>|null an unexpired token */
    public function findValid(string $selector): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM remember_tokens WHERE selector = ? AND expires_at > UTC_TIMESTAMP()'
        );
        $stmt->execute([$selector]);
        return $stmt->fetch() ?: null;
    }

    public function deleteBySelector(string $selector): void
    {
        $this->db->prepare('DELETE FROM remember_tokens WHERE selector = ?')->execute([$selector]);
    }

    /** Signs the user out of every remembered device. */
    public function deleteForUser(int $userId): void
    {
        $this->db->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$userId]);
    }

    public function deleteExpired(): void
    {
        $this->db->exec('DELETE FROM remember_tokens WHERE expires_at <= UTC_TIMESTAMP()');
    }
}
