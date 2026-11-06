<?php

declare(strict_types=1);

namespace App\Services;

/**
 * One place for password rules, used by the login screens and bin/users.php.
 * bcrypt ignores everything after 72 bytes, so longer passwords are refused
 * rather than silently truncated.
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 10;
    public const MAX_BYTES = 72;

    /** @return string|null translation key of the problem, or null when valid */
    public static function problem(string $password): ?string
    {
        // Counts UTF-8 characters without depending on mbstring.
        if ((int) preg_match_all('/./us', $password) < self::MIN_LENGTH) {
            return 'auth.password_rules.too_short';
        }
        if (strlen($password) > self::MAX_BYTES) {
            return 'auth.password_rules.too_long';
        }
        if (trim($password) !== $password) {
            return 'auth.password_rules.spaces';
        }
        return null;
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    /** Temporary password for a new or reset account: 16 characters, no look-alikes. */
    public static function generate(int $length = 16): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $max = strlen($alphabet) - 1;
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }
        return $out;
    }
}
