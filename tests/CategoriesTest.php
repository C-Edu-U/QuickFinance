<?php

declare(strict_types=1);

use App\Repositories\CategoryRepository;
use Tests\Support\Fixtures;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

function newCategory(array $overrides = []): array
{
    return $overrides + ['kind' => 'expense', 'name' => 'Coworking', 'group_name' => 'Work', 'color' => '#3a62f0', 'icon' => 'bi-briefcase-fill'];
}

test('categories page lists the 53 defaults under their tabs', function () {
    [, $c] = Fixtures::signedIn('Cat Page');
    $page = $c->get('/categories');
    assertSame(200, $page->status);
    assertContains('Habitação', $page->body);
    assertContains('Salário', $page->body);
    assertContains('40 expense · 13 income', $page->body);
    assertContains('aria-current="page"', $page->body, 'sidebar marks Categories');
    assertSame(200, $c->get('/categories?kind=income')->status);
});

test('creating a category stores it for that user', function () {
    [$user, $c] = Fixtures::signedIn('Cat Create');
    $res = $c->postJson('/categories', newCategory());
    assertSame(200, $res->status, $res->body);
    assertSame('/categories?kind=expense', $res->json()['redirect']);

    $rows = array_values(array_filter((new CategoryRepository())->forUser((int) $user['id'], 'expense'), fn ($r) => $r['name'] === 'Coworking'));
    assertSame(1, count($rows));
    assertSame('Work', $rows[0]['group_name']);
    assertSame('41', (string) $rows[0]['position'], 'added at the end');
    assertContains('Category “Coworking” saved.', $c->get('/categories')->body, 'toast after reload');
});

test('category validation returns errors per field', function () {
    [, $c] = Fixtures::signedIn('Cat Invalid');
    $res = $c->postJson('/categories', ['kind' => 'loan', 'name' => '', 'group_name' => str_repeat('g', 41), 'color' => 'red', 'icon' => 'fa-x']);
    assertSame(422, $res->status);
    $errors = $res->json()['errors'];
    foreach (['kind', 'name', 'group_name', 'color', 'icon'] as $field) {
        assertTrue(isset($errors[$field]), "error for {$field}");
    }
    $long = $c->postJson('/categories', newCategory(['name' => str_repeat('n', 41)]));
    assertSame(422, $long->status, 'name too long');
});

test('names are unique per kind, ignoring case and accents', function () {
    [, $c] = Fixtures::signedIn('Cat Dupes');
    assertSame(422, $c->postJson('/categories', newCategory(['name' => 'habitacao']))->status, 'Habitação exists');
    assertSame(422, $c->postJson('/categories', newCategory(['name' => '  GASOLINA  ']))->status, 'Gasolina exists');
    assertSame(200, $c->postJson('/categories', newCategory(['kind' => 'income', 'name' => 'Gasolina']))->status, 'other kind is fine');
});

test('editing changes name, group, colour and icon but never the kind', function () {
    [$user, $c] = Fixtures::signedIn('Cat Edit');
    $repo = new CategoryRepository();
    $cat = $repo->forUser((int) $user['id'], 'expense')[0];

    $res = $c->postJson('/categories/' . $cat['id'], newCategory(['kind' => 'income', 'name' => 'Renamed', 'color' => '#10b981']));
    assertSame(200, $res->status, $res->body);
    $after = $repo->find((int) $user['id'], (int) $cat['id']);
    assertSame('Renamed', $after['name']);
    assertSame('#10b981', $after['color']);
    assertSame('expense', $after['kind'], 'kind unchanged');
    assertSame(200, $c->postJson('/categories/' . $cat['id'], newCategory(['name' => 'Renamed']))->status, 'saving its own name again is fine');
});

test('archive hides a category, restore brings it back, delete removes it', function () {
    [$user, $c] = Fixtures::signedIn('Cat Archive');
    $repo = new CategoryRepository();
    $id = (int) $repo->forUser((int) $user['id'], 'income')[0]['id'];

    assertSame(200, $c->postJson("/categories/{$id}/archive")->status);
    assertSame(12, count($repo->forUser((int) $user['id'], 'income')));
    assertSame(1, count($repo->archivedForUser((int) $user['id'], 'income')));
    assertContains('Archived', $c->get('/categories?kind=income')->body);

    assertSame(200, $c->postJson("/categories/{$id}/restore")->status);
    assertSame(13, count($repo->forUser((int) $user['id'], 'income')));

    assertSame(200, $c->postJson("/categories/{$id}/delete")->status);
    assertSame(null, $repo->find((int) $user['id'], $id));
});

test("another user's category is not found, whatever the action", function () {
    [$owner] = Fixtures::signedIn('Cat Owner');
    [, $intruder] = Fixtures::signedIn('Cat Intruder');
    $repo = new CategoryRepository();
    $id = (int) $repo->forUser((int) $owner['id'])[0]['id'];
    $before = $repo->find((int) $owner['id'], $id);

    foreach (["/categories/{$id}", "/categories/{$id}/archive", "/categories/{$id}/restore", "/categories/{$id}/delete"] as $path) {
        assertSame(404, $intruder->postJson($path, newCategory(['name' => 'Hijacked']))->status, $path);
    }
    assertSame($before, $repo->find((int) $owner['id'], $id), 'untouched');
    assertNotContains('Hijacked', $intruder->get('/categories')->body);
    assertSame(404, $intruder->postJson('/categories/abc/delete')->status, 'non-numeric id');
});

test('category names are escaped on the page', function () {
    [, $c] = Fixtures::signedIn('Cat Xss');
    $c->postJson('/categories', newCategory(['name' => '<img src=x onerror=alert(1)>']));
    $body = $c->get('/categories')->body;
    assertNotContains('<img src=x', $body);
    assertContains('&lt;img src=x onerror=alert(1)&gt;', $body);
});

test('JSON actions need the CSRF header', function () {
    [, $c] = Fixtures::signedIn('Cat Csrf');
    assertSame(403, $c->postJson('/categories', newCategory(), token: 'forged')->status);
});
