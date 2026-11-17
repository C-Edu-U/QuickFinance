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
        'url'             => $env('APP_URL', 'https://your-site.example.com'),   // the site's address, https:// in production
        // Plain-HTTP requests are sent to the https:// address above. Turn on once the SSL certificate works.
        'force_https'     => !$local,
        'locale'          => 'en',
        'fallback_locale' => 'en',
        'timezone'        => 'UTC',
        // Secret for /health?token=… — at least 24 random characters; leave empty to disable the token.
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
];
