<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Database;
use App\Repositories\UserRepository;
use App\Services\PasswordPolicy;

/** Test users, all under @tests.example so they can be wiped safely. */
final class Fixtures
{
    public const DOMAIN = '@tests.example';
    public const PASSWORD = 'correct-horse-battery';

    /** Removes test users (their data cascades) and test login attempts. */
    public static function reset(): void
    {
        $db = Database::connection();
        $db->prepare('DELETE FROM users WHERE email LIKE ?')->execute(['%' . self::DOMAIN]);
        $db->prepare('DELETE FROM login_attempts WHERE email LIKE ? OR ip IN (?, ?)')
            ->execute(['%' . self::DOMAIN, '127.0.0.1', '::1']);
    }

    /**
     * A user who has already chosen their own password (no forced change).
     *
     * @return array<string, mixed> the users row
     */
    public static function user(string $name, string $role = 'user', bool $mustChange = false): array
    {
        $users = new UserRepository();
        $email = strtolower(preg_replace('/\W+/', '.', $name)) . self::DOMAIN;
        $id = $users->create($email, $name, PasswordPolicy::hash(self::PASSWORD), $role);
        if (!$mustChange) {
            $users->updatePassword($id, PasswordPolicy::hash(self::PASSWORD), false);
        }
        return $users->find($id) ?? throw new \RuntimeException('Fixture user not created');
    }

    /**
     * A user, signed in (so also provisioned with the default categories
     * and currencies), with the client holding their session.
     *
     * @return array{0: array<string, mixed>, 1: HttpClient}
     */
    public static function signedIn(string $name, string $role = 'user'): array
    {
        $user = self::user($name, $role);
        $client = new HttpClient();
        $client->login((string) $user['email'], self::PASSWORD);
        return [(new UserRepository())->find((int) $user['id']) ?? $user, $client];
    }
}
