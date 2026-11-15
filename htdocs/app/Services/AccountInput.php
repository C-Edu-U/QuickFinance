<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AccountRepository;
use App\Repositories\CurrencyRepository;
use App\Support\Decimal;
use App\Support\Format;
use App\Support\Text;
use DateTimeImmutable;

/** Validates account editor input. Errors are keyed by form field. */
final class AccountInput
{
    public const NAME_MAX = 50;
    public const KINDS = ['bank', 'cash', 'exchange', 'wallet', 'credit'];

    /**
     * opening_balance arrives as a machine string ('1234.56'), already
     * converted from the user's number format by the browser.
     *
     * @param array<string, mixed> $input
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    public static function validate(array $input, int $userId, ?int $exceptId = null): array
    {
        $data = [
            'name'                 => Text::clean($input['name'] ?? ''),
            'kind'                 => (string) ($input['kind'] ?? ''),
            'currency_code'        => strtoupper(trim((string) ($input['currency_code'] ?? ''))),
            'opening_balance'      => trim((string) ($input['opening_balance'] ?? '')),
            'opening_date'         => trim((string) ($input['opening_date'] ?? '')),
            'last4'                => trim((string) ($input['last4'] ?? '')),
            'include_in_net_worth' => filter_var($input['include_in_net_worth'] ?? false, FILTER_VALIDATE_BOOL) ? 1 : 0,
        ];
        $errors = [];

        if ($data['name'] === '') {
            $errors['name'] = t('accounts.errors.name_required');
        } elseif (Text::length($data['name']) > self::NAME_MAX) {
            $errors['name'] = t('accounts.errors.name_long', ['max' => self::NAME_MAX]);
        } elseif ((new AccountRepository())->nameTaken($userId, $data['name'], $exceptId)) {
            $errors['name'] = t('accounts.errors.name_taken');
        }

        if (!in_array($data['kind'], self::KINDS, true)) {
            $errors['kind'] = t('accounts.errors.kind');
        }

        $userCodes = array_column((new CurrencyRepository())->forUser($userId), 'decimals', 'code');
        if (!array_key_exists($data['currency_code'], $userCodes)) {
            $errors['currency_code'] = t('accounts.errors.currency');
        }

        $amount = $data['opening_balance'] === '' ? '0' : Decimal::normalize($data['opening_balance']);
        if ($amount === null) {
            $errors['opening_balance'] = t('accounts.errors.amount');
        } elseif (isset($userCodes[$data['currency_code']]) && Decimal::scale($amount) > (int) $userCodes[$data['currency_code']]) {
            $errors['opening_balance'] = t('accounts.errors.amount_decimals', [
                'code' => $data['currency_code'], 'decimals' => (int) $userCodes[$data['currency_code']],
            ]);
        } else {
            $data['opening_balance'] = $amount;
        }

        if ($data['opening_date'] === '') {
            $data['opening_date'] = Format::today();
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $data['opening_date']);
        if ($date === false || $date->format('Y-m-d') !== $data['opening_date'] || $date->format('Y') < '1970') {
            $errors['opening_date'] = t('accounts.errors.date');
        }

        if ($data['last4'] === '') {
            $data['last4'] = null;
        } elseif (!preg_match('/^\d{4}$/', $data['last4'])) {
            $errors['last4'] = t('accounts.errors.last4');
        }

        return [$data, $errors];
    }
}
