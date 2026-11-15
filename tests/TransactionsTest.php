<?php

declare(strict_types=1);

use App\Services\Ledger;
use App\Support\Format;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

test('transactions page: empty state for a new user', function () {
    [, , $c] = ledgerUser('Tx Empty');
    $body = $c->get('/transactions')->body;
    assertContains(e(t('transactions.empty_title')), $body);
    assertNotContains(t('modules.not_built'), $body, 'no longer a placeholder');
});

test('transactions page: grouped by day, newest first, with signs and currencies', function () {
    [$uid, $a, $c] = ledgerUser('Tx List');
    $ledger = new Ledger();
    $today = Format::today();
    $yesterday = (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
    $ledger->save($uid, ['type' => 'expense', 'account_id' => $a['cop'], 'amount' => '38000', 'category_id' => categoryId($uid, 'expense', 'Comida e bebida'),
        'occurred_on' => '2026-09-10', 'description' => 'Almuerzo', 'merchant' => 'Café Quindío', 'tags' => 'nomad', 'adjustment' => 'fee']);
    $ledger->save($uid, ['type' => 'income', 'account_id' => $a['usdt'], 'amount' => '2400', 'category_id' => categoryId($uid, 'income', 'Salário'), 'occurred_on' => $yesterday]);
    $ledger->save($uid, ['type' => 'conversion', 'from_account_id' => $a['usdt'], 'to_account_id' => $a['cop'], 'amount' => '500', 'to_amount' => '1955000', 'fee' => '2.5', 'occurred_on' => $today]);

    $body = $c->get('/transactions')->body;
    assertContains('3 movements', $body);
    $todayAt = strpos($body, '<span class="d">Today</span>');
    $yesterdayAt = strpos($body, '<span class="d">Yesterday</span>');
    $olderAt = strpos($body, 'Thursday · 10/09/2026');
    assertTrue($todayAt !== false && $yesterdayAt !== false && $olderAt !== false && $todayAt < $yesterdayAt && $yesterdayAt < $olderAt, 'day bands in order');

    assertContains('USDT → COP', $body, 'paired movement without description');
    assertContains('→ 1,955,000 COP', $body);
    assertContains('fee 2.50 USDT', $body);
    assertContains('+2,400<span class="fig-dec">.00</span>', $body);
    assertContains('−38,000', $body);
    assertContains('Café Quindío · Fee', $body);
    assertContains('#nomad', $body);
});

test('transactions page: 50 per page, newer and older links', function () {
    [$uid, $a, $c] = ledgerUser('Tx Pages');
    $ledger = new Ledger();
    $cat = categoryId($uid, 'expense', 'Gasolina');
    for ($i = 1; $i <= 51; $i++) {
        $ledger->save($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '1', 'category_id' => $cat,
            'occurred_on' => sprintf('2026-08-%02d', ($i % 28) + 1), 'description' => "Fuel {$i}"]);
    }
    $first = $c->get('/transactions')->body;
    assertSame(50, substr_count($first, 'class="tx-row"'));
    assertContains('Page 1 of 2', $first);
    assertContains('/transactions?page=2', $first);
    $second = $c->get('/transactions?page=2')->body;
    assertSame(1, substr_count($second, 'class="tx-row"'));
    assertContains('href="/transactions">Newer', $second, 'newer goes back to the first page');
    assertSame(1, substr_count($c->get('/transactions?page=99')->body, 'class="tx-row"'), 'past the end shows the last page');
    assertSame(50, substr_count($c->get('/transactions?page=abc')->body, 'class="tx-row"'), 'nonsense shows the first');
});

test("transactions page shows only the user's own movements, escaped", function () {
    [$uid, $a, $c] = ledgerUser('Tx Mine');
    [$other, $b] = ledgerUser('Tx Theirs');
    (new Ledger())->save($other, ['type' => 'expense', 'account_id' => $b['usd'], 'amount' => '5', 'category_id' => categoryId($other, 'expense', 'Gasolina'), 'description' => 'Their secret']);
    (new Ledger())->save($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '5', 'category_id' => categoryId($uid, 'expense', 'Gasolina'), 'description' => '<script>alert(1)</script>']);
    $body = $c->get('/transactions')->body;
    assertNotContains('Their secret', $body);
    assertNotContains('<script>alert(1)</script>', $body);
    assertContains('&lt;script&gt;alert(1)&lt;/script&gt;', $body);
});

test('balances on the accounts page include movements', function () {
    [$uid, $a, $c] = ledgerUser('Tx Balances');
    (new Ledger())->save($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '120.75', 'category_id' => categoryId($uid, 'expense', 'Gasolina')]);
    $body = $c->get('/accounts')->body;
    assertContains('379<span class="fig-dec">.25</span>', $body, 'Revolut: 500 − 120.75');
});
