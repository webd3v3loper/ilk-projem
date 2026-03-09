<?php
namespace App\Services;

use App\Core\Database;
use PDO;

class MenuService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /** Müşteri menüsü: aktif kategoriler ve ürünler */
    public function getPublicMenu(): array
    {
        $stmt = $this->db->query("
            SELECT id, name, description, sort_order
            FROM categories
            WHERE is_active = 1
            ORDER BY sort_order ASC, name ASC
        ");
        $categories = $stmt->fetchAll();

        $stmt = $this->db->query("
            SELECT p.id, p.category_id, p.name, p.description, p.price, p.image_url
            FROM products p
            INNER JOIN categories c ON c.id = p.category_id AND c.is_active = 1
            WHERE p.is_available = 1
            ORDER BY p.category_id, p.sort_order ASC, p.name ASC
        ");
        $products = $stmt->fetchAll();

        foreach ($categories as &$cat) {
            $cat['products'] = array_filter($products, fn($p) => (int)$p['category_id'] === (int)$cat['id']);
            $cat['products'] = array_values($cat['products']);
        }
        return $categories;
    }

    /** Admin: tüm kategoriler */
    public function getAllCategories(): array
    {
        $stmt = $this->db->query("
            SELECT * FROM categories ORDER BY sort_order ASC, name ASC
        ");
        return $stmt->fetchAll();
    }

    /** Admin: tek kategori */
    public function getCategoryById(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM categories WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** Admin: kategori ekle/güncelle */
    public function saveCategory(array $data): int
    {
        if (!empty($data['id'])) {
            $stmt = $this->db->prepare("
                UPDATE categories SET name = ?, description = ?, sort_order = ?, is_active = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $data['name'],
                $data['description'] ?? null,
                (int)($data['sort_order'] ?? 0),
                isset($data['is_active']) ? (int)$data['is_active'] : 1,
                $data['id']
            ]);
            return (int)$data['id'];
        }
        $stmt = $this->db->prepare("
            INSERT INTO categories (name, description, sort_order, is_active)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([
            $data['name'],
            $data['description'] ?? null,
            (int)($data['sort_order'] ?? 0),
            isset($data['is_active']) ? (int)$data['is_active'] : 1
        ]);
        return (int)$this->db->lastInsertId();
    }

    /** Admin: kategori sil */
    public function deleteCategory(int $id): void
    {
        $stmt = $this->db->prepare("DELETE FROM categories WHERE id = ?");
        $stmt->execute([$id]);
    }

    /** Admin: kategorideki ürünler */
    public function getProductsByCategory(int $categoryId): array
    {
        $stmt = $this->db->prepare("
            SELECT * FROM products WHERE category_id = ? ORDER BY sort_order ASC, name ASC
        ");
        $stmt->execute([$categoryId]);
        return $stmt->fetchAll();
    }

    /** Admin: tek ürün */
    public function getProductById(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** Admin: ürün ekle/güncelle */
    public function saveProduct(array $data): int
    {
        if (!empty($data['id'])) {
            $stmt = $this->db->prepare("
                UPDATE products SET category_id = ?, name = ?, description = ?, price = ?,
                image_url = ?, is_available = ?, sort_order = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $data['category_id'],
                $data['name'],
                $data['description'] ?? null,
                (float)$data['price'],
                $data['image_url'] ?? null,
                isset($data['is_available']) ? (int)$data['is_available'] : 1,
                (int)($data['sort_order'] ?? 0),
                $data['id']
            ]);
            return (int)$data['id'];
        }
        $stmt = $this->db->prepare("
            INSERT INTO products (category_id, name, description, price, image_url, is_available, sort_order)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $data['category_id'],
            $data['name'],
            $data['description'] ?? null,
            (float)$data['price'],
            $data['image_url'] ?? null,
            isset($data['is_available']) ? (int)$data['is_available'] : 1,
            (int)($data['sort_order'] ?? 0)
        ]);
        return (int)$this->db->lastInsertId();
    }

    /** Admin: ürün sil */
    public function deleteProduct(int $id): void
    {
        $stmt = $this->db->prepare("DELETE FROM products WHERE id = ?");
        $stmt->execute([$id]);
    }

    /** Admin: görselli tüm ürünler (Eklenen resimler sekmesi) */
    public function getProductsWithImages(): array
    {
        $stmt = $this->db->query("
            SELECT p.id, p.name, p.price, p.image_url, p.is_available, c.name AS category_name
            FROM products p
            LEFT JOIN categories c ON c.id = p.category_id
            WHERE p.image_url IS NOT NULL AND p.image_url != ''
            ORDER BY c.sort_order ASC, p.sort_order ASC, p.name ASC
        ");
        return $stmt->fetchAll();
    }

    /** Admin: ürünün görselini kaldır (image_url null yap; sunucudaki dosyayı silmek çağıranın işi) */
    public function removeProductImage(int $productId): ?string
    {
        $product = $this->getProductById($productId);
        if (!$product || empty($product['image_url'])) return null;
        $oldPath = $product['image_url'];
        $stmt = $this->db->prepare("UPDATE products SET image_url = NULL WHERE id = ?");
        $stmt->execute([$productId]);
        return $oldPath;
    }
}
