<?php

declare(strict_types=1);

use App\Core\ErrorHandler;
use App\Core\Log;
use Tests\Support\Fixtures;
use Tests\Support\HttpClient;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\assertTrue;
use function Tests\Support\test;

/** @return list<array<string, mixed>> recent events matching a filter, oldest first */
function eventsWhere(callable $match): array
{
    return array_reverse(array_values(array_filter(Log::recent(500), $match)));
}

test('log: sign-ins, failures, rejected forms and data events are recorded, without secrets', function () {
    $since = gmdate('Y-m-d\TH:i:s\Z', time() - 1);
    $user = Fixtures::user('Log Person');
    $email = (string) $user['email'];
    $uid = (int) $user['id'];
    $c = new HttpClient();
    $c->login($email, 'wrong-secret-xyz');
    $c->login($email, Fixtures::PASSWORD);
    $c->postJson('/settings/theme', ['theme' => 'dark'], '/dashboard', 'forged-token');
    $c->get('/export/account.json');
    $c->postJson('/settings/data/movements/delete', ['password' => 'another-wrong-one'], '/settings');
    $c->postJson('/logout', [], '/dashboard');

    $mine = eventsWhere(static fn ($e) => $e['time'] >= $since && (($e['email'] ?? null) === $email || ($e['user'] ?? null) === $uid));
    assertSame(['auth.failed', 'auth.login', 'csrf.rejected', 'export.account', 'data.password_wrong', 'auth.logout'], array_column($mine, 'event'));
    assertSame(['user' => null, 'email' => $email, 'reason' => 'password'], array_intersect_key($mine[0], array_flip(['email', 'reason', 'user'])));
    assertSame(['POST', '/settings/theme'], [$mine[2]['method'], $mine[2]['path']]);
    assertTrue((bool) preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $mine[0]['time']), 'UTC time');
    assertTrue($mine[1]['ip'] !== '', 'the client address');

    $files = implode('', array_map('file_get_contents', glob(ErrorHandler::logDir() . '/events-*.log') ?: []));
    assertNotContains('wrong-secret-xyz', $files, 'a mistyped password is never written');
    assertNotContains('another-wrong-one', $files);
    assertNotContains(Fixtures::PASSWORD, $files);
});

test('log: imports, deletions and backups; administrators read them on the health page', function () {
    [$uid, , $c] = ledgerUser('Log Importer');
    $id = uploadCsv($c, "Date,Amount,Account,Category\n2025-03-01,-5,Revolut,Groceries\n");
    runImport($c, $id);
    $c->postJson("/import/{$id}/undo", [], "/import/{$id}");
    $c->postJson('/settings/data/account/delete', ['password' => Fixtures::PASSWORD], '/settings');
    $events = eventsWhere(static fn ($e) => ($e['user'] ?? null) === $uid);
    assertSame(['auth.login', 'import.started', 'import.done', 'import.undone', 'data.account_deleted'], array_column($events, 'event'));
    assertSame([$id, 1], [$events[1]['import'], $events[1]['rows']]);
    assertSame([1, 0], [$events[2]['imported'], $events[2]['failed']]);
    assertSame(1, $events[3]['movements']);
    assertSame('log.importer@tests.example', $events[4]['email']);

    [$admin, $a] = Fixtures::signedIn('Log Admin', 'admin');
    $a->get('/admin/backup');
    $page = $a->get('/health')->body;
    assertContains('Recent security events', $page);
    assertContains('backup.downloaded', $page);
    assertContains('data.account_deleted', $page);
    assertNotContains('Recent security events', (new HttpClient())->get('/health?token=local')->body, 'not with the token alone');
    [, $member] = Fixtures::signedIn('Log Member');
    assertSame(404, $member->get('/health')->status);
});
