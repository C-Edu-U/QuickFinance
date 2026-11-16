<?php

/*
 * Demo data for local development: a separate demo account with the life of
 * a Bolivian digital nomad over last month and this month (up to today), so
 * every page has something real-looking to show.
 *
 *   docker compose exec app php /var/www/bin/demo.php             create if missing
 *   docker compose exec app php /var/www/bin/demo.php --reset     delete and rebuild
 *
 * The account comes from QF_DEMO_EMAIL / QF_DEMO_PASSWORD in .env
 * (defaults: demo@quickfinance.local / quickfinance-demo). The app container
 * runs this on every start, so the demo exists after `docker compose up`.
 *
 * Dates are relative to today and amounts come from a fixed random seed.
 * Conversions use the stored market rate of their day (fixed fallbacks when
 * no rates are stored yet). Only the demo account is ever created or deleted
 * here; admin accounts are refused. Local only (APP_ENV=local).
 */

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\AccountRepository;
use App\Repositories\BudgetRepository;
use App\Repositories\CardRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\CurrencyRepository;
use App\Repositories\ReconciliationRepository;
use App\Repositories\SavedViewRepository;
use App\Repositories\UserRepository;
use App\Services\Ledger;
use App\Services\PasswordPolicy;
use App\Services\RateService;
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

/* ---------- The demo user ---------- */
$uid = $users->create($email, 'Demo Nomad', PasswordPolicy::hash($password), 'user');
$users->updatePassword($uid, PasswordPolicy::hash($password), false);
(new UserProvisioner())->provision($uid);
// The currencies this nomad actually uses, base USD.
(new CurrencyRepository())->setForUser($uid, ['USD', 'BOB', 'USDT', 'USDC', 'BRL', 'EUR']);
Database::connection()->prepare("UPDATE users SET timezone = 'America/La_Paz' WHERE id = ?")->execute([$uid]);
Format::configure(['timezone' => 'America/La_Paz']);
$today = new DateTimeImmutable(Format::today());
mt_srand(2026);

/* ---------- Accounts and cards ---------- */
$start = $today->modify('first day of last month')->format('Y-m-d');
$accountRepo = new AccountRepository();
$acc = [];
foreach ([
    'bcp'       => ['BCP Bolivia', 'bank', 'BOB', '14200.00', '3021'],
    'ganadero'  => ['Banco Ganadero', 'bank', 'BOB', '6850.00', '7715'],
    'gan_visa'  => ['Banco Ganadero Visa', 'credit', 'BOB', '-1240.00', '4417'],
    'presto'    => ['Presto', 'credit', 'BOB', '-380.00', '2210'],
    'wise'      => ['Wise', 'bank', 'USD', '1920.00', '5560'],
    'takenos'   => ['Takenos', 'bank', 'USD', '2650.00', null],
    'meru'      => ['Meru', 'wallet', 'USDC', '3100.00', null],
    'nubank'    => ['Nubank', 'bank', 'BRL', '820.00', '0192'],
    'binance'   => ['Binance', 'exchange', 'USDT', '2450.00', null],
] as $key => [$name, $kind, $ccy, $open, $last4]) {
    $acc[$key] = $accountRepo->create($uid, [
        'name' => $name, 'kind' => $kind, 'currency_code' => $ccy, 'opening_balance' => $open,
        'opening_date' => $start, 'last4' => $last4, 'include_in_net_worth' => 1,
    ]);
}
$cards = new CardRepository();
$card = [
    'gan_visa' => $cards->create($uid, ['account_id' => $acc['gan_visa'], 'name' => 'Banco Ganadero Visa', 'kind' => 'credit', 'last4' => '4417']),
    'presto'   => $cards->create($uid, ['account_id' => $acc['presto'], 'name' => 'Presto', 'kind' => 'credit', 'last4' => '2210']),
];

/* ---------- Helpers ---------- */
$categories = [];
foreach ((new CategoryRepository())->forUser($uid) as $c) {
    $categories[$c['kind']][$c['name']] = (int) $c['id'];
}
$ledger = new Ledger();
$count = 0;
$record = static function (array $movement) use ($ledger, $uid, &$count): void {
    [$id, $errors] = $ledger->save($uid, $movement);
    if ($id === null) {
        throw new RuntimeException('Demo movement rejected: ' . json_encode($errors) . ' ' . json_encode($movement));
    }
    $count++;
};
/** A day of a month, or null when it is still in the future. */
$on = static function (DateTimeImmutable $month, int $day) use ($today): ?string {
    $date = $month->setDate((int) $month->format('Y'), (int) $month->format('m'), min($day, (int) $month->format('t')));
    return $date > $today ? null : $date->format('Y-m-d');
};
/** Random amount between $min and $max with $dec decimals, as an exact string. */
$amount = static function (float $min, float $max, int $dec = 2): string {
    return number_format($min + (mt_rand() / mt_getrandmax()) * ($max - $min), $dec, '.', '');
};
$market = (new RateService())->table(['USD', 'BOB', 'USDT', 'USDC', 'BRL'], $today->format('Y-m-d'));
$fallback = ['USDT>BOB' => 11.6, 'USD>USDC' => 1.0, 'USD>USDT' => 1.0, 'USD>BRL' => 5.6];
/** What $out of $from buys in $to on $date, minus a margin, as an exact string. */
$convert = static function (string $out, string $from, string $to, string $date, float $margin, int $dec = 2) use ($market, $fallback): string {
    $rate = $market->rate($from, $to, $date) ?? $fallback["{$from}>{$to}"];
    return number_format((float) $out * $rate * (1 - $margin), $dec, '.', '');
};
$expense = static fn (int $account, string $category, string $amt, string $date, array $extra = []): array => [
    'type' => 'expense', 'account_id' => $account, 'category_id' => $categories['expense'][$category], 'amount' => $amt, 'occurred_on' => $date,
] + $extra;
$income = static fn (int $account, string $category, string $amt, string $date, array $extra = []): array => [
    'type' => 'income', 'account_id' => $account, 'category_id' => $categories['income'][$category], 'amount' => $amt, 'occurred_on' => $date,
] + $extra;

/* ---------- Last month and this month ---------- */
foreach ([1, 0] as $m) {
    $month = $today->modify("first day of -{$m} months");
    $d = static fn (int $day): ?string => $on($month, $day);

    // Income: a US client pays the monthly retainer to Takenos; side projects through Wise.
    if ($date = $d(1)) {
        $record($income($acc['takenos'], 'Salary', '3200.00', $date, ['description' => 'Monthly retainer — Northwind Studio', 'tags' => 'work']));
    }
    if ($date = $d(15)) {
        $record($income($acc['wise'], 'Sales', $m === 1 ? '650.00' : '450.00', $date,
            ['description' => $m === 1 ? 'Landing page — Acme Labs' : 'Logo refresh — Café Altura', 'tags' => 'work']));
    }

    // Moving money: savings to Meru, USDT to bolivianos through Binance P2P, cash between banks.
    if ($date = $d(2)) {
        $record(['type' => 'trade', 'from_account_id' => $acc['takenos'], 'to_account_id' => $acc['meru'], 'amount' => '1000.00',
            'to_amount' => $convert('1000', 'USD', 'USDC', $date, 0.002), 'fee' => '2.50', 'occurred_on' => $date,
            'description' => 'Savings to Meru (USDC)', 'tags' => 'savings']);
    }
    if ($date = $d(3)) {
        $usdt = $m === 1 ? '400.00' : '350.00';
        $record(['type' => 'conversion', 'from_account_id' => $acc['binance'], 'to_account_id' => $acc['bcp'], 'amount' => $usdt,
            'to_amount' => $convert($usdt, 'USDT', 'BOB', $date, 0.015), 'occurred_on' => $date,
            'description' => 'Binance P2P: USDT → BOB', 'tags' => 'nomad']);
    }
    if ($date = $d(5)) {
        $record(['type' => 'transfer', 'from_account_id' => $acc['bcp'], 'to_account_id' => $acc['ganadero'], 'amount' => '1500.00',
            'occurred_on' => $date, 'description' => 'Top up Banco Ganadero']);
    }

    // Home in Santa Cruz.
    if ($date = $d(1)) {
        $record($expense($acc['bcp'], 'Housing', '3800.00', $date, ['description' => 'Rent — apartment in Equipetrol', 'tags' => 'housing']));
    }
    if ($date = $d(8)) {
        $record($expense($acc['ganadero'], 'Utilities', $amount(180, 245), $date, ['description' => 'CRE electricity + Saguapac water']));
    }
    if ($date = $d(9)) {
        $record($expense($acc['ganadero'], 'Phone bill', '120.00', $date, ['description' => 'Tigo mobile plan', 'tags' => 'subscriptions']));
        $record($expense($acc['bcp'], 'Bill payments', '290.00', $date, ['description' => 'Fiber internet — Tigo', 'tags' => 'work, subscriptions']));
    }

    // Work tools, paid in dollars from Wise.
    if ($date = $d(4)) {
        $record($expense($acc['wise'], 'Office', '120.00', $date, ['description' => 'Coworking pass — Santa Cruz', 'tags' => 'work, nomad']));
    }
    if ($date = $d(10)) {
        $record($expense($acc['wise'], 'Digital services', '15.00', $date, ['description' => 'Figma', 'tags' => 'work, subscriptions']));
        $record($expense($acc['wise'], 'Digital services', '10.00', $date, ['description' => 'Notion', 'tags' => 'work, subscriptions']));
        $record($expense($acc['wise'], 'Entertainment', '5.99', $date, ['description' => 'Spotify', 'tags' => 'subscriptions']));
    }
    if ($date = $d(11)) {
        $record($expense($acc['wise'], 'Fees', '1.20', $date, ['description' => 'Wise transfer fee', 'adjustment' => 'fee']));
    }

    // Everyday life on the two credit cards and the debit accounts.
    foreach ([3, 9, 16, 23, 29] as $day) {
        if ($date = $d($day)) {
            $record($expense($acc['gan_visa'], 'Groceries', $amount(180, 520), $date,
                ['description' => 'Groceries', 'merchant' => mt_rand(0, 1) ? 'Hipermaxi' : 'Fidalga', 'card_id' => $card['gan_visa']]));
        }
    }
    foreach ([2, 6, 10, 13, 17, 20, 24, 27] as $day) {
        if ($date = $d($day)) {
            $record($expense($acc['presto'], 'Food & drink', $amount(45, 140), $date,
                ['description' => 'Lunch', 'merchant' => ['Jardín de Asia', 'Casa del Camba', 'Lorca', 'Pizzería Marguerita'][mt_rand(0, 3)], 'card_id' => $card['presto']]));
        }
    }
    foreach ([4, 7, 11, 14, 18, 21, 25, 28] as $day) {
        if ($date = $d($day)) {
            $record($expense($acc['ganadero'], 'Transport', $amount(15, 45), $date, ['description' => mt_rand(0, 1) ? 'Yango ride' : 'inDrive ride']));
        }
    }
    foreach ([5, 12, 19, 26] as $day) {
        if ($date = $d($day)) {
            $record($expense($acc['ganadero'], 'Drinks', $amount(18, 35), $date, ['description' => 'Specialty coffee', 'merchant' => 'Café Typica']));
        }
    }
    if ($date = $d(12)) {
        $record($expense($acc['ganadero'], 'Sports', '250.00', $date, ['description' => 'Gym membership', 'tags' => 'health']));
    }
    if ($date = $d(20)) {
        $record($expense($acc['gan_visa'], 'Social', $amount(220, 480), $date, ['description' => 'Dinner with friends', 'card_id' => $card['gan_visa'], 'tags' => 'social']));
    }

    // Paying the credit cards from BCP.
    if ($date = $d(25)) {
        $record(['type' => 'transfer', 'from_account_id' => $acc['bcp'], 'to_account_id' => $acc['gan_visa'], 'amount' => '1800.00',
            'occurred_on' => $date, 'description' => 'Pay Banco Ganadero Visa']);
        $record(['type' => 'transfer', 'from_account_id' => $acc['bcp'], 'to_account_id' => $acc['presto'], 'amount' => '700.00',
            'occurred_on' => $date, 'description' => 'Pay Presto']);
    }

    // Small adjustments: they count in balances but not in spending averages.
    if ($date = $d(26)) {
        $record($income($acc['gan_visa'], 'Other income', $amount(18, 40), $date, ['description' => 'Card cashback', 'adjustment' => 'cashback']));
    }
    if ($date = $d(28)) {
        $record($income($acc['meru'], 'Other income', $amount(8, 12), $date, ['description' => 'Meru yield', 'adjustment' => 'interest']));
    }
}

/* ---------- Last month: a week in São Paulo ---------- */
$last = $today->modify('first day of last month');
$tripDay = static fn (int $day): string => $last->setDate((int) $last->format('Y'), (int) $last->format('m'), $day)->format('Y-m-d');
$record(['type' => 'trade', 'from_account_id' => $acc['wise'], 'to_account_id' => $acc['binance'], 'amount' => '500.00',
    'to_amount' => $convert('500', 'USD', 'USDT', $tripDay(7), 0.003), 'fee' => '1.00', 'occurred_on' => $tripDay(7), 'description' => 'Fund Binance']);
$record(['type' => 'conversion', 'from_account_id' => $acc['wise'], 'to_account_id' => $acc['nubank'], 'amount' => '300.00',
    'to_amount' => $convert('300', 'USD', 'BRL', $tripDay(16), 0.006), 'fee' => '1.50', 'occurred_on' => $tripDay(16),
    'description' => 'USD → BRL for São Paulo', 'tags' => 'trip']);
$record($expense($acc['wise'], 'Travel', '312.00', $tripDay(17), ['description' => 'Flight VVI → GRU', 'tags' => 'trip, nomad']));
$record($expense($acc['nubank'], 'Housing', '650.00', $tripDay(18), ['description' => 'Airbnb Pinheiros — 5 nights', 'tags' => 'trip']));
$record($expense($acc['nubank'], 'Food & drink', '184.40', $tripDay(19), ['description' => 'Dinner in Vila Madalena', 'tags' => 'trip']));
$record($expense($acc['nubank'], 'Transport', '62.30', $tripDay(20), ['description' => 'Metro and Uber', 'tags' => 'trip']));
$record($expense($acc['nubank'], 'Health', '210.00', $tripDay(21), ['description' => 'Pharmacy',
    'note' => "Travel insurance should cover this.\nClaim sent.", 'tags' => 'trip, health']));
$record($income($acc['nubank'], 'Reimbursement', '45.00', $tripDay(23), ['description' => 'Partial refund — Airbnb', 'adjustment' => 'refund', 'tags' => 'trip']));
$record($expense($acc['gan_visa'], 'Gifts', '350.00', $tripDay(27), ['description' => 'Birthday gift for Mom', 'card_id' => $card['gan_visa'],
    'exclude_from_stats' => true]));

/* ---------- This month: a weekend in Samaipata ---------- */
$back = static fn (int $days): string => $today->modify("-{$days} days")->format('Y-m-d');
if ((int) $today->format('d') >= 8) {
    $record($expense($acc['ganadero'], 'Travel', '70.00', $back(6), ['description' => 'Bus to Samaipata', 'tags' => 'trip']));
    $record($expense($acc['presto'], 'Housing', '420.00', $back(5), ['description' => 'Cabin in Samaipata — 2 nights', 'card_id' => $card['presto'], 'tags' => 'trip']));
    $record($expense($acc['ganadero'], 'Food & drink', '135.00', $back(4), ['description' => 'Wine tasting — Uvairenda', 'tags' => 'trip']));
}
$record($expense($acc['takenos'], 'Fees', '2.50', $back(1), ['description' => 'Takenos withdrawal fee', 'adjustment' => 'fee']));

/* ---------- Saved views ---------- */
$views = new SavedViewRepository();
$views->create($uid, 'Work income', TransactionFilters::fromQuery(['type' => 'income', 'tag' => 'work'])->canonical());
$views->create($uid, 'Credit cards', TransactionFilters::fromQuery(['account' => [$acc['gan_visa'], $acc['presto']]])->canonical());
$views->create($uid, 'Spending in bolivianos', TransactionFilters::fromQuery(['type' => 'expense', 'currency' => ['BOB']])->canonical());

/* ---------- Budgets, in USD, since last month ---------- */
$budgets = new BudgetRepository();
$budgetCount = 0;
foreach ([
    'Housing'          => ['400', false],
    'Groceries'        => ['120', false],
    'Food & drink'     => ['70', false],
    'Transport'        => ['25', true],
    'Drinks'           => ['8', true],
    'Social'           => ['30', false],
    'Office'           => ['100', false],
] as $name => [$limit, $rollover]) {
    $budgets->create($uid, ['category_id' => $categories['expense'][$name], 'amount' => $limit, 'currency_code' => 'USD',
        'rollover' => $rollover, 'starts_on' => $start]);
    $budgetCount++;
}

/* ---------- Balance checks: two accounts match, Wise is missing a small fee ---------- */
$checks = new ReconciliationRepository();
$checkDays = [
    'binance' => $today->modify('last day of last month')->format('Y-m-d'),
    'bcp'     => $back(1),
    'wise'    => $back(1),
];
foreach ($checkDays as $key => $day) {
    $recorded = (string) $checks->recordedOn($uid, $acc[$key], $day);
    // The bank app shows 3.40 less on Wise: a card fee nobody recorded.
    $actual = $key === 'wise' ? number_format((float) $recorded - 3.40, 2, '.', '') : $recorded;
    $checks->create($uid, ['account_id' => $acc[$key], 'checked_on' => $day, 'actual' => $actual, 'recorded' => $recorded]);
}

echo "Demo data: " . ($reset ? 'rebuilt' : 'created') . " {$email} with " . count($acc) . " accounts, " . count($card) . " cards, {$count} movements, {$budgetCount} budgets and " . count($checkDays) . " balance checks.\n";
echo "Sign in with {$email} / the QF_DEMO_PASSWORD from .env.\n";
