<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use Throwable;

/**
 * Hosting diagnostics: /health?token=…
 *
 * Answers the Sprint 0 questions about InfinityFree: PHP and database
 * versions, which extensions exist, and whether outbound HTTPS (exchange
 * rates) and SMTP (password-reset email) work. Disabled when the token in
 * config is empty.
 */
final class HealthController
{
    private const HTTP_TIMEOUT = 6;
    private const SOCKET_TIMEOUT = 4;

    public function show(Request $request): Response
    {
        $token = (string) Config::get('app.health_token', '');
        $sent = $request->query['token'] ?? '';
        if ($token === '' || !is_string($sent) || !hash_equals($token, $sent)) {
            return Router::error(404, $request);
        }

        $checks = array_merge(
            $this->phpChecks(),
            $this->databaseChecks(),
            $this->networkChecks(),
            $this->mailChecks()
        );

        return Response::view('pages/health', [
            'title'  => t('health.title'),
            'checks' => $checks,
        ], 'bare');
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
            'curl' => 'warn', 'bcmath' => 'info', 'intl' => 'info', 'sodium' => 'info', 'zip' => 'info',
        ];
        foreach ($extensions as $ext => $ifMissing) {
            $loaded = extension_loaded($ext);
            $checks[] = $this->row($g, "ext-{$ext}", $loaded ? 'loaded' : 'missing', $loaded ? 'ok' : $ifMissing);
        }

        foreach (['memory_limit', 'max_execution_time', 'upload_max_filesize', 'post_max_size', 'allow_url_fopen'] as $ini) {
            $checks[] = $this->row($g, $ini, (string) ini_get($ini), 'info');
        }

        $logs = STORAGE_PATH . '/logs';
        $checks[] = $this->row($g, 'storage/logs writable', is_writable($logs) ? 'yes' : 'no', is_writable($logs) ? 'ok' : 'fail');
        $checks[] = $this->row($g, 'HTTPS detected', Request::detectSecure() ? 'yes' : 'no', 'info');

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

        $migrations = 'table missing — run database/migrate.php';
        $status = 'warn';
        try {
            $count = (int) $pdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn();
            $migrations = $count . ' applied';
            $status = 'ok';
        } catch (Throwable) {
            // Table not created yet.
        }

        return [
            $this->row($g, 'Connection', 'ok', 'ok'),
            $this->row($g, 'Server version', $version, 'info'),
            $this->row($g, 'Engine', stripos($version, 'mariadb') !== false ? 'MariaDB' : 'MySQL', 'info'),
            $this->row($g, 'Charset / collation', ($vars['cs'] ?? '?') . ' / ' . ($vars['co'] ?? '?'),
                str_starts_with((string) ($vars['cs'] ?? ''), 'utf8mb4') ? 'ok' : 'warn'),
            $this->row($g, 'sql_mode', (string) ($vars['mode'] ?? ''), 'info'),
            $this->row($g, 'Migrations', $migrations, $status),
        ];
    }

    /** @return list<array{group: string, label: string, value: string, status: string}> */
    private function networkChecks(): array
    {
        $g = t('health.groups.network');
        $targets = [
            'Rates API (open.er-api.com)' => ['https://open.er-api.com/v6/latest/USD', '"COP"'],
            'Crypto API (CoinGecko)'      => ['https://api.coingecko.com/api/v3/ping', 'gecko_says'],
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

    /** @return list<array{group: string, label: string, value: string, status: string}> */
    private function mailChecks(): array
    {
        $g = t('health.groups.mail');
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        $mailAvailable = function_exists('mail') && !in_array('mail', $disabled, true);

        $checks = [$this->row($g, 'PHP mail()', $mailAvailable ? 'available' : 'disabled', $mailAvailable ? 'ok' : 'warn')];

        $servers = ['smtp-relay.brevo.com:587', 'smtp.gmail.com:587', 'smtp.gmail.com:465'];
        $configured = (string) Config::get('mail.host', '');
        if ($configured !== '') {
            array_unshift($servers, $configured . ':' . (int) Config::get('mail.port', 587));
        }

        foreach (array_unique($servers) as $server) {
            [$host, $port] = explode(':', $server);
            $start = microtime(true);
            $socket = @fsockopen($host, (int) $port, $errno, $errstr, self::SOCKET_TIMEOUT);
            $ms = (int) round((microtime(true) - $start) * 1000);
            if ($socket !== false) {
                fclose($socket);
                $checks[] = $this->row($g, "SMTP {$server}", "reachable in {$ms} ms", 'ok');
            } else {
                $checks[] = $this->row($g, "SMTP {$server}", $errstr !== '' ? $errstr : 'blocked', 'fail');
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
