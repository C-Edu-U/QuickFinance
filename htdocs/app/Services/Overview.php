<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\OperationRepository;
use PDO;

/**
 * The Overview's numbers for one period, in the user's base currency
 * (derived for display, never stored):
 *
 *   net worth     net-worth accounts at the end of the period, at that day's
 *                 rates, and the change since the end of the previous period
 *   in, out, kept income and spending of the period (PeriodTotals), each
 *                 movement at its own day's rate; savings rate = kept / in
 *   by currency   balances and flows per currency (CurrencyReport)
 *   recent        the latest movements of the period
 *   cash flow     in, out and kept for this period and the ones before it
 *   categories    where the money went: spending (fees included) per
 *                 category, largest first; refunds net out
 */
final class Overview
{
    public const RECENT = 8;
    public const FLOW_PERIODS = 6;
    public const TOP_CATEGORIES = 7;

    public ?float $netWorth = null;
    public ?float $previousNetWorth = null;
    public PeriodTotals $totals;
    public CurrencyReport $holdings;
    /** @var array{income: int, expense: int, moves: int, all: int} movements of the period */
    public array $counts = ['income' => 0, 'expense' => 0, 'moves' => 0, 'all' => 0];
    /** @var list<array<string, mixed>> list rows (OperationRepository), newest first */
    public array $recent = [];
    /** @var list<array{period: Period, in: float, out: float, net: float}> oldest first */
    public array $cashflow = [];
    /** @var list<array{id: ?int, name: string, color: string, value: float}> largest first, at most TOP_CATEGORIES */
    public array $categories = [];
    /** Spending of the categories beyond the top ones. */
    public float $otherCategories = 0.0;

    private PDO $db;

    public function __construct(private int $userId, private Valuation $valuation, public readonly Period $period, ?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    public function build(): self
    {
        $p = $this->period;
        $this->holdings = (new CurrencyReport($this->userId, $this->valuation, $p->from, $p->to, $this->db))->buildHoldings();
        $this->netWorth = $this->holdings->valueOn($p->to);
        $this->previousNetWorth = $this->holdings->valueOn($p->previous()->to);

        $operations = new OperationRepository($this->db);
        $filters = $this->filters();
        $this->totals = PeriodTotals::from($operations->sumsByDay($this->userId, $filters, $this->valuation->today), $this->valuation);
        $this->recent = $operations->search($this->userId, $filters, $this->valuation->today, self::RECENT, 0);
        $this->counts();
        $this->cashflow($operations);
        $this->categories();
        return $this;
    }

    /** Net-worth change since the end of the previous period, or null. */
    public function change(): ?float
    {
        return $this->netWorth === null || $this->previousNetWorth === null ? null : $this->netWorth - $this->previousNetWorth;
    }

    /** That change as a percentage of the previous net worth, or null when it has no meaning. */
    public function changePercent(): ?float
    {
        $change = $this->change();
        return $change === null || $this->previousNetWorth === null || abs($this->previousNetWorth) < 0.005
            ? null : $change / abs($this->previousNetWorth) * 100;
    }

    /** Share of income that was kept, or null without income. */
    public function savingsRate(): ?float
    {
        return $this->totals->in > 0.005 ? $this->totals->net() / $this->totals->in * 100 : null;
    }

    /** The transactions list narrowed to this period. */
    public function filters(): TransactionFilters
    {
        return TransactionFilters::fromQuery(['period' => 'custom', 'from' => $this->period->from, 'to' => $this->period->to]);
    }

    /** One query for all the periods; each sum lands in the period of its day. */
    private function cashflow(OperationRepository $operations): void
    {
        $trail = $this->period->trail(self::FLOW_PERIODS);
        $range = TransactionFilters::fromQuery(['period' => 'custom', 'from' => $trail[0]->from, 'to' => $this->period->to]);
        $buckets = array_fill(0, count($trail), []);
        foreach ($operations->sumsByDay($this->userId, $range, $this->valuation->today) as $sum) {
            foreach ($trail as $i => $p) {
                if ($p->contains((string) $sum['occurred_on'])) {
                    $buckets[$i][] = $sum;
                    break;
                }
            }
        }
        foreach ($trail as $i => $p) {
            $t = PeriodTotals::from($buckets[$i], $this->valuation);
            $this->cashflow[] = ['period' => $p, 'in' => $t->in, 'out' => $t->out, 'net' => $t->net()];
        }
    }

    private function categories(): void
    {
        $stmt = $this->db->prepare(
            "SELECT o.occurred_on, e.currency_code, e.category_id, SUM(e.amount) AS total
             FROM entries e JOIN operations o ON o.id = e.operation_id AND o.user_id = e.user_id
             WHERE e.user_id = ? AND o.occurred_on BETWEEN ? AND ? AND o.exclude_from_stats = 0
               AND (e.role = 'fee' OR (e.role = 'main' AND o.type = 'expense'))
             GROUP BY o.occurred_on, e.currency_code, e.category_id"
        );
        $stmt->execute([$this->userId, $this->period->from, $this->period->to]);
        $spent = [];
        foreach ($stmt->fetchAll() as $r) {
            $value = $this->valuation->toBase((string) $r['total'], (string) $r['currency_code'], (string) $r['occurred_on']);
            if ($value !== null) {
                $key = $r['category_id'] === null ? 0 : (int) $r['category_id'];
                $spent[$key] = ($spent[$key] ?? 0.0) - $value;
            }
        }
        $spent = array_filter($spent, static fn (float $v) => $v >= 0.005);
        arsort($spent);

        $names = [];
        if ($spent !== []) {
            $ids = array_keys($spent);
            $stmt = $this->db->prepare('SELECT id, name, color FROM categories WHERE user_id = ? AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
            $stmt->execute([$this->userId, ...$ids]);
            $names = $stmt->fetchAll(PDO::FETCH_UNIQUE);
        }
        foreach ($spent as $id => $value) {
            if (count($this->categories) >= self::TOP_CATEGORIES) {
                $this->otherCategories += $value;
                continue;
            }
            $this->categories[] = [
                'id'    => $id === 0 ? null : $id,
                'name'  => (string) ($names[$id]['name'] ?? t('overview.uncategorised')),
                'color' => (string) ($names[$id]['color'] ?? 'var(--ink-3)'),
                'value' => $value,
            ];
        }
    }

    private function counts(): void
    {
        $stmt = $this->db->prepare('SELECT type, COUNT(*) FROM operations WHERE user_id = ? AND occurred_on BETWEEN ? AND ? GROUP BY type');
        $stmt->execute([$this->userId, $this->period->from, $this->period->to]);
        foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $type => $n) {
            $key = in_array($type, ['income', 'expense'], true) ? $type : 'moves';
            $this->counts[$key] += (int) $n;
            $this->counts['all'] += (int) $n;
        }
    }
}
