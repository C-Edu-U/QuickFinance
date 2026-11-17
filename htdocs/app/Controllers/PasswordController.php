<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Log;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\UserRepository;
use App\Services\PasswordPolicy;

/**
 * The signed-in user's own password. Required at first login and after an
 * admin reset (temporary password); available any time otherwise.
 */
final class PasswordController
{
    public function show(Request $request): Response
    {
        $user = Auth::user();
        $forced = (int) ($user['must_change_password'] ?? 0) === 1;

        return Response::view('auth/password', [
            'title'  => t($forced ? 'auth.password.title_forced' : 'auth.password.title'),
            'forced' => $forced,
            'errors' => Session::pullFlash('errors', []),
        ], 'auth');
    }

    public function update(Request $request): Response
    {
        $user = Auth::user();
        if ($user === null) {
            return Response::redirect(url('/login'));
        }

        $current = (string) $request->input('current_password', '');
        $new = (string) $request->input('password', '');
        $confirm = (string) $request->input('password_confirmation', '');

        $errors = [];
        if (!password_verify($current, (string) $user['password_hash'])) {
            $errors['current_password'] = t('auth.password.wrong_current');
        }
        $problem = PasswordPolicy::problem($new);
        if ($problem !== null) {
            $errors['password'] = t($problem, ['min' => PasswordPolicy::MIN_LENGTH]);
        } elseif ($new === $current) {
            $errors['password'] = t('auth.password.same_as_current');
        }
        if ($problem === null && $new !== $confirm) {
            $errors['password_confirmation'] = t('auth.password.mismatch');
        }

        if ($errors !== []) {
            if (isset($errors['current_password'])) {
                Log::event('auth.password_wrong');
            }
            Session::flash('errors', $errors);
            return Response::redirect(url('/account/password'));
        }

        (new UserRepository())->updatePassword((int) $user['id'], PasswordPolicy::hash($new), false);
        Auth::passwordChanged((int) $user['id']);
        Log::event('auth.password_changed');

        Session::flash('toast', t('auth.password.saved'));
        return Response::redirect(url('/dashboard'));
    }
}
