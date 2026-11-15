<?php

declare(strict_types=1);

use App\Repositories\CardRepository;
use App\Services\Ledger;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\test;

test('detail panel: an expense with every optional field', function () {
    [$uid, $a, $c] = ledgerUser('Det Expense');
    $card = (new CardRepository())->create($uid, ['account_id' => $a['cop'], 'name' => 'Visa', 'kind' => 'debit', 'last4' => '4471']);
    [$id] = (new Ledger())->save($uid, ['type' => 'expense', 'account_id' => $a['cop'], 'amount' => '38000', 'category_id' => categoryId($uid, 'expense', 'Comida e bebida'),
        'occurred_on' => '2026-09-14', 'description' => 'Almuerzo', 'merchant' => 'Café Quindío', 'card_id' => $card, 'adjustment' => 'fee',
        'tags' => 'nomad, work', 'note' => "Line one\n<b>not bold</b>", 'exclude_from_stats' => true]);

    $res = $c->get("/transactions/{$id}/detail");
    assertSame(200, $res->status);
    $html = $res->body;
    assertNotContains('<html', $html, 'a fragment, not a page');
    foreach (['Almuerzo', '−38,000', 'Comida e bebida', 'Bancolombia', 'Visa ···4471', 'Café Quindío', '>Fee<', '14/09/2026', 'Left out', 'Line one'] as $needle) {
        assertContains($needle, $html, $needle);
    }
    assertContains('href="/transactions?tag=nomad">#nomad</a>', $html, 'tags link to the filter');
    assertContains('&lt;b&gt;not bold&lt;/b&gt;', $html, 'note escaped');
    assertNotContains('<b>not bold</b>', $html);
});

test('detail panel: a conversion shows both sides, the applied rate and the fee', function () {
    [$uid, $a, $c] = ledgerUser('Det Conversion');
    [$id] = (new Ledger())->save($uid, ['type' => 'conversion', 'from_account_id' => $a['usdt'], 'to_account_id' => $a['cop'], 'amount' => '500', 'to_amount' => '1955000', 'fee' => '2.5']);
    $html = $c->get("/transactions/{$id}/detail")->body;
    assertContains('USDT → COP', $html);
    assertContains('1 USDT = 3,910 COP', $html);
    assertContains('Binance', $html);
    assertContains('Bancolombia', $html);
    assertContains('2<span class="fig-dec">.50</span> USDT', $html);

    [$tid] = (new Ledger())->save($uid, ['type' => 'transfer', 'from_account_id' => $a['usd'], 'to_account_id' => $a['usd2'], 'amount' => '10']);
    assertNotContains('Applied rate', $c->get("/transactions/{$tid}/detail")->body, 'no rate for a transfer');
});

test("detail panel: another user's movement or a bad id is 404", function () {
    [$owner, $a] = ledgerUser('Det Owner');
    [, , $intruder] = ledgerUser('Det Intruder');
    [$id] = (new Ledger())->save($owner, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '9', 'category_id' => categoryId($owner, 'expense', 'Gasolina'), 'description' => 'Owner secret']);
    $res = $intruder->get("/transactions/{$id}/detail");
    assertSame(404, $res->status);
    assertNotContains('Owner secret', $res->body);
    assertSame(404, $intruder->get('/transactions/abc/detail')->status);
});

test('the transactions page carries the detail panel', function () {
    [$uid, $a, $c] = ledgerUser('Det Page');
    (new Ledger())->save($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '9', 'category_id' => categoryId($uid, 'expense', 'Gasolina')]);
    $body = $c->get('/transactions')->body;
    assertContains('id="txDrawer"', $body);
    assertContains('id="txDrawerEdit"', $body);
});
