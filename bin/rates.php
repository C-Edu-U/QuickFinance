<?php

/*
 * Exchange rates.
 *
 *   php bin/rates.php sync [--days=200]   latest rates, then fill up to --days missing past days
 *   php bin/rates.php status              latest date, days stored, today's rate per currency
 *
 * Pages fetch the latest rate on their own when needed; this fills history
 * in bulk. The local Docker app runs `sync` in the background on start.
 */

declare(strict_types=1);

use App\Repositories\CurrencyRepository;
use App\Services\RateService;

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}
require dirname(__DIR__) . '/htdocs/app/bootstrap.php';

$command = $argv[1] ?? '';
$days = 200;
foreach ($argv as $arg) {
    if (preg_match('/^--days=(\d+)$/', $arg, $m)) {
        $days = min(1000, (int) $m[1]);
    }
}

$rates = new RateService();

if ($command === 'sync') {
    $rates->ensureLatest();
    $to = RateService::todayUtc();
    $from = (new DateTimeImmutable($to))->modify("-{$days} days")->format('Y-m-d');
    $stored = $rates->backfill($from, $to, $days);
    echo "Rates: latest " . ($rates->latestDate() ?: 'none') . "; filled {$stored} past day(s) since {$from}.\n";
    exit(0);
}

if ($command === 'status') {
    $db = App\Core\Database::connection();
    $latest = $rates->latestDate();
    $days = (int) $db->query('SELECT COUNT(DISTINCT rate_date) FROM exchange_rates')->fetchColumn();
    echo "Latest: " . ($latest ?: 'none') . " · {$days} day(s) stored\n";
    if ($latest !== '') {
        $table = $rates->table((new CurrencyRepository())->activeCodes(), $latest);
        foreach ((new CurrencyRepository())->activeCodes() as $code) {
            $per = $table->perUsd($code, $latest);
            printf("  %-5s %s per USD\n", $code, $per === null ? '—' : rtrim(rtrim(number_format($per, 8, '.', ''), '0'), '.'));
        }
    }
    exit(0);
}

echo "Usage: php bin/rates.php sync [--days=200] | status\n";
exit(1);
