<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Log;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\LoginThrottle;
use Throwable;

/**
 * The danger zone of Preferences › Data: delete every movement, or the
 * whole account. Both ask for the password again; wrong passwords count
 * towards the same lockout as signing in.
 */
final class DataController
{
    /** Every movement, with the balance checks and imports that described them. Accounts, categories and budgets stay. */
    public function deleteMovements(Request $request): Response
    {
        $user = Auth::user() ?? [];
        $refused = $this->checkPassword($request, $user);
        if ($refused !== null) {
            return $refused;
        }
        $userId = (int) $user['id'];
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $db->prepare('DELETE FROM reconciliations WHERE user_id = ?')->execute([$userId]);
            $stmt = $db->prepare('DELETE FROM operations WHERE user_id = ?');
            $stmt->execute([$userId]);
            $count = $stmt->rowCount();
            $db->prepare('DELETE FROM imports WHERE user_id = ?')->execute([$userId]);
            $db->prepare('DELETE FROM tags WHERE user_id = ?')->execute([$userId]);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        Log::event('data.movements_deleted', ['count' => $count]);
        Session::flash('toast', t('data.movements_deleted', ['count' => $count]));
        return Response::json(['ok' => true, 'redirect' => url('/settings?tab=data')]);
    }

    /** The user and everything they own (every table cascades from users), then signed out. */
    public function deleteAccount(Request $request): Response
    {
        $user = Auth::user() ?? [];
        $refused = $this->checkPassword($request, $user);
        if ($refused !== null) {
            return $refused;
        }
        $db = Database::connection();
        if ($user['role'] === 'admin') {
            $admins = (int) $db->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
            if ($admins <= 1) {
                return Response::json(['errors' => ['password' => t('data.errors.last_admin')]], 422);
            }
        }
        Log::event('data.account_deleted', ['deleted_user' => (int) $user['id'], 'email' => (string) $user['email']]);
        Auth::logout();
        $db->prepare('DELETE FROM users WHERE id = ?')->execute([(int) $user['id']]);
        (new LoginThrottle())->succeed((string) $user['email']);
        Session::flash('notice', t('data.account_deleted'));
        return Response::json(['ok' => true, 'redirect' => url('/login')]);
    }

    /** @param array<string, mixed> $user */
    private function checkPassword(Request $request, array $user): ?Response
    {
        $throttle = new LoginThrottle();
        $email = (string) ($user['email'] ?? '');
        if ($throttle->isLocked($email, $request->ip)) {
            return Response::json(['errors' => ['password' => t('auth.login.locked', ['minutes' => LoginThrottle::WINDOW_MINUTES])]], 429);
        }
        if (!password_verify((string) $request->input('password', ''), (string) ($user['password_hash'] ?? ''))) {
            $throttle->fail($email, $request->ip);
            Log::event('data.password_wrong', ['path' => $request->path]);
            return Response::json(['errors' => ['password' => t('data.errors.password')]], 422);
        }
        return null;
    }
}
