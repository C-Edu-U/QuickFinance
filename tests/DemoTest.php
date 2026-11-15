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
    assertSame(8, count((new AccountRepository())->forUser($uid)));
    $movements = (new OperationRepository())->count($uid);
    assertTrue($movements > 150, "plenty of movements ({$movements})");
    foreach ((new AccountRepository())->forUser($uid) as $a) {
        assertTrue(!str_starts_with((string) $a['balance'], '-'), "{$a['name']} is not negative");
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
