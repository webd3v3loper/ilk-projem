<?php
/**
 * Fatura – yazdırma / PDF çıktısı (yazdır penceresinde "PDF'e kaydet" ile indirilir)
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

$order = $invoice['order'];
$items = $invoice['items'];
$total = (float)$invoice['total'];
$siteName = defined('INVOICE_COMPANY_NAME') ? INVOICE_COMPANY_NAME : SITE_NAME;
$companyName = defined('INVOICE_COMPANY_NAME') ? INVOICE_COMPANY_NAME : SITE_NAME;
$address = defined('INVOICE_ADDRESS') ? INVOICE_ADDRESS : '';
$taxOffice = defined('INVOICE_TAX_OFFICE') ? INVOICE_TAX_OFFICE : '';
$taxNumber = defined('INVOICE_TAX_NUMBER') ? INVOICE_TAX_NUMBER : '';
$tableLabel = $invoice['table_number'] ? (is_numeric(trim($invoice['table_number'])) ? 'Masa ' . trim($invoice['table_number']) : $invoice['table_number']) : '—';
$dateFormatted = date('d.m.Y', strtotime($invoice['created_at']));
$timeFormatted = date('H:i', strtotime($invoice['created_at']));
$paymentLabel = $invoiceService->paymentStatusLabel($invoice['payment_status']) . ($invoice['payment_type'] ? ' · ' . $invoiceService->paymentTypeLabel($invoice['payment_type']) : '');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fatura #<?= $id ?> – <?= htmlspecialchars($companyName) ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 12px; color: #222; padding: 20px; max-width: 210mm; margin: 0 auto; }
        .company { margin-bottom: 24px; padding-bottom: 12px; border-bottom: 2px solid #333; }
        .company h1 { font-size: 18px; margin-bottom: 4px; }
        .company p { font-size: 11px; color: #555; }
        .invoice-title { font-size: 20px; font-weight: bold; margin-bottom: 16px; }
        .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 20px; font-size: 11px; }
        .info-grid .label { color: #666; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        th, td { text-align: left; padding: 8px 6px; border-bottom: 1px solid #ddd; }
        th { font-size: 10px; text-transform: uppercase; color: #666; }
        .text-right { text-align: right; }
        .total-row { font-weight: bold; font-size: 14px; padding-top: 12px; border-top: 2px solid #333; margin-top: 4px; }
        .footer { margin-top: 24px; padding-top: 12px; border-top: 1px solid #ddd; font-size: 10px; color: #888; text-align: center; }
        @media print {
            body { padding: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="company">
        <h1><?= htmlspecialchars($companyName) ?></h1>
        <?php if ($address): ?><p><?= htmlspecialchars($address) ?></p><?php endif; ?>
        <?php if ($taxOffice || $taxNumber): ?><p><?= htmlspecialchars($taxOffice) ?><?= $taxOffice && $taxNumber ? ' · ' : '' ?><?= htmlspecialchars($taxNumber) ?></p><?php endif; ?>
    </div>

    <div class="invoice-title">FATURA</div>
    <div class="info-grid">
        <div>
            <div class="label">Fatura no</div>
            <div>#<?= $id ?></div>
        </div>
        <div>
            <div class="label">Tarih / Saat</div>
            <div><?= $dateFormatted ?> – <?= $timeFormatted ?></div>
        </div>
        <div>
            <div class="label">Sipariş no</div>
            <div>#<?= (int)$invoice['order_id'] ?></div>
        </div>
        <div>
            <div class="label">Masa</div>
            <div><?= htmlspecialchars($tableLabel) ?></div>
        </div>
        <div>
            <div class="label">Ödeme</div>
            <div><?= htmlspecialchars($paymentLabel) ?></div>
        </div>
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
    <p class="total-row text-right">TOPLAM: <?= number_format($total, 2, ',', '.') ?> ₺</p>

    <div class="footer">
        <?= htmlspecialchars($companyName) ?> · Bu belge yazdırıldığında veya PDF olarak kaydedildiğinde geçerlidir.
    </div>

    <div class="no-print" style="margin-top:24px; padding:16px; background:#f5f5f5; border-radius:8px; font-size:13px;">
        <p style="margin-bottom:12px;">PDF olarak kaydetmek için aşağıdaki butona tıklayın; açılan yazdır penceresinde <strong>Hedef</strong> olarak &quot;PDF&#39;e kaydet&quot; veya &quot;Microsoft Print to PDF&quot; seçin.</p>
        <button type="button" onclick="window.print();" style="padding:10px 20px; font-size:14px; cursor:pointer; background:#1565c0; color:#fff; border:none; border-radius:6px;">PDF olarak çıkar / Yazdır</button>
        <a href="admin_invoice.php?id=<?= $id ?>" style="margin-left:12px;">Fatura sayfasına dön</a>
    </div>
    <script>
        if (window.location.search.indexOf('print=1') !== -1) {
            window.onload = function() { window.print(); };
        }
    </script>
</body>
</html>
