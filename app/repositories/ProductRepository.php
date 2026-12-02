<?php

declare(strict_types=1);

final class ProductRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findAllActive(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, title, description, color_theme, icon_svg, product_link
             FROM tb_products
             WHERE deleted_at IS NULL
             ORDER BY id ASC'
        );

        return $stmt->fetchAll();
    }

    public function create(array $product): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tb_products (title, description, color_theme, icon_svg, product_link)
             VALUES (:title, :description, :color, :icon, :link)'
        );
        $stmt->execute($this->parameters($product));
    }

    public function update(int $id, array $product): void
    {
        $parameters = $this->parameters($product);
        $parameters['id'] = $id;

        $stmt = $this->pdo->prepare(
            'UPDATE tb_products
             SET title = :title, description = :description, color_theme = :color,
                 icon_svg = :icon, product_link = :link, updated_at = CURRENT_TIMESTAMP
             WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute($parameters);
    }

    public function softDelete(int $id): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE tb_products SET deleted_at = CURRENT_TIMESTAMP
             WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
    }

    private function parameters(array $product): array
    {
        return [
            'title' => $product['title'],
            'description' => $product['description'],
            'color' => $product['color_theme'],
            'icon' => $product['icon_svg'],
            'link' => $product['product_link'],
        ];
    }
}
