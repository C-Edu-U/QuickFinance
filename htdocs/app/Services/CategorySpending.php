<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Spending per category, the one definition the Overview and Budgets share:
 * expense movements plus fees (a fee counts in its own category), each at
 * its own day's rate in the base currency. Movements left out of statistics
 * are skipped.
 */
final class CategorySpending
{
    /**
     * @return list<array{date: string, category: int, value: float}> spending is positive; category 0 = none
     */
    public static function byDay(PDO $db, int $userId, Valuation $valuation, string $from, string $to): array
    {
        $stmt = $db->prepare(
            "SELECT o.occurred_on, e.currency_code, e.category_id, SUM(e.amount) AS total
             FROM entries e JOIN operations o ON o.id = e.operation_id AND o.user_id = e.user_id
             WHERE e.user_id = ? AND o.occurred_on BETWEEN ? AND ? AND o.exclude_from_stats = 0
               AND (e.role = 'fee' OR (e.role = 'main' AND o.type = 'expense'))
             GROUP BY o.occurred_on, e.currency_code, e.category_id"
        );
        $stmt->execute([$userId, $from, $to]);
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $value = $valuation->toBase((string) $r['total'], (string) $r['currency_code'], (string) $r['occurred_on']);
            if ($value !== null) {
                $rows[] = ['date' => (string) $r['occurred_on'], 'category' => (int) ($r['category_id'] ?? 0), 'value' => -$value];
            }
        }
        return $rows;
    }
}
