<?php

declare(strict_types=1);

namespace App\Core;

/**
 * One token per session. Forms send it as the `_token` field
 * (csrf_field()); fetch() calls send it as the X-CSRF-Token header,
 * read from <meta name="csrf-token">.
 */
final class Csrf
{
    public static function token(): string
    {
        $token = Session::get('_csrf');
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            Session::put('_csrf', $token);
        }
        return $token;
    }

    public static function verify(Request $request): bool
    {
        $sent = $request->post['_token'] ?? $request->header('x-csrf-token') ?? '';
        $expected = Session::get('_csrf');
        return is_string($sent) && is_string($expected) && $expected !== '' && hash_equals($expected, $sent);
    }
}
