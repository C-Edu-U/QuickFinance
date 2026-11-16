<?php

declare(strict_types=1);

use App\Repositories\BudgetRepository;
use App\Services\RateService;
use App\Support\Format;
use Tests\Support\Fixtures;

use function Tests\Support\assertContains;
use function Tests\Support\assertSame;
use function Tests\Support\test;

/** A budget stored directly, for tests that are not about the editor. */
function makeBudget(int $uid, string $category, string $amount, array $extra = []): int
{
    return (new BudgetRepository())->create($uid, $extra + [
        'category_id' => categoryId($uid, 'expense', $category), 'amount' => $amount,
        'currency_code' => 'USD', 'rollover' => false, 'starts_on' => '2001-01-01',
    ]);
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
