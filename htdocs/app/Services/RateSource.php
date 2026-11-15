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
    private const JSDELIVR = 'https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@{date}/v1/currencies/usd.min.json';
    private const PAGES = 'https://{date}.currency-api.pages.dev/v1/currencies/usd.min.json';
    private const TIMEOUT = 6;
    /** The source's history starts here; older movements use its earliest rate. */
    private const FIRST_DAY = '2024-03-02';

    /** True after a fetch where every mirror answered 404: the source has no such day. */
    public bool $notFound = false;

    /** HTTP status of the last request (0 = no answer). */
    protected int $lastStatus = 0;

    /** First day the source has rates for. */
    public function firstDay(): string
    {
        return self::FIRST_DAY;
    }

    /**
     * @param string|null $date  'Y-m-d', or null for the latest available day
     * @param list<string> $codes  currencies to keep (upper case)
     * @return array{date: string, rates: array<string, string>}|null  per_usd as exact decimal strings
     */
    public function fetch(?string $date, array $codes): ?array
    {
        // The pages.dev copy of "latest" is refreshed sooner than jsDelivr's cached one;
        // for a past day both are the same, and jsDelivr is the faster CDN.
        $mirrors = $date === null ? [self::PAGES, self::JSDELIVR] : [self::JSDELIVR, self::PAGES];
        $all404 = true;
        foreach ($mirrors as $mirror) {
            $body = $this->get(str_replace('{date}', $date ?? 'latest', $mirror));
            $all404 = $all404 && $this->lastStatus === 404;
            $data = $body === null ? null : json_decode($body, true);
            if (is_array($data) && isset($data['date'], $data['usd']) && is_array($data['usd'])) {
                $this->notFound = false;
                return self::parse($data, $codes);
            }
        }
        $this->notFound = $all404;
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
            $this->lastStatus = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            return is_string($body) && $this->lastStatus === 200 ? $body : null;
        }
        if (!ini_get('allow_url_fopen')) {
            $this->lastStatus = 0;
            return null;
        }
        $context = stream_context_create(['http' => ['timeout' => self::TIMEOUT, 'ignore_errors' => true, 'header' => "User-Agent: QuickFinance/0.4 (rates)\r\n"]]);
        $body = @file_get_contents($url, false, $context);
        $this->lastStatus = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $this->lastStatus = (int) $m[1];
            }
        }
        return is_string($body) && $this->lastStatus === 200 ? $body : null;
    }
}
