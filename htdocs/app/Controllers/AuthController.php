<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Log;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\UserRepository;
use App\Services\LoginThrottle;
use App\Services\PasswordPolicy;
use App\Services\UserProvisioner;

/** Sign in and sign out. Accounts are created by the admin, never here. */
final class AuthController
{
    /** bcrypt hash of a random string nobody knows; checked when the email is unknown. */
    private const DUMMY_HASH = '$2y$10$kQ9iRiKtNKp2aee3Q1/D9.vIoXdEs25LKXlZfXv6pqVQTy9CUqUeW';

    public function showLogin(Request $request): Response
    {
        return Response::view('auth/login', [
            'title'    => t('auth.login.title'),
            'error'    => Session::pullFlash('error'),
            'notice'   => Session::pullFlash('notice'),
            'oldEmail' => Session::pullFlash('old_email', ''),
            'note'     => t('auth.login.note'),
        ], 'auth');
    }

    public function login(Request $request): Response
    {
        $email = UserRepository::normalizeEmail((string) $request->input('email', ''));
        $password = (string) $request->input('password', '');
        $remember = $request->input('remember') !== null;

        $back = static function (string $errorKey) use ($email): Response {
            Session::flash('error', t($errorKey, ['minutes' => LoginThrottle::WINDOW_MINUTES]));
            Session::flash('old_email', $email);
            return Response::redirect(url('/login'));
        };

        if ($email === '' || $password === '') {
            return $back('auth.login.missing');
        }

        $throttle = new LoginThrottle();
        if ($throttle->isLocked($email, $request->ip)) {
            Log::event('auth.locked', ['email' => $email]);
            return $back('auth.login.locked');
        }

        $users = new UserRepository();
        $user = $users->findByEmail($email);

        // Verify against a dummy hash when the email is unknown, so response
        // time does not reveal which emails have accounts.
        $hash = $user['password_hash'] ?? self::DUMMY_HASH;
        $passwordOk = password_verify($password, (string) $hash);

        if ($user === null || !$passwordOk || (int) $user['is_active'] !== 1) {
            $throttle->fail($email, $request->ip);
            Log::event('auth.failed', ['email' => $email, 'reason' => $user === null ? 'unknown' : (!$passwordOk ? 'password' : 'inactive')]);
            return $back('auth.login.failed');
        }

        $throttle->succeed($email);
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $users->rehash((int) $user['id'], PasswordPolicy::hash($password));
            $user = $users->find((int) $user['id']) ?? $user;
        }

        Auth::login($user, $remember);
        Log::event('auth.login', ['remember' => $remember]);
        (new UserProvisioner())->provisionIfNeeded($user);

        if ((int) $user['must_change_password'] === 1) {
            return Response::redirect(url('/account/password'));
        }
        return Response::redirect(self::intendedUrl());
    }

    public function logout(Request $request): Response
    {
        Log::event('auth.logout');
        Auth::logout();
        Session::flash('notice', t('auth.login.signed_out'));
        return Response::redirect(url('/login'));
    }

    /** Where the user was heading before the login page, if it was one of ours. */
    private static function intendedUrl(): string
    {
        $path = Session::get('auth.intended');
        Session::forget('auth.intended');
        if (is_string($path) && str_starts_with($path, '/') && !str_starts_with($path, '//')) {
            return url($path);
        }
        return url('/dashboard');
    }
}
