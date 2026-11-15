<?php

declare(strict_types=1);

use App\Repositories\SavedViewRepository;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\test;

test('saved views: save the current filters, list them, open them', function () {
    [$uid, , $c, , $cats] = filterUser('View Save');
    $res = $c->postJson('/views', ['name' => 'Fuel this year', 'query' => '?type=expense&category%5B%5D=' . $cats['fuel'] . '&period=this_year&junk=1&page=3']);
    assertSame(200, $res->status, $res->body);
    $views = (new SavedViewRepository())->forUser($uid);
    assertSame('category%5B%5D=' . $cats['fuel'] . '&period=this_year&type=expense', $views[0]['query'], 'canonical: sorted, junk and page dropped');
    assertSame('/transactions?type=expense&category%5B%5D=' . $cats['fuel'] . '&period=this_year', $res->json()['redirect']);

    $page = $c->get('/transactions?type=expense&category%5B%5D=' . $cats['fuel'] . '&period=this_year')->body;
    assertContains('View “Fuel this year” saved.', $page);
    assertContains('Views · 1', $page);
    assertContains('aria-current="true"', $page, 'the open view is marked');
    assertNotContains('aria-current="true"', $c->get('/transactions?type=income')->body, 'not on other filters');
});

test('saved views: names are required and unique; empty filters cannot be saved', function () {
    [, , $c] = filterUser('View Rules');
    assertSame(422, $c->postJson('/views', ['name' => '', 'query' => 'type=expense'])->status);
    assertSame(422, $c->postJson('/views', ['name' => str_repeat('v', 61), 'query' => 'type=expense'])->status);
    assertSame(422, $c->postJson('/views', ['name' => 'Nothing', 'query' => 'group=none'])->status, 'grouping alone is not a filter');
    assertSame(200, $c->postJson('/views', ['name' => 'Expenses', 'query' => 'type=expense'])->status);
    $dup = $c->postJson('/views', ['name' => 'EXPENSES', 'query' => 'type=income']);
    assertSame(422, $dup->status);
    assertContains(t('views.errors.name_taken'), $dup->json()['errors']['name']);
});

test("saved views: delete your own; another user's is not found", function () {
    [$owner, , $o] = filterUser('View Owner');
    [$uid, , $c] = filterUser('View Intruder');
    $o->postJson('/views', ['name' => 'Mine', 'query' => 'type=expense']);
    $theirs = (new SavedViewRepository())->forUser($owner)[0];
    assertSame(404, $c->postJson("/views/{$theirs['id']}/delete")->status);
    assertNotContains('Mine', $c->get('/transactions')->body, "their view is not listed");

    assertSame(200, $o->postJson("/views/{$theirs['id']}/delete")->status);
    assertSame([], (new SavedViewRepository())->forUser($owner));
});
