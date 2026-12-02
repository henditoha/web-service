<?php

declare(strict_types=1);

final class AuthService
{
    public function __construct(private UserRepository $users)
    {
    }

    public function authenticate(string $username, string $password): ?array
    {
        $user = $this->users->findActiveByUsername($username);
        if ($user === null || !password_verify($password, (string)$user['password_hash'])) {
            return null;
        }

        if (!in_array($user['role'], ['admin', 'staff'], true)) {
            return null;
        }

        return $user;
    }
}
