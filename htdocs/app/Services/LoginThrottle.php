<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\LoginAttemptRepository;

/**
 * Slows down password guessing. Within a 15-minute window:
 *   - 5 failures for one email lock that email,
 *   - 30 failures from one IP lock that IP (guessing across many emails).
 * A successful sign-in clears the email's failures.
 */
final class LoginThrottle
{
    public const WINDOW_MINUTES = 15;
    public const MAX_PER_EMAIL = 5;
    public const MAX_PER_IP = 30;

    public function __construct(private LoginAttemptRepository $attempts = new LoginAttemptRepository())
    {
    }

    public function isLocked(string $email, string $ip): bool
    {
        return $this->attempts->countForEmail($email, self::WINDOW_MINUTES) >= self::MAX_PER_EMAIL
            || $this->attempts->countForIp($ip, self::WINDOW_MINUTES) >= self::MAX_PER_IP;
    }

    public function fail(string $email, string $ip): void
    {
        $this->attempts->record($email, $ip);
        // Housekeeping without cron: occasionally drop day-old rows.
        if (random_int(1, 50) === 1) {
            $this->attempts->prune();
        }
    }

    public function succeed(string $email): void
    {
        $this->attempts->clearForEmail($email);
    }
}
