<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Remembers a value for the rest of the current web request, so reference
 * data several services need (the user's currency list, a currency's details)
 * is read once per page instead of once per service.
 *
 * Only for web requests, which live for one page. Command-line scripts and
 * the test runner are long-lived processes that also see changes made by
 * other processes, so there every call reads fresh data. Whoever changes the
 * data forgets it (see CurrencyRepository).
 */
final class RequestCache
{
    /** @var array<string, mixed> */
    private static array $items = [];

    public static function remember(string $key, callable $make): mixed
    {
        if (PHP_SAPI === 'cli') {
            return $make();
        }
        if (!array_key_exists($key, self::$items)) {
            self::$items[$key] = $make();
        }
        return self::$items[$key];
    }

    /** Drops every remembered value whose key starts with $prefix (all of them by default). */
    public static function forget(string $prefix = ''): void
    {
        foreach (array_keys(self::$items) as $key) {
            if ($prefix === '' || str_starts_with($key, $prefix)) {
                unset(self::$items[$key]);
            }
        }
    }
}
