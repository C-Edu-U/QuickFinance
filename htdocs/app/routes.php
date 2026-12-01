<?php

declare(strict_types=1);

use App\Controllers\AccountController;
use App\Controllers\AuthController;
use App\Controllers\BackupController;
use App\Controllers\BudgetController;
use App\Controllers\CardController;
use App\Controllers\CategoryController;
use App\Controllers\CurrencyController;
use App\Controllers\DataController;
use App\Controllers\ExportController;
use App\Controllers\HealthController;
use App\Controllers\ImportController;
use App\Controllers\ModuleController;
use App\Controllers\MovementController;
use App\Controllers\NoticeController;
use App\Controllers\OverviewController;
use App\Controllers\PasswordController;
use App\Controllers\ReconcileController;
use App\Controllers\SavedViewController;
use App\Controllers\SearchController;
use App\Controllers\SettingsController;
use App\Controllers\StatisticsController;
use App\Controllers\TransactionController;
use App\Core\Response;
use App\Core\Router;
use App\Middleware\Authenticate;
use App\Middleware\RedirectIfAuthenticated;

/** @var Router $router */

$router->middleware('auth', Authenticate::class);
$router->middleware('guest', RedirectIfAuthenticated::class);

$router->get('/', static fn () => Response::redirect(url('/dashboard')));

// Token-protected, or open to a signed-in admin.
$router->get('/health', [HealthController::class, 'show']);

$router->group(['guest'], static function (Router $r): void {
    $r->get('/login', [AuthController::class, 'showLogin']);
    $r->post('/login', [AuthController::class, 'login']);
});

// Everything below requires a signed-in user.
$router->group(['auth'], static function (Router $r): void {
    $r->post('/logout', [AuthController::class, 'logout']);
    $r->get('/account/password', [PasswordController::class, 'show']);
    $r->post('/account/password', [PasswordController::class, 'update']);

    // Overview (Sprint 5)
    $r->get('/dashboard', [OverviewController::class, 'index']);

    // Budgets (Sprint 6)
    $r->get('/budgets', [BudgetController::class, 'index']);
    $r->post('/budgets', [BudgetController::class, 'store']);
    $r->post('/budgets/{id}', [BudgetController::class, 'update']);
    $r->post('/budgets/{id}/delete', [BudgetController::class, 'destroy']);

    // Categories (Sprint 2)
    $r->get('/categories', [CategoryController::class, 'index']);
    $r->post('/categories', [CategoryController::class, 'store']);
    $r->post('/categories/{id}', [CategoryController::class, 'update']);
    $r->post('/categories/{id}/archive', [CategoryController::class, 'archive']);
    $r->post('/categories/{id}/restore', [CategoryController::class, 'restore']);
    $r->post('/categories/{id}/delete', [CategoryController::class, 'destroy']);

    // Accounts and cards (Sprint 2)
    $r->get('/accounts', [AccountController::class, 'index']);
    $r->post('/accounts', [AccountController::class, 'store']);
    $r->post('/accounts/{id}', [AccountController::class, 'update']);
    $r->post('/accounts/{id}/archive', [AccountController::class, 'archive']);
    $r->post('/accounts/{id}/restore', [AccountController::class, 'restore']);
    $r->post('/accounts/{id}/delete', [AccountController::class, 'destroy']);
    $r->post('/cards', [CardController::class, 'store']);
    $r->post('/cards/{id}', [CardController::class, 'update']);
    $r->post('/cards/{id}/archive', [CardController::class, 'archive']);
    $r->post('/cards/{id}/restore', [CardController::class, 'restore']);
    $r->post('/cards/{id}/delete', [CardController::class, 'destroy']);

    // Transactions page (Sprint 3a; search and filters in 3b)
    $r->get('/transactions', [TransactionController::class, 'index']);
    $r->get('/transactions/{id}/detail', [TransactionController::class, 'detail']);
    $r->post('/views', [SavedViewController::class, 'store']);
    $r->post('/views/{id}/delete', [SavedViewController::class, 'destroy']);

    // Currencies and exchange rates (Sprint 4)
    $r->get('/currencies', [CurrencyController::class, 'index']);
    $r->post('/currencies/refresh', [CurrencyController::class, 'refresh']);
    $r->post('/currencies/rates', [CurrencyController::class, 'setOverride']);
    $r->post('/currencies/rates/delete', [CurrencyController::class, 'deleteOverride']);

    // Topbar search and notices (JSON)
    $r->get('/search', [SearchController::class, 'index']);
    $r->get('/notices', [NoticeController::class, 'index']);

    // Statistics (Sprint 8)
    $r->get('/statistics', [StatisticsController::class, 'index']);

    // Reconciliation (Sprint 7)
    $r->get('/reconcile', [ReconcileController::class, 'index']);
    $r->get('/reconcile/balance', [ReconcileController::class, 'balance']);
    $r->post('/reconcile', [ReconcileController::class, 'store']);
    $r->post('/reconcile/{id}/adjust', [ReconcileController::class, 'adjust']);
    $r->post('/reconcile/{id}/delete', [ReconcileController::class, 'destroy']);

    // Movements: the dialog's JSON endpoints (Sprint 3a)
    $r->get('/movements/options', [MovementController::class, 'options']);
    $r->get('/movements/{id}', [MovementController::class, 'show']);
    $r->post('/movements', [MovementController::class, 'store']);
    $r->post('/movements/bulk', [MovementController::class, 'bulk']);   // before /movements/{id}
    $r->post('/movements/{id}', [MovementController::class, 'update']);
    $r->post('/movements/{id}/delete', [MovementController::class, 'destroy']);

    // Import (Sprint 9)
    $r->get('/import', [ImportController::class, 'index']);
    $r->post('/import', [ImportController::class, 'upload']);
    $r->get('/import/template.xlsx', [ImportController::class, 'template']);   // before /import/{id}
    $r->get('/import/{id}', [ImportController::class, 'show']);
    $r->post('/import/{id}/settings', [ImportController::class, 'settings']);
    $r->post('/import/{id}/start', [ImportController::class, 'start']);
    $r->post('/import/{id}/run', [ImportController::class, 'run']);
    $r->post('/import/{id}/undo', [ImportController::class, 'undo']);
    $r->post('/import/{id}/delete', [ImportController::class, 'destroy']);

    // Backup of the whole database, administrators only (Sprint 10)
    $r->get('/admin/backup', [BackupController::class, 'download']);

    // Danger zone (Sprint 9)
    $r->post('/settings/data/movements/delete', [DataController::class, 'deleteMovements']);
    $r->post('/settings/data/account/delete', [DataController::class, 'deleteAccount']);

    // Export (Sprint 9)
    $r->get('/export/movements.csv', [ExportController::class, 'movements']);
    $r->get('/export/account.json', [ExportController::class, 'account']);

    // Preferences (Sprint 2)
    $r->get('/settings', [SettingsController::class, 'index']);
    $r->post('/settings/profile', [SettingsController::class, 'profile']);
    $r->post('/settings/currencies/base', [SettingsController::class, 'base']);
    $r->post('/settings/currencies/add', [SettingsController::class, 'addCurrency']);
    $r->post('/settings/currencies/remove', [SettingsController::class, 'removeCurrency']);
    $r->post('/settings/currencies/intraday', [SettingsController::class, 'intraday']);
    $r->post('/settings/appearance', [SettingsController::class, 'appearance']);
    $r->post('/settings/theme', [SettingsController::class, 'theme']);

    // Placeholder pages for every module not built yet. Must stay last:
    // a module with its own route above is skipped.
    foreach (require APP_PATH . '/navigation.php' as $item) {
        if (isset($item['id']) && !$r->has('GET', $item['path'])) {
            $id = $item['id'];
            $r->get($item['path'], static fn () => (new ModuleController())->placeholder($id));
        }
    }
});
