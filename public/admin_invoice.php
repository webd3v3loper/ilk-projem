<?php
/**
 * Fatura detay – fatura kesebilir panel: yazdır, PDF çıkar, ödeme tipi, ödeme alındı
 */
require_once __DIR__ . '/../app/bootstrap.php';

use App\Services\InvoiceService;

$invoiceService = new InvoiceService();
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$invoice = $id ? $invoiceService->getInvoiceWithOrder($id) : null;

if (!$invoice) {
    header('Location: admin.php#faturalar');
    exit;
}

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['payment_status']) && $_POST['payment_status'] === 'paid') {
        $invoiceService->updatePaymentStatus($id, 'paid');
        $message = 'Ödeme alındı olarak işaretlendi.';
        $invoice = $invoiceService->getInvoiceWithOrder($id);
    }
    if (isset($_POST['payment_type']) && $_POST['payment_type'] !== '') {
        $invoiceService->updatePaymentType($id, $_POST['payment_type']);
        $message = 'Ödeme tipi güncellendi.';
        $invoice = $invoiceService->getInvoiceWithOrder($id);
    }
}

$order = $invoice['order'];
$items = $invoice['items'];
$total = (float)$invoice['total'];
$siteName = SITE_NAME;
$companyName = defined('INVOICE_COMPANY_NAME') ? INVOICE_COMPANY_NAME : SITE_NAME;
$address = defined('INVOICE_ADDRESS') ? INVOICE_ADDRESS : '';
$taxOffice = defined('INVOICE_TAX_OFFICE') ? INVOICE_TAX_OFFICE : '';
$taxNumber = defined('INVOICE_TAX_NUMBER') ? INVOICE_TAX_NUMBER : '';
$tableLabel = $invoice['table_number'] ? (is_numeric(trim($invoice['table_number'])) ? 'Masa ' . trim($invoice['table_number']) : $invoice['table_number']) : '—';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0a0a0e">
    <title>Fatura #<?= $id ?> – <?= htmlspecialchars($siteName) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="assets/css/theme.css" rel="stylesheet">
    <style>
        body { padding: 1.5rem; }
        .wrap { max-width: 600px; margin: 0 auto; }
        @media (min-width: 1024px) {
            body { padding: 2rem; }
            .wrap { max-width: 720px; }
        }
        .panel-actions { display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: center; margin-bottom: 1.25rem; padding: 1rem; background: var(--surface); border-radius: var(--radius); border: 1px solid var(--border); box-shadow: var(--shadow); }
        .panel-actions a, .panel-actions button { display: inline-flex; align-items: center; padding: 0.6rem 1rem; background: var(--surface2); color: var(--text); border: 1px solid var(--border); border-radius: var(--radius-sm); cursor: pointer; font-family: inherit; font-size: 0.9rem; text-decoration: none; transition: var(--transition); }
        .panel-actions a:hover, .panel-actions button:hover { background: var(--accent); color: var(--bg); border-color: var(--accent); }
        .panel-actions .btn-pdf { background: var(--red); color: #fff; border-color: var(--red); }
        .panel-actions .btn-pdf:hover { background: var(--red-hover); color: #fff; }
        .panel-actions .btn-print { background: var(--blue); color: #fff; border-color: var(--blue); }
        .panel-actions .btn-print:hover { background: #1976d2; color: #fff; }
        .alert { padding: 0.75rem 1rem; margin-bottom: 1rem; border-radius: var(--radius-sm); background: var(--success-bg); color: #a5d6a7; border: 1px solid rgba(46,125,50,0.3); }
        .payment-row { display: flex; flex-wrap: wrap; gap: 1rem; align-items: center; margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--border); }
        .payment-row form { display: inline; }
        .payment-row select { padding: 0.5rem 0.75rem; border-radius: var(--radius-sm); border: 1px solid var(--border); background: var(--surface2); color: var(--text); font-family: inherit; margin-left: 0.5rem; }
        .invoice-paper { background: #fff; color: #1a1a1a; padding: 2rem; border-radius: var(--radius); box-shadow: var(--shadow-lg); }
        .invoice-paper .company { margin-bottom: 1.5rem; padding-bottom: 1rem; border-bottom: 2px solid #eee; }
        .invoice-paper .company h1 { font-size: 1.25rem; margin-bottom: 0.35rem; }
        .invoice-paper .company p { font-size: 0.85rem; color: #555; }
        .invoice-paper h2 { font-size: 1.1rem; margin-bottom: 1rem; }
        .invoice-paper .meta { display: flex; flex-wrap: wrap; gap: 1rem 1.5rem; margin-bottom: 1.25rem; font-size: 0.85rem; color: #555; }
        .invoice-paper table { width: 100%; border-collapse: collapse; margin-bottom: 1rem; }
        .invoice-paper th, .invoice-paper td { text-align: left; padding: 0.6rem 0.35rem; border-bottom: 1px solid #eee; }
        .invoice-paper th { font-size: 0.75rem; text-transform: uppercase; color: #888; }
        .text-right { text-align: right; }
        .total-row { font-weight: 700; font-size: 1.15rem; margin-top: 0.5rem; padding-top: 0.75rem; border-top: 2px solid #333; }
        @media print {
            .panel-actions, .payment-row, .no-print { display: none !important; }
            body { background: #fff; }
            .invoice-paper { box-shadow: none; }
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/body_bg.php'; ?>
    <div class="wrap theme-panel">
        <div class="panel-actions no-print">
            <a href="admin.php#faturalar">← Faturalara dön</a>
            <a href="admin_invoice_pdf.php?id=<?= $id ?>&print=1" target="_blank" class="btn-pdf">PDF olarak çıkar</a>
            <button type="button" onclick="window.print();" class="btn-print">Yazdır</button>
        </div>

        <?php if ($message): ?><div class="alert"><?= htmlspecialchars($message) ?></div><?php endif; ?>

        <div class="payment-row no-print">
            <form method="post" class="inline">
                <label>Ödeme tipi:</label>
                <select name="payment_type" onchange="this.form.submit();">
                    <option value="">— Seçin —</option>
                    <option value="nakit" <?= ($invoice['payment_type'] ?? '') === 'nakit' ? 'selected' : '' ?>>Nakit</option>
                    <option value="kart" <?= ($invoice['payment_type'] ?? '') === 'kart' ? 'selected' : '' ?>>Kart</option>
                </select>
            </form>
            <?php if (($invoice['payment_status'] ?? '') !== 'paid'): ?>
            <form method="post" class="inline">
                <input type="hidden" name="payment_status" value="paid">
                <button type="submit">Ödeme alındı olarak işaretle</button>
            </form>
            <?php else: ?>
            <span style="color: #81c784; font-weight: 500;">Ödendi</span>
            <?php endif; ?>
        </div>

        <div class="invoice-paper">
            <div class="company">
                <h1><?= htmlspecialchars($companyName) ?></h1>
                <?php if ($address): ?><p><?= htmlspecialchars($address) ?></p><?php endif; ?>
                <?php if ($taxOffice || $taxNumber): ?><p><?= htmlspecialchars($taxOffice) ?><?= $taxOffice && $taxNumber ? ' · ' : '' ?><?= htmlspecialchars($taxNumber) ?></p><?php endif; ?>
            </div>
            <h2>Fatura #<?= $id ?></h2>
            <div class="meta">
                <span>Sipariş no: #<?= (int)$invoice['order_id'] ?></span>
                <span>Masa: <?= htmlspecialchars($tableLabel) ?></span>
                <span>Tarih: <?= date('d.m.Y H:i', strtotime($invoice['created_at'])) ?></span>
                <span>Ödeme: <?= $invoiceService->paymentStatusLabel($invoice['payment_status']) ?> · <?= $invoiceService->paymentTypeLabel($invoice['payment_type'] ?? '') ?></span>
            </div>
            <table>
                <thead>
                    <tr><th>Ürün</th><th class="text-right">Adet</th><th class="text-right">Birim Fiyat</th><th class="text-right">Tutar</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $i): ?>
                    <tr>
                        <td><?= htmlspecialchars($i['product_name']) ?></td>
                        <td class="text-right"><?= (int)$i['quantity'] ?></td>
                        <td class="text-right"><?= number_format((float)$i['unit_price'], 2, ',', '.') ?> ₺</td>
                        <td class="text-right"><?= number_format((float)$i['unit_price'] * (int)$i['quantity'], 2, ',', '.') ?> ₺</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p class="total-row text-right">Toplam: <?= number_format($total, 2, ',', '.') ?> ₺</p>
        </div>
    </div>
</body>
</html>
