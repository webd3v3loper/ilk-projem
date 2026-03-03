<?php
declare(strict_types=1);

final class CategoryService
{
    public function __construct(private PDO $pdo) {}

    public function all(): array
    {
        return $this->pdo->query("
            SELECT id, name
            FROM categories
            ORDER BY id
        ")->fetchAll();
    }
}