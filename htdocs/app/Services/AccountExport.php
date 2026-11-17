<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Everything the app keeps about one user, as one JSON document: profile and
 * preferences, currencies, accounts, cards, categories, every movement with
 * its entries and tags, budgets, balance checks, saved views and own rates.
 *
 * Ids are kept so records can be matched to each other (an entry's
 * account_id is an id in "accounts"). Amounts stay exact decimal strings.
 * Secrets are left out: no password hash, no sign-in tokens.
 */
final class AccountExport
{
    public const FORMAT = 'quickfinance-export';
    public const VERSION = 1;

    /** Profile fields that are the user's own data or preferences. */
    private const PROFILE = [
        'email', 'name', 'role', 'base_currency', 'timezone', 'theme', 'number_format', 'date_format', 'week_start', 'created_at',
    ];

    /** Section => [table, order]; every row of the user's, user_id dropped. */
    private const TABLES = [
        'currencies'      => ['user_currencies', 'position, currency_code'],
        'accounts'        => ['accounts', 'position, id'],
        'cards'           => ['cards', 'id'],
        'categories'      => ['categories', 'kind, position, id'],
        'budgets'         => ['budgets', 'id'],
        'reconciliations' => ['reconciliations', 'account_id, checked_on, id'],
        'saved_views'     => ['saved_views', 'id'],
        'rate_overrides'  => ['user_rates', 'currency_code, rate_date'],
    ];

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /** @return array<string, mixed> */
    public function build(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT ' . implode(', ', self::PROFILE) . ' FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $profile = $stmt->fetch() ?: [];

        $data = [
            'format'      => self::FORMAT,
            'version'     => self::VERSION,
            'exported_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z'),
            'profile'     => $profile,
        ];
        foreach (self::TABLES as $section => [$table, $order]) {
            $data[$section] = $this->rows($table, $userId, $order);
        }
        $data['movements'] = $this->movements($userId);
        return $data;
    }

    public function json(int $userId): string
    {
        return json_encode($this->build($userId), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $table, int $userId, string $order): array
    {
        // Table and order come from the constant above, never from input.
        $stmt = $this->db->prepare("SELECT * FROM {$table} WHERE user_id = ? ORDER BY {$order}");
        $stmt->execute([$userId]);
        return array_map(static function (array $row): array {
            unset($row['user_id']);
            return $row;
        }, $stmt->fetchAll());
    }

    /** @return list<array<string, mixed>> oldest first, each with its entries and tags */
    private function movements(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM operations WHERE user_id = ? ORDER BY occurred_on, id');
        $stmt->execute([$userId]);
        $operations = [];
        foreach ($stmt->fetchAll() as $op) {
            unset($op['user_id']);
            $op['tags'] = [];
            $op['entries'] = [];
            $operations[(int) $op['id']] = $op;
        }

        $stmt = $this->db->prepare('SELECT operation_id, account_id, currency_code, amount, category_id, role FROM entries WHERE user_id = ? ORDER BY id');
        $stmt->execute([$userId]);
        foreach ($stmt->fetchAll() as $e) {
            $id = (int) $e['operation_id'];
            unset($e['operation_id']);
            $operations[$id]['entries'][] = $e;
        }

        $stmt = $this->db->prepare(
            'SELECT ot.operation_id, t.name FROM operation_tags ot JOIN tags t ON t.id = ot.tag_id WHERE t.user_id = ? ORDER BY t.name'
        );
        $stmt->execute([$userId]);
        foreach ($stmt->fetchAll() as $t) {
            $operations[(int) $t['operation_id']]['tags'][] = $t['name'];
        }
        return array_values($operations);
    }
}
