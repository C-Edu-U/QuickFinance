<?php

declare(strict_types=1);

use App\Repositories\AccountRepository;
use App\Repositories\BudgetRepository;
use App\Repositories\CategoryRepository;
use App\Services\BudgetReport;
use App\Services\Period;
use App\Services\RateService;
use App\Services\RateTable;
use App\Services\Valuation;
use App\Support\Format;
use Tests\Support\Fixtures;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

/** A budget stored directly, for tests that are not about the editor. */
function makeBudget(int $uid, string $category, string $amount, array $extra = []): int
{
    return (new BudgetRepository())->create($uid, $extra + [
        'category_id' => categoryId($uid, 'expense', $category), 'amount' => $amount,
        'currency_code' => 'USD', 'rollover' => false, 'starts_on' => '2001-01-01',
    ]);
}

/** A USD account for spending, opened long ago. */
function budgetAccount(int $uid): int
{
    return (new AccountRepository())->create($uid, ['name' => 'Budget USD', 'kind' => 'bank', 'currency_code' => 'USD',
        'opening_balance' => '10000', 'opening_date' => '2001-01-01', 'last4' => null, 'include_in_net_worth' => 1]);
}

function spend(int $uid, int $account, string $category, string $amount, string $date, array $extra = []): void
{
    saveOk($uid, $extra + ['type' => 'expense', 'account_id' => $account, 'amount' => $amount,
        'category_id' => categoryId($uid, 'expense', $category), 'occurred_on' => $date]);
}

/** The report of one month, in USD (no rates needed). */
function budgetReport(int $uid, string $date): BudgetReport
{
    return (new BudgetReport($uid, new Valuation('USD', new RateTable([])), Period::containing('month', $date, 1)))->build();
}

/** @return array<string, mixed> the report row of a category */
function budgetRow(BudgetReport $r, string $name): array
{
    foreach ($r->rows as $row) {
        if ($row['name'] === $name) {
            return $row;
        }
    }
    throw new RuntimeException("no budget row {$name}");
}

test('budgets: limits follow a change of base currency; their currency stays on the list', function () {
    [$user, $c] = Fixtures::signedIn('Budget Rebase');
    $uid = (int) $user['id'];
    $rates = new RateService();
    // 0.5 EUR per USD around today, as this user's own rate (the market's never interferes).
    foreach (['-1 day', 'today', '+1 day'] as $shift) {
        $rates->setOverride($uid, 'EUR', (new DateTimeImmutable(Format::today()))->modify($shift)->format('Y-m-d'), '0.5');
    }
    $id = makeBudget($uid, 'Groceries', '300');

    assertSame(200, $c->postJson('/settings/currencies/base', ['base_currency' => 'EUR'])->status);
    $b = (new BudgetRepository())->find($uid, $id);
    assertSame(['150.00000000', 'EUR'], [$b['amount'], $b['currency_code']], 'converted at today\'s rate, rounded to cents');

    // A limit left in another currency keeps that currency on the list.
    makeBudget($uid, 'Transport', '40', ['currency_code' => 'BRL']);
    $refused = $c->postJson('/settings/currencies/remove', ['code' => 'BRL']);
    assertSame(422, $refused->status);
    assertContains('BRL', $refused->json()['error']);
    assertSame(200, $c->postJson('/settings/currencies/remove', ['code' => 'THB'])->status, 'others still go');
});

test('budgets: create, replace, edit and delete through the editor', function () {
    [$user, $c] = Fixtures::signedIn('Budget Editor');
    $uid = (int) $user['id'];
    $groceries = categoryId($uid, 'expense', 'Groceries');

    $res = $c->postJson('/budgets', ['category_id' => $groceries, 'amount' => '250.5', 'rollover' => true, 'month' => '2001-02']);
    assertSame(200, $res->status);
    assertSame('/budgets?month=2001-02', $res->json()['redirect'], 'back to the month it was set on');
    assertContains('Budget for Groceries: 250.50 USD a month', $c->get('/budgets?month=2001-02')->body, 'confirmed');
    $b = (new BudgetRepository())->findByCategory($uid, $groceries);
    assertSame(['250.50000000', 'USD', 1, '2001-02-01'], [$b['amount'], $b['currency_code'], (int) $b['rollover'], $b['starts_on']]);

    // The same category again replaces the limit; an earlier month moves the start back.
    assertSame(200, $c->postJson('/budgets', ['category_id' => $groceries, 'amount' => '300', 'month' => '2001-01'])->status);
    $b = (new BudgetRepository())->findByCategory($uid, $groceries);
    assertSame(['300.00000000', 0, '2001-01-01'], [$b['amount'], (int) $b['rollover'], $b['starts_on']]);
    assertSame(1, count((new BudgetRepository())->forUser($uid)), 'still one budget');

    assertSame(200, $c->postJson('/budgets/' . $b['id'], ['amount' => '275', 'rollover' => true, 'month' => '2001-03'])->status);
    $b = (new BudgetRepository())->find($uid, (int) $b['id']);
    assertSame(['275.00000000', 1, '2001-01-01'], [$b['amount'], (int) $b['rollover'], $b['starts_on']], 'an edit keeps the start');
    assertContains('&quot;amount&quot;:&quot;275.00&quot;', $c->get('/budgets?month=2001-03')->body, 'the editor opens with the limit');
    assertContains('No budgets yet', $c->get('/budgets?month=2000-12')->body, 'not before its first month');

    assertSame(200, $c->postJson('/budgets/' . $b['id'] . '/delete', ['month' => '2001-03'])->status);
    assertSame([], (new BudgetRepository())->forUser($uid));
    assertContains('No budgets yet', $c->get('/budgets?month=2001-03')->body);
});

test('budgets: the editor refuses bad limits and other categories', function () {
    [$user, $c] = Fixtures::signedIn('Budget Refusals');
    $uid = (int) $user['id'];
    $groceries = categoryId($uid, 'expense', 'Groceries');
    foreach (['0', '-5', 'abc', '', '12.345'] as $amount) {
        $res = $c->postJson('/budgets', ['category_id' => $groceries, 'amount' => $amount]);
        assertSame(422, $res->status, "amount {$amount}");
        assertTrue(isset($res->json()['errors']['amount']), "amount {$amount} explained");
    }
    assertSame(422, $c->postJson('/budgets', ['category_id' => categoryId($uid, 'income', 'Salary'), 'amount' => '10'])->status, 'income category');
    assertSame(422, $c->postJson('/budgets', ['category_id' => 'x', 'amount' => '10'])->status);
    $archived = categoryId($uid, 'expense', 'Transport');
    (new CategoryRepository())->archive($uid, $archived);
    assertSame(422, $c->postJson('/budgets', ['category_id' => $archived, 'amount' => '10'])->status, 'archived category');

    // Another user's category and budget do not exist here.
    [$other] = Fixtures::signedIn('Budget Other');
    $oid = (int) $other['id'];
    $theirs = makeBudget($oid, 'Groceries', '99');
    assertSame(422, $c->postJson('/budgets', ['category_id' => categoryId($oid, 'expense', 'Health'), 'amount' => '10'])->status);
    assertSame(404, $c->postJson('/budgets/' . $theirs, ['amount' => '1'])->status);
    assertSame(404, $c->postJson('/budgets/' . $theirs . '/delete', [])->status);
    assertSame('99.00000000', (new BudgetRepository())->find($oid, $theirs)['amount'], 'untouched');
    assertSame([], (new BudgetRepository())->forUser($uid), 'nothing saved here');
    assertNotContains('data-budget="', $c->get('/budgets?month=2001-01')->body, 'their budget is not shown');
});

test('budgets: a past month, with rollover of what was left', function () {
    [$user, $c] = Fixtures::signedIn('Budget Rollover');
    $uid = (int) $user['id'];
    $acc = budgetAccount($uid);
    makeBudget($uid, 'Groceries', '100', ['rollover' => true]);   // from January 2001
    makeBudget($uid, 'Transport', '50');                           // no rollover
    spend($uid, $acc, 'Groceries', '60', '2001-01-10');
    spend($uid, $acc, 'Groceries', '150', '2001-02-10');
    spend($uid, $acc, 'Groceries', '20', '2001-03-10');
    spend($uid, $acc, 'Transport', '10', '2001-02-11');
    spend($uid, $acc, 'Transport', '45', '2001-03-11');
    spend($uid, $acc, 'Fees', '3', '2001-03-12', ['adjustment' => 'fee']);
    spend($uid, $acc, 'Gifts', '500', '2001-03-13', ['exclude_from_stats' => true]);

    // January leaves 40; February spends 150 of 140 (over: nothing carries); March leaves 80.
    $feb = budgetRow(budgetReport($uid, '2001-02-01'), 'Groceries');
    assertSame([40.0, 140.0, 150.0, 'over'], [$feb['carried'], $feb['available'], $feb['spent'], $feb['status']]);
    $mar = budgetReport($uid, '2001-03-01');
    $g = budgetRow($mar, 'Groceries');
    assertSame([0.0, 100.0, 80.0], [$g['carried'], $g['available'], $g['left']]);
    assertSame(['near', 90.0], [budgetRow($mar, 'Transport')['status'], budgetRow($mar, 'Transport')['percent']], '45 of 50 is near');
    assertSame(180.0, budgetRow(budgetReport($uid, '2001-04-01'), 'Groceries')['available'], '100 + 80 carried');
    assertSame([150.0, 65.0, 65.0], [$mar->available, $mar->spent, $mar->projected], 'a closed month projects what it spent');
    // Fees count in their own category; movements left out of statistics do not count.
    assertSame(['Fees'], array_column($mar->unbudgeted, 'name'));
    assertSame(2, $mar->historyMonths, 'January and February so far');
    assertSame(105.0, $g['average'], 'average of 60 and 150');

    $body = $c->get('/budgets?month=2001-03')->body;
    assertContains('<div class="sub">March 2001</div>', $body);
    assertContains('id="availFig">85<span class="fig-dec">.00</span> <span class="ccy-code">USD</span>', $body, '150 budgeted − 65 spent');
    assertContains('The month is over: final figures', $body);
    assertContains('Average of 2 months', $body);
    assertContains('data-budget-set="' . categoryId($uid, 'expense', 'Fees') . '"', $body, 'a limit can be set from the list');
    assertContains('carries over', $body);
    assertContains('href="/budgets?month=2001-04"', $body, 'next month');
    assertContains('incl. 40<span class="fig-dec">.00</span> carried', $c->get('/budgets?month=2001-02')->body);
});

test('budgets: this month projects from what the category usually spends after today', function () {
    [$user] = Fixtures::signedIn('Budget Projection');
    $uid = (int) $user['id'];
    $acc = budgetAccount($uid);
    $today = new DateTimeImmutable(Format::today());
    $day = (int) $today->format('d');
    $days = (int) $today->format('t');
    $thisMonth = $today->format('Y-m-');
    $lastMonth = $today->modify('first day of last month')->format('Y-m-');
    // Last month: rent once on the 1st; groceries on the 1st and the 28th.
    spend($uid, $acc, 'Housing', '500', $lastMonth . '01');
    spend($uid, $acc, 'Groceries', '100', $lastMonth . '01');
    spend($uid, $acc, 'Groceries', '100', $lastMonth . '28');
    // This month so far.
    spend($uid, $acc, 'Housing', '500', $thisMonth . '01');
    spend($uid, $acc, 'Groceries', '100', $thisMonth . '01');
    spend($uid, $acc, 'Transport', '30', $thisMonth . '01');
    foreach (['Housing' => '600', 'Groceries' => '150', 'Transport' => '40'] as $name => $limit) {
        makeBudget($uid, $name, $limit, ['starts_on' => $lastMonth . '01']);
    }

    $r = budgetReport($uid, $today->format('Y-m-d'));
    assertSame(true, $r->current);
    assertSame(500.0, budgetRow($r, 'Housing')['projected'], 'rent is paid once: no more expected');
    assertSame($day < 28 ? 200.0 : 100.0, budgetRow($r, 'Groceries')['projected'], 'the usual late-month shop is still to come');
    assertSame($day < 28, budgetRow($r, 'Groceries')['projected_over'], 'over 150 once it comes');
    assertSame(round(30 / $day * $days, 6), round(budgetRow($r, 'Transport')['projected'], 6), 'no history: the current pace');
    assertSame(round($day / $days * 100, 6), round($r->pace(), 6));
});

test('overview: the budgets of the month the period ends in, closest to the limit first', function () {
    [$user, $c] = Fixtures::signedIn('Budget Overview');
    $uid = (int) $user['id'];
    $acc = budgetAccount($uid);
    makeBudget($uid, 'Groceries', '100');
    makeBudget($uid, 'Transport', '50');
    spend($uid, $acc, 'Groceries', '40', '2001-02-10');
    spend($uid, $acc, 'Transport', '60', '2001-02-11');

    $body = $c->get('/dashboard?period=month&date=2001-02-01')->body;
    assertContains('February 2001 · 1 of 2 over their limit', $body);
    preg_match_all('/class="bud-row" data-budget="(\d+)"/', $body, $m);
    assertSame([categoryId($uid, 'expense', 'Transport'), categoryId($uid, 'expense', 'Groceries')], array_map('intval', $m[1]), 'over the limit first');
    assertContains('href="/budgets?month=2001-02"', $body);

    $year = $c->get('/dashboard?period=year&date=2001-01-01')->body;
    assertContains('December 2001 · 2 budgets, all within their limit', $year, 'a year shows its last month');
    assertContains('No budgets yet', $c->get('/dashboard?period=month&date=2000-12-01')->body, 'before the budgets start');
});
