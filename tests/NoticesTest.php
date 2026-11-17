<?php

declare(strict_types=1);

use App\Services\Notices;
use App\Services\RateTable;
use App\Services\Valuation;
use App\Support\Format;
use Tests\Support\Fixtures;
use Tests\Support\HttpClient;

use function Tests\Support\assertContains;
use function Tests\Support\assertSame;
use function Tests\Support\test;

test('notices: budgets over and near their limit, accounts that do not match; gone when settled', function () {
    [$uid, $a, $c] = ledgerUser('Notice Bell');
    $today = Format::today();
    $notices = static fn (): array => $c->get('/notices', ['Accept' => 'application/json'])->json();
    assertSame(['count' => 0, 'items' => []], $notices(), 'nothing to say at first');

    foreach (['Groceries' => ['100', '120'], 'Transport' => ['50', '45'], 'Housing' => ['500', '100']] as $category => [$limit, $spent]) {
        $c->postJson('/budgets', ['category_id' => categoryId($uid, 'expense', $category), 'amount' => $limit]);
        $c->postJson('/movements', ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => $spent,
            'category_id' => categoryId($uid, 'expense', $category), 'occurred_on' => $today]);
    }
    // The bank shows 4.75 less than the ledger's 235.00.
    $c->postJson('/reconcile', ['account_id' => $a['usd'], 'checked_on' => $today, 'actual' => '230.25']);

    $n = $notices();
    assertSame(3, $n['count'], 'Housing at 20 % is not worth a notice');
    assertSame(['Groceries is over its budget', 'Revolut does not match its last check', 'Transport is at 90 % of its budget'],
        array_column($n['items'], 'title'), 'most urgent first');
    assertSame(['120.00 of 100.00 USD this month', 'Off by −4.75 USD on ' . fmt_date($today), '45.00 of 50.00 USD this month'], array_column($n['items'], 'detail'));
    assertSame(['/budgets', '/reconcile', '/budgets'], array_column($n['items'], 'url'));
    assertSame(['debit', 'flag', 'flag'], array_column($n['items'], 'level'));

    // Recording the missing fee settles the account; raising the limit settles the budget.
    $c->postJson('/movements', ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '4.75',
        'category_id' => categoryId($uid, 'expense', 'Fees'), 'occurred_on' => $today, 'adjustment' => 'fee']);
    $c->postJson('/budgets', ['category_id' => categoryId($uid, 'expense', 'Groceries'), 'amount' => '400']);
    assertSame(['Transport is at 90 % of its budget'], array_column($notices()['items'], 'title'));

    [, , $other] = ledgerUser('Notice Other');
    assertSame(0, $other->get('/notices', ['Accept' => 'application/json'])->json()['count'], 'another user has none of them');
    assertSame(401, (new HttpClient())->get('/notices', ['Accept' => 'application/json'])->status, 'signed out');
});

test('notices: old or missing exchange rates', function () {
    [$uid, $a, $c] = ledgerUser('Notice Rates');
    $today = Format::today();
    // A COP account that does not match, valued without any rate for COP: its amount cannot be converted.
    $c->postJson('/reconcile', ['account_id' => $a['cop'], 'checked_on' => $today, 'actual' => '900000']);
    $stale = (new DateTimeImmutable($today))->modify('-6 days')->format('Y-m-d');
    $titles = array_column(Notices::for($uid, new Valuation('USD', new RateTable([]), $stale)), 'title');
    assertSame(['Bancolombia does not match its last check', 'No exchange rate for COP', 'Exchange rates are from ' . fmt_date($stale)], $titles);

    $fresh = (new DateTimeImmutable($today))->modify('-2 days')->format('Y-m-d');
    $rates = new RateTable([['currency_code' => 'COP', 'rate_date' => $fresh, 'per_usd' => '4000']]);
    assertSame(['Bancolombia does not match its last check'], array_column(Notices::for($uid, new Valuation('USD', $rates, $fresh)), 'title'),
        'a weekend without new rates is normal');
});

test('notices: the bell is on every signed-in page, empty until asked', function () {
    [, $c] = Fixtures::signedIn('Notice Markup');
    $body = $c->get('/categories')->body;
    assertContains('id="noticeBell"', $body);
    assertContains('id="noticeCount" aria-hidden="true" hidden', $body);
    assertContains('Nothing needs your attention.', $body);
});
