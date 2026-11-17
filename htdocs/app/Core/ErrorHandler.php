<?php

declare(strict_types=1);

namespace App\Core;

use ErrorException;
use Throwable;

/**
 * Turns every PHP warning into an exception, logs it to storage/logs and
 * shows a friendly 500 page. Stack traces only appear when debug is on.
 */
final class ErrorHandler
{
    private const KEEP_DAYS = 30;

    private static bool $debug = false;
    private static string $logDir = '';

    public static function register(string $logDir): void
    {
        self::$logDir = $logDir;
        error_reporting(E_ALL);
        ini_set('display_errors', '0');

        set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $level)) {
                return false;
            }
            throw new ErrorException($message, 0, $level, $file, $line);
        });

        set_exception_handler([self::class, 'handle']);

        register_shutdown_function(static function (): void {
            $error = error_get_last();
            $fatal = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];
            if ($error !== null && in_array($error['type'], $fatal, true)) {
                self::handle(new ErrorException($error['message'], 0, $error['type'], $error['file'], $error['line']));
            }
        });
    }

    public static function setDebug(bool $debug): void
    {
        self::$debug = $debug;
    }

    public static function debug(): bool
    {
        return self::$debug;
    }

    public static function handle(Throwable $e): void
    {
        self::log($e);

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, (string) $e . PHP_EOL);
            exit(1);
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
            foreach (Response::securityHeaders(Request::detectSecure()) as $name => $value) {
                header($name . ': ' . $value);
            }
        }

        try {
            echo View::render('errors/error', [
                'code'      => 500,
                'title'     => t('errors.500.title'),
                'exception' => self::$debug ? $e : null,
            ], 'bare');
        } catch (Throwable) {
            echo self::$debug
                ? '<pre>' . htmlspecialchars((string) $e, ENT_QUOTES, 'UTF-8') . '</pre>'
                : 'Something went wrong. Please try again later.';
        }
    }

    public static function log(Throwable $e): void
    {
        if (self::$logDir === '' || !is_dir(self::$logDir)) {
            error_log((string) $e);
            return;
        }
        $line = '[' . gmdate('Y-m-d H:i:s') . ' UTC] ' . $e . PHP_EOL . PHP_EOL;
        $file = self::$logDir . '/app-' . gmdate('Y-m-d') . '.log';
        $newDay = !is_file($file);
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
        if ($newDay) {
            self::prune('app');
        }
    }

    /** Folder of the log files ('' before register()). */
    public static function logDir(): string
    {
        return self::$logDir;
    }

    /** Keeps a month of logs: the host has no cron, so the first line of a day tidies up. */
    public static function prune(string $prefix): void
    {
        $oldest = $prefix . '-' . gmdate('Y-m-d', time() - self::KEEP_DAYS * 86400) . '.log';
        foreach (glob(self::$logDir . '/' . $prefix . '-*.log') ?: [] as $path) {
            if (basename($path) < $oldest) {
                @unlink($path);
            }
        }
    }
}
