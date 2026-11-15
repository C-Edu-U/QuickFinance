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
 */
final class Overview
{
    public const RECENT = 8;

    public ?float $netWorth = null;
    public ?float $previousNetWorth = null;
    public PeriodTotals $totals;
    public CurrencyReport $holdings;
    /** @var array{income: int, expense: int, moves: int, all: int} movements of the period */
    public array $counts = ['income' => 0, 'expense' => 0, 'moves' => 0, 'all' => 0];
    /** @var list<array<string, mixed>> list rows (OperationRepository), newest first */
    public array $recent = [];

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
