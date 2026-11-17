<?php

declare(strict_types=1);

use App\Repositories\ImportRepository;
use App\Services\ImportFile;
use App\Services\ImportMapping;
use App\Services\ImportPlan;
use Tests\Support\HttpClient;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

/** Uploads a CSV and returns the new import's id. */
function uploadCsv(HttpClient $c, string $csv, string $name = 'sheet.csv'): int
{
    $res = $c->upload('/import', 'file', $name, $csv);
    assertSame(200, $res->status, 'upload: ' . $res->body);
    preg_match('#/import/(\d+)$#', $res->json()['redirect'], $m);
    return (int) $m[1];
}

/** Starts an import and calls run until it finishes; returns the last state. */
function runImport(HttpClient $c, int $id): array
{
    $res = $c->postJson("/import/{$id}/start", [], "/import/{$id}");
    assertSame(200, $res->status, 'start: ' . $res->body);
    $state = $res->json();
    for ($i = 0; $state['status'] === 'running' && $i < 50; $i++) {
        $state = $c->postJson("/import/{$id}/run", [], "/import/{$id}")->json();
    }
    return $state;
}

/** @return array<string, mixed> */
function importRow(int $uid, int $id): ?array
{
    return (new ImportRepository())->find($uid, $id);
}

test('import file: separators, encodings, quotes and limits', function () {
    [$rows] = ImportFile::parse("\xEF\xBB\xBFFecha;Concepto;Importe\r\n01/03/2025;\"Pan; leche\";-12,50\r\n\r\n02/03/2025;Caf\xC3\xA9;-3,00;;\r\n");
    assertSame([['Fecha', 'Concepto', 'Importe'], ['01/03/2025', 'Pan; leche', '-12,50'], ['02/03/2025', 'Café', '-3,00']], $rows,
        'semicolons, BOM dropped, blank rows and trailing empty cells removed');

    [$rows] = ImportFile::parse("Date\tNote\n2025-03-01\t\"two\nlines\"\n");
    assertSame([['Date', 'Note'], ['2025-03-01', "two\nlines"]], $rows, 'tabs, a line break inside quotes');

    [$rows] = ImportFile::parse("Date,Description\n2025-03-01,Caf\xE9 cr\xE8me\n");
    assertSame('Café crème', $rows[1][1], 'Windows-1252 (older Excel) becomes UTF-8');

    assertSame([null, 'This does not look like a CSV file with columns.'], ImportFile::parse("just one column\nof text\n"));
    assertSame([null, 'This does not look like a CSV file with columns.'], ImportFile::parse("\x89PNG\r\n\x1A\n\0\0\0"));
    assertSame('The file has more than 40 columns. Is it a CSV file?', ImportFile::parse(implode(',', range(1, 41)) . "\n")[1]);
});

test('import mapping: headers in English, Spanish and Portuguese, or guessed from the values', function () {
    $s = ImportMapping::guess([['Fecha', 'Descripción', 'Categoría', 'Monto', 'Cuenta', 'Notas', 'Whatever'], ['01/03/2025', 'Pan', 'Comida', '-12,5', 'BCP', '', 'x']]);
    assertSame(['date', 'description', 'category', 'amount', 'account', 'note', ''], $s['columns']);
    assertSame(true, $s['header']);

    $s = ImportMapping::guess([['Data', 'Descrição', 'Saída', 'Entrada', 'Moeda'], ['2025-03-01', 'Pão', '5', '', 'BRL']]);
    assertSame(['date', 'description', 'out', 'in', 'currency'], $s['columns']);

    // The app's own export: every column recognised, the converted value left out.
    $export = App\Services\MovementExport::headers('USD');
    $s = ImportMapping::guess([$export, array_fill(0, count($export), '')]);
    assertSame([...array_slice(App\Services\MovementExport::COLUMNS, 0, 16), ''], $s['columns']);

    $s = ImportMapping::guess([['2025-03-01', 'Groceries at the market', '-45.10'], ['2025-03-02', 'Bus', '-2.00']]);
    assertSame(false, $s['header'], 'no names in the first row');
    assertSame(['date', 'description', 'amount'], $s['columns']);
});

test('import plan: amounts and dates as sheets write them', function () {
    [$uid] = ledgerUser('Import Parse');
    $plan = new ImportPlan($uid, [['Date', 'Amount'], ['2025-03-01', '1']], ImportMapping::guess([['Date', 'Amount'], ['2025-03-01', '1']]));
    foreach (['$1,234.50' => '1234.50', '-1,234.50' => '-1234.50', '(12.00)' => '-12.00', '12-' => '-12', '+7' => '7', 'USD 0.005' => '0.005',
              ' 1 234.5 ' => '1234.5', "'-3" => '-3', 'abc' => null, '' => null] as $text => $expected) {
        assertSame($expected, $plan->number((string) $text), "number {$text}");
    }
    $comma = new ImportPlan($uid, [['Date', 'Amount'], ['01/03/2025', '1.234,50'], ['02/03/2025', '-3,5']], ImportMapping::guess([['Date', 'Amount'], ['x', '1']]));
    assertSame(',', $comma->decimal, 'a decimal comma is recognised');
    assertSame('-1234.50', $comma->number('-1.234,50 €'));

    assertSame('2025-03-31', ImportPlan::parseDate('31/03/2025', 'dmy'));
    assertSame('2025-03-31', ImportPlan::parseDate('03/31/25', 'mdy'));
    assertSame('2025-03-01', ImportPlan::parseDate('2025-03-01T10:20:00Z', 'ymd'));
    assertSame('2025-03-01', ImportPlan::parseDate('1.3.2025 08:00', 'dmy'));
    assertSame(null, ImportPlan::parseDate('31/03/2025', 'mdy'));
    assertSame(null, ImportPlan::parseDate('2025-02-30', 'ymd'));

    $rows = [['Date', 'Amount'], ['01/02/2025', '1'], ['03/04/2025', '1']];
    $ambiguous = new ImportPlan($uid, $rows, ImportMapping::guess($rows));
    assertSame(['dmy', true], [$ambiguous->dateFormat, $ambiguous->dateAmbiguous], 'both orders fit: day first, and the user is told');
    $rows[] = ['04/13/2025', '1'];
    $us = new ImportPlan($uid, $rows, ImportMapping::guess($rows));
    assertSame(['mdy', false], [$us->dateFormat, $us->dateAmbiguous], 'a 13th month means month first');
});

test('import plan: every row ready, left out or with a reason; duplicates counted', function () {
    [$uid, $a] = ledgerUser('Import Plan');
    saveOk($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '12.5', 'category_id' => categoryId($uid, 'expense', 'Groceries'),
        'occurred_on' => '2025-03-01', 'description' => 'Market']);
    $rows = [
        ['Date', 'Description', 'Amount', 'Category', 'Account', 'Currency', 'To account', 'To amount'],
        ['01/03/2025', 'Market', '-12.50', 'groceries', 'Revolut', 'USD', '', ''],    // already in the ledger
        ['01/03/2025', 'Market', '-12.50', 'Groceries', 'revolut', '', '', ''],      // a second, equal one is new
        ['02/03/2025', 'Salary', '1500', 'Salary', 'Revolut', '', '', ''],
        ['03/03/2025', 'Pizza', '-20', 'Takeaway', 'Revolut', '', '', ''],           // a category to create
        ['04/03/2025', 'To cash', '-100', '', 'Revolut', '', 'Cash USD', ''],          // a transfer
        ['05/03/2025', 'Dollars', '-200', '', 'Revolut', '', 'Bancolombia', '800000'], // a conversion
        ['06/03/2025', 'Old bank', '-5', 'Groceries', 'Old Bank', '', '', ''],          // unknown account
        ['07/03/2025', 'Wrong', '-5', 'Groceries', 'Revolut', 'EUR', '', ''],
        ['32/03/2025', 'Bad day', '-5', 'Groceries', 'Revolut', '', '', ''],
        ['08/03/2025', 'Bad', 'twelve', 'Groceries', 'Revolut', '', '', ''],
        ['09/03/2025', 'Cents', '-1.555', 'Groceries', 'Revolut', '', '', ''],
        ['10/03/2025', 'Nothing', '0', 'Groceries', 'Revolut', '', '', ''],
        ['11/03/2025', 'No category', '-3', '', 'Revolut', '', '', ''],
        ['12/03/2025', 'Rate', '-300', '', 'Revolut', '', 'Bancolombia', ''],
    ];
    $settings = ImportMapping::guess($rows);
    $plan = new ImportPlan($uid, $rows, $settings);
    $results = $plan->build();
    $by = static fn (array $r) => [$r['status'], $r['message']];
    assertSame([
        ['duplicate', 'Already in your ledger.'],
        ['ready', ''],
        ['ready', ''],
        ['ready', ''],
        ['ready', ''],
        ['ready', ''],
        ['error', 'Account “Old Bank” is not matched to one of yours.'],
        ['error', 'In EUR, but Revolut is in USD.'],
        ['error', '“32/03/2025” is not a date in the chosen format.'],
        ['error', '“twelve” is not an amount.'],
        ['error', '1.555 has more decimals than USD allows (2).'],
        ['error', 'The amount is zero.'],
        ['error', 'No category: choose one for Expense rows without a category.'],
        ['error', 'A conversion needs the amount received.'],
    ], array_map($by, $results));

    assertSame(['type' => 'transfer', 'from_account_id' => $a['usd'], 'to_account_id' => $a['usd2'], 'amount' => '100', 'to_amount' => '100'],
        array_intersect_key($results[4]['input'], array_flip(['type', 'from_account_id', 'to_account_id', 'amount', 'to_amount'])));
    assertSame('conversion', $results[5]['input']['type']);
    assertSame(['type' => 'income', 'amount' => '1500', 'category_id' => categoryId($uid, 'income', 'Salary')],
        array_intersect_key($results[2]['input'], array_flip(['type', 'amount', 'category_id'])));

    $names = $plan->names($results);
    assertSame(['revolut' => $a['usd'], 'bancolombia' => $a['cop'], 'cash usd' => $a['usd2'], 'old bank' => 0],
        array_column($names['accounts'], 'value', 'key'), 'matched by name, ignoring case; most rows first');
    assertSame(['expense|groceries' => categoryId($uid, 'expense', 'Groceries'), 'expense|' => 0, 'expense|takeaway' => 'new', 'income|salary' => categoryId($uid, 'income', 'Salary')],
        array_column($names['categories'], 'value', 'key'));

    // The user's answers: the old bank's rows left out, empty categories as "Other expenses"... or here, Fees.
    $settings['accounts'] = ['old bank' => -1];
    $settings['categories'] = ['expense|' => categoryId($uid, 'expense', 'Fees')];
    $results = (new ImportPlan($uid, $rows, $settings))->build();
    assertSame(['skip', 'Left out, as chosen.'], [$results[6]['status'], $results[6]['message']]);
    assertSame('ready', $results[12]['status']);
});

test('import: a Google Sheet from upload to ledger, then undone', function () {
    [$uid, $a, $c] = ledgerUser('Import Flow');
    $csv = "Fecha,Descripción,Categoría,Monto,Cuenta,Etiquetas\n"
        . "01/03/2025,Supermercado,Groceries,\"-45,10\",Revolut,\"food, weekly\"\n"
        . "02/03/2025,Sueldo,Salary,\"1.500,00\",Revolut,\n"
        . "03/03/2025,Pizza,Delivery,\"-18,00\",Cash USD,\n"
        . "04/03/2025,Ignorar,Groceries,\"-1,00\",Banco Viejo,\n";
    $id = uploadCsv($c, $csv, 'Finanzas 2025.csv');

    $page = $c->get("/import/{$id}");
    assertSame(200, $page->status);
    assertContains('Finanzas 2025.csv', $page->body);
    assertContains('Automatic (found: Comma (1.234,56))', $page->body, 'decimal comma found');
    assertContains('Create “Delivery”', $page->body);
    assertContains('data-account-key="banco viejo" aria-label="Banco Viejo" aria-invalid="true"', $page->body, 'an unmatched account is marked');
    assertContains('Account “Banco Viejo” is not matched to one of yours.', $page->body);
    assertContains('Import 3 movements', $page->body);

    // Leave the old bank out; Delivery is created.
    $res = $c->postJson("/import/{$id}/settings", ['step' => 'names', 'accounts' => ['banco viejo' => '-1'], 'categories' => ['expense|delivery' => 'new']], "/import/{$id}");
    assertSame(200, $res->status, $res->body);
    assertContains('Import 3 movements', $c->get("/import/{$id}")->body);

    $state = runImport($c, $id);
    assertSame(['status' => 'done', 'imported' => 3, 'skipped' => 1, 'failed' => 0], array_intersect_key($state, array_flip(['status', 'imported', 'skipped', 'failed'])));
    assertSame('1954.90000000', balance($uid, $a['usd']), '500 − 45.10 + 1500');
    assertSame('-18.00000000', balance($uid, $a['usd2']));
    $delivery = categoryId($uid, 'expense', 'Delivery');
    assertSame('Imported', (new App\Repositories\CategoryRepository())->find($uid, $delivery)['group_name']);
    assertSame(null, importRow($uid, $id)['data'], 'the file’s cells are dropped once imported');

    $list = $c->get("/transactions?import={$id}")->body;
    assertContains('Import #' . $id, $list, 'a chip for the filter');
    assertContains('Supermercado', $list);
    assertContains('#food', $list);
    $done = $c->get("/import/{$id}")->body;
    assertContains('3 movements imported from Finanzas 2025.csv.', $done);
    assertContains('Undo this import', $done);

    // The same file again: everything is already there.
    $again = uploadCsv($c, $csv);
    $c->postJson("/import/{$again}/settings", ['step' => 'names', 'accounts' => ['banco viejo' => '-1']], "/import/{$again}");
    assertContains('Nothing to import yet', $c->get("/import/{$again}")->body);
    assertSame(422, $c->postJson("/import/{$again}/start", [], "/import/{$again}")->status);
    $c->postJson("/import/{$again}/delete", [], "/import/{$again}");
    assertSame(null, importRow($uid, $again), 'a draft can be discarded');

    // Undo: the movements go, the import stays on record.
    $res = $c->postJson("/import/{$id}/undo", [], "/import/{$id}");
    assertSame(200, $res->status);
    assertSame('500.00000000', balance($uid, $a['usd']));
    assertSame('undone', importRow($uid, $id)['status']);
    assertContains('Its movements were deleted on', $c->get("/import/{$id}")->body);
    assertSame(409, $c->postJson("/import/{$id}/undo", [], "/import/{$id}")->status, 'only once');
    assertContains('Finanzas 2025.csv', $c->get('/import')->body, 'listed among earlier imports');
});

test('import: the app’s own export reads back into another ledger the same', function () {
    [$uid, $a, $c] = ledgerUser('Import Source');
    saveOk($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '15.5', 'category_id' => categoryId($uid, 'expense', 'Groceries'),
        'occurred_on' => '2026-03-02', 'description' => '=cmd', 'merchant' => 'Shop, "Central"', 'tags' => 'food, weekly', 'note' => "two\nlines"]);
    saveOk($uid, ['type' => 'income', 'account_id' => $a['usd'], 'amount' => '4.8', 'category_id' => categoryId($uid, 'income', 'Salary'),
        'occurred_on' => '2026-03-03', 'adjustment' => 'cashback', 'exclude_from_stats' => true]);
    saveOk($uid, ['type' => 'conversion', 'from_account_id' => $a['usd'], 'to_account_id' => $a['cop'], 'amount' => '100',
        'to_amount' => '400000', 'fee' => '1.25', 'occurred_on' => '2026-03-04']);
    saveOk($uid, ['type' => 'trade', 'from_account_id' => $a['usdt'], 'to_account_id' => $a['btc'], 'amount' => '500',
        'to_amount' => '0.00512345', 'occurred_on' => '2026-03-05']);
    saveOk($uid, ['type' => 'expense', 'account_id' => $a['eur'], 'amount' => '2', 'occurred_on' => '2026-03-06', 'adjustment' => 'rounding']);
    $export = $c->get('/export/movements.csv')->body;

    [$uid2, $b, $c2] = ledgerUser('Import Target');
    $id = uploadCsv($c2, $export, 'quickfinance-movements.csv');
    $page = $c2->get("/import/{$id}")->body;
    assertContains('Import 5 movements', $page);
    assertNotContains('To fix</span>', $page, 'no row to fix');
    assertSame('done', runImport($c2, $id)['status']);

    foreach (['usd', 'usd2', 'cop', 'usdt', 'btc', 'eur'] as $k) {
        assertSame(balance($uid, $a[$k]), balance($uid2, $b[$k]), "balance of {$k}");
    }
    assertSame($export, $c2->get('/export/movements.csv')->body, 'exported again, the same file');
    assertSame('rounding', (new App\Repositories\OperationRepository())->search($uid2, App\Services\TransactionFilters::fromQuery(['type' => 'expense']), '2026-12-31', 5, 0)[0]['adjustment']);
});

test('import: one user’s import is invisible to another; uploads are checked', function () {
    [$uid, , $c] = ledgerUser('Import Owner');
    $id = uploadCsv($c, "Date,Amount,Account,Category\n2025-03-01,-5,Revolut,Groceries\n");
    [, , $other] = ledgerUser('Import Intruder');
    assertSame(302, $other->get("/import/{$id}")->status, 'another user is sent back to their own imports');
    assertSame(404, $other->postJson("/import/{$id}/settings", ['header' => false], '/import')->status);
    assertSame(409, $other->postJson("/import/{$id}/start", [], '/import')->status);
    assertSame(404, $other->postJson("/import/{$id}/run", [], '/import')->status);
    $other->postJson("/import/{$id}/delete", [], '/import');
    assertSame('draft', importRow($uid, $id)['status'], 'still there');
    assertSame(302, (new HttpClient())->get("/import/{$id}")->status, 'signed out');

    $bad = $c->upload('/import', 'file', 'photo.png', "\x89PNG\r\n\x1A\n\0\0");
    assertSame(422, $bad->status);
    assertSame('This does not look like a CSV file with columns.', $bad->json()['errors']['file']);
    assertSame(422, $c->postJson('/import', [], '/import')->status, 'no file');
    assertSame(422, $c->postJson("/import/{$id}/settings", ['columns' => ['', '', 'account']], "/import/{$id}")->status, 'a date column is required');

    // Two tabs: a batch is claimed once.
    $repo = new ImportRepository();
    $c->postJson("/import/{$id}/settings", ['columns' => ['date', 'amount', 'account', 'category']], "/import/{$id}");
    $c->postJson("/import/{$id}/start", [], "/import/{$id}");
    assertSame(true, $repo->claim($uid, $id, 0, 1));
    assertSame(false, $repo->claim($uid, $id, 0, 1), 'the second claim of the same rows fails');
});

test('import: entry points on Transactions and in Preferences', function () {
    [, , $c] = ledgerUser('Import Links');
    assertContains('href="/import"', $c->get('/transactions')->body);
    $data = $c->get('/settings?tab=data')->body;
    assertContains('id="importSheet"', $data);
    assertContains('Nothing imported yet.', $data);
    $upload = $c->get('/import')->body;
    assertContains('id="uploadForm"', $upload);
    assertContains('CSV, up to 5 MB and 20,000 rows', $upload);
});
