<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CurrencyRepository;
use App\Support\Format;

/**
 * Converts the signed-in user's amounts to their base currency, for display.
 * Each movement converts at the rate of its own date; balances "now" at the
 * latest rate. Results are derived figures (see RateTable) and are never
 * stored.
 */
final class Valuation
{
    public readonly string $base;
    public readonly int $decimals;
    public readonly string $today;
    public readonly RateTable $rates;
    /** @var array<string, true> currencies asked for that have no rate at all */
    private array $missing = [];

    /** @param array<string, mixed> $user  users row */
    public static function forUser(array $user, ?RateService $service = null): self
    {
        $service ??= new RateService();
        $service->ensureLatest();
        // A few missing days this user's movements need, per page view (no cron on the host).
        $service->fillHistory((int) $user['id']);
        $codes = array_column((new CurrencyRepository())->forUser((int) $user['id']), 'code');
        $table = $service->table(array_merge($codes, [(string) $user['base_currency']]), Format::today(), (int) $user['id']);
        return new self((string) $user['base_currency'], $table, $service->latestDate() ?: null);
    }

    public function __construct(string $base, RateTable $rates, private ?string $asOf = null)
    {
        $this->base = $base;
        $this->rates = $rates;
        $this->today = Format::today();
        $currency = (new CurrencyRepository())->find($base);
        $this->decimals = (int) ($currency['decimals'] ?? 2);
    }

    /** $amount (exact string) in $code on $date, in the base currency; null when a rate is missing. */
    public function toBase(string $amount, string $code, ?string $date = null): ?float
    {
        $value = $this->rates->convert($amount, $code, $this->base, $date ?? $this->today);
        if ($value === null) {
            $this->missing[$code] = true;
        }
        return $value;
    }

    /** Market date of the latest stored rates, or null when there are none yet. */
    public function ratesDate(): ?string
    {
        return $this->asOf;
    }

    /** @return list<string> currencies that could not be converted so far */
    public function missing(): array
    {
        return array_keys($this->missing);
    }

    /** A converted value as a base-currency figure (escaped HTML), or a dash. */
    public function figure(?float $value): string
    {
        return $value === null ? '<span class="ink-3">—</span>' : Format::figure(self::fixed($value, $this->decimals), $this->decimals);
    }

    public function number(?float $value): string
    {
        return $value === null ? '—' : Format::number(self::fixed($value, $this->decimals), $this->decimals);
    }

    /** Float → fixed decimal string for the formatter ('-0.00' becomes '0.00'). */
    public static function fixed(float $value, int $decimals): string
    {
        $text = number_format($value, $decimals, '.', '');
        return preg_match('/^-0(\.0+)?$/', $text) ? ltrim($text, '-') : $text;
    }
}
