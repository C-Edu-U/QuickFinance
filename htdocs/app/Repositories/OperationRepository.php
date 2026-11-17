<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Services\TransactionFilters;
use PDO;

/**
 * Operations and their entries. Reads always filter on user_id; writes are
 * only called by the Ledger service, inside its transaction, after it has
 * checked that every account, category and card belongs to the user.
 */
final class OperationRepository
{
    /** Joins shared by the list and its count: main side, counter side, fee, category. */
    private const LIST_FROM = <<<'SQL'
          FROM operations o
          JOIN entries m     ON m.operation_id = o.id AND m.role = 'main'
          JOIN accounts ma   ON ma.id = m.account_id
          JOIN currencies mc ON mc.code = m.currency_code
          LEFT JOIN categories c ON c.id = m.category_id
          LEFT JOIN entries x    ON x.operation_id = o.id AND x.role = 'counter'
          LEFT JOIN accounts xa  ON xa.id = x.account_id
          LEFT JOIN currencies xc ON xc.code = x.currency_code
          LEFT JOIN entries f    ON f.operation_id = o.id AND f.role = 'fee'
        SQL;

    /**
     * One row per operation, ready for a list. STRAIGHT_JOIN keeps operations
     * first: read newest first from (user_id, occurred_on, id), the page stops
     * after LIMIT rows. Left to itself the optimizer may start from accounts
     * and sort every movement of the user to keep fifty.
     */
    private const LIST_SELECT = <<<'SQL'
        SELECT STRAIGHT_JOIN o.id, o.type, o.occurred_on, o.description, o.merchant, o.note, o.adjustment, o.card_id, o.exclude_from_stats,
               o.created_at, o.updated_at,
               m.account_id, ma.name AS account_name, m.amount, m.currency_code, mc.decimals,
               c.id AS category_id, c.name AS category_name, c.color AS category_color, c.icon AS category_icon,
               x.account_id AS to_account_id, xa.name AS to_account_name, x.amount AS to_amount,
               x.currency_code AS to_currency_code, xc.decimals AS to_decimals,
               f.amount AS fee_amount,
               (SELECT GROUP_CONCAT(t.name ORDER BY t.name SEPARATOR ',')
                  FROM operation_tags ot JOIN tags t ON t.id = ot.tag_id
                 WHERE ot.operation_id = o.id) AS tags
        SQL . "\n" . self::LIST_FROM;

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    public function db(): PDO
    {
        return $this->db;
    }

    /** @return list<array<string, mixed>> newest first */
    public function page(int $userId, int $limit, int $offset): array
    {
        $stmt = $this->db->prepare(self::LIST_SELECT . ' WHERE o.user_id = ? ORDER BY o.occurred_on DESC, o.id DESC LIMIT ? OFFSET ?');
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function count(int $userId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM operations WHERE user_id = ?');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Filtered page, newest first. The user filter always comes first, so ids
     * of another user's accounts or categories simply match nothing.
     *
     * @return list<array<string, mixed>>
     */
    public function search(int $userId, TransactionFilters $f, string $today, int $limit, int $offset): array
    {
        [$where, $params] = $this->where($userId, $f, $today);
        $stmt = $this->db->prepare(self::LIST_SELECT . " WHERE {$where} ORDER BY o.occurred_on DESC, o.id DESC LIMIT ? OFFSET ?");
        $i = 1;
        foreach ($params as $p) {
            $stmt->bindValue($i++, $p, is_int($p) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue($i++, $limit, PDO::PARAM_INT);
        $stmt->bindValue($i, $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function countFiltered(int $userId, TransactionFilters $f, string $today): int
    {
        [$where, $params] = $this->where($userId, $f, $today);
        $stmt = $this->db->prepare('SELECT COUNT(*) ' . self::LIST_FROM . " WHERE {$where}");
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Signed sums of the filtered movements' entries, per day, type, role
     * and currency (exact DECIMAL strings), for period totals and day nets.
     *
     * @return list<array{occurred_on: string, type: string, exclude_from_stats: int, role: string, currency_code: string, total: string}>
     */
    public function sumsByDay(int $userId, TransactionFilters $f, string $today): array
    {
        [$where, $params] = $this->where($userId, $f, $today);
        $stmt = $this->db->prepare(
            'SELECT o.occurred_on, o.type, o.exclude_from_stats, e.role, e.currency_code, SUM(e.amount) AS total '
            . self::LIST_FROM . ' JOIN entries e ON e.operation_id = o.id AND e.user_id = o.user_id'
            . " WHERE {$where} GROUP BY o.occurred_on, o.type, o.exclude_from_stats, e.role, e.currency_code"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array{0: string, 1: list<int|string>} */
    private function where(int $userId, TransactionFilters $f, string $today): array
    {
        $sql = ['o.user_id = ?'];
        $params = [$userId];
        $in = static fn (array $values): string => implode(',', array_fill(0, count($values), '?'));

        if ($f->q !== '') {
            // Escape LIKE wildcards so "%" and "_" are searched literally.
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f->q) . '%';
            $sql[] = '(o.description LIKE ? OR o.merchant LIKE ? OR o.note LIKE ? OR c.name LIKE ? OR ma.name LIKE ? OR xa.name LIKE ?
                       OR EXISTS (SELECT 1 FROM operation_tags ot JOIN tags t ON t.id = ot.tag_id
                                  WHERE ot.operation_id = o.id AND t.name LIKE ?))';
            array_push($params, $like, $like, $like, $like, $like, $like, $like);
        }
        if ($f->type === 'moves') {
            $sql[] = "o.type IN ('transfer','conversion','trade')";
        } elseif ($f->type !== '') {
            $sql[] = 'o.type = ?';
            $params[] = $f->type;
        }
        if ($f->accounts !== []) {
            $sql[] = '(m.account_id IN (' . $in($f->accounts) . ') OR x.account_id IN (' . $in($f->accounts) . '))';
            array_push($params, ...$f->accounts, ...$f->accounts);
        }
        if ($f->categories !== []) {
            $sql[] = 'm.category_id IN (' . $in($f->categories) . ')';
            array_push($params, ...$f->categories);
        }
        if ($f->currencies !== []) {
            $sql[] = '(m.currency_code IN (' . $in($f->currencies) . ') OR x.currency_code IN (' . $in($f->currencies) . '))';
            array_push($params, ...$f->currencies, ...$f->currencies);
        }
        if ($f->tag !== '') {
            $sql[] = 'EXISTS (SELECT 1 FROM operation_tags ot JOIN tags t ON t.id = ot.tag_id
                              WHERE ot.operation_id = o.id AND t.user_id = o.user_id AND t.name = ?)';
            $params[] = $f->tag;
        }
        if ($f->import > 0) {
            $sql[] = 'o.import_id = ?';
            $params[] = $f->import;
        }
        [$from, $to] = $f->range($today);
        if ($from !== null) {
            $sql[] = 'o.occurred_on >= ?';
            $params[] = $from;
        }
        if ($to !== null) {
            $sql[] = 'o.occurred_on <= ?';
            $params[] = $to;
        }
        return [implode(' AND ', $sql), $params];
    }

    /** @return array<string, mixed>|null the list row for one operation */
    public function row(int $userId, int $id): ?array
    {
        $stmt = $this->db->prepare(self::LIST_SELECT . ' WHERE o.user_id = ? AND o.id = ?');
        $stmt->execute([$userId, $id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * The operation with all its entries and tag names, for editing.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $userId, int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM operations WHERE user_id = ? AND id = ?');
        $stmt->execute([$userId, $id]);
        $op = $stmt->fetch();
        if (!$op) {
            return null;
        }
        $entries = $this->db->prepare('SELECT * FROM entries WHERE user_id = ? AND operation_id = ? ORDER BY id');
        $entries->execute([$userId, $id]);
        $op['entries'] = $entries->fetchAll();

        $tags = $this->db->prepare(
            'SELECT t.name FROM operation_tags ot JOIN tags t ON t.id = ot.tag_id WHERE ot.operation_id = ? ORDER BY t.name'
        );
        $tags->execute([$id]);
        $op['tags'] = $tags->fetchAll(PDO::FETCH_COLUMN);
        return $op;
    }

    /** @param array<string, mixed> $op  validated operation fields */
    public function insert(int $userId, array $op): int
    {
        $this->db->prepare(
            'INSERT INTO operations (user_id, type, occurred_on, description, merchant, note, adjustment, card_id, exclude_from_stats, import_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $userId, $op['type'], $op['occurred_on'], $op['description'], $op['merchant'],
            $op['note'], $op['adjustment'], $op['card_id'], $op['exclude_from_stats'], $op['import_id'] ?? null,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $op */
    public function update(int $userId, int $id, array $op): void
    {
        $this->db->prepare(
            'UPDATE operations SET type = ?, occurred_on = ?, description = ?, merchant = ?, note = ?,
                    adjustment = ?, card_id = ?, exclude_from_stats = ?
             WHERE user_id = ? AND id = ?'
        )->execute([
            $op['type'], $op['occurred_on'], $op['description'], $op['merchant'], $op['note'],
            $op['adjustment'], $op['card_id'], $op['exclude_from_stats'], $userId, $id,
        ]);
    }

    /** @param list<array{account_id: int, currency_code: string, amount: string, category_id: ?int, role: string}> $entries */
    public function replaceEntries(int $userId, int $operationId, array $entries): void
    {
        $this->db->prepare('DELETE FROM entries WHERE user_id = ? AND operation_id = ?')->execute([$userId, $operationId]);
        $stmt = $this->db->prepare(
            'INSERT INTO entries (user_id, operation_id, account_id, currency_code, amount, category_id, role) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($entries as $e) {
            $stmt->execute([$userId, $operationId, $e['account_id'], $e['currency_code'], $e['amount'], $e['category_id'], $e['role']]);
        }
    }

    public function delete(int $userId, int $id): void
    {
        $this->db->prepare('DELETE FROM operations WHERE user_id = ? AND id = ?')->execute([$userId, $id]);
    }
}
