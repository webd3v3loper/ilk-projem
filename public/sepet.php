<?php
declare(strict_types=1);

require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/core/Database.php';
require __DIR__ . '/../app/services/ProductService.php';
require __DIR__ . '/../app/services/SepetService.php';
require __DIR__ . '/../app/services/TableService.php';

session_start();

$pdo = Database::getInstance();

$productService = new ProductService($pdo);
$sepetService   = new SepetService();
$tableService   = new TableService($pdo);

$token = $_GET['token'] ?? '';
if (!$token) {
    die("Token yok.");
}

$table = $tableService->findByToken($token);
if (!$table) {
    die("Geçersiz masa.");
}

$cart     = $sepetService->all($token);
$products = $productService->getActiveProducts();

/* ================= SIPARIŞ OLUŞTUR ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order'])) {

    if (!$cart) {
        die("Sepet boş.");
    }

    try {

        $pdo->beginTransaction();

        // 1️⃣ orders tablosuna ekle
        $stmt = $pdo->prepare("
            INSERT INTO orders (table_id, status)
            VALUES (?, 'new')
        ");
        $stmt->execute([$table['id']]);

        $orderId = (int)$pdo->lastInsertId();

        // 2️⃣ order_items ekle
        $stmtItem = $pdo->prepare("
            INSERT INTO order_items (order_id, product_id, qty, unit_price)
            VALUES (?, ?, ?, ?)
        ");

        foreach ($products as $product) {

            $pid = $product['id'];

            if (!isset($cart[$pid])) continue;

            $qty = (int)$cart[$pid];

            $stmtItem->execute([
                $orderId,
                $pid,
                $qty,
                $product['price']
            ]);
        }

        $pdo->commit();

        $_SESSION['last_order_id'] = $orderId;

        // ✅ TOKEN BAZLI CLEAR
        $sepetService->clear($token);

        header("Location: siparis_alindi.php?token=" . urlencode($token));
        exit;

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        die("Sipariş oluşturulamadı.");
    }
}

$total = 0;
?>