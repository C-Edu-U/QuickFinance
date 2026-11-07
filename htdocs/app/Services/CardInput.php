<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AccountRepository;
use App\Repositories\CardRepository;
use App\Support\Text;

/** Validates card editor input. The account must be one of the user's active accounts. */
final class CardInput
{
    public const NAME_MAX = 50;
    public const KINDS = ['debit', 'credit', 'prepaid'];

    /**
     * @param array<string, mixed> $input
     * @return array{0: array{account_id: int, name: string, kind: string, last4: ?string}, 1: array<string, string>}
     */
    public static function validate(array $input, int $userId, ?int $exceptId = null): array
    {
        $accountId = filter_var($input['account_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $data = [
            'account_id' => $accountId === false ? 0 : (int) $accountId,
            'name'       => Text::clean($input['name'] ?? ''),
            'kind'       => (string) ($input['kind'] ?? ''),
            'last4'      => trim((string) ($input['last4'] ?? '')),
        ];
        $errors = [];

        if ($data['name'] === '') {
            $errors['name'] = t('cards.errors.name_required');
        } elseif (Text::length($data['name']) > self::NAME_MAX) {
            $errors['name'] = t('cards.errors.name_long', ['max' => self::NAME_MAX]);
        } elseif ((new CardRepository())->nameTaken($userId, $data['name'], $exceptId)) {
            $errors['name'] = t('cards.errors.name_taken');
        }

        $account = $data['account_id'] > 0 ? (new AccountRepository())->find($userId, $data['account_id']) : null;
        if ($account === null || $account['archived_at'] !== null) {
            $errors['account_id'] = t('cards.errors.account');
        }

        if (!in_array($data['kind'], self::KINDS, true)) {
            $errors['kind'] = t('cards.errors.kind');
        }

        if ($data['last4'] === '') {
            $data['last4'] = null;
        } elseif (!preg_match('/^\d{4}$/', $data['last4'])) {
            $errors['last4'] = t('cards.errors.last4');
        }

        return [$data, $errors];
    }
}
