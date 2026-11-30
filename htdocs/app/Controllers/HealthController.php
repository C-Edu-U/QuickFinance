<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\Log;
use App\Core\Release;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use Throwable;

/**
 * Hosting diagnostics: /health?token=…, or /health for a signed-in admin.
 *
 * Answers the questions about InfinityFree: PHP and database versions,
 * which extensions exist, and whether outbound HTTPS (exchange rates)
 * works. The token route is disabled when the token in config is empty.
 */
final class HealthController
{
    private const HTTP_TIMEOUT = 6;

    public function show(Request $request): Response
    {
        $token = (string) Config::get('app.health_token', '');
        $sent = $request->query['token'] ?? '';
        $tokenOk = $token !== '' && is_string($sent) && hash_equals($token, $sent);
        if (!$tokenOk && !Auth::isAdmin()) {
            return Router::error(404, $request);
        }

        $checks = array_merge(
            $this->releaseChecks(),
            $this->phpChecks(),
            $this->databaseChecks(),
            $this->networkChecks()
        );

        return Response::view('pages/health', [
            'title'  => t('health.title'),
            'checks' => $checks,
            // Security events name users and addresses: for a signed-in administrator only, not the token.
            'events' => Auth::isAdmin() ? Log::recent(50) : null,
        ], 'bare');
    }

    /**
     * The release and its settings. Production mistakes are failures here
     * (debug on, no config.php); locally they are only information.
     *
     * @return list<array{group: string, label: string, value: string, status: string}>
     */
    private function releaseChecks(): array
    {
        $g = t('health.groups.release');
        $release = Release::info();
        $production = Config::get('app.env') !== 'local';
        $prod = static fn (bool $good, string $bad = 'fail'): string => $good ? 'ok' : ($production ? $bad : 'info');
        $token = (string) Config::get('app.health_token', '');
        $url = (string) Config::get('app.url', '');
        $secure = Request::detectSecure();

        $sessionPath = (string) (session_save_path() ?: sys_get_temp_dir());
        return [
            $this->row($g, 'Version', $release['version'] . ($release['commit'] !== '' ? ' (' . $release['commit'] . ')' : ''), 'info'),
            $this->row($g, 'Built', $release['built'] !== '' ? $release['built'] : 'not a release build', 'info'),
            $this->row($g, 'Environment', (string) Config::get('app.env'), 'info'),
            $this->row($g, 'app/config.php', is_file(APP_PATH . '/config.php') ? 'present' : 'missing (using config.example.php)', $prod(is_file(APP_PATH . '/config.php'))),
            $this->row($g, 'Debug', Config::get('app.debug') ? 'on' : 'off', $prod(!Config::get('app.debug'))),
            $this->row($g, 'Health token', $token === '' ? 'not set' : strlen($token) . ' characters', $prod($token === '' || strlen($token) >= 24, 'warn')),
            $this->row($g, 'Site address', $url, $prod(str_starts_with($url, 'https://'), 'warn')),
            $this->row($g, 'HTTPS', ($secure ? 'yes' : 'no') . ', redirect ' . (Config::get('app.force_https') ? 'on' : 'off'),
                $prod($secure && (bool) Config::get('app.force_https'), 'warn')),
            $this->row($g, 'Sessions writable', $sessionPath, is_writable($sessionPath) ? 'ok' : 'fail'),
        ];
    }

    /** @return list<array{group: string, label: string, value: string, status: string}> */
    private function phpChecks(): array
    {
        $g = t('health.groups.php');
        $checks = [
            $this->row($g, 'PHP version', PHP_VERSION, version_compare(PHP_VERSION, '8.1.0', '>=') ? 'ok' : 'fail'),
            $this->row($g, 'Server software', (string) ($_SERVER['SERVER_SOFTWARE'] ?? 'unknown'), 'info'),
        ];

        $extensions = [
            'pdo_mysql' => 'fail', 'mbstring' => 'warn', 'json' => 'fail', 'openssl' => 'warn',
            'curl' => 'warn', 'zlib' => 'warn', 'bcmath' => 'info', 'intl' => 'info', 'sodium' => 'info', 'zip' => 'info',
        ];
        foreach ($extensions as $ext => $ifMissing) {
            $loaded = extension_loaded($ext);
            $checks[] = $this->row($g, "ext-{$ext}", $loaded ? 'loaded' : 'missing', $loaded ? 'ok' : $ifMissing);
        }

        foreach (['memory_limit', 'max_execution_time', 'allow_url_fopen'] as $ini) {
            $checks[] = $this->row($g, $ini, (string) ini_get($ini), 'info');
        }
        // CSV imports take files up to ImportFile::MAX_BYTES.
        $need = \App\Services\ImportFile::MAX_BYTES;
        $uploads = (bool) ini_get('file_uploads');
        $checks[] = $this->row($g, 'file_uploads', $uploads ? 'on' : 'off', $uploads ? 'ok' : 'fail');
        foreach (['upload_max_filesize', 'post_max_size'] as $ini) {
            $value = (string) ini_get($ini);
            $checks[] = $this->row($g, $ini, $value, self::bytes($value) >= $need ? 'ok' : 'warn');
        }

        $logs = STORAGE_PATH . '/logs';
        $checks[] = $this->row($g, 'storage/logs writable', is_writable($logs) ? 'yes' : 'no', is_writable($logs) ? 'ok' : 'fail');

        return $checks;
    }

    /** @return list<array{group: string, label: string, value: string, status: string}> */
    private function databaseChecks(): array
    {
        $g = t('health.groups.database');
        try {
            $pdo = Database::connection();
        } catch (Throwable $e) {
            return [$this->row($g, 'Connection', $e->getMessage(), 'fail')];
        }

        $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        $vars = $pdo->query("SELECT @@character_set_database AS cs, @@collation_database AS co, @@sql_mode AS mode")->fetch();

        // Every migration this release expects must have run (phpMyAdmin › Import on the host).
        $migrations = 'table missing — import the migrations';
        $status = 'fail';
        try {
            $applied = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(\PDO::FETCH_COLUMN);
            $pending = array_values(array_diff(Release::info()['migrations'], $applied));
            $migrations = count($applied) . ' applied' . ($pending === [] ? ', none pending' : ', pending: ' . implode(', ', $pending));
            $status = $pending === [] ? 'ok' : 'fail';
        } catch (Throwable) {
            // Table not created yet.
        }
        // A CSV import keeps the file in one row: the server must accept a packet that large.
        $packet = (int) $pdo->query('SELECT @@max_allowed_packet')->fetchColumn();

        return [
            $this->row($g, 'Connection', 'ok', 'ok'),
            $this->row($g, 'Server version', $version, 'info'),
            $this->row($g, 'Engine', stripos($version, 'mariadb') !== false ? 'MariaDB' : 'MySQL', 'info'),
            $this->row($g, 'Charset / collation', ($vars['cs'] ?? '?') . ' / ' . ($vars['co'] ?? '?'),
                str_starts_with((string) ($vars['cs'] ?? ''), 'utf8mb4') ? 'ok' : 'warn'),
            $this->row($g, 'sql_mode', (string) ($vars['mode'] ?? ''), 'info'),
            $this->row($g, 'Migrations', $migrations, $status),
            $this->row($g, 'max_allowed_packet', number_format($packet / 1048576, 1) . ' MB', $packet >= 16 * 1048576 ? 'ok' : 'warn'),
        ];
    }

    /** "8M", "512K", "1G" → bytes. */
    private static function bytes(string $value): int
    {
        $number = (int) $value;
        return match (strtoupper(substr(trim($value), -1))) {
            'G' => $number * 1073741824,
            'M' => $number * 1048576,
            'K' => $number * 1024,
            default => $number,
        };
    }

    /** @return list<array{group: string, label: string, value: string, status: string}> */
    private function networkChecks(): array
    {
        $g = t('health.groups.network');
        $targets = [
            // The exchange-rate source (two mirrors; either one is enough).
            'Rates (jsDelivr mirror)'   => ['https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/usd.min.json', '"cop"'],
            'Rates (pages.dev mirror)'  => ['https://latest.currency-api.pages.dev/v1/currencies/usd.min.json', '"cop"'],
        ];

        $checks = [];
        foreach ($targets as $label => [$url, $expect]) {
            [$code, $body, $error, $ms] = $this->httpGet($url);
            if ($error !== '') {
                $checks[] = $this->row($g, $label, $error, 'fail');
            } elseif ($code === 200 && str_contains($body, $expect)) {
                $checks[] = $this->row($g, $label, "HTTP 200 in {$ms} ms", 'ok');
            } else {
                $checks[] = $this->row($g, $label, "HTTP {$code} in {$ms} ms, unexpected body", 'warn');
            }
        }
        return $checks;
    }

    /** @return array{0: int, 1: string, 2: string, 3: int} status, body, error, milliseconds */
    private function httpGet(string $url): array
    {
        $start = microtime(true);
        $elapsed = static fn (): int => (int) round((microtime(true) - $start) * 1000);

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => self::HTTP_TIMEOUT,
                CURLOPT_CONNECTTIMEOUT => self::HTTP_TIMEOUT,
                CURLOPT_USERAGENT      => 'QuickFinance/0.1 (health check)',
                CURLOPT_FOLLOWLOCATION => true,
            ]);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = $body === false ? curl_error($ch) : '';
            curl_close($ch);
            return [$code, is_string($body) ? $body : '', $error, $elapsed()];
        }

        if (!ini_get('allow_url_fopen')) {
            return [0, '', 'no curl and allow_url_fopen is off', $elapsed()];
        }
        $context = stream_context_create(['http' => [
            'timeout'       => self::HTTP_TIMEOUT,
            'ignore_errors' => true,
            'header'        => "User-Agent: QuickFinance/0.1 (health check)\r\n",
        ]]);
        $body = @file_get_contents($url, false, $context);
        $code = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $code = (int) $m[1];
            }
        }
        return [$code, is_string($body) ? $body : '', $body === false ? 'request failed' : '', $elapsed()];
    }

    /** @return array{group: string, label: string, value: string, status: string} */
    private function row(string $group, string $label, string $value, string $status): array
    {
        return compact('group', 'label', 'value', 'status');
    }
}
