<?php

/*
 * QuickFinance user management. There is no signup and no email: the admin
 * creates and maintains every account from here.
 *
 * Local (Docker), changes the database directly:
 *   docker compose exec app php /var/www/bin/users.php <command> [options]
 *
 * Production (InfinityFree, no shell): add --sql. Nothing is changed; the
 * SQL to paste into phpMyAdmin → SQL is printed instead.
 *
 * Commands:
 *   list
 *   create         --email=EMAIL --name="NAME" [--admin] [--password=PASS] [--sql]
 *   reset-password --email=EMAIL [--password=PASS] [--sql]
 *   deactivate     --email=EMAIL [--sql]
 *   activate       --email=EMAIL [--sql]
 *   ensure-admin   [--email=EMAIL --name="NAME" --password=PASS]   (local only)
 *
 * Without --password a temporary one is generated. Either way the user must
 * choose a new password at first login. Default categories and currencies
 * are created at that first login.
 *
 * ensure-admin is the preset local admin: it reads QF_ADMIN_EMAIL,
 * QF_ADMIN_NAME and QF_ADMIN_PASSWORD from .env (options override them).
 * .env is the source of truth: the account is created if missing, kept an
 * active admin, its password set to the .env one whenever it differs, and
 * any failed-login lockout cleared. The Docker app container runs it on
 * every start. It refuses to run outside APP_ENV=local.
 */

declare(strict_types=1);

use App\Repositories\RememberTokenRepository;
use App\Repositories\UserRepository;
use App\Services\PasswordPolicy;

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}

require dirname(__DIR__) . '/htdocs/app/bootstrap.php';

[$command, $opts] = parseArgs(array_slice($argv, 1));
$sqlMode = isset($opts['sql']);

try {
    exit(match ($command) {
        'list'           => listUsers(),
        'create'         => createUser($opts, $sqlMode),
        'reset-password' => resetPassword($opts, $sqlMode),
        'deactivate'     => setActive($opts, false, $sqlMode),
        'activate'       => setActive($opts, true, $sqlMode),
        'ensure-admin'   => ensureAdmin($opts),
        default          => usage(),
    });
} catch (InvalidArgumentException $e) {
    // Standard output, not STDERR: some terminals running `docker compose exec`
    // hide the error stream behind Docker's own hints.
    echo 'Error: ' . $e->getMessage() . PHP_EOL;
    exit(1);
}

/* ------------------------------------------------------------------ */

function listUsers(): int
{
    $users = (new UserRepository())->all();
    if ($users === []) {
        echo "No users yet. Create the admin with:\n  php bin/users.php create --email=you@example.com --name=\"Your Name\" --admin\n";
        return 0;
    }
    $format = "%-4s %-32s %-22s %-6s %-7s %-12s %-12s %s\n";
    printf($format, 'ID', 'EMAIL', 'NAME', 'ROLE', 'ACTIVE', 'MUST CHANGE', 'PROVISIONED', 'LAST LOGIN (UTC)');
    foreach ($users as $u) {
        printf(
            $format,
            $u['id'],
            $u['email'],
            mb_strimwidth((string) $u['name'], 0, 22, '…'),
            $u['role'],
            $u['is_active'] ? 'yes' : 'no',
            $u['must_change_password'] ? 'yes' : 'no',
            $u['provisioned_at'] ? 'yes' : 'no',
            $u['last_login_at'] ?? '—'
        );
    }
    return 0;
}

/** @param array<string, string|true> $opts */
function createUser(array $opts, bool $sqlMode): int
{
    $email = requireEmail($opts);
    $name = trim((string) ($opts['name'] ?? ''));
    if ($name === '' || strlen($name) > 100) {
        throw new InvalidArgumentException('--name is required (up to 100 characters).');
    }
    $role = isset($opts['admin']) ? 'admin' : 'user';
    [$password, $generated] = choosePassword($opts);
    $hash = PasswordPolicy::hash($password);

    if ($sqlMode) {
        echo "-- QuickFinance: create {$role} {$email}. Paste into phpMyAdmin → SQL.\n";
        printf(
            "INSERT INTO users (email, name, password_hash, role, must_change_password) VALUES (%s, %s, %s, %s, 1);\n",
            sqlString($email), sqlString($name), sqlString($hash), sqlString($role)
        );
    } else {
        $users = new UserRepository();
        if ($users->findByEmail($email) !== null) {
            throw new InvalidArgumentException(
                "A user with email {$email} already exists. To give it a new password instead:\n"
                . "  php bin/users.php reset-password --email={$email}"
            );
        }
        $id = $users->create($email, $name, $hash, $role);
        echo "Created {$role} #{$id}: {$email}\n";
    }

    printPassword($password, $generated);
    return 0;
}

/** @param array<string, string|true> $opts */
function resetPassword(array $opts, bool $sqlMode): int
{
    $email = requireEmail($opts);
    [$password, $generated] = choosePassword($opts);
    $hash = PasswordPolicy::hash($password);

    if ($sqlMode) {
        echo "-- QuickFinance: reset password for {$email}. Paste into phpMyAdmin → SQL.\n";
        printf(
            "UPDATE users SET password_hash = %s, must_change_password = 1, password_changed_at = NULL WHERE email = %s;\n",
            sqlString($hash), sqlString($email)
        );
        printf(
            "DELETE rt FROM remember_tokens rt JOIN users u ON u.id = rt.user_id WHERE u.email = %s;\n",
            sqlString($email)
        );
    } else {
        $user = findUser($email);
        (new UserRepository())->updatePassword((int) $user['id'], $hash, true);
        (new RememberTokenRepository())->deleteForUser((int) $user['id']);
        echo "Password reset for {$email}. Their other sessions are signed out.\n";
    }

    printPassword($password, $generated);
    return 0;
}

/** @param array<string, string|true> $opts */
function setActive(array $opts, bool $active, bool $sqlMode): int
{
    $email = requireEmail($opts);
    $verb = $active ? 'activate' : 'deactivate';

    if ($sqlMode) {
        echo "-- QuickFinance: {$verb} {$email}. Paste into phpMyAdmin → SQL.\n";
        printf("UPDATE users SET is_active = %d WHERE email = %s;\n", $active ? 1 : 0, sqlString($email));
        if (!$active) {
            printf(
                "DELETE rt FROM remember_tokens rt JOIN users u ON u.id = rt.user_id WHERE u.email = %s;\n",
                sqlString($email)
            );
        }
        return 0;
    }

    $users = new UserRepository();
    $user = findUser($email);
    if (!$active && $user['role'] === 'admin') {
        $activeAdmins = array_filter($users->all(), static fn ($u) => $u['role'] === 'admin' && $u['is_active']);
        if (count($activeAdmins) <= 1) {
            throw new InvalidArgumentException('Refusing to deactivate the last active admin.');
        }
    }
    $users->setActive((int) $user['id'], $active);
    if (!$active) {
        (new RememberTokenRepository())->deleteForUser((int) $user['id']);
    }
    echo ucfirst($verb) . "d {$email}.\n";
    return 0;
}

/**
 * Preset local admin. Idempotent: safe to run on every container start.
 *
 * @param array<string, string|true> $opts
 */
function ensureAdmin(array $opts): int
{
    if (getenv('APP_ENV') !== 'local') {
        throw new InvalidArgumentException('ensure-admin only runs in the local Docker environment (APP_ENV=local).');
    }
    $value = static fn (string $opt, string $env): string => trim(is_string($opts[$opt] ?? null) ? $opts[$opt] : (string) getenv($env));
    $email = UserRepository::normalizeEmail($value('email', 'QF_ADMIN_EMAIL'));
    $name = $value('name', 'QF_ADMIN_NAME') ?: 'Admin';
    $password = is_string($opts['password'] ?? null) ? $opts['password'] : (string) getenv('QF_ADMIN_PASSWORD');

    if ($email === '' && $password === '') {
        echo "Preset admin: not configured (set QF_ADMIN_EMAIL and QF_ADMIN_PASSWORD in .env).\n";
        return 0;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('QF_ADMIN_EMAIL is not a valid email.');
    }

    $problem = PasswordPolicy::problem($password);
    if ($problem !== null) {
        throw new InvalidArgumentException('QF_ADMIN_PASSWORD: ' . t($problem, ['min' => PasswordPolicy::MIN_LENGTH]));
    }

    $db = App\Core\Database::connection();
    // A preset account is never locked out locally.
    $db->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$email]);

    $users = new UserRepository();
    $user = $users->findByEmail($email);
    if ($user !== null) {
        $changes = [];
        if ($user['role'] !== 'admin' || !(int) $user['is_active']) {
            $db->prepare("UPDATE users SET role = 'admin', is_active = 1 WHERE id = ?")->execute([$user['id']]);
            $changes[] = 'made it an active admin';
        }
        // .env is the source of truth: the preset password always works.
        // Only rewritten when it differs, so restarts do not sign you out.
        if (!password_verify($password, (string) $user['password_hash']) || (int) $user['must_change_password'] === 1) {
            $users->updatePassword((int) $user['id'], PasswordPolicy::hash($password), false);
            (new RememberTokenRepository())->deleteForUser((int) $user['id']);
            $changes[] = 'set the password from .env';
        }
        echo "Preset admin: {$email} exists" . ($changes === [] ? '. Nothing to do.' : '; ' . implode(', ', $changes) . '.') . "\n";
        return 0;
    }

    $id = $users->create($email, $name, PasswordPolicy::hash($password), 'admin');
    // Local convenience: the preset password is the one to use, no forced change.
    $users->updatePassword($id, PasswordPolicy::hash($password), false);
    echo "Preset admin: created {$email}. Sign in with the password from .env.\n";
    return 0;
}

function usage(): int
{
    $doc = (string) file_get_contents(__FILE__);
    preg_match('#/\*(.*?)\*/#s', $doc, $m);
    echo trim((string) preg_replace('/^\s*\* ?/m', '', $m[1] ?? '')) . PHP_EOL;
    return 1;
}

/* ---------- helpers ---------- */

/**
 * @param list<string> $args
 * @return array{0: string, 1: array<string, string|true>}
 */
function parseArgs(array $args): array
{
    $command = '';
    $opts = [];
    foreach ($args as $arg) {
        if (preg_match('/^--([a-z-]+)(?:=(.*))?$/s', $arg, $m)) {
            $opts[$m[1]] = array_key_exists(2, $m) ? $m[2] : true;
        } elseif ($command === '') {
            $command = $arg;
        }
    }
    return [$command, $opts];
}

/** @param array<string, string|true> $opts */
function requireEmail(array $opts): string
{
    $email = UserRepository::normalizeEmail((string) ($opts['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 191) {
        throw new InvalidArgumentException('A valid --email is required.');
    }
    return $email;
}

/** @return array<string, mixed> */
function findUser(string $email): array
{
    $user = (new UserRepository())->findByEmail($email);
    if ($user === null) {
        throw new InvalidArgumentException("No user with email {$email}.");
    }
    return $user;
}

/**
 * @param array<string, string|true> $opts
 * @return array{0: string, 1: bool} password, whether it was generated
 */
function choosePassword(array $opts): array
{
    if (!isset($opts['password']) || $opts['password'] === true) {
        return [PasswordPolicy::generate(), true];
    }
    $password = (string) $opts['password'];
    $problem = PasswordPolicy::problem($password);
    if ($problem !== null) {
        throw new InvalidArgumentException(t($problem, ['min' => PasswordPolicy::MIN_LENGTH]));
    }
    return [$password, false];
}

function printPassword(string $password, bool $generated): void
{
    if ($generated) {
        echo "\nTemporary password: {$password}\n";
        echo "Shown only once. Give it to the user; they must change it at first login.\n";
    } else {
        echo "\nThe user must change this password at first login.\n";
    }
}

/** MySQL string literal for printed SQL (never used for executed queries). */
function sqlString(string $value): string
{
    return "'" . str_replace(['\\', "'", "\0", "\n", "\r"], ['\\\\', "''", '\\0', '\\n', '\\r'], $value) . "'";
}
