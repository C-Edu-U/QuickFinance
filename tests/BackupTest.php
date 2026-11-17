<?php

declare(strict_types=1);

use App\Services\DatabaseBackup;
use Tests\Support\Fixtures;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

test('backup: an administrator downloads the whole database as gzipped SQL', function () {
    [, $admin] = Fixtures::signedIn('Backup Admin', 'admin');
    [$uid, $a] = ledgerUser('Backup Someone');
    saveOk($uid, ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '7.25', 'category_id' => categoryId($uid, 'expense', 'Groceries'),
        'note' => "O'Brien's \"market\"\nsecond line"]);

    $res = $admin->get('/admin/backup');
    assertSame(200, $res->status);
    assertSame('application/gzip', $res->header('content-type'));
    assertTrue((bool) preg_match('/^attachment; filename="quickfinance-backup-\d{4}-\d{2}-\d{2}-\d{6}\.sql\.gz"$/', (string) $res->header('content-disposition')), 'named with the time');
    assertSame('no-store', $res->header('cache-control'));
    $sql = (string) gzdecode($res->body);

    assertTrue(str_starts_with($sql, '-- QuickFinance database backup'), 'a readable header');
    assertContains("SET FOREIGN_KEY_CHECKS = 0;", $sql);
    foreach ((new DatabaseBackup())->tables() as $table) {
        assertContains("DROP TABLE IF EXISTS `{$table}`;\nCREATE TABLE `{$table}`", $sql, "structure of {$table}");
    }
    assertContains('backup.someone@tests.example', $sql, 'every user is in it');
    assertContains("'O\\'Brien\\'s \\\"market\\\"\\nsecond line'", $sql, 'text quoted safely, line breaks escaped');
    assertContains("INSERT INTO `currencies`", $sql);
    assertNotContains('INSERT INTO `exchange_rates`', $sql, 'public rates left out by default');
    assertTrue(str_ends_with($sql, "-- End of backup\n"), 'complete');

    $withRates = (string) gzdecode($admin->get('/admin/backup?rates=1')->body);
    assertContains('INSERT INTO `exchange_rates`', $withRates, 'and included on request');
});

test('backup: hidden from everyone but administrators', function () {
    [, $c] = Fixtures::signedIn('Backup Member');
    assertSame(404, $c->get('/admin/backup')->status);
    assertNotContains('id="backupSheet"', $c->get('/settings?tab=data')->body);
    [, $admin] = Fixtures::signedIn('Backup Admin Two', 'admin');
    assertContains('href="/admin/backup" download', $admin->get('/settings?tab=data')->body);
});
