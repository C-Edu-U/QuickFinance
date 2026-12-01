<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use DateTimeImmutable;
use PDO;

/**
 * Everything the Statistics page shows, for one StatsFilters view, from a
 * few queries (the host has tight CPU limits): one over the movements of
 * the range, the previous range of the same length and the comparison
 * months; two for balances. Figures are in the base currency, each movement
 * at its own day's rate; with one currency chosen, in that currency.
 * Derived for display, never stored.
 *
 *   spending   expenses plus fees (a fee in its own category)
 *   income     income movements
 *   adjusted   movements with an adjustment role, and fees: left out of the
 *              charts unless the view includes them (the fees reading
 *              always counts every fee)
 *   net worth  net-worth accounts at the end of each bucket, at that day's
 *              rates; the exchange-rate effect of a bucket is the change in
 *              net worth that money in and out does not explain
 */
final class Statistics
{
    public const TOP_CATEGORIES = 8;
    public const TOP_CURRENCIES = 5;
    public const DAILY_MAX = 366;
    public const COMPARE_MONTHS = 6;

    /** The valuation the figures are in (the base currency, or the one chosen). */
    public Valuation $valuation;
    /** @var list<array{from: string, to: string, period: Period}> chart buckets, clipped to the range */
    public array $buckets = [];
    public float $in = 0.0;
    public float $out = 0.0;
    public float $prevIn = 0.0;
    public float $prevOut = 0.0;
    /** Every fee in the range, and the volume converted or traded (source side). */
    public float $fees = 0.0;
    public float $converted = 0.0;
    /** @var list<array{in: float, out: float, net: float}> per bucket */
    public array $flow = [];
    /** @var list<?float> net worth at the end of each bucket */
    public array $worth = [];
    /** Net worth just before the range. */
    public ?float $worthStart = null;
    /** @var list<?float> exchange-rate effect per bucket */
    public array $fx = [];
    /** @var list<array{id: ?int, name: string, color: string, value: float}> spending per category, largest first */
    public array $categories = [];
    public float $otherCategories = 0.0;
    /** @var list<string> currencies spent in, largest first (at most TOP_CURRENCIES, then 'other') */
    public array $currencies = [];
    /** @var array<string, list<float>> currency => spending per bucket */
    public array $byCurrency = [];
    /** @var list<array{date: string, value: float, average: float}> spending per day with its 7-day average */
    public array $daily = [];
    /** @var list<array{day: int, value: float, previous: float}> average spending per weekday, in the week's order */
    public array $weekdays = [];
    public ?BudgetReport $budgets = null;
    /** The month the comparison table is about, and how many months its average covers. */
    public Period $compareMonth;
    public int $compareMonths = 0;
    /** @var list<array{id: ?int, name: string, color: string, current: float, previous: float, average: ?float, spark: list<float>, share: ?float}> */
    public array $compare = [];
    public bool $complete = true;

    private PDO $db;
    /** @var array<int, array{name: string, color: string}> */
    private array $names = [];

    public function __construct(private int $userId, Valuation $valuation, public readonly StatsFilters $f, private int $weekStart = 1, ?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
        // One currency is shown in its own units: converting it to itself never needs a rate.
        $this->valuation = $f->currency === 'all' ? $valuation : new Valuation($f->currency, $valuation->rates, $valuation->ratesDate());
    }

    public function build(): self
    {
        $f = $this->f;
        $this->buckets();
        $this->compareMonth = Period::containing('month', $f->to, $this->weekStart);
        [$prevFrom, $prevTo] = $f->previous();
        $compareFrom = (new DateTimeImmutable($this->compareMonth->from))->modify('-' . self::COMPARE_MONTHS . ' months')->format('Y-m-d');
        $this->names = $this->categoryNames();

        $rows = $this->movements(min($prevFrom, $compareFrom), $f->to);
        $this->totals($rows, $prevFrom, $prevTo);
        $this->flowAndCurrencies($rows);
        $this->categories($rows);
        $this->daily($rows);
        $this->weekdays($rows, $prevFrom, $prevTo);
        $this->compare($rows);
        $this->worth();
        if ($f->currency === 'all') {
            $this->budgets = (new BudgetReport($this->userId, $this->valuation, $this->compareMonth, $this->db))->build();
        }
        return $this;
    }

    /** Kept: income − spending over the range. */
    public function saved(): float
    {
        return $this->in - $this->out;
    }

    public function savedBefore(): float
    {
        return $this->prevIn - $this->prevOut;
    }

    /** Average spending per month (30.44 days) and per day over the range. */
    public function perMonth(bool $previous = false): float
    {
        return ($previous ? $this->prevOut : $this->out) / ($this->f->days() / 30.4375);
    }

    public function perDay(bool $previous = false): float
    {
        return ($previous ? $this->prevOut : $this->out) / $this->f->days();
    }

    /** Change from $before to $now in percent of |$before|, or null when that has no meaning. */
    public static function change(float $now, float $before): ?float
    {
        return abs($before) < 0.005 ? null : ($now - $before) / abs($before) * 100;
    }

    /* ---------- Movements ---------- */

    /**
     * Every movement line of the window, classified and converted.
     *
     * @return list<array{date: string, kind: ?string, value: float, category: int, currency: string, adjusted: bool, fee: bool}>
     *   kind: out | in | convert | null (moves between own accounts); value is positive for out, in and convert
     */
    private function movements(string $from, string $to): array
    {
        $sql = 'SELECT o.occurred_on, o.type, o.adjustment, e.role, e.currency_code, e.category_id, SUM(e.amount) AS total
                FROM entries e JOIN operations o ON o.id = e.operation_id AND o.user_id = e.user_id
                WHERE e.user_id = ? AND o.occurred_on BETWEEN ? AND ? AND o.exclude_from_stats = 0'
            . ($this->f->currency !== 'all' ? ' AND e.currency_code = ?' : '') . '
                GROUP BY o.occurred_on, o.type, o.adjustment, e.role, e.currency_code, e.category_id';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($this->f->currency !== 'all' ? [$this->userId, $from, $to, $this->f->currency] : [$this->userId, $from, $to]);

        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $date = (string) $r['occurred_on'];
            $value = $this->valuation->toBase((string) $r['total'], (string) $r['currency_code'], $date);
            if ($value === null) {
                $this->complete = false;
                continue;
            }
            $role = (string) $r['role'];
            $type = (string) $r['type'];
            $kind = null;
            if ($role === 'fee' || ($role === 'main' && $type === 'expense')) {
                [$kind, $value] = ['out', -$value];
            } elseif ($role === 'main' && $type === 'income') {
                $kind = 'in';
            } elseif ($role === 'main' && in_array($type, ['conversion', 'trade'], true) && $value < 0) {
                [$kind, $value] = ['convert', -$value];
            }
            if ($kind === null) {
                continue;
            }
            $out[] = [
                'date'     => $date,
                'kind'     => $kind,
                'value'    => $value,
                'category' => (int) ($r['category_id'] ?? 0),
                'currency' => (string) $r['currency_code'],
                'adjusted' => $r['adjustment'] !== null || $role === 'fee',
                'fee'      => $role === 'fee' || $r['adjustment'] === 'fee',
            ];
        }
        return $out;
    }

    /** Whether a line counts in the charts of this view. */
    private function counts(array $r): bool
    {
        return $this->f->adjustments || !$r['adjusted'];
    }

    private function totals(array $rows, string $prevFrom, string $prevTo): void
    {
        foreach ($rows as $r) {
            $inRange = $r['date'] >= $this->f->from;
            if ($inRange && $r['fee']) {
                $this->fees += $r['value'];
            }
            if ($inRange && $r['kind'] === 'convert') {
                $this->converted += $r['value'];
            }
            if (!$this->counts($r) || !in_array($r['kind'], ['in', 'out'], true)) {
                continue;
            }
            $previous = !$inRange && $r['date'] >= $prevFrom && $r['date'] <= $prevTo;
            if ($inRange && $r['kind'] === 'in') {
                $this->in += $r['value'];
            } elseif ($inRange) {
                $this->out += $r['value'];
            } elseif ($previous && $r['kind'] === 'in') {
                $this->prevIn += $r['value'];
            } elseif ($previous) {
                $this->prevOut += $r['value'];
            }
        }
    }

    /* ---------- Over time ---------- */

    private function buckets(): void
    {
        $f = $this->f;
        $kind = $f->bucket();
        for ($p = Period::containing($kind, $f->from, $this->weekStart); $p->from <= $f->to;
             $p = Period::containing($kind, (new DateTimeImmutable($p->to))->modify('+1 day')->format('Y-m-d'), $this->weekStart)) {
            $this->buckets[] = ['from' => max($p->from, $f->from), 'to' => min($p->to, $f->to), 'period' => $p];
        }
    }

    /** Index of the bucket a day falls in, or null outside the range. */
    private function bucketOf(string $date): ?int
    {
        foreach ($this->buckets as $i => $b) {
            if ($date >= $b['from'] && $date <= $b['to']) {
                return $i;
            }
        }
        return null;
    }

    private function flowAndCurrencies(array $rows): void
    {
        $this->flow = array_fill(0, count($this->buckets), ['in' => 0.0, 'out' => 0.0, 'net' => 0.0]);
        $spent = [];
        foreach ($rows as $r) {
            if (!$this->counts($r) || !in_array($r['kind'], ['in', 'out'], true) || ($i = $this->bucketOf($r['date'])) === null) {
                continue;
            }
            $this->flow[$i][$r['kind']] += $r['value'];
            if ($r['kind'] === 'out') {
                $spent[$r['currency']][$i] = ($spent[$r['currency']][$i] ?? 0.0) + $r['value'];
            }
        }
        foreach ($this->flow as $i => $b) {
            $this->flow[$i]['net'] = $b['in'] - $b['out'];
        }

        // Currencies by what was spent in them; the smallest go together.
        uasort($spent, static fn (array $a, array $b) => array_sum($b) <=> array_sum($a));
        $n = count($this->buckets);
        foreach ($spent as $code => $byBucket) {
            if (array_sum($byBucket) < 0.005) {
                continue;
            }
            $key = count($this->currencies) < self::TOP_CURRENCIES ? $code : 'other';
            if (!isset($this->byCurrency[$key])) {
                $this->currencies[] = $key;
                $this->byCurrency[$key] = array_fill(0, $n, 0.0);
            }
            foreach ($byBucket as $i => $v) {
                $this->byCurrency[$key][$i] += $v;
            }
        }
    }

    private function categories(array $rows): void
    {
        $spent = [];
        foreach ($rows as $r) {
            if ($r['kind'] === 'out' && $r['date'] >= $this->f->from && $this->counts($r)) {
                $spent[$r['category']] = ($spent[$r['category']] ?? 0.0) + $r['value'];
            }
        }
        $spent = array_filter($spent, static fn (float $v) => $v >= 0.005);
        arsort($spent);
        foreach ($spent as $id => $value) {
            if (count($this->categories) >= self::TOP_CATEGORIES) {
                $this->otherCategories += $value;
                continue;
            }
            $this->categories[] = ['id' => $id === 0 ? null : $id, 'value' => $value] + $this->name($id);
        }
    }

    private function daily(array $rows): void
    {
        $byDay = [];
        foreach ($rows as $r) {
            if ($r['kind'] === 'out' && $this->counts($r)) {
                $byDay[$r['date']] = ($byDay[$r['date']] ?? 0.0) + $r['value'];
            }
        }
        $to = new DateTimeImmutable($this->f->to);
        $days = min($this->f->days(), self::DAILY_MAX);
        for ($d = $to->modify('-' . ($days - 1) . ' days'); $d <= $to; $d = $d->modify('+1 day')) {
            $sum = 0.0;
            for ($k = 0; $k < 7; $k++) {
                $sum += $byDay[$d->modify("-{$k} days")->format('Y-m-d')] ?? 0.0;
            }
            $this->daily[] = ['date' => $d->format('Y-m-d'), 'value' => $byDay[$d->format('Y-m-d')] ?? 0.0, 'average' => $sum / 7];
        }
    }

    private function weekdays(array $rows, string $prevFrom, string $prevTo): void
    {
        $now = array_fill(0, 7, 0.0);
        $before = array_fill(0, 7, 0.0);
        foreach ($rows as $r) {
            if ($r['kind'] !== 'out' || !$this->counts($r)) {
                continue;
            }
            $w = (int) (new DateTimeImmutable($r['date']))->format('w');
            if ($r['date'] >= $this->f->from) {
                $now[$w] += $r['value'];
            } elseif ($r['date'] >= $prevFrom && $r['date'] <= $prevTo) {
                $before[$w] += $r['value'];
            }
        }
        $countNow = self::weekdayCounts($this->f->from, $this->f->to);
        $countBefore = self::weekdayCounts($prevFrom, $prevTo);
        for ($k = 0; $k < 7; $k++) {
            $w = ($this->weekStart + $k) % 7;
            $this->weekdays[] = [
                'day'      => $w,
                'value'    => $countNow[$w] > 0 ? $now[$w] / $countNow[$w] : 0.0,
                'previous' => $countBefore[$w] > 0 ? $before[$w] / $countBefore[$w] : 0.0,
            ];
        }
    }

    /** @return list<int> how many Sundays, Mondays… a range has */
    private static function weekdayCounts(string $from, string $to): array
    {
        $counts = array_fill(0, 7, 0);
        $days = (int) (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days + 1;
        $first = (int) (new DateTimeImmutable($from))->format('w');
        for ($w = 0; $w < 7; $w++) {
            $counts[($first + $w) % 7] = intdiv($days, 7) + ($w < $days % 7 ? 1 : 0);
        }
        return $counts;
    }

    /* ---------- Comparison table ---------- */

    /** The month of the range's last day against the month before and the average of up to six before it. */
    private function compare(array $rows): void
    {
        $kind = $this->f->compare === 'income' ? 'in' : 'out';
        $month = $this->compareMonth;
        $first = $this->firstMovement();
        $from = (new DateTimeImmutable($month->from))->modify('-' . self::COMPARE_MONTHS . ' months')->format('Y-m-d');
        $since = $first === null ? $month->from : max($from, substr($first, 0, 7) . '-01');
        $this->compareMonths = max(0, self::monthsBetween($since, $month->from));
        $prevKey = (new DateTimeImmutable($month->from))->modify('-1 month')->format('Y-m');

        $byMonth = [];
        foreach ($rows as $r) {
            if ($r['kind'] === $kind && $this->counts($r) && $r['date'] >= $from && $r['date'] <= $month->to) {
                $byMonth[$r['category']][substr($r['date'], 0, 7)] = ($byMonth[$r['category']][substr($r['date'], 0, 7)] ?? 0.0) + $r['value'];
            }
        }
        $sparkMonths = [];
        for ($k = self::COMPARE_MONTHS - 1; $k >= 0; $k--) {
            $sparkMonths[] = (new DateTimeImmutable($month->from))->modify("-{$k} months")->format('Y-m');
        }
        $thisKey = substr($month->from, 0, 7);
        $total = 0.0;
        foreach ($byMonth as $cat => $months) {
            $current = $months[$thisKey] ?? 0.0;
            $history = 0.0;
            foreach ($months as $key => $v) {
                if ($key < $thisKey && $key . '-01' >= $since) {
                    $history += $v;
                }
            }
            $average = $this->compareMonths > 0 ? $history / $this->compareMonths : null;
            if ($current < 0.005 && ($months[$prevKey] ?? 0.0) < 0.005 && ($average ?? 0.0) < 0.005) {
                continue;
            }
            $total += max(0.0, $current);
            $this->compare[] = [
                'id'       => $cat === 0 ? null : $cat,
                'current'  => $current,
                'previous' => $months[$prevKey] ?? 0.0,
                'average'  => $average,
                'spark'    => array_map(static fn (string $k) => $months[$k] ?? 0.0, $sparkMonths),
                'share'    => null,
            ] + $this->name($cat);
        }
        foreach ($this->compare as $i => $row) {
            $this->compare[$i]['share'] = $total > 0 ? max(0.0, $row['current']) / $total * 100 : null;
        }
        usort($this->compare, static fn (array $a, array $b) => [$b['current'], $b['average'] ?? 0.0] <=> [$a['current'], $a['average'] ?? 0.0]);
    }

    /* ---------- Net worth and the exchange-rate effect ---------- */

    private function worth(): void
    {
        $f = $this->f;
        $accounts = 'a.user_id = ? AND a.include_in_net_worth = 1 AND a.archived_at IS NULL' . ($f->currency !== 'all' ? ' AND a.currency_code = ?' : '');
        $params = static fn (array $p) => $f->currency !== 'all' ? [...$p, $f->currency] : $p;

        // Balances per currency at the end of the day before the range.
        $stmt = $this->db->prepare(
            "SELECT code, SUM(amount) FROM (
               SELECT a.currency_code AS code, a.opening_balance AS amount FROM accounts a WHERE a.opening_date < ? AND {$accounts}
               UNION ALL
               SELECT e.currency_code, e.amount FROM entries e
                 JOIN operations o ON o.id = e.operation_id AND o.user_id = e.user_id
                 JOIN accounts a ON a.id = e.account_id AND a.user_id = e.user_id
               WHERE o.occurred_on < ? AND {$accounts}
             ) x GROUP BY code"
        );
        $stmt->execute([$f->from, ...$params([$this->userId]), $f->from, ...$params([$this->userId])]);
        $balance = array_map('floatval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));

        // What changed each day of the range (an account opened counts as money coming in).
        $stmt = $this->db->prepare(
            "SELECT day, code, SUM(amount) AS amount FROM (
               SELECT a.opening_date AS day, a.currency_code AS code, a.opening_balance AS amount FROM accounts a
               WHERE a.opening_date BETWEEN ? AND ? AND {$accounts}
               UNION ALL
               SELECT o.occurred_on, e.currency_code, e.amount FROM entries e
                 JOIN operations o ON o.id = e.operation_id AND o.user_id = e.user_id
                 JOIN accounts a ON a.id = e.account_id AND a.user_id = e.user_id
               WHERE o.occurred_on BETWEEN ? AND ? AND {$accounts}
             ) x GROUP BY day, code ORDER BY day"
        );
        $stmt->execute([$f->from, $f->to, ...$params([$this->userId]), $f->from, $f->to, ...$params([$this->userId])]);
        $changes = [];
        foreach ($stmt->fetchAll() as $c) {
            $changes[(string) $c['day']][(string) $c['code']] = (float) $c['amount'];
        }

        $before = (new DateTimeImmutable($f->from))->modify('-1 day')->format('Y-m-d');
        $this->worthStart = $this->value($balance, $before);
        $start = $this->worthStart;
        foreach ($this->buckets as $b) {
            $flows = 0.0;
            $known = true;
            foreach ($changes as $day => $byCode) {
                if ($day < $b['from'] || $day > $b['to']) {
                    continue;
                }
                foreach ($byCode as $code => $amount) {
                    $balance[$code] = ($balance[$code] ?? 0.0) + $amount;
                    $v = $this->valuation->toBase(self::text($amount), $code, $day);
                    if ($v === null) {
                        $known = false;
                    } else {
                        $flows += $v;
                    }
                }
            }
            $end = $this->value($balance, $b['to']);
            $this->worth[] = $end;
            $this->fx[] = $end === null || $start === null || !$known ? null : $end - $start - $flows;
            $start = $end;
        }
    }

    /** @param array<string, float> $balance */
    private function value(array $balance, string $date): ?float
    {
        $total = 0.0;
        foreach ($balance as $code => $amount) {
            if (abs($amount) < 1e-9) {
                continue;
            }
            $v = $this->valuation->toBase(self::text($amount), $code, min($date, $this->valuation->today));
            if ($v === null) {
                $this->complete = false;
                return null;
            }
            $total += $v;
        }
        return $total;
    }

    /* ---------- Helpers ---------- */

    private static function text(float $amount): string
    {
        return number_format($amount, 8, '.', '');
    }

    /** @return array{name: string, color: string} */
    private function name(int $id): array
    {
        return $this->names[$id] ?? ['name' => t('overview.uncategorised'), 'color' => 'var(--ink-3)'];
    }

    /** @return array<int, array{name: string, color: string}> */
    private function categoryNames(): array
    {
        $stmt = $this->db->prepare('SELECT id, name, color FROM categories WHERE user_id = ?');
        $stmt->execute([$this->userId]);
        $out = [];
        foreach ($stmt->fetchAll() as $c) {
            $out[(int) $c['id']] = ['name' => (string) $c['name'], 'color' => (string) $c['color']];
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

    private static function monthsBetween(string $from, string $to): int
    {
        return ((int) substr($to, 0, 4) - (int) substr($from, 0, 4)) * 12 + (int) substr($to, 5, 2) - (int) substr($from, 5, 2);
    }
}
