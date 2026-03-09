<?php
/**
 * Sepete ekle (AJAX) – masa seçiliyse aktif siparişe ekler, değilse session'a ekler. JSON döner.
 */
session_start();
require_once __DIR__ . '/../app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['add_to_cart'])) {
    echo json_encode(['ok' => false]);
    exit;
}

$productId = (int) ($_POST['product_id'] ?? 0);
$name = trim($_POST['product_name'] ?? '');
$price = (float) ($_POST['product_price'] ?? 0);
$qty = (int) ($_POST['quantity'] ?? 1);

if (!$productId || !$name || $qty < 1) {
    echo json_encode(['ok' => false]);
    exit;
}

$tableId = isset($_SESSION['menu_table_id']) ? (int) $_SESSION['menu_table_id'] : null;
$tableNumber = $_SESSION['menu_table'] ?? null;

if ($tableId && $tableNumber !== null && $tableNumber !== '') {
    try {
        $orderService = new \App\Services\OrderService();
        $orderId = $orderService->getOrCreateActiveOrderForTable($tableId, (string) $tableNumber);
        $orderService->addItemToOrder($orderId, $productId, $name, $price, $qty);
        $order = $orderService->getOrderWithItems($orderId);
        $cartCount = array_sum(array_map(fn($i) => (int)$i['quantity'], $order['items']));
        $cartTotal = (float) ($order['total'] ?? 0);
        if ($cartTotal == 0 && !empty($order['items'])) {
            foreach ($order['items'] as $i) {
                $cartTotal += (float)$i['unit_price'] * (int)$i['quantity'];
            }
        }
        $cartItems = array_map(fn($i) => ['product_name' => $i['product_name'], 'quantity' => (int)$i['quantity']], $order['items']);
        echo json_encode([
            'ok' => true,
            'cart_count' => (int) $cartCount,
            'cart_total' => round($cartTotal, 2),
            'cart_items' => $cartItems,
        ]);
    } catch (\Throwable $e) {
        echo json_encode(['ok' => false]);
    }
    exit;
}

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}
$found = false;
foreach ($_SESSION['cart'] as &$item) {
    if ((int) $item['product_id'] === $productId) {
        $item['quantity'] += $qty;
        $found = true;
        break;
    }
}
if (!$found) {
    $_SESSION['cart'][] = [
        'product_id' => $productId,
        'product_name' => $name,
        'unit_price' => $price,
        'quantity' => $qty,
    ];
}

$cart = $_SESSION['cart'];
$cartCount = array_sum(array_column($cart, 'quantity'));
$cartTotal = 0;
foreach ($cart as $c) {
    $cartTotal += (float) $c['unit_price'] * (int) $c['quantity'];
}

$cartItems = array_map(fn($c) => ['product_name' => $c['product_name'], 'quantity' => (int)$c['quantity']], $cart);
echo json_encode([
    'ok' => true,
    'cart_count' => (int) $cartCount,
    'cart_total' => round($cartTotal, 2),
    'cart_items' => array_values($cartItems),
]);
