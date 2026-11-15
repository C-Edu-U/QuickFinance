<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Daily exchange rates from the free, key-less currency-api (fiat, stable
 * coins and crypto, with history), served by two independent mirrors.
 * Each response is "units per 1 USD" for one day.
 */
class RateSource
{
    private const MIRRORS = [
        'https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@{date}/v1/currencies/usd.min.json',
        'https://{date}.currency-api.pages.dev/v1/currencies/usd.min.json',
    ];
    private const TIMEOUT = 6;

    /**
     * @param string|null $date  'Y-m-d', or null for the latest available day
     * @param list<string> $codes  currencies to keep (upper case)
     * @return array{date: string, rates: array<string, string>}|null  per_usd as exact decimal strings
     */
    public function fetch(?string $date, array $codes): ?array
    {
        foreach (self::MIRRORS as $mirror) {
            $body = $this->get(str_replace('{date}', $date ?? 'latest', $mirror));
            $data = $body === null ? null : json_decode($body, true);
            if (is_array($data) && isset($data['date'], $data['usd']) && is_array($data['usd'])) {
                return self::parse($data, $codes);
            }
        }
        return null;
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string> $codes
     * @return array{date: string, rates: array<string, string>}|null
     */
    public static function parse(array $data, array $codes): ?array
    {
        $date = (string) $data['date'];
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return null;
        }
        $rates = [];
        foreach ($codes as $code) {
            $value = $data['usd'][strtolower($code)] ?? null;
            if ($code === 'USD') {
                $rates['USD'] = '1';
            } elseif (is_int($value) || (is_float($value) && $value > 0 && is_finite($value))) {
                $rates[$code] = self::decimal((float) $value);
            }
        }
        return $rates === [] ? null : ['date' => $date, 'rates' => $rates];
    }

    /** A float from JSON (maybe 1.49E-5) as a plain decimal string with 15 significant digits. */
    public static function decimal(float $value): string
    {
        $magnitude = (int) floor(log10(abs($value)));
        $decimals = max(0, min(18, 14 - $magnitude));
        $text = number_format($value, $decimals, '.', '');
        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    protected function get(string $url): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => self::TIMEOUT,
                CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_USERAGENT      => 'QuickFinance/0.4 (rates)',
            ]);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            return is_string($body) && $status === 200 ? $body : null;
        }
        if (!ini_get('allow_url_fopen')) {
            return null;
        }
        $context = stream_context_create(['http' => ['timeout' => self::TIMEOUT, 'header' => "User-Agent: QuickFinance/0.4 (rates)\r\n"]]);
        $body = @file_get_contents($url, false, $context);
        return is_string($body) ? $body : null;
    }
}
