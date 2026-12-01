<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Exact decimal strings for money. Amounts come from DECIMAL columns as
 * strings and stay strings: no float ever touches them, so 0.1 + 0.2 issues
 * and lost satoshis cannot happen. Works without bcmath (not guaranteed on
 * the host).
 *
 * Canonical form: optional '-', integer digits without leading zeros, and
 * optionally '.' plus fraction digits. Zero is never negative.
 */
final class Decimal
{
    /** Largest integer part accepted, matching DECIMAL(24,8). */
    public const MAX_INT_DIGITS = 16;
    public const MAX_SCALE = 8;

    /**
     * Parses a machine-format number ("1234.5", "-0.25", "  7 ").
     * Returns the canonical string, or null when it is not a number or does
     * not fit DECIMAL(24,8).
     */
    public static function normalize(string $value): ?string
    {
        return self::parse($value, true);
    }

    /** $storable: enforce the DECIMAL(24,8) limits (input); off for intermediate values. */
    private static function parse(string $value, bool $storable): ?string
    {
        $value = trim($value);
        if (!preg_match('/^([+-]?)(\d*)(?:\.(\d*))?$/', $value, $m) || ($m[2] === '' && ($m[3] ?? '') === '')) {
            return null;
        }
        $int = ltrim($m[2], '0');
        $frac = $m[3] ?? '';
        if ($storable && (strlen($int) > self::MAX_INT_DIGITS || strlen($frac) > self::MAX_SCALE)) {
            return null;
        }
        $int = $int === '' ? '0' : $int;
        $result = $frac === '' ? $int : $int . '.' . $frac;
        return $m[1] === '-' && !self::isZero($result) ? '-' . $result : $result;
    }

    /** Number of digits after the point, ignoring trailing zeros ("1.50" → 1). */
    public static function scale(string $value): int
    {
        $pos = strpos($value, '.');
        return $pos === false ? 0 : strlen(rtrim(substr($value, $pos + 1), '0'));
    }

    public static function isZero(string $value): bool
    {
        return trim($value, '-+0.') === '';
    }

    public static function isNegative(string $value): bool
    {
        return str_starts_with($value, '-') && !self::isZero($value);
    }

    /** '12.5' → '-12.5', '-3' → '3', '0' stays '0'. */
    public static function negate(string $value): string
    {
        $value = self::parse($value, false) ?? '0';
        if (self::isZero($value)) {
            return $value;
        }
        return str_starts_with($value, '-') ? substr($value, 1) : '-' . $value;
    }

    /** Same value, whatever the trailing zeros: equals('1.50', '1.5') is true. */
    public static function equals(string $a, string $b): bool
    {
        return self::round($a, self::MAX_SCALE) === self::round($b, self::MAX_SCALE);
    }

    public static function isPositive(string $value): bool
    {
        return !self::isNegative($value) && !self::isZero($value);
    }

    /**
     * Rounds half away from zero to $decimals places and pads with zeros:
     * round('9.995', 2) = '10.00', round('-0.004', 2) = '0.00'.
     */
    public static function round(string $value, int $decimals): string
    {
        $value = self::parse($value, false) ?? '0';
        $negative = str_starts_with($value, '-');
        [$int, $frac] = array_pad(explode('.', ltrim($value, '-'), 2), 2, '');
        $frac = str_pad($frac, $decimals + 1, '0');

        $digits = $int . substr($frac, 0, $decimals);
        if ((int) $frac[$decimals] >= 5) {
            $digits = self::increment($digits);
        }

        $intPart = $decimals > 0 ? substr($digits, 0, -$decimals) : $digits;
        $intPart = ltrim($intPart, '0') ?: '0';
        $result = $decimals > 0 ? $intPart . '.' . substr($digits, -$decimals) : $intPart;

        return $negative && !self::isZero($result) ? '-' . $result : $result;
    }

    /** Adds 1 to a string of digits: '0999' → '1000'. */
    private static function increment(string $digits): string
    {
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            if ($digits[$i] !== '9') {
                $digits[$i] = (string) ((int) $digits[$i] + 1);
                return $digits;
            }
            $digits[$i] = '0';
        }
        return '1' . $digits;
    }
}
