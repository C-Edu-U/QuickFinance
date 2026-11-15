<?php

declare(strict_types=1);

use App\Repositories\AccountRepository;
use App\Repositories\OperationRepository;

use function Tests\Support\assertContains;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

test('every signed-in page carries the movement dialog and the Record button', function () {
    [, , $c] = ledgerUser('Mov Pages');
    foreach (['/dashboard', '/accounts', '/categories', '/settings', '/transactions'] as $page) {
        $body = $c->get($page)->body;
        assertContains('id="txModal"', $body, $page);
        assertContains('onclick="openMovement()"', $body, $page);
        assertContains('js/movements.js', $body, $page);
    }
});

test('dialog options list only the user\'s active accounts, categories and cards', function () {
    [$uid, $a, $c] = ledgerUser('Mov Options');
    [, $theirs] = ledgerUser('Mov Options Other');
    (new AccountRepository())->archive($uid, $a['eur']);
    $o = $c->get('/movements/options', ['Accept' => 'application/json'])->json();

    assertSame(5, count($o['accounts']), 'archived EUR left out');
    assertTrue(!in_array($theirs['usd'], array_column($o['accounts'], 'id'), true), 'no foreign accounts');
    assertSame(40, count($o['categories']['expense']));
    assertSame(13, count($o['categories']['income']));
    assertSame(8, $o['accounts'][array_search('BTC', array_column($o['accounts'], 'currency_code'), true)]['decimals']);
    assertTrue((bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $o['today']), 'today');
});

test('recording, reading back, editing and deleting a movement over JSON', function () {
    [$uid, $a, $c] = ledgerUser('Mov Crud');
    $cat = categoryId($uid, 'expense', 'Comida e bebida');
    $res = $c->postJson('/movements', ['type' => 'expense', 'account_id' => $a['cop'], 'amount' => '38000', 'category_id' => $cat,
        'occurred_on' => '2026-09-14', 'description' => 'Almuerzo', 'tags' => 'nomad', 'merchant' => 'Café Quindío']);
    assertSame(200, $res->status, $res->body);
    assertSame('Expense recorded.', $res->json()['message']);
    $id = $res->json()['id'];
    assertSame('962000.00000000', balance($uid, $a['cop']));

    $m = $c->get("/movements/{$id}", ['Accept' => 'application/json'])->json();
    assertSame(['expense', '38,000', 'Almuerzo', ['nomad'], 'Café Quindío'], [$m['type'], $m['amount'], $m['description'], $m['tags'], $m['merchant']]);

    $res = $c->postJson("/movements/{$id}", ['type' => 'expense', 'account_id' => $a['cop'], 'amount' => '40000', 'category_id' => $cat, 'occurred_on' => '2026-09-15']);
    assertSame('Expense updated.', $res->json()['message']);
    assertSame('960000.00000000', balance($uid, $a['cop']));

    assertSame(200, $c->postJson("/movements/{$id}/delete")->status);
    assertSame('1000000.00000000', balance($uid, $a['cop']));
    assertSame(404, $c->get("/movements/{$id}", ['Accept' => 'application/json'])->status);
});

test('a paired movement reads back with both sides and the fee', function () {
    [$uid, $a, $c] = ledgerUser('Mov Paired');
    $id = $c->postJson('/movements', ['type' => 'conversion', 'from_account_id' => $a['usdt'], 'to_account_id' => $a['cop'],
        'amount' => '500', 'to_amount' => '1955000', 'fee' => '2.50'])->json()['id'];
    $m = $c->get("/movements/{$id}", ['Accept' => 'application/json'])->json();
    assertSame([$a['usdt'], $a['cop'], '500.00', '1,955,000', '2.50'], [$m['from_account_id'], $m['to_account_id'], $m['amount'], $m['to_amount'], $m['fee']]);
    assertSame('', $m['account_id']);
});

test('editing a movement whose account was archived sends that account along', function () {
    [$uid, $a, $c] = ledgerUser('Mov Refs');
    $id = $c->postJson('/movements', ['type' => 'income', 'account_id' => $a['eur'], 'amount' => '450', 'category_id' => categoryId($uid, 'income', 'Venda')])->json()['id'];
    (new AccountRepository())->archive($uid, $a['eur']);
    $m = $c->get("/movements/{$id}", ['Accept' => 'application/json'])->json();
    assertSame([$a['eur']], array_column($m['refs']['accounts'], 'id'));
    assertSame(true, $m['refs']['accounts'][0]['archived']);
    assertSame('Venda', $m['refs']['category']['name']);
});

test('validation errors come back per field with 422', function () {
    [, $a, $c] = ledgerUser('Mov Errors');
    $res = $c->postJson('/movements', ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '0', 'category_id' => '']);
    assertSame(422, $res->status);
    $errors = $res->json()['errors'];
    assertTrue(isset($errors['amount'], $errors['category_id']), 'amount and category');
    assertSame(422, $c->postJson('/movements', ['type' => 'loan'])->status);
});

test("another user's movements are not found, whatever the action", function () {
    [$owner, $a, $o] = ledgerUser('Mov Owner');
    [, , $intruder] = ledgerUser('Mov Intruder');
    $id = $o->postJson('/movements', ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '9', 'category_id' => categoryId($owner, 'expense', 'Gasolina')])->json()['id'];

    assertSame(404, $intruder->get("/movements/{$id}", ['Accept' => 'application/json'])->status);
    assertSame(404, $intruder->postJson("/movements/{$id}", ['type' => 'expense'])->status);
    assertSame(404, $intruder->postJson("/movements/{$id}/delete")->status);
    assertTrue((new OperationRepository())->find($owner, (int) $id) !== null, 'still there');
    assertSame('491.00000000', balance($owner, $a['usd']));
});

test('movement endpoints need a session and the CSRF header', function () {
    $guest = new Tests\Support\HttpClient();
    assertSame(401, $guest->get('/movements/options', ['Accept' => 'application/json'])->status);
    [, $a, $c] = ledgerUser('Mov Csrf');
    assertSame(403, $c->postJson('/movements', ['type' => 'expense'], token: 'forged')->status);
});
