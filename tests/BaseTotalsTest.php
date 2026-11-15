<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\AccountRepository;
use App\Services\Ledger;
use App\Services\RateService;
use App\Support\Format;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\test;

test('accounts: net worth and groups in the base currency, at the latest rate', function () {
    [$uid, $a, $c] = ledgerUser('Base Net');
    $today = Format::today();
    $rates = new RateService();
    // Today's rates for this user only, so the numbers do not depend on the market.
    foreach (['EUR' => '0.5', 'COP' => '4000', 'USDT' => '1', 'BTC' => '0.00002'] as $code => $per) {
        $rates->setOverride($uid, $code, $today, $per);
    }
    (new AccountRepository())->update($uid, $a['btc'], ['name' => 'Ledger', 'kind' => 'wallet', 'currency_code' => 'BTC', 'opening_balance' => '0.1',
        'opening_date' => '2026-01-01', 'last4' => null, 'include_in_net_worth' => 0]);

    // usd 500 + usd2 0 + eur 100/0.5=200 + cop 1,000,000/4000=250 + usdt 2000 = 2,950 (BTC left out)
    $body = $c->get('/accounts')->body;
    assertContains('2,950<span class="fig-dec">.00</span> <span class="ccy-code">USD</span>', $body, 'net worth');
    assertContains('5,000<span class="fig-dec">.00</span>', $body, 'BTC still converted in its row: 0.1 / 0.00002');
    assertContains('>In USD<', $body);
    assertContains('2,000<span class="fig-dec">.00</span>', $body, 'crypto and exchanges group: USDT only');

    Database::connection()->prepare("UPDATE users SET base_currency = 'EUR' WHERE id = ?")->execute([$uid]);
    assertContains('1,475<span class="fig-dec">.00</span> <span class="ccy-code">EUR</span>', $c->get('/accounts')->body, 'same wealth in EUR');
});

test('transactions: money in, out and kept, each day at its own rate', function () {
    clearTestRates();
    try {
        [$uid, $a, $c] = ledgerUser('Base Period');
        $rates = new RateService();
        $rates->store('2001-02-01', ['COP' => '4000', 'USDT' => '1']);
        $rates->store('2001-02-15', ['COP' => '5000', 'USDT' => '1']);
        $l = new Ledger();
        $l->save($uid, ['type' => 'income', 'account_id' => $a['usd'], 'amount' => '2400', 'category_id' => categoryId($uid, 'income', 'Salário'), 'occurred_on' => '2001-02-01']);
        $l->save($uid, ['type' => 'expense', 'account_id' => $a['cop'], 'amount' => '400000', 'category_id' => categoryId($uid, 'expense', 'Fazer compra'), 'occurred_on' => '2001-02-01']);
        $l->save($uid, ['type' => 'expense', 'account_id' => $a['cop'], 'amount' => '500000', 'category_id' => categoryId($uid, 'expense', 'Fazer compra'), 'occurred_on' => '2001-02-15']);
        $l->save($uid, ['type' => 'conversion', 'from_account_id' => $a['usd'], 'to_account_id' => $a['cop'], 'amount' => '100', 'to_amount' => '400000', 'fee' => '1', 'occurred_on' => '2001-02-01']);
        $l->save($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '999', 'category_id' => categoryId($uid, 'expense', 'Viagem'), 'occurred_on' => '2001-02-10', 'exclude_from_stats' => true]);

        $body = $c->get('/transactions?period=custom&from=2001-02-01&to=2001-02-28')->body;
        // in 2400; out 100 (400,000 at 4,000) + 100 (500,000 at 5,000) + 1 fee = 201; kept 2199; moved 100. The 999 is left out.
        assertContains('2,199<span class="fig-dec">.00</span> <span class="ccy-code">USD</span>', $body, 'kept');
        assertContains('<div class="read-val credit fig">2,400<span class="fig-dec">.00</span></div>', $body, 'money in');
        assertContains('<div class="read-val debit fig">201<span class="fig-dec">.00</span></div>', $body, 'money out');
        assertContains('<div class="read-val ink-2 fig">100<span class="fig-dec">.00</span></div>', $body, 'between accounts');
        assertContains('+2,299<span class="fig-dec">.00</span>', $body, 'day net on the 1st');
        assertContains('−100<span class="fig-dec">.00</span>', $body, 'day net on the 15th');
        assertNotContains('999', strip_tags(explode('<div class="sheet">', $body)[0]), 'excluded movement not in the totals');
    } finally {
        clearTestRates();
    }
});

test('detail panel: base equivalent and the market rate of that day', function () {
    clearTestRates();
    try {
        [$uid, $a, $c] = ledgerUser('Base Detail');
        (new RateService())->store('2001-03-01', ['COP' => '4000', 'USDT' => '1']);
        [$id] = (new Ledger())->save($uid, ['type' => 'conversion', 'from_account_id' => $a['usdt'], 'to_account_id' => $a['cop'],
            'amount' => '500', 'to_amount' => '1960000', 'occurred_on' => '2001-03-01']);
        $html = $c->get("/transactions/{$id}/detail")->body;
        assertContains('≈ 500<span class="fig-dec">.00</span> USD', $html);
        assertContains('1 USDT = 4,000 COP', $html, 'market rate that day');
        assertContains('−2.00 %', $html, 'applied 3,920 vs market 4,000');
    } finally {
        clearTestRates();
    }
});
