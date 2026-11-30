<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Log;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\AccountRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\ImportRepository;
use App\Services\Importer;
use App\Services\ImportFile;
use App\Services\ImportMapping;
use App\Services\ImportPlan;
use App\Services\ImportTemplate;
use App\Support\Text;

/**
 * CSV import, in steps on one page: upload a file, say what its columns
 * hold, match its account and category names, review every row, import.
 * Past imports can be opened and undone.
 */
final class ImportController
{
    /** Rows of the review table sent to the page: every problem up to this many, and the first ready ones. */
    private const SHOW_PROBLEMS = 300;
    private const SHOW_READY = 100;

    private ImportRepository $imports;
    private int $userId;

    public function __construct()
    {
        $this->imports = new ImportRepository();
        $this->userId = (int) Auth::id();
    }

    public function index(Request $request): Response
    {
        return Response::view('pages/import', [
            'title'   => t('import.title'),
            'active'  => 'transactions',
            'draft'   => $this->imports->draft($this->userId),
            'history' => $this->imports->recent($this->userId, 20),
            'scripts' => ['js/import.js'],
        ]);
    }

    /** The Excel template, with this user's accounts and categories in its lists. */
    public function template(Request $request): Response
    {
        return Response::download((new ImportTemplate())->build($this->userId), t('import.template.filename'),
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function upload(Request $request): Response
    {
        $file = $request->files['file'] ?? null;
        [$rows, $error] = ImportFile::fromUpload(is_array($file) ? $file : null);
        if ($rows === null) {
            return Response::json(['errors' => ['file' => $error]], 422);
        }
        $name = trim(basename(str_replace('\\', '/', (string) ($file['name'] ?? 'file.csv'))));
        $name = (string) preg_replace('/^(.{120}).+$/us', '$1', Text::clean($name) ?: 'file.csv');
        $id = $this->imports->createDraft($this->userId, $name, $rows, ImportMapping::guess($rows));
        return Response::json(['ok' => true, 'redirect' => url('/import/' . $id)]);
    }

    public function show(Request $request, string $id): Response
    {
        $import = $this->find($id);
        if ($import === null) {
            return Response::redirect(url('/import'));
        }
        $data = [
            'title'   => t('import.title'),
            'active'  => 'transactions',
            'import'  => $import,
            'state'   => Importer::state($import),
            'scripts' => ['js/import.js'],
        ];
        if ($import['status'] === 'draft') {
            $plan = new ImportPlan($this->userId, $import['data'], $import['settings'], (int) $import['id']);
            $results = $plan->build();
            $data += [
                'plan'       => $plan,
                'counts'     => array_count_values(array_column($results, 'status')) + ['ready' => 0, 'duplicate' => 0, 'skip' => 0, 'error' => 0],
                'names'      => $plan->names($results),
                'review'     => self::review($results),
                'accounts'   => (new AccountRepository())->forUser($this->userId),
                'categories' => (new CategoryRepository())->forUser($this->userId),
                'sample'     => array_slice($import['data'], 0, 6),
            ];
        } else {
            $data['remaining'] = $import['status'] === 'undone' ? 0 : $this->imports->movementCount($this->userId, (int) $import['id']);
        }
        return Response::view('pages/import-file', $data);
    }

    /** The mapping form: columns and formats, or names and options. */
    public function settings(Request $request, string $id): Response
    {
        $import = $this->find($id);
        if ($import === null || $import['status'] !== 'draft') {
            return Response::json(['error' => t('import.errors.not_draft')], 404);
        }
        $accountIds = array_map('intval', array_column((new AccountRepository())->forUser($this->userId), 'id'));
        $categoryIds = array_map('intval', array_column((new CategoryRepository())->forUser($this->userId), 'id'));
        $settings = ImportMapping::normalize($request->post, $import['settings'], count($import['data'][0]), $accountIds, $categoryIds);

        $fields = array_filter($settings['columns']);
        if (!in_array('date', $fields, true)) {
            return Response::json(['errors' => ['columns' => t('import.errors.need_date')]], 422);
        }
        if (!in_array('amount', $fields, true) && !in_array('out', $fields, true) && !in_array('in', $fields, true)) {
            return Response::json(['errors' => ['columns' => t('import.errors.need_amount')]], 422);
        }
        $this->imports->saveSettings($this->userId, (int) $import['id'], $settings);
        return Response::json(['ok' => true, 'redirect' => url('/import/' . $import['id']) . '#' . ($request->input('step') === 'names' ? 'review' : 'names')]);
    }

    public function start(Request $request, string $id): Response
    {
        $import = $this->find($id);
        if ($import === null || $import['status'] !== 'draft') {
            return Response::json(['error' => t('import.errors.not_draft')], 409);
        }
        $error = (new Importer($this->imports))->start($this->userId, $import);
        if ($error !== null) {
            return Response::json(['error' => $error], 422);
        }
        $state = Importer::state($this->imports->find($this->userId, (int) $import['id']));
        Log::event('import.started', ['import' => (int) $import['id'], 'rows' => $state['total']]);
        return Response::json($state);
    }

    public function run(Request $request, string $id): Response
    {
        $import = $this->find($id);
        if ($import === null) {
            return Response::json(['error' => t('import.errors.not_found')], 404);
        }
        $state = (new Importer($this->imports))->run($this->userId, (int) $import['id']);
        if ($import['status'] === 'running' && $state['status'] === 'done') {
            Log::event('import.done', ['import' => (int) $import['id'], 'imported' => $state['imported'], 'failed' => $state['failed']]);
        }
        return Response::json($state);
    }

    public function undo(Request $request, string $id): Response
    {
        $import = $this->find($id);
        if ($import === null || $import['status'] !== 'done') {
            return Response::json(['error' => t('import.errors.not_done')], 409);
        }
        $count = $this->imports->undo($this->userId, (int) $import['id']);
        Log::event('import.undone', ['import' => (int) $import['id'], 'movements' => $count]);
        Session::flash('toast', t('import.undone', ['count' => $count]));
        return Response::json(['ok' => true, 'redirect' => url('/import/' . $import['id'])]);
    }

    public function destroy(Request $request, string $id): Response
    {
        $import = $this->find($id);
        if ($import !== null) {
            $this->imports->deleteDraft($this->userId, (int) $import['id']);
        }
        return Response::json(['ok' => true, 'redirect' => url('/import')]);
    }

    /** @return array<string, mixed>|null */
    private function find(string $id): ?array
    {
        return ctype_digit($id) ? $this->imports->find($this->userId, (int) $id) : null;
    }

    /**
     * Rows for the review table: problems first (in file order), then the
     * first rows that are ready.
     *
     * @param list<array<string, mixed>> $results
     * @return list<array<string, mixed>>
     */
    private static function review(array $results): array
    {
        $problems = array_values(array_filter($results, static fn ($r) => $r['status'] !== 'ready'));
        $ready = array_values(array_filter($results, static fn ($r) => $r['status'] === 'ready'));
        return array_merge(array_slice($problems, 0, self::SHOW_PROBLEMS), array_slice($ready, 0, self::SHOW_READY));
    }
}
