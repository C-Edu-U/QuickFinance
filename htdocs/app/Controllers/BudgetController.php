<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Repositories\BudgetRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\CurrencyRepository;
use App\Services\BudgetInput;
use App\Services\BudgetReport;
use App\Services\Period;
use App\Services\Valuation;
use App\Support\Format;

/**
 * Budgets page (?month=YYYY-MM, this month by default) and its JSON actions.
 * Limits are entered in the base currency. Every lookup is scoped to the
 * signed-in user; another user's budget answers 404.
 */
final class BudgetController
{
    private BudgetRepository $budgets;
    private int $userId;

    public function __construct()
    {
        $this->budgets = new BudgetRepository();
        $this->userId = (int) Auth::id();
    }

    public function index(Request $request): Response
    {
        $user = Auth::user() ?? [];
        $today = Format::today();
        $month = self::month($request->query['month'] ?? null, $today);
        $valuation = Valuation::forUser($user);

        return Response::view('pages/budgets', [
            'title'      => t('nav.budgets'),
            'active'     => 'budgets',
            'valuation'  => $valuation,
            'report'     => (new BudgetReport($this->userId, $valuation, $month))->build(),
            'month'      => $month,
            'today'      => $today,
            'categories' => (new CategoryRepository())->forUser($this->userId, 'expense'),
            'scripts'    => ['js/budgets.js'],
        ]);
    }

    /** New budget; a category that already has one gets its limit replaced. */
    public function store(Request $request): Response
    {
        [$base, $decimals] = $this->base();
        [$data, $errors] = BudgetInput::validate($request->post, $this->userId, $decimals, true);
        if ($errors !== []) {
            return Response::json(['errors' => $errors], 422);
        }
        $month = self::month($request->input('month'), Format::today());
        $existing = $this->budgets->findByCategory($this->userId, $data['category_id']);
        if ($existing !== null) {
            $this->budgets->update($this->userId, (int) $existing['id'], $data['amount'], $base, $data['rollover']);
            if ($month->from < $existing['starts_on']) {
                $this->budgets->startFrom($this->userId, (int) $existing['id'], $month->from);
            }
        } else {
            $this->budgets->create($this->userId, $data + ['currency_code' => $base, 'starts_on' => $month->from]);
        }
        $name = (string) ((new CategoryRepository())->find($this->userId, $data['category_id'])['name'] ?? '');
        return $this->done(t('budgets.saved', ['name' => $name, 'amount' => fmt_number($data['amount'], $decimals), 'code' => $base]), $month);
    }

    public function update(Request $request, string $id): Response
    {
        $budget = $this->findOrNull($id);
        if ($budget === null) {
            return Router::error(404, $request);
        }
        [$base, $decimals] = $this->base();
        [$data, $errors] = BudgetInput::validate($request->post, $this->userId, $decimals, false);
        if ($errors !== []) {
            return Response::json(['errors' => $errors], 422);
        }
        $this->budgets->update($this->userId, (int) $budget['id'], $data['amount'], $base, $data['rollover']);
        return $this->done(t('budgets.saved', ['name' => $budget['name'], 'amount' => fmt_number($data['amount'], $decimals), 'code' => $base]),
            self::month($request->input('month'), Format::today()));
    }

    public function destroy(Request $request, string $id): Response
    {
        $budget = $this->findOrNull($id);
        if ($budget === null) {
            return Router::error(404, $request);
        }
        $this->budgets->delete($this->userId, (int) $budget['id']);
        return $this->done(t('budgets.deleted', ['name' => $budget['name']]), self::month($request->input('month'), Format::today()));
    }

    /** The month asked for (YYYY-MM), or this month; never a future one. */
    public static function month(mixed $value, string $today): Period
    {
        $date = is_string($value) && preg_match('/^\d{4}-\d{2}$/', $value) ? $value . '-01' : $today;
        return Period::fromQuery(['period' => 'month', 'date' => $date], $today, 1);
    }

    /** @return array{0: string, 1: int} base currency and its decimals */
    private function base(): array
    {
        $user = Auth::user() ?? [];
        $base = (string) ($user['base_currency'] ?? 'USD');
        $currency = (new CurrencyRepository())->find($base);
        return [$base, (int) ($currency['decimals'] ?? 2)];
    }

    /** @return array<string, mixed>|null */
    private function findOrNull(string $id): ?array
    {
        return ctype_digit($id) ? $this->budgets->find($this->userId, (int) $id) : null;
    }

    /** Success: the page reloads on the same month and shows the message. */
    private function done(string $message, Period $month): Response
    {
        Session::flash('toast', $message);
        return Response::json(['ok' => true, 'redirect' => url('/budgets?month=' . substr($month->from, 0, 7))]);
    }
}
