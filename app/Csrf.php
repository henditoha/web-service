<?php

declare(strict_types=1);

final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return (string)$_SESSION['csrf_token'];
    }

    public static function validate(mixed $token): bool
    {
        $sessionToken = $_SESSION['csrf_token'] ?? '';
        return is_string($sessionToken)
            && $sessionToken !== ''
            && is_string($token)
            && hash_equals($sessionToken, $token);
    }

    public static function validateRequest(): bool
    {
        return self::validate($_POST['csrf_token'] ?? null);
    }
}
