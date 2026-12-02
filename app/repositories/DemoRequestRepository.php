<?php

declare(strict_types=1);

final class DemoRequestRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function create(string $name, string $institution, string $role, string $email, string $phone, string $product): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tb_demo_requests (nama, institusi, peran, email, no_hp, produk_minat)
             VALUES (:name, :institution, :role, :email, :phone, :product)'
        );
        $stmt->execute([
            'name' => $name,
            'institution' => $institution,
            'role' => $role,
            'email' => $email,
            'phone' => $phone,
            'product' => $product,
        ]);
    }

    public function countAll(): int
    {
        return (int)$this->pdo->query('SELECT COUNT(id) FROM tb_demo_requests')->fetchColumn();
    }

    public function findPage(int $limit, int $offset): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, nama, institusi, peran, email, no_hp, produk_minat, created_at
             FROM tb_demo_requests
             ORDER BY created_at DESC
             LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
