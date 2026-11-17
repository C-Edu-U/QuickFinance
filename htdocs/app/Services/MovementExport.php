<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\OperationRepository;
use App\Support\Csv;
use App\Support\Decimal;

/**
 * Movements as a CSV file, one row per movement, newest first, with the
 * same filters as the Transactions page.
 *
 * The file is meant to be read back: amounts are plain numbers with a point
 * (the account's own currency, signed: money out is negative), dates are
 * YYYY-MM-DD, type and adjustment use their fixed names, and the importer
 * recognises every column. The value in the base currency is for reading
 * in a spreadsheet only; the importer ignores it.
 */
final class MovementExport
{
    /** Column keys, in file order. */
    public const COLUMNS = [
        'date', 'type', 'account', 'amount', 'currency', 'to_account', 'to_amount', 'to_currency', 'fee',
        'category', 'description', 'merchant', 'tags', 'note', 'adjustment', 'excluded', 'value',
    ];

    private const CHUNK = 500;

    public function __construct(private OperationRepository $operations = new OperationRepository())
    {
    }

    /** @return list<string> header labels */
    public static function headers(string $base): array
    {
        return array_map(static fn (string $k): string => t('export.columns.' . $k, ['base' => $base]), self::COLUMNS);
    }

    public function csv(int $userId, TransactionFilters $filters, string $today, Valuation $valuation): string
    {
        $out = Csv::BOM . Csv::line(self::headers($valuation->base));
        for ($offset = 0; ; $offset += self::CHUNK) {
            $rows = $this->operations->search($userId, $filters, $today, self::CHUNK, $offset);
            foreach ($rows as $row) {
                $out .= Csv::line(self::cells($row, $valuation));
            }
            if (count($rows) < self::CHUNK) {
                return $out;
            }
        }
    }

    /**
     * @param array<string, mixed> $row  OperationRepository list row
     * @return list<string>
     */
    public static function cells(array $row, Valuation $valuation): array
    {
        $decimals = (int) $row['decimals'];
        $paired = $row['to_account_id'] !== null;
        $value = $valuation->toBase((string) $row['amount'], (string) $row['currency_code'], (string) $row['occurred_on']);

        return [
            (string) $row['occurred_on'],
            (string) $row['type'],
            Csv::text((string) $row['account_name']),
            Decimal::round((string) $row['amount'], $decimals),
            (string) $row['currency_code'],
            $paired ? Csv::text((string) $row['to_account_name']) : '',
            $paired ? Decimal::round((string) $row['to_amount'], (int) $row['to_decimals']) : '',
            $paired ? (string) $row['to_currency_code'] : '',
            $row['fee_amount'] !== null ? Decimal::round(Decimal::negate((string) $row['fee_amount']), $decimals) : '',
            Csv::text((string) ($row['category_name'] ?? '')),
            Csv::text((string) $row['description']),
            Csv::text((string) $row['merchant']),
            Csv::text(str_replace(',', ', ', (string) ($row['tags'] ?? ''))),
            Csv::text((string) ($row['note'] ?? '')),
            (string) ($row['adjustment'] ?? ''),
            (int) $row['exclude_from_stats'] === 1 ? 'yes' : '',
            $value === null ? '' : Valuation::fixed($value, $valuation->decimals),
        ];
    }
}
