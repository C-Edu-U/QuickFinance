<?php

/*
 * English strings. To add a language, copy this file to {locale}.php,
 * translate the values (never the keys) and set app.locale in config.
 * Missing keys fall back to English.
 */
return [
    'meta' => [
        'html_lang'     => 'en',
        // Intl locale used by the browser to format numbers and dates.
        'number_locale' => 'en-US',
    ],

    'app' => [
        'name' => 'QuickFinance',
    ],

    'nav' => [
        'sections' => [
            'ledger'   => 'Ledger',
            'analysis' => 'Analysis',
            'settings' => 'Settings',
        ],
        'dashboard'    => 'Overview',
        'transactions' => 'Transactions',
        'accounts'     => 'Accounts',
        'currencies'   => 'Currencies',
        'statistics'   => 'Statistics',
        'budgets'      => 'Budgets',
        'categories'   => 'Categories',
        'settings'     => 'Preferences',
    ],

    'shell' => [
        'open_menu'      => 'Open menu',
        'close_menu'     => 'Close menu',
        'collapse_menu'  => 'Collapse menu',
        'expand_menu'    => 'Expand menu',
        'account_menu'   => 'Account and preferences',
        'admin'          => 'Administrator',
        'base_currency'  => 'Base currency',
        'preferences'    => 'Preferences',
        'change_password' => 'Change password',
        'diagnostics'    => 'Hosting diagnostics',
        'toggle_theme'   => 'Toggle theme',
        'sign_out'       => 'Sign out',
        'search'         => 'Search',
        'search_hint'    => 'Search transactions, accounts, categories',
        'notices'        => 'Notices',
        'no_notices'     => 'Nothing needs your attention.',
        'record'         => 'Record',
    ],

    'modules' => [
        'planned'      => 'Planned for Sprint :sprint',
        'not_built'    => 'This module is not built yet',
        'dashboard'    => 'Net worth, money in and out, cash flow, balances by currency and recent movements.',
        'transactions' => 'Record expenses, income, transfers, conversions and crypto trades, then search and filter them.',
        'accounts'     => 'Bank accounts, cash, exchanges, crypto wallets and cards, each in its own currency.',
        'currencies'   => 'Balance per currency, exposure, conversion spreads and the effect of exchange rate moves.',
        'statistics'   => 'Eight charts and a comparison table over any date range.',
        'budgets'      => 'Monthly budget per category with progress and a month-end projection.',
        'categories'   => 'Expense and income categories with icon, colour, group and budget.',
        'settings'     => 'Profile, base currency, appearance and notices.',
    ],

    'auth' => [
        'signed_out' => 'Your session has ended. Sign in again.',
        'login' => [
            'title'      => 'Sign in',
            'heading'    => 'Open your ledger',
            'subheading' => 'Sign in to see your balances in every currency.',
            'email'      => 'Email',
            'password'   => 'Password',
            'remember'   => 'Keep me signed in on this device',
            'submit'     => 'Sign in',
            'forgot'     => 'Forgot your password? Ask the administrator to reset it.',
            'note'       => 'Accounts are created by the administrator.',
            'missing'    => 'Enter your email and password.',
            'failed'     => 'That email and password do not match an active account.',
            'locked'     => 'Too many failed attempts. Wait :minutes minutes and try again.',
            'signed_out' => 'You have signed out.',
        ],
        'password' => [
            'title'           => 'Change password',
            'title_forced'    => 'Choose your password',
            'heading'         => 'Change your password',
            'heading_forced'  => 'Choose your own password',
            'sub'             => 'Other devices will be signed out.',
            'sub_forced'      => 'You signed in with a temporary password. Choose your own to continue.',
            'current'         => 'Current password',
            'current_forced'  => 'Temporary password',
            'new'             => 'New password',
            'new_hint'        => 'At least :min characters.',
            'confirm'         => 'Repeat the new password',
            'submit'          => 'Save password',
            'back'            => 'Back to QuickFinance',
            'wrong_current'   => 'That is not your current password.',
            'same_as_current' => 'Choose a password different from the current one.',
            'mismatch'        => 'The two passwords do not match.',
            'saved'           => 'Password saved.',
        ],
        'password_rules' => [
            'too_short' => 'Use at least :min characters.',
            'too_long'  => 'Use at most 72 bytes; longer passwords are cut short by the hashing algorithm.',
            'spaces'    => 'The password cannot start or end with a space.',
        ],
    ],

    'health' => [
        'title'    => 'Hosting diagnostics',
        'subtitle' => 'What this server supports. Share the plain-text summary when reporting a deploy.',
        'check'    => 'Check',
        'result'   => 'Result',
        'status'   => 'Status',
        'copy'     => 'Plain-text summary',
        'groups'   => [
            'php'      => 'PHP',
            'database' => 'Database',
            'network'  => 'Outbound HTTPS',
        ],
        'statuses' => [
            'ok'   => 'OK',
            'warn' => 'Check',
            'fail' => 'Failed',
            'info' => 'Info',
        ],
    ],

    'errors' => [
        'back' => 'Back to QuickFinance',
        '404'  => ['title' => 'Page not found', 'message' => 'The address may be mistyped, or the page has moved.'],
        '405'  => ['title' => 'Method not allowed', 'message' => 'This address does not accept that kind of request.'],
        '419'  => ['title' => 'Session expired', 'message' => 'The form was open too long. Go back, reload the page and try again.'],
        '500'  => ['title' => 'Something went wrong', 'message' => 'The error has been logged. Try again in a moment.'],
    ],

    // Strings the browser needs (assets/js). Exposed as window.QF.i18n.
    'js' => [
        'today'          => 'Today',
        'yesterday'      => 'Yesterday',
        'show_password'  => 'Show password',
        'hide_password'  => 'Hide password',
        'collapse_menu'  => 'Collapse menu',
        'expand_menu'    => 'Expand menu',
        'request_failed' => 'The request failed. Check your connection and try again.',
    ],
];
