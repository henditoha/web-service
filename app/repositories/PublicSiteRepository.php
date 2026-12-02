<?php

declare(strict_types=1);

final class PublicSiteRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findHomepageContents(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, title, body, image_path, created_at, is_premium
             FROM tb_contents
             WHERE deleted_at IS NULL
             ORDER BY created_at DESC'
        );
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function findPublishedContent(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, title, body, image_path, created_at, is_premium
             FROM tb_contents
             WHERE id = :id AND deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $content = $stmt->fetch();

        return is_array($content) ? $content : null;
    }

    public function findRelatedPublishedContents(int $contentId, int $limit = 4): array
    {
        $limit = max(1, min(12, $limit));
        $stmt = $this->pdo->prepare(
            'SELECT id, title, image_path, created_at, is_premium
             FROM tb_contents
             WHERE id != :id AND deleted_at IS NULL
             ORDER BY created_at DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':id', $contentId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function findPremiumContents(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, title, image_path, created_at
             FROM tb_contents
             WHERE deleted_at IS NULL AND is_premium = 1
             ORDER BY created_at DESC'
        );

        return $stmt->fetchAll();
    }

    public function findActiveProducts(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT title, description, color_theme, icon_svg, product_link
             FROM tb_products
             WHERE deleted_at IS NULL
             ORDER BY id ASC'
        );
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function findIdentity(): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT title, paragraph_1, paragraph_2, image_path
             FROM tb_identitas
             WHERE id = 1'
        );
        $stmt->execute();
        $identity = $stmt->fetch();

        return is_array($identity) ? $identity : null;
    }

    public function saveIdentity(string $title, string $paragraphOne, string $paragraphTwo, ?string $imagePath): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tb_identitas (id, title, paragraph_1, paragraph_2, image_path)
             VALUES (1, :title, :paragraph_one, :paragraph_two, :image_path)
             ON DUPLICATE KEY UPDATE
                title = VALUES(title),
                paragraph_1 = VALUES(paragraph_1),
                paragraph_2 = VALUES(paragraph_2),
                image_path = VALUES(image_path),
                updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            'title' => $title,
            'paragraph_one' => $paragraphOne,
            'paragraph_two' => $paragraphTwo,
            'image_path' => $imagePath,
        ]);
    }
}
