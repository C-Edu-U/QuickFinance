<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CategoryRepository;
use App\Support\Decimal;

/** Validates budget editor input. Errors are keyed by form field. */
final class BudgetInput
{
    /**
     * @param array<string, mixed> $input
     * @param bool $withCategory  a new budget names its category; an existing one keeps it
     * @return array{0: array{category_id: int, amount: string, rollover: bool}, 1: array<string, string>}
     */
    public static function validate(array $input, int $userId, int $decimals, bool $withCategory): array
    {
        $errors = [];
        $data = ['category_id' => 0, 'amount' => '', 'rollover' => filter_var($input['rollover'] ?? false, FILTER_VALIDATE_BOOL)];

        if ($withCategory) {
            $id = (string) ($input['category_id'] ?? '');
            $category = ctype_digit($id) ? (new CategoryRepository())->find($userId, (int) $id) : null;
            if ($category === null || $category['kind'] !== 'expense' || $category['archived_at'] !== null) {
                $errors['category_id'] = t('budgets.errors.category');
            } else {
                $data['category_id'] = (int) $category['id'];
            }
        }

        $amount = Decimal::normalize((string) ($input['amount'] ?? ''));
        if ($amount === null || !Decimal::isPositive($amount)) {
            $errors['amount'] = t('budgets.errors.amount');
        } elseif (Decimal::scale($amount) > $decimals) {
            $errors['amount'] = t('budgets.errors.amount_decimals', ['decimals' => $decimals]);
        } else {
            $data['amount'] = $amount;
        }
        return [$data, $errors];
    }
}
