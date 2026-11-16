<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\BudgetRepository;
use DateTimeImmutable;
use PDO;

/**
 * Budgets for one month, in the base currency (derived for display, never
 * stored). Spending is CategorySpending: expenses and fees, each at its own
 * day's rate.
 *
 *   limit       the budget's amount; one kept in another currency converts at
 *               the rate of the month's last day (today for this month)
 *   carried     with rollover, what was left in earlier months since the
 *               budget started (never below zero: an overspend uses it up)
 *   available   limit + carried
 *   projected   month-end estimate for this month: spent so far plus what the
 *               category usually spends in the rest of the month (average
 *               of the history months), or the current daily pace when it
 *               has no history. A past month's projection is what it spent.
 *   average     spending per month over the history months: up to six full
 *               months before this one, from the month of the first movement
 */
final class BudgetReport
{
    public const HISTORY_MONTHS = 6;
    public const NEAR = 85.0;

    /** @var list<array<string, mixed>> one per budget that applies to the month, in category order */
    public array $rows = [];
    /** @var list<array{category_id: int, name: string, color: string, group_name: string, archived: bool, spent: float, average: ?float}> spending without a budget, largest first */
    public array $unbudgeted = [];
    /** @var array<int, array{spent: float, average: ?float}> per expense category with any spending in the month or history */
    public array $history = [];
    public float $available = 0.0;
    public float $spent = 0.0;
    public float $projected = 0.0;
    /** Months the averages are over (0: no history yet). */
    public int $historyMonths = 0;
    public bool $current = false;
    /** Days of the month gone (this month, today included) or all of them (a past month). */
    public int $day = 0;
    public int $days = 0;
    /** A limit could not be converted to the base currency (left out of the totals). */
    public bool $incomplete = false;

    private PDO $db;

    public function __construct(private int $userId, private Valuation $valuation, public readonly Period $month, ?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    public function build(): self
    {
        $m = $this->month;
        $today = $this->valuation->today;
        $this->days = (int) substr($m->to, 8, 2);
        $this->current = $m->contains($today);
        $this->day = $this->current ? (int) substr($today, 8, 2) : $this->days;

        $budgets = array_values(array_filter((new BudgetRepository($this->db))->forUser($this->userId),
            static fn (array $b) => $b['starts_on'] <= $m->from));

        // History: the full months before this one, not before the first movement.
        $historyFrom = (new DateTimeImmutable($m->from))->modify('-' . self::HISTORY_MONTHS . ' months')->format('Y-m-d');
        $first = $this->firstMovement();
        if ($first !== null) {
            $historyFrom = max($historyFrom, substr($first, 0, 7) . '-01');
        }
        $this->historyMonths = $first === null ? 0 : max(0, self::monthsBetween($historyFrom, $m->from));

        // One query from the earliest month anything needs (rollover can reach further back).
        $from = $historyFrom;
        foreach ($budgets as $b) {
            if ($b['rollover']) {
                $from = min($from, (string) $b['starts_on']);
            }
        }
        $byMonth = [];   // category => 'Y-m' => spending
        $history = [];   // category => spending in the history months
        $rest = [];      // category => history spending after this day of the month
        foreach (CategorySpending::byDay($this->db, $this->userId, $this->valuation, min($from, $m->from), $m->to) as $r) {
            $cat = $r['category'];
            $key = substr($r['date'], 0, 7);
            $byMonth[$cat][$key] = ($byMonth[$cat][$key] ?? 0.0) + $r['value'];
            if ($r['date'] >= $historyFrom && $r['date'] < $m->from) {
                $history[$cat] = ($history[$cat] ?? 0.0) + $r['value'];
                if ((int) substr($r['date'], 8, 2) > $this->day) {
                    $rest[$cat] = ($rest[$cat] ?? 0.0) + $r['value'];
                }
            }
        }
        $thisMonth = substr($m->from, 0, 7);
        $average = fn (int $cat): ?float => $this->historyMonths > 0 ? ($history[$cat] ?? 0.0) / $this->historyMonths : null;

        foreach ($budgets as $b) {
            $cat = (int) $b['category_id'];
            $spent = max(0.0, $byMonth[$cat][$thisMonth] ?? 0.0);
            $limit = $this->valuation->toBase((string) $b['amount'], (string) $b['currency_code'], min($m->to, $today));
            $carried = 0.0;
            if ($limit !== null && $b['rollover']) {
                for ($k = (string) $b['starts_on']; $k < $m->from; $k = self::nextMonth($k)) {
                    $carried = max(0.0, $limit + $carried - ($byMonth[$cat][substr($k, 0, 7)] ?? 0.0));
                }
            }
            $available = $limit === null ? null : $limit + $carried;
            if (!$this->current) {
                $projected = $spent;
            } elseif ($this->historyMonths > 0 && ($history[$cat] ?? 0.0) > 0.005) {
                $projected = $spent + max(0.0, ($rest[$cat] ?? 0.0) / $this->historyMonths);
            } else {
                $projected = $spent / $this->day * $this->days;
            }
            $percent = $available !== null && $available > 0 ? $spent / $available * 100 : null;

            $this->rows[] = [
                'id'          => (int) $b['id'],
                'category_id' => $cat,
                'name'        => (string) $b['name'],
                'color'       => (string) $b['color'],
                'icon'        => (string) $b['icon'],
                'group_name'  => (string) $b['group_name'],
                'archived'    => $b['archived_at'] !== null,
                'amount'      => (string) $b['amount'],
                'currency'    => (string) $b['currency_code'],
                'rollover'    => (bool) $b['rollover'],
                'limit'       => $limit,
                'carried'     => $carried,
                'available'   => $available,
                'spent'       => $spent,
                'left'        => $available === null ? null : $available - $spent,
                'percent'     => $percent,
                'projected'   => $projected,
                'status'      => $percent === null ? 'ok' : ($spent > $available + 0.005 ? 'over' : ($percent >= self::NEAR ? 'near' : 'ok')),
                'projected_over' => $available !== null && $projected > $available + 0.005,
                'average'     => $average($cat),
            ];
            if ($available === null) {
                $this->incomplete = true;
                continue;
            }
            $this->available += $available;
            $this->spent += $spent;
            $this->projected += $projected;
        }

        // Every expense category with something to say, for the editor and "without a budget".
        $budgeted = array_column($this->rows, 'category_id');
        $names = $this->categories();
        foreach ($names as $cat => $c) {
            $spent = max(0.0, $byMonth[$cat][$thisMonth] ?? 0.0);
            $avg = $average($cat);
            if ($spent >= 0.005 || ($avg ?? 0.0) >= 0.005) {
                $this->history[$cat] = ['spent' => $spent, 'average' => $avg];
            }
            if ($spent >= 0.005 && !in_array($cat, $budgeted, true)) {
                $this->unbudgeted[] = ['category_id' => $cat, 'spent' => $spent, 'average' => $avg] + $c;
            }
        }
        usort($this->unbudgeted, static fn (array $a, array $b) => $b['spent'] <=> $a['spent']);
        return $this;
    }

    /** Spending of the budgeted categories as a share of what is available, or null. */
    public function percent(): ?float
    {
        return $this->available > 0 ? $this->spent / $this->available * 100 : null;
    }

    /** Where spending would be by now at an even pace (this month only), in percent. */
    public function pace(): float
    {
        return $this->day / $this->days * 100;
    }

    /** @return array<int, array{name: string, color: string, group_name: string, archived: bool}> expense categories by id */
    private function categories(): array
    {
        $stmt = $this->db->prepare("SELECT id, name, color, group_name, archived_at FROM categories WHERE user_id = ? AND kind = 'expense' ORDER BY position, name");
        $stmt->execute([$this->userId]);
        $out = [];
        foreach ($stmt->fetchAll() as $c) {
            $out[(int) $c['id']] = ['name' => (string) $c['name'], 'color' => (string) $c['color'], 'group_name' => (string) $c['group_name'], 'archived' => $c['archived_at'] !== null];
        }
        return $out;
    }

    private function firstMovement(): ?string
    {
        $stmt = $this->db->prepare('SELECT MIN(occurred_on) FROM operations WHERE user_id = ?');
        $stmt->execute([$this->userId]);
        $first = $stmt->fetchColumn();
        return $first ? (string) $first : null;
    }

    /** Whole months from the first day of one month to the first day of another. */
    private static function monthsBetween(string $from, string $to): int
    {
        return ((int) substr($to, 0, 4) - (int) substr($from, 0, 4)) * 12 + (int) substr($to, 5, 2) - (int) substr($from, 5, 2);
    }

    private static function nextMonth(string $first): string
    {
        return (new DateTimeImmutable($first))->modify('first day of next month')->format('Y-m-d');
    }
}
