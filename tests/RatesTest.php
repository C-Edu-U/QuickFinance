<?php

declare(strict_types=1);

use App\Core\Database;
use App\Services\RateService;
use App\Services\RateSource;
use App\Services\RateTable;
use Tests\Support\Fixtures;

use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

/** A source that answers from memory and counts calls; no network. */
final class FakeRateSource extends RateSource
{
    public int $calls = 0;

    /** @param array<string, array<string, string>|null> $days  date => rates (null = failure) */
    public function __construct(private array $days)
    {
    }

    public function fetch(?string $date, array $codes): ?array
    {
        $this->calls++;
        $rates = $this->days[$date ?? 'latest'] ?? null;
        return $rates === null ? null : ['date' => $date ?? '2001-06-30', 'rates' => $rates];
    }
}

/** Rate rows of the test year are removed before and after each test that uses them. */
function clearTestRates(): void
{
    $db = Database::connection();
    $db->exec("DELETE FROM exchange_rates WHERE rate_date BETWEEN '2001-01-01' AND '2001-12-31'");
    $db->exec("DELETE FROM rate_fetches WHERE rate_date BETWEEN '2001-01-01' AND '2001-12-31'");
}

test('rates: source values become exact decimal strings, only for known currencies', function () {
    assertSame('0.000014945619', RateSource::decimal(1.4945619E-5), 'scientific notation becomes a plain decimal');
    assertSame('3322.56554083', RateSource::decimal(3322.56554083));
    assertSame('1', RateSource::decimal(1.0));
    $parsed = RateSource::parse(['date' => '2026-11-14', 'usd' => ['cop' => 3322.5, 'btc' => 1.5E-5, 'doge' => 9.1, 'eur' => 'x']], ['USD', 'COP', 'BTC', 'EUR']);
    assertSame(['USD' => '1', 'COP' => '3322.5', 'BTC' => '0.000015'], $parsed['rates']);
    assertSame(null, RateSource::parse(['date' => 'yesterday', 'usd' => ['cop' => 1]], ['COP']));
});

test('rates: lookup uses the day, else the closest earlier day, else the earliest later one', function () {
    $t = new RateTable([
        ['currency_code' => 'COP', 'rate_date' => '2026-01-05', 'per_usd' => '4000'],
        ['currency_code' => 'COP', 'rate_date' => '2026-01-08', 'per_usd' => '3900'],
        ['currency_code' => 'EUR', 'rate_date' => '2026-01-08', 'per_usd' => '0.9'],
    ], [['currency_code' => 'COP', 'rate_date' => '2026-01-07', 'per_usd' => '3950']]);
    assertSame(4000.0, $t->perUsd('COP', '2026-01-05'));
    assertSame(4000.0, $t->perUsd('COP', '2026-01-06'), 'weekend: earlier day');
    assertSame(3950.0, $t->perUsd('COP', '2026-01-07'), 'the user override wins');
    assertSame(3900.0, $t->perUsd('COP', '2026-12-31'));
    assertSame(4000.0, $t->perUsd('COP', '2025-01-01'), 'before history: earliest known');
    assertSame(1.0, $t->perUsd('USD', '1999-01-01'));
    assertSame(null, $t->perUsd('BTC', '2026-01-08'), 'unknown');
    assertSame(1000.0, round($t->convert('3900000', 'COP', 'USD', '2026-01-08'), 6));
    assertSame(900.0, round($t->convert('3900000', 'COP', 'EUR', '2026-01-08'), 6), 'cross rate through USD');
    assertSame('12.5', (string) $t->convert('12.5', 'COP', 'COP', '2026-01-08'), 'same currency untouched');
    assertSame(null, $t->convert('1', 'BTC', 'USD', '2026-01-08'));
});

test('rates: backfill stores missing days, newest first, within the limit', function () {
    clearTestRates();
    try {
        $source = new FakeRateSource([
            '2001-03-03' => ['USD' => '1', 'COP' => '2300', 'ZZZ' => '7'],
            '2001-03-02' => ['USD' => '1', 'COP' => '2290'],
            '2001-03-01' => ['USD' => '1', 'COP' => '2280'],
        ]);
        $service = new RateService(null, $source);
        assertSame(2, $service->backfill('2001-03-01', '2001-03-03', 2));
        assertSame(2, $source->calls, 'stopped at the limit');
        $table = $service->table(['COP'], '2001-03-31');
        assertSame(2300.0, $table->perUsd('COP', '2001-03-03'));
        assertSame(2290.0, $table->perUsd('COP', '2001-03-02'));
        assertSame(2290.0, $table->perUsd('COP', '2001-03-01'), 'not fetched yet: earliest later');

        assertSame(1, $service->backfill('2001-03-01', '2001-03-03', 5), 'only the missing day');
        assertSame(3, $source->calls);
        $unknown = Database::connection()->query("SELECT COUNT(*) FROM exchange_rates WHERE currency_code = 'ZZZ'");
        assertSame(0, (int) ($unknown ? $unknown->fetchColumn() : 0), 'unknown currencies are not stored');
    } finally {
        clearTestRates();
    }
});

test('rates: a failed day is not retried within the hour', function () {
    clearTestRates();
    try {
        $source = new FakeRateSource(['2001-04-01' => null]);
        $service = new RateService(null, $source);
        assertSame(0, $service->backfill('2001-04-01', '2001-04-01', 5));
        assertSame(0, $service->backfill('2001-04-01', '2001-04-01', 5));
        assertSame(1, $source->calls, 'second run skipped the recent failure');
        Database::connection()->exec("UPDATE rate_fetches SET attempted_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR WHERE rate_date = '2001-04-01'");
        $service->backfill('2001-04-01', '2001-04-01', 5);
        assertSame(2, $source->calls, 'retried after an hour');
    } finally {
        clearTestRates();
    }
});

test("rates: a user's override applies to that user only", function () {
    clearTestRates();
    try {
        $ana = Fixtures::user('Rate Ana');
        $ben = Fixtures::user('Rate Ben');
        $service = new RateService(null, new FakeRateSource([]));
        $service->store('2001-05-10', ['COP' => '2400']);
        $service->setOverride((int) $ana['id'], 'COP', '2001-05-10', '2500');
        assertSame(2500.0, $service->table(['COP'], '2001-05-31', (int) $ana['id'])->perUsd('COP', '2001-05-10'));
        assertSame(2400.0, $service->table(['COP'], '2001-05-31', (int) $ben['id'])->perUsd('COP', '2001-05-10'));
        assertSame(2400.0, $service->table(['COP'], '2001-05-31', (int) $ana['id'])->perUsd('COP', '2001-05-11'), 'override is for that day only');
        $service->deleteOverride((int) $ana['id'], 'COP', '2001-05-10');
        assertSame(2400.0, $service->table(['COP'], '2001-05-31', (int) $ana['id'])->perUsd('COP', '2001-05-10'));
        assertTrue($service->overrides((int) $ana['id']) === [], 'none left');
    } finally {
        clearTestRates();
    }
});
