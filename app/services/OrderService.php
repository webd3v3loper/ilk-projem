<?php
namespace App\Services;

use App\Core\Database;
use PDO;

class OrderService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /** Sipariş toplamını order_items'dan hesapla (total sütunu yoksa atlanır) */
    public function recalcOrderTotal(int $orderId): void
    {
        try {
            $stmt = $this->db->prepare("SELECT COALESCE(SUM(quantity * unit_price), 0) AS t FROM order_items WHERE order_id = ?");
            $stmt->execute([$orderId]);
            $total = (float) $stmt->fetchColumn();
            $up = $this->db->prepare("UPDATE orders SET total = ? WHERE id = ?");
            $up->execute([$total, $orderId]);
        } catch (\PDOException $e) {
            if (strpos($e->getMessage(), 'total') === false && $e->getCode() !== '42S22') throw $e;
        }
    }

    /** Aktif sipariş (taslak): masada sepete eklenebilecek sipariş – submitted_at NULL olan */
    public function getActiveOrderByTableNumber(string $tableNumber): ?array
    {
        $tableNumber = trim($tableNumber);
        if ($tableNumber === '') return null;
        try {
            $stmt = $this->db->prepare("SELECT * FROM orders WHERE table_number = ? AND status IN ('new', 'preparing', 'ready') AND submitted_at IS NULL ORDER BY created_at DESC LIMIT 1");
            $stmt->execute([$tableNumber]);
            $order = $stmt->fetch();
        } catch (\PDOException $e) {
            if (strpos($e->getMessage(), 'submitted_at') !== false || $e->getCode() === '42S22') {
                $stmt = $this->db->prepare("SELECT * FROM orders WHERE table_number = ? AND status IN ('new', 'preparing', 'ready') ORDER BY created_at DESC LIMIT 1");
                $stmt->execute([$tableNumber]);
                $order = $stmt->fetch();
            } else {
                throw $e;
            }
        }
        if (!$order) return null;
        $order['items'] = $this->getOrderItems((int) $order['id']);
        return $order;
    }

    /** Aktif sipariş (taslak): table_id ile; table_id sütunu yoksa table_number ile dener */
    public function getActiveOrderByTableId(int $tableId): ?array
    {
        try {
            $stmt = $this->db->prepare("SELECT * FROM orders WHERE table_id = ? AND status IN ('new', 'preparing', 'ready') AND submitted_at IS NULL ORDER BY created_at DESC LIMIT 1");
            $stmt->execute([$tableId]);
            $order = $stmt->fetch();
        } catch (\PDOException $e) {
            $msg = $e->getMessage();
            $code = $e->getCode();
            if (strpos($msg, 'table_id') !== false || $code === '42S22') {
                try {
                    $t = $this->db->prepare("SELECT table_number FROM restaurant_tables WHERE id = ?");
                    $t->execute([$tableId]);
                    $row = $t->fetch();
                    return $row ? $this->getActiveOrderByTableNumber((string) $row['table_number']) : null;
                } catch (\Throwable $e2) {
                    return null;
                }
            }
            if (strpos($msg, 'submitted_at') !== false) {
                try {
                    $stmt = $this->db->prepare("SELECT * FROM orders WHERE table_id = ? AND status IN ('new', 'preparing', 'ready') ORDER BY created_at DESC LIMIT 1");
                    $stmt->execute([$tableId]);
                    $order = $stmt->fetch();
                } catch (\PDOException $e2) {
                    try {
                        $t = $this->db->prepare("SELECT table_number FROM restaurant_tables WHERE id = ?");
                        $t->execute([$tableId]);
                        $row = $t->fetch();
                        return $row ? $this->getActiveOrderByTableNumber((string) $row['table_number']) : null;
                    } catch (\Throwable $e3) {
                        return null;
                    }
                }
            } else {
                throw $e;
            }
        }
        if (!$order) return null;
        $order['items'] = $this->getOrderItems((int) $order['id']);
        return $order;
    }

    /** Masada aktif taslak yoksa yeni oluştur (submitted_at NULL = mutfağa gitmedi) */
    public function getOrCreateActiveOrderForTable(int $tableId, string $tableNumber): int
    {
        $tableNumber = trim($tableNumber);
        if ($tableNumber === '') throw new \InvalidArgumentException('table_number gerekli.');
        $existing = $this->getActiveOrderByTableNumber($tableNumber);
        if ($existing) return (int) $existing['id'];
        try {
            $stmt = $this->db->prepare("INSERT INTO orders (status, table_id, table_number, notes, total, submitted_at) VALUES ('new', ?, ?, NULL, 0.00, NULL)");
            $stmt->execute([$tableId, $tableNumber]);
            return (int) $this->db->lastInsertId();
        } catch (\PDOException $e) {
            if (strpos($e->getMessage(), 'submitted_at') !== false || strpos($e->getMessage(), 'table_id') !== false || strpos($e->getMessage(), 'total') !== false || $e->getCode() === '42S22') {
                try {
                    $stmt = $this->db->prepare("INSERT INTO orders (status, table_id, table_number, notes, total) VALUES ('new', ?, ?, NULL, 0.00)");
                    $stmt->execute([$tableId, $tableNumber]);
                    return (int) $this->db->lastInsertId();
                } catch (\PDOException $e2) {
                    if (strpos($e2->getMessage(), 'table_id') !== false || strpos($e2->getMessage(), 'total') !== false) {
                        $stmt = $this->db->prepare("INSERT INTO orders (status, table_number, notes) VALUES ('new', ?, NULL)");
                        $stmt->execute([$tableNumber]);
                        return (int) $this->db->lastInsertId();
                    }
                    throw $e2;
                }
            }
            throw $e;
        }
    }

    /** Siparişi mutfağa gönder (taslaktan çıkar – mutfakta görünür) */
    public function setOrderSubmitted(int $orderId): bool
    {
        try {
            $stmt = $this->db->prepare("UPDATE orders SET submitted_at = CURRENT_TIMESTAMP WHERE id = ? AND (submitted_at IS NULL)");
            $stmt->execute([$orderId]);
            return $stmt->rowCount() > 0;
        } catch (\PDOException $e) {
            if (strpos($e->getMessage(), 'submitted_at') !== false || $e->getCode() === '42S22') {
                return true;
            }
            throw $e;
        }
    }

    /** Siparişe kalem ekle */
    public function addItemToOrder(int $orderId, int $productId, string $productName, float $unitPrice, int $quantity = 1): void
    {
        $order = $this->getOrderWithItems($orderId);
        if (!$order || !in_array($order['status'], ['new', 'preparing', 'ready'], true)) throw new \InvalidArgumentException('Sipariş ekleme kapalı.');
        foreach ($order['items'] as $item) {
            if ((int) $item['product_id'] === $productId) {
                $newQty = (int) $item['quantity'] + $quantity;
                $this->db->prepare("UPDATE order_items SET quantity = ?, unit_price = ? WHERE id = ?")->execute([$newQty, $unitPrice, $item['id']]);
                $this->recalcOrderTotal($orderId);
                return;
            }
        }
        $this->db->prepare("INSERT INTO order_items (order_id, product_id, product_name, quantity, unit_price) VALUES (?, ?, ?, ?, ?)")->execute([$orderId, $productId, $productName, $quantity, $unitPrice]);
        $this->recalcOrderTotal($orderId);
    }

    /** Kalem miktarını değiştir; 0 olursa sil */
    public function updateOrderItemQuantity(int $itemId, int $delta): bool
    {
        $stmt = $this->db->prepare("SELECT * FROM order_items WHERE id = ?");
        $stmt->execute([$itemId]);
        $item = $stmt->fetch();
        if (!$item) return false;
        $orderId = (int) $item['order_id'];
        $newQty = (int) $item['quantity'] + $delta;
        if ($newQty < 1) {
            $this->db->prepare("DELETE FROM order_items WHERE id = ?")->execute([$itemId]);
            $this->recalcOrderTotal($orderId);
            return true;
        }
        $this->db->prepare("UPDATE order_items SET quantity = ? WHERE id = ?")->execute([$newQty, $itemId]);
        $this->recalcOrderTotal($orderId);
        return true;
    }

    /** Kalem sil */
    public function removeOrderItem(int $itemId): bool
    {
        $stmt = $this->db->prepare("SELECT order_id FROM order_items WHERE id = ?");
        $stmt->execute([$itemId]);
        $row = $stmt->fetch();
        if (!$row) return false;
        $this->db->prepare("DELETE FROM order_items WHERE id = ?")->execute([$itemId]);
        $this->recalcOrderTotal((int) $row['order_id']);
        return true;
    }

    /** Hesabı kapat */
    public function closeOrder(int $orderId): bool
    {
        try {
            $stmt = $this->db->prepare("UPDATE orders SET status = 'paid', closed_at = CURRENT_TIMESTAMP WHERE id = ? AND status IN ('new', 'preparing', 'ready', 'delivered')");
            $stmt->execute([$orderId]);
            return $stmt->rowCount() > 0;
        } catch (\PDOException $e) {
            if (strpos($e->getMessage(), 'closed_at') !== false) {
                $stmt = $this->db->prepare("UPDATE orders SET status = 'paid' WHERE id = ? AND status IN ('new', 'preparing', 'ready', 'delivered')");
                $stmt->execute([$orderId]);
                return $stmt->rowCount() > 0;
            }
            throw $e;
        }
    }

    /** Ödeme alındığında masadaki tüm siparişleri kapat – masa tekrar yeni gibi olsun */
    public function closeAllOrdersForTable(string $tableNumber): int
    {
        $tableNumber = trim($tableNumber);
        if ($tableNumber === '') return 0;
        try {
            $stmt = $this->db->prepare("UPDATE orders SET status = 'paid', closed_at = CURRENT_TIMESTAMP WHERE table_number = ? AND status IN ('new', 'preparing', 'ready')");
            $stmt->execute([$tableNumber]);
            return $stmt->rowCount();
        } catch (\PDOException $e) {
            if (strpos($e->getMessage(), 'closed_at') !== false) {
                $stmt = $this->db->prepare("UPDATE orders SET status = 'paid' WHERE table_number = ? AND status IN ('new', 'preparing', 'ready', 'delivered')");
                $stmt->execute([$tableNumber]);
                return $stmt->rowCount();
            }
            throw $e;
        }
    }

    /** Sipariş oluştur. $items = [ ['product_id' => 1, 'product_name' => '...', 'quantity' => 1, 'unit_price' => 35.00], ... ]’*/
    public function createOrder(array $items, ?string $tableNumber = null, ?int $tableId = null, ?string $notes = null): int
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("INSERT INTO orders (status, table_number, notes) VALUES ('new', ?, ?)");
            $stmt->execute([$tableNumber, $notes ?? null]);
            $orderId = (int) $this->db->lastInsertId();
            $itemStmt = $this->db->prepare("
                INSERT INTO order_items (order_id, product_id, product_name, quantity, unit_price)
                VALUES (?, ?, ?, ?, ?)
            ");
            foreach ($items as $item) {
                $itemStmt->execute([
                    $orderId,
                    $item['product_id'] ?? null,
                    $item['product_name'],
                    (int) ($item['quantity'] ?? 1),
                    (float) $item['unit_price']
                ]);
            }
            $this->recalcOrderTotal($orderId);
            $this->db->commit();
            return $orderId;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Duruma göre siparişleri getir. $submittedOnly true ise sadece mutfağa gönderilmiş (submitted_at dolu) siparişler */
    public function getOrdersByStatus(string $status, bool $includeCancelled = false, bool $submittedOnly = false): array
    {
        $sql = "SELECT * FROM orders WHERE status = ?";
        if ($submittedOnly) {
            $sql .= " AND submitted_at IS NOT NULL";
        }
        $sql .= " ORDER BY created_at DESC";
        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute([$status]);
        } catch (\PDOException $e) {
            if ($submittedOnly && (strpos($e->getMessage(), 'submitted_at') !== false || $e->getCode() === '42S22')) {
                $stmt = $this->db->prepare("SELECT * FROM orders WHERE status = ? ORDER BY created_at DESC");
                $stmt->execute([$status]);
            } else {
                throw $e;
            }
        }
        $orders = $stmt->fetchAll();
        foreach ($orders as &$order) {
            $order['items'] = $this->getOrderItems((int) $order['id']);
        }
        return $orders;
    }

    /** Tek sipariş ve kalemleri */
    public function getOrderWithItems(int $orderId): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM orders WHERE id = ?");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) return null;
        $order['items'] = $this->getOrderItems($orderId);
        return $order;
    }

    public function getOrderItems(int $orderId): array
    {
        $stmt = $this->db->prepare("SELECT * FROM order_items WHERE order_id = ? ORDER BY id");
        $stmt->execute([$orderId]);
        return $stmt->fetchAll();
    }

    /** Birden fazla siparişin kalemlerini tek sorguda getirir (N+1 önlemi) */
    public function getOrderItemsBatch(array $orderIds): array
    {
        if (empty($orderIds)) return [];
        $orderIds = array_values(array_unique(array_map('intval', $orderIds)));
        $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
        $stmt = $this->db->prepare("SELECT * FROM order_items WHERE order_id IN ($placeholders) ORDER BY order_id, id");
        $stmt->execute($orderIds);
        $rows = $stmt->fetchAll();
        $byOrder = [];
        foreach ($orderIds as $id) $byOrder[$id] = [];
        foreach ($rows as $r) $byOrder[(int)$r['order_id']][] = $r;
        return $byOrder;
    }

    /** Durum güncelle: new -> preparing -> ready/delivered; paid/cancelled */
    public function updateStatus(int $orderId, string $newStatus): bool
    {
        $allowed = ['new', 'preparing', 'ready', 'delivered', 'paid', 'cancelled'];
        if (!in_array($newStatus, $allowed)) return false;
        $stmt = $this->db->prepare("UPDATE orders SET status = ? WHERE id = ?");
        $stmt->execute([$newStatus, $orderId]);
        return $stmt->rowCount() > 0;
    }

    /** Belirtilen masanın mutfağa gönderilmemiş (taslak) siparişlerini iptal eder. Ödeme al listesinde hayalet masa çıkmasını önler. */
    public function cancelDraftOrdersForTable(string $tableNumber): int
    {
        $tableNumber = trim($tableNumber);
        if ($tableNumber === '') return 0;
        try {
            $stmt = $this->db->prepare("UPDATE orders SET status = 'cancelled' WHERE table_number = ? AND status = 'new' AND submitted_at IS NULL");
            $stmt->execute([$tableNumber]);
            return $stmt->rowCount();
        } catch (\PDOException $e) {
            if (strpos($e->getMessage(), 'submitted_at') !== false || $e->getCode() === '42S22') {
                $stmt = $this->db->prepare("UPDATE orders SET status = 'cancelled' WHERE table_number = ? AND status = 'new'");
                $stmt->execute([$tableNumber]);
                return $stmt->rowCount();
            }
            throw $e;
        }
    }

    /** Yeni, hazırlanıyor ve teslim edilmiş siparişleri getir – sadece mutfağa gönderilmiş olanlar; masa numarasına göre sıralı */
    public function getOrdersForKitchen(): array
    {
        $new = $this->getOrdersByStatus('new', false, true);
        $preparing = $this->getOrdersByStatus('preparing', false, true);
        $ready = $this->getLastDeliveredOrders(5);
        $sortByTable = function ($a, $b) {
            $tn = strnatcasecmp(trim((string)($a['table_number'] ?? '')), trim((string)($b['table_number'] ?? '')));
            if ($tn !== 0) return $tn;
            $ca = strtotime($a['created_at'] ?? '0');
            $cb = strtotime($b['created_at'] ?? '0');
            return $cb - $ca;
        };
        usort($new, $sortByTable);
        usort($preparing, $sortByTable);
        usort($ready, $sortByTable);
        return ['new' => $new, 'preparing' => $preparing, 'ready' => $ready];
    }

    /** Teslim edildi sütunu için: son N sipariş (ready/delivered), güncelleme tarihine göre en yeni üstte */
    public function getLastDeliveredOrders(int $limit = 5): array
    {
        $limit = max(1, min(50, (int) $limit));
        $stmt = $this->db->prepare("
            SELECT * FROM orders
            WHERE status IN ('ready', 'delivered')
            ORDER BY updated_at DESC, created_at DESC
            LIMIT " . $limit
        );
        $stmt->execute();
        $orders = $stmt->fetchAll();
        foreach ($orders as &$order) {
            $order['items'] = $this->getOrderItems((int) $order['id']);
        }
        return $orders;
    }

    /** Geçmiş teslim edilen siparişler (ready, paid, delivered) – mutfak Faturalar / aylık rapor için */
    public function getDeliveredOrders(int $limit = 50): array
    {
        $limit = max(1, min(200, (int) $limit));
        $stmt = $this->db->prepare("
            SELECT * FROM orders
            WHERE status IN ('ready', 'paid', 'delivered')
            ORDER BY updated_at DESC, created_at DESC
            LIMIT " . $limit
        );
        $stmt->execute();
        $orders = $stmt->fetchAll();
        foreach ($orders as &$order) {
            $order['items'] = $this->getOrderItems((int) $order['id']);
        }
        return $orders;
    }

    /** Mutfak için: siparişleri masaya göre grupla */
    public function getOrdersForKitchenGroupedByTable(): array
    {
        $stmt = $this->db->query("
            SELECT * FROM orders
            WHERE status IN ('new', 'preparing', 'ready')
            ORDER BY created_at DESC
        ");
        $rows = $stmt->fetchAll();
        $byTable = [];
        foreach ($rows as $row) {
            $tableKey = trim((string)($row['table_number'] ?? ''));
            if ($tableKey === '') {
                $tableKey = '—';
            }
            if (!isset($byTable[$tableKey])) {
                $byTable[$tableKey] = ['table_number' => $tableKey, 'orders' => []];
            }
            $order = $row;
            $order['items'] = $this->getOrderItems((int)$order['id']);
            $byTable[$tableKey]['orders'][] = $order;
        }
        uksort($byTable, function ($a, $b) {
            if ($a === '—') return 1;
            if ($b === '—') return -1;
            if (is_numeric($a) && is_numeric($b)) return (int)$a - (int)$b;
            return strnatcasecmp($a, $b);
        });
        return array_values($byTable);
    }

    /** Sipariş geçmişi: iptal, ready ve paid (fatura/rapor için) */
    public function getOrderHistory(int $limit = 100): array
    {
        $limit = (int) $limit;
        $stmt = $this->db->query("
            SELECT * FROM orders
            WHERE status IN ('cancelled', 'ready', 'paid')
            ORDER BY updated_at DESC, created_at DESC
            LIMIT " . $limit
        );
        $orders = $stmt->fetchAll();
        foreach ($orders as &$order) {
            $order['items'] = $this->getOrderItems((int) $order['id']);
        }
        return $orders;
    }

    /** Tüm siparişler (admin fatura için) */
    public function getAllOrders(int $limit = 200): array
    {
        $limit = (int) $limit;
        $stmt = $this->db->query("
            SELECT * FROM orders
            ORDER BY created_at DESC
            LIMIT " . $limit
        );
        $orders = $stmt->fetchAll();
        foreach ($orders as &$order) {
            $order['items'] = $this->getOrderItems((int) $order['id']);
        }
        return $orders;
    }

    /** Aktif masalar: sipariş durumuna göre (new, preparing, ready). Sadece mutfağa gönderilmiş (submitted_at dolu) ve en az bir kalemi olan siparişler; taslak/boş listelenmez. */
    public function getActiveTablesWithOrderStatus(): array
    {
        $sql = "
            SELECT o.table_number, o.status, COUNT(DISTINCT o.id) AS cnt
            FROM orders o
            INNER JOIN order_items oi ON oi.order_id = o.id AND oi.quantity > 0
            WHERE o.table_number IS NOT NULL AND TRIM(o.table_number) != '' AND o.status IN ('new', 'preparing', 'ready')
            AND (o.submitted_at IS NOT NULL)
            GROUP BY o.table_number, o.status
        ";
        try {
            $stmt = $this->db->query($sql);
        } catch (\PDOException $e) {
            if (strpos($e->getMessage(), 'submitted_at') !== false || $e->getCode() === '42S22') {
                $stmt = $this->db->query("
                    SELECT o.table_number, o.status, COUNT(DISTINCT o.id) AS cnt
                    FROM orders o
                    INNER JOIN order_items oi ON oi.order_id = o.id AND oi.quantity > 0
                    WHERE o.table_number IS NOT NULL AND TRIM(o.table_number) != '' AND o.status IN ('new', 'preparing', 'ready')
                    GROUP BY o.table_number, o.status
                ");
            } else {
                throw $e;
            }
        }
        $rows = $stmt->fetchAll();
        $byTable = [];
        foreach ($rows as $r) {
            $tn = trim((string) $r['table_number']);
            if ($tn === '') continue;
            if (!isset($byTable[$tn])) {
                $byTable[$tn] = ['table_number' => $tn, 'new' => 0, 'preparing' => 0, 'ready' => 0];
            }
            $byTable[$tn][$r['status']] = (int) $r['cnt'];
        }
        $out = [];
        $order = ['new' => 1, 'preparing' => 2, 'ready' => 3];
        foreach ($byTable as $tn => $counts) {
            $status = 'ready';
            if ($counts['new'] > 0) $status = 'new';
            elseif ($counts['preparing'] > 0) $status = 'preparing';
            $out[] = [
                'table_number' => $tn,
                'new_count' => $counts['new'],
                'preparing_count' => $counts['preparing'],
                'ready_count' => $counts['ready'],
                'status' => $status,
            ];
        }
        usort($out, function ($a, $b) use ($order) {
            $oa = $order[$a['status']] ?? 9;
            $ob = $order[$b['status']] ?? 9;
            if ($oa !== $ob) return $oa - $ob;
            return strnatcasecmp($a['table_number'], $b['table_number']);
        });
        return $out;
    }

    /** Masa durumu: boş / aktif sipariş var (garson paneli için) */
    public function getTableStatus(int $tableId): string
    {
        $order = $this->getActiveOrderByTableId($tableId);
        return $order ? 'active' : 'empty';
    }

    /** En az bir siparişi olan masa numaraları (QR bağlanmış / dolu masalar için) */
    public function getTableNumbersWithOrders(): array
    {
        try {
            $stmt = $this->db->query("
                SELECT DISTINCT TRIM(table_number) AS table_number
                FROM orders
                WHERE table_number IS NOT NULL AND TRIM(table_number) != ''
            ");
            return array_map(fn($r) => trim((string) $r['table_number']), $stmt->fetchAll());
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Masanın teslim edilen siparişlerinin toplam tutarı (status ready veya delivered). */
    public function getDeliveredTotalByTable(string $tableNumber): float
    {
        $tableNumber = trim($tableNumber);
        if ($tableNumber === '') return 0.0;
        try {
            $stmt = $this->db->prepare("
                SELECT COALESCE(SUM(total), 0) AS total
                FROM orders
                WHERE table_number = ? AND status IN ('ready', 'delivered')
            ");
            $stmt->execute([$tableNumber]);
            $row = $stmt->fetch();
            return (float) ($row['total'] ?? 0);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /** Masaya göre son siparişler (menü sayfasında durum göstermek için) – masa numarasına göre filtrelenir, tarihe göre sıralı */
    public function getOrdersByTableNumber(string $tableNumber, int $limit = 10): array
    {
        $tableNumber = trim($tableNumber);
        if ($tableNumber === '') return [];
        $limit = max(1, min(50, (int) $limit));
        $stmt = $this->db->prepare("
            SELECT * FROM orders
            WHERE table_number = ?
            ORDER BY created_at DESC
            LIMIT " . $limit
        );
        $stmt->execute([$tableNumber]);
        $orders = $stmt->fetchAll();
        foreach ($orders as &$order) {
            $order['items'] = $this->getOrderItems((int) $order['id']);
        }
        return $orders;
    }
}
