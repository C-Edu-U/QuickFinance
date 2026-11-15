<?php

/*
 * Demo data for local development: a separate demo account with about six
 * months of realistic activity, so every page has something to show.
 *
 *   docker compose exec app php /var/www/bin/demo.php             create if missing
 *   docker compose exec app php /var/www/bin/demo.php --reset     delete and rebuild
 *
 * The account comes from QF_DEMO_EMAIL / QF_DEMO_PASSWORD in .env
 * (defaults: demo@quickfinance.local / quickfinance-demo). The app container
 * runs this on every start, so the demo exists after `docker compose up`.
 *
 * Dates are relative to today and amounts come from a fixed random seed, so
 * a rebuild always gives the same story, ending today. Only the demo
 * account is ever created or deleted here; no other account is touched.
 * Refuses to run outside APP_ENV=local.
 */

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\AccountRepository;
use App\Repositories\CardRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\SavedViewRepository;
use App\Repositories\UserRepository;
use App\Services\Ledger;
use App\Services\PasswordPolicy;
use App\Services\TransactionFilters;
use App\Services\UserProvisioner;
use App\Support\Format;

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}
require dirname(__DIR__) . '/htdocs/app/bootstrap.php';

if (getenv('APP_ENV') !== 'local') {
    echo "Demo data: only in the local Docker environment (APP_ENV=local).\n";
    exit(1);
}

$email = UserRepository::normalizeEmail((string) (getenv('QF_DEMO_EMAIL') ?: 'demo@quickfinance.local'));
$password = (string) (getenv('QF_DEMO_PASSWORD') ?: 'quickfinance-demo');
$reset = in_array('--reset', $argv, true);

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || PasswordPolicy::problem($password) !== null) {
    echo "Demo data: QF_DEMO_EMAIL must be an email and QF_DEMO_PASSWORD at least " . PasswordPolicy::MIN_LENGTH . " characters.\n";
    exit(1);
}

$users = new UserRepository();
$existing = $users->findByEmail($email);
if ($existing !== null && $existing['role'] === 'admin') {
    echo "Demo data: {$email} is an admin account; refusing to use it for demo data.\n";
    exit(1);
}
if ($existing !== null && !$reset) {
    echo "Demo data: {$email} exists. Nothing to do (use --reset to rebuild it).\n";
    exit(0);
}
if ($existing !== null) {
    // Everything of the demo account goes with it (ON DELETE CASCADE).
    Database::connection()->prepare('DELETE FROM users WHERE id = ?')->execute([$existing['id']]);
}

$uid = $users->create($email, 'Demo', PasswordPolicy::hash($password), 'user');
$users->updatePassword($uid, PasswordPolicy::hash($password), false);
(new UserProvisioner())->provision($uid);
Format::configure(['timezone' => 'UTC']);
$today = new DateTimeImmutable(Format::today());
mt_srand(2026);

/* ---------- Accounts and cards ---------- */
$start = $today->modify('first day of -5 months')->format('Y-m-d');
$accountRepo = new AccountRepository();
$acc = [];
foreach ([
    'bancolombia' => ['Bancolombia Savings', 'bank', 'COP', '3850000', '4471'],
    'cash_cop'    => ['Cash COP', 'cash', 'COP', '420000', null],
    'wise'        => ['Wise Multi-currency', 'bank', 'EUR', '1180.40', '8820'],
    'revolut'     => ['Revolut', 'bank', 'USD', '940.15', '3310'],
    'nubank'      => ['Nu Bank', 'bank', 'BRL', '2160.40', '0192'],
    'binance'     => ['Binance', 'exchange', 'USDT', '4200', null],
    'ledger'      => ['Ledger Cold Wallet', 'wallet', 'BTC', '0.13200000', null],
    'cash_usd'    => ['Cash USD', 'cash', 'USD', '180', null],
] as $key => [$name, $kind, $ccy, $open, $last4]) {
    $acc[$key] = $accountRepo->create($uid, [
        'name' => $name, 'kind' => $kind, 'currency_code' => $ccy, 'opening_balance' => $open,
        'opening_date' => $start, 'last4' => $last4, 'include_in_net_worth' => 1,
    ]);
}
$cards = new CardRepository();
$card = [
    'revolut'     => $cards->create($uid, ['account_id' => $acc['revolut'], 'name' => 'Revolut Metal', 'kind' => 'debit', 'last4' => '3310']),
    'bancolombia' => $cards->create($uid, ['account_id' => $acc['bancolombia'], 'name' => 'Bancolombia Debit', 'kind' => 'debit', 'last4' => '4471']),
    'nubank'      => $cards->create($uid, ['account_id' => $acc['nubank'], 'name' => 'Nu Credit', 'kind' => 'credit', 'last4' => '0192']),
];

/* ---------- Helpers ---------- */
$categories = [];
foreach ((new CategoryRepository())->forUser($uid) as $c) {
    $categories[$c['kind']][$c['name']] = (int) $c['id'];
}
$ledger = new Ledger();

// Conversions use the stored market rate of their day, minus a realistic
// exchange margin; fixed fallbacks when no rates have been fetched yet.
$market = (new App\Services\RateService())->table(['USD', 'EUR', 'COP', 'BRL', 'USDT', 'BTC'], $today->format('Y-m-d'));
$fallback = ['USDT>COP' => 3320.0, 'USDT>USD' => 0.9995, 'USDT>BTC' => 0.0000150, 'EUR>BRL' => 6.2];
/** What $out of $from buys in $to on $date, as an exact string with $dec decimals. */
$convert = static function (string $out, string $from, string $to, string $date, float $margin, int $dec) use ($market, $fallback): string {
    $rate = $market->rate($from, $to, $date) ?? $fallback["{$from}>{$to}"];
    return number_format((float) $out * $rate * (1 - $margin), $dec, '.', '');
};
$count = 0;
$record = static function (array $movement) use ($ledger, $uid, &$count): void {
    [$id, $errors] = $ledger->save($uid, $movement);
    if ($id === null) {
        throw new RuntimeException('Demo movement rejected: ' . json_encode($errors) . ' ' . json_encode($movement));
    }
    $count++;
};
/** A day of a month, never after today. */
$on = static function (DateTimeImmutable $month, int $day) use ($today): ?string {
    $date = $month->setDate((int) $month->format('Y'), (int) $month->format('m'), min($day, (int) $month->format('t')));
    return $date > $today ? null : $date->format('Y-m-d');
};
/** Random amount between $min and $max with $dec decimals, as an exact string. */
$amount = static function (float $min, float $max, int $dec): string {
    $value = $min + (mt_rand() / mt_getrandmax()) * ($max - $min);
    return number_format($value, $dec, '.', '');
};
$expense = static fn (string $account, string $category, string $amt, string $date, array $extra = []): array => [
    'type' => 'expense', 'account_id' => $account, 'category_id' => $categories['expense'][$category], 'amount' => $amt, 'occurred_on' => $date,
] + $extra;
$income = static fn (string $account, string $category, string $amt, string $date, array $extra = []): array => [
    'type' => 'income', 'account_id' => $account, 'category_id' => $categories['income'][$category], 'amount' => $amt, 'occurred_on' => $date,
] + $extra;

/* ---------- Six months of life ---------- */
for ($m = 5; $m >= 0; $m--) {
    $month = $today->modify("first day of -{$m} months");
    $d = static fn (int $day): ?string => $on($month, $day);

    // Income: salary in USDT, rent from a flat in Medellín, the odd freelance job.
    if ($date = $d(1)) {
        $record($income((string) $acc['binance'], 'Salary', '2400.00', $date, ['description' => 'Salary — Acme Corp', 'tags' => 'work']));
    }
    if ($date = $d(5)) {
        $record($income((string) $acc['bancolombia'], 'Rental income', '1800000', $date, ['description' => 'Apartment rent', 'tags' => 'passive']));
    }
    if ($m % 2 === 0 && ($date = $d(17))) {
        $record($income((string) $acc['wise'], 'Sales', $amount(280, 650, 2), $date, ['description' => 'Freelance — logo design', 'tags' => 'work']));
    }

    // Monthly conversion USDT → COP for living costs, with the exchange fee.
    if ($date = $d(3)) {
        $out = $amount(450, 600, 0) . '.00';
        $record(['type' => 'conversion', 'from_account_id' => $acc['binance'], 'to_account_id' => $acc['bancolombia'],
            'amount' => $out, 'to_amount' => $convert($out, 'USDT', 'COP', $date, 0.006 + mt_rand(0, 8) / 1000, 0), 'fee' => '2.50', 'occurred_on' => $date,
            'description' => 'USDT → COP for the month', 'tags' => 'nomad']);
    }
    // Dollars for card spending: USDT → USD (a stablecoin trade).
    if ($date = $d(1)) {
        $record(['type' => 'trade', 'from_account_id' => $acc['binance'], 'to_account_id' => $acc['revolut'],
            'amount' => '800.00', 'to_amount' => $convert('800', 'USDT', 'USD', $date, 0.001, 2), 'fee' => '0.80', 'occurred_on' => $date, 'description' => 'USDT → USD for the card']);
    }
    // Cash withdrawal with an ATM fee.
    if ($date = $d(6)) {
        $record(['type' => 'transfer', 'from_account_id' => $acc['bancolombia'], 'to_account_id' => $acc['cash_cop'],
            'amount' => '400000', 'fee' => '7500', 'occurred_on' => $date, 'description' => 'ATM withdrawal']);
    }

    // Housing and bills.
    if ($date = $d(2)) {
        $record($expense((string) $acc['revolut'], 'Housing', '620.00', $date, ['description' => 'Airbnb Medellín', 'card_id' => $card['revolut'], 'tags' => 'nomad, housing']));
    }
    if ($date = $d(8)) {
        $record($expense((string) $acc['bancolombia'], 'Bill payments', $amount(160000, 230000, 0), $date, ['description' => 'Utilities', 'tags' => 'recurring']));
    }
    if ($date = $d(9)) {
        $record($expense((string) $acc['bancolombia'], 'Phone bill', '68000', $date, ['description' => 'Claro mobile plan', 'tags' => 'recurring']));
    }
    if ($date = $d(10)) {
        $record($expense((string) $acc['revolut'], 'Digital services', '15.00', $date, ['description' => 'Figma subscription', 'card_id' => $card['revolut'], 'tags' => 'work, recurring']));
        $record($expense((string) $acc['revolut'], 'Entertainment', '13.99', $date, ['description' => 'Netflix', 'card_id' => $card['revolut'], 'tags' => 'recurring']));
    }
    if ($date = $d(4)) {
        $record($expense((string) $acc['wise'], 'Office', '180.00', $date, ['description' => 'Coworking — monthly pass', 'tags' => 'work, nomad']));
    }

    // Food, drinks, transport: several times a month.
    foreach ([3, 7, 11, 14, 18, 21, 25, 28] as $day) {
        if ($date = $d($day)) {
            $record($expense((string) $acc['bancolombia'], 'Groceries', $amount(90000, 290000, 0), $date,
                ['description' => 'Groceries', 'merchant' => mt_rand(0, 1) ? 'Éxito' : 'Carulla', 'card_id' => $card['bancolombia']]));
        }
    }
    foreach ([2, 5, 9, 12, 16, 19, 23, 26, 29] as $day) {
        if ($date = $d($day)) {
            $record($expense((string) $acc['cash_cop'], 'Food & drink', $amount(18000, 65000, 0), $date,
                ['description' => 'Lunch', 'merchant' => ['Café Quindío', 'Crepes & Waffles', 'El Cielo Bistro', 'Mercado del Río'][mt_rand(0, 3)]]));
        }
    }
    foreach ([4, 13, 22, 27] as $day) {
        if ($date = $d($day)) {
            $record($expense((string) $acc['cash_cop'], 'Drinks', $amount(9000, 24000, 0), $date, ['description' => 'Specialty coffee']));
            $record($expense((string) $acc['revolut'], 'Transport', $amount(4, 22, 2), $date, ['description' => 'Uber', 'card_id' => $card['revolut']]));
        }
    }
    if ($date = $d(20)) {
        $record($expense((string) $acc['bancolombia'], 'Social', $amount(90000, 220000, 0), $date, ['description' => 'Dinner with friends', 'tags' => 'social']));
    }

    // Small adjustments: they count in balances but not in spending averages.
    if ($date = $d(12)) {
        $record($income((string) $acc['revolut'], 'Other income', $amount(2, 9, 2), $date, ['description' => 'Revolut cashback', 'adjustment' => 'cashback']));
    }
    if ($date = $d(28)) {
        $record($income((string) $acc['binance'], 'Other income', $amount(8, 16, 2), $date, ['description' => 'Simple Earn interest', 'adjustment' => 'interest']));
    }
}

/* ---------- One-off moments ---------- */
$back = static fn (int $days): string => $today->modify("-{$days} days")->format('Y-m-d');
$record(['type' => 'trade', 'from_account_id' => $acc['binance'], 'to_account_id' => $acc['ledger'], 'amount' => '1000.00',
    'to_amount' => $convert('1000', 'USDT', 'BTC', $back(75), 0.001, 8), 'fee' => '1.00', 'occurred_on' => $back(75), 'description' => 'Buy BTC', 'tags' => 'crypto']);
$record(['type' => 'trade', 'from_account_id' => $acc['binance'], 'to_account_id' => $acc['ledger'], 'amount' => '500.00',
    'to_amount' => $convert('500', 'USDT', 'BTC', $back(20), 0.001, 8), 'fee' => '0.50', 'occurred_on' => $back(20), 'description' => 'Buy BTC (dip)', 'tags' => 'crypto']);
$record(['type' => 'conversion', 'from_account_id' => $acc['wise'], 'to_account_id' => $acc['nubank'], 'amount' => '300.00',
    'to_amount' => $convert('300', 'EUR', 'BRL', $back(110), 0.012, 2), 'fee' => '1.80', 'occurred_on' => $back(110), 'description' => 'EUR → BRL for São Paulo', 'tags' => 'trip']);
$record($expense((string) $acc['revolut'], 'Travel', '312.00', $back(108), ['description' => 'Flight BOG → GRU', 'tags' => 'trip', 'card_id' => $card['revolut']]));
$record($expense((string) $acc['nubank'], 'Housing', '1250.00', $back(104), ['description' => 'Hotel São Paulo — 5 nights', 'tags' => 'trip', 'card_id' => $card['nubank']]));
$record($expense((string) $acc['nubank'], 'Food & drink', '186.40', $back(103), ['description' => 'Dinner in Vila Madalena', 'tags' => 'trip', 'card_id' => $card['nubank']]));
$record($expense((string) $acc['nubank'], 'Health', '320.00', $back(101), ['description' => 'Medical consultation', 'tags' => 'trip, health',
    'note' => "Travel insurance should reimburse this.\nClaim number pending."]));
$record($income((string) $acc['nubank'], 'Reimbursement', '320.00', $back(60), ['description' => 'Insurance reimbursement', 'adjustment' => 'refund', 'tags' => 'health']));
$record($expense((string) $acc['revolut'], 'Insurance', '240.00', $back(150), ['description' => 'Travel insurance — yearly', 'card_id' => $card['revolut']]));
$record($expense((string) $acc['revolut'], 'Clothing', '89.90', $back(45), ['description' => 'Running shoes', 'card_id' => $card['revolut']]));
$record($expense((string) $acc['revolut'], 'Education', '49.00', $back(33), ['description' => 'Online course', 'tags' => 'work']));
$record($income((string) $acc['revolut'], 'Dividends', '86.20', $back(25), ['description' => 'VOO dividends', 'tags' => 'investment']));
$record($expense((string) $acc['binance'], 'Fees', '3.10', $back(15), ['description' => 'Network withdrawal fee', 'adjustment' => 'fee']));
$record(['type' => 'transfer', 'from_account_id' => $acc['revolut'], 'to_account_id' => $acc['cash_usd'], 'amount' => '200.00',
    'occurred_on' => $back(9), 'description' => 'Cash for the trip to Cartagena', 'tags' => 'trip']);
$record($expense((string) $acc['cash_usd'], 'Travel', '146.00', $back(7), ['description' => 'Boat tour, Rosario islands', 'tags' => 'trip',
    'exclude_from_stats' => true]));

/* ---------- Saved views ---------- */
$views = new SavedViewRepository();
$views->create($uid, 'Nomad spending', TransactionFilters::fromQuery(['type' => 'expense', 'tag' => 'nomad'])->canonical());
$views->create($uid, 'Crypto and conversions', TransactionFilters::fromQuery(['type' => 'moves'])->canonical());
$views->create($uid, 'Trips this year', TransactionFilters::fromQuery(['tag' => 'trip', 'period' => 'this_year'])->canonical());

echo "Demo data: " . ($reset ? 'rebuilt' : 'created') . " {$email} with " . count($acc) . " accounts, " . count($card) . " cards and {$count} movements.\n";
echo "Sign in with {$email} / the QF_DEMO_PASSWORD from .env.\n";
