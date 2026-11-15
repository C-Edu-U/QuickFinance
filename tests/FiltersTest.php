<?php

declare(strict_types=1);

use App\Repositories\OperationRepository;
use App\Services\Ledger;
use App\Services\TransactionFilters;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

/** A ledger user with a small, known set of movements. */
function filterUser(string $name): array
{
    [$uid, $a, $c] = ledgerUser($name);
    $l = new Ledger();
    $fuel = categoryId($uid, 'expense', 'Gasolina');
    $food = categoryId($uid, 'expense', 'Comida e bebida');
    $salary = categoryId($uid, 'income', 'Salário');
    $ids = [];
    $ids['lunch'] = $l->save($uid, ['type' => 'expense', 'account_id' => $a['cop'], 'amount' => '38000', 'category_id' => $food, 'occurred_on' => '2026-09-14',
        'description' => 'Almuerzo', 'merchant' => 'Café Quindío', 'tags' => 'nomad'])[0];
    $ids['fuel'] = $l->save($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '40', 'category_id' => $fuel, 'occurred_on' => '2026-09-02',
        'description' => '100% octane', 'note' => 'road trip', 'tags' => 'trip'])[0];
    $ids['salary'] = $l->save($uid, ['type' => 'income', 'account_id' => $a['usdt'], 'amount' => '2400', 'category_id' => $salary, 'occurred_on' => '2026-08-30',
        'description' => 'Acme salary'])[0];
    $ids['conv'] = $l->save($uid, ['type' => 'conversion', 'from_account_id' => $a['usdt'], 'to_account_id' => $a['cop'], 'amount' => '500', 'to_amount' => '1955000',
        'occurred_on' => '2026-09-10'])[0];
    $ids['transfer'] = $l->save($uid, ['type' => 'transfer', 'from_account_id' => $a['usd'], 'to_account_id' => $a['usd2'], 'amount' => '50', 'occurred_on' => '2026-07-01'])[0];
    return [$uid, $a, $c, $ids, ['fuel' => $fuel, 'food' => $food, 'salary' => $salary]];
}

/** Ids matching a query string, newest first. */
function matching(int $uid, array $query, string $today = '2026-09-20'): array
{
    $f = TransactionFilters::fromQuery($query);
    $rows = (new OperationRepository())->search($uid, $f, $today, 100, 0);
    assertSame(count($rows), (new OperationRepository())->countFiltered($uid, $f, $today), 'count matches the list');
    return array_map('intval', array_column($rows, 'id'));
}

test('filters: search looks in description, merchant, note, category, account and tags', function () {
    [$uid, , , $ids] = filterUser('Flt Search');
    assertSame([$ids['lunch']], matching($uid, ['q' => 'quindío']), 'merchant, any case');
    assertSame([$ids['fuel']], matching($uid, ['q' => 'ROAD']), 'note');
    assertSame([$ids['fuel']], matching($uid, ['q' => 'gasol']), 'category name');
    assertSame([$ids['lunch']], matching($uid, ['q' => 'noma']), 'tag');
    assertSame([$ids['salary'], $ids['conv']], array_values(array_intersect([$ids['salary'], $ids['conv']], matching($uid, ['q' => 'binance']))), 'account name, either side');
    assertSame([$ids['fuel']], matching($uid, ['q' => '100%']), '% is literal');
    assertSame([], matching($uid, ['q' => '_']), '_ is literal');
});

test('filters: type, including all movements between accounts', function () {
    [$uid, , , $ids] = filterUser('Flt Type');
    assertSame([$ids['lunch'], $ids['fuel']], matching($uid, ['type' => 'expense']));
    assertSame([$ids['salary']], matching($uid, ['type' => 'income']));
    assertSame([$ids['conv'], $ids['transfer']], matching($uid, ['type' => 'moves']));
    assertSame(5, count(matching($uid, ['type' => 'bogus'])), 'unknown type ignored');
});

test('filters: account and currency match either side; category and tag are exact', function () {
    [$uid, $a, , $ids, $cats] = filterUser('Flt Fields');
    assertSame([$ids['lunch'], $ids['conv']], matching($uid, ['account' => [$a['cop']]]), 'COP account: expense + conversion destination');
    assertSame([$ids['lunch'], $ids['conv'], $ids['salary']], matching($uid, ['account' => [$a['cop'], $a['usdt']]]), 'several accounts');
    assertSame([$ids['lunch'], $ids['conv']], matching($uid, ['currency' => ['cop']]), 'currency, lower case accepted');
    assertSame([$ids['lunch'], $ids['fuel']], matching($uid, ['category' => [$cats['fuel'], $cats['food']]]));
    assertSame([$ids['fuel']], matching($uid, ['tag' => '#Trip']), 'tag ignores # and case');
    assertSame([], matching($uid, ['tag' => 'tri']), 'tag is exact, not a search');
});

test('filters: periods are relative to the user\'s today; custom ranges are inclusive', function () {
    [$uid, , , $ids] = filterUser('Flt Period');
    assertSame([$ids['lunch'], $ids['conv'], $ids['fuel']], matching($uid, ['period' => 'this_month']), 'September');
    assertSame([$ids['salary']], matching($uid, ['period' => 'last_month']), 'August');
    assertSame([$ids['lunch'], $ids['conv'], $ids['fuel'], $ids['salary']], matching($uid, ['period' => 'last_30']));
    assertSame([$ids['conv'], $ids['fuel']], matching($uid, ['period' => 'custom', 'from' => '2026-09-02', 'to' => '2026-09-10']), 'inclusive');
    assertSame([$ids['conv'], $ids['fuel']], matching($uid, ['period' => 'custom', 'from' => '2026-09-10', 'to' => '2026-09-02']), 'reversed range swapped');
    assertSame(5, count(matching($uid, ['period' => 'custom', 'from' => '2026-02-30'])), 'invalid date drops the period');
    assertSame([$ids['salary']], matching($uid, ['period' => 'last_month'], '2026-09-30'), 'last month from the 30th');
});

test('filters combine with AND, and another user\'s ids match nothing', function () {
    [$uid, $a, , $ids] = filterUser('Flt Combo');
    [, $b] = ledgerUser('Flt Other');
    assertSame([$ids['lunch']], matching($uid, ['type' => 'expense', 'currency' => ['COP'], 'period' => 'this_month']));
    assertSame([], matching($uid, ['type' => 'income', 'account' => [$a['cop']]]));
    assertSame([], matching($uid, ['account' => [$b['usd']]]), 'their account id');
    assertSame(5, count(matching($uid, ['account' => ['abc', '-1', '0']])), 'malformed ids ignored');
});

test('filters: URLs, chips, pagination and grouping keep the state', function () {
    [$uid, $a, $c, $ids, $cats] = filterUser('Flt Page');
    $body = $c->get('/transactions?type=expense&category%5B%5D=' . $cats['fuel'] . '&q=octane&group=none')->body;
    assertContains('1 of 5 movements', $body);
    assertContains('100% octane', $body);
    assertNotContains('Almuerzo', $body);
    assertNotContains('class="band"', $body, 'continuous: no day bands');
    assertContains('02/09/2026', $body, 'continuous: date in the row');
    assertContains('“octane”', $body, 'search chip');
    assertContains('Gasolina <i class="bi bi-x x"', $body, 'category chip');
    assertContains('href="/transactions?q=octane&amp;type=expense&amp;group=none"', $body, 'removing the category keeps the rest');
    assertContains(e(t('transactions.clear')), $body);

    $none = $c->get('/transactions?q=nothing-matches-this')->body;
    assertContains(e(t('transactions.no_match_title')), $none);
    assertContains('0 of 5 movements', $none);
});

test('TransactionFilters builds clean, stable URLs', function () {
    $f = TransactionFilters::fromQuery(['q' => ' lunch ', 'type' => 'expense', 'account' => ['3', '1', '3'], 'currency' => ['usd', 'x'], 'group' => 'none', 'junk' => 'x']);
    assertSame('/transactions?q=lunch&type=expense&account%5B%5D=3&account%5B%5D=1&currency%5B%5D=USD&group=none', $f->url());
    assertSame('/transactions?q=lunch&type=expense&account%5B%5D=1&currency%5B%5D=USD&group=none', $f->urlWithout('account', 3));
    assertSame('account%5B%5D=3&account%5B%5D=1&currency%5B%5D=USD&q=lunch&type=expense', $f->canonical(), 'sorted, no grouping');
    assertSame(true, $f->isActive());
    assertSame(false, TransactionFilters::fromQuery(['group' => 'none'])->isActive(), 'grouping alone is not a filter');
    assertTrue(TransactionFilters::fromQuery(['q' => str_repeat('a', 300)])->q === str_repeat('a', 100), 'search capped');
});
