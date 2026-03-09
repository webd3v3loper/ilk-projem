<?php
namespace App\Services;

use App\Core\Database;
use PDO;

class InvoiceService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /** Sipariş teslim edildiğinde fatura oluştur (order_id'ye göre tek kayıt) */
    public function createFromOrder(int $orderId): int
    {
        $orderService = new OrderService();
        $order = $orderService->getOrderWithItems($orderId);
        if (!$order || !in_array($order['status'], ['delivered', 'ready'], true)) {
            throw new \InvalidArgumentException('Sipariş bulunamadı veya teslim edilmemiş.');
        }
        $total = 0;
        foreach ($order['items'] as $i) {
            $total += (float)$i['unit_price'] * (int)$i['quantity'];
        }
        $stmt = $this->db->prepare("
            INSERT IGNORE INTO invoices (order_id, table_number, total, payment_status)
            VALUES (?, ?, ?, 'pending')
        ");
        $stmt->execute([
            $orderId,
            $order['table_number'] ?? null,
            $total
        ]);
        if ($stmt->rowCount() > 0) {
            return (int) $this->db->lastInsertId();
        }
        $stmt = $this->db->prepare("SELECT id FROM invoices WHERE order_id = ?");
        $stmt->execute([$orderId]);
        return (int) $stmt->fetchColumn();
    }

    /** Fatura var mı kontrol et */
    public function getByOrderId(int $orderId): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM invoices WHERE order_id = ?");
        $stmt->execute([$orderId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** Filtreli fatura listesi: date_from, date_to, payment_status, payment_type, search (no/masa/sipariş) */
    public function getInvoices(array $filters = [], int $limit = 500): array
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($filters['date_from'])) {
            $where[] = 'DATE(i.created_at) >= ?';
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'DATE(i.created_at) <= ?';
            $params[] = $filters['date_to'];
        }
        if (isset($filters['payment_status']) && $filters['payment_status'] !== '') {
            if ($filters['payment_status'] === 'paid_or_cancelled') {
                $where[] = "i.payment_status IN ('paid', 'cancelled')";
            } else {
                $where[] = 'i.payment_status = ?';
                $params[] = $filters['payment_status'];
            }
        }
        if (!empty($filters['payment_type'])) {
            $where[] = 'i.payment_type = ?';
            $params[] = $filters['payment_type'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(i.id = ? OR i.table_number LIKE ? OR i.order_id = ?)';
            $q = trim($filters['search']);
            $params[] = is_numeric($q) ? (int)$q : 0;
            $params[] = '%' . $q . '%';
            $params[] = is_numeric($q) ? (int)$q : 0;
        }
        $limit = (int) $limit;
        $sql = "SELECT i.* FROM invoices i WHERE " . implode(' AND ', $where) . " ORDER BY i.created_at DESC LIMIT " . $limit;
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Tek fatura detayı (sipariş kalemleriyle) */
    public function getInvoiceWithOrder(int $invoiceId): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM invoices WHERE id = ?");
        $stmt->execute([$invoiceId]);
        $invoice = $stmt->fetch();
        if (!$invoice) return null;
        $orderService = new OrderService();
        $order = $orderService->getOrderWithItems((int)$invoice['order_id']);
        if (!$order) return null;
        $invoice['order'] = $order;
        $invoice['items'] = $order['items'];
        return $invoice;
    }

    /** Ödeme durumu güncelle */
    public function updatePaymentStatus(int $invoiceId, string $status): bool
    {
        $stmt = $this->db->prepare("UPDATE invoices SET payment_status = ? WHERE id = ?");
        $stmt->execute([$status, $invoiceId]);
        return $stmt->rowCount() > 0;
    }

    /** Ödeme tipi güncelle */
    public function updatePaymentType(int $invoiceId, ?string $paymentType): bool
    {
        $stmt = $this->db->prepare("UPDATE invoices SET payment_type = ? WHERE id = ?");
        $stmt->execute([$paymentType, $invoiceId]);
        return $stmt->rowCount() > 0;
    }

    /** Özet: günün/haftanın/tarih aralığının toplam satış, sipariş sayısı, ortalama */
    public function getSummary(?string $dateFrom = null, ?string $dateTo = null): array
    {
        $where = '1=1';
        $params = [];
        if ($dateFrom) {
            $where .= ' AND DATE(created_at) >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo) {
            $where .= ' AND DATE(created_at) <= ?';
            $params[] = $dateTo;
        }
        $where .= " AND (payment_status != 'cancelled' OR payment_status IS NULL)";
        $stmt = $this->db->prepare("
            SELECT
                COUNT(*) AS order_count,
                COALESCE(SUM(total), 0) AS total_sales
            FROM invoices WHERE " . $where
        );
        $stmt->execute($params);
        $row = $stmt->fetch();
        $count = (int) ($row['order_count'] ?? 0);
        $total = (float) ($row['total_sales'] ?? 0);
        return [
            'order_count' => $count,
            'total_sales' => $total,
            'average_order' => $count > 0 ? $total / $count : 0,
        ];
    }

    public function paymentTypeLabel(string $type): string
    {
        return match($type) {
            'nakit' => 'Nakit',
            'kart' => 'Kart',
            'online' => 'Online',
            default => $type ?: '—'
        };
    }

    public function paymentStatusLabel(string $status): string
    {
        return match ($status) {
            'paid' => 'Ödendi',
            'cancelled' => 'İptal',
            default => 'Beklemede',
        };
    }

    /** Masaya göre teslim edilen toplam: toplam tutar, bekleyen tutar, fatura sayısı */
    public function getTableSummary(string $tableNumber): array
    {
        $tableNumber = trim($tableNumber);
        if ($tableNumber === '') {
            return ['total' => 0.0, 'pending' => 0.0, 'invoice_count' => 0];
        }
        $stmt = $this->db->prepare("
            SELECT
                COUNT(*) AS invoice_count,
                COALESCE(SUM(total), 0) AS total,
                COALESCE(SUM(CASE WHEN payment_status = 'pending' THEN total ELSE 0 END), 0) AS pending
            FROM invoices
            WHERE table_number = ?
        ");
        $stmt->execute([$tableNumber]);
        $row = $stmt->fetch();
        return [
            'total' => (float) ($row['total'] ?? 0),
            'pending' => (float) ($row['pending'] ?? 0),
            'invoice_count' => (int) ($row['invoice_count'] ?? 0),
        ];
    }

    /** Ödeme alma sayfası: fatura olan tüm masalar ve toplam/bekleyen tutarlar */
    public function getTablesWithTotals(): array
    {
        $stmt = $this->db->query("
            SELECT
                table_number,
                COUNT(*) AS invoice_count,
                COALESCE(SUM(total), 0) AS total,
                COALESCE(SUM(CASE WHEN payment_status = 'pending' THEN total ELSE 0 END), 0) AS pending
            FROM invoices
            WHERE table_number IS NOT NULL AND table_number != ''
            GROUP BY table_number
            ORDER BY table_number
        ");
        $rows = $stmt->fetchAll();
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'table_number' => (string) $row['table_number'],
                'total' => (float) $row['total'],
                'pending' => (float) $row['pending'],
                'invoice_count' => (int) $row['invoice_count'],
            ];
        }
        usort($out, fn($a, $b) => strnatcasecmp($a['table_number'], $b['table_number']));
        return $out;
    }

    /** Masanın bekleyen (pending) faturalarını listele – tahsilat ekranı detayı için */
    public function getPendingInvoicesByTable(string $tableNumber): array
    {
        $tableNumber = trim($tableNumber);
        if ($tableNumber === '') return [];
        $stmt = $this->db->prepare("
            SELECT id, order_id, total, created_at
            FROM invoices
            WHERE table_number = ? AND payment_status = 'pending'
            ORDER BY created_at ASC
        ");
        $stmt->execute([$tableNumber]);
        return $stmt->fetchAll();
    }

    /** Masanın bekleyen faturalarını ödendi olarak işaretle (ödeme tipi opsiyonel) */
    public function markTableAsPaid(string $tableNumber, ?string $paymentType = null): int
    {
        $tableNumber = trim($tableNumber);
        if ($tableNumber === '') return 0;
        $stmt = $this->db->prepare("
            UPDATE invoices SET payment_status = 'paid', payment_type = COALESCE(?, payment_type) WHERE table_number = ? AND payment_status = 'pending'
        ");
        $stmt->execute([$paymentType, $tableNumber]);
        return $stmt->rowCount();
    }

    /** Seçilen fatura ID'lerini ödendi olarak işaretle (ödeme al – sipariş bazlı) */
    public function markInvoicesAsPaid(array $invoiceIds, ?string $paymentType = null): int
    {
        if (empty($invoiceIds)) return 0;
        $ids = array_map('intval', array_filter($invoiceIds));
        if (empty($ids)) return 0;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $params = array_merge([$paymentType], $ids);
        $stmt = $this->db->prepare("
            UPDATE invoices SET payment_status = 'paid', payment_type = COALESCE(?, payment_type) WHERE id IN ($placeholders) AND payment_status = 'pending'
        ");
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /** Seçilen faturaları iptal et (kayıt silinmez, payment_status = cancelled) */
    public function cancelInvoices(array $ids): int
    {
        if (empty($ids)) return 0;
        $ids = array_map('intval', array_filter($ids));
        if (empty($ids)) return 0;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare("UPDATE invoices SET payment_status = 'cancelled' WHERE id IN ($placeholders)");
        $stmt->execute(array_values($ids));
        return $stmt->rowCount();
    }

    /** Seçilen faturaları sil (veritabanından kaldır) – geri alınamaz */
    public function deleteInvoices(array $ids): int
    {
        if (empty($ids)) return 0;
        $ids = array_map('intval', array_filter($ids));
        if (empty($ids)) return 0;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare("DELETE FROM invoices WHERE id IN ($placeholders)");
        $stmt->execute(array_values($ids));
        return $stmt->rowCount();
    }

    /** Teslim edilmiş ama faturası olmayan siparişler için fatura oluştur */
    public function createMissingForDeliveredOrders(): int
    {
        $stmt = $this->db->query("
            SELECT o.id FROM orders o
            LEFT JOIN invoices i ON i.order_id = o.id
            WHERE o.status IN ('delivered', 'ready') AND i.id IS NULL
        ");
        $count = 0;
        while ($row = $stmt->fetch()) {
            try {
                $this->createFromOrder((int)$row['id']);
                $count++;
            } catch (\Throwable $e) { continue; }
        }
        return $count;
    }
}
