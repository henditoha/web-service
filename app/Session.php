<?php

declare(strict_types=1);

final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        ini_set('session.cookie_httponly', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_secure', $secure ? '1' : '0');
        ini_set('session.cookie_samesite', 'Lax');

        session_start();
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function regenerate(): void
    {
        session_regenerate_id(true);
    }

    public static function requireLogin(string $redirect = 'login.php'): void
    {
        if (!self::has('user_id')) {
            header('Location: ' . $redirect);
            exit();
        }
    }

    public static function requireRole(array $roles, string $redirect = 'login.php'): void
    {
        self::requireLogin($redirect);

        $role = (string)self::get('role', '');
        if (!in_array($role, $roles, true)) {
            http_response_code(403);
            exit('Akses ditolak.');
        }
    }
}
