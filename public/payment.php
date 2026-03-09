<?php
/**
 * Ödeme al – Masalar listesi; masaya tıklanınca o masanın siparişleri ve toplam, altta "Ödeme alındı".
 */
session_start();
require_once __DIR__ . '/../app/bootstrap.php';

use App\Services\InvoiceService;
use App\Services\TableService;
use App\Services\OrderService;

$invoiceService = new InvoiceService();
$tableService = new TableService();
$orderService = new OrderService();
$message = '';
$error = '';
$receipt = null;
$selectedTable = isset($_GET['table']) ? trim($_GET['table']) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $tableNumber = trim($_POST['table_number'] ?? '');
    $paymentType = trim($_POST['payment_type'] ?? '');

    if ($action === 'collect' && $tableNumber !== '') {
        if (!in_array($paymentType, ['nakit', 'kart'], true)) {
            $error = 'Lütfen ödeme yöntemi seçin (Nakit, Kart veya Online).';
        } else {
            $count = $invoiceService->markTableAsPaid($tableNumber, $paymentType);
            if ($count > 0) {
                $orderService->closeAllOrdersForTable($tableNumber);
                $tableService->setLastPaymentAt($tableNumber);
                $summary = $invoiceService->getTableSummary($tableNumber);
                $receipt = [
                    'table' => formatTableLabel($tableNumber),
                    'table_number' => $tableNumber,
                    'amount_due' => $summary['total'],
                    'payment_type' => $invoiceService->paymentTypeLabel($paymentType),
                    'invoice_count' => $count,
                ];
                $message = 'Ödeme alındı.';
                $selectedTable = '';
            } else {
                $error = 'Bu masada bekleyen ödeme bulunamadı.';
            }
        }
    }
}

// Mutfakta teslim edilen siparişler faturaya düşer; masa numarasına göre toplam ödeme burada listelenir
$allTables = $tableService->getAll();
$tablesByNumber = [];
foreach ($allTables as $row) {
    $tn = trim((string) ($row['table_number'] ?? ''));
    if ($tn === '') continue;
    $summary = $invoiceService->getTableSummary($tn);
    $tablesByNumber[$tn] = [
        'table_number' => $tn,
        'total' => $summary['total'],
        'pending' => $summary['pending'],
        'invoice_count' => $summary['invoice_count'],
    ];
}
// Faturada olup listede olmayan masaları ekle (mutfakta teslim edilen her masa mutlaka görünsün)
$fromInvoices = $invoiceService->getTablesWithTotals();
foreach ($fromInvoices as $t) {
    $tn = trim((string) $t['table_number']);
    if ($tn === '') continue;
    if (!isset($tablesByNumber[$tn])) {
        $tablesByNumber[$tn] = $t;
    }
}
// Masa numarasına göre doğal sıra (1, 2, 10...)
uksort($tablesByNumber, fn($a, $b) => strnatcasecmp($a, $b));
$tables = array_values($tablesByNumber);
$totalPendingAll = 0;
foreach ($tables as $t) $totalPendingAll += $t['pending'];

$tableDetail = null;
$pendingInvoicesWithItems = [];
if ($selectedTable !== '') {
    $pendingInvoices = $invoiceService->getPendingInvoicesByTable($selectedTable);
    foreach ($pendingInvoices as $inv) {
        $full = $invoiceService->getInvoiceWithOrder((int)$inv['id']);
        if ($full) $pendingInvoicesWithItems[] = $full;
    }
    $tableDetail = [
        'table_number' => $selectedTable,
        'label' => formatTableLabel($selectedTable),
        'pending' => array_sum(array_map(fn($i) => (float)$i['total'], $pendingInvoices)),
        'invoices' => $pendingInvoicesWithItems,
    ];
}

function formatTableLabel($tableNumber) {
    $t = trim($tableNumber);
    if ($t === '') return '—';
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
    <meta http-equiv="refresh" content="20">
    <title>Ödeme al – <?= htmlspecialchars(SITE_NAME) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="assets/css/theme.css" rel="stylesheet">
    <style>
        body { padding: 1.25rem; }
        .wrap { max-width: 560px; margin: 0 auto; }
        @media (min-width: 1024px) {
            .wrap { max-width: 720px; padding: 2rem; }
            .table-grid { grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 1rem; }
        }
        h1 { font-family: var(--font-serif); font-size: 1.5rem; margin-bottom: 0.25rem; color: var(--accent); }
        .subtitle { color: var(--text-muted); font-size: 0.9rem; margin-bottom: 1.25rem; }
        .back-link { display: inline-flex; align-items: center; gap: 0.35rem; margin-bottom: 1rem; color: var(--accent); text-decoration: none; font-size: 0.9rem; }
        .back-link:hover { text-decoration: underline; }
        .alert { padding: 0.85rem 1rem; border-radius: var(--radius-sm); margin-bottom: 1rem; }
        .alert.success { background: var(--success-bg); color: #a5d6a7; border: 1px solid rgba(46,125,50,0.3); }
        .alert.error { background: var(--error-bg); color: #ef9a9a; border: 1px solid rgba(198,40,40,0.3); }

        .summary-bar { background: var(--surface); border: 1px solid var(--surface2); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1.5rem; }
        .summary-bar .label { color: var(--text-muted); font-size: 0.85rem; margin-bottom: 0.25rem; }
        .summary-bar .amount { font-size: 1.75rem; font-weight: 700; color: var(--accent); }

        .table-list-label { font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.75rem; }
        .table-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 0.75rem; margin-bottom: 1.5rem; }
        .table-card { display: block; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 1rem; text-decoration: none; color: var(--text); text-align: center; transition: border-color var(--transition), box-shadow var(--transition); }
        .table-card:hover { border-color: var(--accent); box-shadow: 0 0 0 1px var(--accent); }
        .table-card .num { font-size: 1.1rem; font-weight: 600; margin-bottom: 0.25rem; }
        .table-card .amount { font-size: 0.9rem; color: var(--accent); font-weight: 500; }
        .table-card .badge { font-size: 0.75rem; color: var(--text-muted); margin-top: 0.35rem; }
        .table-card.paid .amount { color: var(--text-muted); }

        .detail-card { background: var(--surface); border: 1px solid var(--surface2); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1rem; }
        .detail-card h2 { font-size: 1.2rem; margin-bottom: 1rem; color: var(--accent); }
        .order-block { margin-bottom: 1.25rem; padding-bottom: 1rem; border-bottom: 1px solid var(--border); }
        .order-block:last-of-type { border-bottom: none; margin-bottom: 0; padding-bottom: 0; }
        .order-block .order-meta { font-size: 0.8rem; color: var(--text-muted); margin-bottom: 0.5rem; }
        .order-block .item { display: flex; justify-content: space-between; padding: 0.25rem 0; font-size: 0.95rem; }
        .order-block .order-total { font-weight: 600; color: var(--accent); margin-top: 0.5rem; padding-top: 0.5rem; border-top: 1px solid var(--border); }
        .grand-total { font-size: 1.35rem; font-weight: 700; color: var(--accent); margin: 1rem 0 1.25rem; padding: 0.75rem 0; border-top: 2px solid var(--border); }
        .form-row { margin-bottom: 1rem; }
        .form-row label { display: block; font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.4rem; }
        .form-row select { width: 100%; max-width: 280px; padding: 0.75rem 1rem; border-radius: var(--radius-sm); border: 1px solid var(--border); background: var(--bg); color: var(--text); font-size: 1rem; }
        .btn { padding: 0.85rem 1.5rem; border-radius: var(--radius-sm); border: none; font-family: inherit; font-weight: 600; cursor: pointer; font-size: 1.05rem; width: 100%; max-width: 320px; }
        .btn-primary { background: var(--accent); color: var(--bg); }
        .btn-primary:hover { filter: brightness(1.1); }
        .empty { text-align: center; padding: 2rem 1rem; color: var(--text-muted); font-size: 0.95rem; }
        .receipt-box { background: var(--surface); border: 1px solid var(--surface2); border-radius: var(--radius); padding: 1.5rem; margin-bottom: 1.5rem; }
        .receipt-actions { margin-top: 1rem; }
        @media (max-width: 480px) {
            body { padding: 1.25rem max(1rem, var(--safe-left)) 1.25rem max(1rem, var(--safe-right)); }
            .back-link { min-height: 44px; align-items: center; }
            .table-grid { grid-template-columns: repeat(2, 1fr); gap: 0.5rem; }
            .table-card { padding: 1rem 0.75rem; min-height: 80px; display: flex; flex-direction: column; align-items: center; justify-content: center; }
            .form-row select { max-width: 100%; min-height: 48px; }
            .btn { max-width: 100%; min-height: 48px; }
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/body_bg.php'; ?>
    <div class="wrap theme-panel">
        <?php if (!empty($_SESSION['waiter_id'])): ?>
        <a href="waiter.php" class="back-link">← Paneline dön</a>
        <?php else: ?>
        <a href="admin.php" class="back-link">← Admin paneline dön</a>
        <?php endif; ?>
        <h1>Ödeme al</h1>
        <p class="subtitle">Mutfakta teslim edilen siparişler masa numarasına göre toplam tutar olarak aşağıda listelenir. Hangi masa kaç ürün sipariş verdiyse toplam ödeme o masada görünür. Ödeme almak için masaya tıklayın.</p>

        <?php if ($message): ?><div class="alert success"><?= $message ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert error"><?= $error ?></div><?php endif; ?>

        <?php if ($receipt): ?>
        <div class="receipt-box">
            <strong>Ödeme alındı</strong> — <?= htmlspecialchars($receipt['table']) ?>, <?= number_format($receipt['amount_due'], 2, ',', '.') ?> ₺ (<?= htmlspecialchars($receipt['payment_type']) ?>)
            <div class="receipt-actions"><a href="payment.php" class="back-link">← Başka masa</a></div>
        </div>
        <?php endif; ?>

        <?php if (!$selectedTable): ?>
        <!-- Masalar listesi -->
        <div class="summary-bar">
            <div class="label">Tüm masalarda tahsil edilecek toplam</div>
            <div class="amount"><?= number_format($totalPendingAll, 2, ',', '.') ?> ₺</div>
        </div>

        <?php if (empty($tables)): ?>
        <div class="empty">Henüz masa tanımlı değil veya teslim edilmiş sipariş yok. Admin → Masalar ile masa ekleyin; mutfakta siparişler teslim edildiğinde burada masa numarasıyla toplam tutar görünür.</div>
        <?php else: ?>
        <p class="table-list-label">Masa numarası · Teslim edilen siparişlere göre toplam ödeme</p>
        <div class="table-grid">
            <?php foreach ($tables as $t): ?>
            <a href="payment.php?table=<?= urlencode($t['table_number']) ?>" class="table-card <?= $t['pending'] <= 0 ? 'paid' : '' ?>">
                <div class="num"><?= htmlspecialchars(formatTableLabel($t['table_number'])) ?></div>
                <?php if ($t['pending'] > 0): ?>
                <div class="amount"><?= number_format($t['pending'], 2, ',', '.') ?> ₺</div>
                <div class="badge">Ödenecek</div>
                <?php else: ?>
                <div class="amount"><?= $t['total'] > 0 ? number_format($t['total'], 2, ',', '.') . ' ₺' : '—' ?></div>
                <div class="badge">Ödendi</div>
                <?php endif; ?>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php elseif ($tableDetail && $tableDetail['pending'] > 0): ?>
        <!-- Seçilen masanın siparişleri ve ödeme alındı -->
        <a href="payment.php" class="back-link">← Masalara dön</a>
        <div class="detail-card">
            <h2><?= htmlspecialchars($tableDetail['label']) ?> — Toplam: <?= number_format($tableDetail['pending'], 2, ',', '.') ?> ₺</h2>

            <?php foreach ($tableDetail['invoices'] as $inv): ?>
            <div class="order-block">
                <div class="order-meta">Sipariş #<?= (int)$inv['order_id'] ?> · <?= date('d.m.Y H:i', strtotime($inv['created_at'])) ?></div>
                <?php foreach ($inv['items'] ?? [] as $item): ?>
                <div class="item">
                    <span><?= (int)$item['quantity'] ?>× <?= htmlspecialchars($item['product_name']) ?></span>
                    <span><?= number_format((float)$item['unit_price'] * (int)$item['quantity'], 2, ',', '.') ?> ₺</span>
                </div>
                <?php endforeach; ?>
                <div class="order-total">Sipariş toplamı: <?= number_format((float)$inv['total'], 2, ',', '.') ?> ₺</div>
            </div>
            <?php endforeach; ?>

            <div class="grand-total">Tahsil edilecek: <?= number_format($tableDetail['pending'], 2, ',', '.') ?> ₺</div>

            <form method="post">
                <input type="hidden" name="action" value="collect">
                <input type="hidden" name="table_number" value="<?= htmlspecialchars($selectedTable) ?>">
                <div class="form-row">
                    <label>Ödeme yöntemi</label>
                    <select name="payment_type" required>
                        <option value="">Seçin</option>
                        <option value="nakit">Nakit</option>
                        <option value="kart">Kart</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Ödeme alındı</button>
            </form>
        </div>

        <?php else: ?>
        <div class="empty">Bu masada bekleyen ödeme yok.</div>
        <a href="payment.php" class="back-link">← Masalara dön</a>
        <?php endif; ?>
    </div>
</body>
</html>
