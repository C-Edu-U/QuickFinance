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
 * There is no cron on the host, so rates are fetched on demand: the first
 * page that needs today's rate fetches it (one request, about half a
 * second), and missing past days are filled a few at a time. A failed day
 * is not retried for an hour, so a dead source cannot slow every page.
 */
final class RateService
{
    private const RETRY_MINUTES = 60;

    private PDO $db;
    private RateSource $source;

    public function __construct(?PDO $db = null, ?RateSource $source = null)
    {
        $this->db = $db ?? Database::connection();
        $this->source = $source ?? new RateSource();
    }

    public static function todayUtc(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d');
    }

    /** Fetches the latest rates unless today's attempt already happened. Never throws. */
    public function ensureLatest(): void
    {
        $today = self::todayUtc();
        try {
            if ($this->latestDate() >= (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d') && $this->attempted($today)) {
                return;
            }
            if (!$this->mayTry($today)) {
                return;
            }
            $result = $this->source->fetch(null, $this->codes());
            $this->record($today, $result !== null);
            if ($result !== null) {
                $this->store($result['date'], $result['rates']);
            }
        } catch (Throwable $e) {
            \App\Core\ErrorHandler::log($e);   // rates are a convenience; the page still renders
        }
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
        $first = new DateTimeImmutable($from);
        while ($day >= $first && $max > 0) {
            $date = $day->format('Y-m-d');
            if (!isset($have[$date]) && $this->mayTry($date)) {
                $max--;
                $result = $this->source->fetch($date, $this->codes());
                $this->record($date, $result !== null);
                if ($result !== null) {
                    $this->store($result['date'], $result['rates']);
                    $stored++;
                }
            }
            $day = $day->modify('-1 day');
        }
        return $stored;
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
        $stmt = $this->db->prepare(
            "SELECT r.currency_code, r.rate_date, r.per_usd FROM exchange_rates r
             JOIN (SELECT currency_code, MIN(rate_date) AS d FROM exchange_rates WHERE currency_code IN ({$marks}) GROUP BY currency_code) f
               ON f.currency_code = r.currency_code AND f.d = r.rate_date
             WHERE r.rate_date > ?"
        );
        $stmt->execute([...$codes, $to]);
        return new RateTable(array_merge($rows, $stmt->fetchAll()), $overrides);
    }

    public function latestDate(): string
    {
        return (string) ($this->db->query('SELECT MAX(rate_date) FROM exchange_rates')->fetchColumn() ?: '');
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

    private function attempted(string $date): bool
    {
        $stmt = $this->db->prepare('SELECT succeeded FROM rate_fetches WHERE rate_date = ?');
        $stmt->execute([$date]);
        return $stmt->fetchColumn() !== false;
    }

    /** Not tried yet, or last failure more than RETRY_MINUTES ago (a success is final). */
    private function mayTry(string $date): bool
    {
        $stmt = $this->db->prepare(
            'SELECT succeeded, attempted_at > UTC_TIMESTAMP() - INTERVAL ? MINUTE AS recent FROM rate_fetches WHERE rate_date = ?'
        );
        $stmt->execute([self::RETRY_MINUTES, $date]);
        $row = $stmt->fetch();
        return $row === false || (!(int) $row['succeeded'] && !(int) $row['recent']);
    }

    private function record(string $date, bool $ok): void
    {
        $this->db->prepare(
            'INSERT INTO rate_fetches (rate_date, attempted_at, succeeded) VALUES (?, UTC_TIMESTAMP(), ?)
             ON DUPLICATE KEY UPDATE attempted_at = VALUES(attempted_at), succeeded = VALUES(succeeded)'
        )->execute([$date, $ok ? 1 : 0]);
    }
}
