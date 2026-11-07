<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Display formatting in the signed-in user's preferences: number format,
 * date format and time zone. Configured once per request by the auth
 * middleware; guests get the defaults. Stored values never change: only
 * their presentation does.
 */
final class Format
{
    /** number_format → [group separator, decimal separator, browser Intl locale] */
    public const NUMBER_STYLES = [
        'en' => [',', '.', 'en-US'],          // 1,234.56
        'eu' => ['.', ',', 'de-DE'],          // 1.234,56
        'fr' => ["\u{202F}", ',', 'fr-FR'],   // 1 234,56 (narrow no-break space)
    ];

    public const DATE_STYLES = [
        'dmy' => 'd/m/Y',
        'mdy' => 'm/d/Y',
        'ymd' => 'Y-m-d',
    ];

    private static string $number = 'en';
    private static string $date = 'dmy';
    private static string $timezone = 'UTC';

    /** @param array<string, mixed> $user  a users row */
    public static function configure(array $user): void
    {
        $number = (string) ($user['number_format'] ?? 'en');
        $date = (string) ($user['date_format'] ?? 'dmy');
        $timezone = (string) ($user['timezone'] ?? 'UTC');

        self::$number = isset(self::NUMBER_STYLES[$number]) ? $number : 'en';
        self::$date = isset(self::DATE_STYLES[$date]) ? $date : 'dmy';
        self::$timezone = in_array($timezone, DateTimeZone::listIdentifiers(), true) ? $timezone : 'UTC';
    }

    public static function jsLocale(): string
    {
        return self::NUMBER_STYLES[self::$number][2];
    }

    public static function timezone(): string
    {
        return self::$timezone;
    }

    /** Decimal string → '1,234.56' in the user's style. */
    public static function number(string|int $value, int $decimals, bool $signed = false): string
    {
        [$int, $frac, $sign] = self::parts((string) $value, $decimals);
        if ($sign === '' && $signed && !Decimal::isZero($int . $frac)) {
            $sign = '+';
        }
        return $sign . $int . ($frac !== '' ? self::NUMBER_STYLES[self::$number][1] . $frac : '');
    }

    /**
     * Escaped HTML figure matching figure() in app.js: real minus sign,
     * decimals in a muted span so they recede without shrinking.
     */
    public static function figure(string|int $value, int $decimals, string $symbol = ''): string
    {
        [$int, $frac, $sign] = self::parts((string) $value, $decimals);
        $html = htmlspecialchars($sign . $symbol . $int, ENT_QUOTES, 'UTF-8');
        if ($frac !== '') {
            $html .= '<span class="fig-dec">' . htmlspecialchars(self::NUMBER_STYLES[self::$number][1] . $frac, ENT_QUOTES, 'UTF-8') . '</span>';
        }
        return $html;
    }

    /** 'Y-m-d' date → the user's date style. Dates have no time zone. */
    public static function date(string $ymd): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', substr($ymd, 0, 10));
        return $date === false ? $ymd : $date->format(self::DATE_STYLES[self::$date]);
    }

    /** UTC 'Y-m-d H:i:s' from the database → date and time in the user's zone. */
    public static function dateTime(string $utc): string
    {
        try {
            $dt = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
        } catch (Throwable) {
            return $utc;
        }
        return $dt->setTimezone(new DateTimeZone(self::$timezone))->format(self::DATE_STYLES[self::$date] . ' H:i');
    }

    /** Today's date where the user is, 'Y-m-d'. */
    public static function today(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone(self::$timezone)))->format('Y-m-d');
    }

    /** @return array{0: string, 1: string, 2: string} grouped integer, fraction, sign ('−' or '') */
    private static function parts(string $value, int $decimals): array
    {
        $rounded = Decimal::round($value, $decimals);
        $sign = str_starts_with($rounded, '-') ? '−' : '';
        [$int, $frac] = array_pad(explode('.', ltrim($rounded, '-'), 2), 2, '');
        $grouped = strrev(implode(strrev(self::NUMBER_STYLES[self::$number][0]), str_split(strrev($int), 3)));
        return [$grouped, $frac, $sign];
    }
}
