<?php

declare(strict_types=1);

use App\Services\Ledger;
use App\Services\Period;
use Tests\Support\Fixtures;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

/** [from, to] of a period, for short assertions. */
function span(Period $p): string
{
    return $p->from . '..' . $p->to;
}

test('periods: week, month, quarter and year around a day', function () {
    // Wednesday 11 Nov 2026.
    assertSame('2026-11-09..2026-11-15', span(Period::containing('week', '2026-11-11', 1)), 'weeks from Monday');
    assertSame('2026-11-08..2026-11-14', span(Period::containing('week', '2026-11-11', 0)), 'weeks from Sunday');
    assertSame('2026-11-15..2026-11-21', span(Period::containing('week', '2026-11-15', 0)), 'a Sunday starts its own week');
    assertSame('2026-11-09..2026-11-15', span(Period::containing('week', '2026-11-15', 1)), 'a Sunday ends a Monday week');
    assertSame('2026-11-01..2026-11-30', span(Period::containing('month', '2026-11-11', 1)));
    assertSame('2026-10-01..2026-12-31', span(Period::containing('quarter', '2026-11-11', 1)));
    assertSame('2026-01-01..2026-03-31', span(Period::containing('quarter', '2026-03-31', 1)));
    assertSame('2026-01-01..2026-12-31', span(Period::containing('year', '2026-11-11', 1)));
    assertSame('2024-02-01..2024-02-29', span(Period::containing('month', '2024-02-10', 1)), 'leap year');
});

test('periods: previous, next, trail and the query string', function () {
    $nov = Period::containing('month', '2026-11-11', 1);
    assertSame('2026-10-01..2026-10-31', span($nov->previous()));
    assertSame(null, $nov->next('2026-11-15'), 'nothing after the current period');
    assertSame('2026-11-01..2026-11-30', span($nov->previous()->next('2026-11-15')));
    assertSame(['2026-06-01', '2026-07-01', '2026-08-01', '2026-09-01', '2026-10-01', '2026-11-01'],
        array_map(static fn (Period $p) => $p->from, $nov->trail(6)), 'six months, oldest first');
    assertSame('2025-10-01..2025-12-31', span(Period::containing('quarter', '2026-02-01', 1)->previous()), 'across a year');
    assertSame('?period=month&date=2026-11-01', $nov->query());
    assertSame(15, $nov->daysLeft('2026-11-15'));
    assertSame(null, $nov->previous()->daysLeft('2026-11-15'));
    assertSame('2026-11-09..2026-11-15', span($nov->as('week', '2026-11-15')), 'switching kind keeps today in view');
});

test('periods: read from the URL; unknown or future values fall back', function () {
    $today = '2026-11-15';
    assertSame('2026-11-01..2026-11-30', span(Period::fromQuery([], $today, 1)), 'this month by default');
    assertSame('2001-01-01..2001-12-31', span(Period::fromQuery(['period' => 'year', 'date' => '2001-05-05'], $today, 1)));
    assertSame('2026-11-01..2026-11-30', span(Period::fromQuery(['period' => 'decade', 'date' => '2026-11-02'], $today, 1)));
    assertSame('2026-11-01..2026-11-30', span(Period::fromQuery(['period' => 'month', 'date' => '2031-01-01'], $today, 1)), 'not the future');
    assertSame('2026-11-01..2026-11-30', span(Period::fromQuery(['period' => 'month', 'date' => '2026-02-30'], $today, 1)), 'not a real date');
    assertSame('2026-11-01..2026-11-30', span(Period::fromQuery(['date' => ['x']], $today, 1)));
});

test('overview: net worth and its change, money in and out, savings rate', function () {
    clearTestRates();
    try {
        // 4,000,000 COP + 1,000 USD since 1 Jan 2001; COP at 4,000 on 31 Jan and 5,000 on 28 Feb.
        [$uid, $c, $cop, $usd] = fxUser('Overview Totals');
        $ledger = new Ledger();
        $ledger->save($uid, ['type' => 'income', 'account_id' => $usd, 'amount' => '500',
            'category_id' => categoryId($uid, 'income', 'Salary'), 'occurred_on' => '2001-02-10', 'description' => 'February pay']);
        // 1,000,000 COP at the rate of 31 Jan (4,000) = 250 USD.
        $ledger->save($uid, ['type' => 'expense', 'account_id' => $cop, 'amount' => '1000000',
            'category_id' => categoryId($uid, 'expense', 'Groceries'), 'occurred_on' => '2001-02-15', 'description' => 'Market']);

        $body = $c->get('/dashboard?period=month&date=2001-02-01')->body;
        assertContains('<h1>February 2001</h1>', $body);
        assertContains('2 movements', $body);
        // End of Feb: 1,500 USD + 3,000,000 / 5,000 = 2,100. End of Jan: 1,000 + 1,000 = 2,000.
        assertContains('id="netWorth">2,100<span class="fig-dec">.00</span> <span class="ccy-code">USD</span>', $body, 'net worth');
        assertContains('+100<span class="fig-dec">.00</span>', $body, 'change');
        assertContains('+5.0 %', $body, 'change in percent');
        assertContains('id="sumIn">500<span class="fig-dec">.00</span>', $body);
        assertContains('id="sumOut">250<span class="fig-dec">.00</span>', $body, 'COP expense at its own day');
        assertContains('id="sumNet">250<span class="fig-dec">.00</span>', $body);
        assertContains('Savings rate <span class="fig">50.0 %</span>', $body);
        assertContains('3,000,000', $body, 'COP balance at the end of the period');
        assertContains('data-currency="COP"', $body);
        assertContains('February pay', $body, 'latest movements');
        assertContains('Market', $body);
        assertContains('250.00 USD', $body, 'a foreign expense shows its base value');

        $jan = $c->get('/dashboard?period=month&date=2001-01-20')->body;
        assertContains('<h1>January 2001</h1>', $jan);
        assertContains('No movements in this period.', $jan);
        assertNotContains('February pay', $jan, 'movements of the period only');
        assertContains('No income this period', $jan);

        $year = $c->get('/dashboard?period=year&date=2001-06-01')->body;
        assertContains('<h1>2001</h1>', $year);
        assertContains('February pay', $year);
    } finally {
        clearTestRates();
    }
});

test('overview: a new user sees an empty but working page', function () {
    [, $c] = Fixtures::signedIn('Overview Empty');
    $res = $c->get('/dashboard');
    assertSame(200, $res->status);
    assertContains('No accounts counted in net worth yet.', $res->body);
    assertContains('No movements in this period.', $res->body);
    assertContains('Budgets', $res->body);
    assertTrue(str_contains($res->body, 'aria-current="true">Month<'), 'month is the default');
    assertNotContains('modules.', $res->body, 'no missing strings');
});

test("overview: only the signed-in user's money", function () {
    clearTestRates();
    try {
        [$uid, , , $usd] = fxUser('Overview Owner');
        (new Ledger())->save($uid, ['type' => 'income', 'account_id' => $usd, 'amount' => '987654',
            'category_id' => categoryId($uid, 'income', 'Salary'), 'occurred_on' => '2001-02-10', 'description' => 'Private pay']);
        [, $other] = Fixtures::signedIn('Overview Other');
        $body = $other->get('/dashboard?period=month&date=2001-02-01')->body;
        assertNotContains('Private pay', $body);
        assertNotContains('987,654', $body);
    } finally {
        clearTestRates();
    }
});
