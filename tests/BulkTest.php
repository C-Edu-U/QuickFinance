<?php

declare(strict_types=1);

use App\Repositories\OperationRepository;

use function Tests\Support\assertContains;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

function bulk(Tests\Support\HttpClient $c, string $action, array $ids, array $extra = []): Tests\Support\Response
{
    return $c->postJson('/movements/bulk', ['action' => $action, 'ids' => $ids] + $extra);
}

test('bulk: set category only on movements of the matching kind', function () {
    [$uid, , $c, $ids, $cats] = filterUser('Bulk Category');
    $res = bulk($c, 'category', array_values($ids), ['category_id' => $cats['fuel']]);
    assertSame(200, $res->status, $res->body);
    assertSame([2, 3], [$res->json()['changed'], $res->json()['skipped']], 'two expenses changed; income and moves skipped');
    assertContains('2 movements updated. 3 skipped.', $res->json()['message']);
    $ops = new OperationRepository();
    assertSame('Gasolina', $ops->row($uid, (int) $ids['lunch'])['category_name']);
    assertSame('Salário', $ops->row($uid, (int) $ids['salary'])['category_name'], 'income untouched');
    assertSame(422, bulk($c, 'category', [$ids['lunch']], ['category_id' => 999999])->status, 'unknown category');
});

test('bulk: add and remove a tag', function () {
    [$uid, , $c, $ids] = filterUser('Bulk Tags');
    assertSame(5, bulk($c, 'tag', array_values($ids), ['tag' => '#Q3'])->json()['changed']);
    assertSame(0, bulk($c, 'tag', [$ids['lunch']], ['tag' => 'q3'])->json()['changed'], 'already tagged, case-insensitive');
    assertSame(['nomad', 'Q3'], explode(',', (string) (new OperationRepository())->row($uid, (int) $ids['lunch'])['tags']), 'sorted ignoring case');
    assertSame(2, bulk($c, 'untag', [$ids['lunch'], $ids['fuel']], ['tag' => 'q3'])->json()['changed']);
    assertSame('nomad', (new OperationRepository())->row($uid, (int) $ids['lunch'])['tags']);
    assertSame(422, bulk($c, 'tag', [$ids['lunch']], ['tag' => ''])->status, 'empty tag');
});

test('bulk: include or exclude from statistics without touching balances', function () {
    [$uid, $a, $c, $ids] = filterUser('Bulk Stats');
    $before = balance($uid, $a['cop']);
    assertSame(5, bulk($c, 'exclude', array_values($ids))->json()['changed']);
    assertSame(1, (int) (new OperationRepository())->row($uid, (int) $ids['conv'])['exclude_from_stats']);
    assertSame($before, balance($uid, $a['cop']));
    assertSame(5, bulk($c, 'include', array_values($ids))->json()['changed']);
});

test('bulk: delete removes the movements and restores balances', function () {
    [$uid, $a, $c, $ids] = filterUser('Bulk Delete');
    $res = bulk($c, 'delete', [$ids['lunch'], $ids['conv']]);
    assertSame('2 movements deleted.', $res->json()['message']);
    assertSame('1000000.00000000', balance($uid, $a['cop']), 'COP back to its opening balance');
    assertSame(3, (new OperationRepository())->count($uid));
});

test("bulk: another user's ids are ignored; bad requests are refused", function () {
    [$owner, , , $theirs] = filterUser('Bulk Owner');
    [$uid, , $c, $mine] = filterUser('Bulk Mine');
    $res = bulk($c, 'delete', [$theirs['lunch'], $theirs['fuel'], $mine['fuel']]);
    assertSame(1, $res->json()['changed'], 'only my movement');
    assertSame(5, (new OperationRepository())->count($owner), 'theirs untouched');
    assertSame(422, bulk($c, 'delete', [$theirs['salary']])->status, 'only foreign ids: nothing selected');
    assertSame(422, bulk($c, 'explode', [$mine['lunch']])->status, 'unknown action');
    assertSame(422, bulk($c, 'delete', ['abc', -1])->status, 'malformed ids');
    assertSame(403, $c->postJson('/movements/bulk', ['action' => 'delete', 'ids' => [$mine['lunch']]], token: 'forged')->status);
    assertTrue((new OperationRepository())->find($uid, (int) $mine['lunch']) !== null, 'forged request did nothing');
});

test('the transactions page has row checkboxes and the bulk bar', function () {
    [, , $c] = filterUser('Bulk Page');
    $body = $c->get('/transactions')->body;
    assertSame(5, substr_count($body, 'data-select value='));
    assertContains('id="selAll"', $body);
    assertContains('id="bulkBar"', $body);
});
