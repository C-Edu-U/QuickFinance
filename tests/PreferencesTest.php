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

test('currencies: add any catalog currency, such as BOB, and use it', function () {
    [$user, $c] = Fixtures::signedIn('Pref Add');
    assertSame(false, in_array('BOB', userCodes((int) $user['id']), true), 'not a default');
    $page = $c->get('/settings?tab=currencies')->body;
    assertContains('<option value="BOB — Bolivian Boliviano">', $page, 'offered in the picker');

    $res = $c->postJson('/settings/currencies/add', ['code' => 'BOB — Bolivian Boliviano']);
    assertSame(200, $res->status, $res->body);
    $codes = userCodes((int) $user['id']);
    assertSame('BOB', $codes[count($codes) - 1], 'added at the end');
    assertContains('value="BOB"', $c->get('/accounts')->body, 'account editor offers it');
    assertSame(200, $c->postJson('/accounts', newAccount(['name' => 'BCP', 'currency_code' => 'BOB', 'opening_balance' => '1500.50']))->status);

    assertSame(422, $c->postJson('/settings/currencies/add', ['code' => 'bob'])->status, 'already added');
    assertSame(422, $c->postJson('/settings/currencies/add', ['code' => 'XXX'])->status, 'not in the catalog');
    assertSame(422, $c->postJson('/settings/currencies/add', ['code' => ''])->status);
});

test('currencies: remove one; never the base or one an account uses', function () {
    [$user, $c] = Fixtures::signedIn('Pref Remove');
    $c->postJson('/accounts', newAccount(['currency_code' => 'BRL', 'opening_balance' => '10']));

    assertSame(200, $c->postJson('/settings/currencies/remove', ['code' => 'THB'])->status);
    assertSame(false, in_array('THB', userCodes((int) $user['id']), true));
    assertNotContains('value="THB"', $c->get('/accounts')->body, 'gone from the account editor');
    assertSame(422, $c->postJson('/accounts', newAccount(['name' => 'Bangkok', 'currency_code' => 'THB']))->status, 'removed currency refused');

    $used = $c->postJson('/settings/currencies/remove', ['code' => 'BRL']);
    assertSame(422, $used->status);
    assertContains('BRL', $used->json()['error']);
    assertSame(422, $c->postJson('/settings/currencies/remove', ['code' => 'USD'])->status, 'the base');
    assertContains('used by an account', $c->get('/settings?tab=currencies')->body);
    assertNotContains('data-remove-currency="USD"', $c->get('/settings?tab=currencies')->body, 'no remove button for the base');
});

test('currencies: the base must be one of your currencies', function () {
    [$user, $c] = Fixtures::signedIn('Pref Base');
    assertSame(200, $c->postJson('/settings/currencies/base', ['base_currency' => 'EUR'])->status);
    assertSame('EUR', (new UserRepository())->find((int) $user['id'])['base_currency']);
    assertSame(422, $c->postJson('/settings/currencies/base', ['base_currency' => 'BOB'])->status, 'not added yet');
    assertSame(422, $c->postJson('/settings/currencies/base', ['base_currency' => 'XXX'])->status);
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
    $a->postJson('/settings/currencies/base', ['base_currency' => 'BRL']);
    $a->postJson('/settings/currencies/add', ['code' => 'BOB']);
    $a->postJson('/settings/currencies/remove', ['code' => 'THB']);
    $a->postJson('/settings/theme', ['theme' => 'dark']);
    $benNow = (new UserRepository())->find((int) $ben['id']);
    assertSame(['USD', 'system'], [$benNow['base_currency'], $benNow['theme']]);
    assertSame(12, count(userCodes((int) $ben['id'])));
});

/** @return array<string, int> code => intraday flag */
function intradayFlags(int $userId): array
{
    return array_map('intval', array_column((new CurrencyRepository())->forUser($userId), 'intraday', 'code'));
}

test('currencies: refresh during the day, chosen when adding or later', function () {
    [$user, $c] = Fixtures::signedIn('Pref Intraday');
    $id = (int) $user['id'];
    assertSame(200, $c->postJson('/settings/currencies/add', ['code' => 'BOB', 'intraday' => true])->status);
    assertSame(200, $c->postJson('/settings/currencies/add', ['code' => 'PEN'])->status);
    assertSame(1, intradayFlags($id)['BOB'], 'asked for when adding');
    assertSame(0, intradayFlags($id)['PEN'], 'once a day by default');

    $page = $c->get('/settings?tab=currencies')->body;
    assertContains('data-intraday="BOB" checked', $page);
    assertNotContains('data-intraday="USD"', $page, 'USD is the reference, nothing to refresh');

    $res = $c->postJson('/settings/currencies/intraday', ['code' => 'PEN', 'on' => true]);
    assertSame(200, $res->status, $res->body);
    assertContains('PEN', $res->json()['message']);
    assertSame(1, intradayFlags($id)['PEN']);
    $c->postJson('/settings/currencies/intraday', ['code' => 'BOB', 'on' => false]);
    assertSame(0, intradayFlags($id)['BOB']);
    assertSame(422, $c->postJson('/settings/currencies/intraday', ['code' => 'ZZZ', 'on' => true])->status, 'not in the list');
});
