<?php

declare(strict_types=1);

final class ContentRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findActiveById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, title, body, image_path, link_download, is_premium
             FROM tb_contents
             WHERE id = :id AND deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $content = $stmt->fetch();

        return is_array($content) ? $content : null;
    }

    public function findAllActiveForAdmin(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, title, body, image_path, created_at, is_premium
             FROM tb_contents
             WHERE deleted_at IS NULL
             ORDER BY id DESC'
        );

        return $stmt->fetchAll();
    }

    public function countActive(): int
    {
        return (int)$this->pdo->query(
            'SELECT COUNT(*) FROM tb_contents WHERE deleted_at IS NULL'
        )->fetchColumn();
    }

    public function create(
        string $title,
        string $body,
        ?string $imagePath,
        string $downloadLink,
        bool $isPremium = false
    ): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tb_contents (title, body, image_path, link_download, is_premium)
             VALUES (:title, :body, :image_path, :link_download, :is_premium)'
        );
        $stmt->execute([
            'title' => $title,
            'body' => $body,
            'image_path' => $imagePath,
            'link_download' => $downloadLink,
            'is_premium' => $isPremium ? 1 : 0,
        ]);
    }

    public function update(
        int $id,
        string $title,
        string $body,
        ?string $imagePath,
        string $downloadLink,
        bool $isPremium = false
    ): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE tb_contents
             SET title = :title, body = :body, image_path = :image_path,
                 link_download = :link_download, is_premium = :is_premium,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute([
            'title' => $title,
            'body' => $body,
            'image_path' => $imagePath,
            'link_download' => $downloadLink,
            'is_premium' => $isPremium ? 1 : 0,
            'id' => $id,
        ]);
    }

    public function softDelete(int $id): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE tb_contents SET deleted_at = CURRENT_TIMESTAMP
             WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
    }

    public function findDownloadLinkByTitle(string $title): ?string
    {
        $stmt = $this->pdo->prepare(
            'SELECT link_download FROM tb_contents WHERE title = :title LIMIT 1'
        );
        $stmt->execute(['title' => $title]);
        $link = $stmt->fetchColumn();

        return is_string($link) && $link !== '' ? $link : null;
    }

    public function isPremiumTitle(string $title): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT is_premium FROM tb_contents WHERE title = :title AND deleted_at IS NULL LIMIT 1'
        );
        $stmt->execute(['title' => $title]);

        return (int)$stmt->fetchColumn() === 1;
    }
}
