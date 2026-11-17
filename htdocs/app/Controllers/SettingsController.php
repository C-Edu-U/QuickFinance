<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\AccountRepository;
use App\Repositories\BudgetRepository;
use App\Repositories\CurrencyRepository;
use App\Repositories\ImportRepository;
use App\Repositories\UserRepository;
use App\Services\RateService;
use App\Support\Decimal;
use App\Support\Format;
use App\Support\Text;
use DateTimeZone;

/**
 * Preferences: profile, currencies, appearance, and the user's data. Each section saves on its
 * own; the theme also saves on its own, from the swatches or the topbar.
 */
final class SettingsController
{
    public const TABS = ['profile', 'currencies', 'appearance', 'data'];
    public const THEMES = ['system', 'light', 'dark'];
    private const NAME_MAX = 100;

    private UserRepository $users;
    private int $userId;

    public function __construct()
    {
        $this->users = new UserRepository();
        $this->userId = (int) Auth::id();
    }

    public function index(Request $request): Response
    {
        $user = Auth::user() ?? [];
        $tab = in_array($request->query['tab'] ?? '', self::TABS, true) ? $request->query['tab'] : 'profile';
        $inUse = (new AccountRepository())->currenciesInUse($this->userId);

        return Response::view('pages/settings', [
            'title'      => t('nav.settings'),
            'active'     => 'settings',
            'tab'        => $tab,
            'profile'    => $user,
            'mine'       => (new CurrencyRepository())->forUser($this->userId),
            'others'     => (new CurrencyRepository())->notForUser($this->userId),
            'inUse'      => $inUse,
            'timezones'  => DateTimeZone::listIdentifiers(),
            'today'      => Format::today(),
            'lastImport' => (new ImportRepository())->recent($this->userId, 1)[0] ?? null,
            'scripts'    => ['js/settings.js'],
        ]);
    }

    public function profile(Request $request): Response
    {
        $name = Text::clean($request->input('name', ''));
        $timezone = (string) $request->input('timezone', '');
        $errors = [];
        if ($name === '') {
            $errors['name'] = t('settings.errors.name_required');
        } elseif (Text::length($name) > self::NAME_MAX) {
            $errors['name'] = t('settings.errors.name_long', ['max' => self::NAME_MAX]);
        }
        if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            $errors['timezone'] = t('settings.errors.timezone');
        }
        if ($errors !== []) {
            return Response::json(['errors' => $errors], 422);
        }
        $this->users->updateProfile($this->userId, $name, $timezone);
        return self::done(t('settings.saved'), 'profile');
    }

    /** Base currency: one of the user's own currencies. */
    public function base(Request $request): Response
    {
        $base = strtoupper((string) $request->input('base_currency', ''));
        if (!in_array($base, $this->myCodes(), true)) {
            return Response::json(['errors' => ['base_currency' => t('settings.errors.base')]], 422);
        }
        $this->users->updateBaseCurrency($this->userId, $base);
        $this->rebaseBudgets($base);
        return self::done(t('settings.saved'), 'currencies');
    }

    /** Budget limits follow the base currency, converted at today's rate. */
    private function rebaseBudgets(string $base): void
    {
        $budgets = new BudgetRepository();
        $codes = $budgets->currenciesInUse($this->userId);
        if (array_diff($codes, [$base]) === []) {
            return;
        }
        $today = Format::today();
        $rates = (new RateService())->table([...$codes, $base], $today, $this->userId);
        $decimals = (int) ((new CurrencyRepository())->find($base)['decimals'] ?? 2);
        $budgets->rebase($this->userId, $base, static function (string $amount, string $from) use ($rates, $base, $today, $decimals): ?string {
            $value = $rates->convert($amount, $from, $base, $today);
            return $value === null ? null : Decimal::round(number_format($value, $decimals + 2, '.', ''), $decimals);
        });
    }

    /** Adds any currency of the catalog to the user's list. */
    public function addCurrency(Request $request): Response
    {
        // Accepts "BOB" or "BOB — Bolivian Boliviano" as typed in the picker.
        $code = strtoupper(trim(explode(' ', trim((string) $request->input('code', '')))[0]));
        $repo = new CurrencyRepository();
        $available = array_column($repo->notForUser($this->userId), 'code');
        if (in_array($code, $this->myCodes(), true)) {
            return Response::json(['errors' => ['code' => t('settings.errors.already_added', ['code' => $code])]], 422);
        }
        if (!in_array($code, $available, true)) {
            return Response::json(['errors' => ['code' => t('settings.errors.unknown_currency')]], 422);
        }
        $repo->addForUser($this->userId, $code, filter_var($request->input('intraday', false), FILTER_VALIDATE_BOOL));
        return self::done(t('settings.currency_added', ['code' => $code]), 'currencies');
    }

    /** Refresh this currency's rate during the day (every few hours) or once a day. */
    public function intraday(Request $request): Response
    {
        $code = strtoupper((string) $request->input('code', ''));
        if (!in_array($code, $this->myCodes(), true)) {
            return Response::json(['error' => t('settings.errors.unknown_currency')], 422);
        }
        $on = filter_var($request->input('on', false), FILTER_VALIDATE_BOOL);
        (new CurrencyRepository())->setIntraday($this->userId, $code, $on);
        return Response::json(['ok' => true, 'message' => t($on ? 'settings.intraday_on' : 'settings.intraday_off', ['code' => $code])]);
    }

    /** Removes a currency from the user's list; not the base, not one an account uses. */
    public function removeCurrency(Request $request): Response
    {
        $code = strtoupper((string) $request->input('code', ''));
        $user = Auth::user() ?? [];
        if (!in_array($code, $this->myCodes(), true)) {
            return Response::json(['error' => t('settings.errors.unknown_currency')], 422);
        }
        if ($code === ($user['base_currency'] ?? '')) {
            return Response::json(['error' => t('settings.errors.remove_base')], 422);
        }
        // Budget limits normally follow the base; one left in an old currency (no rate then) keeps it.
        $inUse = array_merge((new AccountRepository())->currenciesInUse($this->userId), (new BudgetRepository())->currenciesInUse($this->userId));
        if (in_array($code, $inUse, true)) {
            return Response::json(['error' => t('settings.errors.in_use', ['codes' => $code])], 422);
        }
        (new CurrencyRepository())->removeForUser($this->userId, $code);
        return self::done(t('settings.currency_removed', ['code' => $code]), 'currencies');
    }

    /** @return list<string> */
    private function myCodes(): array
    {
        return array_column((new CurrencyRepository())->forUser($this->userId), 'code');
    }

    public function appearance(Request $request): Response
    {
        $number = (string) $request->input('number_format', '');
        $date = (string) $request->input('date_format', '');
        $week = (string) $request->input('week_start', '');

        $errors = [];
        if (!isset(Format::NUMBER_STYLES[$number])) {
            $errors['number_format'] = t('settings.errors.choice');
        }
        if (!isset(Format::DATE_STYLES[$date])) {
            $errors['date_format'] = t('settings.errors.choice');
        }
        if (!in_array($week, ['0', '1'], true)) {
            $errors['week_start'] = t('settings.errors.choice');
        }
        if ($errors !== []) {
            return Response::json(['errors' => $errors], 422);
        }
        $this->users->updateAppearance($this->userId, $number, $date, (int) $week);
        return self::done(t('settings.saved'), 'appearance');
    }

    /** Saved immediately from the theme swatches and the topbar toggle. */
    public function theme(Request $request): Response
    {
        $theme = (string) $request->input('theme', '');
        if (!in_array($theme, self::THEMES, true)) {
            return Response::json(['errors' => ['theme' => t('settings.errors.choice')]], 422);
        }
        $this->users->updateTheme($this->userId, $theme);
        return Response::json(['ok' => true]);
    }

    private static function done(string $message, string $tab): Response
    {
        Session::flash('toast', $message);
        return Response::json(['ok' => true, 'redirect' => url('/settings?tab=' . $tab)]);
    }
}
