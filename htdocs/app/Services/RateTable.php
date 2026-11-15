<?php

declare(strict_types=1);

namespace App\Services;

/**
 * In-memory rate lookup for one request.
 *
 * The rate of a currency on a day is: the user's own override for that
 * exact day if there is one; otherwise the market rate of that day, or of
 * the closest earlier day (weekends, gaps); otherwise the earliest known
 * later rate. USD is always 1.
 *
 * Converted amounts are DERIVED, for display and totals. They use floats
 * and are rounded only when shown; the stored amounts stay exact strings in
 * their own currency and are never replaced by a converted value.
 */
final class RateTable
{
    /** @var array<string, list<string>> code => sorted dates */
    private array $dates = [];
    /** @var array<string, array<string, float>> code => date => per_usd */
    private array $rates = [];
    /** @var array<string, array<string, float>> code => date => per_usd (user overrides) */
    private array $overrides = [];

    /**
     * @param list<array{currency_code: string, rate_date: string, per_usd: string}> $rows
     * @param list<array{currency_code: string, rate_date: string, per_usd: string}> $overrides
     */
    public function __construct(array $rows, array $overrides = [])
    {
        foreach ($rows as $r) {
            $this->rates[$r['currency_code']][$r['rate_date']] = (float) $r['per_usd'];
        }
        foreach ($this->rates as $code => $byDate) {
            ksort($byDate);
            $this->rates[$code] = $byDate;
            $this->dates[$code] = array_keys($byDate);
        }
        foreach ($overrides as $r) {
            $this->overrides[$r['currency_code']][$r['rate_date']] = (float) $r['per_usd'];
        }
    }

    /** Units of $code per 1 USD on $date, or null when nothing is known. */
    public function perUsd(string $code, string $date): ?float
    {
        if ($code === 'USD') {
            return 1.0;
        }
        if (isset($this->overrides[$code][$date])) {
            return $this->overrides[$code][$date];
        }
        $used = $this->dateUsed($code, $date);
        return $used === null ? null : $this->rates[$code][$used];
    }

    /** The market date whose rate is used for $code on $date (null: none, or an override applies). */
    public function dateUsed(string $code, string $date): ?string
    {
        $dates = $this->dates[$code] ?? [];
        if ($dates === []) {
            return null;
        }
        // Binary search for the last date <= $date.
        $lo = 0;
        $hi = count($dates) - 1;
        $found = null;
        while ($lo <= $hi) {
            $mid = intdiv($lo + $hi, 2);
            if ($dates[$mid] <= $date) {
                $found = $mid;
                $lo = $mid + 1;
            } else {
                $hi = $mid - 1;
            }
        }
        return $dates[$found ?? 0];
    }

    public function hasOverride(string $code, string $date): bool
    {
        return isset($this->overrides[$code][$date]);
    }

    /** $amount (exact string) of $from, in $to, at the rate of $date. Null when a rate is missing. */
    public function convert(string $amount, string $from, string $to, string $date): ?float
    {
        if ($from === $to) {
            return (float) $amount;
        }
        $a = $this->perUsd($from, $date);
        $b = $this->perUsd($to, $date);
        return $a === null || $b === null || $a <= 0.0 ? null : (float) $amount / $a * $b;
    }

    /** Price of 1 unit of $from in $to on $date. */
    public function rate(string $from, string $to, string $date): ?float
    {
        return $this->convert('1', $from, $to, $date);
    }
}
