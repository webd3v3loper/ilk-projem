<?php
/**
 * Masaya göre sipariş listesi API – menü sayfasında sipariş durumu anlık güncelleme (polling).
 * Erişim: session (token veya garson masa seçimi ile atanmış menu_table) öncelikli; session yoksa GET table kullanılır.
 */
session_start();
require_once __DIR__ . '/../app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$tableNumber = '';
if (isset($_SESSION['menu_table']) && $_SESSION['menu_table'] !== null && $_SESSION['menu_table'] !== '') {
    $tableNumber = trim((string) $_SESSION['menu_table']);
} elseif (isset($_GET['table'])) {
    $tableNumber = trim((string) $_GET['table']);
}
if ($tableNumber === '') {
    echo json_encode(['orders' => [], 'table_number' => null]);
    exit;
}

use App\Services\OrderService;

$orderService = new OrderService();
$orders = $orderService->getOrdersByTableNumber($tableNumber, 10);
$deliveredTotal = $orderService->getDeliveredTotalByTable($tableNumber);

// Masa sepeti (taslak sipariş) – telefonda admin/garson eklediğinde anlık düşsün
$activeOrder = $orderService->getActiveOrderByTableNumber($tableNumber);
$cartItems = [];
$cartCount = 0;
$cartTotal = 0.0;
if ($activeOrder && !empty($activeOrder['items'])) {
    foreach ($activeOrder['items'] as $row) {
        $qty = (int) ($row['quantity'] ?? 0);
        $price = (float) ($row['unit_price'] ?? 0);
        $cartItems[] = [
            'product_name' => $row['product_name'] ?? $row['name'] ?? '',
            'quantity'     => $qty,
            'unit_price'   => $price,
        ];
        $cartCount += $qty;
        $cartTotal += $price * $qty;
    }
}

$labels = [
    'new'       => 'Yeni sipariş',
    'preparing' => 'Hazırlanıyor',
    'ready'     => 'Teslim edildi',
    'delivered' => 'Teslim edildi',
    'paid'      => 'Ödendi',
    'cancelled' => 'İptal edildi',
];

$out = [];
foreach ($orders as $ord) {
    $status = $ord['status'] ?? 'new';
    if ($status === 'paid') continue;
    $itemCount = array_sum(array_map(fn($i) => (int)($i['quantity'] ?? 0), $ord['items'] ?? []));
    $out[] = [
        'id'          => (int) $ord['id'],
        'status'      => $status,
        'label'       => $labels[$status] ?? $status,
        'created_at'  => $ord['created_at'] ?? null,
        'items_count' => $itemCount,
    ];
}
echo json_encode([
    'orders'         => $out,
    'table_number'   => $tableNumber,
    'delivered_total'=> round($deliveredTotal, 2),
    'cart_items'     => $cartItems,
    'cart_count'     => $cartCount,
    'cart_total'     => round($cartTotal, 2),
]);
