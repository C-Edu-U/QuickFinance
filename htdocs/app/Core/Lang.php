<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Translation lookup. Every user-facing string lives in app/lang/{locale}.php
 * and is read with t('section.key'). Adding a language means adding one file;
 * missing keys fall back to the fallback locale, then to the key itself.
 */
final class Lang
{
    /** @var array<string, mixed> */
    private static array $lines = [];
    /** @var array<string, mixed> */
    private static array $fallback = [];
    private static string $locale = 'en';

    public static function load(string $dir, string $locale, string $fallbackLocale): void
    {
        self::$locale = $locale;
        self::$lines = self::read($dir, $locale);
        self::$fallback = $locale === $fallbackLocale ? self::$lines : self::read($dir, $fallbackLocale);
    }

    public static function locale(): string
    {
        return self::$locale;
    }

    /** @param array<string, string|int|float> $replace  ':name' placeholders */
    public static function get(string $key, array $replace = []): string
    {
        $line = self::find(self::$lines, $key) ?? self::find(self::$fallback, $key) ?? $key;
        // Longest names first, so ':page' cannot eat the start of ':pages'.
        uksort($replace, static fn ($a, $b): int => strlen((string) $b) <=> strlen((string) $a));
        foreach ($replace as $name => $value) {
            $line = str_replace(':' . $name, (string) $value, $line);
        }
        return $line;
    }

    /**
     * A whole branch of the file, e.g. 'js' for the strings shared with
     * the browser. Fallback keys are merged in underneath.
     *
     * @return array<string, mixed>
     */
    public static function group(string $key): array
    {
        $fallback = self::findArray(self::$fallback, $key);
        $current = self::findArray(self::$lines, $key);
        return array_replace_recursive($fallback, $current);
    }

    /** @return array<string, mixed> */
    private static function read(string $dir, string $locale): array
    {
        $file = $dir . '/' . basename($locale) . '.php';
        $lines = is_file($file) ? require $file : [];
        return is_array($lines) ? $lines : [];
    }

    /** @param array<string, mixed> $lines */
    private static function find(array $lines, string $key): ?string
    {
        $value = self::walk($lines, $key);
        return is_string($value) ? $value : null;
    }

    /**
     * @param array<string, mixed> $lines
     * @return array<string, mixed>
     */
    private static function findArray(array $lines, string $key): array
    {
        $value = self::walk($lines, $key);
        return is_array($value) ? $value : [];
    }

    /** @param array<string, mixed> $lines */
    private static function walk(array $lines, string $key): mixed
    {
        $value = $lines;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return null;
            }
            $value = $value[$segment];
        }
        return $value;
    }
}
