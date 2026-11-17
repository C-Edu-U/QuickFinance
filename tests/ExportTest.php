<?php

declare(strict_types=1);

use Tests\Support\HttpClient;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

/** @return list<list<string>> rows of a CSV body, BOM and header included */
function csvRows(string $body): array
{
    $stream = fopen('php://temp', 'r+');
    fwrite($stream, $body);
    rewind($stream);
    $rows = [];
    while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
        $rows[] = $row;
    }
    return $rows;
}

test('export: movements as CSV, readable by a spreadsheet and by the importer', function () {
    [$uid, $a, $c] = ledgerUser('Export Csv');
    saveOk($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '15.5', 'category_id' => categoryId($uid, 'expense', 'Groceries'),
        'occurred_on' => '2026-03-02', 'description' => '=HYPERLINK("x")', 'merchant' => 'Shop, "Central"', 'tags' => 'food, weekly', 'note' => "two\nlines"]);
    saveOk($uid, ['type' => 'income', 'account_id' => $a['usd'], 'amount' => '4.8', 'category_id' => categoryId($uid, 'income', 'Salary'),
        'occurred_on' => '2026-03-03', 'adjustment' => 'cashback', 'exclude_from_stats' => true]);
    saveOk($uid, ['type' => 'conversion', 'from_account_id' => $a['usd'], 'to_account_id' => $a['cop'], 'amount' => '100',
        'to_amount' => '400000', 'fee' => '1.25', 'occurred_on' => '2026-03-04']);

    $res = $c->get('/export/movements.csv');
    assertSame(200, $res->status);
    assertContains('text/csv', (string) $res->header('content-type'));
    assertSame('attachment; filename="quickfinance-movements-' . \App\Support\Format::today() . '.csv"', $res->header('content-disposition'));
    assertSame('no-store', $res->header('cache-control'));
    assertTrue(str_starts_with($res->body, "\xEF\xBB\xBF"), 'starts with a BOM so Excel reads UTF-8');

    $rows = csvRows(substr($res->body, 3));
    assertSame(['Date', 'Type', 'Account', 'Amount', 'Currency', 'To account', 'To amount', 'To currency', 'Fee', 'Category',
        'Description', 'Merchant', 'Tags', 'Note', 'Adjustment', 'Excluded from statistics', 'Value in USD'], $rows[0]);
    assertSame(4, count($rows), 'header and three movements');
    assertSame(['2026-03-04', 'conversion', 'Revolut', '-100.00', 'USD', 'Bancolombia', '400000', 'COP', '1.25', '', '', '', '', '', '', ''],
        array_slice($rows[1], 0, 16), 'newest first; amounts signed, in the account currency');
    assertSame(['2026-03-03', 'income', 'Revolut', '4.80', 'USD'], array_slice($rows[2], 0, 5));
    assertSame(['cashback', 'yes', '4.80'], array_slice($rows[2], 14, 3));
    assertSame("'=HYPERLINK(\"x\")", $rows[3][10], 'a formula-like text is kept as text');
    assertSame('Shop, "Central"', $rows[3][11]);
    assertSame('food, weekly', $rows[3][12]);
    assertSame("two\nlines", $rows[3][13]);
    assertSame('-15.50', $rows[3][3]);
    assertSame('-15.50', $rows[3][16], 'a USD movement is its own value');

    // The Transactions filters apply.
    $only = csvRows(substr($c->get('/export/movements.csv?type=expense')->body, 3));
    assertSame(2, count($only));
    assertSame('expense', $only[1][1]);
    assertContains('/export/movements.csv?type=expense', $c->get('/transactions?type=expense')->body, 'the page offers its own filters');

    [, , $other] = ledgerUser('Export Other');
    assertSame(1, count(csvRows(substr($other->get('/export/movements.csv')->body, 3))), 'another user exports only a header');
    assertNotContains('/export/movements.csv', $other->get('/transactions')->body, 'nothing to export, no button');
    assertSame(302, (new HttpClient())->get('/export/movements.csv')->status, 'signed out');
});

test('export: everything as JSON, ids kept, no secrets, nobody else', function () {
    [$uid, $a, $c] = ledgerUser('Export Json');
    saveOk($uid, ['type' => 'transfer', 'from_account_id' => $a['usd'], 'to_account_id' => $a['usd2'], 'amount' => '20',
        'occurred_on' => '2026-03-05', 'tags' => 'cash']);
    $c->postJson('/budgets', ['category_id' => categoryId($uid, 'expense', 'Groceries'), 'amount' => '300']);
    [, , $other] = ledgerUser('Export Json Other');
    $other->postJson('/movements', ['type' => 'expense', 'account_id' => 0, 'amount' => '1']);

    $res = $c->get('/export/account.json');
    assertSame(200, $res->status);
    assertContains('quickfinance-export-', (string) $res->header('content-disposition'));
    $data = $res->json();
    assertSame('quickfinance-export', $data['format']);
    assertSame(1, $data['version']);
    assertSame('USD', $data['profile']['base_currency']);
    assertSame(false, isset($data['profile']['password_hash']), 'no password hash');
    assertNotContains('password_hash', $res->body);
    assertNotContains('user_id', $res->body, 'rows carry no user ids');

    assertSame(['Bancolombia', 'Revolut', 'Cash USD', 'Binance', 'Ledger', 'Wise'], array_column($data['accounts'], 'name'));
    assertSame(1, count($data['movements']));
    $move = $data['movements'][0];
    assertSame(['transfer', '2026-03-05', ['cash']], [$move['type'], $move['occurred_on'], $move['tags']]);
    assertSame(['-20.00000000', '20.00000000'], array_column($move['entries'], 'amount'), 'exact amounts');
    assertSame([(string) $a['usd'], (string) $a['usd2']], array_map('strval', array_column($move['entries'], 'account_id')));
    assertSame('300.00000000', $data['budgets'][0]['amount']);
    assertTrue(count($data['categories']) > 40 && count($data['currencies']) >= 1, 'categories and currencies');
    foreach (['cards', 'reconciliations', 'saved_views', 'rate_overrides'] as $section) {
        assertSame([], $data[$section], $section);
    }
    assertSame([], $other->get('/export/account.json')->json()['movements'], 'another user sees none of it');
});

test('export: the Data tab offers both downloads', function () {
    [, , $c] = ledgerUser('Export Tab');
    $body = $c->get('/settings?tab=data')->body;
    assertContains('id="tab-data" role="tabpanel" data-panel="data">', $body, 'the tab opens from the URL');
    assertContains('href="/export/movements.csv" download', $body);
    assertContains('href="/export/account.json" download', $body);
});
