<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\Csrf;
use App\Core\Lang;
use App\Core\Request;

/** Escape for HTML output. Every variable printed in a view goes through this. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Translated string: t('nav.dashboard'), t('modules.planned', ['sprint' => 3]). */
function t(string $key, array $replace = []): string
{
    return Lang::get($key, $replace);
}

function config(string $key, mixed $default = null): mixed
{
    return Config::get($key, $default);
}

/** Absolute path for an app route, aware of a sub-folder install. */
function url(string $path = '/'): string
{
    return Request::basePath() . '/' . ltrim($path, '/');
}

/** Public asset URL with a modification-time stamp, so deploys bust the cache. */
function asset(string $path): string
{
    $path = ltrim($path, '/');
    $file = dirname(__DIR__) . '/assets/' . $path;
    $version = is_file($file) ? '?v=' . filemtime($file) : '';
    return url('assets/' . $path) . $version;
}

function csrf_token(): string
{
    return Csrf::token();
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
}

/* ---------- Display formatting (signed-in user's preferences) ---------- */

/** Plain-text number: fmt_number('1234.5', 2) → '1,234.50'. */
function fmt_number(string|int $value, int $decimals, bool $signed = false): string
{
    return App\Support\Format::number($value, $decimals, $signed);
}

/** Escaped HTML figure with muted decimals; print it without e(). */
function fmt_figure(string|int $value, int $decimals, string $symbol = ''): string
{
    return App\Support\Format::figure($value, $decimals, $symbol);
}

function fmt_date(string $ymd): string
{
    return App\Support\Format::date($ymd);
}

function fmt_datetime(string $utc): string
{
    return App\Support\Format::dateTime($utc);
}
