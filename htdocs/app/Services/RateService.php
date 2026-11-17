<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\CurrencyRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Keeps the shared rate table filled and answers lookups.
 *
 * There is no cron on the host, so rates are fetched on demand, by the pages
 * that convert amounts:
 *   - latest: the first page of the (UTC) day fetches the latest day. While
 *     the stored rates are still behind today, every currency is retried
 *     every REFRESH_HOURS; once current, only currencies someone asked to
 *     refresh during the day are refreshed, every REFRESH_HOURS.
 *   - history: each page fills a few missing days a user's movements need
 *     (fillHistory), so a long history completes itself over normal use.
 * A failed fetch is not retried for RETRY_MINUTES; a day the source does
 * not have (before its history starts) is marked and never retried.
 */
final class RateService
{
    private const RETRY_MINUTES = 60;
    public const REFRESH_HOURS = 3;
    /** rate_fetches.succeeded values. */
    private const FAILED = 0;
    private const OK = 1;
    private const UNAVAILABLE = 2;

    private PDO $db;
    private RateSource $source;
    /** Today in UTC; fixed by tests so they never touch the real fetch log. */
    private string $today;

    public function __construct(?PDO $db = null, ?RateSource $source = null, ?string $today = null)
    {
        $this->db = $db ?? Database::connection();
        $this->source = $source ?? new RateSource();
        $this->today = $today ?? self::todayUtc();
    }

    public static function todayUtc(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d');
    }

    /**
     * Keeps "now" current (see the class comment). Returns what it did:
     * 'first', 'behind', 'intraday', 'retry' or '' (nothing due). Never throws.
     */
    public function ensureLatest(): string
    {
        $today = $this->today;
        try {
            $state = $this->fetchState($today);
            if ($state === null) {
                $this->fetchLatest($today, null);
                return 'first';
            }
            if ((int) $state['succeeded'] !== self::OK) {
                if ((int) $state['age'] >= self::RETRY_MINUTES) {
                    $this->fetchLatest($today, null);
                    return 'retry';
                }
                return '';
            }
            if ((int) $state['age'] < self::REFRESH_HOURS * 60) {
                return '';
            }
            if ($this->latestDate() < $today) {
                $this->fetchLatest($today, null);    // the source had not published today yet
                return 'behind';
            }
            $intraday = $this->intradayCodes();
            if ($intraday !== []) {
                $this->fetchLatest($today, $intraday);
                return 'intraday';
            }
        } catch (Throwable $e) {
            \App\Core\ErrorHandler::log($e);   // rates are a convenience; the page still renders
        }
        return '';
    }

    /**
     * Fills missing days between $from and $to, newest first, fetching at
     * most $max days. Returns how many days were stored.
     */
    public function backfill(string $from, string $to, int $max): int
    {
        $have = array_flip($this->datesWithRates($from, $to));
        $stored = 0;
        $day = new DateTimeImmutable($to);
        $first = new DateTimeImmutable(max($from, $this->source->firstDay()));
        while ($day >= $first && $max > 0) {
            $date = $day->format('Y-m-d');
            if (!isset($have[$date]) && $this->mayTry($date)) {
                $max--;
                $stored += $this->fetchDay($date) ? 1 : 0;
            }
            $day = $day->modify('-1 day');
        }
        return $stored;
    }

    /**
     * Production history: fetches up to $max missing days that this user's
     * movements and opening balances fall on (from the source's first day),
     * newest first, within $budgetMs. Cheap when nothing is missing (one query). Returns days stored.
     */
    public function fillHistory(int $userId, int $max = 3, int $budgetMs = 2000): int
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT d FROM (
                    SELECT occurred_on AS d FROM operations WHERE user_id = ?
                    UNION SELECT opening_date FROM accounts WHERE user_id = ?
                 ) days
                 WHERE d < ? AND d >= ? AND d NOT IN (SELECT rate_date FROM rate_fetches WHERE succeeded IN (1, 2)
                                             OR (succeeded = 0 AND attempted_at > UTC_TIMESTAMP() - INTERVAL ? MINUTE))
                 ORDER BY d DESC LIMIT ?'
            );
            $stmt->bindValue(1, $userId, PDO::PARAM_INT);
            $stmt->bindValue(2, $userId, PDO::PARAM_INT);
            $stmt->bindValue(3, $this->today);
            $stmt->bindValue(4, $this->source->firstDay());
            $stmt->bindValue(5, self::RETRY_MINUTES, PDO::PARAM_INT);
            $stmt->bindValue(6, $max, PDO::PARAM_INT);
            $stmt->execute();
            $start = microtime(true);
            $stored = 0;
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $date) {
                if ((microtime(true) - $start) * 1000 > $budgetMs) {
                    break;
                }
                $stored += $this->fetchDay((string) $date) ? 1 : 0;
            }
            return $stored;
        } catch (Throwable $e) {
            \App\Core\ErrorHandler::log($e);
            return 0;
        }
    }

    /** @return list<string> currencies at least one user wants refreshed during the day */
    public function intradayCodes(): array
    {
        return $this->db->query('SELECT DISTINCT currency_code FROM user_currencies WHERE intraday = 1 ORDER BY currency_code')
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    /** One past day; records the outcome (unavailable days are final). */
    private function fetchDay(string $date): bool
    {
        $result = $this->source->fetch($date, $this->codes());
        $this->record($date, $result !== null ? self::OK : ($this->source->notFound ? self::UNAVAILABLE : self::FAILED));
        if ($result === null) {
            return false;
        }
        $this->store($result['date'], $result['rates']);
        return true;
    }

    /** The latest day; $only limits which currencies are written (intraday refresh). */
    private function fetchLatest(string $today, ?array $only): void
    {
        $result = $this->source->fetch(null, $this->codes());
        // A failed refresh of an already-fetched day keeps that day's success.
        $ok = $result !== null ? self::OK : ($only !== null || $this->latestDate() >= $today ? self::OK : self::FAILED);
        $this->record($today, $ok);
        if ($result !== null) {
            $this->store($result['date'], $only === null ? $result['rates'] : array_intersect_key($result['rates'], array_flip($only)));
        }
    }

    /** @return array{succeeded: int, age: int}|null  age in minutes since the last attempt */
    private function fetchState(string $date): ?array
    {
        $stmt = $this->db->prepare('SELECT succeeded, TIMESTAMPDIFF(MINUTE, attempted_at, UTC_TIMESTAMP()) AS age FROM rate_fetches WHERE rate_date = ?');
        $stmt->execute([$date]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @param array<string, string> $rates  code => per_usd */
    public function store(string $date, array $rates): void
    {
        $known = array_flip($this->codes());
        $stmt = $this->db->prepare(
            "INSERT INTO exchange_rates (currency_code, rate_date, per_usd, source, fetched_at) VALUES (?, ?, ?, 'api', UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE per_usd = VALUES(per_usd), fetched_at = VALUES(fetched_at)"
        );
        foreach ($rates as $code => $perUsd) {
            if (isset($known[$code])) {
                $stmt->execute([$code, $date, $perUsd]);
            }
        }
    }

    /**
     * Everything needed to convert between these currencies up to $to,
     * with the user's own overrides on top.
     *
     * @param list<string> $codes
     */
    public function table(array $codes, string $to, ?int $userId = null): RateTable
    {
        $codes = array_values(array_unique(array_merge($codes, ['USD'])));
        $marks = implode(',', array_fill(0, count($codes), '?'));
        $stmt = $this->db->prepare(
            "SELECT currency_code, rate_date, per_usd FROM exchange_rates WHERE currency_code IN ({$marks}) AND rate_date <= ? ORDER BY rate_date"
        );
        $stmt->execute([...$codes, $to]);
        $rows = $stmt->fetchAll();

        $overrides = [];
        if ($userId !== null) {
            $stmt = $this->db->prepare("SELECT currency_code, rate_date, per_usd FROM user_rates WHERE user_id = ? AND currency_code IN ({$marks})");
            $stmt->execute([$userId, ...$codes]);
            $overrides = $stmt->fetchAll();
        }
        // A currency with no row on or before $to still gets its earliest later rate.
        if (array_diff($codes, ['USD'], array_column($rows, 'currency_code')) === []) {
            return new RateTable($rows, $overrides);
        }
        $stmt = $this->db->prepare(
            "SELECT r.currency_code, r.rate_date, r.per_usd FROM exchange_rates r
             JOIN (SELECT currency_code, MIN(rate_date) AS d FROM exchange_rates WHERE currency_code IN ({$marks}) GROUP BY currency_code) f
               ON f.currency_code = r.currency_code AND f.d = r.rate_date
             WHERE r.rate_date > ?"
        );
        $stmt->execute([...$codes, $to]);
        return new RateTable(array_merge($rows, $stmt->fetchAll()), $overrides);
    }

    /** Latest day with stored rates, up to today. */
    public function latestDate(): string
    {
        $stmt = $this->db->prepare('SELECT MAX(rate_date) FROM exchange_rates WHERE rate_date <= ?');
        $stmt->execute([$this->today]);
        return (string) ($stmt->fetchColumn() ?: '');
    }

    /** @return list<array<string, mixed>> the user's overrides, newest first */
    public function overrides(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM user_rates WHERE user_id = ? ORDER BY rate_date DESC, currency_code');
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function setOverride(int $userId, string $code, string $date, string $perUsd): void
    {
        $this->db->prepare(
            'INSERT INTO user_rates (user_id, currency_code, rate_date, per_usd) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE per_usd = VALUES(per_usd)'
        )->execute([$userId, $code, $date, $perUsd]);
    }

    public function deleteOverride(int $userId, string $code, string $date): void
    {
        $this->db->prepare('DELETE FROM user_rates WHERE user_id = ? AND currency_code = ? AND rate_date = ?')->execute([$userId, $code, $date]);
    }

    /** @return list<string> */
    private function codes(): array
    {
        return (new CurrencyRepository($this->db))->activeCodes();
    }

    /**
     * Days already fetched successfully. Based on the fetch log, not on the
     * rate rows: a day fetched before a currency was added to the catalog
     * must be fetched again to get that currency too.
     *
     * @return list<string>
     */
    private function datesWithRates(string $from, string $to): array
    {
        $stmt = $this->db->prepare('SELECT rate_date FROM rate_fetches WHERE succeeded = 1 AND rate_date BETWEEN ? AND ?');
        $stmt->execute([$from, $to]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Not tried yet, or last failure more than RETRY_MINUTES ago (a success is final). */
    private function mayTry(string $date): bool
    {
        $stmt = $this->db->prepare(
            'SELECT succeeded, attempted_at > UTC_TIMESTAMP() - INTERVAL ? MINUTE AS recent FROM rate_fetches WHERE rate_date = ?'
        );
        $stmt->execute([self::RETRY_MINUTES, $date]);
        $row = $stmt->fetch();
        // Not tried yet, or a failure older than RETRY_MINUTES. Successes and unavailable days are final.
        return $row === false || ((int) $row["succeeded"] === self::FAILED && !(int) $row["recent"]);
    }

    /** $status: OK, FAILED or UNAVAILABLE. */
    private function record(string $date, int $status): void
    {
        $this->db->prepare(
            'INSERT INTO rate_fetches (rate_date, attempted_at, succeeded) VALUES (?, UTC_TIMESTAMP(), ?)
             ON DUPLICATE KEY UPDATE attempted_at = VALUES(attempted_at), succeeded = VALUES(succeeded)'
        )->execute([$date, $status]);
    }
}
