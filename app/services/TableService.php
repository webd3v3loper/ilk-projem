<?php
declare(strict_types=1);

final class TableService
{
    public function __construct(private PDO $pdo) {}

    /** Tüm masalar (silinmemiş olanlar) */
    public function all(): array
    {
        return $this->pdo->query("
            SELECT id, name, token, is_active
            FROM tables
            WHERE deleted = 0
            ORDER BY id
        ")->fetchAll();
    }

    /** Token ile masa bul (müşteri girişinde) */
    public function findByToken(string $token): ?array
    {
        $token = trim($token);
        if ($token === '') return null;

        $stmt = $this->pdo->prepare("
            SELECT id, name, token, is_active
            FROM tables
            WHERE token = ?
            AND deleted = 0
            LIMIT 1
        ");
        $stmt->execute([$token]);
        $row = $stmt->fetch();

        if (!$row) return null;
        if ((int)$row['is_active'] !== 1) return null;

        return $row;
    }

    /** Aktif / Pasif değiştir */
    public function toggle(int $id): void
    {
        if ($id <= 0) return;

        $stmt = $this->pdo->prepare("
            UPDATE tables
            SET is_active = IF(is_active=1, 0, 1)
            WHERE id = ?
            AND deleted = 0
        ");
        $stmt->execute([$id]);
    }

    /** Soft Delete (fiziksel silme yok) */
    public function delete(int $id): void
    {
        if ($id <= 0) return;

        $stmt = $this->pdo->prepare("
            UPDATE tables
            SET deleted = 1
            WHERE id = ?
            AND is_active = 0
        ");
        $stmt->execute([$id]);
    }

    /**
     * Toplu masa üret
     * 1–50 dropdown mantığı için uyumlu
     */
    public function generateTables(int $count): void
    {
        if ($count <= 0) return;

        $existing = (int)$this->pdo
            ->query("SELECT COUNT(*) FROM tables WHERE deleted = 0")
            ->fetchColumn();

        if ($existing >= $count) return;

        $stmt = $this->pdo->prepare("
            INSERT INTO tables (name, token, is_active, deleted)
            VALUES (?, ?, 1, 0)
        ");

        for ($i = $existing + 1; $i <= $count; $i++) {

            $name  = "Masa " . $i;
            $token = bin2hex(random_bytes(16));

            $stmt->execute([$name, $token]);
        }
    }
}