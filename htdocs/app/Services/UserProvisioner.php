<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\CategoryRepository;
use App\Repositories\CurrencyRepository;
use App\Repositories\UserRepository;
use PDO;
use Throwable;

/**
 * Gives a new user their starting data: the 53 default categories and the
 * active currencies. Runs on first login, so it works the same whether the
 * account was made with bin/users.php or by pasting SQL into phpMyAdmin.
 * Idempotent: users.provisioned_at marks it done.
 */
final class UserProvisioner
{
    /** Currencies a new user starts with; any other one in the catalog can be added in Preferences. */
    public const DEFAULT_CURRENCIES = ['USD', 'EUR', 'COP', 'MXN', 'BRL', 'ARS', 'GBP', 'THB', 'USDT', 'USDC', 'BTC', 'ETH'];

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /** @param array<string, mixed> $user  a users row */
    public function provisionIfNeeded(array $user): void
    {
        if ($user['provisioned_at'] !== null) {
            return;
        }
        $this->provision((int) $user['id']);
    }

    public function provision(int $userId): void
    {
        $defaults = require APP_PATH . '/Data/default_categories.php';
        $currencies = new CurrencyRepository($this->db);

        $this->db->beginTransaction();
        try {
            (new CategoryRepository($this->db))->seedDefaults($userId, $defaults);
            $currencies->seedForUser($userId, array_values(array_intersect(self::DEFAULT_CURRENCIES, $currencies->activeCodes())));
            (new UserRepository($this->db))->markProvisioned($userId);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
