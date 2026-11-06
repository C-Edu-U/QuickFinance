<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/** Shared currency list, plus each user's own selection (user_currencies). */
final class CurrencyRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /** @return list<string> active currency codes in display order */
    public function activeCodes(): array
    {
        return $this->db->query('SELECT code FROM currencies WHERE is_active = 1 ORDER BY position, code')
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return list<array<string, mixed>> the user's currencies with their details */
    public function forUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT c.*, uc.position AS user_position
             FROM user_currencies uc JOIN currencies c ON c.code = uc.currency_code
             WHERE uc.user_id = ? ORDER BY uc.position, c.position'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /** @param list<string> $codes */
    public function seedForUser(int $userId, array $codes): void
    {
        $stmt = $this->db->prepare(
            'INSERT IGNORE INTO user_currencies (user_id, currency_code, position) VALUES (?, ?, ?)'
        );
        foreach (array_values($codes) as $i => $code) {
            $stmt->execute([$userId, $code, $i + 1]);
        }
    }
}
