<?php
session_start();
require_once __DIR__ . '/../app/bootstrap.php';

use App\Services\OrderService;

$tableNumber = $_SESSION['menu_table'] ?? null;
$tableId = isset($_SESSION['menu_table_id']) ? (int) $_SESSION['menu_table_id'] : null;
$orderService = new OrderService();

// Masa seçiliyse sepet = aktif sipariş (önce table_id, yoksa table_number ile bul)
$activeOrder = null;
if ($tableId) {
    $activeOrder = $orderService->getActiveOrderByTableId($tableId);
}
if (!$activeOrder && $tableNumber !== null && $tableNumber !== '') {
    $activeOrder = $orderService->getActiveOrderByTableNumber(trim((string) $tableNumber));
}
if ($activeOrder) {
    $cart = $activeOrder['items'];
    $cartOrderId = (int) $activeOrder['id'];
} else {
    $cart = $_SESSION['cart'] ?? [];
    $cartOrderId = null;
}

if (!$tableNumber && !$tableId) {
    header('Location: index.php');
    exit;
}
if (empty($cart)) {
    header('Location: index.php');
    exit;
}

$fromActiveOrder = (bool) $cartOrderId;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($fromActiveOrder && isset($_POST['item_remove']) && isset($_POST['item_id'])) {
        $orderService->removeOrderItem((int) $_POST['item_id']);
        header('Location: checkout.php');
        exit;
    }
    if ($fromActiveOrder && isset($_POST['item_change']) && isset($_POST['item_id']) && isset($_POST['delta'])) {
        $orderService->updateOrderItemQuantity((int) $_POST['item_id'], (int) $_POST['delta']);
        header('Location: checkout.php');
        exit;
    }
    if (!$fromActiveOrder && isset($_POST['cart_remove']) && isset($_POST['product_id'])) {
        $pid = (int) $_POST['product_id'];
        $_SESSION['cart'] = array_values(array_filter($_SESSION['cart'] ?? [], fn($c) => (int)$c['product_id'] !== $pid));
        header('Location: checkout.php');
        exit;
    }
    if (!$fromActiveOrder && isset($_POST['cart_change']) && isset($_POST['product_id']) && isset($_POST['delta'])) {
        $pid = (int) $_POST['product_id'];
        $delta = (int) $_POST['delta'];
        foreach ($_SESSION['cart'] as $i => $c) {
            if ((int)$c['product_id'] === $pid) {
                $newQty = (int)$c['quantity'] + $delta;
                if ($newQty < 1) {
                    array_splice($_SESSION['cart'], $i, 1);
                } else {
                    $_SESSION['cart'][$i]['quantity'] = $newQty;
                }
                break;
            }
        }
        header('Location: checkout.php');
        exit;
    }
    if (isset($_POST['place_order'])) {
        if ($fromActiveOrder) {
            $orderService->setOrderSubmitted($cartOrderId);
            $_SESSION['last_order_id'] = $cartOrderId;
            $tableKey = trim((string) $tableNumber);
            if (!isset($_SESSION['customer_order_ids_by_table'])) $_SESSION['customer_order_ids_by_table'] = [];
            if (!isset($_SESSION['customer_order_ids_by_table'][$tableKey])) $_SESSION['customer_order_ids_by_table'][$tableKey] = [];
            array_unshift($_SESSION['customer_order_ids_by_table'][$tableKey], $cartOrderId);
            $_SESSION['customer_order_ids_by_table'][$tableKey] = array_slice(array_unique(array_map('intval', $_SESSION['customer_order_ids_by_table'][$tableKey])), 0, 10);
            header('Location: order_thanks.php');
            exit;
        }
        $items = [];
        foreach ($cart as $c) {
            $items[] = [
                'product_id' => (int)$c['product_id'],
                'product_name' => $c['product_name'],
                'quantity' => (int)$c['quantity'],
                'unit_price' => (float)$c['unit_price'],
            ];
        }
        $orderId = $orderService->createOrder($items, $tableNumber, $tableId);
        $_SESSION['cart'] = [];
        $_SESSION['last_order_id'] = $orderId;
        $tableKey = $tableNumber !== null && $tableNumber !== '' ? trim((string) $tableNumber) : '—';
        if (!isset($_SESSION['customer_order_ids_by_table'])) $_SESSION['customer_order_ids_by_table'] = [];
        if (!isset($_SESSION['customer_order_ids_by_table'][$tableKey])) $_SESSION['customer_order_ids_by_table'][$tableKey] = [];
        array_unshift($_SESSION['customer_order_ids_by_table'][$tableKey], $orderId);
        $_SESSION['customer_order_ids_by_table'][$tableKey] = array_slice(array_unique(array_map('intval', $_SESSION['customer_order_ids_by_table'][$tableKey])), 0, 10);
        header('Location: order_thanks.php');
        exit;
    }
}

$activeOrder = null;
if ($tableId) $activeOrder = $orderService->getActiveOrderByTableId($tableId);
if (!$activeOrder && $tableNumber !== null && $tableNumber !== '') $activeOrder = $orderService->getActiveOrderByTableNumber(trim((string) $tableNumber));
$cart = $activeOrder ? $activeOrder['items'] : ($_SESSION['cart'] ?? []);
$cartOrderId = $activeOrder ? (int) $activeOrder['id'] : null;
$cartTotal = 0;
foreach ($cart as $c) {
    $cartTotal += (float)($c['unit_price'] ?? 0) * (int)($c['quantity'] ?? 0);
}
$siteName = SITE_NAME;
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0a0a0e">
    <title>Sipariş – <?= htmlspecialchars($siteName) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="assets/css/theme.css" rel="stylesheet">
    <style>
        :root {
            --checkout-safe-top: env(safe-area-inset-top, 0px);
            --checkout-safe-bottom: env(safe-area-inset-bottom, 0px);
            --checkout-safe-left: max(var(--safe-left, 0px), env(safe-area-inset-left, 0px));
            --checkout-safe-right: max(var(--safe-right, 0px), env(safe-area-inset-right, 0px));
        }
        * { -webkit-tap-highlight-color: transparent; }
        body {
            padding: 1.5rem;
            padding-top: calc(1.5rem + var(--checkout-safe-top));
            padding-bottom: calc(1.5rem + var(--checkout-safe-bottom));
            padding-left: calc(1.5rem + var(--checkout-safe-left));
            padding-right: calc(1.5rem + var(--checkout-safe-right));
            min-height: 100vh;
            box-sizing: border-box;
        }
        .wrap { max-width: 420px; margin: 0 auto; position: relative; }
        @media (min-width: 1024px) { .wrap { max-width: 520px; padding: 2rem; } }

        h1 { font-family: var(--font-serif); font-size: 1.4rem; margin-bottom: 0.5rem; color: var(--accent); }
        .table-badge { display: inline-block; padding: 0.35rem 0.75rem; background: var(--accent-dim); color: var(--accent); font-size: 0.85rem; margin-bottom: 1.25rem; border-radius: var(--radius-sm); }

        .cart-list { list-style: none; border-bottom: 1px solid var(--border); padding-bottom: 1rem; margin-bottom: 1rem; }
        .cart-item {
            display: flex; align-items: center; justify-content: space-between; gap: 0.75rem;
            padding: 0.85rem 0; border-bottom: 1px solid var(--border);
        }
        .cart-item:last-child { border-bottom: none; }
        .cart-item .info { flex: 1; min-width: 0; }
        .cart-item .name { font-size: 0.95rem; margin-bottom: 0.2rem; }
        .cart-item .price-line { font-size: 0.85rem; color: var(--accent); }
        .cart-item .controls { display: flex; align-items: center; gap: 0.35rem; flex-shrink: 0; }
        .cart-item .qty-btn {
            width: 2.25rem; height: 2.25rem; min-width: 44px; min-height: 44px;
            border: 1px solid var(--border); background: var(--bg-soft); color: var(--text);
            border-radius: 8px; font-size: 1.25rem; line-height: 1; cursor: pointer;
            display: inline-flex; align-items: center; justify-content: center;
        }
        .cart-item .qty-btn:hover { background: rgba(255,255,255,0.06); }
        .cart-item .qty-btn:active { transform: scale(0.96); }
        .cart-item .qty-btn:disabled { opacity: 0.4; cursor: not-allowed; }
        .cart-item .qty-num { min-width: 2rem; text-align: center; font-weight: 600; font-size: 1rem; }
        .cart-item .btn-remove {
            padding: 0.5rem 0.75rem; min-height: 44px;
            background: var(--error-bg); color: #ef9a9a; border: none; border-radius: 8px;
            font-size: 0.85rem; cursor: pointer; margin-left: 0.25rem;
            display: inline-flex; align-items: center; justify-content: center;
        }
        .cart-item .btn-remove:hover { background: rgba(198,40,40,0.35); }
        .cart-item .btn-remove:active { transform: scale(0.98); }

        .total { font-size: 1.1rem; font-weight: 600; color: var(--accent); margin-bottom: 1.25rem; }
        .btn {
            display: block; width: 100%; padding: 1rem;
            background: var(--accent); color: var(--bg); border: none; border-radius: var(--radius-sm);
            font-family: inherit; font-size: 1.05rem; font-weight: 600; cursor: pointer;
            min-height: 52px; transition: filter 0.15s ease;
        }
        .btn:hover { filter: brightness(1.1); }
        .btn:active { transform: scale(0.99); }
        a.back {
            display: inline-flex; align-items: center;
            margin-top: 1rem; padding: 0.5rem 0; min-height: 44px;
            font-size: 0.95rem; color: var(--text-muted); text-decoration: none;
        }
        a.back:hover { color: var(--accent); }

        /* Mobile: sticky bottom bar (total + CTA) */
        @media (max-width: 768px) {
            body { padding-bottom: 0; }
            .wrap { padding-bottom: 0; }
            .checkout-content { padding-bottom: 0.5rem; }
            .checkout-sticky {
                position: sticky; bottom: 0;
                padding: 1rem 0 calc(1rem + var(--checkout-safe-bottom)) 0;
                background: linear-gradient(to top, var(--bg) 90%, transparent);
                border-top: 1px solid var(--border);
            }
            .checkout-sticky .total { margin-bottom: 0.75rem; font-size: 1.15rem; }
            .checkout-sticky .btn { min-height: 56px; font-size: 1.1rem; }
        }
        @media (max-width: 480px) {
            body { padding: 1rem; padding-top: calc(1rem + var(--checkout-safe-top)); padding-left: calc(1rem + var(--checkout-safe-left)); padding-right: calc(1rem + var(--checkout-safe-right)); }
            .cart-item { flex-wrap: wrap; padding: 1rem 0; gap: 0.75rem; }
            .cart-item .info { flex: 1 1 100%; }
            .cart-item .controls {
                flex: 1 1 100%; justify-content: flex-start; gap: 0.5rem;
            }
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/body_bg.php'; ?>
    <div class="wrap theme-panel">
        <div class="checkout-content">
            <h1>Sipariş</h1>
            <span class="table-badge">Masa <?= htmlspecialchars($tableNumber) ?></span>

            <ul class="cart-list">
            <?php foreach ($cart as $c):
                $qty = (int)($c['quantity'] ?? 0);
                $lineTotal = (float)($c['unit_price'] ?? 0) * $qty;
                $itemId = isset($c['id']) ? (int)$c['id'] : null;
            ?>
            <li class="cart-item">
                <div class="info">
                    <div class="name"><?= htmlspecialchars($c['product_name'] ?? '') ?></div>
                    <div class="price-line"><?= number_format($lineTotal, 2, ',', '.') ?> ₺</div>
                </div>
                <div class="controls">
                    <?php if ($itemId): ?>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="item_change" value="1">
                        <input type="hidden" name="item_id" value="<?= $itemId ?>">
                        <input type="hidden" name="delta" value="-1">
                        <button type="submit" class="qty-btn" <?= $qty <= 1 ? 'disabled' : '' ?> title="Azalt">−</button>
                    </form>
                    <span class="qty-num"><?= $qty ?></span>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="item_change" value="1">
                        <input type="hidden" name="item_id" value="<?= $itemId ?>">
                        <input type="hidden" name="delta" value="1">
                        <button type="submit" class="qty-btn" title="Artır">+</button>
                    </form>
                    <form method="post" style="display:inline;" onsubmit="return confirm('Bu ürünü sepetten çıkarmak istiyor musunuz?');">
                        <input type="hidden" name="item_remove" value="1">
                        <input type="hidden" name="item_id" value="<?= $itemId ?>">
                        <button type="submit" class="btn-remove">Çıkar</button>
                    </form>
                    <?php else: ?>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="cart_change" value="1">
                        <input type="hidden" name="product_id" value="<?= (int)($c['product_id'] ?? 0) ?>">
                        <input type="hidden" name="delta" value="-1">
                        <button type="submit" class="qty-btn" <?= $qty <= 1 ? 'disabled' : '' ?> title="Azalt">−</button>
                    </form>
                    <span class="qty-num"><?= $qty ?></span>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="cart_change" value="1">
                        <input type="hidden" name="product_id" value="<?= (int)($c['product_id'] ?? 0) ?>">
                        <input type="hidden" name="delta" value="1">
                        <button type="submit" class="qty-btn" title="Artır">+</button>
                    </form>
                    <form method="post" style="display:inline;" onsubmit="return confirm('Bu ürünü sepetten çıkarmak istiyor musunuz?');">
                        <input type="hidden" name="cart_remove" value="1">
                        <input type="hidden" name="product_id" value="<?= (int)($c['product_id'] ?? 0) ?>">
                        <button type="submit" class="btn-remove">Çıkar</button>
                    </form>
                    <?php endif; ?>
                </div>
            </li>
            <?php endforeach; ?>
            </ul>
        </div>

        <?php if (empty($cart)): ?>
        <p style="color: var(--text-muted); margin-bottom: 1rem;">Sepetiniz boş.</p>
        <a href="index.php" class="back">← Menüye dön</a>
        <?php else: ?>
        <div class="checkout-sticky">
            <p class="total">Toplam: <?= number_format($cartTotal, 2, ',', '.') ?> ₺</p>
            <form method="post" id="place-order-form">
                <input type="hidden" name="place_order" value="1">
                <button type="submit" class="btn" id="place-order-btn"><?= $fromActiveOrder ? 'Siparişi gönder' : 'Sipariş al' ?></button>
            </form>
            <a href="index.php" class="back">← Menüye dön</a>
        </div>
        <script>
        document.getElementById('place-order-form') && document.getElementById('place-order-form').addEventListener('submit', function() {
            var btn = document.getElementById('place-order-btn');
            if (btn) { btn.disabled = true; btn.textContent = 'Gönderiliyor…'; }
        });
        </script>
        <?php endif; ?>
    </div>
</body>
</html>
