<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Repositories\CategoryRepository;
use App\Services\CategoryInput;

/**
 * Categories page (server-rendered) and its JSON actions. Every lookup is
 * scoped to the signed-in user; another user's id answers 404.
 */
final class CategoryController
{
    private CategoryRepository $categories;
    private int $userId;

    public function __construct()
    {
        $this->categories = new CategoryRepository();
        $this->userId = (int) Auth::id();
    }

    public function index(Request $request): Response
    {
        $kind = in_array($request->query['kind'] ?? '', CategoryInput::KINDS, true) ? $request->query['kind'] : 'expense';
        $active = $this->categories->forUser($this->userId);
        $archived = $this->categories->archivedForUser($this->userId);

        $byKind = static fn (array $rows, string $k): array => array_values(array_filter($rows, static fn ($c) => $c['kind'] === $k));

        return Response::view('pages/categories', [
            'title'    => t('nav.categories'),
            'active'   => 'categories',
            'kind'     => $kind,
            'lists'    => [
                'expense' => ['active' => $byKind($active, 'expense'), 'archived' => $byKind($archived, 'expense')],
                'income'  => ['active' => $byKind($active, 'income'), 'archived' => $byKind($archived, 'income')],
            ],
            'groups'   => $this->categories->groups($this->userId),
            'pickers'  => require APP_PATH . '/Data/pickers.php',
            'scripts'  => ['js/categories.js'],
        ]);
    }

    public function store(Request $request): Response
    {
        [$data, $errors] = CategoryInput::validate($request->post, $this->userId);
        if ($errors !== []) {
            return Response::json(['errors' => $errors], 422);
        }
        $this->categories->create($this->userId, $data);
        return $this->done(t('categories.saved', ['name' => $data['name']]), $data['kind']);
    }

    public function update(Request $request, string $id): Response
    {
        $category = $this->findOrNull($id);
        if ($category === null) {
            return Router::error(404, $request);
        }
        [$data, $errors] = CategoryInput::validate($request->post, $this->userId, (string) $category['kind'], (int) $category['id']);
        if ($errors !== []) {
            return Response::json(['errors' => $errors], 422);
        }
        $this->categories->update($this->userId, (int) $category['id'], $data);
        return $this->done(t('categories.saved', ['name' => $data['name']]), (string) $category['kind']);
    }

    public function archive(Request $request, string $id): Response
    {
        $category = $this->findOrNull($id);
        if ($category === null) {
            return Router::error(404, $request);
        }
        $this->categories->archive($this->userId, (int) $category['id']);
        return $this->done(t('categories.archived', ['name' => $category['name']]), (string) $category['kind']);
    }

    public function restore(Request $request, string $id): Response
    {
        $category = $this->findOrNull($id);
        if ($category === null) {
            return Router::error(404, $request);
        }
        $this->categories->restore($this->userId, (int) $category['id']);
        return $this->done(t('categories.restored', ['name' => $category['name']]), (string) $category['kind']);
    }

    public function destroy(Request $request, string $id): Response
    {
        $category = $this->findOrNull($id);
        if ($category === null) {
            return Router::error(404, $request);
        }
        if ($this->categories->isInUse($this->userId, (int) $category['id'])) {
            return Response::json(['error' => t('categories.errors.in_use')], 409);
        }
        $this->categories->delete($this->userId, (int) $category['id']);
        return $this->done(t('categories.deleted', ['name' => $category['name']]), (string) $category['kind']);
    }

    /** @return array<string, mixed>|null */
    private function findOrNull(string $id): ?array
    {
        return ctype_digit($id) ? $this->categories->find($this->userId, (int) $id) : null;
    }

    /** Success: the page reloads on the same tab and shows the message. */
    private function done(string $message, string $kind): Response
    {
        Session::flash('toast', $message);
        return Response::json(['ok' => true, 'redirect' => url('/categories?kind=' . $kind)]);
    }
}
