<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\AccountRepository;
use App\Repositories\CurrencyRepository;
use App\Repositories\UserRepository;
use App\Support\Format;
use App\Support\Text;
use DateTimeZone;

/**
 * Preferences: profile, currencies, appearance. Each section saves on its
 * own; the theme also saves on its own, from the swatches or the topbar.
 */
final class SettingsController
{
    public const TABS = ['profile', 'currencies', 'appearance'];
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
            'currencies' => (new CurrencyRepository())->allWithUserState($this->userId),
            'inUse'      => $inUse,
            'timezones'  => DateTimeZone::listIdentifiers(),
            'today'      => Format::today(),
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

    public function currencies(Request $request): Response
    {
        $repo = new CurrencyRepository();
        $known = array_column($repo->allWithUserState($this->userId), 'code');
        $chosen = $request->input('currencies', []);
        $chosen = is_array($chosen) ? array_values(array_unique(array_map('strval', $chosen))) : [];
        $base = strtoupper((string) $request->input('base_currency', ''));

        $errors = [];
        if (array_diff($chosen, $known) !== []) {
            $errors['currencies'] = t('settings.errors.unknown_currency');
        }
        if (!in_array($base, $known, true)) {
            $errors['base_currency'] = t('settings.errors.base');
        } elseif (!in_array($base, $chosen, true)) {
            $chosen[] = $base;   // the base currency is always on
        }
        $missing = array_diff((new AccountRepository())->currenciesInUse($this->userId), $chosen);
        if ($missing !== []) {
            $errors['currencies'] = t('settings.errors.in_use', ['codes' => implode(', ', $missing)]);
        }
        if ($errors !== []) {
            return Response::json(['errors' => $errors], 422);
        }

        // Keep the global display order.
        $ordered = array_values(array_filter($known, static fn (string $c) => in_array($c, $chosen, true)));
        $repo->setForUser($this->userId, $ordered);
        $this->users->updateBaseCurrency($this->userId, $base);
        return self::done(t('settings.saved'), 'currencies');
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
