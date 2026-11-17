<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\RequestCache;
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
        return RequestCache::remember("currencies.user.{$userId}", function () use ($userId): array {
            $stmt = $this->db->prepare(
                'SELECT c.*, uc.position AS user_position, uc.intraday
                 FROM user_currencies uc JOIN currencies c ON c.code = uc.currency_code
                 WHERE uc.user_id = ? ORDER BY uc.position, c.position'
            );
            $stmt->execute([$userId]);
            return $stmt->fetchAll();
        });
    }

    /** @return array<string, mixed>|null */
    public function find(string $code): ?array
    {
        return RequestCache::remember("currencies.code.{$code}", function () use ($code): ?array {
            $stmt = $this->db->prepare('SELECT * FROM currencies WHERE code = ?');
            $stmt->execute([$code]);
            return $stmt->fetch() ?: null;
        });
    }

    /** @return list<array<string, mixed>> every active currency, with whether the user has it on */
    public function allWithUserState(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT c.*, (uc.user_id IS NOT NULL) AS enabled
             FROM currencies c LEFT JOIN user_currencies uc ON uc.currency_code = c.code AND uc.user_id = ?
             WHERE c.is_active = 1 ORDER BY c.position, c.code'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> active catalog currencies the user has not added yet */
    public function notForUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT c.* FROM currencies c LEFT JOIN user_currencies uc ON uc.currency_code = c.code AND uc.user_id = ?
             WHERE c.is_active = 1 AND uc.user_id IS NULL ORDER BY c.code'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /** Adds one currency at the end of the user's list; $intraday: refresh its rate during the day. */
    public function addForUser(int $userId, string $code, bool $intraday = false): void
    {
        $this->db->prepare(
            'INSERT IGNORE INTO user_currencies (user_id, currency_code, position, intraday)
             SELECT ?, ?, COALESCE(MAX(position), 0) + 1, ? FROM user_currencies WHERE user_id = ?'
        )->execute([$userId, $code, $intraday ? 1 : 0, $userId]);
        RequestCache::forget('currencies.user.');
    }

    public function setIntraday(int $userId, string $code, bool $on): void
    {
        $this->db->prepare('UPDATE user_currencies SET intraday = ? WHERE user_id = ? AND currency_code = ?')
            ->execute([$on ? 1 : 0, $userId, $code]);
        RequestCache::forget('currencies.user.');
    }

    public function removeForUser(int $userId, string $code): void
    {
        $this->db->prepare('DELETE FROM user_currencies WHERE user_id = ? AND currency_code = ?')->execute([$userId, $code]);
        RequestCache::forget('currencies.user.');
    }

    /** Replaces the user's selection, keeping the global order. @param list<string> $codes */
    public function setForUser(int $userId, array $codes): void
    {
        $this->db->beginTransaction();
        try {
            $this->db->prepare('DELETE FROM user_currencies WHERE user_id = ?')->execute([$userId]);
            $this->seedForUser($userId, $codes);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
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
        RequestCache::forget('currencies.user.');
    }
}
