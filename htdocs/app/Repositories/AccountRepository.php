<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Accounts belong to one user; every query filters on user_id. Each row
 * comes with its currency's decimals and type so amounts can be shown
 * exactly. opening_balance is a DECIMAL string: never cast it to float.
 */
final class AccountRepository
{
    /** balance = opening balance + the account's entries, summed exactly by the database. */
    private const SELECT = 'SELECT a.*, c.decimals, c.type AS currency_type, c.symbol,
                                   a.opening_balance + COALESCE(s.total, 0) AS balance, COALESCE(s.movements, 0) AS movements
                            FROM accounts a
                            JOIN currencies c ON c.code = a.currency_code
                            LEFT JOIN (SELECT account_id, SUM(amount) AS total, COUNT(DISTINCT operation_id) AS movements
                                         FROM entries WHERE user_id = ? GROUP BY account_id) s ON s.account_id = a.id';

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /** @return list<array<string, mixed>> */
    public function forUser(int $userId, bool $archived = false): array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE a.user_id = ? AND a.archived_at IS ' . ($archived ? 'NOT NULL' : 'NULL')
            . ' ORDER BY a.position, a.name');
        $stmt->execute([$userId, $userId]);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function find(int $userId, int $id): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE a.user_id = ? AND a.id = ?');
        $stmt->execute([$userId, $userId, $id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * One account without its balance: what validating a movement needs,
     * without adding up every entry of the user.
     *
     * @return array<string, mixed>|null
     */
    public function findPlain(int $userId, int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT a.*, c.decimals, c.type AS currency_type, c.symbol
               FROM accounts a JOIN currencies c ON c.code = a.currency_code
              WHERE a.user_id = ? AND a.id = ?'
        );
        $stmt->execute([$userId, $id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Balance per currency of the active accounts. Exact: the database adds
     * the DECIMAL values, PHP only receives the strings.
     *
     * @return list<array{currency_code: string, decimals: int, symbol: string, total: string, accounts: int}>
     */
    public function totalsByCurrency(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT a.currency_code, c.decimals, c.symbol,
                    SUM(a.opening_balance + COALESCE(s.total, 0)) AS total, COUNT(*) AS accounts
             FROM accounts a
             JOIN currencies c ON c.code = a.currency_code
             LEFT JOIN (SELECT account_id, SUM(amount) AS total FROM entries WHERE user_id = ? GROUP BY account_id) s
                    ON s.account_id = a.id
             WHERE a.user_id = ? AND a.archived_at IS NULL
             GROUP BY a.currency_code, c.decimals, c.symbol, c.position
             ORDER BY c.position'
        );
        $stmt->execute([$userId, $userId]);
        return $stmt->fetchAll();
    }

    /** @return list<string> currency codes used by any of the user's accounts, archived included */
    public function currenciesInUse(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT DISTINCT currency_code FROM accounts WHERE user_id = ?');
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function nameTaken(int $userId, string $name, ?int $exceptId = null): bool
    {
        $stmt = $this->db->prepare('SELECT id FROM accounts WHERE user_id = ? AND name = ?');
        $stmt->execute([$userId, $name]);
        $id = $stmt->fetchColumn();
        return $id !== false && (int) $id !== $exceptId;
    }

    /** @param array<string, mixed> $data  validated by AccountInput */
    public function create(int $userId, array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO accounts (user_id, name, kind, currency_code, opening_balance, opening_date, last4, include_in_net_worth, position)
             SELECT ?, ?, ?, ?, ?, ?, ?, ?, COALESCE(MAX(position), 0) + 1 FROM accounts WHERE user_id = ?'
        );
        $stmt->execute([
            $userId, $data['name'], $data['kind'], $data['currency_code'], $data['opening_balance'],
            $data['opening_date'], $data['last4'], $data['include_in_net_worth'], $userId,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public function update(int $userId, int $id, array $data): void
    {
        $this->db->prepare(
            'UPDATE accounts SET name = ?, kind = ?, currency_code = ?, opening_balance = ?, opening_date = ?,
                    last4 = ?, include_in_net_worth = ?
             WHERE user_id = ? AND id = ?'
        )->execute([
            $data['name'], $data['kind'], $data['currency_code'], $data['opening_balance'], $data['opening_date'],
            $data['last4'], $data['include_in_net_worth'], $userId, $id,
        ]);
    }

    public function archive(int $userId, int $id): void
    {
        $this->db->prepare('UPDATE accounts SET archived_at = UTC_TIMESTAMP() WHERE user_id = ? AND id = ? AND archived_at IS NULL')
            ->execute([$userId, $id]);
    }

    public function restore(int $userId, int $id): void
    {
        $this->db->prepare('UPDATE accounts SET archived_at = NULL WHERE user_id = ? AND id = ?')->execute([$userId, $id]);
    }

    public function delete(int $userId, int $id): void
    {
        $this->db->prepare('DELETE FROM accounts WHERE user_id = ? AND id = ?')->execute([$userId, $id]);
    }

    public function cardCount(int $userId, int $id): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM cards WHERE user_id = ? AND account_id = ?');
        $stmt->execute([$userId, $id]);
        return (int) $stmt->fetchColumn();
    }

    /** Whether any movement uses the account; used ones can only be archived and keep their currency. */
    public function isInUse(int $userId, int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM entries WHERE user_id = ? AND account_id = ? LIMIT 1');
        $stmt->execute([$userId, $id]);
        return $stmt->fetchColumn() !== false;
    }
}
