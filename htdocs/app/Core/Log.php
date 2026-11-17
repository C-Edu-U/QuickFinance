<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Security and data events, one JSON object per line, in
 * storage/logs/events-YYYY-MM-DD.log (UTC), kept as long as the error logs.
 *
 *   Log::event('auth.failed', ['email' => $email]);
 *
 * Each line carries the time, the event, the signed-in user (if any) and
 * the client address. What is written is chosen by the caller and never
 * includes passwords, tokens or amounts. Logging never breaks a request:
 * if the file cannot be written, the event is dropped.
 */
final class Log
{
    /** @param array<string, scalar|null> $context */
    public static function event(string $event, array $context = []): void
    {
        $dir = ErrorHandler::logDir();
        if ($dir === '' || !is_dir($dir)) {
            return;
        }
        try {
            $user = PHP_SAPI === 'cli' ? null : Auth::id();
        } catch (Throwable) {
            $user = null;
        }
        $line = [
            'time'  => gmdate('Y-m-d\TH:i:s\Z'),
            'event' => $event,
            'user'  => $user,
            'ip'    => PHP_SAPI === 'cli' ? 'cli' : (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        ] + $context;
        $file = $dir . '/events-' . gmdate('Y-m-d') . '.log';
        $newDay = !is_file($file);
        @file_put_contents($file, json_encode($line, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n", FILE_APPEND | LOCK_EX);
        if ($newDay) {
            ErrorHandler::prune('events');
        }
    }

    /**
     * The latest events, newest first, from today's file and earlier ones.
     *
     * @return list<array<string, mixed>>
     */
    public static function recent(int $limit = 50): array
    {
        $dir = ErrorHandler::logDir();
        $files = glob($dir . '/events-*.log') ?: [];
        rsort($files);
        $events = [];
        foreach ($files as $file) {
            $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach (array_reverse($lines) as $line) {
                $event = json_decode($line, true);
                if (is_array($event)) {
                    $events[] = $event;
                    if (count($events) >= $limit) {
                        return $events;
                    }
                }
            }
        }
        return $events;
    }
}
