<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\AccountRepository;
use App\Repositories\CardRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\OperationRepository;
use App\Repositories\TagRepository;
use App\Services\Ledger;
use Tests\Support\Fixtures;

use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

/** A signed-in (provisioned) user with accounts: COP bank, USD card, USDT exchange, BTC wallet, second USD. */
function ledgerUser(string $name): array
{
    [$user, $client] = Fixtures::signedIn($name);
    $uid = (int) $user['id'];
    $repo = new AccountRepository();
    $ids = [];
    foreach ([
        'cop'  => ['Bancolombia', 'bank', 'COP', '1000000'],
        'usd'  => ['Revolut', 'bank', 'USD', '500.00'],
        'usd2' => ['Cash USD', 'cash', 'USD', '0'],
        'usdt' => ['Binance', 'exchange', 'USDT', '2000'],
        'btc'  => ['Ledger', 'wallet', 'BTC', '0.1'],
        'eur'  => ['Wise', 'bank', 'EUR', '100'],
    ] as $key => [$n, $kind, $ccy, $open]) {
        $ids[$key] = $repo->create($uid, [
            'name' => $n, 'kind' => $kind, 'currency_code' => $ccy, 'opening_balance' => $open,
            'opening_date' => '2026-01-01', 'last4' => null, 'include_in_net_worth' => 1,
        ]);
    }
    return [$uid, $ids, $client];
}

function balance(int $uid, int $accountId): string
{
    return (string) (new AccountRepository())->find($uid, $accountId)['balance'];
}

function categoryId(int $uid, string $kind, string $name): int
{
    foreach ((new CategoryRepository())->forUser($uid, $kind) as $c) {
        if ($c['name'] === $name) {
            return (int) $c['id'];
        }
    }
    throw new RuntimeException("no category {$name}");
}

function saveOk(int $uid, array $input, ?int $id = null): int
{
    [$opId, $errors] = (new Ledger())->save($uid, $input, $id);
    assertSame([], $errors, 'unexpected errors');
    return (int) $opId;
}

function saveErrors(int $uid, array $input, ?int $id = null): array
{
    [$opId, $errors] = (new Ledger())->save($uid, $input, $id);
    assertSame(null, $opId, 'should not save');
    return $errors;
}

test('ledger: an expense lowers the balance and an income raises it, exactly', function () {
    [$uid, $a] = ledgerUser('Led Basic');
    saveOk($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '15.99', 'category_id' => categoryId($uid, 'expense', 'Digital'), 'occurred_on' => '2026-09-14']);
    assertSame('484.01000000', balance($uid, $a['usd']));
    saveOk($uid, ['type' => 'income', 'account_id' => $a['usd'], 'amount' => '0.01', 'category_id' => categoryId($uid, 'income', 'Salário')]);
    assertSame('484.02000000', balance($uid, $a['usd']));
    $totals = array_column((new AccountRepository())->totalsByCurrency($uid), 'total', 'currency_code');
    assertSame('484.02000000', $totals['USD'], 'currency total includes movements (cash USD at 0)');
});

test('ledger: a transfer moves money between same-currency accounts, fee from the source', function () {
    [$uid, $a] = ledgerUser('Led Transfer');
    $before = (new AccountRepository())->totalsByCurrency($uid);
    $id = saveOk($uid, ['type' => 'transfer', 'from_account_id' => $a['usd'], 'to_account_id' => $a['usd2'], 'amount' => '200', 'fee' => '1.50']);
    assertSame('298.50000000', balance($uid, $a['usd']));
    assertSame('200.00000000', balance($uid, $a['usd2']));

    $op = (new OperationRepository())->find($uid, $id);
    assertSame(['main', 'counter', 'fee'], array_column($op['entries'], 'role'));
    $fee = $op['entries'][2];
    assertSame(categoryId($uid, 'expense', 'Comisiones'), (int) $fee['category_id'], 'fee filed under Comisiones');
    $usdBefore = array_column($before, 'total', 'currency_code')['USD'];
    $usdAfter = array_column((new AccountRepository())->totalsByCurrency($uid), 'total', 'currency_code')['USD'];
    assertSame('500.00000000', $usdBefore);
    assertSame('498.50000000', $usdAfter, 'only the fee left the USD total');
});

test('ledger: transfer rules — same currency, same amount, two different accounts', function () {
    [$uid, $a] = ledgerUser('Led Transfer Rules');
    assertTrue(isset(saveErrors($uid, ['type' => 'transfer', 'from_account_id' => $a['usd'], 'to_account_id' => $a['eur'], 'amount' => '10'])['to_account_id']), 'currencies differ');
    assertTrue(isset(saveErrors($uid, ['type' => 'transfer', 'from_account_id' => $a['usd'], 'to_account_id' => $a['usd2'], 'amount' => '10', 'to_amount' => '9'])['to_amount']), 'amount differs');
    assertTrue(isset(saveErrors($uid, ['type' => 'transfer', 'from_account_id' => $a['usd'], 'to_account_id' => $a['usd'], 'amount' => '10'])['to_account_id']), 'same account');
    saveOk($uid, ['type' => 'transfer', 'from_account_id' => $a['usd'], 'to_account_id' => $a['usd2'], 'amount' => '10', 'to_amount' => '10.00']);
});

test('ledger: a conversion keeps both sides in their own currency', function () {
    [$uid, $a] = ledgerUser('Led Conversion');
    saveOk($uid, ['type' => 'conversion', 'from_account_id' => $a['usdt'], 'to_account_id' => $a['cop'], 'amount' => '500', 'to_amount' => '1955000', 'fee' => '2.5']);
    assertSame('1497.50000000', balance($uid, $a['usdt']));
    assertSame('2955000.00000000', balance($uid, $a['cop']));
    assertTrue(isset(saveErrors($uid, ['type' => 'conversion', 'from_account_id' => $a['usd'], 'to_account_id' => $a['usd2'], 'amount' => '1', 'to_amount' => '1'])['to_account_id']), 'same currency is a transfer');
    assertTrue(isset(saveErrors($uid, ['type' => 'conversion', 'from_account_id' => $a['usdt'], 'to_account_id' => $a['cop'], 'amount' => '1', 'to_amount' => '3910.5'])['to_amount']), 'COP has no decimals');
});

test('ledger: a crypto trade needs crypto on one side and keeps satoshis', function () {
    [$uid, $a] = ledgerUser('Led Trade');
    saveOk($uid, ['type' => 'trade', 'from_account_id' => $a['usdt'], 'to_account_id' => $a['btc'], 'amount' => '1000', 'to_amount' => '0.01542001', 'fee' => '1']);
    assertSame('0.11542001', balance($uid, $a['btc']));
    assertSame('999.00000000', balance($uid, $a['usdt']));
    assertTrue(isset(saveErrors($uid, ['type' => 'trade', 'from_account_id' => $a['usd'], 'to_account_id' => $a['eur'], 'amount' => '1', 'to_amount' => '1'])['to_account_id']), 'fiat to fiat is a conversion');
});

test('ledger: amounts must be positive and fit the currency', function () {
    [$uid, $a] = ledgerUser('Led Amounts');
    $cat = categoryId($uid, 'expense', 'Gasolina');
    foreach (['0', '-5', '', 'abc', '1,5', '12.345'] as $bad) {
        assertTrue(isset(saveErrors($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => $bad, 'category_id' => $cat])['amount']), "amount {$bad}");
    }
    assertTrue(isset(saveErrors($uid, ['type' => 'expense', 'account_id' => $a['cop'], 'amount' => '10.5', 'category_id' => $cat])['amount']), 'COP decimals');
    assertSame('500.00000000', balance($uid, $a['usd']), 'nothing written on failure');
});

test('ledger: categories, cards and roles must fit the movement', function () {
    [$uid, $a] = ledgerUser('Led Fit');
    $expense = categoryId($uid, 'expense', 'Gasolina');
    $income = categoryId($uid, 'income', 'Salário');
    $base = ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '5', 'category_id' => $expense];

    assertTrue(isset(saveErrors($uid, ['category_id' => $income] + $base)['category_id']), 'income category on an expense');
    assertTrue(isset(saveErrors($uid, ['category_id' => ''] + $base)['category_id']), 'category required');
    assertTrue(isset(saveErrors($uid, ['adjustment' => 'cashback'] + $base)['adjustment']), 'cashback is income');
    assertTrue(isset(saveErrors($uid, ['adjustment' => 'bribe'] + $base)['adjustment']), 'unknown role');
    saveOk($uid, ['adjustment' => 'fee'] + $base);
    saveOk($uid, ['adjustment' => 'rounding'] + $base);
    saveOk($uid, ['type' => 'income', 'category_id' => $income, 'adjustment' => 'rounding'] + $base);

    $cards = new CardRepository();
    $cardOnCop = $cards->create($uid, ['account_id' => $a['cop'], 'name' => 'Debit COP', 'kind' => 'debit', 'last4' => null]);
    $cardOnUsd = $cards->create($uid, ['account_id' => $a['usd'], 'name' => 'Debit USD', 'kind' => 'debit', 'last4' => null]);
    assertTrue(isset(saveErrors($uid, ['card_id' => $cardOnCop] + $base)['card_id']), 'card from another account');
    saveOk($uid, ['card_id' => $cardOnUsd] + $base);
});

test("ledger: another user's accounts, categories and cards are not found", function () {
    [$uid, $a] = ledgerUser('Led Mine');
    [$other, $b] = ledgerUser('Led Theirs');
    $theirCard = (new CardRepository())->create($other, ['account_id' => $b['usd'], 'name' => 'Theirs', 'kind' => 'debit', 'last4' => null]);
    $mineCat = categoryId($uid, 'expense', 'Gasolina');

    assertTrue(isset(saveErrors($uid, ['type' => 'expense', 'account_id' => $b['usd'], 'amount' => '5', 'category_id' => $mineCat])['account_id']), 'their account');
    assertTrue(isset(saveErrors($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '5', 'category_id' => categoryId($other, 'expense', 'Gasolina')])['category_id']), 'their category');
    assertTrue(isset(saveErrors($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '5', 'category_id' => $mineCat, 'card_id' => $theirCard])['card_id']), 'their card');
    assertTrue(isset(saveErrors($uid, ['type' => 'transfer', 'from_account_id' => $a['usd'], 'to_account_id' => $b['usd2'], 'amount' => '5'])['to_account_id']), 'transfer into their account');

    $theirOp = saveOk($other, ['type' => 'expense', 'account_id' => $b['usd'], 'amount' => '5', 'category_id' => categoryId($other, 'expense', 'Gasolina')]);
    assertSame(['_' => 'not_found'], (new Ledger())->save($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '1', 'category_id' => $mineCat], $theirOp)[1]);
    assertSame(false, (new Ledger())->delete($uid, $theirOp));
    assertSame('495.00000000', balance($other, $b['usd']), 'their balance untouched');
});

test('ledger: editing replaces the movement; deleting restores the balance', function () {
    [$uid, $a] = ledgerUser('Led Edit');
    $id = saveOk($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '100', 'category_id' => categoryId($uid, 'expense', 'Gasolina'), 'tags' => 'trip, Work']);
    assertSame('400.00000000', balance($uid, $a['usd']));

    saveOk($uid, ['type' => 'income', 'account_id' => $a['usd'], 'amount' => '30', 'category_id' => categoryId($uid, 'income', 'Venda'), 'tags' => ['trip']], $id);
    assertSame('530.00000000', balance($uid, $a['usd']), 'old entry gone, new one in');
    $op = (new OperationRepository())->find($uid, $id);
    assertSame('income', $op['type']);
    assertSame(['trip'], $op['tags']);
    assertSame(1, count($op['entries']));

    saveOk($uid, ['type' => 'conversion', 'from_account_id' => $a['usd'], 'to_account_id' => $a['eur'], 'amount' => '50', 'to_amount' => '46'], $id);
    assertSame('450.00000000', balance($uid, $a['usd']));
    assertSame('146.00000000', balance($uid, $a['eur']));

    assertTrue((new Ledger())->delete($uid, $id), 'deleted');
    assertSame('500.00000000', balance($uid, $a['usd']));
    assertSame('100.00000000', balance($uid, $a['eur']));
    assertSame(null, (new OperationRepository())->find($uid, $id));
});

test('ledger: an archived account stays valid for movements that already use it', function () {
    [$uid, $a] = ledgerUser('Led Archived');
    $cat = categoryId($uid, 'expense', 'Gasolina');
    $id = saveOk($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '10', 'category_id' => $cat]);
    (new AccountRepository())->archive($uid, $a['usd']);
    (new CategoryRepository())->archive($uid, $cat);

    saveOk($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '12', 'category_id' => $cat, 'description' => 'fixed typo'], $id);
    assertSame('488.00000000', balance($uid, $a['usd']));
    assertTrue(isset(saveErrors($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '1', 'category_id' => $cat])['account_id']), 'but not for new ones');
});

test('ledger: tags are reused ignoring case, limited in number and length', function () {
    [$uid, $a] = ledgerUser('Led Tags');
    $base = ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '1', 'category_id' => categoryId($uid, 'expense', 'Gasolina')];
    saveOk($uid, ['tags' => '#Nomad, trip , nomad,,'] + $base);
    saveOk($uid, ['tags' => 'NOMAD'] + $base);
    assertSame(['Nomad', 'trip'], (new TagRepository())->names($uid));
    assertTrue(isset(saveErrors($uid, ['tags' => implode(',', range(1, 11))] + $base)['tags']), 'too many');
    assertTrue(isset(saveErrors($uid, ['tags' => str_repeat('x', 41)] + $base)['tags']), 'too long');
});

test('accounts, categories and cards in use can only be archived', function () {
    [$uid, $a, $c] = ledgerUser('Led In Use');
    $cat = categoryId($uid, 'expense', 'Gasolina');
    $card = (new CardRepository())->create($uid, ['account_id' => $a['usd'], 'name' => 'Visa', 'kind' => 'debit', 'last4' => null]);
    saveOk($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '1', 'category_id' => $cat, 'card_id' => $card]);

    assertSame(409, $c->postJson("/categories/{$cat}/delete")->status, 'category');
    assertSame(409, $c->postJson("/cards/{$card}/delete")->status, 'card');
    (new CardRepository())->delete($uid, $card);   // bypass the guard to test the account rule alone
    assertSame(409, $c->postJson("/accounts/{$a['usd']}/delete")->status, 'account');

    $res = $c->postJson("/accounts/{$a['usd']}", ['kind' => 'bank', 'name' => 'Revolut', 'currency_code' => 'EUR', 'opening_balance' => '500', 'opening_date' => '2026-01-01', 'include_in_net_worth' => true]);
    assertSame(422, $res->status, 'currency locked once used');
    assertTrue(str_contains($res->body, 'currency_code'), 'error on currency_code');

    $count = Database::connection()->prepare('SELECT COUNT(*) FROM operations WHERE user_id = ? AND card_id IS NULL');
    $count->execute([$uid]);
    assertSame(1, (int) $count->fetchColumn(), 'deleting a card unlinks it from movements');
});
