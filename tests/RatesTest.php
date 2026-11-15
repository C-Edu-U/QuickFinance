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
    /** @var list<string> */
    public array $asked = [];
    public ?string $latestDate = null;

    /** @param array<string, array<string, string>|null> $days  date => rates (null = failure) */
    public function __construct(private array $days, private string $first = '2001-01-01')
    {
    }

    public function firstDay(): string
    {
        return $this->first;
    }

    public function fetch(?string $date, array $codes): ?array
    {
        $this->calls++;
        $this->asked[] = $date ?? "latest";
        $rates = $this->days[$date ?? "latest"] ?? null;
        // "missing" plays a day the source does not have (both mirrors answer 404).
        $this->notFound = $rates === "missing";
        if ($rates === null || $rates === "missing") {
            return null;
        }
        return ["date" => $date ?? ($this->latestDate ?? "2001-06-30"), "rates" => $rates];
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

/** Pretends the last fetch of $date happened $minutes ago. */
function ageFetch(string $date, int $minutes): void
{
    Database::connection()->prepare('UPDATE rate_fetches SET attempted_at = UTC_TIMESTAMP() - INTERVAL ? MINUTE WHERE rate_date = ?')
        ->execute([$minutes, $date]);
}

test('rates: latest is fetched once a day, then every few hours while behind', function () {
    clearTestRates();
    try {
        // The source has not published "today" (2001-06-30) yet: it answers the day before.
        $source = new FakeRateSource(['latest' => ['USD' => '1', 'COP' => '2500']]);
        $source->latestDate = '2001-06-29';
        $service = new RateService(null, $source, '2001-06-30');
        assertSame('first', $service->ensureLatest());
        assertSame('', $service->ensureLatest(), 'nothing due right after');
        assertSame(1, $source->calls);

        ageFetch('2001-06-30', RateService::REFRESH_HOURS * 60 + 1);
        $source->latestDate = '2001-06-30';
        assertSame('behind', $service->ensureLatest(), 'stored rates still behind today');
        assertSame('2001-06-30', $service->latestDate());
    } finally {
        clearTestRates();
    }
});

test('rates: a failed latest fetch is retried after an hour', function () {
    clearTestRates();
    try {
        $source = new FakeRateSource([]);
        $service = new RateService(null, $source, '2001-06-30');
        assertSame('first', $service->ensureLatest());
        assertSame('', $service->ensureLatest(), 'not within the hour');
        ageFetch('2001-06-30', 61);
        assertSame('retry', $service->ensureLatest());
        assertSame(2, $source->calls);
    } finally {
        clearTestRates();
    }
});

test('rates: once current, only currencies marked for the day are refreshed', function () {
    clearTestRates();
    $db = Database::connection();
    try {
        $user = Fixtures::user('Rate Intraday');
        $repo = new \App\Repositories\CurrencyRepository();
        $repo->addForUser((int) $user['id'], 'COP', true);
        $repo->addForUser((int) $user['id'], 'EUR');

        $source = new FakeRateSource(['latest' => ['USD' => '1', 'COP' => '2500', 'EUR' => '1.10']]);
        $service = new RateService(null, $source, '2001-06-30');
        assertSame('first', $service->ensureLatest());
        assertTrue(in_array('COP', $service->intradayCodes(), true), 'COP is marked');

        $source = new FakeRateSource(['latest' => ['USD' => '1', 'COP' => '2600', 'EUR' => '1.20']]);
        $service = new RateService(null, $source, '2001-06-30');
        ageFetch('2001-06-30', RateService::REFRESH_HOURS * 60 + 1);
        assertSame('intraday', $service->ensureLatest());
        $table = $service->table(['COP', 'EUR'], '2001-06-30');
        assertSame(2600.0, $table->perUsd('COP', '2001-06-30'), 'refreshed');
        $eurIntraday = in_array('EUR', $service->intradayCodes(), true);   // another user may have marked it
        assertSame($eurIntraday ? 1.2 : 1.1, $table->perUsd('EUR', '2001-06-30'), 'unmarked currencies keep the morning rate');
        assertSame('', $service->ensureLatest(), 'next refresh in a few hours');

        $repo->setIntraday((int) $user['id'], 'COP', false);
        $row = $db->prepare('SELECT intraday FROM user_currencies WHERE user_id = ? AND currency_code = ?');
        $row->execute([(int) $user['id'], 'COP']);
        assertSame(0, (int) $row->fetchColumn(), 'switched off');
    } finally {
        clearTestRates();
    }
});

test("rates: history fills the days a user's movements need, a few per page", function () {
    clearTestRates();
    $db = Database::connection();
    try {
        $user = Fixtures::user('Rate History');
        $id = (int) $user['id'];
        $db->prepare("INSERT INTO accounts (user_id, name, currency_code, opening_date) VALUES (?, 'Old', 'USD', '2001-02-01')")->execute([$id]);
        $op = $db->prepare("INSERT INTO operations (user_id, type, occurred_on) VALUES (?, 'expense', ?)");
        foreach (['2001-02-10', '2001-02-11', '2001-02-12', '2001-02-12', '2001-07-01'] as $day) {
            $op->execute([$id, $day]);
        }
        $source = new FakeRateSource([
            '2001-02-12' => ['USD' => '1', 'COP' => '2200'],
            '2001-02-11' => ['USD' => '1', 'COP' => '2190'],
            '2001-02-10' => ['USD' => '1', 'COP' => '2180'],
            '2001-02-01' => 'missing',
        ]);
        $service = new RateService(null, $source, '2001-06-30');
        assertSame(0, $service->fillHistory($id, 5, -1), 'out of time budget: nothing fetched');
        assertSame(0, $source->calls);
        assertSame(2, $service->fillHistory($id, 2));
        assertSame(['2001-02-12', '2001-02-11'], $source->asked, 'newest first, within the limit, never today or later');
        assertSame(1, $service->fillHistory($id, 5));
        assertSame(['2001-02-12', '2001-02-11', '2001-02-10', '2001-02-01'], $source->asked);
        assertSame(0, $service->fillHistory($id, 5), 'the source lacks 2001-02-01');
        assertSame(4, $source->calls, 'an unavailable day is never asked again');

        clearTestRates();
        $late = new FakeRateSource([], '2001-02-11');
        (new RateService(null, $late, '2001-06-30'))->fillHistory($id, 9);
        assertSame(['2001-02-12', '2001-02-11'], $late->asked, "nothing before the source's first day");
    } finally {
        $db->exec("DELETE FROM operations WHERE occurred_on BETWEEN '2001-01-01' AND '2001-12-31'");
        clearTestRates();
    }
});
