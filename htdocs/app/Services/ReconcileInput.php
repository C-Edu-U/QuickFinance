<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AccountRepository;
use App\Support\Decimal;
use App\Support\Format;
use DateTimeImmutable;

/** Validates a balance check. Errors are keyed by form field. */
final class ReconcileInput
{
    /**
     * @param array<string, mixed> $input
     * @return array{0: array{account: array<string, mixed>|null, checked_on: string, actual: string}, 1: array<string, string>}
     */
    public static function validate(array $input, int $userId): array
    {
        $errors = [];
        $id = (string) ($input['account_id'] ?? '');
        $account = ctype_digit($id) ? (new AccountRepository())->find($userId, (int) $id) : null;
        if ($account === null || $account['archived_at'] !== null) {
            $errors['account_id'] = t('reconcile.errors.account');
            $account = null;
        }

        $date = trim((string) ($input['checked_on'] ?? '')) ?: Format::today();
        if (!self::isDate($date) || $date > Format::today()) {
            $errors['checked_on'] = t('reconcile.errors.date');
        } elseif ($account !== null && $date < (string) $account['opening_date']) {
            $errors['checked_on'] = t('reconcile.errors.before_opening', ['date' => fmt_date((string) $account['opening_date'])]);
        }

        $actual = Decimal::normalize((string) ($input['actual'] ?? ''));
        if ($actual === null) {
            $errors['actual'] = t('reconcile.errors.amount');
        } elseif ($account !== null && Decimal::scale($actual) > (int) $account['decimals']) {
            $errors['actual'] = t('reconcile.errors.decimals', ['decimals' => (int) $account['decimals'], 'code' => $account['currency_code']]);
        }
        return [['account' => $account, 'checked_on' => $date, 'actual' => (string) $actual], $errors];
    }

    public static function isDate(string $date): bool
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $d !== false && $d->format('Y-m-d') === $date;
    }
}
