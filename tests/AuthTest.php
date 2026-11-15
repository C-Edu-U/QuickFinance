<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\CategoryRepository;
use App\Repositories\CurrencyRepository;
use App\Repositories\UserRepository;
use App\Services\LoginThrottle;
use App\Services\PasswordPolicy;
use Tests\Support\Fixtures;
use Tests\Support\HttpClient;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertRedirect;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

/* ---------- Sign in ---------- */

test('guests are sent to the login page, then back where they were going', function () {
    $user = Fixtures::user('Ana Guest');
    $c = new HttpClient();
    assertRedirect($c->get('/budgets'), '/login');
    assertRedirect($c->login($user['email'], Fixtures::PASSWORD), '/budgets');
});

test('the login page offers no signup and no email reset', function () {
    $body = (new HttpClient())->get('/login')->body;
    assertNotContains('register', strtolower($body));
    assertNotContains('Continue with', $body);
    assertContains(e(t('auth.login.forgot')), $body);
});

test('a wrong password or unknown email gets the same message', function () {
    $user = Fixtures::user('Ana Wrong');
    $c = new HttpClient();
    assertRedirect($c->login($user['email'], 'not-the-password'), '/login');
    $first = $c->get('/login')->body;
    assertRedirect($c->login('nobody' . Fixtures::DOMAIN, 'not-the-password'), '/login');
    $second = $c->get('/login')->body;
    assertContains(e(t('auth.login.failed')), $first);
    assertContains(e(t('auth.login.failed')), $second);
    assertRedirect($c->get('/dashboard'), '/login', 'still signed out');
});

test('email is case-insensitive', function () {
    $user = Fixtures::user('Ana Case');
    assertRedirect((new HttpClient())->login(strtoupper($user['email']), Fixtures::PASSWORD), '/dashboard');
});

test('the session id changes at sign in', function () {
    $user = Fixtures::user('Ana Fixation');
    $c = new HttpClient();
    $c->get('/login');
    $before = $c->cookie('qf_session');
    $c->login($user['email'], Fixtures::PASSWORD);
    assertTrue($before !== null && $c->cookie('qf_session') !== $before, 'session id must be regenerated');
});

test('a deactivated user cannot sign in', function () {
    $user = Fixtures::user('Ana Inactive');
    (new UserRepository())->setActive((int) $user['id'], false);
    $c = new HttpClient();
    $c->login($user['email'], Fixtures::PASSWORD);
    assertRedirect($c->get('/dashboard'), '/login');
});

/* ---------- Throttling ---------- */

test('five failures lock the email, even for the right password', function () {
    $user = Fixtures::user('Ana Locked');
    $c = new HttpClient();
    for ($i = 0; $i < LoginThrottle::MAX_PER_EMAIL; $i++) {
        $c->login($user['email'], 'wrong-password-' . $i);
    }
    $c->login($user['email'], Fixtures::PASSWORD);
    assertContains(e(t('auth.login.locked', ['minutes' => LoginThrottle::WINDOW_MINUTES])), $c->get('/login')->body);
    assertRedirect($c->get('/dashboard'), '/login', 'locked user must stay signed out');
});

test('a lock on one email does not block another user', function () {
    $locked = Fixtures::user('Ana Locked Two');
    $other = Fixtures::user('Ben Free');
    $c = new HttpClient();
    for ($i = 0; $i < LoginThrottle::MAX_PER_EMAIL; $i++) {
        $c->login($locked['email'], 'wrong-password-' . $i);
    }
    assertRedirect((new HttpClient())->login($other['email'], Fixtures::PASSWORD), '/dashboard');
});

/* ---------- Temporary password ---------- */

test('a temporary password forces a change before anything else', function () {
    $user = Fixtures::user('Ana Temporary', 'user', mustChange: true);
    $c = new HttpClient();
    assertRedirect($c->login($user['email'], Fixtures::PASSWORD), '/account/password');
    assertRedirect($c->get('/accounts'), '/account/password');
    assertRedirect($c->get('/dashboard'), '/account/password');
    assertSame(200, $c->get('/account/password')->status);
    assertRedirect($c->post('/logout', [], '/account/password'), '/login', 'sign out stays possible');
});

test('password change rejects bad input', function () {
    $user = Fixtures::user('Ana Rules', 'user', mustChange: true);
    $c = new HttpClient();
    $c->login($user['email'], Fixtures::PASSWORD);

    $cases = [
        'auth.password.wrong_current'   => ['nope-nope-nope', 'brand-new-pass-1', 'brand-new-pass-1'],
        'auth.password_rules.too_short' => [Fixtures::PASSWORD, 'short', 'short'],
        'auth.password.mismatch'        => [Fixtures::PASSWORD, 'brand-new-pass-1', 'brand-new-pass-2'],
        'auth.password.same_as_current' => [Fixtures::PASSWORD, Fixtures::PASSWORD, Fixtures::PASSWORD],
    ];
    foreach ($cases as $key => [$current, $new, $confirm]) {
        $c->post('/account/password', ['current_password' => $current, 'password' => $new, 'password_confirmation' => $confirm]);
        assertContains(e(t($key, ['min' => PasswordPolicy::MIN_LENGTH])), $c->get('/account/password')->body, $key);
    }
    assertSame(1, (int) (new UserRepository())->find((int) $user['id'])['must_change_password'], 'flag must stay set');
});

test('changing the password keeps this session and signs out the others', function () {
    $user = Fixtures::user('Ana Changer');
    $here = new HttpClient();
    $elsewhere = new HttpClient();
    $here->login($user['email'], Fixtures::PASSWORD);
    $elsewhere->login($user['email'], Fixtures::PASSWORD);

    $response = $here->post('/account/password', [
        'current_password' => Fixtures::PASSWORD,
        'password' => 'a-brand-new-password',
        'password_confirmation' => 'a-brand-new-password',
    ]);
    assertRedirect($response, '/dashboard');
    assertContains(e(t('auth.password.saved')), $here->get('/dashboard')->body, 'confirmation toast');
    assertSame(200, $here->get('/dashboard')->status);
    assertRedirect($elsewhere->get('/dashboard'), '/login', 'other session');
    assertRedirect((new HttpClient())->login($user['email'], 'a-brand-new-password'), '/dashboard', 'new password works');
});

/* ---------- Session lifecycle ---------- */

test('sign out needs the CSRF token and then ends the session', function () {
    $user = Fixtures::user('Ana Out');
    $c = new HttpClient();
    $c->login($user['email'], Fixtures::PASSWORD);
    $forged = $c->post('/logout', ['_token' => 'forged']);
    assertSame(403, $forged->status, 'forged token');
    assertContains(e(t('errors.419.title')), $forged->body);
    assertSame(200, $c->get('/dashboard')->status, 'still signed in after forged sign-out');
    assertRedirect($c->post('/logout', [], '/dashboard'), '/login');
    assertRedirect($c->get('/dashboard'), '/login');
});

test('an admin password reset signs the user out everywhere', function () {
    $user = Fixtures::user('Ana Reset');
    $c = new HttpClient();
    $c->login($user['email'], Fixtures::PASSWORD);
    (new UserRepository())->updatePassword((int) $user['id'], PasswordPolicy::hash('reset-by-admin-1'), true);
    assertRedirect($c->get('/dashboard'), '/login');
});

test('deactivating a user ends their open session', function () {
    $user = Fixtures::user('Ana Ended');
    $c = new HttpClient();
    $c->login($user['email'], Fixtures::PASSWORD);
    (new UserRepository())->setActive((int) $user['id'], false);
    assertRedirect($c->get('/dashboard'), '/login');
});

test('remember me survives a closed browser and rotates its token', function () {
    $user = Fixtures::user('Ana Remember');
    $c = new HttpClient();
    $c->login($user['email'], Fixtures::PASSWORD, remember: true);
    $old = $c->cookie('qf_remember');
    assertTrue($old !== null && $old !== '', 'remember cookie set');

    $c->forgetCookie('qf_session');
    assertSame(200, $c->get('/dashboard')->status, 'signed in from the cookie');
    $new = $c->cookie('qf_remember');
    assertTrue($new !== null && $new !== $old, 'token rotated');

    $thief = new HttpClient();
    $thief->setCookie('qf_remember', (string) $old);
    assertRedirect($thief->get('/dashboard'), '/login', 'a used token is dead');

    $c->post('/logout', [], '/dashboard');
    $left = Database::connection()->prepare('SELECT COUNT(*) FROM remember_tokens WHERE user_id = ?');
    $left->execute([$user['id']]);
    assertSame(0, (int) $left->fetchColumn(), 'sign out deletes the token');
});

test('without remember me, a closed browser means signed out', function () {
    $user = Fixtures::user('Ana Forget');
    $c = new HttpClient();
    $c->login($user['email'], Fixtures::PASSWORD);
    assertSame(null, $c->cookie('qf_remember'));
    $c->forgetCookie('qf_session');
    assertRedirect($c->get('/dashboard'), '/login');
});

test('JSON requests get 401 instead of a redirect', function () {
    $response = (new HttpClient())->get('/dashboard', ['Accept' => 'application/json']);
    assertSame(401, $response->status);
    assertContains('"error"', $response->body);
});

test('signed-in pages are not cached and cannot be framed', function () {
    $user = Fixtures::user('Ana Headers');
    $c = new HttpClient();
    $c->login($user['email'], Fixtures::PASSWORD);
    $response = $c->get('/dashboard');
    assertContains('no-store', (string) $response->header('cache-control'));
    assertSame('SAMEORIGIN', $response->header('x-frame-options'));
});

/* ---------- Roles ---------- */

test('diagnostics: admin or token only', function () {
    $admin = Fixtures::user('Ana Admin', 'admin');
    $plain = Fixtures::user('Ben Plain');

    $c = new HttpClient();
    $c->login($plain['email'], Fixtures::PASSWORD);
    assertSame(404, $c->get('/health')->status, 'plain user');
    assertNotContains('/health', $c->get('/dashboard')->body, 'no menu link for plain users');

    $a = new HttpClient();
    $a->login($admin['email'], Fixtures::PASSWORD);
    assertSame(200, $a->get('/health')->status, 'admin');
    assertContains('/health', $a->get('/dashboard')->body, 'menu link for admin');

    assertSame(404, (new HttpClient())->get('/health')->status, 'guest without token');
    assertSame(200, (new HttpClient())->get('/health?token=local')->status, 'guest with token');
});

/* ---------- Provisioning and isolation ---------- */

test('first login creates the 53 categories and the currencies, once', function () {
    $user = Fixtures::user('Ana First');
    $id = (int) $user['id'];
    $categories = new CategoryRepository();
    assertSame(0, $categories->countForUser($id), 'nothing before first login');

    (new HttpClient())->login($user['email'], Fixtures::PASSWORD);
    (new HttpClient())->login($user['email'], Fixtures::PASSWORD);

    assertSame(53, $categories->countForUser($id));
    assertSame(40, count($categories->forUser($id, 'expense')));
    assertSame(13, count($categories->forUser($id, 'income')));
    assertSame('Habitação', array_values(array_filter($categories->forUser($id, 'expense'), fn ($c) => $c['name'] === 'Habitação'))[0]['name'] ?? null, 'original names kept');
    assertSame(12, count((new CurrencyRepository())->forUser($id)));
});

test('users only ever see their own data', function () {
    $ana = Fixtures::user('Ana Isolated');
    $ben = Fixtures::user('Ben Isolated');
    $a = new HttpClient();
    $b = new HttpClient();
    $a->login($ana['email'], Fixtures::PASSWORD);
    $b->login($ben['email'], Fixtures::PASSWORD);

    $categories = new CategoryRepository();
    $anaRows = $categories->forUser((int) $ana['id']);
    $benRows = $categories->forUser((int) $ben['id']);
    assertSame([(int) $ana['id']], array_values(array_unique(array_map('intval', array_column($anaRows, 'user_id')))));
    assertSame([], array_intersect(array_column($anaRows, 'id'), array_column($benRows, 'id')), 'no shared rows');

    $anaPage = $a->get('/dashboard')->body;
    assertContains('Ana Isolated', $anaPage);
    assertNotContains('Ben Isolated', $anaPage);
});

/* ---------- bin/users.php ---------- */

test('bin/users.php create makes a user with a temporary password', function () {
    $email = 'cli.created' . Fixtures::DOMAIN;
    $out = (string) shell_exec('php /var/www/bin/users.php create --email=' . escapeshellarg($email) . ' --name="Cli Created" 2>&1');
    assertTrue((bool) preg_match('/Temporary password: (\S+)/', $out, $m), "no password in output: {$out}");

    $user = (new UserRepository())->findByEmail($email);
    assertSame(1, (int) ($user['must_change_password'] ?? 0));
    assertRedirect((new HttpClient())->login($email, $m[1]), '/account/password');
});

test('bin/users.php --sql prints working SQL and changes nothing', function () {
    $email = 'cli.sql' . Fixtures::DOMAIN;
    $out = (string) shell_exec('php /var/www/bin/users.php create --email=' . escapeshellarg($email) . " --name=\"O'Neil\" --password=sql-mode-pass-1 --sql 2>&1");
    assertSame(null, (new UserRepository())->findByEmail($email), 'nothing written');
    assertTrue((bool) preg_match('/^INSERT INTO users .*;$/m', $out, $m), "no INSERT in output: {$out}");

    Database::connection()->exec($m[0]);
    $user = (new UserRepository())->findByEmail($email);
    assertSame("O'Neil", $user['name'] ?? null);
    assertTrue(password_verify('sql-mode-pass-1', (string) $user['password_hash']), 'hash verifies');
});

/* ---------- Preset local admin ---------- */

function ensureAdmin(string $args): string
{
    return (string) shell_exec('php /var/www/bin/users.php ensure-admin ' . $args . ' 2>&1');
}

test('ensure-admin creates the preset admin once, ready to sign in', function () {
    $email = 'preset.admin' . Fixtures::DOMAIN;
    $out = ensureAdmin('--email=' . escapeshellarg($email) . ' --name="Preset" --password=preset-pass-123');
    assertContains('created', $out);
    $user = (new UserRepository())->findByEmail($email);
    assertSame(['admin', 1, 0], [$user['role'], (int) $user['is_active'], (int) $user['must_change_password']]);
    assertRedirect((new HttpClient())->login($email, 'preset-pass-123'), '/dashboard', 'no forced password change');

    assertContains('Nothing to do', ensureAdmin('--email=' . escapeshellarg($email) . ' --password=preset-pass-123'));
    assertSame(1, count(array_filter((new UserRepository())->all(), fn ($u) => $u['email'] === $email)), 'still one account');
});

test('ensure-admin makes an existing account match .env: admin, active, .env password, not locked', function () {
    $user = Fixtures::user('Preset Existing');
    $email = (string) $user['email'];
    $repo = new UserRepository();
    $repo->setActive((int) $user['id'], false);
    $c = new HttpClient();
    for ($i = 0; $i < 5; $i++) {
        $c->login($email, 'wrong-' . $i);
    }

    $out = ensureAdmin('--email=' . escapeshellarg($email) . ' --password=the-env-password');
    assertContains('made it an active admin, set the password from .env', $out);
    $after = $repo->find((int) $user['id']);
    assertSame(['admin', 1, 0], [$after['role'], (int) $after['is_active'], (int) $after['must_change_password']]);
    assertRedirect((new HttpClient())->login($email, 'the-env-password'), '/dashboard', '.env password works, lockout cleared');
});

test('ensure-admin leaves a matching password alone, so a restart does not sign you out', function () {
    $email = 'preset.restart' . Fixtures::DOMAIN;
    ensureAdmin('--email=' . escapeshellarg($email) . ' --password=restart-pass-123');
    $c = new HttpClient();
    $c->login($email, 'restart-pass-123', remember: true);
    assertContains('Nothing to do', ensureAdmin('--email=' . escapeshellarg($email) . ' --password=restart-pass-123'));
    assertSame(200, $c->get('/dashboard')->status, 'session survives');
    $c->forgetCookie('qf_session');
    assertSame(200, $c->get('/dashboard')->status, 'remember-me survives');
});

test('ensure-admin is quiet when not configured and refuses bad settings', function () {
    $out = (string) shell_exec('QF_ADMIN_EMAIL= QF_ADMIN_PASSWORD= php /var/www/bin/users.php ensure-admin 2>&1');
    assertContains('not configured', $out);
    assertContains('not a valid email', ensureAdmin('--email=nope --password=whatever-123'));
    assertContains('QF_ADMIN_PASSWORD', ensureAdmin('--email=short.pass' . Fixtures::DOMAIN . ' --password=short'));
    // Outside local it must refuse (at boot without a production config, or by its own guard).
    $email = 'prod.preset' . Fixtures::DOMAIN;
    exec('APP_ENV=production php /var/www/bin/users.php ensure-admin --email=' . escapeshellarg($email) . ' --password=prod-pass-1234 2>&1', $output, $code);
    assertTrue($code !== 0, 'non-zero exit outside local');
    assertSame(null, (new UserRepository())->findByEmail($email), 'no account created');
});
