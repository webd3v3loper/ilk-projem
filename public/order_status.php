<?php
/**
 * Sipariş durumu API – müşteri ekranında anlık güncelleme için.
 * Sadece oturumdaki son sipariş (last_order_id) için durum döner.
 */
session_start();
require_once __DIR__ . '/../app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$orderId = isset($_GET['order_id']) ? (int) $_GET['order_id'] : 0;
$currentTable = isset($_SESSION['menu_table']) && $_SESSION['menu_table'] !== '' ? trim((string) $_SESSION['menu_table']) : null;
if ($currentTable !== null && isset($_SESSION['customer_order_ids_by_table'][$currentTable]) && is_array($_SESSION['customer_order_ids_by_table'][$currentTable])) {
    $allowedIds = array_map('intval', $_SESSION['customer_order_ids_by_table'][$currentTable]);
} else {
    $allowedIds = isset($_SESSION['customer_order_ids']) && is_array($_SESSION['customer_order_ids'])
        ? array_map('intval', $_SESSION['customer_order_ids'])
        : (isset($_SESSION['last_order_id']) ? [(int) $_SESSION['last_order_id']] : []);
}

if ($orderId < 1 || !in_array($orderId, $allowedIds, true)) {
    http_response_code(404);
    echo json_encode(['error' => 'not_found']);
    exit;
}

use App\Services\OrderService;

$orderService = new OrderService();
$order = $orderService->getOrderWithItems($orderId);
if (!$order) {
    http_response_code(404);
    echo json_encode(['error' => 'not_found']);
    exit;
}

$labels = [
    'new'        => 'Yeni sipariş',
    'preparing'  => 'Hazırlanıyor',
    'ready'      => 'Teslim edildi',
    'delivered'  => 'Teslim edildi',
    'paid'       => 'Ödendi',
    'cancelled'  => 'İptal edildi',
];
$status = $order['status'] ?? 'new';
$items = $order['items'] ?? [];
$itemsCount = array_sum(array_column($items, 'quantity'));
echo json_encode([
    'order_id'    => (int) $order['id'],
    'status'      => $status,
    'label'       => $labels[$status] ?? $status,
    'items_count' => (int) $itemsCount,
]);
