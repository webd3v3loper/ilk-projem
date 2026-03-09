<?php
namespace App\Services;

use App\Core\Database;
use PDO;

class WaiterService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->createTableIfNotExists();
    }

    private function createTableIfNotExists(): void
    {
        $this->db->exec("
            CREATE TABLE IF NOT EXISTS waiters (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                ad VARCHAR(80) NOT NULL,
                soyad VARCHAR(80) NOT NULL,
                username VARCHAR(80) NOT NULL,
                password_hash VARCHAR(255) NOT NULL,
                phone VARCHAR(20) DEFAULT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uk_username (username),
                INDEX idx_active (is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    /** Tüm garsonları getir (id, ad, soyad, username, phone, is_active, created_at - şifre yok) */
    public function getAll(): array
    {
        $stmt = $this->db->query("
            SELECT id, ad, soyad, username, phone, is_active, created_at
            FROM waiters
            ORDER BY ad ASC, soyad ASC
        ");
        return $stmt->fetchAll();
    }

    /** ID ile garson getir (şifre hariç) */
    public function getById(int $id): ?array
    {
        $stmt = $this->db->prepare("
            SELECT id, ad, soyad, username, phone, is_active, created_at
            FROM waiters WHERE id = ?
        ");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** Kullanıcı adı ile garson getir (giriş için; password_hash dahil) */
    public function getByUsername(string $username): ?array
    {
        $username = trim($username);
        if ($username === '') return null;
        $stmt = $this->db->prepare("SELECT * FROM waiters WHERE username = ?");
        $stmt->execute([$username]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** Yeni garson ekle. Şifre düz metin alınır, hash'lenip saklanır. */
    public function create(array $data): int
    {
        $ad = trim($data['ad'] ?? '');
        $soyad = trim($data['soyad'] ?? '');
        $username = trim($data['username'] ?? '');
        $password = $data['password'] ?? '';
        $phone = isset($data['phone']) && trim($data['phone']) !== '' ? trim($data['phone']) : null;
        $is_active = !empty($data['is_active']) ? 1 : 0;

        if ($ad === '' || $soyad === '' || $username === '' || $password === '') {
            throw new \InvalidArgumentException('Ad, soyad, kullanıcı adı ve şifre zorunludur.');
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $this->db->prepare("
            INSERT INTO waiters (ad, soyad, username, password_hash, phone, is_active)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$ad, $soyad, $username, $hash, $phone, $is_active]);
        return (int) $this->db->lastInsertId();
    }

    /** Garson güncelle. Şifre boşsa değiştirilmez. */
    public function update(array $data): bool
    {
        $id = (int)($data['id'] ?? 0);
        if ($id <= 0) return false;

        $ad = trim($data['ad'] ?? '');
        $soyad = trim($data['soyad'] ?? '');
        $username = trim($data['username'] ?? '');
        $phone = isset($data['phone']) && trim($data['phone']) !== '' ? trim($data['phone']) : null;
        $is_active = !empty($data['is_active']) ? 1 : 0;
        $password = $data['password'] ?? '';

        if ($ad === '' || $soyad === '' || $username === '') {
            throw new \InvalidArgumentException('Ad, soyad ve kullanıcı adı zorunludur.');
        }

        if ($password !== '') {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $this->db->prepare("
                UPDATE waiters SET ad = ?, soyad = ?, username = ?, password_hash = ?, phone = ?, is_active = ?
                WHERE id = ?
            ");
            $stmt->execute([$ad, $soyad, $username, $hash, $phone, $is_active, $id]);
        } else {
            $stmt = $this->db->prepare("
                UPDATE waiters SET ad = ?, soyad = ?, username = ?, phone = ?, is_active = ?
                WHERE id = ?
            ");
            $stmt->execute([$ad, $soyad, $username, $phone, $is_active, $id]);
        }
        return $stmt->rowCount() > 0;
    }

    /** Aktif/pasif toggle */
    public function setActive(int $id, bool $active): bool
    {
        $stmt = $this->db->prepare("UPDATE waiters SET is_active = ? WHERE id = ?");
        $stmt->execute([$active ? 1 : 0, $id]);
        return $stmt->rowCount() > 0;
    }

    /** Garson sil */
    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM waiters WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    /** Giriş dene: kullanıcı adı + şifre. Sadece aktif garson. Başarılıysa garson bilgisi (şifre hariç) döner. */
    public function attemptLogin(string $username, string $password): ?array
    {
        $waiter = $this->getByUsername($username);
        if (!$waiter || (int)($waiter['is_active'] ?? 0) !== 1) {
            return null;
        }
        if (!password_verify($password, $waiter['password_hash'] ?? '')) {
            return null;
        }
        unset($waiter['password_hash']);
        return $waiter;
    }
}
