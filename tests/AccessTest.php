<?php

declare(strict_types=1);

use App\Core\Database;
use App\Core\Router;
use App\Repositories\ImportRepository;
use App\Support\Format;
use Tests\Support\Fixtures;
use Tests\Support\HttpClient;

use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

/*
 * Every route of the app, taken from the router itself, so a route added
 * later is checked without anyone remembering to: signed out, without a
 * CSRF token, and by another user aiming at someone else's records.
 */

/** @return list<array{method: string, path: string, middleware: list<string>}> */
function allRoutes(): array
{
    $router = new Router();
    require APP_PATH . '/routes.php';
    return $router->routes();
}

/** Tables that hold a user's own rows. */
const USER_TABLES = ['accounts', 'cards', 'categories', 'operations', 'entries', 'tags', 'budgets', 'reconciliations',
    'saved_views', 'user_currencies', 'user_rates', 'imports'];

/** A digest of everything a user owns, to prove nothing of it changed. */
function ownedDigest(int $uid): string
{
    $db = Database::connection();
    $all = [];
    foreach (USER_TABLES as $table) {
        $stmt = $db->prepare("SELECT * FROM {$table} WHERE user_id = ? ORDER BY 1, 2");
        $stmt->execute([$uid]);
        $all[$table] = $stmt->fetchAll();
    }
    $stmt = $db->prepare('SELECT ot.* FROM operation_tags ot JOIN operations o ON o.id = ot.operation_id WHERE o.user_id = ? ORDER BY 1, 2');
    $stmt->execute([$uid]);
    $all['operation_tags'] = $stmt->fetchAll();
    $stmt = $db->prepare('SELECT id, email, name, password_hash, role, base_currency, timezone, theme, is_active FROM users WHERE id = ?');
    $stmt->execute([$uid]);
    $all['user'] = $stmt->fetch();
    return hash('sha256', serialize($all));
}

/** Route path with every {param} replaced. */
function routePath(string $path, string|int $id): string
{
    return (string) preg_replace('/\{[a-z_]+\}/', (string) $id, $path);
}

test('access: every signed-in route turns a visitor away; every form needs its CSRF token', function () {
    $routes = allRoutes();
    $guarded = array_filter($routes, static fn ($r) => in_array('auth', $r['middleware'], true));
    assertTrue(count($guarded) > 60, 'the router lists the app’s routes (' . count($guarded) . ')');

    $visitor = new HttpClient();
    $token = $visitor->get('/login')->csrfToken();
    foreach ($guarded as $r) {
        $path = routePath($r['path'], 1);
        if ($r['method'] === 'GET') {
            $page = $visitor->get($path);
            assertSame([302, '/login'], [$page->status, $page->location()], "GET {$path} signed out");
            assertSame(401, $visitor->get($path, ['Accept' => 'application/json'])->status, "GET {$path} signed out, as JSON");
        } else {
            $res = $visitor->postJson($path, [], '/login', $token);
            assertSame(401, $res->status, "POST {$path} signed out");
        }
    }

    [, $c] = Fixtures::signedIn('Access Csrf');
    $c->get('/dashboard');
    foreach (array_filter($routes, static fn ($r) => $r['method'] === 'POST') as $r) {
        $path = routePath($r['path'], 1);
        assertSame(403, $c->postJson($path, ['name' => 'x'], '/dashboard', 'not-the-token')->status, "POST {$path} with a wrong token");
    }
});

test('access: another user reaches none of a user’s records through any route', function () {
    // The owner, with one of everything, all named with a word nobody else uses.
    [$uid, $a, $owner] = ledgerUser('Access Owner');
    $mark = 'Zebracorn';
    $today = Format::today();
    $owner->postJson('/accounts/' . $a['usd'], ['kind' => 'bank', 'name' => "{$mark} Bank", 'currency_code' => 'USD', 'opening_balance' => '500', 'include_in_net_worth' => true]);
    $owner->postJson('/cards', ['name' => "{$mark} Card", 'account_id' => $a['usd'], 'kind' => 'debit', 'last4' => '4242']);
    $owner->postJson('/categories', ['kind' => 'expense', 'name' => "{$mark} Food", 'icon' => 'bi-tag-fill', 'color' => '#123456', 'group_name' => '']);
    $category = categoryId($uid, 'expense', "{$mark} Food");
    $op = saveOk($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '12.34', 'category_id' => $category,
        'occurred_on' => $today, 'description' => "{$mark} lunch", 'tags' => strtolower($mark)]);
    $owner->postJson('/budgets', ['category_id' => $category, 'amount' => '100']);
    $owner->postJson('/reconcile', ['account_id' => $a['usd'], 'checked_on' => $today, 'actual' => '480']);
    $owner->postJson('/views', ['name' => "{$mark} view", 'query' => 'type=expense']);
    $owner->postJson('/currencies/rates', ['currency_code' => 'COP', 'rate_date' => $today, 'per_usd' => '4000']);
    $done = uploadCsv($owner, "Date,Amount,Account,Category,Description\n{$today},-1,{$mark} Bank,{$mark} Food,{$mark} imported\n");
    runImport($owner, $done);
    $draft = uploadCsv($owner, "Date,Amount,Account,Category,Description\n{$today},-2,{$mark} Bank,{$mark} Food,{$mark} draft\n");

    $db = Database::connection();
    $one = static fn (string $sql) => (int) $db->query($sql)->fetchColumn();
    $ids = [
        'accounts'     => [$a['usd']],
        'cards'        => [$one("SELECT id FROM cards WHERE user_id = {$uid}")],
        'categories'   => [$category],
        'movements'    => [$op],
        'transactions' => [$op],
        'budgets'      => [$one("SELECT id FROM budgets WHERE user_id = {$uid}")],
        'reconcile'    => [$one("SELECT id FROM reconciliations WHERE user_id = {$uid}")],
        'views'        => [$one("SELECT id FROM saved_views WHERE user_id = {$uid}")],
        'import'       => [$draft, $done],
    ];
    $before = ownedDigest($uid);

    // The intruder tries every route: their own pages, and every id of the owner's.
    [$intruderUser, $intruder] = Fixtures::signedIn('Access Intruder');
    $bid = (int) $intruderUser['id'];
    $payload = [
        'name' => 'Hacked', 'amount' => '1', 'type' => 'expense', 'kind' => 'expense', 'account_id' => $a['usd'], 'from_account_id' => $a['usd'],
        'to_account_id' => $a['usd2'], 'category_id' => $category, 'card_id' => $ids['cards'][0], 'ids' => [$op], 'action' => 'delete',
        'actual' => '1', 'checked_on' => $today, 'query' => 'type=expense', 'currency_code' => 'USD', 'icon' => 'bi-tag-fill',
        'color' => '#123456', 'opening_balance' => '0', 'include_in_net_worth' => true, 'occurred_on' => $today, 'columns' => ['date', 'amount'],
    ];
    $tried = 0;
    foreach (allRoutes() as $r) {
        if (!in_array('auth', $r['middleware'], true) || in_array($r['path'], ['/logout', '/settings/data/account/delete', '/settings/data/movements/delete'], true)) {
            continue;
        }
        $section = explode('/', trim($r['path'], '/'))[0];
        $targets = str_contains($r['path'], '{') ? ($ids[$section] ?? null) : [0];
        assertTrue($targets !== null, "an owner's id for {$r['path']}");
        foreach ($targets as $id) {
            $path = routePath($r['path'], $id);
            $res = $r['method'] === 'GET' ? $intruder->get($path) : $intruder->postJson($path, $payload, '/dashboard');
            $tried++;
            assertTrue(!str_contains($res->body, $mark), "{$r['method']} {$path} shows nothing of the owner's");
            assertTrue($res->status !== 500, "{$r['method']} {$path} does not fail");
            if ($r['method'] === 'GET' && str_contains($r['path'], '{') && $res->status === 200) {
                assertTrue(!str_contains($res->body, (string) $id) || $section === 'import', "GET {$path} answers about nothing");
            }
        }
    }
    assertTrue($tried > 70, "every route tried ({$tried})");

    assertSame($before, ownedDigest($uid), 'nothing of the owner’s changed');
    // Nor did the intruder attach anything of their own to the owner's records.
    foreach ([
        "SELECT COUNT(*) FROM entries WHERE user_id = {$bid} AND (account_id IN (SELECT id FROM accounts WHERE user_id = {$uid}) OR category_id IN (SELECT id FROM categories WHERE user_id = {$uid}))",
        "SELECT COUNT(*) FROM cards WHERE user_id = {$bid} AND account_id IN (SELECT id FROM accounts WHERE user_id = {$uid})",
        "SELECT COUNT(*) FROM budgets WHERE user_id = {$bid} AND category_id IN (SELECT id FROM categories WHERE user_id = {$uid})",
        "SELECT COUNT(*) FROM reconciliations WHERE user_id = {$bid} AND account_id IN (SELECT id FROM accounts WHERE user_id = {$uid})",
        "SELECT COUNT(*) FROM operations WHERE user_id = {$bid} AND card_id IN (SELECT id FROM cards WHERE user_id = {$uid})",
    ] as $sql) {
        assertSame(0, $one($sql), $sql);
    }
    assertSame('draft', (new ImportRepository())->find($uid, $draft)['status']);
});
