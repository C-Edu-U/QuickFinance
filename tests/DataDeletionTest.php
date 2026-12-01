<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\UserRepository;
use Tests\Support\Fixtures;

use function Tests\Support\assertContains;
use function Tests\Support\assertSame;
use function Tests\Support\test;

/** Rows of a user's in a table. */
function rowsOf(string $table, int $uid): int
{
    $stmt = Database::connection()->prepare("SELECT COUNT(*) FROM {$table} WHERE user_id = ?");
    $stmt->execute([$uid]);
    return (int) $stmt->fetchColumn();
}

test('data: deleting every movement keeps accounts, categories and budgets', function () {
    [$uid, $a, $c] = ledgerUser('Wipe Movements');
    saveOk($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '20', 'category_id' => categoryId($uid, 'expense', 'Groceries'),
        'occurred_on' => '2026-03-01', 'tags' => 'food']);
    saveOk($uid, ['type' => 'transfer', 'from_account_id' => $a['usd'], 'to_account_id' => $a['usd2'], 'amount' => '5', 'occurred_on' => '2026-03-02']);
    $c->postJson('/reconcile', ['account_id' => $a['usd'], 'checked_on' => '2026-03-02', 'actual' => '470']);
    $c->postJson('/budgets', ['category_id' => categoryId($uid, 'expense', 'Groceries'), 'amount' => '100']);
    [$other, $b] = ledgerUser('Wipe Bystander');
    saveOk($other, ['type' => 'income', 'account_id' => $b['usd'], 'amount' => '1', 'category_id' => categoryId($other, 'income', 'Salary')]);

    $wrong = $c->postJson('/settings/data/movements/delete', ['password' => 'not-it'], '/settings');
    assertSame(422, $wrong->status);
    assertSame('That is not your password.', $wrong->json()['errors']['password']);
    assertSame(2, rowsOf('operations', $uid), 'nothing deleted');

    $res = $c->postJson('/settings/data/movements/delete', ['password' => Fixtures::PASSWORD], '/settings');
    assertSame(200, $res->status, $res->body);
    assertSame([0, 0, 0, 0], [rowsOf('operations', $uid), rowsOf('entries', $uid), rowsOf('reconciliations', $uid), rowsOf('tags', $uid)]);
    assertSame([6, 1], [rowsOf('accounts', $uid), rowsOf('budgets', $uid)]);
    assertSame('500.00000000', balance($uid, $a['usd']), 'back to the opening balance');
    assertContains('2 movements deleted.', $c->get('/settings?tab=data')->body);
    assertSame(1, rowsOf('operations', $other), 'another user keeps theirs');
});

test('data: deleting the account removes the user and everything, and signs out', function () {
    [$uid, $a, $c] = ledgerUser('Delete Me');
    saveOk($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '20', 'category_id' => categoryId($uid, 'expense', 'Groceries')]);

    assertSame(422, $c->postJson('/settings/data/account/delete', ['password' => ''], '/settings')->status);
    $res = $c->postJson('/settings/data/account/delete', ['password' => Fixtures::PASSWORD], '/settings');
    assertSame(200, $res->status, $res->body);
    assertSame('/login', $res->json()['redirect']);
    assertSame(null, (new UserRepository())->find($uid));
    foreach (['accounts', 'categories', 'operations', 'entries', 'user_currencies'] as $table) {
        assertSame(0, rowsOf($table, $uid), $table);
    }
    assertContains('Your account and its data have been deleted.', $c->get('/login')->body, 'told on the sign-in page');
    assertSame(302, $c->get('/dashboard')->status, 'signed out');
    assertSame(302, $c->login('delete.me@tests.example', Fixtures::PASSWORD)->status);
    assertSame(302, $c->get('/dashboard')->status, 'and cannot sign in again');
});

test('data: an administrator can leave while another one remains; the danger zone is on the Data tab', function () {
    [$admin, $c] = Fixtures::signedIn('Second Admin', 'admin');
    $body = $c->get('/settings?tab=data')->body;
    assertContains('data-danger="movements"', $body);
    assertContains('data-danger="account"', $body);
    assertContains('id="dangerModal" role="dialog"', $body);
    // Another administrator stays (on a new install there is no preset one, so make it).
    Fixtures::user('Remaining Admin', 'admin');
    $others = (int) Database::connection()->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
    assertSame(true, $others >= 2, 'another administrator exists');
    assertSame(200, $c->postJson('/settings/data/account/delete', ['password' => Fixtures::PASSWORD], '/settings')->status);
    assertSame(null, (new UserRepository())->find((int) $admin['id']));
});
