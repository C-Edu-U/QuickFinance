<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Balance checks of accounts. Every method takes the user id first and every
 * query filters on it. Balances and differences are computed by the database
 * on the DECIMAL values, so they are exact strings: never floats.
 *
 * The recorded balance of an account at the end of a day is its opening
 * balance (once opened) plus every entry dated that day or earlier.
 */
final class ReconciliationRepository
{
    /** Recorded balance of account a at the end of the day given by the expression $day. */
    private const RECORDED = "((CASE WHEN a.opening_date <= %1\$s THEN a.opening_balance ELSE 0 END)
        + COALESCE((SELECT SUM(e.amount) FROM entries e JOIN operations o ON o.id = e.operation_id AND o.user_id = e.user_id
                    WHERE e.user_id = a.user_id AND e.account_id = a.id AND o.occurred_on <= %1\$s), 0))";

    /** Movements of account a dated after the day $day. */
    private const SINCE = "(SELECT COUNT(DISTINCT e.operation_id) FROM entries e JOIN operations o ON o.id = e.operation_id AND o.user_id = e.user_id
                    WHERE e.user_id = a.user_id AND e.account_id = a.id AND o.occurred_on > %1\$s)";

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /** The ledger's balance of one of the user's accounts at the end of $date, or null if there is no such account. */
    public function recordedOn(int $userId, int $accountId, string $date): ?string
    {
        $stmt = $this->db->prepare('SELECT ' . sprintf(self::RECORDED, '?') . ' FROM accounts a WHERE a.user_id = ? AND a.id = ?');
        $stmt->execute([$date, $date, $userId, $accountId]);
        $value = $stmt->fetchColumn();
        return $value === false ? null : (string) $value;
    }

    /**
     * The latest check of each account that has one, with the difference as
     * the ledger stands now (actual − recorded on that day) and the number of
     * movements dated after it.
     *
     * @return array<int, array<string, mixed>> by account id
     */
    public function latestByAccount(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, ' . sprintf(self::RECORDED, 'r.checked_on') . ' AS recorded_now,
                    r.actual - ' . sprintf(self::RECORDED, 'r.checked_on') . ' AS gap, ' . sprintf(self::SINCE, 'r.checked_on') . ' AS since
             FROM reconciliations r JOIN accounts a ON a.id = r.account_id AND a.user_id = r.user_id
             WHERE r.user_id = ? AND r.id = (SELECT r2.id FROM reconciliations r2 WHERE r2.user_id = r.user_id AND r2.account_id = r.account_id
                                             ORDER BY r2.checked_on DESC, r2.id DESC LIMIT 1)'
        );
        $stmt->execute([$userId]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['account_id']] = $row;
        }
        return $out;
    }

    /**
     * Checks, newest first, with their account.
     *
     * @return list<array<string, mixed>>
     */
    public function history(int $userId, int $limit = 50, ?int $accountId = null): array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, r.actual - r.recorded AS difference, a.name AS account_name, a.currency_code, c.decimals
             FROM reconciliations r
             JOIN accounts a ON a.id = r.account_id AND a.user_id = r.user_id
             JOIN currencies c ON c.code = a.currency_code
             WHERE r.user_id = ?' . ($accountId !== null ? ' AND r.account_id = ?' : '') . '
             ORDER BY r.checked_on DESC, r.id DESC LIMIT ' . max(1, $limit)
        );
        $stmt->execute($accountId !== null ? [$userId, $accountId] : [$userId]);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function find(int $userId, int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM reconciliations WHERE user_id = ? AND id = ?');
        $stmt->execute([$userId, $id]);
        return $stmt->fetch() ?: null;
    }

    /** Whether this is the account's latest check (only that one can still be adjusted). */
    public function isLatest(int $userId, array $check): bool
    {
        $latest = $this->latestByAccount($userId)[(int) $check['account_id']] ?? null;
        return $latest !== null && (int) $latest['id'] === (int) $check['id'];
    }

    /** @param array{account_id: int, checked_on: string, actual: string, recorded: string} $data */
    public function create(int $userId, array $data): int
    {
        $this->db->prepare('INSERT INTO reconciliations (user_id, account_id, checked_on, actual, recorded) VALUES (?, ?, ?, ?, ?)')
            ->execute([$userId, $data['account_id'], $data['checked_on'], $data['actual'], $data['recorded']]);
        return (int) $this->db->lastInsertId();
    }

    /** Links the balance adjustment that closed the difference. */
    public function setOperation(int $userId, int $id, int $operationId): void
    {
        $this->db->prepare('UPDATE reconciliations SET operation_id = ? WHERE user_id = ? AND id = ?')->execute([$operationId, $userId, $id]);
    }

    public function delete(int $userId, int $id): void
    {
        $this->db->prepare('DELETE FROM reconciliations WHERE user_id = ? AND id = ?')->execute([$userId, $id]);
    }
}
