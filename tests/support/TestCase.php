<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class AssertionFailed extends RuntimeException
{
}

/** @return array<string, callable> */
function registry(?string $name = null, ?callable $case = null): array
{
    static $cases = [];
    if ($name !== null && $case !== null) {
        if (isset($cases[$name])) {
            throw new RuntimeException("Duplicate test name: {$name}");
        }
        $cases[$name] = $case;
    }
    return $cases;
}

function test(string $name, callable $case): void
{
    registry($name, $case);
}

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new AssertionFailed($message);
    }
}

function assertSame(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new AssertionFailed(trim($message . ' — expected ' . var_export($expected, true) . ', got ' . var_export($actual, true), ' —'));
    }
}

function assertContains(string $needle, string $haystack, string $message = ''): void
{
    if (!str_contains($haystack, $needle)) {
        throw new AssertionFailed(trim($message . " — missing: {$needle}", ' —'));
    }
}

function assertNotContains(string $needle, string $haystack, string $message = ''): void
{
    if (str_contains($haystack, $needle)) {
        throw new AssertionFailed(trim($message . " — unexpected: {$needle}", ' —'));
    }
}

/** Asserts a redirect to $path (relative to the app root). */
function assertRedirect(Response $response, string $path, string $message = ''): void
{
    $location = (string) parse_url($response->location() ?? '', PHP_URL_PATH);
    if (!in_array($response->status, [301, 302, 303], true) || $location !== $path) {
        throw new AssertionFailed(trim("{$message} — expected redirect to {$path}, got {$response->status} " . ($response->location() ?? '(no location)'), ' —'));
    }
}
