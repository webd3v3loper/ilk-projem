<?php
/**
 * Mutfak paneli – sipariş durumları: Yeni, Hazırlanıyor, Teslim edildi
 */
require_once __DIR__ . '/../app/bootstrap.php';

use App\Services\OrderService;
use App\Services\InvoiceService;

$orderService = new OrderService();
$invoiceService = new InvoiceService();
$message = isset($_GET['created']) ? 'Sipariş #' . (int)$_GET['created'] . ' oluşturuldu.' : '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $orderId = !empty($_POST['order_id']) ? (int) $_POST['order_id'] : 0;
    if ($orderId && $action === 'confirm') {
        $orderService->updateStatus($orderId, 'preparing');
        $message = 'Sipariş onaylandı, hazırlanıyor.';
    } elseif ($orderId && $action === 'cancel') {
        $orderService->updateStatus($orderId, 'cancelled');
        $message = 'Sipariş iptal edildi.';
    } elseif ($orderId && $action === 'deliver') {
        $orderService->updateStatus($orderId, 'ready');
        try {
            $invoiceService->createFromOrder($orderId);
        } catch (\Throwable $e) { /* fatura zaten varsa veya hata olursa devam et */ }
        $message = 'Sipariş teslim edildi olarak işaretlendi.';
    }
}

$groups = $orderService->getOrdersForKitchen();
$deliveredOrders = $orderService->getDeliveredOrders(50);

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

$monthNames = [1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan', 5 => 'Mayıs', 6 => 'Haziran', 7 => 'Temmuz', 8 => 'Ağustos', 9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık'];
$currentYear = (int) date('Y');
$currentMonth = (int) date('n');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0a0a0e">
    <meta http-equiv="refresh" content="15">
    <title>Mutfak Paneli – <?= htmlspecialchars(SITE_NAME) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="assets/css/theme.css" rel="stylesheet">
    <style>
        body { padding: 1.25rem; }
        .kitchen-wrap { max-width: 1200px; margin: 0 auto; }
        @media (min-width: 1024px) {
            body { padding: 2rem; }
            .kitchen-wrap { max-width: 1400px; }
            .columns { gap: 1.5rem; }
        }
        @media (min-width: 1280px) {
            .kitchen-wrap { max-width: 1520px; }
        }
        h1 { font-family: var(--font-serif); font-size: 1.5rem; margin-bottom: 0.35rem; color: var(--accent); }
        .subtitle { color: var(--text-muted); font-size: 0.9rem; margin-bottom: 1.25rem; }
        .alert { padding: 0.85rem 1rem; border-radius: var(--radius-sm); margin-bottom: 1rem; }
        .alert.success { background: var(--success-bg); color: #a5d6a7; border: 1px solid rgba(46,125,50,0.3); }
        .alert.error { background: var(--error-bg); color: #ef9a9a; border: 1px solid rgba(198,40,40,0.3); }
        @media (max-width: 768px) {
            body { padding-left: max(1.25rem, var(--safe-left)); padding-right: max(1.25rem, var(--safe-right)); padding-bottom: max(1.25rem, var(--safe-bottom)); }
        }
        @media (max-width: 480px) {
            body { padding: 1rem max(1rem, var(--safe-left)) max(1rem, var(--safe-bottom)) max(1rem, var(--safe-right)); }
            h1 { font-size: 1.35rem; }
            .column-list { padding: 0.5rem; max-height: 60vh; }
            .order-card { padding: 0.85rem; }
            .order-card .actions .btn { min-height: 44px; padding: 0.6rem 1rem; }
        }

        .columns {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1.25rem;
        }
        @media (max-width: 900px) {
            .columns { grid-template-columns: 1fr; }
        }
        .column {
            background: var(--surface);
            border-radius: var(--radius);
            border: 1px solid var(--border);
            overflow: hidden;
            box-shadow: var(--shadow);
        }
        .column-header {
            padding: 1rem 1.25rem;
            font-weight: 600;
            font-size: 0.95rem;
            border-bottom: 1px solid rgba(255,255,255,0.06);
        }
        .column.new .column-header { color: #ffb74d; }
        .column.preparing .column-header { color: #64b5f6; }
        .column.ready .column-header { color: #81c784; }
        .column-sub { font-weight: 400; font-size: 0.8rem; color: var(--text-muted); opacity: 0.9; }
        .column-list { padding: 0.75rem; max-height: 70vh; overflow-y: auto; }
        .order-card {
            background: var(--surface2);
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1rem;
            border: 1px solid rgba(255,255,255,0.04);
        }
        .order-card:last-child { margin-bottom: 0; }
        .order-card .order-meta { font-size: 0.8rem; color: var(--text-muted); margin-bottom: 0.5rem; }
        .order-card .order-meta strong { color: var(--text); }
        .order-card ul { list-style: none; margin: 0.5rem 0 0.75rem; padding-left: 0; font-size: 0.9rem; }
        .order-card ul li { padding: 0.2rem 0; }
        .order-card .total { font-weight: 600; margin-top: 0.5rem; padding-top: 0.5rem; border-top: 1px solid rgba(255,255,255,0.08); }
        .order-card .actions { display: flex; gap: 0.5rem; margin-top: 0.75rem; flex-wrap: wrap; }
        .btn {
            display: inline-block;
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 8px;
            font-family: inherit;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            text-align: center;
        }
        .btn-green { background: var(--green); color: #fff; }
        .btn-green:hover { background: var(--green-hover); }
        .btn-red { background: var(--red); color: #fff; }
        .btn-red:hover { background: var(--red-hover); }
        .btn-blue { background: var(--blue); color: #fff; }
        .btn-blue:hover { filter: brightness(1.1); }
        .empty-col { text-align: center; padding: 2rem 1rem; color: var(--text-muted); font-size: 0.9rem; }

        .faturalar-section { margin-top: 1.5rem; background: var(--surface); border-radius: var(--radius); border: 1px solid var(--border); overflow: hidden; box-shadow: var(--shadow); }
        .faturalar-section .section-header { padding: 1rem 1.25rem; font-weight: 600; font-size: 1rem; border-bottom: 1px solid rgba(255,255,255,0.06); color: var(--accent); }
        .faturalar-toggle { width: 100%; padding: 0.85rem 1.25rem; background: var(--surface2); border: none; border-bottom: 1px solid var(--border); cursor: pointer; text-align: left; font-family: inherit; font-size: 0.95rem; font-weight: 500; color: var(--text); display: flex; align-items: center; justify-content: space-between; }
        .faturalar-toggle:hover { background: rgba(255,255,255,0.05); }
        .faturalar-toggle .arrow { transition: transform 0.2s; }
        .faturalar-section.open .faturalar-toggle .arrow { transform: rotate(180deg); }
        .faturalar-body { display: none; padding: 1rem 1.25rem; max-height: 50vh; overflow-y: auto; }
        .faturalar-section.open .faturalar-body { display: block; }
        .delivered-list { list-style: none; margin: 0; padding: 0; }
        .delivered-list li { display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem 1rem; padding: 0.6rem 0; border-bottom: 1px solid rgba(255,255,255,0.06); font-size: 0.9rem; }
        .delivered-list li:last-child { border-bottom: none; }
        .delivered-list .order-num { font-weight: 600; color: var(--accent); }
        .delivered-list .order-total { margin-left: auto; }
        .delivered-list a.btn-link { font-size: 0.85rem; padding: 0.25rem 0.5rem; text-decoration: none; color: var(--accent); }
        .delivered-list a.btn-link:hover { text-decoration: underline; }
        .aylik-form { margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--border); }
        .aylik-form label { margin-right: 0.5rem; }
        .aylik-form select { padding: 0.4rem 0.6rem; border-radius: 6px; background: var(--surface2); color: var(--text); border: 1px solid var(--border); }
        .aylik-form .btn { margin-left: 0.5rem; }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/body_bg.php'; ?>
    <div class="kitchen-wrap theme-panel">
        <h1>Siparişler</h1>
        <p class="subtitle">Masa numarası ve anlık verilen siparişler · Sayfa 15 saniyede bir yenilenir · <a href="admin.php#faturalar" style="color: var(--accent);">Teslim edilen siparişler faturalara düşer, ödeme için Admin → Faturalar</a></p>

        <?php if ($message): ?><div class="alert success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <script id="kitchen-new-order-ids" type="application/json"><?= json_encode(array_map(function($o) { return (int)$o['id']; }, $groups['new'] ?? [])) ?></script>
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
                        <div class="actions">
                            <form method="post" style="display:inline;">
                                <input type="hidden" name="action" value="confirm">
                                <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                                <button type="submit" class="btn btn-green">Onayla</button>
                            </form>
                            <form method="post" style="display:inline;" onsubmit="return confirm('Bu siparişi iptal etmek istediğinize emin misiniz?');">
                                <input type="hidden" name="action" value="cancel">
                                <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                                <button type="submit" class="btn btn-red">İptal et</button>
                            </form>
                        </div>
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
                        <div class="actions">
                            <form method="post" style="display:inline;" onsubmit="return confirm('Teslim etmekten emin misiniz?');">
                                <input type="hidden" name="action" value="deliver">
                                <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                                <button type="submit" class="btn btn-blue">Teslim et</button>
                            </form>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="column ready">
                <div class="column-header">Teslim edildi <span class="column-sub">(son 5 sipariş)</span></div>
                <div class="column-list">
                    <?php if (empty($groups['ready'])): ?>
                    <div class="empty-col">Henüz teslim edilen yok</div>
                    <?php else: ?>
                    <?php foreach ($groups['ready'] as $order):
                        $total = array_sum(array_map(fn($i) => (float)$i['unit_price'] * (int)$i['quantity'], $order['items']));
                        $deliveredAt = $order['updated_at'] ?? $order['created_at'] ?? null;
                    ?>
                    <div class="order-card order-card-delivered">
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

        <div class="faturalar-section" id="faturalar-section">
            <div class="section-header">Faturalar</div>
            <button type="button" class="faturalar-toggle" id="faturalar-toggle" aria-expanded="false" aria-controls="faturalar-body">
                <span>Teslim edilen siparişler</span>
                <span class="arrow" aria-hidden="true">▼</span>
            </button>
            <div class="faturalar-body" id="faturalar-body">
                <?php if (empty($deliveredOrders)): ?>
                <p style="color: var(--text-muted); font-size: 0.9rem;">Henüz teslim edilmiş sipariş yok. Sipariş teslim edildiğinde burada listelenir ve fatura oluşur.</p>
                <?php else: ?>
                <ul class="delivered-list">
                    <?php foreach ($deliveredOrders as $ord):
                        $total = array_sum(array_map(fn($i) => (float)$i['unit_price'] * (int)$i['quantity'], $ord['items']));
                        $deliveredAt = $ord['updated_at'] ?? $ord['created_at'] ?? null;
                        $invoice = $invoiceService->getByOrderId((int)$ord['id']);
                    ?>
                    <li>
                        <span class="order-num">#<?= (int)$ord['id'] ?></span>
                        <span><?= htmlspecialchars(formatTable($ord['table_number'] ?? null)) ?></span>
                        <span style="color: var(--text-muted);"><?= $deliveredAt ? date('d.m.Y H:i', strtotime($deliveredAt)) : '—' ?></span>
                        <span class="order-total"><?= number_format($total, 2, ',', '.') ?> ₺</span>
                        <?php if ($invoice): ?>
                        <a href="admin_invoice.php?id=<?= (int)$invoice['id'] ?>" class="btn-link" target="_blank">Fatura</a>
                        <?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>

                <div class="aylik-form">
                    <h3 style="font-size: 0.95rem; margin-bottom: 0.75rem;">Aylık fatura raporu</h3>
                    <p style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.75rem;">Seçtiğiniz aya ait teslim edilmiş sipariş faturalarının raporunu açar (yazdır / PDF).</p>
                    <form method="get" action="admin_invoice_report.php" target="_blank" style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem;">
                        <label>Ay: <select name="month" id="aylik-ay">
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                            <option value="<?= $m ?>" <?= $m === $currentMonth ? 'selected' : '' ?>><?= $monthNames[$m] ?></option>
                            <?php endfor; ?>
                        </select></label>
                        <label>Yıl: <select name="year" id="aylik-yil">
                            <?php for ($y = $currentYear; $y >= $currentYear - 2; $y--): ?>
                            <option value="<?= $y ?>" <?= $y === $currentYear ? 'selected' : '' ?>><?= $y ?></option>
                            <?php endfor; ?>
                        </select></label>
                        <input type="hidden" name="date_from" id="aylik-from" value="">
                        <input type="hidden" name="date_to" id="aylik-to" value="">
                        <input type="hidden" name="payment_status" value="paid_or_cancelled">
                        <button type="submit" class="btn btn-blue">Aylık fatura raporu aç</button>
                    </form>
                </div>
            </div>
        </div>

        <script>
        (function() {
            var section = document.getElementById('faturalar-section');
            var toggle = document.getElementById('faturalar-toggle');
            var body = document.getElementById('faturalar-body');
            if (toggle && body) {
                toggle.addEventListener('click', function() {
                    section.classList.toggle('open');
                    toggle.setAttribute('aria-expanded', section.classList.contains('open'));
                });
            }
            var form = document.querySelector('.aylik-form form');
            if (form) {
                function setMonthRange() {
                    var ay = parseInt(document.getElementById('aylik-ay').value, 10);
                    var yil = parseInt(document.getElementById('aylik-yil').value, 10);
                    var first = new Date(yil, ay - 1, 1);
                    var last = new Date(yil, ay, 0);
                    document.getElementById('aylik-from').value = first.getFullYear() + '-' + String(first.getMonth() + 1).padStart(2, '0') + '-' + String(first.getDate()).padStart(2, '0');
                    document.getElementById('aylik-to').value = last.getFullYear() + '-' + String(last.getMonth() + 1).padStart(2, '0') + '-' + String(last.getDate()).padStart(2, '0');
                }
                document.getElementById('aylik-ay').addEventListener('change', setMonthRange);
                document.getElementById('aylik-yil').addEventListener('change', setMonthRange);
                setMonthRange();
            }
        })();
        </script>
        <script src="assets/js/notification-sound.js"></script>
        <script>
        (function() {
            var el = document.getElementById('kitchen-new-order-ids');
            if (!el || typeof window.playNotificationSound !== 'function') return;
            var currentIds = [];
            try { currentIds = JSON.parse(el.textContent || '[]'); } catch (e) { return; }
            var key = 'kitchen_new_order_ids';
            var prev = [];
            try {
                var stored = sessionStorage.getItem(key);
                if (stored) prev = JSON.parse(stored);
            } catch (e) {}
            var prevSet = {};
            for (var i = 0; i < prev.length; i++) prevSet[prev[i]] = true;
            var hasNew = false;
            for (var j = 0; j < currentIds.length; j++) {
                if (!prevSet[currentIds[j]]) { hasNew = true; break; }
            }
            if (hasNew && prev.length > 0) setTimeout(function() { window.playNotificationSound(); }, 300);
            sessionStorage.setItem(key, JSON.stringify(currentIds));
        })();
        </script>

    </div>
</body>
</html>
