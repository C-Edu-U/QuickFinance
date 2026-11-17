<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use DateTimeImmutable;
use PDO;

/**
 * The Currencies page's numbers for one month, for the accounts counted in
 * net worth. Native amounts are exact (summed by the database); base-currency
 * figures are derived through the Valuation (each flow at its own day's rate).
 *
 * Exchange-rate effect: how much the holdings' value in the base currency
 * changed because rates moved, not because money came in or went out:
 *   value at the end − value at the start − every flow in between
 * (a flow is a movement, or an account opened during the month).
 */
final class CurrencyReport
{
    /** @var array<string, array{code: string, decimals: int, type: string, name: string, balance: string, in: string, out: string, value: ?float}> */
    public array $currencies = [];
    public float $total = 0.0;
    public ?float $fxEffect = null;
    public float $converted = 0.0;
    public float $fees = 0.0;
    public int $conversions = 0;
    /** @var list<array<string, mixed>> recent conversions with market comparison */
    public array $recent = [];

    private PDO $db;
    /** @var array<string, array<string, string>> balances per currency, by day (read once each) */
    private array $balances = [];

    public function __construct(private int $userId, private Valuation $valuation, private string $from, private string $to, ?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    public function build(): self
    {
        $this->holdings();
        $this->fxEffect = $this->effect();
        $this->conversions();
        return $this;
    }

    /** Only the balances per currency (the Overview needs no conversions). */
    public function buildHoldings(): self
    {
        $this->holdings();
        return $this;
    }

    /**
     * Value of the net-worth accounts at the end of $date, at that day's
     * rates; null when a rate is missing.
     */
    public function valueOn(string $date): ?float
    {
        $rateDate = min($date, $this->valuation->today);
        $sum = 0.0;
        foreach ($this->balancesOn($date) as $code => $amount) {
            $v = $this->valuation->toBase($amount, $code, $rateDate);
            if ($v === null) {
                return null;
            }
            $sum += $v;
        }
        return $sum;
    }

    /** Balance per currency at the end of the period, and its flows in the period. */
    private function holdings(): void
    {
        $end = $this->balancesOn($this->to);
        $stmt = $this->db->prepare(
            'SELECT e.currency_code,
                    SUM(CASE WHEN e.amount > 0 THEN e.amount ELSE 0 END) AS money_in,
                    SUM(CASE WHEN e.amount < 0 THEN -e.amount ELSE 0 END) AS money_out
             FROM entries e JOIN operations o ON o.id = e.operation_id
             JOIN accounts a ON a.id = e.account_id
             WHERE e.user_id = ? AND a.include_in_net_worth = 1 AND a.archived_at IS NULL AND o.occurred_on BETWEEN ? AND ?
             GROUP BY e.currency_code'
        );
        $stmt->execute([$this->userId, $this->from, $this->to]);
        $flows = [];
        foreach ($stmt->fetchAll() as $f) {
            $flows[$f['currency_code']] = $f;
        }

        $meta = $this->db->query('SELECT code, name, decimals, type, position FROM currencies ORDER BY position')->fetchAll(PDO::FETCH_UNIQUE);
        $valueDate = min($this->to, $this->valuation->today);
        foreach ($meta as $code => $c) {
            if (!isset($end[$code]) && !isset($flows[$code])) {
                continue;
            }
            $balance = $end[$code] ?? '0';
            $value = $this->valuation->toBase($balance, $code, $valueDate);
            $this->currencies[$code] = [
                'code' => $code, 'name' => $c['name'], 'decimals' => (int) $c['decimals'], 'type' => $c['type'],
                'balance' => $balance, 'in' => (string) ($flows[$code]['money_in'] ?? '0'), 'out' => (string) ($flows[$code]['money_out'] ?? '0'),
                'value' => $value,
            ];
            $this->total += $value ?? 0.0;
        }
    }

    /** Value change from rates alone over the period, or null when a rate is missing. */
    private function effect(): ?float
    {
        $start = $this->valueOn((new DateTimeImmutable($this->from))->modify('-1 day')->format('Y-m-d'));
        $end = $this->valueOn($this->to);
        if ($start === null || $end === null) {
            return null;
        }

        // Flows: every entry in the period at its own day's rate, plus accounts opened in the period.
        $stmt = $this->db->prepare(
            'SELECT o.occurred_on AS day, e.currency_code, SUM(e.amount) AS total
             FROM entries e JOIN operations o ON o.id = e.operation_id JOIN accounts a ON a.id = e.account_id
             WHERE e.user_id = ? AND a.include_in_net_worth = 1 AND a.archived_at IS NULL AND o.occurred_on BETWEEN ? AND ?
             GROUP BY o.occurred_on, e.currency_code
             UNION ALL
             SELECT opening_date, currency_code, SUM(opening_balance)
             FROM accounts WHERE user_id = ? AND include_in_net_worth = 1 AND archived_at IS NULL AND opening_date BETWEEN ? AND ?
             GROUP BY opening_date, currency_code'
        );
        $stmt->execute([$this->userId, $this->from, $this->to, $this->userId, $this->from, $this->to]);
        $flows = 0.0;
        foreach ($stmt->fetchAll() as $f) {
            $v = $this->valuation->toBase((string) $f['total'], (string) $f['currency_code'], (string) $f['day']);
            if ($v === null) {
                return null;
            }
            $flows += $v;
        }
        return $end - $start - $flows;
    }

    /** Volume and fees of conversions and trades in the period, and the latest ones with their spread. */
    private function conversions(): void
    {
        $stmt = $this->db->prepare(
            "SELECT o.id, o.type, o.occurred_on, o.description,
                    m.amount, m.currency_code, x.amount AS to_amount, x.currency_code AS to_currency_code,
                    xc.decimals AS to_decimals, mc.decimals, f.amount AS fee_amount
             FROM operations o
             JOIN entries m ON m.operation_id = o.id AND m.role = 'main'
             JOIN entries x ON x.operation_id = o.id AND x.role = 'counter'
             JOIN currencies mc ON mc.code = m.currency_code
             JOIN currencies xc ON xc.code = x.currency_code
             LEFT JOIN entries f ON f.operation_id = o.id AND f.role = 'fee'
             WHERE o.user_id = ? AND o.type IN ('conversion','trade') AND o.occurred_on <= ?
             ORDER BY o.occurred_on DESC, o.id DESC"
        );
        $stmt->execute([$this->userId, $this->to]);
        foreach ($stmt->fetchAll() as $r) {
            $day = (string) $r['occurred_on'];
            $out = ltrim((string) $r['amount'], '-');
            if ($day >= $this->from) {
                $this->conversions++;
                $this->converted += $this->valuation->toBase($out, (string) $r['currency_code'], $day) ?? 0.0;
                if ($r['fee_amount'] !== null) {
                    $this->fees += $this->valuation->toBase(ltrim((string) $r['fee_amount'], '-'), (string) $r['currency_code'], $day) ?? 0.0;
                }
            }
            if (count($this->recent) < 8) {
                $applied = (float) $r['to_amount'] / max((float) $out, 1e-18);
                $market = $this->valuation->rates->rate((string) $r['currency_code'], (string) $r['to_currency_code'], $day);
                // Cost: what the market would have given, minus what arrived, in the base currency.
                $cost = $market === null ? null
                    : $this->valuation->toBase(Valuation::fixed((float) $out * $market - (float) $r['to_amount'], 8), (string) $r['to_currency_code'], $day);
                $this->recent[] = $r + [
                    'applied' => $applied,
                    'market'  => $market,
                    'spread'  => $market !== null && $market > 0 ? ($applied - $market) / $market * 100 : null,
                    'cost'    => $cost,
                ];
            }
        }
    }

    /**
     * Exact balance per currency at the end of $date, for net-worth accounts:
     * opening balances already in place plus entries up to that day.
     *
     * @return array<string, string>
     */
    private function balancesOn(string $date): array
    {
        if (isset($this->balances[$date])) {
            return $this->balances[$date];
        }
        $stmt = $this->db->prepare(
            'SELECT currency_code, SUM(total) AS total FROM (
                SELECT currency_code, SUM(opening_balance) AS total FROM accounts
                 WHERE user_id = ? AND include_in_net_worth = 1 AND archived_at IS NULL AND opening_date <= ?
                 GROUP BY currency_code
                UNION ALL
                SELECT e.currency_code, SUM(e.amount) FROM entries e
                  JOIN operations o ON o.id = e.operation_id JOIN accounts a ON a.id = e.account_id
                 WHERE e.user_id = ? AND a.include_in_net_worth = 1 AND a.archived_at IS NULL AND o.occurred_on <= ?
                 GROUP BY e.currency_code
             ) t GROUP BY currency_code'
        );
        $stmt->execute([$this->userId, $date, $this->userId, $date]);
        return $this->balances[$date] = array_map('strval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }
}
