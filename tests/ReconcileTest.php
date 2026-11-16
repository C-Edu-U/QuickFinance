<?php

declare(strict_types=1);

use App\Repositories\AccountRepository;
use App\Repositories\OperationRepository;
use App\Repositories\ReconciliationRepository;
use Tests\Support\Fixtures;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

/** An account opened on 1 Jan 2001 with $opening, in $currency. */
function reconAccount(int $uid, string $name, string $currency = 'USD', string $opening = '1000'): int
{
    return (new AccountRepository())->create($uid, ['name' => $name, 'kind' => 'bank', 'currency_code' => $currency,
        'opening_balance' => $opening, 'opening_date' => '2001-01-01', 'last4' => null, 'include_in_net_worth' => 1]);
}

test('reconcile: recorded balance at the end of a day, exact', function () {
    [$user] = Fixtures::signedIn('Recon Recorded');
    $uid = (int) $user['id'];
    $btc = reconAccount($uid, 'Cold wallet', 'BTC', '0.1');
    saveOk($uid, ['type' => 'income', 'account_id' => $btc, 'amount' => '0.00000001', 'category_id' => categoryId($uid, 'income', 'Other income'), 'occurred_on' => '2001-02-01']);
    saveOk($uid, ['type' => 'expense', 'account_id' => $btc, 'amount' => '0.02', 'category_id' => categoryId($uid, 'expense', 'Fees'), 'occurred_on' => '2001-02-02']);
    $r = new ReconciliationRepository();
    assertSame('0.00000000', $r->recordedOn($uid, $btc, '2000-12-31'), 'not open yet');
    assertSame('0.10000000', $r->recordedOn($uid, $btc, '2001-01-31'));
    assertSame('0.10000001', $r->recordedOn($uid, $btc, '2001-02-01'), 'satoshis kept');
    assertSame('0.08000001', $r->recordedOn($uid, $btc, '2001-12-31'));
    [$other] = Fixtures::signedIn('Recon Recorded Other');
    assertSame(null, $r->recordedOn((int) $other['id'], $btc, '2001-12-31'), 'another user\'s account is not found');
});

test('reconcile: the difference follows the ledger; a missing movement closes it', function () {
    [$user] = Fixtures::signedIn('Recon Gap');
    $uid = (int) $user['id'];
    $usd = reconAccount($uid, 'Checking');
    $r = new ReconciliationRepository();
    $r->create($uid, ['account_id' => $usd, 'checked_on' => '2001-01-01', 'actual' => '1000', 'recorded' => '1000']);
    $r->create($uid, ['account_id' => $usd, 'checked_on' => '2001-03-31', 'actual' => '960.5', 'recorded' => '1000']);
    saveOk($uid, ['type' => 'expense', 'account_id' => $usd, 'amount' => '5', 'category_id' => categoryId($uid, 'expense', 'Fees'), 'occurred_on' => '2001-04-02']);

    $latest = $r->latestByAccount($uid)[$usd];
    assertSame(['2001-03-31', -39.5, 1], [$latest['checked_on'], (float) $latest['gap'], (int) $latest['since']], 'the latest check, 39.50 missing, one movement after it');

    // The forgotten purchase, recorded now with its real date, closes the difference.
    saveOk($uid, ['type' => 'expense', 'account_id' => $usd, 'amount' => '39.5', 'category_id' => categoryId($uid, 'expense', 'Groceries'), 'occurred_on' => '2001-03-20']);
    assertSame(0.0, (float) $r->latestByAccount($uid)[$usd]['gap']);
    assertSame(2, count($r->history($uid)), 'both checks kept');
});

test('movements: a balance adjustment needs no category; other movements still do', function () {
    [$user, $c] = Fixtures::signedIn('Recon Adjustment');
    $uid = (int) $user['id'];
    $usd = reconAccount($uid, 'Cash');
    $res = $c->postJson('/movements', ['type' => 'income', 'account_id' => $usd, 'amount' => '2.4', 'adjustment' => 'rounding', 'category_id' => '']);
    assertSame(200, $res->status, 'saved without a category');
    $op = (new OperationRepository())->find($uid, (int) $res->json()['id']);
    assertTrue($op !== null && $op['adjustment'] === 'rounding', 'kept as a balance adjustment');

    $refund = $c->postJson('/movements', ['type' => 'income', 'account_id' => $usd, 'amount' => '2.4', 'adjustment' => 'refund', 'category_id' => '']);
    assertSame(422, $refund->status, 'a refund still needs one');
    assertTrue(isset($refund->json()['errors']['category_id']), 'the error is on the category');
    assertSame(422, $c->postJson('/movements', ['type' => 'expense', 'account_id' => $usd, 'amount' => '1'])->status, 'so does a plain expense');
});

test('reconcile: check a balance, see the difference, close it with an adjustment', function () {
    [$user, $c] = Fixtures::signedIn('Recon Flow');
    $uid = (int) $user['id'];
    $usd = reconAccount($uid, 'Checking');
    $cash = reconAccount($uid, 'Wallet cash', 'USD', '50');
    saveOk($uid, ['type' => 'expense', 'account_id' => $usd, 'amount' => '120.25', 'category_id' => categoryId($uid, 'expense', 'Groceries'), 'occurred_on' => '2001-02-10']);

    $page = $c->get('/reconcile')->body;
    assertContains('0 of 2 accounts match', $page);
    assertContains('No balance checked yet', $page);

    $bal = $c->get('/reconcile/balance?account=' . $usd . '&date=2001-02-09', ['Accept' => 'application/json'])->json();
    assertSame(['1000.00', 'USD'], [$bal['recorded'], $bal['code']], 'the ledger on the 9th, before the purchase');

    // Cash matches; the bank shows 4.75 less than the ledger on 28 Feb.
    assertSame(200, $c->postJson('/reconcile', ['account_id' => $cash, 'checked_on' => '2001-02-28', 'actual' => '50'])->status);
    assertContains('Wallet cash matches the ledger on 28/02/2001', $c->get('/reconcile')->body);
    assertSame(200, $c->postJson('/reconcile', ['account_id' => $usd, 'checked_on' => '2001-02-28', 'actual' => '875'])->status);
    $page = $c->get('/reconcile')->body;
    assertContains('Checking differs from the ledger by −4.75 USD', $page);
    assertContains('1 of 2 accounts match', $page);
    assertContains('1 account does not match: USD', $page);
    assertContains('data-gap>−4<span class="fig-dec">.75</span>', $page);
    preg_match('/data-adjust="(\d+)"/', $page, $m);
    $checkId = (int) $m[1];

    // The adjustment: an expense of 4.75 on the day checked, no category, out of statistics.
    assertSame(200, $c->postJson('/reconcile/' . $checkId . '/adjust', [])->status);
    $check = (new ReconciliationRepository())->find($uid, $checkId);
    $op = (new OperationRepository())->find($uid, (int) $check['operation_id']);
    assertSame(['expense', '2001-02-28', 'rounding', 1], [$op['type'], $op['occurred_on'], $op['adjustment'], (int) $op['exclude_from_stats']]);
    assertSame('875.00000000', (new ReconciliationRepository())->recordedOn($uid, $usd, '2001-02-28'), 'the ledger now says what the bank says');
    $page = $c->get('/reconcile')->body;
    assertContains('Balance adjustment of −4.75 USD recorded on Checking, 28/02/2001', $page);
    assertContains('2 of 2 accounts match', $page);
    assertContains('data-open="' . $op['id'] . '"', $page, 'the history links to the adjustment');
    assertSame(409, $c->postJson('/reconcile/' . $checkId . '/adjust', [])->status, 'nothing left to adjust');

    // A newer check makes the older one history: it can no longer be adjusted.
    $c->postJson('/reconcile', ['account_id' => $usd, 'checked_on' => '2001-03-31', 'actual' => '880']);
    assertSame(409, $c->postJson('/reconcile/' . $checkId . '/adjust', [])->status, 'not the latest');
    assertContains('data-gap>+5<span class="fig-dec">.00</span>', $c->get('/reconcile')->body, 'the new difference');

    $cashCheck = (int) (new ReconciliationRepository())->history($uid, 50, $cash)[0]['id'];
    assertSame(200, $c->postJson('/reconcile/' . $cashCheck . '/delete', [])->status);
    assertSame(null, (new ReconciliationRepository())->find($uid, $cashCheck));
    assertContains('0 of 2 accounts match', $c->get('/reconcile')->body, 'cash unchecked again, the bank off by 5');
});

test('reconcile: refuses bad checks and other users’ accounts', function () {
    [$user, $c] = Fixtures::signedIn('Recon Refusals');
    $uid = (int) $user['id'];
    $usd = reconAccount($uid, 'Checking');
    $btc = reconAccount($uid, 'Cold wallet', 'BTC', '0.5');
    /** Status and error fields of a check that differs from a valid one by $in. */
    $try = static function (array $in) use ($c, $usd): array {
        $res = $c->postJson('/reconcile', $in + ['account_id' => $usd, 'checked_on' => '2001-02-01', 'actual' => '1']);
        return [$res->status, array_keys($res->json()['errors'] ?? [])];
    };
    assertSame([422, ['checked_on']], $try(['checked_on' => '2999-01-01']), 'future');
    assertSame([422, ['checked_on']], $try(['checked_on' => '2000-12-31']), 'before the account opens');
    assertSame([422, ['checked_on']], $try(['checked_on' => '2001-02-30']));
    assertSame([422, ['actual']], $try(['actual' => 'lots']));
    assertSame([422, ['actual']], $try(['actual' => '1.001']), 'USD has two decimals');
    assertSame([200, []], $try(['account_id' => $btc, 'actual' => '0.49999999']), 'BTC has eight');
    assertSame([200, []], $try(['actual' => '-20']), 'negative is fine (money owed)');

    (new AccountRepository())->archive($uid, $btc);
    assertSame([422, ['account_id']], $try(['account_id' => $btc]), 'archived');
    $page = $c->get('/reconcile')->body;
    assertNotContains('data-account="' . $btc . '"', $page, 'archived accounts are left out of the list');
    assertContains('Cold wallet', $page, 'their checks stay in the history');

    [$other, $o] = Fixtures::signedIn('Recon Other');
    $theirs = reconAccount((int) $other['id'], 'Their bank');
    $o->postJson('/reconcile', ['account_id' => $theirs, 'checked_on' => '2001-02-01', 'actual' => '900']);
    $theirCheck = (int) (new ReconciliationRepository())->history((int) $other['id'])[0]['id'];
    assertSame([422, ['account_id']], $try(['account_id' => $theirs]));
    assertSame(422, $c->get('/reconcile/balance?account=' . $theirs . '&date=2001-02-01', ['Accept' => 'application/json'])->status);
    assertSame(404, $c->postJson('/reconcile/' . $theirCheck . '/adjust', [])->status);
    assertSame(404, $c->postJson('/reconcile/' . $theirCheck . '/delete', [])->status);
    assertTrue((new ReconciliationRepository())->find((int) $other['id'], $theirCheck) !== null, 'theirs untouched');
    assertNotContains('Their bank', $c->get('/reconcile')->body);
});

test('reconcile: currencies and accounts that do not match are marked elsewhere', function () {
    [$user, $c] = Fixtures::signedIn('Recon Markers');
    $uid = (int) $user['id'];
    $usd = reconAccount($uid, 'Checking');
    $btc = reconAccount($uid, 'Cold wallet', 'BTC', '0.5');
    $c->postJson('/reconcile', ['account_id' => $usd, 'checked_on' => '2001-01-31', 'actual' => '995.25']);
    $c->postJson('/reconcile', ['account_id' => $btc, 'checked_on' => '2001-01-31', 'actual' => '0.5']);

    $accounts = $c->get('/accounts')->body;
    assertContains('Differs by −4.75', $accounts, 'the account that does not match');
    assertContains('Matches as of 31/01/2001', $accounts, 'the one that does');
    foreach (['/dashboard', '/currencies'] as $path) {
        $body = $c->get($path)->body;
        assertSame(1, substr_count($body, '>Not reconciled</a>'), "{$path}: only USD is marked");
        assertContains('title="1 account does not match its last balance check"', $body);
    }

    // The missing card payment, recorded with its date, clears every marker.
    saveOk($uid, ['type' => 'expense', 'account_id' => $usd, 'amount' => '4.75', 'category_id' => categoryId($uid, 'expense', 'Fees'), 'occurred_on' => '2001-01-20']);
    assertNotContains('Not reconciled', $c->get('/dashboard')->body);
    assertContains('Matches as of 31/01/2001', $c->get('/accounts')->body);
    assertNotContains('Differs by', $c->get('/accounts')->body);
});
