<?php
session_start();
require_once __DIR__ . '/../app/bootstrap.php';

$tableNumber = $_SESSION['menu_table'] ?? null;
$tableKey = $tableNumber !== null && $tableNumber !== '' ? trim((string) $tableNumber) : null;
if ($tableKey !== null && isset($_SESSION['customer_order_ids_by_table'][$tableKey]) && is_array($_SESSION['customer_order_ids_by_table'][$tableKey])) {
    $customerOrderIds = array_slice(array_map('intval', $_SESSION['customer_order_ids_by_table'][$tableKey]), 0, 10);
} else {
    $lastOrderId = isset($_SESSION['last_order_id']) ? (int) $_SESSION['last_order_id'] : 0;
    $customerOrderIds = isset($_SESSION['customer_order_ids']) && is_array($_SESSION['customer_order_ids'])
        ? array_slice(array_map('intval', $_SESSION['customer_order_ids']), 0, 10)
        : ($lastOrderId > 0 ? [$lastOrderId] : []);
}
$siteName = SITE_NAME;

if (empty($customerOrderIds)) {
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0a0a0e">
    <meta http-equiv="refresh" content="8;url=index.php">
    <title>Siparişiniz alındı – <?= htmlspecialchars($siteName) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="assets/css/theme.css" rel="stylesheet">
    <style>
        body { display: flex; align-items: center; justify-content: center; padding: 1.5rem; text-align: center; }
        .box { max-width: 380px; width: 100%; }
        h1 { font-family: var(--font-serif); font-size: 1.6rem; margin-bottom: 0.75rem; color: var(--accent); }
        .intro { font-size: 0.95rem; color: var(--text-muted); margin-bottom: 1rem; }
        .order-meta { font-size: 0.9rem; color: var(--text-muted); margin-bottom: 1.25rem; }
        a.menu-link { display: inline-flex; align-items: center; justify-content: center; padding: 0.65rem 1.25rem; background: var(--accent); color: var(--bg); text-decoration: none; font-weight: 600; border-radius: var(--radius-sm); margin-top: 0.5rem; transition: filter var(--transition); min-height: 44px; }
        a.menu-link:hover { filter: brightness(1.1); }
        @media (min-width: 1024px) {
            body { padding: 2rem; }
            .box { max-width: 440px; }
        }
        @media (max-width: 480px) {
            body { padding: 1.25rem max(1rem, var(--safe-left)) 1.25rem max(1rem, var(--safe-right)); }
            h1 { font-size: 1.4rem; }
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/body_bg.php'; ?>
    <div class="theme-panel" style="max-width: 420px; width: 100%;">
    <div class="box">
        <h1>Siparişiniz alındı</h1>
        <p class="intro">Teşekkür ederiz. Siparişiniz mutfağa iletildi.</p>
        <p class="order-meta">Sipariş no: <strong>#<?= (int)($customerOrderIds[0] ?? 0) ?></strong></p>
        <p class="intro" style="margin-top: 0.5rem; font-size: 0.85rem;">8 saniye içinde menüye yönlendirileceksiniz.</p>
        <a href="index.php" class="menu-link">Menüye dön</a>
    </div>
    </div>

</body>
</html>
