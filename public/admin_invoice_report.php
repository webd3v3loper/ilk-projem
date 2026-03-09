<?php
/**
 * Tarihe göre fatura kes – belirtilen tarih aralığındaki faturaların raporu (yazdırılabilir)
 */
require_once __DIR__ . '/../app/bootstrap.php';

use App\Services\InvoiceService;

$invoiceService = new InvoiceService();
$dateFrom = isset($_GET['date_from']) ? trim($_GET['date_from']) : date('Y-m-d');
$dateTo   = isset($_GET['date_to'])   ? trim($_GET['date_to'])   : date('Y-m-d');

$filters = [
    'date_from' => $dateFrom,
    'date_to'   => $dateTo,
    'payment_status' => isset($_GET['payment_status']) && $_GET['payment_status'] !== '' ? $_GET['payment_status'] : 'paid_or_cancelled',
];
$invoices = $invoiceService->getInvoices($filters, 2000);

$totalAmount = 0;
$paidAmount = 0;
foreach ($invoices as $inv) {
    $t = (float)$inv['total'];
    $totalAmount += $t;
    if (($inv['payment_status'] ?? '') === 'paid') $paidAmount += $t;
}

$companyName = defined('INVOICE_COMPANY_NAME') ? INVOICE_COMPANY_NAME : SITE_NAME;
$address = defined('INVOICE_ADDRESS') ? INVOICE_ADDRESS : '';
$taxOffice = defined('INVOICE_TAX_OFFICE') ? INVOICE_TAX_OFFICE : '';
$taxNumber = defined('INVOICE_TAX_NUMBER') ? INVOICE_TAX_NUMBER : '';
$labelFrom = $dateFrom ? date('d.m.Y', strtotime($dateFrom)) : '—';
$labelTo   = $dateTo   ? date('d.m.Y', strtotime($dateTo))   : '—';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fatura raporu <?= $labelFrom ?> – <?= $labelTo ?> – <?= htmlspecialchars($companyName) ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 12px; color: #222; padding: 20px; max-width: 210mm; margin: 0 auto; }
        .company { margin-bottom: 20px; padding-bottom: 12px; border-bottom: 2px solid #333; }
        .company h1 { font-size: 18px; margin-bottom: 4px; }
        .company p { font-size: 11px; color: #555; }
        .report-title { font-size: 16px; font-weight: bold; margin-bottom: 8px; }
        .report-period { font-size: 13px; color: #555; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        th, td { text-align: left; padding: 8px 6px; border-bottom: 1px solid #ddd; }
        th { font-size: 10px; text-transform: uppercase; color: #666; }
        .text-right { text-align: right; }
        .summary { margin-top: 16px; padding: 12px; background: #f5f5f5; border-radius: 6px; }
        .summary-row { display: flex; justify-content: space-between; padding: 4px 0; }
        .summary-total { font-weight: bold; font-size: 14px; margin-top: 8px; padding-top: 8px; border-top: 2px solid #333; }
        .no-print { margin-bottom: 16px; }
        @media print {
            body { padding: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <a href="admin.php#faturalar" style="color: #666; text-decoration: none; font-size: 13px;">← Admin Faturalar</a>
    </div>

    <div class="company">
        <h1><?= htmlspecialchars($companyName) ?></h1>
        <?php if ($address): ?><p><?= htmlspecialchars($address) ?></p><?php endif; ?>
        <?php if ($taxOffice || $taxNumber): ?><p><?= htmlspecialchars($taxOffice) ?><?= $taxOffice && $taxNumber ? ' · ' : '' ?><?= htmlspecialchars($taxNumber) ?></p><?php endif; ?>
    </div>

    <div class="report-title">FATURA RAPORU (Tarihe göre kesim)</div>
    <div class="report-period">Dönem: <?= htmlspecialchars($labelFrom) ?> – <?= htmlspecialchars($labelTo) ?></div>

    <?php if (empty($invoices)): ?>
    <p>Bu tarih aralığında fatura bulunamadı.</p>
    <?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Fatura no</th>
                <th>Tarih</th>
                <th>Sipariş</th>
                <th>Masa</th>
                <th class="text-right">Tutar (₺)</th>
                <th>Ödeme durumu</th>
                <th>Ödeme tipi</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($invoices as $inv):
            $created = $inv['created_at'] ? date('d.m.Y H:i', strtotime($inv['created_at'])) : '—';
            $tableLabel = $inv['table_number'] ? (is_numeric(trim($inv['table_number'])) ? 'Masa ' . trim($inv['table_number']) : $inv['table_number']) : '—';
        ?>
            <tr>
                <td>#<?= (int)$inv['id'] ?></td>
                <td><?= htmlspecialchars($created) ?></td>
                <td>#<?= (int)$inv['order_id'] ?></td>
                <td><?= htmlspecialchars($tableLabel) ?></td>
                <td class="text-right"><?= number_format((float)$inv['total'], 2, ',', '.') ?></td>
                <td><?= htmlspecialchars($invoiceService->paymentStatusLabel($inv['payment_status'] ?? '')) ?></td>
                <td><?= htmlspecialchars($invoiceService->paymentTypeLabel($inv['payment_type'] ?? '')) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <div class="summary">
        <div class="summary-row"><span>Fatura adedi</span><strong><?= count($invoices) ?></strong></div>
        <div class="summary-row"><span>Toplam tutar (₺)</span><strong><?= number_format($totalAmount, 2, ',', '.') ?></strong></div>
        <div class="summary-row summary-total"><span>Tahsil edilen (ödendi) (₺)</span><strong><?= number_format($paidAmount, 2, ',', '.') ?></strong></div>
    </div>
    <?php endif; ?>

    <p style="margin-top: 24px; font-size: 10px; color: #888;">Rapor oluşturulma: <?= date('d.m.Y H:i') ?></p>

    <div class="no-print" style="margin-top: 20px;">
        <button type="button" onclick="window.print();" style="padding: 8px 16px; cursor: pointer; font-size: 13px;">Yazdır / PDF kaydet</button>
    </div>
</body>
</html>
