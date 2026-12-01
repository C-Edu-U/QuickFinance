<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Repositories\AccountRepository;
use App\Repositories\ReconciliationRepository;
use App\Services\Ledger;
use App\Services\ReconcileInput;
use App\Services\ReconcileReport;
use App\Services\Valuation;
use App\Support\Decimal;
use App\Support\Format;

/**
 * Reconcile page and its JSON actions: check an account's real balance,
 * close a difference with a balance adjustment, delete a check. Every lookup
 * is scoped to the signed-in user; another user's check answers 404.
 */
final class ReconcileController
{
    private ReconciliationRepository $checks;
    private int $userId;

    public function __construct()
    {
        $this->checks = new ReconciliationRepository();
        $this->userId = (int) Auth::id();
    }

    public function index(Request $request): Response
    {
        $valuation = Valuation::forUser(Auth::user() ?? []);
        $report = (new ReconcileReport($this->userId, $valuation))->build();
        return Response::view('pages/reconcile', [
            'title'     => t('nav.reconcile'),
            'active'    => 'reconcile',
            'valuation' => $valuation,
            'report'    => $report,
            'today'     => Format::today(),
            'scripts'   => ['js/reconcile.js'],
        ]);
    }

    /** The recorded balance of an account at the end of a day, for the dialog. */
    public function balance(Request $request): Response
    {
        $id = (string) ($request->query['account'] ?? '');
        $date = (string) ($request->query['date'] ?? '');
        $account = ctype_digit($id) ? (new AccountRepository())->find($this->userId, (int) $id) : null;
        if ($account === null || !ReconcileInput::isDate($date)) {
            return Response::json(['error' => t('reconcile.errors.account')], 422);
        }
        $recorded = (string) $this->checks->recordedOn($this->userId, (int) $account['id'], $date);
        $decimals = (int) $account['decimals'];
        return Response::json([
            'recorded'  => Decimal::round($recorded, $decimals),
            'formatted' => fmt_number(Decimal::round($recorded, $decimals), $decimals),
            'decimals'  => $decimals,
            'code'      => $account['currency_code'],
        ]);
    }

    public function store(Request $request): Response
    {
        [$data, $errors] = ReconcileInput::validate($request->post, $this->userId);
        if ($errors !== []) {
            return Response::json(['errors' => $errors], 422);
        }
        $account = $data['account'];
        $decimals = (int) $account['decimals'];
        $recorded = Decimal::round((string) $this->checks->recordedOn($this->userId, (int) $account['id'], $data['checked_on']), $decimals);
        $id = $this->checks->create($this->userId, [
            'account_id' => (int) $account['id'], 'checked_on' => $data['checked_on'], 'actual' => $data['actual'], 'recorded' => $recorded,
        ]);
        $gap = $this->gap($id, $decimals);
        $message = $gap === null || Decimal::isZero($gap)
            ? t('reconcile.matches', ['account' => $account['name'], 'date' => fmt_date($data['checked_on'])])
            : t('reconcile.differs', ['account' => $account['name'], 'amount' => self::signed($gap, $decimals), 'code' => $account['currency_code']]);
        return $this->done($message);
    }

    /** Records the current difference of the account's latest check as a balance adjustment on the check's day. */
    public function adjust(Request $request, string $id): Response
    {
        $check = $this->findOrNull($id);
        if ($check === null) {
            return Router::error(404, $request);
        }
        if (!$this->checks->isLatest($this->userId, $check)) {
            return Response::json(['error' => t('reconcile.errors.not_latest')], 409);
        }
        $account = (new AccountRepository())->find($this->userId, (int) $check['account_id']);
        $decimals = (int) ($account['decimals'] ?? 2);
        $gap = $this->gap((int) $check['id'], $decimals);
        if ($account === null || $gap === null || Decimal::isZero($gap)) {
            return Response::json(['error' => t('reconcile.errors.nothing')], 409);
        }
        $negative = Decimal::isNegative($gap);
        [$operationId, $errors] = (new Ledger())->save($this->userId, [
            'type'               => $negative ? 'expense' : 'income',
            'account_id'         => (int) $account['id'],
            'amount'             => $negative ? Decimal::negate($gap) : $gap,
            'occurred_on'        => (string) $check['checked_on'],
            'description'        => t('reconcile.adjustment_description'),
            'adjustment'         => 'rounding',
            'exclude_from_stats' => true,
        ]);
        if ($operationId === null) {
            return Response::json(['error' => implode(' ', $errors)], 422);
        }
        $this->checks->setOperation($this->userId, (int) $check['id'], (int) $operationId);
        return $this->done(t('reconcile.adjusted', ['account' => $account['name'], 'amount' => self::signed($gap, $decimals),
            'code' => $account['currency_code'], 'date' => fmt_date((string) $check['checked_on'])]));
    }

    public function destroy(Request $request, string $id): Response
    {
        $check = $this->findOrNull($id);
        if ($check === null) {
            return Router::error(404, $request);
        }
        $this->checks->delete($this->userId, (int) $check['id']);
        return $this->done(t('reconcile.deleted'));
    }

    /** The current difference of a check (actual − recorded on its day), rounded to the account's decimals. */
    private function gap(int $checkId, int $decimals): ?string
    {
        foreach ($this->checks->latestByAccount($this->userId) as $latest) {
            if ((int) $latest['id'] === $checkId) {
                return Decimal::round((string) $latest['gap'], $decimals);
            }
        }
        return null;
    }

    private static function signed(string $amount, int $decimals): string
    {
        return (Decimal::isNegative($amount) ? '−' : '+') . fmt_number(Decimal::isNegative($amount) ? Decimal::negate($amount) : $amount, $decimals);
    }

    /** @return array<string, mixed>|null */
    private function findOrNull(string $id): ?array
    {
        return ctype_digit($id) ? $this->checks->find($this->userId, (int) $id) : null;
    }

    private function done(string $message): Response
    {
        Session::flash('toast', $message);
        return Response::json(['ok' => true, 'redirect' => url('/reconcile')]);
    }
}
