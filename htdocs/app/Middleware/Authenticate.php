<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Support\Format;

/**
 * Guards every signed-in page:
 *   - no user → login page (remembering where they were going), or 401 for JSON;
 *   - temporary password → the change-password page until they pick their own;
 *   - otherwise shares the user with every view and disables caching.
 */
final class Authenticate
{
    /** Paths a user with a temporary password may still reach. */
    private const ALLOWED_BEFORE_PASSWORD_CHANGE = ['/account/password', '/logout'];

    public function __invoke(Request $request): ?Response
    {
        $user = Auth::user();

        if ($user === null) {
            if ($request->wantsJson()) {
                return Response::json(['error' => t('auth.signed_out')], 401);
            }
            if ($request->method === 'GET') {
                Session::put('auth.intended', $request->path);
            }
            return Response::redirect(url('/login'));
        }

        if ((int) $user['must_change_password'] === 1
            && !in_array($request->path, self::ALLOWED_BEFORE_PASSWORD_CHANGE, true)) {
            return Response::redirect(url('/account/password'));
        }

        if (!headers_sent()) {
            header('Cache-Control: no-store, private');
        }
        Format::configure($user);
        View::share('user', self::forViews($user));
        return null;
    }

    /**
     * @param array<string, mixed> $user
     * @return array{id: int, name: string, email: string, initials: string, subtitle: string, role: string, base_currency: string, theme: string}
     */
    public static function forViews(array $user): array
    {
        $name = (string) $user['name'];
        preg_match_all('/(?<=^|\s)\p{L}/u', $name, $m);
        $initials = strtoupper(implode('', array_slice($m[0], 0, 2)));

        return [
            'id'            => (int) $user['id'],
            'name'          => $name,
            'email'         => (string) $user['email'],
            'initials'      => $initials !== '' ? $initials : 'QF',
            'subtitle'      => $user['role'] === 'admin' ? t('shell.admin') : (string) $user['email'],
            'role'          => (string) $user['role'],
            'base_currency' => (string) $user['base_currency'],
            'theme'         => (string) ($user['theme'] ?? 'system'),
        ];
    }
}
