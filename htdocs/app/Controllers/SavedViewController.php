<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Repositories\SavedViewRepository;
use App\Services\TransactionFilters;
use App\Support\Text;

/**
 * Saved views of the transactions page. The stored query is rebuilt by
 * TransactionFilters from what the browser sends, so it only ever holds
 * clean, known filters.
 */
final class SavedViewController
{
    public const NAME_MAX = 60;
    public const MAX_VIEWS = 30;

    public function store(Request $request): Response
    {
        $userId = (int) Auth::id();
        $views = new SavedViewRepository();
        $name = Text::clean($request->input('name', ''));
        parse_str(ltrim((string) $request->input('query', ''), '?'), $query);
        $filters = TransactionFilters::fromQuery($query);

        $errors = [];
        if ($name === '') {
            $errors['name'] = t('views.errors.name_required');
        } elseif (Text::length($name) > self::NAME_MAX) {
            $errors['name'] = t('views.errors.name_long', ['max' => self::NAME_MAX]);
        } elseif ($views->nameTaken($userId, $name)) {
            $errors['name'] = t('views.errors.name_taken');
        }
        if (!$filters->isActive()) {
            $errors['name'] ??= t('views.errors.no_filters');
        }
        if ($views->count($userId) >= self::MAX_VIEWS) {
            $errors['name'] ??= t('views.errors.too_many', ['max' => self::MAX_VIEWS]);
        }
        if ($errors !== []) {
            return Response::json(['errors' => $errors], 422);
        }

        $views->create($userId, $name, $filters->canonical());
        \App\Core\Session::flash('toast', t('views.saved', ['name' => $name]));
        return Response::json(['ok' => true, 'redirect' => $filters->url()]);
    }

    public function destroy(Request $request, string $id): Response
    {
        $userId = (int) Auth::id();
        $views = new SavedViewRepository();
        $view = ctype_digit($id) ? $views->find($userId, (int) $id) : null;
        if ($view === null) {
            return Router::error(404, $request);
        }
        $views->delete($userId, (int) $view['id']);
        return Response::json(['ok' => true, 'message' => t('views.deleted', ['name' => $view['name']])]);
    }
}
