<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

/**
 * What the Statistics page looks at, read from the URL:
 *
 *   range        30d | 3m | 6m (default) | 1y | all | custom (with from, to)
 *   currency     all (everything, in the base currency) or one code (only
 *                movements and accounts in that currency, in its own units)
 *   adjustments  1 to include adjustment movements and fees; by default they
 *                are left out, as in averages and trend lines
 *   compare      expense (default) | income, for the comparison table
 *
 * Ranges end today at the latest. The chart buckets follow the length:
 * weeks up to two months, months up to two years, quarters beyond.
 */
final class StatsFilters
{
    public const RANGES = ['30d', '3m', '6m', '1y', 'all', 'custom'];

    private function __construct(
        public readonly string $range,
        public readonly string $from,
        public readonly string $to,
        public readonly string $currency,
        public readonly bool $adjustments,
        public readonly string $compare,
    ) {
    }

    /**
     * @param array<string, mixed> $query
     * @param string|null $first  first day with data (movement or account opening), for "all"
     * @param list<string> $currencies  the user's currency codes
     */
    public static function fromQuery(array $query, string $today, ?string $first, array $currencies): self
    {
        $range = in_array($query['range'] ?? null, self::RANGES, true) ? (string) $query['range'] : '6m';
        $t = new DateTimeImmutable($today);
        $from = match ($range) {
            '30d'   => $t->modify('-29 days')->format('Y-m-d'),
            '3m'    => $t->modify('first day of -2 months')->format('Y-m-d'),
            '1y'    => $t->modify('first day of -11 months')->format('Y-m-d'),
            'all'   => min($first ?? $today, $today),
            default => $t->modify('first day of -5 months')->format('Y-m-d'),
        };
        $to = $today;
        if ($range === 'custom') {
            $f = self::date($query['from'] ?? null);
            $e = self::date($query['to'] ?? null);
            if ($f === null || $e === null || $f > $e || $f > $today) {
                $range = '6m';
                $from = $t->modify('first day of -5 months')->format('Y-m-d');
            } else {
                [$from, $to] = [$f, min($e, $today)];
            }
        }
        $currency = strtoupper((string) ($query['currency'] ?? 'all'));
        $currency = in_array($currency, $currencies, true) ? $currency : 'all';
        $adjustments = ($query['adjustments'] ?? '') === '1';
        $compare = ($query['compare'] ?? '') === 'income' ? 'income' : 'expense';
        return new self($range, $from, $to, $currency, $adjustments, $compare);
    }

    /** Days in the range, both ends included. */
    public function days(): int
    {
        return (int) (new DateTimeImmutable($this->from))->diff(new DateTimeImmutable($this->to))->days + 1;
    }

    /** Bucket length for the charts over time. */
    public function bucket(): string
    {
        $days = $this->days();
        return $days <= 62 ? 'week' : ($days <= 731 ? 'month' : 'quarter');
    }

    /** The range of the same length just before this one: [from, to]. */
    public function previous(): array
    {
        $to = (new DateTimeImmutable($this->from))->modify('-1 day');
        return [$to->modify('-' . ($this->days() - 1) . ' days')->format('Y-m-d'), $to->format('Y-m-d')];
    }

    /** The URL of this view with some values changed (null removes one). */
    public function url(array $changes = []): string
    {
        $q = array_merge([
            'range'       => $this->range === '6m' ? null : $this->range,
            'from'        => $this->range === 'custom' ? $this->from : null,
            'to'          => $this->range === 'custom' ? $this->to : null,
            'currency'    => $this->currency === 'all' ? null : $this->currency,
            'adjustments' => $this->adjustments ? '1' : null,
            'compare'     => $this->compare === 'income' ? 'income' : null,
        ], $changes);
        if (($q['range'] ?? null) !== 'custom') {
            $q['from'] = $q['to'] = null;
        }
        if (($q['range'] ?? null) === '6m') {
            $q['range'] = null;
        }
        $q = array_filter($q, static fn ($v) => $v !== null && $v !== '');
        return url('/statistics' . ($q === [] ? '' : '?' . http_build_query($q)));
    }

    private static function date(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $d !== false && $d->format('Y-m-d') === $value ? $value : null;
    }
}
