<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CategoryRepository;
use App\Repositories\ImportRepository;
use App\Support\Csv;
use App\Support\Text;

/**
 * Runs an import: start() fixes which rows go in (and creates the categories
 * the user chose to create), run() imports the next rows for as long as one
 * request may take, and is called again until the queue is empty. Every
 * movement is saved through the Ledger, one transaction each, and remembers
 * the import so the whole file can be undone.
 */
final class Importer
{
    private const CHUNK = 50;
    private const SECONDS = 3.0;
    private const NEW_ICON = 'bi-tag-fill';
    private const NEW_COLOR = '#64748b';

    public function __construct(private ImportRepository $imports = new ImportRepository())
    {
    }

    /**
     * @param array<string, mixed> $import  ImportRepository::find
     * @return ?string an error message, or null when it started
     */
    public function start(int $userId, array $import): ?string
    {
        $settings = $import['settings'];
        $plan = new ImportPlan($userId, $import['data'], $settings, (int) $import['id']);
        $results = $plan->build();
        $takeDuplicates = $settings['duplicates'] === 'import';

        $queue = [];
        $skipped = 0;
        $report = [];
        $create = [];
        foreach ($results as $r) {
            $goes = $r['status'] === 'ready' || ($r['status'] === 'duplicate' && $takeDuplicates);
            if ($goes) {
                $queue[] = $r['index'];
                $key = $r['view']['category_key'] ?? null;
                if ($key !== null && $plan->categoryChoice($key) === 'new') {
                    $create[$key] = ['kind' => $r['view']['kind'], 'name' => Csv::untext($r['view']['category'])];
                }
            } elseif ($r['status'] === 'error') {
                $report[] = ['line' => ImportPlan::line($r['index']), 'message' => $r['message']];
            } else {
                $skipped++;
            }
        }
        if ($queue === []) {
            return t('import.errors.nothing');
        }

        foreach ($create as $key => $category) {
            $settings['categories'][$key] = $this->category($userId, $category['kind'], $category['name']);
        }
        return $this->imports->start($userId, (int) $import['id'], $settings, $queue, $skipped, array_slice($report, 0, 1000))
            ? null : t('import.errors.started');
    }

    /**
     * Imports the next rows; returns where the import stands.
     *
     * @return array{status: string, total: int, done: int, imported: int, skipped: int, failed: int}
     */
    public function run(int $userId, int $id): array
    {
        $started = microtime(true);
        $import = $this->imports->find($userId, $id);
        if ($import !== null && $import['status'] === 'running') {
            $plan = new ImportPlan($userId, $import['data'], $import['settings'], $id);
            $ledger = new Ledger();
            $queue = $import['queue'];
            $next = (int) $import['next_row'];

            while ($next < count($queue) && microtime(true) - $started < self::SECONDS) {
                $rows = array_slice($queue, $next, self::CHUNK);
                if (!$this->imports->claim($userId, $id, $next, count($rows))) {
                    break;   // another tab took these rows
                }
                $imported = 0;
                $failures = [];
                foreach ($rows as $index) {
                    $r = $plan->convert((int) $index);
                    $errors = $r['input'] === null ? ['_' => $r['message']] : $ledger->save($userId, $r['input'], null, $id)[1];
                    if ($errors === []) {
                        $imported++;
                    } else {
                        $failures[] = ['line' => ImportPlan::line((int) $index), 'message' => (string) reset($errors)];
                    }
                }
                $next += count($rows);
                $this->imports->record($userId, $id, $imported, $failures, $next >= count($queue));
            }
            $import = $this->imports->find($userId, $id);
        }
        return self::state($import);
    }

    /**
     * @param array<string, mixed>|null $import
     * @return array{status: string, total: int, done: int, imported: int, skipped: int, failed: int}
     */
    public static function state(?array $import): array
    {
        if ($import === null) {
            return ['status' => 'missing', 'total' => 0, 'done' => 0, 'imported' => 0, 'skipped' => 0, 'failed' => 0];
        }
        $total = is_array($import['queue'] ?? null) ? count($import['queue']) : (int) $import['imported'] + (int) $import['failed'];
        return [
            'status'   => (string) $import['status'],
            'total'    => $total,
            'done'     => $import['status'] === 'running' ? min((int) $import['next_row'], $total) : $total,
            'imported' => (int) $import['imported'],
            'skipped'  => (int) $import['skipped'],
            'failed'   => (int) $import['failed'],
        ];
    }

    /** A category the file named and the user chose to create (or one made meanwhile with that name). */
    private function category(int $userId, string $kind, string $name): int
    {
        $name = Text::clean($name);
        if (Text::length($name) > CategoryInput::NAME_MAX) {
            $name = rtrim((string) preg_replace('/^(.{' . (CategoryInput::NAME_MAX - 1) . '}).*$/us', '$1', $name)) . '…';
        }
        $repo = new CategoryRepository();
        foreach ($repo->forUser($userId, $kind) as $c) {
            if (ImportMapping::key((string) $c['name']) === ImportMapping::key($name)) {
                return (int) $c['id'];
            }
        }
        return $repo->create($userId, [
            'kind' => $kind, 'name' => $name, 'icon' => self::NEW_ICON, 'color' => self::NEW_COLOR, 'group_name' => t('import.group'),
        ]);
    }
}
