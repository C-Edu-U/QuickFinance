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
