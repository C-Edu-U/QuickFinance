<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Text;
use DateTimeImmutable;

/**
 * The transactions page's filters, read from the query string. Everything
 * lives in the URL, so a filtered list can be bookmarked, shared with
 * yourself across devices, and stored as a saved view.
 *
 * Unknown or malformed values are dropped, never trusted: ids become
 * positive ints, currencies uppercase codes, dates real Y-m-d dates.
 */
final class TransactionFilters
{
    public const TYPES = ['expense', 'income', 'moves'];
    public const PERIODS = ['this_month', 'last_month', 'last_30', 'last_90', 'this_year', 'custom'];
    private const Q_MAX = 100;

    public string $q = '';
    public string $type = '';
    /** @var list<int> */
    public array $accounts = [];
    /** @var list<int> */
    public array $categories = [];
    /** @var list<string> */
    public array $currencies = [];
    public string $tag = '';
    public string $period = '';
    public string $from = '';
    public string $to = '';
    public string $group = 'day';
    /** Movements of one CSV import (from its result page). */
    public int $import = 0;

    /** @param array<string, mixed> $query */
    public static function fromQuery(array $query): self
    {
        $f = new self();
        $f->q = self::cut(Text::clean($query['q'] ?? ''), self::Q_MAX);
        $f->type = in_array($query['type'] ?? '', self::TYPES, true) ? (string) $query['type'] : '';
        $f->accounts = self::ids($query['account'] ?? []);
        $f->categories = self::ids($query['category'] ?? []);
        $f->currencies = self::codes($query['currency'] ?? []);
        $f->tag = self::cut(ltrim(Text::clean($query['tag'] ?? ''), '#'), 40);
        $f->period = in_array($query['period'] ?? '', self::PERIODS, true) ? (string) $query['period'] : '';
        if ($f->period === 'custom') {
            $f->from = self::date($query['from'] ?? '');
            $f->to = self::date($query['to'] ?? '');
            if ($f->from === '' && $f->to === '') {
                $f->period = '';
            } elseif ($f->from !== '' && $f->to !== '' && $f->from > $f->to) {
                [$f->from, $f->to] = [$f->to, $f->from];
            }
        }
        $f->group = ($query['group'] ?? '') === 'none' ? 'none' : 'day';
        $f->import = max(0, (int) filter_var($query['import'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['default' => 0]]));
        return $f;
    }

    /** Whether anything narrows the list (grouping does not). */
    public function isActive(): bool
    {
        return $this->q !== '' || $this->type !== '' || $this->accounts !== [] || $this->categories !== []
            || $this->currencies !== [] || $this->tag !== '' || $this->period !== '' || $this->import > 0;
    }

    /**
     * Date range of the period, relative to the user's today.
     *
     * @return array{0: ?string, 1: ?string} from, to (inclusive), null when open
     */
    public function range(string $today): array
    {
        $d = new DateTimeImmutable($today);
        return match ($this->period) {
            'this_month' => [$d->format('Y-m-01'), $d->format('Y-m-t')],
            'last_month' => [$d->modify('first day of last month')->format('Y-m-d'), $d->modify('last day of last month')->format('Y-m-d')],
            'last_30'    => [$d->modify('-29 days')->format('Y-m-d'), $today],
            'last_90'    => [$d->modify('-89 days')->format('Y-m-d'), $today],
            'this_year'  => [$d->format('Y-01-01'), $d->format('Y-12-31')],
            'custom'     => [$this->from ?: null, $this->to ?: null],
            default      => [null, null],
        };
    }

    /**
     * Query string parameters for this state; defaults are left out.
     *
     * @return array<string, mixed>
     */
    public function toQuery(): array
    {
        return array_filter([
            'q'        => $this->q,
            'type'     => $this->type,
            'account'  => $this->accounts,
            'category' => $this->categories,
            'currency' => $this->currencies,
            'tag'      => $this->tag,
            'period'   => $this->period,
            'from'     => $this->period === 'custom' ? $this->from : '',
            'to'       => $this->period === 'custom' ? $this->to : '',
            'group'    => $this->group === 'none' ? 'none' : '',
            'import'   => $this->import > 0 ? $this->import : '',
        ], static fn ($v) => $v !== '' && $v !== []);
    }

    /** URL of the transactions page with these filters plus overrides (null removes a key). */
    public function url(array $overrides = []): string
    {
        $query = $overrides + $this->toQuery();
        $query = array_filter($query, static fn ($v) => $v !== null && $v !== '' && $v !== []);
        $qs = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        // PHP writes list keys as account[0]; plain account[] is shorter and equivalent.
        $qs = preg_replace('/%5B\d+%5D=/', '%5B%5D=', $qs) ?? $qs;
        return url('/transactions') . ($qs !== '' ? '?' . $qs : '');
    }

    /** URL without one value of a multi-value filter, for its chip's ×. */
    public function urlWithout(string $key, int|string|null $value = null): string
    {
        $query = $this->toQuery();
        if ($value === null || !is_array($query[$key] ?? null)) {
            unset($query[$key]);
            if ($key === 'period') {
                unset($query['from'], $query['to']);
            }
        } else {
            $query[$key] = array_values(array_filter($query[$key], static fn ($v) => (string) $v !== (string) $value));
        }
        return (new self())->withQuery($query)->url();
    }

    /** Canonical query string (no page, no grouping), used as the identity of a saved view. */
    public function canonical(): string
    {
        $query = $this->toQuery();
        unset($query['group']);
        ksort($query);
        $qs = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        return preg_replace('/%5B\d+%5D=/', '%5B%5D=', $qs) ?? $qs;
    }

    /** @param array<string, mixed> $query */
    private function withQuery(array $query): self
    {
        return self::fromQuery($query);
    }

    /** @return list<int> */
    private static function ids(mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [$raw];
        $ids = [];
        foreach ($raw as $v) {
            $id = filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id !== false) {
                $ids[$id] = $id;
            }
        }
        return array_values(array_slice($ids, 0, 50));
    }

    /** @return list<string> */
    private static function codes(mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [$raw];
        $codes = [];
        foreach ($raw as $v) {
            $code = strtoupper(trim((string) (is_scalar($v) ? $v : '')));
            if (preg_match('/^[A-Z0-9]{2,10}$/', $code)) {
                $codes[$code] = $code;
            }
        }
        return array_values($codes);
    }

    private static function date(mixed $raw): string
    {
        $raw = is_string($raw) ? trim($raw) : '';
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
        return $d !== false && $d->format('Y-m-d') === $raw ? $raw : '';
    }

    private static function cut(string $value, int $max): string
    {
        return (int) preg_match_all('/./us', $value) > $max ? (string) preg_replace('/^(.{' . $max . '}).*$/us', '$1', $value) : $value;
    }
}
