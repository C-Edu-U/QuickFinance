<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\OperationRepository;
use App\Services\TransactionFilters;
use App\Support\Format;
use Tests\Support\Fixtures;

use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\test;

/** The query plan of a list page, one line per table: "table | key | extra". */
function listPlan(int $uid, array $query): array
{
    $repo = new OperationRepository();
    [$where, $params] = (new ReflectionMethod($repo, 'where'))->invoke($repo, $uid, TransactionFilters::fromQuery($query), Format::today());
    $sql = (new ReflectionClass($repo))->getConstant('LIST_SELECT') . " WHERE {$where} ORDER BY o.occurred_on DESC, o.id DESC LIMIT 50 OFFSET 0";
    $stmt = Database::connection()->prepare('EXPLAIN ' . $sql);
    $stmt->execute($params);
    return array_map(static fn (array $r) => $r['table'] . ' | ' . $r['key'] . ' | ' . $r['Extra'], $stmt->fetchAll());
}

test('performance: a transactions page reads newest first and stops at the page size', function () {
    [$uid] = ledgerUser('Perf List');
    foreach ([[], ['type' => 'expense'], ['q' => 'coffee'], ['period' => 'custom', 'from' => '2026-01-01', 'to' => '2026-03-31']] as $query) {
        $plan = listPlan($uid, $query);
        assertSame('o | operations_user_date_idx', implode(' | ', array_slice(explode(' | ', $plan[0]), 0, 2)), 'movements first, by date: ' . json_encode($query));
        assertNotContains('filesort', implode("\n", $plan), 'no sorting of every movement: ' . json_encode($query));
    }
});

/** Queries the database ran for one page (the smaller of two runs, in case something else was using it). */
function queriesFor(Tests\Support\HttpClient $c, string $path): int
{
    $db = Database::connection();
    $count = static fn (): int => (int) $db->query("SHOW GLOBAL STATUS LIKE 'Questions'")->fetch()['Value'];
    $c->get($path);
    $runs = [];
    for ($i = 0; $i < 2; $i++) {
        $before = $count();
        $c->get($path);
        $runs[] = $count() - $before - 1;
    }
    return min($runs);
}

test('performance: pages keep to a query budget', function () {
    [$uid, $a, $c] = ledgerUser('Perf Queries');
    $c->postJson('/movements', ['type' => 'expense', 'account_id' => $a['usd'], 'amount' => '12', 'category_id' => categoryId($uid, 'expense', 'Groceries')]);
    $c->postJson('/budgets', ['category_id' => categoryId($uid, 'expense', 'Groceries'), 'amount' => '100']);
    $c->postJson('/reconcile', ['account_id' => $a['usd'], 'checked_on' => Format::today(), 'actual' => '488']);
    // Measured after removing repeated reads: 25, 16, 19, 13, 20, 15, 19. A little room, not a licence to add.
    $budgets = ['/dashboard' => 27, '/accounts' => 18, '/currencies' => 21, '/reconcile' => 15, '/statistics' => 22, '/budgets' => 17, '/transactions' => 21];
    // Counted on pages in normal use: on a new install the first views also fetch missing days of rate history, once.
    foreach (array_keys($budgets) as $path) {
        $c->get($path);
    }
    foreach ($budgets as $path => $budget) {
        $n = queriesFor($c, $path);
        assertSame(true, $n <= $budget, "{$path}: {$n} queries, budget {$budget}");
    }
});
