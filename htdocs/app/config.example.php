<?php

/*
 * QuickFinance configuration.
 *
 * Local (Docker): this file is used as-is; values come from docker-compose.yml.
 * Production (InfinityFree): copy it to config.php in this same folder and
 * replace the defaults with the values from your control panel. config.php is
 * git-ignored, so credentials never reach GitHub.
 */

$env = static function (string $key, string $default = ''): string {
    $value = getenv($key);
    return $value === false ? $default : $value;
};

$local = $env('APP_ENV') === 'local';

return [
    'app' => [
        'name'            => 'QuickFinance',
        'env'             => $env('APP_ENV', 'production'),
        'debug'           => $local,               // never true in production
        'url'             => $env('APP_URL', 'https://your-site.example.com'),
        'locale'          => 'en',
        'fallback_locale' => 'en',
        'timezone'        => 'UTC',
        // Secret for /health?token=… — leave empty to disable the page.
        'health_token'    => $local ? 'local' : '',
    ],

    'db' => [
        'host'     => $env('DB_HOST', 'localhost'),     // InfinityFree: sqlXXX.infinityfree.com
        'port'     => (int) $env('DB_PORT', '3306'),
        'database' => $env('DB_DATABASE', ''),           // InfinityFree: if0_XXXXXXX_quickfinance
        'username' => $env('DB_USERNAME', ''),           // InfinityFree: if0_XXXXXXX
        'password' => $env('DB_PASSWORD', ''),
        'charset'  => 'utf8mb4',
    ],

    'mail' => [
        'host'         => $env('MAIL_HOST', ''),
        'port'         => (int) $env('MAIL_PORT', '587'),
        'username'     => '',
        'password'     => '',
        'encryption'   => $local ? '' : 'tls',
        'from_address' => 'no-reply@your-site.example.com',
        'from_name'    => 'QuickFinance',
    ],
];
