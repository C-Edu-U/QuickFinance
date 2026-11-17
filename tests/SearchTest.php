<?php

declare(strict_types=1);

use Tests\Support\Fixtures;
use Tests\Support\HttpClient;

use function Tests\Support\assertContains;
use function Tests\Support\assertSame;
use function Tests\Support\test;

/** The topbar search, as JSON. */
function seek(HttpClient $c, string $q): array
{
    return $c->get('/search?q=' . rawurlencode($q), ['Accept' => 'application/json'])->json();
}

test('search: pages, accounts, categories and movements that match', function () {
    [$uid, $a, $c] = ledgerUser('Search Finds');
    $id = saveOk($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '38.5', 'category_id' => categoryId($uid, 'expense', 'Groceries'),
        'occurred_on' => '2026-03-14', 'description' => 'Weekly market run', 'merchant' => 'Hipermaxi']);
    saveOk($uid, ['type' => 'income', 'account_id' => $a['usd'], 'amount' => '900', 'category_id' => categoryId($uid, 'income', 'Salary'),
        'occurred_on' => '2026-03-01', 'description' => 'March retainer']);

    $r = seek($c, 'market');
    assertSame([['id' => $id, 'label' => 'Weekly market run', 'note' => '14/03/2026 · Hipermaxi · Revolut', 'amount' => '−38.50 USD', 'sign' => 'debit']], $r['movements']);
    assertSame('/transactions?q=market', $r['all'], 'every match, in the list');
    assertSame('+900.00 USD', seek($c, 'retainer')['movements'][0]['amount'], 'income is signed');
    assertSame('Weekly market run', seek($c, 'hipermaxi')['movements'][0]['label'], 'merchants are searched, whatever the case');

    $r = seek($c, 'rev');
    assertSame([['label' => 'Revolut', 'note' => '1,361.50 USD', 'url' => '/transactions?account%5B0%5D=' . $a['usd']]], $r['accounts'], 'an account, with its balance');
    $r = seek($c, 'grocer');
    assertSame(['Groceries', 'Expense · Food', '/transactions?category%5B0%5D=' . categoryId($uid, 'expense', 'Groceries')],
        [$r['categories'][0]['label'], $r['categories'][0]['note'], $r['categories'][0]['url']]);
    assertSame(['Budgets'], array_column(seek($c, 'budg')['pages'], 'label'), 'pages by name');
    assertSame('/budgets', seek($c, 'budg')['pages'][0]['url']);
    assertSame(['Revolut', 'Cash USD', 'Binance'], array_column(seek($c, 'usd')['accounts'], 'label'), 'a currency code finds its accounts (USDT too)');
});

test('search: short, odd and foreign queries find nothing they should not', function () {
    [$uid, $a, $c] = ledgerUser('Search Limits');
    saveOk($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '5', 'category_id' => categoryId($uid, 'expense', 'Groceries'),
        'occurred_on' => '2026-03-14', 'description' => '100% cotton_shirt']);
    assertSame([[], [], [], [], null], array_values(array_slice(seek($c, 'g'), 1)), 'one letter is not searched');
    assertSame([], seek($c, 'zzzz-nothing')['movements']);
    assertSame(null, seek($c, 'zzzz-nothing')['all']);
    assertSame(1, count(seek($c, '100%')['movements']), 'a percent sign is a percent sign');
    assertSame(0, count(seek($c, '1__%')['movements']), 'not a wildcard');
    assertSame(1, count(seek($c, 'cotton_s')['movements']));
    assertSame(100, mb_strlen(seek($c, str_repeat('x', 300))['q']), 'long input is cut');

    [, , $other] = ledgerUser('Search Other');
    assertSame([], seek($other, 'cotton')['movements'], 'another user finds none of it');
    $guest = (new HttpClient())->get('/search?q=cotton', ['Accept' => 'application/json']);
    assertSame(401, $guest->status, 'signed out');
});

test('search: the box is wired on every signed-in page', function () {
    [, $c] = Fixtures::signedIn('Search Box');
    $body = $c->get('/categories')->body;
    assertContains('id="seek-input"', $body);
    assertContains('role="combobox"', $body);
    assertContains('id="seek-results" role="listbox"', $body);
});
