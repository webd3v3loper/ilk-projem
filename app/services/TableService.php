<?php
namespace App\Services;

use App\Core\Database;
use PDO;

class TableService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /** Tüm masaları getir (sıralı). Tablo yoksa boş dizi. */
    public function getAll(): array
    {
        try {
            $stmt = $this->db->query("
            SELECT id, table_number, token, sort_order, created_at
            FROM restaurant_tables
            ORDER BY sort_order ASC, table_number ASC
        ");
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            $this->createTableIfNotExists();
            return [];
        }
    }

    /** Token ile masa bul (müşteri girişi için) */
    public function getByToken(string $token): ?array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT id, table_number, token, sort_order
                FROM restaurant_tables
                WHERE token = ?
            ");
            $stmt->execute([trim($token)]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Masa numarasına göre kayıt (table_number ile; aktif sipariş için table_id çözümü) */
    public function getByTableNumber($tableNumber): ?array
    {
        $tableNumber = trim((string) $tableNumber);
        if ($tableNumber === '') return null;
        try {
            $stmt = $this->db->prepare("
                SELECT id, table_number, token, sort_order
                FROM restaurant_tables
                WHERE table_number = ?
            ");
            $stmt->execute([$tableNumber]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Masanın son ödeme alındığı zaman (ödeme al → aynı token ile yeni oturum için) */
    public function setLastPaymentAt(string $tableNumber): void
    {
        $this->createTableLastPaymentIfNotExists();
        $tableNumber = trim($tableNumber);
        if ($tableNumber === '') return;
        $stmt = $this->db->prepare("INSERT INTO table_last_payment (table_number, last_payment_at) VALUES (?, NOW()) ON DUPLICATE KEY UPDATE last_payment_at = NOW()");
        $stmt->execute([$tableNumber]);
    }

    public function getLastPaymentAt(string $tableNumber): ?string
    {
        $this->createTableLastPaymentIfNotExists();
        $tableNumber = trim($tableNumber);
        if ($tableNumber === '') return null;
        $stmt = $this->db->prepare("SELECT last_payment_at FROM table_last_payment WHERE table_number = ?");
        $stmt->execute([$tableNumber]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? ($row['last_payment_at'] ?? null) : null;
    }

    private function createTableLastPaymentIfNotExists(): void
    {
        $this->db->exec("
            CREATE TABLE IF NOT EXISTS table_last_payment (
                table_number VARCHAR(20) PRIMARY KEY,
                last_payment_at TIMESTAMP NULL DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    /** Tablo yoksa oluştur */
    public function createTableIfNotExists(): void
    {
        $this->db->exec("
            CREATE TABLE IF NOT EXISTS restaurant_tables (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                table_number INT UNSIGNED NOT NULL,
                token VARCHAR(32) NOT NULL,
                sort_order INT UNSIGNED DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uk_token (token),
                UNIQUE KEY uk_table_number (table_number),
                INDEX idx_sort (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    /** Masa sayısını tam olarak $count yap: azaltır veya artırır. Yazdığınız sayı kadar QR/masa olur. */
    public function ensureTablesCount(int $count): int
    {
        $this->createTableIfNotExists();
        $count = max(1, min(100, $count));
        $currentCount = (int) $this->db->query("SELECT COUNT(*) FROM restaurant_tables")->fetchColumn();

        // Fazla masaları sil (en yüksek table_number'lı olanlardan başlayarak)
        if ($currentCount > $count) {
            $toRemove = (int) ($currentCount - $count);
            // MariaDB/MySQL'de LIMIT parametre olarak bağlanamıyor; güvenli integer kullanıyoruz
            $stmt = $this->db->query("
                SELECT id FROM restaurant_tables
                ORDER BY table_number DESC
                LIMIT " . $toRemove . "
            ");
            $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($ids)) {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $del = $this->db->prepare("DELETE FROM restaurant_tables WHERE id IN ($placeholders)");
                $del->execute($ids);
            }
            return $count;
        }

        // Eksik masaları ekle – masa numarası 1, 2, 3... sırayla; her masanın benzersiz token'ı olur
        if ($currentCount < $count) {
            $toAdd = $count - $currentCount;
            $startNum = 1;
            if ($currentCount > 0) {
                $stmt = $this->db->query("SELECT COALESCE(MAX(table_number), 0) AS max_num FROM restaurant_tables");
                $startNum = (int) $stmt->fetch(PDO::FETCH_ASSOC)['max_num'] + 1;
            }
            $insert = $this->db->prepare("
                INSERT INTO restaurant_tables (table_number, token, sort_order)
                VALUES (?, ?, ?)
            ");
            for ($i = 0; $i < $toAdd; $i++) {
                $tableNumber = $startNum + $i;
                $token = $this->generateToken();
                $insert->execute([$tableNumber, $token, $tableNumber]);
            }
        }

        return $count;
    }

    /** Masa numaralarını id sırasına göre 1, 2, 3... yapar (token–masa eşleşmesi bozuksa düzeltir) */
    public function renumberTableNumbers(): int
    {
        $this->createTableIfNotExists();
        $stmt = $this->db->query("SELECT id FROM restaurant_tables ORDER BY id ASC");
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $num = 1;
        $update = $this->db->prepare("UPDATE restaurant_tables SET table_number = ?, sort_order = ? WHERE id = ?");
        foreach ($ids as $id) {
            $update->execute([$num, $num, $id]);
            $num++;
        }
        return count($ids);
    }

    private function generateToken(): string
    {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $len = 12;
        $token = '';
        for ($i = 0; $i < $len; $i++) {
            $token .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $stmt = $this->db->prepare("SELECT id FROM restaurant_tables WHERE token = ?");
        $stmt->execute([$token]);
        if ($stmt->fetch()) {
            return $this->generateToken();
        }
        return $token;
    }
}
