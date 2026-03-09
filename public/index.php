<?php
/**
 * QR Menü - Masa bazlı menü, sepet, sipariş
 * Masalara sadece o masada oluşturulan QR token ile girilir: index.php?token=xxx
 */
session_start();
require_once __DIR__ . '/../app/bootstrap.php';

use App\Services\MenuService;
use App\Services\InvoiceService;
use App\Services\TableService;

$tableService = new TableService();
$hasTokenInRequest = isset($_GET['token']) && trim((string) $_GET['token']) !== '';
$hasTableZeroInRequest = isset($_GET['table']) && preg_replace('/[^0-9A-Za-z\-]/', '', $_GET['table']) === '0';

if ($hasTokenInRequest) {
    $token = trim((string) $_GET['token']);
    $row = $tableService->getByToken($token);
    if ($row) {
        $tableIdFromToken = (int) $row['id'];
        $tableNumberFromToken = trim((string) $row['table_number']) !== '' ? trim((string) $row['table_number']) : (string) (int) $row['table_number'];
        $lastPaymentAt = $tableService->getLastPaymentAt($tableNumberFromToken);
        $needNewSession = false;
        if ($lastPaymentAt !== null) {
            $assignedAt = isset($_SESSION['menu_table_assigned_at']) ? (int) $_SESSION['menu_table_assigned_at'] : 0;
            $paidAt = (int) strtotime($lastPaymentAt);
            if ($assignedAt > 0 && isset($_SESSION['menu_table_id']) && (int) $_SESSION['menu_table_id'] === $tableIdFromToken && $paidAt > $assignedAt) {
                $needNewSession = true;
            }
        }
        if ($needNewSession) {
            session_regenerate_id(true);
        }
        $_SESSION['menu_table'] = $tableNumberFromToken;
        $_SESSION['menu_table_id'] = $tableIdFromToken;
        $_SESSION['menu_table_assigned_at'] = time();
        session_write_close();
        header('Location: index.php', true, 303);
        exit;
    }
    $_SESSION['token_error'] = 1;
    session_write_close();
    header('Location: index.php', true, 303);
    exit;
}
// Sadece admin önizleme: ?table=0
if ($hasTableZeroInRequest) {
    $_SESSION['menu_table'] = '0';
    $tableRow = $tableService->getByTableNumber('0');
    $_SESSION['menu_table_id'] = $tableRow ? (int) $tableRow['id'] : null;
}

// Garson masa seçimi: garson giriş yapmışsa ?waiter_table=X ile masaya geçip sipariş ekleyebilir
$waiterTableRequest = isset($_GET['waiter_table']) && trim((string) $_GET['waiter_table']) !== '';
if ($waiterTableRequest && !empty($_SESSION['waiter_id'])) {
    $reqTable = trim((string) $_GET['waiter_table']);
    $tableRow = $tableService->getByTableNumber($reqTable);
    if ($tableRow) {
        $_SESSION['menu_table'] = trim((string) $tableRow['table_number']) !== '' ? trim((string) $tableRow['table_number']) : (string) (int) $tableRow['table_number'];
        $_SESSION['menu_table_id'] = (int) $tableRow['id'];
        $_SESSION['menu_table_assigned_at'] = time();
        $_SESSION['waiter_selected_table'] = 1;
        session_write_close();
        header('Location: index.php', true, 303);
        exit;
    }
}

// Masa sadece token (veya ?table=0 veya garson waiter_table) ile atanır; bir kez atandıktan sonra yenilense bile aynı masa kalır

$tableNumber = $_SESSION['menu_table'] ?? null;
$tableId = isset($_SESSION['menu_table_id']) ? (int) $_SESSION['menu_table_id'] : null;

// Ödeme alındıktan sonra sayfa yenilendiğinde aynı token ile oturumu yenile (temiz sepet / güncel liste). Garson masa seçiminde bu redirect yapılmaz.
if ($tableNumber !== null && $tableNumber !== '' && $tableId && !$hasTokenInRequest && !$hasTableZeroInRequest && empty($_SESSION['waiter_selected_table'])) {
    $lastPaymentAt = $tableService->getLastPaymentAt(trim((string) $tableNumber));
    if ($lastPaymentAt !== null) {
        $assignedAt = isset($_SESSION['menu_table_assigned_at']) ? (int) $_SESSION['menu_table_assigned_at'] : 0;
        $paidAt = (int) strtotime($lastPaymentAt);
        if ($assignedAt > 0 && $paidAt > $assignedAt) {
            $tableRow = $tableService->getByTableNumber(trim((string) $tableNumber));
            if ($tableRow && !empty($tableRow['token'])) {
                session_regenerate_id(true);
                $_SESSION['menu_table'] = $tableNumber;
                $_SESSION['menu_table_id'] = $tableId;
                $_SESSION['menu_table_assigned_at'] = time();
                session_write_close();
                header('Location: index.php?token=' . rawurlencode($tableRow['token']), true, 303);
                exit;
            }
        }
    }
}

// Sepete ekle (form POST – JS kapalıysa yedek; JS açıksa cart_add.php AJAX kullanılır)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_to_cart'])) {
    $productId = (int) ($_POST['product_id'] ?? 0);
    $name = trim($_POST['product_name'] ?? '');
    $price = (float) ($_POST['product_price'] ?? 0);
    $qty = (int) ($_POST['quantity'] ?? 1);
    if ($productId && $name && $qty > 0) {
        $tableIdForCart = isset($_SESSION['menu_table_id']) ? (int) $_SESSION['menu_table_id'] : null;
        $tableNumForCart = $_SESSION['menu_table'] ?? null;
        if ($tableIdForCart && $tableNumForCart !== null && $tableNumForCart !== '') {
            $orderService = new \App\Services\OrderService();
            $orderId = $orderService->getOrCreateActiveOrderForTable($tableIdForCart, (string) $tableNumForCart);
            $orderService->addItemToOrder($orderId, $productId, $name, $price, $qty);
        } else {
            if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];
            $found = false;
            foreach ($_SESSION['cart'] as &$item) {
                if ((int)$item['product_id'] === $productId) {
                    $item['quantity'] += $qty;
                    $found = true;
                    break;
                }
            }
            if (!$found) $_SESSION['cart'][] = ['product_id' => $productId, 'product_name' => $name, 'unit_price' => $price, 'quantity' => $qty];
        }
    }
    header('Location: index.php');
    exit;
}

$menu = (new MenuService())->getPublicMenu();
$invoiceService = new InvoiceService();
$orderService = new \App\Services\OrderService();
$siteName = SITE_NAME;
// Masa seçiliyse sepet = aktif siparişin kalemleri; değilse session cart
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
$tableSummary = ($tableNumber !== null && $tableNumber !== '') ? $invoiceService->getTableSummary($tableNumber) : ['total' => 0.0, 'pending' => 0.0, 'invoice_count' => 0];
$cartCount = array_sum(array_map(fn($i) => (int)($i['quantity'] ?? 0), $cart));
$tableKey = $tableNumber !== null && $tableNumber !== '' ? trim((string) $tableNumber) : null;
if ($tableKey !== null && isset($_SESSION['customer_order_ids_by_table'][$tableKey]) && is_array($_SESSION['customer_order_ids_by_table'][$tableKey])) {
    $customerOrderIds = array_slice(array_map('intval', $_SESSION['customer_order_ids_by_table'][$tableKey]), 0, 10);
} else {
    $lastOrderId = isset($_SESSION['last_order_id']) ? (int) $_SESSION['last_order_id'] : 0;
    $customerOrderIds = isset($_SESSION['customer_order_ids']) && is_array($_SESSION['customer_order_ids'])
        ? array_slice(array_map('intval', $_SESSION['customer_order_ids']), 0, 10)
        : ($lastOrderId > 0 ? [$lastOrderId] : []);
}
$cartTotal = 0;
foreach ($cart as $c) $cartTotal += (float)($c['unit_price'] ?? 0) * (int)($c['quantity'] ?? 0);
$tableOrders = ($tableNumber !== null && $tableNumber !== '') ? $orderService->getOrdersByTableNumber(trim((string) $tableNumber), 20) : [];
$orderStatusLabels = ['new' => 'Yeni sipariş', 'preparing' => 'Hazırlanıyor', 'ready' => 'Teslim edildi', 'delivered' => 'Teslim edildi', 'paid' => 'Ödendi', 'cancelled' => 'İptal edildi'];
$activeStatuses = ['new', 'preparing', 'ready', 'delivered'];
$historyStatuses = ['cancelled'];
$activeTableOrders = array_values(array_filter($tableOrders, fn($o) => in_array($o['status'] ?? '', $activeStatuses, true)));
$historyTableOrders = array_values(array_filter($tableOrders, fn($o) => in_array($o['status'] ?? '', $historyStatuses, true)));
$deliveredTotal = ($tableNumber !== null && $tableNumber !== '') ? $orderService->getDeliveredTotalByTable(trim((string) $tableNumber)) : 0.0;
$tagline = defined('SITE_TAGLINE') ? SITE_TAGLINE : 'Hoşgeldiniz';
$greeting = 'Beyrut Cafe';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0a0a0e">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title><?= htmlspecialchars($siteName) ?> – Menü</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;0,700;1,400&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link href="assets/css/theme.css" rel="stylesheet">
    <style>
        /* Düzen: tutarlı boşluk ölçeği */
        :root {
            --space-xs: 0.25rem;
            --space-sm: 0.5rem;
            --space-md: 0.75rem;
            --space-lg: 1rem;
            --space-xl: 1.25rem;
            --space-2xl: 1.5rem;
            --space-3xl: 2rem;
        }
        html { -webkit-text-size-adjust: 100%; }
        body {
            padding-bottom: calc(5rem + var(--safe-bottom));
            padding-left: max(var(--space-lg), var(--safe-left));
            padding-right: max(var(--space-lg), var(--safe-right));
            min-height: 100vh;
            min-height: 100dvh;
            overflow-x: hidden;
        }
        .header {
            padding: calc(var(--space-2xl) + var(--safe-top)) var(--space-2xl) var(--space-xl);
            text-align: center;
            border-bottom: 1px solid var(--border);
            background: linear-gradient(180deg, rgba(255,248,240,0.03) 0%, transparent 100%);
        }
        .header-restaurant .header-greeting {
            font-size: 0.75rem;
            font-weight: 500;
            color: var(--accent);
            letter-spacing: 0.18em;
            text-transform: uppercase;
            margin-bottom: var(--space-xs);
            opacity: 0;
            animation: headerFadeIn 0.6s var(--ease) 0.1s forwards;
        }
        .header-restaurant h1 {
            font-family: var(--font-serif);
            font-size: 1.75rem;
            font-weight: 600;
            color: var(--text);
            letter-spacing: 0.14em;
            text-transform: uppercase;
            line-height: 1.2;
            margin: 0;
            opacity: 0;
            animation: headerFadeIn 0.6s var(--ease) 0.2s forwards;
        }
        .header-restaurant .header-tagline {
            font-size: 0.7rem;
            font-weight: 400;
            color: var(--text-muted);
            margin-top: var(--space-xs);
            letter-spacing: 0.14em;
            text-transform: uppercase;
            opacity: 0;
            animation: headerFadeIn 0.6s var(--ease) 0.35s forwards;
        }
        .header-divider {
            width: 40px;
            height: 2px;
            margin: var(--space-lg) auto 0;
            background: linear-gradient(90deg, transparent, var(--accent), transparent);
            border-radius: 1px;
            opacity: 0;
            animation: headerFadeIn 0.5s var(--ease) 0.5s forwards;
        }
        @keyframes headerFadeIn { to { opacity: 1; } }
        .siparis-toplam-satir {
            text-align: center;
            font-size: 0.9rem;
            color: var(--text-muted);
            margin: 0;
            padding: var(--space-sm) var(--space-xl);
            border-bottom: 1px solid var(--border);
        }
        .siparis-toplam-satir #siparis-toplam-tutar {
            font-weight: 600;
            color: var(--accent);
        }
        .header .table-badge {
            display: inline-block;
            margin-top: var(--space-md);
            padding: var(--space-sm) var(--space-lg);
            background: linear-gradient(135deg, var(--accent-dim) 0%, rgba(201,162,39,0.08) 100%);
            color: var(--accent);
            font-size: 0.8rem;
            letter-spacing: 0.06em;
            border-radius: 999px;
            border: 1px solid rgba(201,162,39,0.28);
        }
        .no-table-msg {
            text-align: center;
            padding: var(--space-xl) var(--space-lg);
            font-size: 0.875rem;
            color: var(--text-muted);
            background: var(--bg-soft);
            border-bottom: 1px solid var(--border);
        }

        /* Kategoriler – yatay kaydırılabilir tek satır, sticky */
        .category-strip-wrap {
            position: sticky;
            top: 0;
            z-index: 50;
            background: linear-gradient(135deg, rgba(201,162,39,0.22) 0%, rgba(201,162,39,0.12) 100%);
            border-bottom: 1px solid rgba(201,162,39,0.25);
            padding: var(--space-md) 0;
            margin-left: max(var(--space-lg), var(--safe-left));
            margin-right: max(var(--space-lg), var(--safe-right));
        }
        .category-strip {
            overflow-x: auto;
            overflow-y: hidden;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
            padding: 0 max(var(--space-lg), var(--safe-left)) 0 max(var(--space-lg), var(--safe-right));
        }
        .category-strip::-webkit-scrollbar { display: none; }
        .category-strip-inner {
            display: flex;
            flex-wrap: nowrap;
            gap: var(--space-sm);
            align-items: center;
            min-width: min-content;
        }
        .category-strip a {
            display: inline-flex;
            align-items: center;
            flex-shrink: 0;
            padding: var(--space-sm) var(--space-xl);
            background: rgba(255,255,255,0.05);
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: 999px;
            color: var(--text);
            text-decoration: none;
            font-size: 0.9375rem;
            font-weight: 500;
            white-space: nowrap;
            transition: background 0.2s var(--ease), border-color 0.2s var(--ease), color 0.2s var(--ease);
            -webkit-tap-highlight-color: transparent;
            touch-action: manipulation;
        }
        .category-strip a:hover,
        .category-strip a:active {
            background: var(--accent-dim);
            border-color: rgba(201,162,39,0.4);
            color: var(--accent);
        }
        .category-strip a.is-placeholder { color: var(--text-muted); pointer-events: none; }
        .category-strip a.category-strip-link.is-active {
            background: var(--accent-dim);
            border-color: var(--accent);
            color: var(--accent);
        }

        .content {
            max-width: 520px;
            margin: 0 auto;
            padding: var(--space-2xl) var(--space-xl);
        }
        .category {
            margin-bottom: var(--space-3xl);
            scroll-margin-top: var(--space-lg);
        }
        .category-title {
            font-family: var(--font-serif);
            font-size: 1.1rem;
            font-weight: 500;
            color: var(--accent);
            letter-spacing: 0.12em;
            text-transform: uppercase;
            margin: 0 0 var(--space-xl) 0;
            padding-bottom: var(--space-sm);
            border-bottom: 1px solid var(--border);
            position: relative;
        }
        .category-title::before {
            content: '';
            position: absolute;
            left: 0;
            bottom: -1px;
            width: 2.5rem;
            height: 2px;
            background: linear-gradient(90deg, var(--accent) 0%, transparent 100%);
            border-radius: 1px;
        }
        .category-desc {
            font-size: 0.8125rem;
            font-weight: 400;
            color: var(--text-muted);
            margin-bottom: var(--space-xl);
            line-height: 1.6;
        }

        .product {
            display: grid;
            grid-template-columns: 88px 1fr auto auto;
            gap: var(--space-md) var(--space-xl);
            align-items: center;
            padding: var(--space-xl) 0;
            border-bottom: 1px solid var(--border);
            min-height: 88px;
            transition: opacity 0.35s var(--ease), transform 0.35s var(--ease);
            opacity: 0;
            transform: translateY(12px);
        }
        .product.is-visible {
            opacity: 1;
            transform: translateY(0);
        }
        @media (hover: hover) {
            .product.is-visible:hover { transform: translateY(-2px); }
        }
        .product:last-child { border-bottom: none; }
        .product-image-wrap {
            width: 88px;
            height: 88px;
            overflow: hidden;
            background: rgba(255,255,255,0.08);
            grid-row: 1 / 3;
            border-radius: var(--radius-sm);
        }
        .product-image { width: 100%; height: 100%; object-fit: cover; display: block; }
        .product.no-image .product-image-wrap { display: none; }
        .product.no-image { grid-template-columns: 1fr auto auto; }
        .product-info h3 {
            font-family: var(--font-serif);
            font-size: 1.1rem;
            font-weight: 500;
            color: var(--text);
            margin: 0 0 var(--space-xs) 0;
            line-height: 1.3;
        }
        .product-info .desc {
            font-size: 0.8125rem;
            font-weight: 400;
            color: var(--text-muted);
            line-height: 1.5;
            margin: 0;
        }
        .product-price { font-size: 0.9375rem; font-weight: 600; color: var(--accent); white-space: nowrap; }
        .product-actions { grid-column: 2 / -1; }
        .btn-add {
            display: inline-block;
            padding: var(--space-sm) var(--space-xl);
            background: linear-gradient(145deg, var(--accent) 0%, var(--accent-soft) 100%);
            color: var(--bg);
            border: none;
            border-radius: 999px;
            font-family: inherit;
            font-size: 0.875rem;
            font-weight: 600;
            cursor: pointer;
            min-height: 44px;
            min-width: 44px;
            box-shadow: 0 2px 10px rgba(201,162,39,0.28);
            transition: transform 0.2s var(--ease), box-shadow 0.25s var(--ease);
            -webkit-tap-highlight-color: transparent;
            touch-action: manipulation;
        }
        .btn-add:hover, .btn-add:active { transform: translateY(-2px); box-shadow: 0 4px 14px rgba(201,162,39,0.38); }
        .btn-add:disabled { opacity: 0.5; cursor: not-allowed; transform: none; }

        /* Sepet çubuğu */
        .sepet-bar {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: linear-gradient(180deg, var(--bg-soft) 0%, rgba(17,17,22,0.98) 100%);
            border-top: 1px solid var(--border);
            padding: var(--space-md) var(--space-xl);
            padding-bottom: calc(var(--space-md) + var(--safe-bottom));
            padding-left: calc(var(--space-xl) + var(--safe-left));
            padding-right: calc(var(--space-xl) + var(--safe-right));
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: var(--space-lg);
            z-index: 100;
            box-shadow: 0 -4px 24px rgba(0,0,0,0.25);
        }
        .sepet-bar .sepet-sol {
            flex: 1;
            min-width: 0;
            display: flex;
            align-items: center;
            gap: var(--space-md);
        }
        .sepet-bar .sepet-urunler {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: var(--space-xs) var(--space-sm);
            max-height: 2.6em;
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
        }
        .sepet-bar .sepet-chip {
            flex-shrink: 0;
            font-size: 0.8125rem;
            color: var(--text);
            background: rgba(255,255,255,0.08);
            border: 1px solid var(--border);
            padding: var(--space-xs) var(--space-sm);
            border-radius: 999px;
            white-space: nowrap;
        }
        .sepet-bar .sepet-chip .adet { color: var(--accent); font-weight: 600; }
        .sepet-bar .sepet-toplam {
            font-size: 0.9375rem;
            font-weight: 600;
            color: var(--accent);
            white-space: nowrap;
            flex-shrink: 0;
        }
        .sepet-bar .sepet-bos { color: var(--text-muted); font-size: 0.875rem; }
        .sepet-bar .sepet-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: var(--space-md) var(--space-xl);
            background: linear-gradient(145deg, var(--accent) 0%, var(--accent-soft) 100%);
            color: var(--bg);
            text-decoration: none;
            font-weight: 600;
            font-size: 0.9375rem;
            border-radius: 999px;
            white-space: nowrap;
            min-height: 48px;
            box-shadow: 0 2px 12px rgba(201,162,39,0.32);
            transition: transform 0.2s var(--ease), box-shadow 0.25s var(--ease);
            -webkit-tap-highlight-color: transparent;
            touch-action: manipulation;
        }
        .sepet-bar .sepet-btn:hover { transform: translateY(-2px); box-shadow: 0 4px 16px rgba(201,162,39,0.42); }
        .sepet-bar .sepet-btn.pasif { pointer-events: none; opacity: 0.5; transform: none; }
        @media (max-width: 540px) {
            .sepet-bar {
                padding: var(--space-md) max(var(--space-lg), var(--safe-left)) calc(var(--space-md) + var(--safe-bottom)) max(var(--space-lg), var(--safe-right));
                gap: var(--space-md);
            }
            .sepet-bar .sepet-urunler { max-height: 2.4em; font-size: 0.8125rem; }
            .sepet-bar .sepet-chip { padding: var(--space-xs) var(--space-sm); }
            .sepet-bar .sepet-toplam { font-size: 0.875rem; }
            .sepet-bar .sepet-btn { padding: var(--space-md) var(--space-xl); min-height: 48px; font-size: 0.875rem; }
        }

        /* Tablet */
        @media (max-width: 768px) {
            .theme-panel { margin-left: max(var(--space-sm), var(--safe-left)); margin-right: max(var(--space-sm), var(--safe-right)); }
            .content { padding: var(--space-xl) max(var(--space-md), var(--safe-left)) var(--space-2xl) max(var(--space-md), var(--safe-right)); }
        }

        /* Masaüstü */
        @media (min-width: 1024px) {
            .theme-panel {
                max-width: 1000px;
                margin: 0 auto;
                padding: 0;
                min-height: 85vh;
                box-shadow: 0 12px 48px rgba(0,0,0,0.4);
                border-radius: var(--radius-lg);
                overflow: hidden;
                display: flex;
                flex-direction: column;
            }
            .header { padding: var(--space-2xl) var(--space-2xl) var(--space-lg); flex-shrink: 0; }
            .header h1 { font-size: 1.65rem; letter-spacing: 0.12em; }
            .menu-app {
                display: flex;
                flex-direction: column;
                flex: 1;
                min-height: 0;
            }
            .menu-app .category-strip-wrap { flex-shrink: 0; }
            .menu-app .content {
                flex: 1;
                min-width: 0;
                max-width: none;
                padding: var(--space-2xl) var(--space-3xl) var(--space-3xl);
                overflow-y: auto;
            }
            .sepet-bar { max-width: 1000px; left: 50%; transform: translateX(-50%); border-radius: var(--radius) var(--radius) 0 0; }
            .category { margin-bottom: var(--space-3xl); }
            .category-title { font-size: 1.125rem; margin-bottom: var(--space-2xl); }
            .product { padding: var(--space-xl) 0; min-height: 96px; }
            .product-image-wrap { width: 96px; height: 96px; }
            .product-info h3 { font-size: 1.125rem; }
            .product-price { font-size: 1rem; }
        }
        @media (min-width: 1280px) {
            .theme-panel { max-width: 1100px; }
            .menu-app .content { padding: var(--space-3xl); }
            .sepet-bar { max-width: 1100px; left: 50%; transform: translateX(-50%); border-radius: var(--radius) var(--radius) 0 0; }
        }

        /* Mobil */
        @media (max-width: 540px) {
            body { padding-bottom: calc(5rem + var(--safe-bottom)); }
            .header {
                padding: calc(var(--space-lg) + var(--safe-top)) max(var(--space-lg), var(--safe-left)) var(--space-md) max(var(--space-lg), var(--safe-right));
            }
            .header-restaurant h1 { font-size: 1.35rem; letter-spacing: 0.1em; }
            .header-restaurant .header-greeting { font-size: 0.7rem; letter-spacing: 0.12em; }
            .header-restaurant .header-tagline { font-size: 0.625rem; letter-spacing: 0.1em; }
            .header .table-badge {
                padding: var(--space-sm) var(--space-md);
                font-size: 0.8125rem;
                margin-top: var(--space-xs);
                min-height: 44px;
                display: inline-flex;
                align-items: center;
                -webkit-tap-highlight-color: transparent;
            }
            .category-strip-wrap { padding: var(--space-sm) 0; }
            .category-strip a { padding: var(--space-sm) var(--space-lg); font-size: 0.875rem; min-height: 44px; align-items: center; }
            .content { padding: var(--space-lg) max(var(--space-md), var(--safe-left)) var(--space-2xl) max(var(--space-md), var(--safe-right)); }
            .category { margin-bottom: var(--space-3xl); scroll-margin-top: var(--space-lg); }
            .category-title {
                font-size: 1rem;
                margin-bottom: var(--space-lg);
                padding-bottom: var(--space-sm);
                letter-spacing: 0.1em;
            }
            .category-desc { font-size: 0.8125rem; margin-bottom: var(--space-lg); }
            .product {
                display: grid;
                grid-template-columns: 80px 1fr;
                grid-template-rows: auto auto auto;
                gap: var(--space-sm) var(--space-md);
                padding: var(--space-xl);
                margin-bottom: var(--space-md);
                background: linear-gradient(145deg, rgba(255,255,255,0.06) 0%, rgba(255,255,255,0.02) 100%);
                border-radius: var(--radius);
                border: 1px solid var(--border);
                box-shadow: 0 2px 8px rgba(0,0,0,0.06);
                align-items: start;
                min-height: auto;
            }
            .product:last-child { margin-bottom: var(--space-lg); }
            .product-image-wrap {
                grid-row: 1 / 4;
                width: 80px;
                height: 80px;
                border-radius: var(--radius-sm);
                overflow: hidden;
            }
            .product.no-image .product-image-wrap { display: none; }
            .product.no-image { grid-template-columns: 1fr; }
            .product.no-image .product-info { grid-column: 1; }
            .product.no-image .product-price { grid-column: 1; }
            .product.no-image .product-actions { grid-column: 1; }
            .product-info { grid-column: 2; grid-row: 1; min-width: 0; }
            .product-info h3 { font-size: 1rem; margin-bottom: var(--space-xs); line-height: 1.35; }
            .product-info .desc { font-size: 0.8125rem; line-height: 1.45; margin: 0; }
            .product-price { grid-column: 2; grid-row: 2; font-size: 0.9375rem; font-weight: 600; }
            .product-actions { grid-column: 1 / -1; grid-row: 3; }
            .product-actions .btn-add {
                width: 100%;
                padding: var(--space-md) var(--space-lg);
                min-height: 48px;
                font-size: 0.875rem;
                border-radius: 999px;
            }
            .test-table-wrap { margin: 0 max(var(--space-md), var(--safe-left)) var(--space-lg); padding: var(--space-lg); border-radius: var(--radius); }
            .test-table-wrap a { min-height: 48px; padding: var(--space-sm) var(--space-lg); font-size: 0.875rem; display: inline-flex; align-items: center; justify-content: center; -webkit-tap-highlight-color: transparent; touch-action: manipulation; }
            .no-table-msg { padding: var(--space-md) max(var(--space-lg), var(--safe-left)); font-size: 0.875rem; }
            .empty-state { padding: var(--space-3xl) var(--space-lg); font-size: 0.875rem; }
        }
        @media (max-width: 380px) {
            .theme-panel { margin-left: max(var(--space-xs), var(--safe-left)); margin-right: max(var(--space-xs), var(--safe-right)); }
            .product { grid-template-columns: 72px 1fr; gap: var(--space-sm); padding: var(--space-md); }
            .product-image-wrap { width: 72px; height: 72px; }
            .header h1 { font-size: 1.2rem; }
            .product-info h3 { font-size: 0.9375rem; }
        }

        /* Sipariş durumu */
        .siparis-durum-dropdown {
            position: relative;
            margin: 0 var(--space-xl) var(--space-lg);
        }
        .siparis-durum-trigger {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: var(--space-sm);
            padding: var(--space-md) var(--space-xl);
            background: linear-gradient(145deg, rgba(255,255,255,0.06) 0%, rgba(255,255,255,0.02) 100%);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            color: var(--text);
            font-family: inherit;
            font-size: 0.9375rem;
            font-weight: 500;
            cursor: pointer;
            min-height: 50px;
            transition: all 0.22s var(--ease);
            -webkit-tap-highlight-color: transparent;
        }
        .siparis-durum-trigger:hover {
            background: linear-gradient(145deg, rgba(255,255,255,0.08) 0%, rgba(255,255,255,0.04) 100%);
            border-color: rgba(255,255,255,0.1);
        }
        .siparis-durum-trigger .arrow {
            font-size: 0.65rem;
            color: var(--text-muted);
            width: 28px;
            height: 28px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(255,255,255,0.06);
            border-radius: 50%;
            transition: transform 0.25s var(--ease), color 0.2s var(--ease);
        }
        .siparis-durum-dropdown.open .siparis-durum-trigger {
            border-color: rgba(129,199,132,0.4);
            box-shadow: 0 0 0 1px rgba(129,199,132,0.15);
        }
        .siparis-durum-dropdown.open .siparis-durum-trigger .arrow { transform: rotate(180deg); color: #81c784; }
        .siparis-durum-baslik {
            font-size: 0.6875rem;
            font-weight: 600;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.08em;
            padding: var(--space-md) var(--space-xl) var(--space-xs);
            margin: 0;
            border-bottom: 1px solid var(--border);
        }
        .siparis-durum-baslik:first-child { padding-top: var(--space-md); }
        .siparis-durum-bos {
            padding: var(--space-lg) var(--space-xl);
            margin: 0;
            font-size: 0.875rem;
            color: var(--text-muted);
        }
        .siparis-durum-panel {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            margin-top: var(--space-xs);
            background: linear-gradient(180deg, var(--surface2) 0%, var(--surface) 100%);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: 0 12px 36px rgba(0,0,0,0.3), 0 0 0 1px var(--border);
            z-index: 90;
            max-height: min(50vh, 320px);
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
            display: none;
        }
        .siparis-durum-dropdown.open .siparis-durum-panel { display: block; }
        .siparis-durumlari-listesi { list-style: none; padding: var(--space-sm) 0; margin: 0; }
        .siparis-durum-satir {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: var(--space-sm) var(--space-lg);
            padding: var(--space-md) var(--space-xl);
            border-bottom: 1px solid var(--border);
            font-size: 0.875rem;
            transition: background 0.15s var(--ease);
        }
        .siparis-durum-satir:hover { background: rgba(255,255,255,0.03); }
        .siparis-durum-satir:last-child { border-bottom: none; }
        .siparis-durum-no { font-weight: 600; color: var(--accent); font-size: 0.9375rem; }
        .siparis-durum-zaman { color: var(--text-muted); font-size: 0.8125rem; }
        .siparis-durum-badge {
            padding: var(--space-xs) var(--space-sm);
            border-radius: 999px;
            font-size: 0.8125rem;
            font-weight: 600;
            letter-spacing: 0.02em;
        }
        .siparis-durum-new .siparis-durum-badge { background: rgba(255, 183, 77, 0.22); color: #ffb74d; }
        .siparis-durum-preparing .siparis-durum-badge { background: rgba(100, 181, 246, 0.22); color: #64b5f6; }
        .siparis-durum-ready .siparis-durum-badge,
        .siparis-durum-delivered .siparis-durum-badge { background: rgba(129, 199, 132, 0.22); color: #81c784; }
        .siparis-durum-paid .siparis-durum-badge { background: var(--success-bg); color: #a5d6a7; }
        .siparis-durum-cancelled .siparis-durum-badge { background: var(--error-bg); color: #ef9a9a; }
        .siparis-durum-adet { color: var(--text-muted); font-size: 0.8125rem; }

        /* Menu yazısı ve altı – sipariş durumları ile aynı kutu stili */
        .menu-section {
            background: linear-gradient(145deg, rgba(255,255,255,0.06) 0%, rgba(255,255,255,0.02) 100%);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            margin: 0 var(--space-xl) var(--space-lg);
            padding: var(--space-lg) 0 var(--space-md) 0;
            overflow: hidden;
        }
        .menu-section .menu-label {
            font-size: 0.75rem;
            font-weight: 500;
            color: var(--accent);
            letter-spacing: 0.18em;
            text-transform: uppercase;
            text-align: center;
            margin: 0 0 var(--space-md) 0;
            padding: 0 var(--space-xl);
        }

        @media (max-width: 540px) {
            .siparis-durum-dropdown { margin: 0 max(var(--space-lg), var(--safe-left)) var(--space-lg) max(var(--space-lg), var(--safe-right)); }
            .menu-section { margin: 0 max(var(--space-lg), var(--safe-left)) var(--space-lg) max(var(--space-lg), var(--safe-right)); }
            .siparis-durum-trigger { padding: var(--space-md) var(--space-xl); min-height: 48px; }
            .siparis-durum-panel { max-height: min(45vh, 280px); }
            .siparis-durum-satir { padding: var(--space-sm) var(--space-xl); gap: var(--space-xs) var(--space-md); font-size: 0.8125rem; }
            .siparis-durum-badge { padding: var(--space-xs) var(--space-sm); font-size: 0.75rem; }
        }

        .empty-state {
            text-align: center;
            padding: var(--space-3xl) var(--space-lg);
            font-size: 0.875rem;
            font-weight: 400;
            color: var(--text-muted);
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/body_bg.php'; ?>
    <div class="theme-panel">
    <header class="header header-restaurant">
        <p class="header-greeting"><?= htmlspecialchars($greeting) ?></p>
        <h1>BEYRUT MENU</h1>
        <p class="header-tagline">sipariş oluştur</p>
        <div class="header-divider" aria-hidden="true"></div>
        <?php if ($tableNumber !== null && $tableNumber !== ''): ?>
        <span class="table-badge" id="header-table-badge">Masa <?= htmlspecialchars($tableNumber) ?></span>
        <?php if (!empty($_SESSION['waiter_selected_table'])): ?>
        <a href="waiter_tables.php" class="table-badge" style="margin-left: var(--space-sm); text-decoration: none; border-color: rgba(201,162,39,0.5);">Başka masa</a>
        <?php endif; ?>
        <?php endif; ?>
    </header>

    <?php if ($tableNumber !== null && $tableNumber !== ''): ?>
    <p class="siparis-toplam-satir">Siparişlerin toplamı: <span id="siparis-toplam-tutar"><?= number_format($deliveredTotal, 2, ',', '.') ?> ₺</span></p>
    <?php endif; ?>

    <?php if ($tableNumber !== null && $tableNumber !== ''): ?>
    <div class="siparis-durum-dropdown" id="siparis-durum-dropdown" data-table="<?= htmlspecialchars($tableNumber) ?>">
        <button type="button" class="siparis-durum-trigger" id="siparis-durum-trigger" aria-expanded="false" aria-haspopup="true" aria-controls="siparis-durum-panel">
            <span>Sipariş durumları</span>
            <span class="arrow" aria-hidden="true">▼</span>
        </button>
        <div class="siparis-durum-panel" id="siparis-durum-panel">
            <div id="siparis-durum-listesi">
                <?php if (count($activeTableOrders) > 0): ?>
                <p class="siparis-durum-baslik">Güncel siparişler</p>
                <ul class="siparis-durumlari-listesi" id="siparis-durum-aktif">
                    <?php foreach ($activeTableOrders as $ord):
                        $status = $ord['status'] ?? 'new';
                        $label = $orderStatusLabels[$status] ?? $status;
                        $created = !empty($ord['created_at']) ? date('d.m.Y H:i', strtotime($ord['created_at'])) : '—';
                        $itemCount = array_sum(array_map(fn($i) => (int)($i['quantity'] ?? 0), $ord['items'] ?? []));
                    ?>
                    <li class="siparis-durum-satir siparis-durum-<?= htmlspecialchars($status) ?>">
                        <span class="siparis-durum-no">#<?= (int)$ord['id'] ?></span>
                        <span class="siparis-durum-zaman"><?= htmlspecialchars($created) ?></span>
                        <span class="siparis-durum-badge"><?= htmlspecialchars($label) ?></span>
                        <?php if ($itemCount > 0): ?><span class="siparis-durum-adet"><?= $itemCount ?> ürün</span><?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
                <?php if (count($historyTableOrders) > 0): ?>
                <p class="siparis-durum-baslik">Sipariş geçmişi</p>
                <ul class="siparis-durumlari-listesi" id="siparis-durum-gecmis">
                    <?php foreach ($historyTableOrders as $ord):
                        $status = $ord['status'] ?? 'ready';
                        $label = $orderStatusLabels[$status] ?? $status;
                        $created = !empty($ord['created_at']) ? date('d.m.Y H:i', strtotime($ord['created_at'])) : '—';
                        $itemCount = array_sum(array_map(fn($i) => (int)($i['quantity'] ?? 0), $ord['items'] ?? []));
                    ?>
                    <li class="siparis-durum-satir siparis-durum-<?= htmlspecialchars($status) ?>">
                        <span class="siparis-durum-no">#<?= (int)$ord['id'] ?></span>
                        <span class="siparis-durum-zaman"><?= htmlspecialchars($created) ?></span>
                        <span class="siparis-durum-badge"><?= htmlspecialchars($label) ?></span>
                        <?php if ($itemCount > 0): ?><span class="siparis-durum-adet"><?= $itemCount ?> ürün</span><?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
                <?php if (count($activeTableOrders) === 0 && count($historyTableOrders) === 0): ?>
                <p class="siparis-durum-bos">Henüz sipariş yok.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($tableNumber === null || $tableNumber === ''): ?>
    <?php
    $tokenError = !empty($_SESSION['token_error']);
    if ($tokenError) unset($_SESSION['token_error']);
    ?>
    <p class="no-table-msg"><?= $tokenError ? 'Bu masa kodu tanınmadı. Lütfen masanızdaki QR kodu tekrar okutun veya garsonunuzla iletişime geçin.' : 'Sipariş vermek için masanızdaki QR kodu okutun. Masalara sadece masada bulunan QR kod ile girilebilir.' ?></p>
    <?php endif; ?>

    <?php if (true): /* Menü alanı: kategoriler varsa listelenir, yoksa İçecekler / Yemek placeholder */ ?>
    <div class="menu-section">
    <p class="menu-label">menu</p>
    <div class="menu-app">
    <div class="category-strip-wrap">
        <div class="category-strip" id="category-strip">
            <div class="category-strip-inner">
                <a href="#all" class="category-strip-link category-strip-all" data-filter="all">Tümü</a>
                <?php if (!empty($menu)): ?>
                    <?php foreach ($menu as $cat): ?>
                    <a href="#cat-<?= (int)$cat['id'] ?>" class="category-strip-link" data-filter="cat-<?= (int)$cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <a href="javascript:void(0)" class="is-placeholder">İçecekler</a>
                    <a href="javascript:void(0)" class="is-placeholder">Yemek</a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <main class="content">
        <?php if (!empty($menu)): $productIndex = 0; foreach ($menu as $cat): ?>
        <section class="category" id="cat-<?= (int)$cat['id'] ?>">
            <h2 class="category-title"><?= htmlspecialchars($cat['name']) ?></h2>
            <?php if (!empty($cat['description'])): ?><p class="category-desc"><?= htmlspecialchars($cat['description']) ?></p><?php endif; ?>
            <?php if (!empty($cat['products'])): ?>
                <?php foreach ($cat['products'] as $p):
                    $hasImg = !empty($p['image_url']);
                    $imgSrc = $hasImg ? (strpos($p['image_url'], 'http') === 0 ? $p['image_url'] : (BASE_URL . '/' . $p['image_url'])) : '';
                    $productIndex++;
                ?>
                <article class="product<?= $hasImg ? '' : ' no-image' ?>" data-index="<?= $productIndex ?>">
                    <?php if ($hasImg && $imgSrc): ?>
                    <div class="product-image-wrap">
                        <img class="product-image" src="<?= htmlspecialchars($imgSrc) ?>" alt="<?= htmlspecialchars($p['name']) ?>" loading="lazy">
                    </div>
                    <?php endif; ?>
                    <div class="product-info">
                        <h3><?= htmlspecialchars($p['name']) ?></h3>
                        <?php if (!empty($p['description'])): ?><p class="desc"><?= htmlspecialchars($p['description']) ?></p><?php endif; ?>
                    </div>
                    <span class="product-price"><?= number_format((float)$p['price'], 2, ',', '.') ?> ₺</span>
                    <?php if ($tableNumber !== null && $tableNumber !== ''): ?>
                    <div class="product-actions">
                        <form method="post" class="js-cart-form" style="display:inline;">
                            <input type="hidden" name="add_to_cart" value="1">
                            <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                            <input type="hidden" name="product_name" value="<?= htmlspecialchars($p['name']) ?>">
                            <input type="hidden" name="product_price" value="<?= (float)$p['price'] ?>">
                            <input type="hidden" name="quantity" value="1">
                            <button type="submit" class="btn-add">Sepete ekle</button>
                        </form>
                    </div>
                    <?php endif; ?>
                </article>
                <?php endforeach; ?>
            <?php else: ?>
            <p class="empty-state">Bu kategoride henüz ürün yok.</p>
            <?php endif; ?>
        </section>
        <?php endforeach; else: ?>
        <p class="empty-state">Henüz kategori yok. Admin panelinden İçecekler, Yemek gibi kategoriler ekleyebilirsiniz.</p>
        <?php endif; ?>
    </main>
    </div><!-- .menu-app -->
    </div><!-- .menu-section -->
    <?php endif; ?>
    </div>

    <?php if ($tableNumber !== null && $tableNumber !== ''): ?>
    <div class="sepet-bar" id="sepet-bar">
        <div class="sepet-sol">
            <div class="sepet-urunler" id="sepet-urunler">
                <?php foreach ($cart as $c):
                    $ad = isset($c['product_name']) ? (string)$c['product_name'] : (isset($c['name']) ? (string)$c['name'] : '');
                    $adet = (int)($c['quantity'] ?? 0);
                    if ($ad === '' && $adet < 1) continue;
                ?>
                <span class="sepet-chip"><?= htmlspecialchars($ad) ?> <span class="adet">× <?= $adet ?></span></span>
                <?php endforeach; ?>
            </div>
            <span class="sepet-toplam" id="sepet-toplam"><?= $cartCount > 0 ? (number_format($cartTotal, 2, ',', '.') . ' ₺') : '' ?></span>
            <span class="sepet-bos" id="sepet-bos" <?= $cartCount > 0 ? ' style="display:none;"' : '' ?>>Sepet boş</span>
        </div>
        <a href="<?= $cartCount > 0 ? 'checkout.php' : '#' ?>" id="sepet-tamamla" class="sepet-btn <?= $cartCount > 0 ? '' : 'pasif' ?>">Sepeti tamamla</a>
    </div>
    <?php endif; ?>

    <script>
    (function() {
        var strip = document.getElementById('category-strip');
        var content = document.querySelector('.content');
        if (!strip || !content) return;
        var sections = content.querySelectorAll('.category');
        function showOnly(id) {
            sections.forEach(function(section) {
                section.style.display = (id === 'all' || section.id === id) ? '' : 'none';
            });
            strip.querySelectorAll('.category-strip-link').forEach(function(link) {
                var filter = link.getAttribute('data-filter');
                link.classList.toggle('is-active', filter === id);
            });
        }
        strip.querySelectorAll('.category-strip-link').forEach(function(a) {
            a.addEventListener('click', function(e) {
                var href = a.getAttribute('href');
                if (href === '#all') {
                    e.preventDefault();
                    showOnly('all');
                    return;
                }
                if (href && href.indexOf('#cat-') === 0) {
                    e.preventDefault();
                    var id = href.slice(1);
                    showOnly(id);
                    var el = document.getElementById(id);
                    if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        });
        showOnly('all');
    })();
    (function() {
        var products = document.querySelectorAll('.content .product[data-index]');
        if (products.length && 'IntersectionObserver' in window) {
            var io = new IntersectionObserver(function(entries) {
                entries.forEach(function(entry) {
                    if (entry.isIntersecting) {
                        var el = entry.target;
                        var idx = parseInt(el.getAttribute('data-index'), 10) || 0;
                        var delay = Math.min(idx * 45, 400);
                        setTimeout(function() { el.classList.add('is-visible'); }, delay);
                        io.unobserve(el);
                    }
                });
            }, { rootMargin: '0px 0px -40px 0px', threshold: 0.05 });
            products.forEach(function(p) { io.observe(p); });
        } else {
            document.querySelectorAll('.content .product').forEach(function(p) { p.classList.add('is-visible'); });
        }
    })();
    (function() {
        var sdWrap = document.getElementById('siparis-durum-dropdown');
        var sdTrigger = document.getElementById('siparis-durum-trigger');
        var sdList = document.getElementById('siparis-durum-listesi');
        if (!sdWrap || !sdTrigger) return;
        sdTrigger.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            sdWrap.classList.toggle('open');
            sdTrigger.setAttribute('aria-expanded', sdWrap.classList.contains('open'));
        });
        document.addEventListener('click', function(e) {
            if (sdWrap.classList.contains('open') && !sdWrap.contains(e.target)) {
                sdWrap.classList.remove('open');
                sdTrigger.setAttribute('aria-expanded', 'false');
            }
        });
        function escapeHtml(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
        function formatTime(createdAt) {
            if (!createdAt) return '—';
            var d = new Date(createdAt);
            if (isNaN(d.getTime())) return createdAt;
            var pad = function(n) { return n < 10 ? '0' + n : n; };
            return pad(d.getDate()) + '.' + pad(d.getMonth() + 1) + '.' + d.getFullYear() + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
        }
        var activeStatuses = ['new', 'preparing', 'ready', 'delivered'];
        var historyStatuses = ['cancelled'];
        function rowHtml(o) {
            return '<li class="siparis-durum-satir siparis-durum-' + escapeHtml(o.status) + '">' +
                '<span class="siparis-durum-no">#' + o.id + '</span>' +
                '<span class="siparis-durum-zaman">' + escapeHtml(formatTime(o.created_at)) + '</span>' +
                '<span class="siparis-durum-badge">' + escapeHtml(o.label) + '</span>' +
                (o.items_count > 0 ? '<span class="siparis-durum-adet">' + o.items_count + ' ürün</span>' : '') + '</li>';
        }
        function refreshSiparisDurum() {
            var table = sdWrap.getAttribute('data-table');
            if (!table) return;
            fetch('table_orders_api.php?table=' + encodeURIComponent(table))
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.table_number != null && data.table_number !== '') {
                        var badge = document.getElementById('header-table-badge');
                        if (badge) badge.textContent = 'Masa ' + String(data.table_number);
                        sdWrap.setAttribute('data-table', String(data.table_number));
                    }
                    if (typeof data.delivered_total === 'number') {
                        var siparisToplamEl = document.getElementById('siparis-toplam-tutar');
                        if (siparisToplamEl) siparisToplamEl.textContent = Number(data.delivered_total).toFixed(2).replace('.', ',') + ' ₺';
                    }
                    var orders = data.orders || [];
                    if (!sdList) return;
                    var active = orders.filter(function(o) { return activeStatuses.indexOf(o.status) !== -1; });
                    var history = orders.filter(function(o) { return historyStatuses.indexOf(o.status) !== -1; });
                    var html = '';
                    if (active.length > 0) {
                        html += '<p class="siparis-durum-baslik">Güncel siparişler</p><ul class="siparis-durumlari-listesi">' + active.map(rowHtml).join('') + '</ul>';
                    }
                    if (history.length > 0) {
                        html += '<p class="siparis-durum-baslik">Sipariş geçmişi</p><ul class="siparis-durumlari-listesi">' + history.map(rowHtml).join('') + '</ul>';
                    }
                    if (active.length === 0 && history.length === 0) {
                        html = '<p class="siparis-durum-bos">Henüz sipariş yok.</p>';
                    }
                    sdList.innerHTML = html;
                    // Admin/garson masaya eklediğinde telefonda sepet anlık güncellensin
                    if (typeof data.cart_count === 'number' && typeof window.sepetGuncelle === 'function') {
                        window.sepetGuncelle(data.cart_count, data.cart_total || 0, data.cart_items || []);
                    }
                })
                .catch(function() {});
        }
        window.refreshSiparisDurum = refreshSiparisDurum;
        refreshSiparisDurum();
        setInterval(refreshSiparisDurum, 5000);
        document.addEventListener('visibilitychange', function() { if (document.visibilityState === 'visible') refreshSiparisDurum(); });
        sdTrigger.addEventListener('click', function() { refreshSiparisDurum(); }, true);
    })();
    </script>
    <?php if ($tableNumber !== null && $tableNumber !== ''): ?>
    <script>
    (function() {
        var sepetUrunler = document.getElementById('sepet-urunler');
        var sepetToplam = document.getElementById('sepet-toplam');
        var sepetBos = document.getElementById('sepet-bos');
        var sepetTamamla = document.getElementById('sepet-tamamla');
        function formatMoney(n) {
            return Number(n).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        }
        function escapeHtml(s) {
            var d = document.createElement('div');
            d.textContent = s;
            return d.innerHTML;
        }
        function sepetGuncelle(count, total, items) {
            if (sepetUrunler) {
                if (items && Array.isArray(items) && items.length > 0) {
                    sepetUrunler.innerHTML = items.map(function(i) {
                        var ad = (i.product_name != null ? i.product_name : i.name) || '';
                        var adet = i.quantity != null ? i.quantity : 0;
                        return '<span class="sepet-chip">' + escapeHtml(String(ad)) + ' <span class="adet">× ' + Number(adet) + '</span></span>';
                    }).join('');
                } else {
                    sepetUrunler.innerHTML = '';
                }
            }
            if (sepetToplam) sepetToplam.textContent = count > 0 ? formatMoney(total) + ' ₺' : '';
            if (sepetBos) sepetBos.style.display = count > 0 ? 'none' : '';
            if (sepetTamamla) {
                if (count > 0) {
                    sepetTamamla.href = 'checkout.php';
                    sepetTamamla.classList.remove('pasif');
                } else {
                    sepetTamamla.href = '#';
                    sepetTamamla.classList.add('pasif');
                }
            }
        }
        window.sepetGuncelle = sepetGuncelle;
        document.querySelectorAll('.js-cart-form').forEach(function(form) {
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                var btn = form.querySelector('button[type="submit"]');
                var origText = btn ? btn.textContent : '';
                if (btn) { btn.disabled = true; btn.textContent = 'Ekleniyor…'; }
                var fd = new FormData(form);
                fetch('cart_add.php', { method: 'POST', body: fd })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (data.ok) {
                            sepetGuncelle(data.cart_count, data.cart_total, data.cart_items);
                            if (window.refreshSiparisDurum) window.refreshSiparisDurum();
                            if (btn) { btn.textContent = 'Eklendi ✓'; setTimeout(function() { btn.textContent = origText; }, 1200); }
                        } else if (btn) btn.textContent = origText;
                        if (btn) btn.disabled = false;
                    })
                    .catch(function() {
                        if (btn) { btn.textContent = origText; btn.disabled = false; }
                        form.submit();
                    });
            });
        });
    })();
    </script>
    <?php endif; ?>
</body>
</html>
