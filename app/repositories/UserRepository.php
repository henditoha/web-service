<?php

declare(strict_types=1);

final class UserRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findActiveByUsername(string $username): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, password_hash, full_name, role
             FROM tb_users
             WHERE username = :username AND deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute(['username' => $username]);
        $user = $stmt->fetch();

        return is_array($user) ? $user : null;
    }

    public function findAllActive(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, username, full_name, role
             FROM tb_users
             WHERE deleted_at IS NULL
             ORDER BY id DESC'
        );

        return $stmt->fetchAll();
    }

    public function countActive(): int
    {
        return (int)$this->pdo->query(
            'SELECT COUNT(*) FROM tb_users WHERE deleted_at IS NULL'
        )->fetchColumn();
    }

    public function create(string $username, string $fullName, string $role, string $password): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tb_users (username, full_name, role, password_hash)
             VALUES (:username, :full_name, :role, :password_hash)'
        );
        $stmt->execute([
            'username' => $username,
            'full_name' => $fullName,
            'role' => $role,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);
    }

    public function update(int $id, string $username, string $fullName, string $role, ?string $password): void
    {
        if ($password !== null && $password !== '') {
            $stmt = $this->pdo->prepare(
                'UPDATE tb_users
                 SET username = :username, full_name = :full_name, role = :role, password_hash = :password_hash
                 WHERE id = :id AND deleted_at IS NULL'
            );
            $stmt->execute([
                'username' => $username,
                'full_name' => $fullName,
                'role' => $role,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'id' => $id,
            ]);
            return;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE tb_users
             SET username = :username, full_name = :full_name, role = :role
             WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute([
            'username' => $username,
            'full_name' => $fullName,
            'role' => $role,
            'id' => $id,
        ]);
    }

    public function softDelete(int $id): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE tb_users SET deleted_at = CURRENT_TIMESTAMP
             WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
    }
}
