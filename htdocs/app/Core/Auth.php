<?php

declare(strict_types=1);

namespace App\Core;

use App\Repositories\RememberTokenRepository;
use App\Repositories\UserRepository;

/**
 * The signed-in user for this request.
 *
 * The session stores the user id plus a fingerprint of the password hash.
 * Changing or resetting a password changes the fingerprint, which signs out
 * every other session; deactivating a user signs them out on their next
 * request. "Remember me" uses a selector:validator cookie, rotated on each use.
 */
final class Auth
{
    private const SESSION_ID = 'auth.user_id';
    private const SESSION_FP = 'auth.fp';
    private const COOKIE = 'qf_remember';
    private const REMEMBER_DAYS = 30;

    /** @var array<string, mixed>|null */
    private static ?array $user = null;
    private static bool $resolved = false;

    /** @return array<string, mixed>|null */
    public static function user(): ?array
    {
        if (!self::$resolved) {
            self::$resolved = true;
            self::$user = self::fromSession() ?? self::fromRememberCookie();
        }
        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user === null ? null : (int) $user['id'];
    }

    public static function isAdmin(): bool
    {
        return (self::user()['role'] ?? null) === 'admin';
    }

    /** @param array<string, mixed> $user */
    public static function login(array $user, bool $remember): void
    {
        Session::regenerate();
        self::storeInSession($user);
        (new UserRepository())->touchLogin((int) $user['id']);
        if ($remember) {
            self::issueRememberCookie((int) $user['id']);
        }
        self::$user = $user;
        self::$resolved = true;
    }

    public static function logout(): void
    {
        $tokens = new RememberTokenRepository();
        [$selector] = self::readCookie();
        if ($selector !== null) {
            $tokens->deleteBySelector($selector);
        }
        self::clearCookie();
        // Empty session under a new id: nothing of the old one survives, but
        // a flash message can still be shown on the login page.
        $_SESSION = [];
        Session::regenerate();
        self::$user = null;
        self::$resolved = true;
    }

    /** After the user changes their own password: keep this session, sign out the rest. */
    public static function passwordChanged(int $userId): void
    {
        $user = (new UserRepository())->find($userId);
        if ($user === null) {
            return;
        }
        $hadCookie = self::readCookie()[0] !== null;
        (new RememberTokenRepository())->deleteForUser($userId);
        self::clearCookie();
        Session::regenerate();
        self::storeInSession($user);
        if ($hadCookie) {
            self::issueRememberCookie($userId);
        }
        self::$user = $user;
    }

    /** @param array<string, mixed> $user */
    private static function storeInSession(array $user): void
    {
        Session::put(self::SESSION_ID, (int) $user['id']);
        Session::put(self::SESSION_FP, self::fingerprint($user));
    }

    /** @param array<string, mixed> $user */
    private static function fingerprint(array $user): string
    {
        return substr(hash('sha256', (string) $user['password_hash']), 0, 32);
    }

    /** @return array<string, mixed>|null */
    private static function fromSession(): ?array
    {
        $id = Session::get(self::SESSION_ID);
        if (!is_int($id)) {
            return null;
        }
        $user = (new UserRepository())->find($id);
        $valid = $user !== null
            && (int) $user['is_active'] === 1
            && hash_equals(self::fingerprint($user), (string) Session::get(self::SESSION_FP, ''));
        if (!$valid) {
            Session::forget(self::SESSION_ID);
            Session::forget(self::SESSION_FP);
            return null;
        }
        return $user;
    }

    /** @return array<string, mixed>|null */
    private static function fromRememberCookie(): ?array
    {
        [$selector, $validator] = self::readCookie();
        if ($selector === null || $validator === null) {
            return null;
        }

        $tokens = new RememberTokenRepository();
        $token = $tokens->findValid($selector);
        if ($token === null || !hash_equals((string) $token['validator_hash'], hash('sha256', $validator))) {
            self::clearCookie();
            return null;
        }

        // One use per token: replace it, whatever happens next.
        $tokens->deleteBySelector($selector);
        $user = (new UserRepository())->find((int) $token['user_id']);
        if ($user === null || (int) $user['is_active'] !== 1) {
            self::clearCookie();
            return null;
        }

        Session::regenerate();
        self::storeInSession($user);
        self::issueRememberCookie((int) $user['id']);
        if (random_int(1, 20) === 1) {
            $tokens->deleteExpired();
        }
        return $user;
    }

    private static function issueRememberCookie(int $userId): void
    {
        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        (new RememberTokenRepository())->create($userId, $selector, hash('sha256', $validator), self::REMEMBER_DAYS);
        self::setCookie($selector . ':' . $validator, time() + self::REMEMBER_DAYS * 86400);
    }

    /** @return array{0: string|null, 1: string|null} selector, validator */
    private static function readCookie(): array
    {
        $raw = $_COOKIE[self::COOKIE] ?? '';
        if (!is_string($raw) || !preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $raw, $m)) {
            return [null, null];
        }
        return [$m[1], $m[2]];
    }

    private static function clearCookie(): void
    {
        unset($_COOKIE[self::COOKIE]);
        self::setCookie('', time() - 3600);
    }

    private static function setCookie(string $value, int $expires): void
    {
        if (headers_sent() || PHP_SAPI === 'cli') {
            return;
        }
        setcookie(self::COOKIE, $value, [
            'expires'  => $expires,
            'path'     => '/',
            'secure'   => Request::detectSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
