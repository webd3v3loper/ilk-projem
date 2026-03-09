<?php
/**
 * Garson – sipariş durumları (sadece görüntüleme). Onayla/iptal/teslim yok.
 */
session_start();
require_once __DIR__ . '/../app/bootstrap.php';

if (empty($_SESSION['waiter_id'])) {
    header('Location: waiter_login.php', true, 303);
    exit;
}

use App\Services\OrderService;

$orderService = new OrderService();
$groups = $orderService->getOrdersForKitchen();
$waiterName = $_SESSION['waiter_name'] ?? 'Garson';

function formatTime($str) {
    if (!$str) return '—';
    $t = strtotime($str);
    return $t ? date('H:i', $t) : $str;
}
function formatTable($tableNumber) {
    if ($tableNumber === null || $tableNumber === '') return 'Masa yok';
    $t = trim($tableNumber);
    if (ctype_digit($t) || is_numeric($t)) return 'Masa ' . $t;
    return $t;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0a0a0e">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta http-equiv="refresh" content="8">
    <title>Sipariş durumları – Garson</title>
    <link href="assets/css/theme.css" rel="stylesheet">
    <style>
        html { -webkit-text-size-adjust: 100%; }
        body {
            min-height: 100vh;
            min-height: 100dvh;
            padding: max(1.25rem, env(safe-area-inset-top)) max(1.25rem, env(safe-area-inset-right)) max(1.25rem, env(safe-area-inset-bottom)) max(1.25rem, env(safe-area-inset-left));
            background: var(--bg);
            color: var(--text);
            box-sizing: border-box;
        }
        .waiter-kitchen-wrap { max-width: 1200px; margin: 0 auto; }
        .waiter-kitchen-header {
            display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.75rem;
            margin-bottom: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--border);
        }
        .waiter-kitchen-header h1 { font-family: var(--font-serif); font-size: 1.35rem; margin: 0; color: var(--accent); }
        .waiter-kitchen-header .user { font-size: 0.9rem; color: var(--text-muted); }
        .waiter-kitchen-header .btn-back {
            display: inline-flex; align-items: center; justify-content: center;
            min-height: 44px; padding: 0.5rem 1rem;
            background: rgba(255,255,255,0.06); border: 1px solid var(--border); border-radius: var(--radius-sm);
            color: var(--text-muted); text-decoration: none; font-size: 0.9rem;
            -webkit-tap-highlight-color: transparent;
            touch-action: manipulation;
        }
        .waiter-kitchen-header .btn-back:hover { border-color: var(--accent); color: var(--accent); }
        .subtitle { color: var(--text-muted); font-size: 0.85rem; margin-bottom: 1.25rem; }
        .columns { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1.25rem; }
        @media (max-width: 900px) { .columns { grid-template-columns: 1fr; } }
        .column { background: var(--surface); border-radius: var(--radius); border: 1px solid var(--border); overflow: hidden; }
        .column-header { padding: 1rem 1.25rem; font-weight: 600; font-size: 0.95rem; border-bottom: 1px solid rgba(255,255,255,0.06); }
        .column.new .column-header { color: #ffb74d; }
        .column.preparing .column-header { color: #64b5f6; }
        .column.ready .column-header { color: #81c784; }
        .column-sub { font-weight: 400; font-size: 0.8rem; color: var(--text-muted); opacity: 0.9; }
        .column-list { padding: 0.75rem; max-height: 65vh; overflow-y: auto; -webkit-overflow-scrolling: touch; }
        .order-card { background: var(--surface2); border-radius: 8px; padding: 1rem; margin-bottom: 1rem; border: 1px solid rgba(255,255,255,0.04); }
        .order-card:last-child { margin-bottom: 0; }
        .order-card .order-meta { font-size: 0.8rem; color: var(--text-muted); margin-bottom: 0.5rem; }
        .order-card ul { list-style: none; margin: 0.5rem 0 0.75rem; padding-left: 0; font-size: 0.9rem; }
        .order-card ul li { padding: 0.2rem 0; }
        .order-card .total { font-weight: 600; margin-top: 0.5rem; padding-top: 0.5rem; border-top: 1px solid rgba(255,255,255,0.08); }
        .empty-col { text-align: center; padding: 2rem 1rem; color: var(--text-muted); font-size: 0.9rem; }
        @media (max-width: 768px) {
            body { padding-left: max(1rem, env(safe-area-inset-left)); padding-right: max(1rem, env(safe-area-inset-right)); padding-bottom: max(1.5rem, env(safe-area-inset-bottom)); }
            .waiter-kitchen-header h1 { font-size: 1.2rem; }
            .column-list { max-height: 50vh; }
        }
        @media (max-width: 480px) {
            body { padding-left: max(0.75rem, env(safe-area-inset-left)); padding-right: max(0.75rem, env(safe-area-inset-right)); }
            .column-header { padding: 0.85rem 1rem; font-size: 0.9rem; }
            .order-card { padding: 0.85rem; font-size: 0.9rem; }
        }
    </style>
</head>
<body>
    <div class="waiter-kitchen-wrap">
        <header class="waiter-kitchen-header">
            <div>
                <h1>Sipariş durumları</h1>
                <p class="user"><?= htmlspecialchars($waiterName) ?></p>
            </div>
            <a href="waiter.php" class="btn-back">← Paneline dön</a>
        </header>
        <p class="subtitle">Verilen siparişlerin durumunu görüntüleyin · Sayfa 8 saniyede bir yenilenir</p>

        <div class="columns">
            <div class="column new">
                <div class="column-header">Yeni sipariş</div>
                <div class="column-list">
                    <?php if (empty($groups['new'])): ?>
                    <div class="empty-col">Yeni sipariş yok</div>
                    <?php else: ?>
                    <?php foreach ($groups['new'] as $order):
                        $total = array_sum(array_map(fn($i) => (float)$i['unit_price'] * (int)$i['quantity'], $order['items']));
                    ?>
                    <div class="order-card">
                        <div class="order-meta">#<?= (int)$order['id'] ?> · <?= htmlspecialchars(formatTable($order['table_number'] ?? null)) ?> · <?= formatTime($order['created_at']) ?></div>
                        <?php if (!empty($order['notes'])): ?><div class="order-meta">Not: <?= htmlspecialchars($order['notes']) ?></div><?php endif; ?>
                        <ul>
                            <?php foreach ($order['items'] as $i): ?>
                            <li><?= (int)$i['quantity'] ?>× <?= htmlspecialchars($i['product_name']) ?> — <?= number_format((float)$i['unit_price'] * (int)$i['quantity'], 2, ',', '.') ?> ₺</li>
                            <?php endforeach; ?>
                        </ul>
                        <div class="total">Toplam: <?= number_format($total, 2, ',', '.') ?> ₺</div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="column preparing">
                <div class="column-header">Hazırlanıyor</div>
                <div class="column-list">
                    <?php if (empty($groups['preparing'])): ?>
                    <div class="empty-col">Sipariş yok</div>
                    <?php else: ?>
                    <?php foreach ($groups['preparing'] as $order):
                        $total = array_sum(array_map(fn($i) => (float)$i['unit_price'] * (int)$i['quantity'], $order['items']));
                    ?>
                    <div class="order-card">
                        <div class="order-meta">#<?= (int)$order['id'] ?> · <?= htmlspecialchars(formatTable($order['table_number'] ?? null)) ?> · <?= formatTime($order['created_at']) ?></div>
                        <?php if (!empty($order['notes'])): ?><div class="order-meta">Not: <?= htmlspecialchars($order['notes']) ?></div><?php endif; ?>
                        <ul>
                            <?php foreach ($order['items'] as $i): ?>
                            <li><?= (int)$i['quantity'] ?>× <?= htmlspecialchars($i['product_name']) ?> — <?= number_format((float)$i['unit_price'] * (int)$i['quantity'], 2, ',', '.') ?> ₺</li>
                            <?php endforeach; ?>
                        </ul>
                        <div class="total">Toplam: <?= number_format($total, 2, ',', '.') ?> ₺</div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="column ready">
                <div class="column-header">Teslim edildi <span class="column-sub">(son 5)</span></div>
                <div class="column-list">
                    <?php if (empty($groups['ready'])): ?>
                    <div class="empty-col">Henüz teslim edilen yok</div>
                    <?php else: ?>
                    <?php foreach ($groups['ready'] as $order):
                        $total = array_sum(array_map(fn($i) => (float)$i['unit_price'] * (int)$i['quantity'], $order['items']));
                        $deliveredAt = $order['updated_at'] ?? $order['created_at'] ?? null;
                    ?>
                    <div class="order-card">
                        <div class="order-meta">#<?= (int)$order['id'] ?> · <?= htmlspecialchars(formatTable($order['table_number'] ?? null)) ?> · Teslim: <?= formatTime($deliveredAt) ?></div>
                        <?php if (!empty($order['notes'])): ?><div class="order-meta">Not: <?= htmlspecialchars($order['notes']) ?></div><?php endif; ?>
                        <ul>
                            <?php foreach ($order['items'] as $i): ?>
                            <li><?= (int)$i['quantity'] ?>× <?= htmlspecialchars($i['product_name']) ?> — <?= number_format((float)$i['unit_price'] * (int)$i['quantity'], 2, ',', '.') ?> ₺</li>
                            <?php endforeach; ?>
                        </ul>
                        <div class="total">Toplam: <?= number_format($total, 2, ',', '.') ?> ₺</div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <script src="assets/js/notification-sound.js"></script>
    <script>
    (function() {
        var currentIds = <?= json_encode(array_map(function($o) { return (int)$o['id']; }, $groups['ready'] ?? [])) ?>;
        var key = 'waiter_kitchen_ready_ids';
        try {
            var prev = [];
            var stored = sessionStorage.getItem(key);
            if (stored) try { prev = JSON.parse(stored); } catch (e) {}
            var prevSet = {};
            for (var i = 0; i < prev.length; i++) prevSet[prev[i]] = true;
            var hasNew = false;
            for (var j = 0; j < currentIds.length; j++) {
                if (!prevSet[currentIds[j]]) { hasNew = true; break; }
            }
            if (hasNew && prev.length > 0 && typeof window.playNotificationSound === 'function') {
                setTimeout(function() { window.playNotificationSound(); }, 300);
            }
            sessionStorage.setItem(key, JSON.stringify(currentIds));
        } catch (e) {}
    })();
    </script>
</body>
</html>
