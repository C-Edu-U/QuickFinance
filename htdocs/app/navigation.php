<?php

/*
 * Sidebar structure and module registry. The sidebar and routes.php both
 * read from here, so a module is added in one place. 'sprint' marks where
 * the module is built in docs/PLAN.md; it drives the placeholder page
 * until the real controller replaces it.
 */
return [
    ['section' => 'nav.sections.ledger'],
    ['id' => 'dashboard',    'path' => '/dashboard',    'icon' => 'bi-journal-text',      'sprint' => '5'],
    ['id' => 'transactions', 'path' => '/transactions', 'icon' => 'bi-list-ul',           'sprint' => '3'],
    ['id' => 'accounts',     'path' => '/accounts',     'icon' => 'bi-wallet2',           'sprint' => '2'],
    ['id' => 'currencies',   'path' => '/currencies',   'icon' => 'bi-currency-exchange', 'sprint' => '4'],
    ['id' => 'reconcile',    'path' => '/reconcile',    'icon' => 'bi-clipboard-check',   'sprint' => '7'],

    ['section' => 'nav.sections.analysis'],
    ['id' => 'statistics',   'path' => '/statistics',   'icon' => 'bi-graph-up',          'sprint' => '8'],
    ['id' => 'budgets',      'path' => '/budgets',      'icon' => 'bi-pie-chart',         'sprint' => '6'],

    ['section' => 'nav.sections.settings'],
    ['id' => 'categories',   'path' => '/categories',   'icon' => 'bi-tags',              'sprint' => '2'],
    ['id' => 'settings',     'path' => '/settings',     'icon' => 'bi-sliders',           'sprint' => '2'],
];
