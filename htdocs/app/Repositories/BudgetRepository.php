<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Monthly budgets, one per expense category. Every method takes the user id
 * first and every query filters on it; another user's budget is "not found".
 */
final class BudgetRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /**
     * Budgets with their category, in the category list's order.
     *
     * @return list<array<string, mixed>>
     */
    public function forUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT b.*, c.name, c.color, c.icon, c.group_name, c.archived_at
             FROM budgets b JOIN categories c ON c.id = b.category_id AND c.user_id = b.user_id
             WHERE b.user_id = ?
             ORDER BY c.position, c.name'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function find(int $userId, int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT b.*, c.name FROM budgets b JOIN categories c ON c.id = b.category_id AND c.user_id = b.user_id
             WHERE b.user_id = ? AND b.id = ?'
        );
        $stmt->execute([$userId, $id]);
        return $stmt->fetch() ?: null;
    }

    /** @return array<string, mixed>|null */
    public function findByCategory(int $userId, int $categoryId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM budgets WHERE user_id = ? AND category_id = ?');
        $stmt->execute([$userId, $categoryId]);
        return $stmt->fetch() ?: null;
    }

    /** @param array{category_id: int, amount: string, currency_code: string, rollover: bool, starts_on: string} $data */
    public function create(int $userId, array $data): int
    {
        $this->db->prepare(
            'INSERT INTO budgets (user_id, category_id, amount, currency_code, rollover, starts_on) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$userId, $data['category_id'], $data['amount'], $data['currency_code'], (int) $data['rollover'], $data['starts_on']]);
        return (int) $this->db->lastInsertId();
    }

    /** New limit and rollover; the category and the first month stay. */
    public function update(int $userId, int $id, string $amount, string $currency, bool $rollover): void
    {
        $this->db->prepare('UPDATE budgets SET amount = ?, currency_code = ?, rollover = ? WHERE user_id = ? AND id = ?')
            ->execute([$amount, $currency, (int) $rollover, $userId, $id]);
    }

    /** Moves the first month earlier (a limit set while looking at a past month). */
    public function startFrom(int $userId, int $id, string $firstDay): void
    {
        $this->db->prepare('UPDATE budgets SET starts_on = ? WHERE user_id = ? AND id = ?')->execute([$firstDay, $userId, $id]);
    }

    public function delete(int $userId, int $id): void
    {
        $this->db->prepare('DELETE FROM budgets WHERE user_id = ? AND id = ?')->execute([$userId, $id]);
    }

    /** @return list<string> currencies budget limits are kept in */
    public function currenciesInUse(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT DISTINCT currency_code FROM budgets WHERE user_id = ?');
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * After a base-currency change: every limit in another currency is
     * converted to $base. $convert(amount, from) returns the exact new amount,
     * or null when there is no rate; those limits stay as they were.
     *
     * @param callable(string, string): ?string $convert
     * @return int limits converted
     */
    public function rebase(int $userId, string $base, callable $convert): int
    {
        $stmt = $this->db->prepare('SELECT id, amount, currency_code FROM budgets WHERE user_id = ? AND currency_code <> ?');
        $stmt->execute([$userId, $base]);
        $update = $this->db->prepare('UPDATE budgets SET amount = ?, currency_code = ? WHERE user_id = ? AND id = ?');
        $done = 0;
        foreach ($stmt->fetchAll() as $b) {
            $amount = $convert((string) $b['amount'], (string) $b['currency_code']);
            if ($amount !== null) {
                $update->execute([$amount, $base, $userId, (int) $b['id']]);
                $done++;
            }
        }
        return $done;
    }
}
