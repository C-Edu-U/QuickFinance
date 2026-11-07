<?php

declare(strict_types=1);

use App\Repositories\CurrencyRepository;
use App\Repositories\UserRepository;
use Tests\Support\Fixtures;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

function userCodes(int $userId): array
{
    return array_column((new CurrencyRepository())->forUser($userId), 'code');
}

test('preferences page opens on each tab', function () {
    [, $c] = Fixtures::signedIn('Pref Page');
    foreach (['', '?tab=currencies', '?tab=appearance', '?tab=nonsense'] as $q) {
        $res = $c->get('/settings' . $q);
        assertSame(200, $res->status, $q);
        assertContains('pref.page@tests.example', $res->body);
    }
    assertContains(e(t('settings.password_changed', ['date' => ''])), $c->get('/settings')->body, 'fixture users have changed their password');
});

test('profile saves name and time zone, and rejects bad input', function () {
    [$user, $c] = Fixtures::signedIn('Pref Profile');
    assertSame(200, $c->postJson('/settings/profile', ['name' => '  Ana   María ', 'timezone' => 'America/Bogota'])->status);
    $after = (new UserRepository())->find((int) $user['id']);
    assertSame('Ana María', $after['name']);
    assertSame('America/Bogota', $after['timezone']);
    assertContains('Ana María', $c->get('/dashboard')->body, 'sidebar shows the new name');

    $bad = $c->postJson('/settings/profile', ['name' => '', 'timezone' => 'Mars/Olympus']);
    assertSame(422, $bad->status);
    assertTrue(isset($bad->json()['errors']['name'], $bad->json()['errors']['timezone']), 'both fields flagged');
});

test('the email cannot be changed from preferences', function () {
    [$user, $c] = Fixtures::signedIn('Pref Email');
    $c->postJson('/settings/profile', ['name' => 'Pref Email', 'timezone' => 'UTC', 'email' => 'hijack@tests.example']);
    assertSame('pref.email@tests.example', (new UserRepository())->find((int) $user['id'])['email']);
});

test('currencies: choose base and active set; base is always on', function () {
    [$user, $c] = Fixtures::signedIn('Pref Currencies');
    $res = $c->postJson('/settings/currencies', ['base_currency' => 'EUR', 'currencies' => ['USD', 'COP']]);
    assertSame(200, $res->status, $res->body);
    assertSame(['USD', 'EUR', 'COP'], userCodes((int) $user['id']), 'base added, global order kept');
    assertSame('EUR', (new UserRepository())->find((int) $user['id'])['base_currency']);

    $accounts = $c->get('/accounts')->body;
    assertContains('value="COP"', $accounts, 'account editor offers enabled currencies');
    assertNotContains('value="BTC"', $accounts, 'and only those');
    assertSame(422, $c->postJson('/accounts', newAccount(['currency_code' => 'BTC']))->status, 'disabled currency refused');
});

test('a currency used by an account must stay on', function () {
    [$user, $c] = Fixtures::signedIn('Pref Locked');
    $c->postJson('/accounts', newAccount(['currency_code' => 'BRL', 'opening_balance' => '10']));
    $res = $c->postJson('/settings/currencies', ['base_currency' => 'USD', 'currencies' => ['USD']]);
    assertSame(422, $res->status);
    assertContains('BRL', $res->json()['errors']['currencies']);
    assertTrue(in_array('BRL', userCodes((int) $user['id']), true), 'unchanged');
    assertContains('data-locked', $c->get('/settings?tab=currencies')->body);
});

test('currencies reject unknown codes and a missing base', function () {
    [, $c] = Fixtures::signedIn('Pref Unknown');
    assertSame(422, $c->postJson('/settings/currencies', ['base_currency' => 'USD', 'currencies' => ['USD', 'DOGE']])->status);
    assertSame(422, $c->postJson('/settings/currencies', ['base_currency' => 'XXX', 'currencies' => ['USD']])->status);
    assertSame(422, $c->postJson('/settings/currencies', ['currencies' => 'USD'])->status, 'not a list, no base');
});

test('appearance changes how numbers are shown everywhere', function () {
    [$user, $c] = Fixtures::signedIn('Pref Appearance');
    $c->postJson('/accounts', newAccount(['currency_code' => 'USD', 'opening_balance' => '1234.5']));
    assertSame(200, $c->postJson('/settings/appearance', ['number_format' => 'fr', 'date_format' => 'ymd', 'week_start' => '0'])->status);
    $after = (new UserRepository())->find((int) $user['id']);
    assertSame(['fr', 'ymd', 0], [$after['number_format'], $after['date_format'], (int) $after['week_start']]);

    $page = $c->get('/accounts')->body;
    assertContains("1\u{202F}234<span class=\"fig-dec\">,50</span>", $page);
    assertContains('"numberLocale":"fr-FR"', $page, 'the browser gets the same format');
    assertSame(422, $c->postJson('/settings/appearance', ['number_format' => 'xx', 'date_format' => 'dmy', 'week_start' => '3'])->status);
});

test('the theme is saved per user and applied before paint', function () {
    [$user, $c] = Fixtures::signedIn('Pref Theme');
    assertContains('var server = "system";', $c->get('/dashboard')->body, 'default system');
    assertSame(200, $c->postJson('/settings/theme', ['theme' => 'dark'])->status);
    assertSame('dark', (new UserRepository())->find((int) $user['id'])['theme']);
    assertContains('var server = "dark";', $c->get('/dashboard')->body);
    assertSame(422, $c->postJson('/settings/theme', ['theme' => 'neon'])->status);
    assertContains('var server = null;', (new Tests\Support\HttpClient())->get('/login')->body, 'guests use the device choice');
});

test("one user's preferences never touch another's", function () {
    [$ana, $a] = Fixtures::signedIn('Pref Ana');
    [$ben] = Fixtures::signedIn('Pref Ben');
    $a->postJson('/settings/currencies', ['base_currency' => 'BRL', 'currencies' => ['BRL']]);
    $a->postJson('/settings/theme', ['theme' => 'dark']);
    $benNow = (new UserRepository())->find((int) $ben['id']);
    assertSame(['USD', 'system'], [$benNow['base_currency'], $benNow['theme']]);
    assertSame(12, count(userCodes((int) $ben['id'])));
});
