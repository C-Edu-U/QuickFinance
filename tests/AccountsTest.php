<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\AccountRepository;
use App\Repositories\CardRepository;
use Tests\Support\Fixtures;
use Tests\Support\HttpClient;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

function newAccount(array $overrides = []): array
{
    return $overrides + [
        'kind' => 'bank', 'name' => 'Bancolombia Savings', 'currency_code' => 'COP',
        'opening_balance' => '4820000', 'opening_date' => '2026-09-01', 'last4' => '4471', 'include_in_net_worth' => true,
    ];
}

/** Creates an account through the API and returns its row. */
function makeAccount(HttpClient $c, int $userId, array $overrides = []): array
{
    $res = $c->postJson('/accounts', newAccount($overrides));
    assertSame(200, $res->status, $res->body);
    $name = newAccount($overrides)['name'];
    foreach ((new AccountRepository())->forUser($userId) as $a) {
        if ($a['name'] === $name) {
            return $a;
        }
    }
    throw new RuntimeException("account {$name} not found");
}

test('a new user sees the empty accounts page', function () {
    [, $c] = Fixtures::signedIn('Acct Empty');
    $body = $c->get('/accounts')->body;
    assertContains(e(t('accounts.empty_title')), $body);
    assertContains(e(t('cards.needs_account')), $body);
});

test('creating an account stores the opening balance exactly', function () {
    [$user, $c] = Fixtures::signedIn('Acct Create');
    $a = makeAccount($c, (int) $user['id']);
    assertSame('4820000.00000000', $a['opening_balance']);
    assertSame('2026-09-01', $a['opening_date']);
    assertSame('4471', $a['last4']);

    $btc = makeAccount($c, (int) $user['id'], ['name' => 'Ledger', 'kind' => 'wallet', 'currency_code' => 'BTC', 'opening_balance' => '0.14820001', 'last4' => '']);
    assertSame('0.14820001', $btc['opening_balance'], 'all 8 BTC decimals kept');
    assertSame(null, $btc['last4']);

    $body = $c->get('/accounts')->body;
    assertContains('4,820,000', $body);
    assertContains('0<span class="fig-dec">.14820001</span>', $body);
    assertContains('Account “Ledger” saved.', $body);
});

test('amounts are checked against the currency decimals', function () {
    [, $c] = Fixtures::signedIn('Acct Decimals');
    $cop = $c->postJson('/accounts', newAccount(['opening_balance' => '10.5']));
    assertSame(422, $cop->status);
    assertContains('COP uses at most 0 decimals.', $cop->body);
    assertSame(422, $c->postJson('/accounts', newAccount(['currency_code' => 'BTC', 'opening_balance' => '0.123456789']))->status, '9 decimals');
    assertSame(422, $c->postJson('/accounts', newAccount(['opening_balance' => '1,000']))->status, 'not a machine number');
    assertSame(200, $c->postJson('/accounts', newAccount(['name' => 'Credit line', 'opening_balance' => '-250000']))->status, 'negative is fine');
    assertSame(200, $c->postJson('/accounts', newAccount(['name' => 'Empty', 'opening_balance' => '']))->status, 'empty means zero');
});

test('account validation returns errors per field', function () {
    [, $c] = Fixtures::signedIn('Acct Invalid');
    $res = $c->postJson('/accounts', ['kind' => 'loan', 'name' => '', 'currency_code' => 'XYZ', 'opening_date' => '2026-02-30', 'last4' => '12a4']);
    assertSame(422, $res->status);
    foreach (['kind', 'name', 'currency_code', 'opening_date', 'last4'] as $field) {
        assertTrue(isset($res->json()['errors'][$field]), "error for {$field}");
    }
    $c->postJson('/accounts', newAccount());
    assertSame(422, $c->postJson('/accounts', newAccount(['name' => 'BANCOLOMBIA SAVINGS']))->status, 'duplicate name');
});

test('totals per currency add up exactly', function () {
    [$user, $c] = Fixtures::signedIn('Acct Totals');
    makeAccount($c, (int) $user['id'], ['name' => 'A', 'currency_code' => 'USD', 'opening_balance' => '0.1']);
    makeAccount($c, (int) $user['id'], ['name' => 'B', 'currency_code' => 'USD', 'opening_balance' => '0.2']);
    makeAccount($c, (int) $user['id'], ['name' => 'C', 'currency_code' => 'COP', 'opening_balance' => '1000']);

    $totals = array_column((new AccountRepository())->totalsByCurrency((int) $user['id']), 'total', 'currency_code');
    assertSame('0.30000000', $totals['USD']);
    assertSame('1000.00000000', $totals['COP']);
    $body = $c->get('/accounts')->body;
    assertContains('Total USD', $body);
    assertContains('0<span class="fig-dec">.30</span>', $body);
});

test('balances follow the user number format', function () {
    [$user, $c] = Fixtures::signedIn('Acct Format');
    makeAccount($c, (int) $user['id'], ['currency_code' => 'USD', 'opening_balance' => '1234567.5']);
    Database::connection()->prepare("UPDATE users SET number_format = 'eu' WHERE id = ?")->execute([$user['id']]);
    assertContains('1.234.567<span class="fig-dec">,50</span>', $c->get('/accounts')->body);
});

test('editing, archiving, restoring and deleting an account', function () {
    [$user, $c] = Fixtures::signedIn('Acct Edit');
    $repo = new AccountRepository();
    $a = makeAccount($c, (int) $user['id']);
    $id = (int) $a['id'];

    assertSame(200, $c->postJson("/accounts/{$id}", newAccount(['name' => 'Renamed', 'include_in_net_worth' => false]))->status);
    $after = $repo->find((int) $user['id'], $id);
    assertSame('Renamed', $after['name']);
    assertSame(0, (int) $after['include_in_net_worth']);
    assertContains(e(t('accounts.excluded')), $c->get('/accounts')->body);

    assertSame(200, $c->postJson("/accounts/{$id}/archive")->status);
    assertSame([], $repo->forUser((int) $user['id']));
    assertSame([], $repo->totalsByCurrency((int) $user['id']), 'archived accounts leave the totals');
    assertSame(200, $c->postJson("/accounts/{$id}/restore")->status);
    assertSame(200, $c->postJson("/accounts/{$id}/delete")->status);
    assertSame(null, $repo->find((int) $user['id'], $id));
});

test('an account with cards cannot be deleted until its cards are gone', function () {
    [$user, $c] = Fixtures::signedIn('Acct Cards');
    $a = makeAccount($c, (int) $user['id']);
    assertSame(200, $c->postJson('/cards', ['name' => 'Debit', 'account_id' => $a['id'], 'kind' => 'debit', 'last4' => '1234'])->status);
    $card = (new CardRepository())->forUser((int) $user['id'])[0];

    assertSame(409, $c->postJson("/accounts/{$a['id']}/delete")->status);
    assertSame(200, $c->postJson("/cards/{$card['id']}/delete")->status);
    assertSame(200, $c->postJson("/accounts/{$a['id']}/delete")->status);
});

test('cards: create, list, edit, archive, restore', function () {
    [$user, $c] = Fixtures::signedIn('Card Flow');
    $a = makeAccount($c, (int) $user['id']);
    $b = makeAccount($c, (int) $user['id'], ['name' => 'Wise', 'currency_code' => 'EUR', 'opening_balance' => '100']);
    $cards = new CardRepository();

    assertSame(200, $c->postJson('/cards', ['name' => 'Revolut Metal', 'account_id' => $a['id'], 'kind' => 'credit', 'last4' => ''])->status);
    $card = $cards->forUser((int) $user['id'])[0];
    assertSame('Bancolombia Savings', $card['account_name']);
    $body = $c->get('/accounts')->body;
    assertContains('Revolut Metal', $body);
    assertContains('tag tag-flag', $body, 'credit cards are flagged');

    assertSame(200, $c->postJson("/cards/{$card['id']}", ['name' => 'Revolut Metal', 'account_id' => $b['id'], 'kind' => 'debit', 'last4' => '3310'])->status);
    $moved = $cards->find((int) $user['id'], (int) $card['id']);
    assertSame('EUR', $moved['currency_code'], 'card follows its new account');

    assertSame(200, $c->postJson("/cards/{$card['id']}/archive")->status);
    assertSame([], $cards->forUser((int) $user['id']));
    assertSame(200, $c->postJson("/cards/{$card['id']}/restore")->status);
    assertSame(1, count($cards->forUser((int) $user['id'])));
});

test('a card needs one of your own active accounts', function () {
    [$owner, $o] = Fixtures::signedIn('Card Owner');
    [$user, $c] = Fixtures::signedIn('Card Thief');
    $foreign = makeAccount($o, (int) $owner['id']);
    $mine = makeAccount($c, (int) $user['id']);

    $res = $c->postJson('/cards', ['name' => 'Sneaky', 'account_id' => $foreign['id'], 'kind' => 'debit']);
    assertSame(422, $res->status, 'another user\'s account');
    assertTrue(isset($res->json()['errors']['account_id']), 'account_id error');

    $c->postJson("/accounts/{$mine['id']}/archive");
    assertSame(422, $c->postJson('/cards', ['name' => 'Late', 'account_id' => $mine['id'], 'kind' => 'debit'])->status, 'archived account');
    assertSame(422, $c->postJson('/cards', ['name' => 'Bad', 'account_id' => 'x', 'kind' => 'gold', 'last4' => '1'])->status);
});

test("another user's accounts and cards are not found", function () {
    [$owner, $o] = Fixtures::signedIn('Acct Owner');
    [, $intruder] = Fixtures::signedIn('Acct Intruder');
    $a = makeAccount($o, (int) $owner['id'], ['name' => 'Owner Vault']);
    $o->postJson('/cards', ['name' => 'Owner card', 'account_id' => $a['id'], 'kind' => 'debit']);
    $card = (new CardRepository())->forUser((int) $owner['id'])[0];

    foreach (["/accounts/{$a['id']}", "/accounts/{$a['id']}/archive", "/accounts/{$a['id']}/restore", "/accounts/{$a['id']}/delete",
              "/cards/{$card['id']}", "/cards/{$card['id']}/archive", "/cards/{$card['id']}/delete"] as $path) {
        assertSame(404, $intruder->postJson($path, newAccount(['name' => 'Hijacked']))->status, $path);
    }
    $page = $intruder->get('/accounts')->body;
    assertNotContains('Owner Vault', $page);
    assertNotContains('Owner card', $page);
    assertSame('Owner Vault', (new AccountRepository())->find((int) $owner['id'], (int) $a['id'])['name']);
});

test('a credit card account: debt is negative, purchases grow it, a payment from the bank shrinks it', function () {
    [$user, $c] = Fixtures::signedIn('Acct Credit');
    $uid = (int) $user['id'];
    $bank = makeAccount($c, $uid, ['name' => 'Bank', 'currency_code' => 'USD', 'opening_balance' => '1000', 'last4' => '']);
    $card = makeAccount($c, $uid, ['name' => 'Visa Credit', 'kind' => 'credit', 'currency_code' => 'USD', 'opening_balance' => '-250', 'last4' => '9876']);
    assertSame('credit', $card['kind']);
    assertSame(200, $c->postJson('/cards', ['name' => 'Visa', 'account_id' => $card['id'], 'kind' => 'credit', 'last4' => '9876'])->status, 'a card on it');

    $food = 0;
    foreach ((new App\Repositories\CategoryRepository())->forUser($uid, 'expense') as $cat) {
        if ($cat['name'] === 'Groceries') {
            $food = (int) $cat['id'];
        }
    }
    $c->postJson('/movements', ['type' => 'expense', 'account_id' => $card['id'], 'amount' => '100', 'category_id' => $food]);
    $c->postJson('/movements', ['type' => 'transfer', 'from_account_id' => $bank['id'], 'to_account_id' => $card['id'], 'amount' => '300']);
    $repo = new AccountRepository();
    assertSame('-50.00000000', $repo->find($uid, (int) $card['id'])['balance'], '−250 − 100 + 300');
    assertSame('700.00000000', $repo->find($uid, (int) $bank['id'])['balance']);

    $body = $c->get('/accounts')->body;
    assertContains('Credit cards', $body, 'its own group');
    assertContains('650<span class="fig-dec">.00</span> <span class="ccy-code">USD</span>', $body, 'net worth: 700 − 50');
    assertContains('−50<span class="fig-dec">.00</span>', $body);
});
