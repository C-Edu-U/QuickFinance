<?php

declare(strict_types=1);

use App\Repositories\AccountRepository;
use App\Services\Ledger;
use App\Services\RateService;
use Tests\Support\Fixtures;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

/** A user holding 4,000,000 COP and 1,000 USD since 1 Jan 2001, with known 2001 rates. */
function fxUser(string $name): array
{
    [$user, $c] = Fixtures::signedIn($name);
    $uid = (int) $user['id'];
    $repo = new AccountRepository();
    $cop = $repo->create($uid, ['name' => 'COP bank', 'kind' => 'bank', 'currency_code' => 'COP', 'opening_balance' => '4000000',
        'opening_date' => '2001-01-01', 'last4' => null, 'include_in_net_worth' => 1]);
    $usd = $repo->create($uid, ['name' => 'USD bank', 'kind' => 'bank', 'currency_code' => 'USD', 'opening_balance' => '1000',
        'opening_date' => '2001-01-01', 'last4' => null, 'include_in_net_worth' => 1]);
    $rates = new RateService();
    $rates->store('2001-01-31', ['COP' => '4000']);
    $rates->store('2001-02-28', ['COP' => '5000']);
    return [$uid, $c, $cop, $usd];
}

test('currencies: holdings and the exchange-rate effect of a month', function () {
    clearTestRates();
    try {
        [$uid, $c, $cop] = fxUser('Ccy Effect');
        // Spent 400,000 COP on the 15th (rate of the 31st of Jan applies: 4,000 → 100 USD).
        (new Ledger())->save($uid, ['type' => 'expense', 'account_id' => $cop, 'amount' => '400000',
            'category_id' => categoryId($uid, 'expense', 'Fazer compra'), 'occurred_on' => '2001-02-15']);

        $body = $c->get('/currencies?month=2001-02')->body;
        assertContains('February 2001', $body);
        // Start: 4,000,000/4,000 + 1,000 = 2,000. End: 3,600,000/5,000 + 1,000 = 1,720. Flows: −100.
        // Effect: 1,720 − 2,000 − (−100) = −180.
        assertContains('−180<span class="fig-dec">.00</span>', $body, 'exchange-rate effect');
        assertContains('1,720<span class="fig-dec">.00</span> <span class="ccy-code">USD</span>', $body, 'consolidated at month end');
        assertContains('3,600,000', $body, 'COP balance at month end');
        assertContains('−400,000', $body, 'COP out in the month');
        assertContains('720<span class="fig-dec">.00</span>', $body, 'COP in USD at the end-of-month rate');
    } finally {
        clearTestRates();
    }
});

test('currencies: a conversion shows applied rate, spread and cost', function () {
    clearTestRates();
    try {
        [$uid, $c, $cop, $usd] = fxUser('Ccy Spread');
        (new Ledger())->save($uid, ['type' => 'conversion', 'from_account_id' => $usd, 'to_account_id' => $cop, 'amount' => '100',
            'to_amount' => '480000', 'fee' => '2', 'occurred_on' => '2001-02-28']);
        $body = $c->get('/currencies?month=2001-02')->body;
        assertContains('1 USD = 4,800.00 COP', $body, 'applied');
        assertContains('−4.00 %', $body, 'against 5,000 that day');
        assertContains('cost 4.00 USD', $body, '20,000 COP short, at 5,000');
        assertContains('1 operations · fees 2.00', $body);
    } finally {
        clearTestRates();
    }
});

test('currencies: your own rate for a day, validated and private', function () {
    [$ana, $a] = Fixtures::signedIn('Ccy Ana');
    [$ben] = Fixtures::signedIn('Ccy Ben');
    $today = App\Support\Format::today();

    $bad = $a->postJson('/currencies/rates', ['currency_code' => 'USD', 'rate_date' => '2999-01-01', 'per_usd' => '-1']);
    assertSame(422, $bad->status);
    assertTrue(count($bad->json()['errors']) === 3, 'currency, date and rate all refused');

    assertSame(200, $a->postJson('/currencies/rates', ['currency_code' => 'COP', 'rate_date' => $today, 'per_usd' => '4000'])->status);
    $page = $a->get('/currencies')->body;
    assertContains('ms-1">your rate</span>', $page, 'badge on the row');
    assertContains('1 USD = 4000 COP', $page);
    assertSame([], (new RateService())->overrides((int) $ben['id']), 'Ben has none');
    assertSame(4000.0, (new RateService())->table(['COP'], $today, (int) $ana['id'])->perUsd('COP', $today));

    assertSame(200, $a->postJson('/currencies/rates/delete', ['currency_code' => 'COP', 'rate_date' => $today])->status);
    assertSame([], (new RateService())->overrides((int) $ana['id']));
    assertNotContains('ms-1">your rate</span>', $a->get('/currencies')->body, 'badge gone');
});

test('currencies: month navigation stays within the past', function () {
    [, $c] = Fixtures::signedIn('Ccy Months');
    $thisMonth = substr(App\Support\Format::today(), 0, 7);
    $body = $c->get('/currencies?month=2999-01')->body;
    assertNotContains('January 2999', $body, 'the future is clamped to this month');
    assertNotContains('aria-label="Next month"', $body, 'no next month from the current one');
    assertContains('month=' . (new DateTimeImmutable($thisMonth . '-01'))->modify('-1 month')->format('Y-m'), $body);
    assertSame(200, $c->get('/currencies?month=nonsense')->status);
});
