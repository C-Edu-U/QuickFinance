<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\AccountRepository;
use App\Repositories\CurrencyRepository;
use App\Repositories\ReconciliationRepository;
use App\Support\Decimal;
use PDO;

/**
 * Where each active account stands against the last balance the user
 * confirmed for it. The difference is recomputed from the ledger every time
 * (actual − recorded at the end of the check's day), so recording a missing
 * movement closes it just as a balance adjustment does.
 *
 *   never   no balance checked yet
 *   ok      the ledger matches the last check (to the currency's decimals)
 *   gap     it does not: something is missing, or changed after the check
 */
final class ReconcileReport
{
    /** @var list<array{code: string, name: string, accounts: list<array<string, mixed>>}> active accounts per currency, in the user's currency order */
    public array $groups = [];
    /** @var list<array<string, mixed>> recent checks, newest first */
    public array $history = [];
    public int $accounts = 0;
    public int $matching = 0;
    public int $never = 0;
    /** Open differences in the base currency (their size, whatever the sign); null part when a rate is missing. */
    public float $openBase = 0.0;
    /** @var array<string, int> currency => accounts with an open difference */
    public array $openByCurrency = [];
    public ?string $lastCheck = null;

    private PDO $db;

    public function __construct(private int $userId, private Valuation $valuation, ?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /**
     * @param int $historyLimit  recent checks to load; 0 when only the status of accounts is needed
     * @param list<array<string, mixed>>|null $accounts  the active accounts, when the caller already has them
     */
    public function build(int $historyLimit = 30, ?array $accounts = null): self
    {
        $latest = (new ReconciliationRepository($this->db))->latestByAccount($this->userId);
        $currencies = (new CurrencyRepository())->forUser($this->userId);
        $order = array_flip(array_column($currencies, 'code'));
        $names = array_column($currencies, 'name', 'code');

        $byCurrency = [];
        foreach ($accounts ?? (new AccountRepository($this->db))->forUser($this->userId) as $a) {
            $code = (string) $a['currency_code'];
            $decimals = (int) $a['decimals'];
            $check = $latest[(int) $a['id']] ?? null;
            $gap = $check === null ? null : Decimal::round((string) $check['gap'], $decimals);
            $status = $check === null ? 'never' : (Decimal::isZero($gap) ? 'ok' : 'gap');
            $row = $a + ['check' => $check, 'gap' => $gap, 'status' => $status, 'gap_base' => null];
            if ($status === 'gap') {
                $row['gap_base'] = $this->valuation->toBase($gap, $code, $this->valuation->today);
                $this->openBase += abs($row['gap_base'] ?? 0.0);
                $this->openByCurrency[$code] = ($this->openByCurrency[$code] ?? 0) + 1;
            }
            $this->accounts++;
            $this->matching += $status === 'ok' ? 1 : 0;
            $this->never += $status === 'never' ? 1 : 0;
            if ($check !== null && ($this->lastCheck === null || $check['checked_on'] > $this->lastCheck)) {
                $this->lastCheck = (string) $check['checked_on'];
            }
            $byCurrency[$code][] = $row;
        }
        uksort($byCurrency, static fn (string $a, string $b) => ($order[$a] ?? 999) <=> ($order[$b] ?? 999) ?: strcmp($a, $b));
        foreach ($byCurrency as $code => $rows) {
            $this->groups[] = ['code' => $code, 'name' => (string) ($names[$code] ?? $code), 'accounts' => $rows];
        }
        if ($historyLimit > 0) {
            $this->history = (new ReconciliationRepository($this->db))->history($this->userId, $historyLimit);
        }
        return $this;
    }

    public function open(): int
    {
        return array_sum($this->openByCurrency);
    }

    /** @return array<int, array<string, mixed>> account rows (with status, check and gap) by account id */
    public function byAccount(): array
    {
        $out = [];
        foreach ($this->groups as $g) {
            foreach ($g['accounts'] as $a) {
                $out[(int) $a['id']] = $a;
            }
        }
        return $out;
    }
}
