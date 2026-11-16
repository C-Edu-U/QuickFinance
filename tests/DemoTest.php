<?php

declare(strict_types=1);

use App\Repositories\AccountRepository;
use App\Repositories\OperationRepository;
use App\Repositories\UserRepository;
use Tests\Support\Fixtures;
use Tests\Support\HttpClient;

use function Tests\Support\assertContains;
use function Tests\Support\assertRedirect;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

function demo(string $email, string $args = '', string $env = ''): string
{
    return (string) shell_exec("{$env} QF_DEMO_EMAIL=" . escapeshellarg($email) . ' QF_DEMO_PASSWORD=demo-pass-123 php /var/www/bin/demo.php ' . $args . ' 2>&1');
}

test('demo: creates a ready-to-use account with months of activity, once', function () {
    $email = 'demo.check' . Fixtures::DOMAIN;
    assertContains('created', demo($email));
    $user = (new UserRepository())->findByEmail($email);
    $uid = (int) $user['id'];
    assertSame(['user', 0], [$user['role'], (int) $user['must_change_password']]);
    assertSame(9, count((new AccountRepository())->forUser($uid)), 'BCP, Ganadero, two credit cards, Wise, Takenos, Meru, Nubank, Binance');
    $movements = (new OperationRepository())->count($uid);
    assertTrue($movements > 40, "plenty of movements ($movements)");
    assertSame(7, count((new App\Repositories\BudgetRepository())->forUser($uid)), 'budgets to follow');
    $checks = (new App\Repositories\ReconciliationRepository())->latestByAccount($uid);
    assertSame(3, count($checks), 'three accounts checked');
    assertSame(1, count(array_filter($checks, static fn (array $r) => abs((float) $r['gap']) >= 0.005)), 'one of them with a difference to find');
    foreach ((new AccountRepository())->forUser($uid) as $a) {
        assertTrue($a['kind'] === 'credit' || !str_starts_with((string) $a['balance'], '-'), "{$a['name']} is not negative (credit cards may be)");
    }
    assertRedirect((new HttpClient())->login($email, 'demo-pass-123'), '/dashboard', 'signs in straight away');

    assertContains('Nothing to do', demo($email), 'second run leaves it alone');
    assertSame($movements, (new OperationRepository())->count($uid));
});

test('demo: --reset rebuilds the same story', function () {
    $email = 'demo.reset' . Fixtures::DOMAIN;
    demo($email);
    $first = (new OperationRepository())->count((int) (new UserRepository())->findByEmail($email)['id']);
    assertContains('rebuilt', demo($email, '--reset'));
    $user = (new UserRepository())->findByEmail($email);
    assertSame($first, (new OperationRepository())->count((int) $user['id']), 'same number of movements (fixed seed)');
});

test('demo: never touches an admin account, and only runs locally', function () {
    $admin = Fixtures::user('Demo Admin', 'admin');
    assertContains('refusing', demo((string) $admin['email'], '--reset'));
    assertSame(0, (new OperationRepository())->count((int) $admin['id']), 'admin untouched');
    assertTrue((new UserRepository())->find((int) $admin['id']) !== null, 'admin still there');

    exec('APP_ENV=production QF_DEMO_EMAIL=demo.prod' . Fixtures::DOMAIN . ' php /var/www/bin/demo.php 2>&1', $out, $code);
    assertTrue($code !== 0, 'refuses outside local');
    assertSame(null, (new UserRepository())->findByEmail('demo.prod' . Fixtures::DOMAIN));
});

test('demo: a Bolivian nomad with BOB, credit cards and English categories', function () {
    $email = 'demo.bolivia' . Fixtures::DOMAIN;
    demo($email);
    $uid = (int) (new UserRepository())->findByEmail($email)['id'];
    $accounts = array_column((new AccountRepository())->forUser($uid), 'currency_code', 'name');
    assertSame('BOB', $accounts['BCP Bolivia']);
    assertSame('BOB', $accounts['Presto']);
    assertSame('USDC', $accounts['Meru']);
    assertSame(['USD', 'BOB', 'USDT', 'USDC', 'BRL', 'EUR'], array_column((new App\Repositories\CurrencyRepository())->forUser($uid), 'code'));
    assertSame(2, count((new App\Repositories\CardRepository())->forUser($uid)), 'two credit cards');
    $c = new HttpClient();
    $c->login($email, 'demo-pass-123');
    $tx = $c->get('/transactions')->body;
    assertContains('Groceries', $tx, 'English category names');
    assertContains('Binance P2P: USDT → BOB', $tx);
});
