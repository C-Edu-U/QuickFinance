<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/** Users table. Emails are stored lower-cased and trimmed. */
final class UserRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    public static function normalizeEmail(string $email): string
    {
        // mbstring may be missing on the host; emails are ASCII in practice.
        return function_exists('mb_strtolower') ? mb_strtolower(trim($email)) : strtolower(trim($email));
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /** @return array<string, mixed>|null */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([self::normalizeEmail($email)]);
        return $stmt->fetch() ?: null;
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->db->query(
            'SELECT id, email, name, role, is_active, must_change_password, provisioned_at, last_login_at, created_at
             FROM users ORDER BY id'
        )->fetchAll();
    }

    public function create(string $email, string $name, string $passwordHash, string $role = 'user'): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO users (email, name, password_hash, role, must_change_password) VALUES (?, ?, ?, ?, 1)'
        );
        $stmt->execute([self::normalizeEmail($email), trim($name), $passwordHash, $role]);
        return (int) $this->db->lastInsertId();
    }

    /** Sets a new hash. An admin reset forces a change at next login; a user's own change clears it. */
    public function updatePassword(int $id, string $passwordHash, bool $mustChange): void
    {
        $stmt = $this->db->prepare(
            'UPDATE users SET password_hash = ?, must_change_password = ?,
                    password_changed_at = IF(? = 1, NULL, UTC_TIMESTAMP())
             WHERE id = ?'
        );
        $flag = $mustChange ? 1 : 0;
        $stmt->execute([$passwordHash, $flag, $flag, $id]);
    }

    /** Silent upgrade when PHP's default algorithm or cost changes. */
    public function rehash(int $id, string $passwordHash): void
    {
        $this->db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$passwordHash, $id]);
    }

    public function setActive(int $id, bool $active): void
    {
        $this->db->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$active ? 1 : 0, $id]);
    }

    public function updateProfile(int $id, string $name, string $timezone): void
    {
        $this->db->prepare('UPDATE users SET name = ?, timezone = ? WHERE id = ?')->execute([trim($name), $timezone, $id]);
    }

    public function updateAppearance(int $id, string $numberFormat, string $dateFormat, int $weekStart): void
    {
        $this->db->prepare('UPDATE users SET number_format = ?, date_format = ?, week_start = ? WHERE id = ?')
            ->execute([$numberFormat, $dateFormat, $weekStart, $id]);
    }

    public function updateTheme(int $id, string $theme): void
    {
        $this->db->prepare('UPDATE users SET theme = ? WHERE id = ?')->execute([$theme, $id]);
    }

    public function updateBaseCurrency(int $id, string $code): void
    {
        $this->db->prepare('UPDATE users SET base_currency = ? WHERE id = ?')->execute([$code, $id]);
    }

    public function touchLogin(int $id): void
    {
        $this->db->prepare('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$id]);
    }

    public function markProvisioned(int $id): void
    {
        $this->db->prepare('UPDATE users SET provisioned_at = UTC_TIMESTAMP() WHERE id = ? AND provisioned_at IS NULL')
            ->execute([$id]);
    }
}
