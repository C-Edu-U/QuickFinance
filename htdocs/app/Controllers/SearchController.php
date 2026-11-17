<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\AccountRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\OperationRepository;
use App\Services\MovementInput;
use App\Services\TransactionFilters;
use App\Support\Decimal;
use App\Support\Format;
use App\Support\Text;

/**
 * The topbar search (JSON): pages, accounts, categories and movements that
 * match what was typed. Only the signed-in user's own data is searched.
 */
final class SearchController
{
    public const MIN_LENGTH = 2;
    public const MAX_LENGTH = 100;
    private const PER_GROUP = 5;
    private const MOVEMENTS = 6;

    public function index(Request $request): Response
    {
        $userId = (int) Auth::id();
        $q = Text::clean($request->query['q'] ?? '');
        if (Text::length($q) > self::MAX_LENGTH) {
            $q = mb_substr($q, 0, self::MAX_LENGTH);
        }
        if (Text::length($q) < self::MIN_LENGTH) {
            return Response::json(['q' => $q, 'pages' => [], 'accounts' => [], 'categories' => [], 'movements' => [], 'all' => null]);
        }
        $has = static fn (string $text): bool => mb_stripos($text, $q) !== false;

        $pages = [];
        foreach (require APP_PATH . '/navigation.php' as $item) {
            if (isset($item['id']) && $has(t('nav.' . $item['id']))) {
                $pages[] = ['label' => t('nav.' . $item['id']), 'icon' => $item['icon'], 'url' => url($item['path'])];
            }
        }

        $accounts = [];
        foreach ((new AccountRepository())->forUser($userId) as $a) {
            if ($has((string) $a['name']) || $has((string) $a['currency_code']) || ($a['last4'] !== null && $has((string) $a['last4']))) {
                $accounts[] = [
                    'label' => (string) $a['name'],
                    'note'  => fmt_number((string) $a['balance'], (int) $a['decimals']) . ' ' . $a['currency_code'],
                    'url'   => url('/transactions?' . http_build_query(['account' => [(int) $a['id']]])),
                ];
            }
        }

        $categories = [];
        foreach ((new CategoryRepository())->forUser($userId) as $c) {
            if ($has((string) $c['name']) || $has((string) $c['group_name'])) {
                $categories[] = [
                    'label' => (string) $c['name'],
                    'note'  => t('categories.tab_' . $c['kind']) . ($c['group_name'] !== '' ? ' · ' . $c['group_name'] : ''),
                    'color' => (string) $c['color'],
                    'url'   => url('/transactions?' . http_build_query(['category' => [(int) $c['id']]])),
                ];
            }
        }

        $filters = TransactionFilters::fromQuery(['q' => $q]);
        $movements = [];
        foreach ((new OperationRepository())->search($userId, $filters, Format::today(), self::MOVEMENTS, 0) as $r) {
            $paired = in_array($r['type'], MovementInput::PAIRED, true);
            $amount = (string) $r['amount'];
            $negative = Decimal::isNegative($amount);
            $movements[] = [
                'id'    => (int) $r['id'],
                'label' => $r['description'] !== '' ? (string) $r['description']
                    : ($paired ? $r['currency_code'] . ' → ' . $r['to_currency_code'] : (string) $r['category_name']),
                'note'  => implode(' · ', array_filter([fmt_date((string) $r['occurred_on']), (string) $r['merchant'], (string) $r['account_name']])),
                'amount' => ($negative ? '−' : ($r['type'] === 'income' ? '+' : '')) . fmt_number($negative ? Decimal::negate($amount) : $amount, (int) $r['decimals'])
                    . ' ' . $r['currency_code'],
                'sign'  => $r['type'] === 'income' ? 'credit' : ($r['type'] === 'expense' ? 'debit' : ''),
            ];
        }

        return Response::json([
            'q'          => $q,
            'pages'      => array_slice($pages, 0, self::PER_GROUP),
            'accounts'   => array_slice($accounts, 0, self::PER_GROUP),
            'categories' => array_slice($categories, 0, self::PER_GROUP),
            'movements'  => $movements,
            // Every movement that matches, in the Transactions list.
            'all'        => $movements === [] ? null : $filters->url(),
        ]);
    }
}
