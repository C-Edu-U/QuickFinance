<?php

declare(strict_types=1);

namespace App\Core;

/**
 * What is running: version, the commit it was built from, and the
 * migrations it expects. A release build (bin/release.php) writes them to
 * app/release.php; in a working copy they come from VERSION and the
 * database/migrations folder.
 */
final class Release
{
    /** @return array{version: string, commit: string, built: string, migrations: list<string>} */
    public static function info(): array
    {
        $manifest = APP_PATH . '/release.php';
        if (is_file($manifest)) {
            $info = require $manifest;
            if (is_array($info)) {
                return $info;
            }
        }
        $files = glob(dirname(APP_PATH, 2) . '/database/migrations/*.sql') ?: [];
        sort($files, SORT_STRING);
        return [
            'version'    => trim((string) @file_get_contents(APP_PATH . '/VERSION')) ?: 'dev',
            'commit'     => 'working copy',
            'built'      => '',
            'migrations' => array_map(static fn (string $f): string => basename($f, '.sql'), $files),
        ];
    }

    /**
     * Where a plain-HTTP request should go instead, or null. Only when the
     * site's configured address is https://; the host part comes from that
     * address, never from the request, so a forged Host header cannot send
     * anyone elsewhere.
     *
     * @param array<string, mixed> $server  $_SERVER
     */
    public static function httpsRedirect(array $server, string $appUrl, bool $force): ?string
    {
        if (!$force || !str_starts_with($appUrl, 'https://')) {
            return null;
        }
        $secure = (!empty($server['HTTPS']) && strtolower((string) $server['HTTPS']) !== 'off')
            || strtolower((string) ($server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        if ($secure) {
            return null;
        }
        $parts = parse_url($appUrl);
        $origin = 'https://' . ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $uri = (string) ($server['REQUEST_URI'] ?? '/');
        return $origin . (str_starts_with($uri, '/') ? $uri : '/' . $uri);
    }
}
