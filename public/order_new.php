<?php
/**
 * Yeni sipariş oluştur (mutfak / personel)
 */
require_once __DIR__ . '/../app/bootstrap.php';

use App\Services\MenuService;
use App\Services\OrderService;

$menuService = new MenuService();
$orderService = new OrderService();
$menu = $menuService->getPublicMenu();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tableNumber = trim($_POST['table_number'] ?? '') ?: null;
    $notes = trim($_POST['notes'] ?? '') ?: null;
    $items = [];
    foreach ($_POST['product_id'] ?? [] as $idx => $productId) {
        $productId = (int) $productId;
        $qty = (int) ($_POST['quantity'][$idx] ?? 0);
        if ($productId && $qty > 0) {
            $product = $menuService->getProductById($productId);
            if ($product) {
                $items[] = [
                    'product_id' => $productId,
                    'product_name' => $product['name'],
                    'quantity' => $qty,
                    'unit_price' => (float) $product['price'],
                ];
            }
        }
    }
    if (empty($items)) {
        $error = 'En az bir ürün seçin.';
    } else {
        $orderId = $orderService->createOrder($items, $tableNumber, $notes);
        header('Location: kitchen.php?created=' . $orderId);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0a0a0e">
    <title>Yeni sipariş – <?= htmlspecialchars(SITE_NAME) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="assets/css/theme.css" rel="stylesheet">
    <style>
        body { padding: 1.25rem; }
        .wrap { max-width: 600px; margin: 0 auto; }
        h1 { font-family: var(--font-serif); font-size: 1.35rem; margin-bottom: 1rem; color: var(--accent); }
        .alert { padding: 0.75rem 1rem; border-radius: var(--radius-sm); margin-bottom: 1rem; }
        .alert.error { background: var(--error-bg); color: #ef9a9a; border: 1px solid rgba(198,40,40,0.3); }
        label { display: block; font-size: 0.9rem; color: var(--text-muted); margin-bottom: 0.35rem; }
        input, select, textarea { width: 100%; padding: 0.65rem 0.85rem; border-radius: var(--radius-sm); border: 1px solid var(--border); background: var(--bg); color: var(--text); font-family: inherit; margin-bottom: 1rem; }
        .row { display: grid; grid-template-columns: 1fr 80px; gap: 0.75rem; align-items: end; margin-bottom: 0.75rem; }
        .row select { margin-bottom: 0; }
        .row input[type="number"] { margin-bottom: 0; }
        .cat-title { font-size: 0.95rem; font-weight: 600; margin: 1.25rem 0 0.5rem; color: var(--text-muted); }
        .btn { display: inline-block; padding: 0.65rem 1.25rem; background: var(--accent); color: var(--bg); border: none; border-radius: var(--radius-sm); font-family: inherit; font-weight: 600; cursor: pointer; transition: filter var(--transition); }
        .btn:hover { filter: brightness(1.1); }
        .mb { margin-bottom: 1rem; }
        @media (max-width: 480px) {
            body { padding: 1.25rem max(1rem, var(--safe-left)) 1.25rem max(1rem, var(--safe-right)); }
            .mb a { min-height: 44px; display: inline-flex; align-items: center; }
            .btn { min-height: 48px; padding: 0.75rem 1.25rem; }
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/body_bg.php'; ?>
    <div class="wrap theme-panel">
        <h1>Yeni sipariş</h1>
        <p class="mb"><a href="kitchen.php">← Mutfak paneline dön</a></p>
        <?php if ($error): ?><div class="alert error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <form method="post">
            <label>Masa / Müşteri no</label>
            <input type="text" name="table_number" placeholder="Örn: 5 veya Takeaway">
            <label>Not (isteğe bağlı)</label>
            <textarea name="notes" rows="2" placeholder="Özel istekler..."></textarea>

            <label class="cat-title">Ürünler</label>
            <?php foreach ($menu as $cat): ?>
            <div class="cat-title"><?= htmlspecialchars($cat['name']) ?></div>
            <?php foreach ($cat['products'] as $p): ?>
            <div class="row">
                <input type="hidden" name="product_id[]" value="<?= (int)$p['id'] ?>">
                <label style="grid-column:1; margin:0; display:flex; align-items:center;"><?= htmlspecialchars($p['name']) ?> — <?= number_format((float)$p['price'], 2, ',', '.') ?> ₺</label>
                <input type="number" name="quantity[]" min="0" value="0" placeholder="Adet">
            </div>
            <?php endforeach; ?>
            <?php endforeach; ?>
            <div style="margin-top:1.5rem;">
                <button type="submit" class="btn">Siparişi oluştur</button>
            </div>
        </form>
    </div>
</body>
</html>
