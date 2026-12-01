<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/** Failed sign-ins, kept for a day to slow down password guessing. */
final class LoginAttemptRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    public function record(string $email, string $ip): void
    {
        $this->db->prepare('INSERT INTO login_attempts (email, ip) VALUES (?, ?)')->execute([$email, $ip]);
    }

    public function countForEmail(string $email, int $minutes): int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > UTC_TIMESTAMP() - INTERVAL ? MINUTE'
        );
        $stmt->execute([$email, $minutes]);
        return (int) $stmt->fetchColumn();
    }

    public function countForIp(string $ip, int $minutes): int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > UTC_TIMESTAMP() - INTERVAL ? MINUTE'
        );
        $stmt->execute([$ip, $minutes]);
        return (int) $stmt->fetchColumn();
    }

    public function clearForEmail(string $email): void
    {
        $this->db->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$email]);
    }

    public function prune(): void
    {
        $this->db->exec('DELETE FROM login_attempts WHERE attempted_at < UTC_TIMESTAMP() - INTERVAL 1 DAY');
    }
}
