<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Money in, money out and what was kept, in the base currency, for a set of
 * movements; each converted at the rate of its own day.
 *
 *   in       income (adjustments such as cashback included: they are real money)
 *   out      expenses plus the fees of transfers and conversions
 *   net      in − out: what the period retained
 *   moved    volume sent between the user's own accounts (not a result)
 *
 * Movements marked "leave out of statistics" are not counted.
 */
final class PeriodTotals
{
    public float $in = 0.0;
    public float $out = 0.0;
    public float $moved = 0.0;
    /** @var array<string, float> occurred_on => in − out */
    public array $byDay = [];
    public bool $complete = true;

    /** @param list<array{occurred_on: string, type: string, exclude_from_stats: int|string, role: string, currency_code: string, total: string}> $sums */
    public static function from(array $sums, Valuation $valuation): self
    {
        $t = new self();
        foreach ($sums as $s) {
            if ((int) $s['exclude_from_stats'] === 1) {
                continue;
            }
            $value = $valuation->toBase((string) $s['total'], (string) $s['currency_code'], (string) $s['occurred_on']);
            if ($value === null) {
                $t->complete = false;
                continue;
            }
            $day = (string) $s['occurred_on'];
            $t->byDay[$day] ??= 0.0;
            if ($s['role'] === 'fee' || ($s['role'] === 'main' && $s['type'] === 'expense')) {
                $t->out += -$value;
                $t->byDay[$day] += $value;
            } elseif ($s['role'] === 'main' && $s['type'] === 'income') {
                $t->in += $value;
                $t->byDay[$day] += $value;
            } elseif ($s['role'] === 'main') {
                $t->moved += -$value;
            }
        }
        return $t;
    }

    public function net(): float
    {
        return $this->in - $this->out;
    }
}
