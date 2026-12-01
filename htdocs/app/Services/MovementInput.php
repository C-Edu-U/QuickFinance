<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AccountRepository;
use App\Repositories\CardRepository;
use App\Repositories\CategoryRepository;
use App\Support\Decimal;
use App\Support\Format;
use App\Support\Text;
use DateTimeImmutable;

/**
 * Validates a movement from the dialog and turns it into an operation plus
 * its signed entries. Every account, category and card is looked up scoped
 * to the user, so another user's ids are simply "not found".
 *
 * Amounts arrive as positive machine strings ('1234.56'); the sign comes
 * from the type. On edit, the accounts, category and card the movement
 * already uses stay valid even if they have been archived since.
 */
final class MovementInput
{
    public const TYPES = ['expense', 'income', 'transfer', 'conversion', 'trade'];
    public const PAIRED = ['transfer', 'conversion', 'trade'];

    /** Adjustment role → the movement type it belongs to (null: either). */
    public const ADJUSTMENTS = [
        'fee'      => 'expense',
        'charge'   => 'expense',
        'cashback' => 'income',
        'interest' => 'income',
        'refund'   => 'income',
        'rounding' => null,
    ];

    public const DESCRIPTION_MAX = 140;
    public const MERCHANT_MAX = 80;
    public const NOTE_MAX = 1000;
    public const TAG_MAX = 40;
    public const TAGS_MAX = 10;

    /** Category that paired-movement fees are filed under, when the user has it. */
    private const FEE_CATEGORY = 'Fees';

    /**
     * @param array<string, mixed> $in
     * @param array<string, mixed>|null $existing  the operation being edited (OperationRepository::find)
     * @return array{0: array{operation: array<string, mixed>, entries: list<array<string, mixed>>, tags: list<string>}|null, 1: array<string, string>}
     */
    public static function validate(array $in, int $userId, ?array $existing = null): array
    {
        $errors = [];
        $type = (string) ($in['type'] ?? '');
        if (!in_array($type, self::TYPES, true)) {
            return [null, ['type' => t('movements.errors.type')]];
        }

        $keep = self::keptReferences($existing);

        $op = [
            'type'               => $type,
            'occurred_on'        => trim((string) ($in['occurred_on'] ?? '')) ?: Format::today(),
            'description'        => Text::clean($in['description'] ?? ''),
            'merchant'           => '',
            'note'               => null,
            'adjustment'         => null,
            'card_id'            => null,
            'exclude_from_stats' => filter_var($in['exclude_from_stats'] ?? false, FILTER_VALIDATE_BOOL) ? 1 : 0,
        ];

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $op['occurred_on']);
        if ($date === false || $date->format('Y-m-d') !== $op['occurred_on'] || $op['occurred_on'] < '1970-01-01') {
            $errors['occurred_on'] = t('movements.errors.date');
        }
        if (Text::length($op['description']) > self::DESCRIPTION_MAX) {
            $errors['description'] = t('movements.errors.too_long', ['max' => self::DESCRIPTION_MAX]);
        }
        [$tags, $tagError] = self::tags($in['tags'] ?? []);
        if ($tagError !== null) {
            $errors['tags'] = $tagError;
        }

        $accounts = new AccountRepository();
        $entries = [];

        if (in_array($type, self::PAIRED, true)) {
            $from = self::account($accounts, $userId, $in['from_account_id'] ?? null, $keep['accounts']);
            $to = self::account($accounts, $userId, $in['to_account_id'] ?? null, $keep['accounts']);
            if ($from === null) {
                $errors['from_account_id'] = t('movements.errors.account');
            }
            if ($to === null) {
                $errors['to_account_id'] = t('movements.errors.account');
            } elseif ($from !== null && (int) $from['id'] === (int) $to['id']) {
                $errors['to_account_id'] = t('movements.errors.same_account');
            }

            $amount = $from === null ? null : self::amount($in['amount'] ?? '', $from, 'amount', $errors);
            $toRaw = trim((string) ($in['to_amount'] ?? ''));
            if ($type === 'transfer' && $toRaw === '') {
                $toRaw = (string) ($amount ?? '');
            }
            $toAmount = $to === null ? null : self::amount($toRaw, $to, 'to_amount', $errors);

            if ($from !== null && $to !== null && !isset($errors['to_account_id'])) {
                $same = $from['currency_code'] === $to['currency_code'];
                if ($type === 'transfer' && !$same) {
                    $errors['to_account_id'] = t('movements.errors.transfer_currency');
                } elseif ($type !== 'transfer' && $same) {
                    $errors['to_account_id'] = t('movements.errors.needs_two_currencies');
                } elseif ($type === 'trade' && $from['currency_type'] === 'fiat' && $to['currency_type'] === 'fiat') {
                    $errors['to_account_id'] = t('movements.errors.trade_crypto');
                }
            }
            if ($type === 'transfer' && $amount !== null && $toAmount !== null && !Decimal::equals($amount, $toAmount)) {
                $errors['to_amount'] = t('movements.errors.transfer_amount');
            }

            $fee = null;
            $feeRaw = trim((string) ($in['fee'] ?? ''));
            if ($feeRaw !== '' && $from !== null && !Decimal::isZero(Decimal::normalize($feeRaw) ?? '1')) {
                $fee = self::amount($feeRaw, $from, 'fee', $errors);
            }

            if ($errors === [] && $amount !== null && $toAmount !== null) {
                $entries[] = self::entry($from, Decimal::negate($amount), null, 'main');
                $entries[] = self::entry($to, $toAmount, null, 'counter');
                if ($fee !== null) {
                    $entries[] = self::entry($from, Decimal::negate($fee), self::feeCategory($userId), 'fee');
                }
            }
        } else {
            $account = self::account($accounts, $userId, $in['account_id'] ?? null, $keep['accounts']);
            if ($account === null) {
                $errors['account_id'] = t('movements.errors.account');
            }
            $amount = $account === null ? null : self::amount($in['amount'] ?? '', $account, 'amount', $errors);

            // A balance adjustment is not spending or income of any kind: its category is optional.
            $categoryId = $in['category_id'] ?? null;
            $uncategorised = ($in['adjustment'] ?? '') === 'rounding' && ($categoryId === null || $categoryId === '' || $categoryId === 0);
            $category = $uncategorised ? null : self::category($userId, $categoryId, $type, $keep['category']);
            if ($category === null && !$uncategorised) {
                $errors['category_id'] = t('movements.errors.category');
            }

            $op['merchant'] = Text::clean($in['merchant'] ?? '');
            if (Text::length($op['merchant']) > self::MERCHANT_MAX) {
                $errors['merchant'] = t('movements.errors.too_long', ['max' => self::MERCHANT_MAX]);
            }
            $note = trim(str_replace("\r\n", "\n", (string) ($in['note'] ?? '')));
            $op['note'] = $note === '' ? null : $note;
            if ($note !== '' && Text::length($note) > self::NOTE_MAX) {
                $errors['note'] = t('movements.errors.too_long', ['max' => self::NOTE_MAX]);
            }

            $adjustment = (string) ($in['adjustment'] ?? '');
            if ($adjustment !== '') {
                if (!array_key_exists($adjustment, self::ADJUSTMENTS)) {
                    $errors['adjustment'] = t('movements.errors.adjustment');
                } elseif (self::ADJUSTMENTS[$adjustment] !== null && self::ADJUSTMENTS[$adjustment] !== $type) {
                    $errors['adjustment'] = t('movements.errors.adjustment_direction');
                } else {
                    $op['adjustment'] = $adjustment;
                }
            }

            $cardId = $in['card_id'] ?? null;
            if ($cardId !== null && $cardId !== '' && $cardId !== 0) {
                $card = self::card($userId, $cardId, $keep['card']);
                if ($card === null) {
                    $errors['card_id'] = t('movements.errors.card');
                } elseif ($account !== null && (int) $card['account_id'] !== (int) $account['id']) {
                    $errors['card_id'] = t('movements.errors.card_account');
                } else {
                    $op['card_id'] = (int) $card['id'];
                }
            }

            if ($errors === [] && $amount !== null) {
                $signed = $type === 'expense' ? Decimal::negate($amount) : $amount;
                $entries[] = self::entry($account, $signed, $category === null ? null : (int) $category['id'], 'main');
            }
        }

        if ($errors !== []) {
            return [null, $errors];
        }
        return [['operation' => $op, 'entries' => $entries, 'tags' => $tags], []];
    }

    /**
     * References the edited movement already uses: still valid if archived.
     *
     * @param array<string, mixed>|null $existing
     * @return array{accounts: list<int>, category: ?int, card: ?int}
     */
    private static function keptReferences(?array $existing): array
    {
        if ($existing === null) {
            return ['accounts' => [], 'category' => null, 'card' => null];
        }
        $main = array_values(array_filter($existing['entries'], static fn ($e) => $e['role'] === 'main'))[0] ?? null;
        return [
            'accounts' => array_map(static fn ($e) => (int) $e['account_id'], $existing['entries']),
            'category' => $main !== null && $main['category_id'] !== null ? (int) $main['category_id'] : null,
            'card'     => $existing['card_id'] !== null ? (int) $existing['card_id'] : null,
        ];
    }

    /** @param list<int> $keep @return array<string, mixed>|null */
    private static function account(AccountRepository $repo, int $userId, mixed $id, array $keep): ?array
    {
        $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            return null;
        }
        $account = $repo->findPlain($userId, $id);
        if ($account === null || ($account['archived_at'] !== null && !in_array($id, $keep, true))) {
            return null;
        }
        return $account;
    }

    /** @return array<string, mixed>|null a category of the right kind */
    private static function category(int $userId, mixed $id, string $kind, ?int $keep): ?array
    {
        $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            return null;
        }
        $category = (new CategoryRepository())->find($userId, $id);
        if ($category === null || $category['kind'] !== $kind || ($category['archived_at'] !== null && $id !== $keep)) {
            return null;
        }
        return $category;
    }

    /** @return array<string, mixed>|null */
    private static function card(int $userId, mixed $id, ?int $keep): ?array
    {
        $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            return null;
        }
        $card = (new CardRepository())->find($userId, $id);
        if ($card === null || ($card['archived_at'] !== null && $id !== $keep)) {
            return null;
        }
        return $card;
    }

    /**
     * A positive amount within the account currency's decimals.
     *
     * @param array<string, mixed> $account
     * @param array<string, string> $errors
     */
    private static function amount(mixed $raw, array $account, string $field, array &$errors): ?string
    {
        $value = Decimal::normalize(trim((string) $raw));
        if ($value === null || !Decimal::isPositive($value)) {
            $errors[$field] = t('movements.errors.amount');
            return null;
        }
        if (Decimal::scale($value) > (int) $account['decimals']) {
            $errors[$field] = t('accounts.errors.amount_decimals', ['code' => $account['currency_code'], 'decimals' => (int) $account['decimals']]);
            return null;
        }
        return $value;
    }

    /** @param array<string, mixed> $account @return array<string, mixed> */
    private static function entry(array $account, string $amount, ?int $categoryId, string $role): array
    {
        return [
            'account_id'    => (int) $account['id'],
            'currency_code' => (string) $account['currency_code'],
            'amount'        => $amount,
            'category_id'   => $categoryId,
            'role'          => $role,
        ];
    }

    private static function feeCategory(int $userId): ?int
    {
        foreach ((new CategoryRepository())->forUser($userId, 'expense') as $c) {
            if ($c['name'] === self::FEE_CATEGORY) {
                return (int) $c['id'];
            }
        }
        return null;
    }

    /**
     * Tags from a list or a comma-separated string: cleaned, de-duplicated
     * (ignoring case), at most TAGS_MAX of at most TAG_MAX characters.
     *
     * @return array{0: list<string>, 1: ?string}
     */
    private static function tags(mixed $raw): array
    {
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);
        $tags = [];
        foreach ($parts as $part) {
            $tag = ltrim(Text::clean(is_scalar($part) ? (string) $part : ''), '#');
            if ($tag === '') {
                continue;
            }
            if (Text::length($tag) > self::TAG_MAX) {
                return [[], t('movements.errors.tag_long', ['max' => self::TAG_MAX])];
            }
            $tags[strtolower($tag)] ??= $tag;
        }
        if (count($tags) > self::TAGS_MAX) {
            return [[], t('movements.errors.tags_many', ['max' => self::TAGS_MAX])];
        }
        return [array_values($tags), null];
    }
}
