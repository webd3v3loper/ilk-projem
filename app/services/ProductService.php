<?php
declare(strict_types=1);

final class ProductService
{
    public function __construct(private PDO $pdo) {}

    public function all(): array
    {
        return $this->pdo->query("
            SELECT p.*, c.name AS category_name
            FROM products p
            LEFT JOIN categories c ON c.id = p.category_id
            ORDER BY p.id DESC
        ")->fetchAll();
    }

    public function create(string $name, float $price, int $categoryId): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO products (name, price, category_id, is_active)
            VALUES (?, ?, ?, 1)
        ");
        $stmt->execute([$name, $price, $categoryId]);
    }

    public function toggle(int $id): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE products
            SET is_active = IF(is_active=1,0,1)
            WHERE id=?
        ");
        $stmt->execute([$id]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM products
            WHERE id=?
        ");
        $stmt->execute([$id]);
    }
}