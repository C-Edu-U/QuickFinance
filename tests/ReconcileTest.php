<?php

declare(strict_types=1);

use App\Repositories\AccountRepository;
use App\Repositories\OperationRepository;
use App\Repositories\ReconciliationRepository;
use Tests\Support\Fixtures;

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
