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

    /** Signs the user out of every remembered device. */
    public function deleteForUser(int $userId): void
    {
        $this->db->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$userId]);
    }
}
