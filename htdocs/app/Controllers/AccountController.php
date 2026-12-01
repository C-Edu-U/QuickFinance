<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Repositories\AccountRepository;
use App\Repositories\CardRepository;
use App\Repositories\CurrencyRepository;
use App\Services\AccountInput;
use App\Services\ReconcileReport;
use App\Services\Valuation;
use App\Support\Format;

/** Accounts and cards page, plus the account JSON actions. Scoped to the signed-in user. */
final class AccountController
{
    private AccountRepository $accounts;
    private int $userId;

    public function __construct()
    {
        $this->accounts = new AccountRepository();
        $this->userId = (int) Auth::id();
    }

    public function index(Request $request): Response
    {
        $cards = new CardRepository();
        $accounts = $this->accounts->forUser($this->userId);

        // Balances in the base currency, at the latest rate (derived, display only).
        $valuation = Valuation::forUser(Auth::user() ?? []);
        $inBase = [];
        $groups = ['bank' => 0.0, 'cash' => 0.0, 'crypto' => 0.0, 'credit' => 0.0];
        $netWorth = 0.0;
        foreach ($accounts as $a) {
            $value = $valuation->toBase((string) $a['balance'], (string) $a['currency_code']);
            $inBase[(int) $a['id']] = $value;
            if ($value !== null && (int) $a['include_in_net_worth'] === 1) {
                $netWorth += $value;
                $groups[in_array($a['kind'], ['exchange', 'wallet'], true) ? 'crypto' : $a['kind']] += $value;
            }
        }

        return Response::view('pages/accounts', [
            'title'      => t('nav.accounts'),
            'active'     => 'accounts',
            'valuation'  => $valuation,
            'inBase'     => $inBase,
            'netWorth'   => $netWorth,
            'groups'     => $groups,
            'accounts'   => $accounts,
            'checks'     => (new ReconcileReport($this->userId, $valuation))->build(0, $accounts)->byAccount(),
            'archived'   => $this->accounts->forUser($this->userId, archived: true),
            'totals'     => $this->accounts->totalsByCurrency($this->userId),
            'cards'      => $cards->forUser($this->userId),
            'oldCards'   => $cards->forUser($this->userId, archived: true),
            'currencies' => (new CurrencyRepository())->forUser($this->userId),
            'today'      => Format::today(),
            'scripts'    => ['js/accounts.js'],
        ]);
    }

    public function store(Request $request): Response
    {
        [$data, $errors] = AccountInput::validate($request->post, $this->userId);
        if ($errors !== []) {
            return Response::json(['errors' => $errors], 422);
        }
        $this->accounts->create($this->userId, $data);
        return self::done(t('accounts.saved', ['name' => $data['name']]));
    }

    public function update(Request $request, string $id): Response
    {
        $account = $this->find($id);
        if ($account === null) {
            return Router::error(404, $request);
        }
        [$data, $errors] = AccountInput::validate($request->post, $this->userId, (int) $account['id']);
        if (!isset($errors['currency_code']) && $data['currency_code'] !== $account['currency_code']
            && $this->accounts->isInUse($this->userId, (int) $account['id'])) {
            $errors['currency_code'] = t('accounts.errors.currency_locked');
        }
        if ($errors !== []) {
            return Response::json(['errors' => $errors], 422);
        }
        $this->accounts->update($this->userId, (int) $account['id'], $data);
        return self::done(t('accounts.saved', ['name' => $data['name']]));
    }

    public function archive(Request $request, string $id): Response
    {
        $account = $this->find($id);
        if ($account === null) {
            return Router::error(404, $request);
        }
        $this->accounts->archive($this->userId, (int) $account['id']);
        return self::done(t('accounts.archived', ['name' => $account['name']]));
    }

    public function restore(Request $request, string $id): Response
    {
        $account = $this->find($id);
        if ($account === null) {
            return Router::error(404, $request);
        }
        $this->accounts->restore($this->userId, (int) $account['id']);
        return self::done(t('accounts.restored', ['name' => $account['name']]));
    }

    public function destroy(Request $request, string $id): Response
    {
        $account = $this->find($id);
        if ($account === null) {
            return Router::error(404, $request);
        }
        if ($this->accounts->cardCount($this->userId, (int) $account['id']) > 0) {
            return Response::json(['error' => t('accounts.errors.has_cards')], 409);
        }
        if ($this->accounts->isInUse($this->userId, (int) $account['id'])) {
            return Response::json(['error' => t('accounts.errors.in_use')], 409);
        }
        $this->accounts->delete($this->userId, (int) $account['id']);
        return self::done(t('accounts.deleted', ['name' => $account['name']]));
    }

    /** @return array<string, mixed>|null */
    private function find(string $id): ?array
    {
        return ctype_digit($id) ? $this->accounts->find($this->userId, (int) $id) : null;
    }

    /** Success: the page reloads and shows the message. */
    public static function done(string $message): Response
    {
        Session::flash('toast', $message);
        return Response::json(['ok' => true, 'redirect' => url('/accounts')]);
    }
}
