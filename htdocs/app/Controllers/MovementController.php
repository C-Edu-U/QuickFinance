<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Repositories\AccountRepository;
use App\Repositories\CardRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\OperationRepository;
use App\Repositories\TagRepository;
use App\Services\BulkActions;
use App\Services\Ledger;
use App\Services\MovementInput;
use App\Support\Format;

/**
 * JSON endpoints behind the movement dialog, which lives on every signed-in
 * page. All lookups are scoped to the signed-in user.
 */
final class MovementController
{
    private int $userId;

    public function __construct()
    {
        $this->userId = (int) Auth::id();
    }

    /** What the dialog offers: active accounts, categories, cards; known tags; today. */
    public function options(Request $request): Response
    {
        $accounts = array_map(static fn (array $a): array => self::accountOption($a), (new AccountRepository())->forUser($this->userId));

        $categories = ['expense' => [], 'income' => []];
        foreach ((new CategoryRepository())->forUser($this->userId) as $c) {
            $categories[$c['kind']][] = self::categoryOption($c);
        }

        $cards = array_map(static fn (array $k): array => self::cardOption($k), (new CardRepository())->forUser($this->userId));

        return Response::json([
            'today'      => Format::today(),
            'accounts'   => $accounts,
            'categories' => $categories,
            'cards'      => $cards,
            'tags'       => (new TagRepository())->names($this->userId),
        ]);
    }

    /** One movement in the dialog's shape, plus the archived things it still refers to. */
    public function show(Request $request, string $id): Response
    {
        $op = ctype_digit($id) ? (new OperationRepository())->find($this->userId, (int) $id) : null;
        if ($op === null) {
            return Router::error(404, $request);
        }

        $accounts = new AccountRepository();
        $byRole = [];
        $refs = ['accounts' => [], 'category' => null, 'card' => null];
        foreach ($op['entries'] as $e) {
            $byRole[$e['role']] = $e;
            $account = $accounts->find($this->userId, (int) $e['account_id']);
            if ($account !== null) {
                $refs['accounts'][(int) $account['id']] = self::accountOption($account);
            }
        }
        $main = $byRole['main'];
        $decimals = static fn (array $e): int => (int) ($refs['accounts'][(int) $e['account_id']]['decimals'] ?? 2);
        // Entries are signed; the dialog always shows positive amounts in the user's format.
        $display = static fn (array $e): string => Format::number(ltrim((string) $e['amount'], '-'), $decimals($e));

        if ($main['category_id'] !== null && ($c = (new CategoryRepository())->find($this->userId, (int) $main['category_id'])) !== null) {
            $refs['category'] = self::categoryOption($c) + ['kind' => $c['kind']];
        }
        if ($op['card_id'] !== null && ($k = (new CardRepository())->find($this->userId, (int) $op['card_id'])) !== null) {
            $refs['card'] = self::cardOption($k);
        }

        $paired = in_array($op['type'], MovementInput::PAIRED, true);
        return Response::json([
            'id'                 => (int) $op['id'],
            'type'               => $op['type'],
            'occurred_on'        => $op['occurred_on'],
            'description'        => $op['description'],
            'merchant'           => $op['merchant'],
            'note'               => $op['note'] ?? '',
            'adjustment'         => $op['adjustment'] ?? '',
            'card_id'            => $op['card_id'] !== null ? (int) $op['card_id'] : '',
            'exclude_from_stats' => (bool) $op['exclude_from_stats'],
            'tags'               => $op['tags'],
            'account_id'         => $paired ? '' : (int) $main['account_id'],
            'category_id'        => $main['category_id'] !== null ? (int) $main['category_id'] : '',
            'amount'             => $display($main),
            'from_account_id'    => $paired ? (int) $main['account_id'] : '',
            'to_account_id'      => isset($byRole['counter']) ? (int) $byRole['counter']['account_id'] : '',
            'to_amount'          => isset($byRole['counter']) ? $display($byRole['counter']) : '',
            'fee'                => isset($byRole['fee']) ? $display($byRole['fee']) : '',
            'refs'               => ['accounts' => array_values($refs['accounts'])] + $refs,
        ]);
    }

    public function store(Request $request): Response
    {
        return $this->save($request, null);
    }

    public function update(Request $request, string $id): Response
    {
        return ctype_digit($id) ? $this->save($request, (int) $id) : Router::error(404, $request);
    }

    /** Several movements at once: category, tags, statistics flag, delete. */
    public function bulk(Request $request): Response
    {
        $ids = $request->input('ids', []);
        try {
            $result = (new BulkActions())->apply($this->userId, (string) $request->input('action', ''), is_array($ids) ? array_values($ids) : [], $request->post);
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
        $message = t($request->input('action') === 'delete' ? 'bulk.deleted' : 'bulk.done', ['count' => $result['changed']]);
        if ($result['skipped'] > 0) {
            $message .= ' ' . t('bulk.skipped', ['count' => $result['skipped']]);
        }
        return Response::json(['ok' => true, 'message' => $message] + $result);
    }

    public function destroy(Request $request, string $id): Response
    {
        if (!ctype_digit($id) || !(new Ledger())->delete($this->userId, (int) $id)) {
            return Router::error(404, $request);
        }
        return Response::json(['ok' => true, 'message' => t('movements.deleted')]);
    }

    private function save(Request $request, ?int $id): Response
    {
        [$opId, $errors] = (new Ledger())->save($this->userId, $request->post, $id);
        if (($errors['_'] ?? null) === 'not_found') {
            return Router::error(404, $request);
        }
        if ($errors !== []) {
            return Response::json(['errors' => $errors], 422);
        }
        $type = (string) ($request->post['type'] ?? '');
        return Response::json([
            'ok'      => true,
            'id'      => $opId,
            'message' => t($id === null ? 'movements.saved' : 'movements.updated', ['type' => t('movements.types.' . $type)]),
        ]);
    }

    /** @param array<string, mixed> $a @return array<string, mixed> */
    private static function accountOption(array $a): array
    {
        return [
            'id'            => (int) $a['id'],
            'name'          => $a['name'],
            'kind'          => $a['kind'],
            'currency_code' => $a['currency_code'],
            'currency_type' => $a['currency_type'],
            'decimals'      => (int) $a['decimals'],
            'archived'      => $a['archived_at'] !== null,
        ];
    }

    /** @param array<string, mixed> $c @return array<string, mixed> */
    private static function categoryOption(array $c): array
    {
        return ['id' => (int) $c['id'], 'name' => $c['name'], 'group' => $c['group_name'], 'color' => $c['color']];
    }

    /** @param array<string, mixed> $k @return array<string, mixed> */
    private static function cardOption(array $k): array
    {
        return ['id' => (int) $k['id'], 'name' => $k['name'], 'account_id' => (int) $k['account_id'], 'last4' => $k['last4'] ?? ''];
    }
}
