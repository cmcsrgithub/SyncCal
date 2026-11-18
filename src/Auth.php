<?php

declare(strict_types=1);

namespace SyncCal;

use SyncCal\Http\Request;

final class Auth
{
    private static ?array $user = null;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli') {
            return;
        }
        $secure = str_starts_with((string) App::config('app_url', ''), 'https://');
        session_name('synccal_session');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => (base_path() ?: '') . '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public static function user(): ?array
    {
        if (self::$user === null && !empty($_SESSION['user_id'])) {
            self::$user = App::db()->one('SELECT * FROM users WHERE id = ?', [$_SESSION['user_id']]);
        }
        return self::$user;
    }

    public static function isSuper(): bool
    {
        return (self::user()['role'] ?? '') === 'super';
    }

    public static function attempt(string $email, string $password): bool
    {
        $attempts = $_SESSION['login_attempts'] ?? [];
        $attempts = array_values(array_filter($attempts, static fn ($t) => $t > time() - 900));
        if (count($attempts) >= 8) {
            return false;
        }
        $user = App::db()->one('SELECT * FROM users WHERE email = ?', [strtolower(trim($email))]);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            $attempts[] = time();
            $_SESSION['login_attempts'] = $attempts;
            return false;
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['login_attempts'] = [];
        self::$user = $user;
        return true;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        self::$user = null;
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /** The workspace (client site) currently being managed. */
    public static function workspace(): ?array
    {
        $user = self::user();
        if (!$user) {
            return null;
        }
        if ($user['role'] !== 'super') {
            return App::db()->one('SELECT * FROM workspaces WHERE id = ?', [$user['workspace_id']]);
        }
        $id = $_SESSION['workspace_id'] ?? $user['workspace_id'];
        $ws = $id ? App::db()->one('SELECT * FROM workspaces WHERE id = ?', [$id]) : null;
        return $ws ?? App::db()->one('SELECT * FROM workspaces ORDER BY id LIMIT 1');
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = Crypto::token(32);
        }
        return $_SESSION['csrf'];
    }

    public static function checkCsrf(Request $r): bool
    {
        $token = (string) ($r->post['_csrf'] ?? $r->header('x-csrf-token') ?? '');
        return $token !== '' && hash_equals(self::csrfToken(), $token);
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['flash'][] = [$type, $message];
    }

    /** @return list<array{string,string}> */
    public static function takeFlashes(): array
    {
        $f = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $f;
    }
}
