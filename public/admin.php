<?php
/**
 * QR Menü - Admin paneli (sekmeli, dinamik). Giriş server-side, şifre hash .env'de.
 */
session_start();
require_once __DIR__ . '/../app/bootstrap.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: admin_login.php', true, 303);
    exit;
}

use App\Services\MenuService;
use App\Services\OrderService;
use App\Services\InvoiceService;
use App\Services\TableService;
use App\Services\WaiterService;

$menu = new MenuService();
$orderService = new OrderService();
$invoiceService = new InvoiceService();
$message = isset($_GET['removed']) ? 'Ürün görseli kaldırıldı.' : '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save_category') {
        $menu->saveCategory([
            'id' => $_POST['category_id'] ?? null,
            'name' => trim($_POST['name'] ?? ''),
            'description' => trim($_POST['description'] ?? '') ?: null,
            'sort_order' => (int)($_POST['sort_order'] ?? 0),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ]);
        $message = 'Kategori kaydedildi.';
    } elseif ($action === 'delete_category' && !empty($_POST['id'])) {
        $menu->deleteCategory((int)$_POST['id']);
        $message = 'Kategori silindi.';
    } elseif ($action === 'save_product') {
        $productId = !empty($_POST['product_id']) ? (int)$_POST['product_id'] : null;
        $currentImage = $productId ? ($menu->getProductById($productId)['image_url'] ?? null) : null;
        $imageUrl = null;
        $uploadDir = __DIR__ . '/uploads/products/';
        if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);
        if (!empty($_POST['remove_image'])) {
            $imageUrl = null;
            if ($currentImage && strpos($currentImage, 'uploads/') === 0 && file_exists(__DIR__ . '/' . $currentImage)) {
                @unlink(__DIR__ . '/' . $currentImage);
            }
        } elseif (!empty($_FILES['product_image']['tmp_name']) && is_uploaded_file($_FILES['product_image']['tmp_name'])) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $_FILES['product_image']['tmp_name']);
            finfo_close($finfo);
            $allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
            if (!in_array($mime, $allowed)) $error = 'Sadece JPG, PNG, WebP veya GIF yükleyebilirsiniz.';
            elseif ($_FILES['product_image']['size'] > UPLOAD_MAX_SIZE) $error = 'Dosya en fazla 2 MB olabilir.';
            else {
                $ext = match($mime) { 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', default => 'jpg' };
                $filename = 'prod_' . uniqid() . '_' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES['product_image']['tmp_name'], $uploadDir . $filename)) {
                    $imageUrl = 'uploads/products/' . $filename;
                    if ($currentImage && strpos($currentImage, 'uploads/') === 0 && file_exists(__DIR__ . '/' . $currentImage)) @unlink(__DIR__ . '/' . $currentImage);
                } else $error = 'Dosya yüklenirken hata oluştu.';
            }
        } else {
            $imageUrl = trim($_POST['image_url'] ?? '') ?: $currentImage;
        }
        if (empty($error)) {
            $menu->saveProduct([
                'id' => $_POST['product_id'] ?? null,
                'category_id' => (int)($_POST['category_id'] ?? 0),
                'name' => trim($_POST['name'] ?? ''),
                'description' => trim($_POST['description'] ?? '') ?: null,
                'price' => (float)str_replace(',', '.', $_POST['price'] ?? '0'),
                'image_url' => $imageUrl,
                'sort_order' => (int)($_POST['sort_order'] ?? 0),
                'is_available' => isset($_POST['is_available']) ? 1 : 0,
            ]);
            $message = 'Ürün kaydedildi.';
            $editProduct = null;
        }
    } elseif ($action === 'delete_product' && !empty($_POST['id'])) {
        $menu->deleteProduct((int)$_POST['id']);
        $message = 'Ürün silindi.';
    } elseif ($action === 'remove_product_image' && !empty($_POST['id'])) {
        $productId = (int)$_POST['id'];
        $oldPath = $menu->removeProductImage($productId);
        if ($oldPath && strpos($oldPath, 'uploads/') === 0) {
            $fullPath = __DIR__ . '/' . $oldPath;
            if (file_exists($fullPath)) @unlink($fullPath);
        }
        header('Location: admin.php?removed=1#resimler');
        exit;
    } elseif ($action === 'create_missing_invoices') {
        $n = $invoiceService->createMissingForDeliveredOrders();
        $message = $n > 0 ? $n . ' fatura oluşturuldu.' : 'Eksik fatura yok.';
        header('Location: admin.php?invoices_created=' . $n . '#faturalar');
        exit;
    } elseif ($action === 'cancel_invoices' && !empty($_POST['invoice_ids']) && is_array($_POST['invoice_ids'])) {
        $n = $invoiceService->cancelInvoices($_POST['invoice_ids']);
        $message = $n > 0 ? $n . ' fatura iptal edildi.' : 'Fatura iptal edilemedi.';
        header('Location: admin.php?invoices_cancelled=' . $n . '#faturalar');
        exit;
    } elseif ($action === 'delete_invoices' && !empty($_POST['invoice_ids']) && is_array($_POST['invoice_ids'])) {
        $n = $invoiceService->deleteInvoices($_POST['invoice_ids']);
        $message = $n > 0 ? $n . ' fatura kaldırıldı.' : 'Fatura kaldırılamadı.';
        header('Location: admin.php?invoices_deleted=' . $n . '#faturalar');
        exit;
    } elseif ($action === 'payment_collect') {
        $paymentType = trim($_POST['payment_type'] ?? '');
        $invoiceIds = isset($_POST['payment_invoice_ids']) && is_array($_POST['payment_invoice_ids']) ? $_POST['payment_invoice_ids'] : [];
        if (in_array($paymentType, ['nakit', 'kart'], true) && !empty($invoiceIds)) {
            $n = $invoiceService->markInvoicesAsPaid($invoiceIds, $paymentType);
            if ($n > 0) {
                foreach ($invoiceIds as $invId) {
                    $inv = $invoiceService->getInvoiceWithOrder((int) $invId);
                    if ($inv && !empty($inv['order_id'])) {
                        $orderService->closeOrder((int) $inv['order_id']);
                    }
                }
                header('Location: admin.php?payment_ok=1#odeme-al');
                exit;
            }
        }
        header('Location: admin.php?payment_err=1#odeme-al');
        exit;
    } elseif ($action === 'ensure_tables') {
        $tableService = new TableService();
        $count = (int)($_POST['masa_count'] ?? 0);
        if ($count > 0) {
            $tableService->ensureTablesCount($count);
            $message = $count . ' masa hazır.';
        }
    } elseif ($action === 'repair_table_numbers') {
        $tableService = new TableService();
        $n = $tableService->renumberTableNumbers();
        $message = $n . ' masa numarası 1, 2, 3... olarak düzeltildi.';
        header('Location: admin.php#genel');
        exit;
    } elseif ($action === 'save_waiter') {
        try {
            $waiterService = new WaiterService();
            $id = !empty($_POST['waiter_id']) ? (int)$_POST['waiter_id'] : 0;
            $password = $_POST['waiter_password'] ?? '';
            if ($id === 0 && $password === '') {
                $error = 'Yeni garson için şifre zorunludur.';
            } else {
                $data = [
                    'id' => $id ?: null,
                    'ad' => trim($_POST['waiter_ad'] ?? ''),
                    'soyad' => trim($_POST['waiter_soyad'] ?? ''),
                    'username' => trim($_POST['waiter_username'] ?? ''),
                    'password' => $password,
                    'phone' => trim($_POST['waiter_phone'] ?? ''),
                    'is_active' => isset($_POST['waiter_is_active']),
                ];
                if ($id > 0) {
                    $data['id'] = $id;
                    $waiterService->update($data);
                    $message = 'Garson güncellendi.';
                } else {
                    $waiterService->create($data);
                    $message = 'Garson eklendi.';
                }
                header('Location: admin.php#garsonlar');
                exit;
            }
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
    } elseif ($action === 'delete_waiter' && !empty($_POST['id'])) {
        $waiterService = new WaiterService();
        $waiterService->delete((int)$_POST['id']);
        $message = 'Garson silindi.';
        header('Location: admin.php#garsonlar');
        exit;
    } elseif ($action === 'toggle_waiter_active' && !empty($_POST['id'])) {
        $waiterService = new WaiterService();
        $w = $waiterService->getById((int)$_POST['id']);
        if ($w) {
            $waiterService->setActive((int)$_POST['id'], (int)($w['is_active'] ?? 0) !== 1);
            $message = ($w['is_active'] ? 'Garson pasif yapıldı.' : 'Garson aktif yapıldı.');
        }
        header('Location: admin.php#garsonlar');
        exit;
    }
}

$tableService = new TableService();
$restaurantTables = $tableService->getAll();

$filterDateFrom = $_GET['invoice_date_from'] ?? '';
$filterDateTo = $_GET['invoice_date_to'] ?? '';
$filterPeriod = $_GET['invoice_period'] ?? '';
if ($filterPeriod === 'today') {
    $filterDateFrom = $filterDateTo = date('Y-m-d');
} elseif ($filterPeriod === 'week') {
    $filterDateFrom = date('Y-m-d', strtotime('monday this week'));
    $filterDateTo = date('Y-m-d');
}
$filterPaymentStatus = $_GET['invoice_payment'] ?? 'paid_or_cancelled';
$filterPaymentType = $_GET['invoice_type'] ?? '';
$filterSearch = $_GET['invoice_search'] ?? '';
$invoiceFilters = [
    'date_from' => $filterDateFrom,
    'date_to' => $filterDateTo,
    'payment_status' => $filterPaymentStatus,
    'payment_type' => $filterPaymentType,
    'search' => $filterSearch,
];
$invoices = $invoiceService->getInvoices($invoiceFilters, 200);
$invoiceSummary = $invoiceService->getSummary($filterDateFrom ?: null, $filterDateTo ?: null);
if (isset($_GET['invoices_created'])) {
    $message = (int)$_GET['invoices_created'] > 0 ? (int)$_GET['invoices_created'] . ' fatura oluşturuldu.' : 'Eksik fatura yok.';
}
if (isset($_GET['invoices_cancelled'])) {
    $message = (int)$_GET['invoices_cancelled'] > 0 ? (int)$_GET['invoices_cancelled'] . ' fatura iptal edildi.' : 'Fatura iptal edilemedi.';
}
if (isset($_GET['invoices_deleted'])) {
    $message = (int)$_GET['invoices_deleted'] > 0 ? (int)$_GET['invoices_deleted'] . ' fatura silindi.' : 'Fatura silinemedi.';
}

$paymentTableSelected = isset($_GET['payment_table']) ? trim($_GET['payment_table']) : '';
$paymentTables = $invoiceService->getTablesWithTotals();
$paymentTablesBekleyen = array_values(array_filter($paymentTables, fn($t) => (float)$t['pending'] > 0));
$paymentPendingAll = 0;
foreach ($paymentTables as $t) $paymentPendingAll += $t['pending'];
$pendingByTable = [];
foreach ($paymentTables as $t) $pendingByTable[trim((string)$t['table_number'])] = (float)$t['pending'];
// Taslak (mutfağa gönderilmemiş) siparişler ödeme listesinde görünmez; masa 5 gibi hayalet girişleri temizle
$orderService->cancelDraftOrdersForTable('5');
$activeTablesByStatus = $orderService->getActiveTablesWithOrderStatus();
$paymentStatusLabels = ['new' => 'Yeni sipariş', 'preparing' => 'Hazırlanıyor', 'delivered' => 'Teslim edildi'];
$paymentTableDetail = null;
if ($paymentTableSelected !== '') {
    $pendingInvs = $invoiceService->getPendingInvoicesByTable($paymentTableSelected);
    $orderIds = array_column($pendingInvs, 'order_id');
    $itemsByOrder = !empty($orderIds) ? $orderService->getOrderItemsBatch($orderIds) : [];
    $invsWithItems = [];
    foreach ($pendingInvs as $inv) {
        $inv['items'] = $itemsByOrder[(int)$inv['order_id']] ?? [];
        $invsWithItems[] = $inv;
    }
    $paymentTableDetail = [
        'label' => is_numeric(trim($paymentTableSelected)) ? 'Masa ' . trim($paymentTableSelected) : $paymentTableSelected,
        'pending' => array_sum(array_map(fn($i) => (float)$i['total'], $pendingInvs)),
        'invoices' => $invsWithItems,
    ];
}
$paymentSuccess = isset($_GET['payment_ok']) && $_GET['payment_ok'] == '1';
$paymentError = isset($_GET['payment_err']) && $_GET['payment_err'] == '1';

$categories = $menu->getAllCategories();
$editCategory = isset($_GET['edit_category']) ? $menu->getCategoryById((int)$_GET['edit_category']) : null;
$waiterService = new WaiterService();
$waiters = $waiterService->getAll();
$editWaiter = isset($_GET['edit_waiter']) ? $waiterService->getById((int)$_GET['edit_waiter']) : null;
$editProduct = isset($_GET['edit_product']) ? $menu->getProductById((int)$_GET['edit_product']) : null;
$productsWithImages = $menu->getProductsWithImages();
$menuUrl = BASE_URL . '/index.php';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0a0a0e">
    <meta http-equiv="refresh" content="30">
    <title>Admin – <?= htmlspecialchars(SITE_NAME) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="assets/css/theme.css" rel="stylesheet">
    <style>
        body { line-height: 1.5; min-height: 100vh; min-height: 100dvh; }
        .admin-wrap.theme-panel { max-width: 960px; margin: 0 auto; padding: 1.5rem 1.25rem; }
        @media (min-width: 1024px) {
            .admin-wrap.theme-panel {
                max-width: 1280px;
                padding: 0;
                min-height: 85vh;
                max-height: 95vh;
                display: flex;
                flex-direction: column;
                box-shadow: 0 12px 48px rgba(0,0,0,0.5);
                border-radius: var(--radius-lg);
                overflow: hidden;
            }
            .admin-header {
                flex-shrink: 0;
                padding: 1.25rem 1.5rem;
                margin-bottom: 0;
            }
            .admin-wrap .alert { margin: 0 1.5rem 0; flex-shrink: 0; }
            .admin-body {
                display: flex;
                flex: 1;
                min-height: 0;
                overflow: hidden;
            }
            .admin-body .tabs {
                width: 220px;
                flex-shrink: 0;
                flex-direction: column;
                gap: 0.25rem;
                margin-bottom: 0;
                padding: 1rem 0.75rem;
                background: rgba(0,0,0,0.2);
                border-right: 1px solid var(--border);
                overflow-y: auto;
            }
            .admin-body .tabs a {
                justify-content: flex-start;
                padding: 0.75rem 1rem;
                border-radius: var(--radius-sm);
                font-size: 0.9rem;
            }
            .admin-main {
                flex: 1;
                min-width: 0;
                overflow-y: auto;
                padding: 1.5rem 1.75rem;
            }
            .admin-main .card { padding: 1.75rem; margin-bottom: 1.5rem; }
            .masa-qr-grid { grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 1.5rem; }
        }
        @media (min-width: 1280px) {
            .admin-wrap.theme-panel { max-width: 1400px; }
            .admin-body .tabs { width: 240px; padding: 1.25rem 1rem; }
            .admin-main { padding: 2rem 2.25rem; }
        }
        @media (max-width: 768px) {
            .admin-wrap { padding: 1rem max(1rem, env(safe-area-inset-left)); padding-bottom: max(1.5rem, env(safe-area-inset-bottom)); }
            .tabs {
                gap: 0.35rem;
                flex-wrap: nowrap;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
                scrollbar-width: thin;
                padding-bottom: 0.25rem;
                margin-left: calc(-1 * max(1rem, var(--safe-left)));
                margin-right: calc(-1 * max(1rem, var(--safe-right)));
                padding-left: max(1rem, var(--safe-left));
                padding-right: max(1rem, var(--safe-right));
            }
            .tabs a { padding: 0.65rem 1rem; font-size: 0.9rem; flex-shrink: 0; min-height: 44px; }
            .card { overflow-x: auto; -webkit-overflow-scrolling: touch; }
            .card table { min-width: 520px; }
            .card.odeme-al { margin-left: 0; margin-right: 0; }
        }
        @media (max-width: 480px) {
            .admin-header { flex-direction: column; align-items: flex-start; }
            .admin-header h1 { font-size: 1.4rem; }
        }

        .admin-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--surface);
        }
        .admin-header h1 { font-family: var(--font-serif); font-size: 1.75rem; color: var(--accent); font-weight: 500; }
        .admin-header .preview-link {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background: var(--surface);
            color: var(--text);
            text-decoration: none;
            border-radius: var(--radius-sm);
            font-size: 0.9rem;
            font-weight: 500;
            transition: background var(--transition), transform 0.2s;
        }
        .admin-header .preview-link:hover { background: var(--accent-dim); color: var(--accent); transform: translateY(-1px); }

        .tabs {
            display: flex;
            gap: 0.25rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }
        .tabs a {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.25rem;
            background: var(--surface);
            color: var(--text-muted);
            text-decoration: none;
            border-radius: var(--radius-sm);
            font-weight: 500;
            font-size: 0.95rem;
            transition: all var(--transition);
        }
        .tabs a:hover { background: var(--surface2); color: var(--text); }
        .tabs a.active { background: var(--accent); color: var(--bg); }
        .tab-panel { display: none; animation: fadeIn 0.3s ease; }
        .tab-panel.active { display: block; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }

        .alert {
            padding: 0.9rem 1.1rem;
            border-radius: var(--radius-sm);
            margin-bottom: 1.25rem;
            font-size: 0.9rem;
            animation: fadeIn 0.3s ease;
        }
        .alert.success { background: var(--success-bg); color: #a5d6a7; border: 1px solid rgba(76, 175, 80, 0.3); }
        .alert.error { background: var(--error-bg); color: #ef9a9a; border: 1px solid rgba(198, 40, 40, 0.3); }

        .card {
            background: var(--bg-card);
            border-radius: var(--radius);
            padding: 1.5rem;
            margin-bottom: 1.25rem;
            border: 1px solid rgba(255,255,255,0.05);
            box-shadow: var(--shadow);
            transition: border-color var(--transition), box-shadow var(--transition);
        }
        .card:hover { border-color: rgba(255,255,255,0.08); box-shadow: 0 8px 32px rgba(0,0,0,0.4); }
        .card h2 { font-size: 1.1rem; color: var(--text-muted); margin-bottom: 1rem; font-weight: 600; }

        .qr-box {
            background: var(--surface);
            padding: 1rem 1.25rem;
            border-radius: var(--radius-sm);
            word-break: break-all;
            font-size: 0.9rem;
            margin-top: 0.75rem;
        }
        .qr-box strong { color: var(--accent); }
        .card p { color: var(--text-muted); font-size: 0.9rem; margin-top: 0.5rem; }
        .card a { color: var(--accent); text-decoration: none; }
        .card a:hover { text-decoration: underline; }

        input, textarea, select {
            width: 100%;
            padding: 0.7rem 1rem;
            border-radius: var(--radius-sm);
            border: 1px solid var(--surface2);
            background: var(--bg);
            color: var(--text);
            font-family: inherit;
            margin-bottom: 0.85rem;
            transition: border-color var(--transition);
        }
        input:hover, textarea:hover, select:hover {
            background: var(--bg); color: var(--text);
        }
        input:focus, select:focus, textarea:focus {
            outline: none;
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-dim);
            background: var(--bg); color: var(--text);
        }
        input[type="password"]:-webkit-autofill,
        input[type="password"]:-webkit-autofill:hover,
        input[type="password"]:-webkit-autofill:focus {
            -webkit-text-fill-color: var(--text);
            -webkit-box-shadow: 0 0 0 1000px var(--bg) inset;
            box-shadow: 0 0 0 1000px var(--bg) inset;
        }
        input[type="file"] { padding: 0.5rem 0; }
        input[type="checkbox"] { width: auto; margin: 0 0.5rem 0 0; }
        label { display: block; font-size: 0.9rem; margin-bottom: 0.4rem; color: var(--text-muted); }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.65rem 1.25rem;
            background: var(--accent);
            color: var(--bg);
            border: none;
            border-radius: var(--radius-sm);
            cursor: pointer;
            font-family: inherit;
            font-weight: 600;
            font-size: 0.9rem;
            transition: filter var(--transition), transform 0.15s;
        }
        .btn:hover { filter: brightness(1.12); transform: translateY(-1px); }
        .btn:active { transform: translateY(0); }
        .btn-sm { padding: 0.45rem 0.9rem; font-size: 0.85rem; }
        .btn-ghost { background: var(--surface2); color: var(--text); }
        .btn-ghost:hover { background: var(--surface); }
        .btn-danger { background: #b71c1c; color: #fff; }
        .btn-danger:hover { filter: brightness(1.15); }
        .flex { display: flex; gap: 0.5rem; flex-wrap: wrap; align-items: center; }

        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 0.75rem 0.6rem; border-bottom: 1px solid rgba(255,255,255,0.06); }
        th { color: var(--text-muted); font-weight: 600; font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.04em; }
        tr { transition: background 0.15s; }
        tr:hover { background: rgba(255,255,255,0.02); }

        .product-image-preview { margin: 0.75rem 0; }
        .product-image-preview img { width: 100px; height: 100px; object-fit: cover; border-radius: var(--radius-sm); border: 1px solid var(--surface2); }

        /* Eklenen resimler grid */
        .images-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            gap: 1.25rem;
        }
        .image-card {
            background: var(--surface);
            border-radius: var(--radius);
            overflow: hidden;
            border: 1px solid rgba(255,255,255,0.06);
            transition: transform var(--transition), box-shadow var(--transition);
        }
        .image-card:hover { transform: translateY(-4px); box-shadow: 0 12px 28px rgba(0,0,0,0.4); }
        .image-card .img-wrap {
            aspect-ratio: 1;
            overflow: hidden;
            background: var(--bg);
        }
        .image-card .img-wrap img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .image-card .info { padding: 1rem; }
        .image-card .info .name { font-weight: 600; font-size: 0.95rem; margin-bottom: 0.25rem; }
        .image-card .info .meta { font-size: 0.8rem; color: var(--text-muted); margin-bottom: 0.6rem; }
        .image-card .info .btn { flex: 1; justify-content: center; }
        .image-card .info .actions { display: flex; gap: 0.5rem; margin-top: 0.5rem; }
        .image-card .info .btn-remove { font-size: 0.8rem; padding: 0.4rem 0.7rem; background: transparent; color: var(--text-muted); border: 1px solid rgba(255,255,255,0.15); }
        .image-card .info .btn-remove:hover { color: #ef9a9a; border-color: rgba(239,154,154,0.4); }
        .images-empty { text-align: center; padding: 3rem 1rem; color: var(--text-muted); }
        .images-empty p { margin-top: 0.5rem; }
        .modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.6); display: none; align-items: center; justify-content: center; z-index: 1000; }
        .modal-overlay.active { display: flex; }
        .modal-box { background: var(--bg-card); border-radius: var(--radius); padding: 1.5rem; max-width: 420px; width: 90%; border: 1px solid var(--surface2); }
        .modal-box h3 { margin-bottom: 0.75rem; font-size: 1.1rem; }
        .modal-box .invoice-list { max-height: 120px; overflow-y: auto; margin: 1rem 0; padding: 0.5rem; background: var(--bg); border-radius: var(--radius-sm); font-size: 0.9rem; color: var(--text-muted); }
        .modal-box .actions { display: flex; gap: 0.75rem; margin-top: 1rem; justify-content: flex-end; }
        .modal-box .btn-no-cooldown { opacity: 0.6; pointer-events: none; }

        /* Ödeme al paneli */
        .odeme-al .alert.success {
            background: rgba(129, 199, 132, 0.12);
            color: #81c784;
            border: 1px solid rgba(129, 199, 132, 0.25);
            border-radius: var(--radius);
            padding: 0.75rem 1rem;
            margin-bottom: 1rem;
            font-size: 0.9rem;
            font-weight: 500;
        }
        .odeme-al .section-title { font-size: 0.85rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 0.75rem; }
        .odeme-al .masalar-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 0.75rem; }
        .odeme-al .masa-kart { display: block; background: var(--surface2); border: 2px solid var(--border); border-radius: var(--radius); padding: 1.25rem; text-align: center; text-decoration: none; color: var(--text); transition: border-color 0.2s, background 0.2s; }
        .odeme-al .masa-kart:hover { border-color: var(--accent); background: var(--surface); }
        .odeme-al .masa-kart .masa-adi { font-weight: 700; font-size: 1rem; display: block; margin-bottom: 0.35rem; }
        .odeme-al .masa-kart .masa-tutar { font-size: 1.1rem; font-weight: 600; color: var(--accent); }
        .odeme-al .masa-kart .masa-durum { font-size: 0.75rem; color: var(--text-muted); margin-top: 0.25rem; }
        .odeme-al .masa-kart.odendi .masa-tutar { color: var(--text-muted); font-weight: 500; }
        .odeme-al .masa-durum-badge { display: inline-block; font-size: 0.75rem; font-weight: 600; padding: 0.25rem 0.5rem; border-radius: 6px; margin: 0.35rem 0; }
        .odeme-al .durum-yeni { background: rgba(144, 202, 249, 0.25); color: #90caf9; }
        .odeme-al .durum-hazir { background: rgba(255, 183, 77, 0.25); color: #ffb74d; }
        .odeme-al .durum-teslim { background: rgba(129, 199, 132, 0.25); color: #81c784; }
        .odeme-al .masa-tutar-dim { color: var(--text-muted); font-size: 0.9rem; }
        .odeme-al .toplam-kutu { background: linear-gradient(135deg, var(--surface2) 0%, var(--surface) 100%); border: 1px solid var(--accent); border-radius: var(--radius); padding: 1.5rem; margin: 1.25rem 0; text-align: center; }
        .odeme-al .toplam-kutu .toplam-etiket { font-size: 0.9rem; color: var(--text-muted); margin-bottom: 0.25rem; }
        .odeme-al .toplam-kutu .toplam-tutar { font-size: 1.75rem; font-weight: 800; color: var(--accent); }
        .odeme-al .siparis-listesi { margin: 1rem 0; }
        .odeme-al .siparis-baslik { font-size: 0.8rem; color: var(--text-muted); margin-bottom: 0.5rem; }
        .odeme-al .siparis-kalem { display: flex; justify-content: space-between; padding: 0.35rem 0; font-size: 0.95rem; border-bottom: 1px solid rgba(255,255,255,0.04); }
        .odeme-al .geri-link { display: inline-block; margin-bottom: 1rem; color: var(--accent); text-decoration: none; font-size: 0.9rem; }
        .odeme-al .geri-link:hover { text-decoration: underline; }
        .odeme-al .siparis-secim-satir { display: flex; align-items: flex-start; gap: 0.75rem; padding: 1rem; margin-bottom: 0.5rem; background: var(--surface2); border: 2px solid var(--border); border-radius: var(--radius-sm); cursor: pointer; transition: border-color 0.2s; }
        .odeme-al .siparis-secim-satir:hover { border-color: rgba(255,255,255,0.15); }
        .odeme-al .siparis-secim-satir:has(input:checked) { border-color: var(--accent); }
        .odeme-al .siparis-secim-satir input { margin-top: 0.25rem; }
        .odeme-al .siparis-secim-icerik { flex: 1; }
        .odeme-al .siparis-secim-icerik .siparis-kalem { display: block; font-size: 0.85rem; color: var(--text-muted); padding: 0.15rem 0; }
        .odeme-al .siparis-secim-tutar { font-weight: 700; color: var(--accent); display: block; margin-top: 0.5rem; }

        /* Ödeme al – mobil uyumlu */
        @media (max-width: 768px) {
            .odeme-al { padding-left: 0; padding-right: 0; }
            .odeme-al .section-title { font-size: 0.8rem; }
            .odeme-al .masalar-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 0.6rem;
            }
            .odeme-al .masa-kart {
                min-height: 88px;
                padding: 1rem 0.75rem;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                -webkit-tap-highlight-color: transparent;
                touch-action: manipulation;
            }
            .odeme-al .masa-kart .masa-adi { font-size: 0.95rem; margin-bottom: 0.25rem; }
            .odeme-al .masa-kart .masa-durum-badge { font-size: 0.7rem; padding: 0.3rem 0.5rem; margin: 0.2rem 0; }
            .odeme-al .masa-kart .masa-tutar { font-size: 1rem; }
            .odeme-al .toplam-kutu { padding: 1.25rem 1rem; margin: 1rem 0; }
            .odeme-al .toplam-kutu .toplam-tutar { font-size: 1.5rem; }
            .odeme-al .siparis-secim-satir {
                flex-direction: row;
                align-items: flex-start;
                padding: 1rem;
                min-height: 44px;
                gap: 0.75rem;
            }
            .odeme-al .siparis-secim-satir input[type="checkbox"] {
                min-width: 22px;
                min-height: 22px;
                margin-top: 0.2rem;
                flex-shrink: 0;
            }
            .odeme-al .geri-link {
                padding: 0.5rem 0;
                min-height: 44px;
                display: inline-flex;
                align-items: center;
                -webkit-tap-highlight-color: transparent;
            }
            #form-odeme-al select#odeme-yontem {
                width: 100%;
                max-width: none;
                min-height: 48px;
                padding: 0.75rem 1rem;
            }
            #form-odeme-al #btn-odeme-alindi {
                width: 100%;
                min-height: 48px;
                padding: 0.85rem 1.25rem;
            }
            .card.odeme-al { padding-bottom: max(1.5rem, env(safe-area-inset-bottom)); }
        }
        @media (max-width: 480px) {
            .odeme-al .masalar-grid { grid-template-columns: 1fr; }
            .odeme-al .masa-kart { min-height: 80px; }
        }
        .masa-form { display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem 1rem; margin-top: 1rem; }
        .masa-form label { margin-right: 0.25rem; }
        .masa-qr-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 1.25rem; margin-top: 1rem; }
        .masa-qr-card { background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 1rem; text-align: center; }
        .masa-qr-title { font-weight: 600; font-size: 1.1rem; margin-bottom: 0.75rem; color: var(--text); }
        .masa-qr-img { margin: 0 auto 0.75rem; }
        .masa-qr-img img { display: block; border-radius: 8px; }
        .masa-qr-token { margin-bottom: 0.75rem; }
        .masa-qr-token label { display: block; font-size: 0.8rem; color: var(--text-muted); margin-bottom: 0.25rem; text-align: left; }
        .masa-qr-token .token-input { width: 100%; font-size: 0.85rem; padding: 0.4rem 0.5rem; background: rgba(0,0,0,0.2); border: 1px solid rgba(255,255,255,0.1); border-radius: 6px; color: var(--text); }
        .masa-qr-token .copy-token { margin-top: 0.35rem; width: 100%; }
        .masa-qr-link { display: inline-block; margin-top: 0.5rem; font-size: 0.9rem; }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/includes/body_bg.php'; ?>
    <div class="admin-wrap theme-panel">
        <header class="admin-header">
            <h1><?= htmlspecialchars(SITE_NAME) ?> · Admin</h1>
            <a href="index.php?table=0" target="_blank" class="preview-link">Menüyü önizle ↗</a>
            <a href="admin_login.php?logout=1" class="preview-link" style="margin-left: 0.5rem;">Çıkış</a>
        </header>

        <?php if ($message): ?><div class="alert success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <div class="admin-body">
        <nav class="tabs">
            <a href="#genel" class="tab-link active" data-tab="genel">QR menü</a>
            <a href="#kategoriler" class="tab-link" data-tab="kategoriler">Kategoriler</a>
            <a href="#urunler" class="tab-link" data-tab="urunler">Ürünler</a>
            <a href="#resimler" class="tab-link" data-tab="resimler">Eklenen Resimler</a>
            <a href="#faturalar" class="tab-link" data-tab="faturalar">Faturalar</a>
            <a href="#garsonlar" class="tab-link" data-tab="garsonlar">Garsonlar</a>
            <a href="admin.php#odeme-al" class="tab-link" data-tab="odeme-al">Ödeme al</a>
        </nav>

        <div class="admin-main">
        <div id="panel-genel" class="tab-panel active">
            <div class="card">
                <h2>Masalar & QR Menü</h2>
                <p>Restorandaki masa sayısını girin; her masa için otomatik benzersiz token üretilir. <strong>Masa 1 → 1. token, Masa 2 → 2. token</strong> birbirine bağlıdır; masalara sadece o masanın token'ı ile giriş yapılır. Her masanın QR/link'ini sadece o masada kullanın.</p>
                <form method="post" class="masa-form">
                    <input type="hidden" name="action" value="ensure_tables">
                    <label>Masa sayısı</label>
                    <input type="number" name="masa_count" value="<?= max(1, count($restaurantTables)) ?>" min="1" max="100" style="width:6rem;">
                    <button type="submit" class="btn">Masaları oluştur / güncelle</button>
                </form>
                <?php if (!empty($restaurantTables)): ?>
                <form method="post" class="masa-form" style="margin-top:0.75rem;" onsubmit="return confirm('Masa numaraları id sırasına göre 1, 2, 3... yapılacak. Devam?');">
                    <input type="hidden" name="action" value="repair_table_numbers">
                    <button type="submit" class="btn btn-ghost btn-sm">Masa numaralarını 1, 2, 3... düzelt</button>
                </form>
                <?php endif; ?>
            </div>
            <?php if (!empty($restaurantTables)): ?>
            <div class="card">
                <h3>Masa QR kodları</h3>
                <p>Her masa için link ve QR. Her token yalnızca ilgili masa için geçerlidir; girilen token masa numarasına göre Masa 1, Masa 2… olarak açılır.</p>
                <?php
                $menuBaseHint = (defined('BASE_URL_MENU') && BASE_URL_MENU !== '') ? null : 'BASE_URL_MENU';
                if ($menuBaseHint): ?>
                <p class="notice" style="background: rgba(255,193,7,0.15); border: 1px solid rgba(255,193,7,0.4); border-radius: 8px; padding: 0.75rem 1rem; margin-bottom: 1rem; font-size: 0.9rem;"><strong>Telefonda QR çalışmıyorsa:</strong> <code>config/config.php</code> içinde <code>BASE_URL_MENU</code> satırına bilgisayarınızın yerel IP adresini yazın (örn. <code>http://192.168.1.100/cafe-system/public</code>) veya ngrok kullanıyorsanız ngrok adresinizi. Sonra bu sayfayı yenileyip QR kodlarını tekrar yazdırın.</p>
                <?php endif; ?>
                <div class="masa-qr-grid">
                    <?php foreach ($restaurantTables as $t):
                        $menuBase = (defined('BASE_URL_MENU') && BASE_URL_MENU !== '') ? BASE_URL_MENU : BASE_URL;
                        $menuLink = rtrim($menuBase, '/') . '/index.php?token=' . urlencode($t['token']);
                        $qrImgUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=' . urlencode($menuLink);
                    ?>
                    <div class="masa-qr-card">
                        <div class="masa-qr-title">Masa <?= (int)$t['table_number'] ?> <span style="font-size:0.75em; color: var(--text-muted); font-weight: normal;">(sadece bu token)</span></div>
                        <div class="masa-qr-img"><img src="<?= htmlspecialchars($qrImgUrl) ?>" alt="QR Masa <?= (int)$t['table_number'] ?>" width="200" height="200"></div>
                        <div class="masa-qr-token">
                            <label>Token</label>
                            <input type="text" readonly value="<?= htmlspecialchars($t['token']) ?>" class="token-input" data-token="<?= htmlspecialchars($t['token']) ?>">
                            <button type="button" class="btn btn-small copy-token">Kopyala</button>
                        </div>
                        <a href="<?= htmlspecialchars($menuLink) ?>" target="_blank" rel="noopener" class="masa-qr-link">Menüyü aç</a>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div id="panel-kategoriler" class="tab-panel">
            <div class="card">
                <h2>Kategori ekle / düzenle</h2>
                <form method="post">
                    <input type="hidden" name="action" value="save_category">
                    <input type="hidden" name="category_id" value="<?= $editCategory['id'] ?? '' ?>">
                    <label>Kategori adı</label>
                    <input type="text" name="name" value="<?= htmlspecialchars($editCategory['name'] ?? '') ?>" required placeholder="Örn: İçecekler">
                    <label>Açıklama (isteğe bağlı)</label>
                    <input type="text" name="description" value="<?= htmlspecialchars($editCategory['description'] ?? '') ?>" placeholder="Kısa açıklama">
                    <label>Sıra</label>
                    <input type="number" name="sort_order" value="<?= (int)($editCategory['sort_order'] ?? 0) ?>" min="0">
                    <label><input type="checkbox" name="is_active" <?= ($editCategory['is_active'] ?? 1) ? 'checked' : '' ?>> Aktif (menüde görünsün)</label>
                    <div class="flex" style="margin-top:1rem;">
                        <button type="submit" class="btn"><?= $editCategory ? 'Güncelle' : 'Kategori Ekle' ?></button>
                        <?php if ($editCategory): ?><a href="admin.php" class="btn btn-ghost">İptal</a><?php endif; ?>
                    </div>
                </form>
            </div>
            <div class="card">
                <h2>Mevcut kategoriler</h2>
                <table>
                    <thead><tr><th>Ad</th><th>Sıra</th><th>Durum</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($categories as $c): ?>
                    <tr>
                        <td><?= htmlspecialchars($c['name']) ?></td>
                        <td><?= (int)$c['sort_order'] ?></td>
                        <td><?= $c['is_active'] ? 'Aktif' : 'Pasif' ?></td>
                        <td class="flex">
                            <a href="?edit_category=<?= (int)$c['id'] ?>#kategoriler" class="btn btn-sm btn-ghost">Düzenle</a>
                            <form method="post" style="display:inline;" onsubmit="return confirm('Bu kategori ve içindeki ürünler silinecek. Emin misiniz?');">
                                <input type="hidden" name="action" value="delete_category"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-danger">Sil</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div id="panel-urunler" class="tab-panel">
            <div class="card">
                <h2>Ürün ekle / düzenle</h2>
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="save_product">
                    <input type="hidden" name="product_id" value="<?= $editProduct['id'] ?? '' ?>">
                    <label>Kategori</label>
                    <select name="category_id" required>
                        <?php foreach ($categories as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= (isset($editProduct) && (int)$editProduct['category_id'] === (int)$c['id']) ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label>Ürün adı</label>
                    <input type="text" name="name" value="<?= htmlspecialchars($editProduct['name'] ?? '') ?>" required placeholder="Örn: Türk Kahvesi">
                    <label>Açıklama (isteğe bağlı)</label>
                    <input type="text" name="description" value="<?= htmlspecialchars($editProduct['description'] ?? '') ?>" placeholder="Kısa açıklama">
                    <label>Fiyat (₺)</label>
                    <input type="text" name="price" value="<?= isset($editProduct['price']) ? number_format((float)$editProduct['price'], 2, '.', '') : '' ?>" required placeholder="45.00">
                    <label>Ürün fotoğrafı</label>
                    <input type="file" name="product_image" accept="image/jpeg,image/png,image/webp,image/gif">
                    <p style="font-size:0.85rem; color: var(--text-muted); margin: -0.5rem 0 0.75rem;">JPG, PNG, WebP veya GIF — en fazla 2 MB.</p>
                    <?php
                    $hasImage = isset($editProduct['image_url']) && $editProduct['image_url'] !== '';
                    $imgSrc = $hasImage ? (strpos($editProduct['image_url'], 'http') === 0 ? $editProduct['image_url'] : (BASE_URL . '/' . $editProduct['image_url'])) : '';
                    ?>
                    <?php if ($hasImage && $imgSrc): ?>
                    <div class="product-image-preview">
                        <img src="<?= htmlspecialchars($imgSrc) ?>" alt="Mevcut görsel">
                        <label style="display:inline-flex; align-items:center; margin-top:0.5rem;"><input type="checkbox" name="remove_image" value="1"> Mevcut görseli kaldır</label>
                    </div>
                    <?php endif; ?>
                    <label style="margin-top:0.75rem;">Veya görsel linki (URL)</label>
                    <input type="url" name="image_url" value="<?= $hasImage && strpos($editProduct['image_url'], 'http') === 0 ? htmlspecialchars($editProduct['image_url']) : '' ?>" placeholder="https://...">
                    <label>Sıra</label>
                    <input type="number" name="sort_order" value="<?= (int)($editProduct['sort_order'] ?? 0) ?>" min="0">
                    <label><input type="checkbox" name="is_available" <?= ($editProduct['is_available'] ?? 1) ? 'checked' : '' ?>> Menüde göster</label>
                    <div class="flex" style="margin-top:1rem;">
                        <button type="submit" class="btn"><?= $editProduct ? 'Güncelle' : 'Ürün Ekle' ?></button>
                        <?php if ($editProduct): ?><a href="admin.php#urunler" class="btn btn-ghost">İptal</a><?php endif; ?>
                    </div>
                </form>
            </div>
            <?php foreach ($categories as $c):
                $products = $menu->getProductsByCategory((int)$c['id']);
                if (empty($products)) continue;
            ?>
            <div class="card">
                <h2><?= htmlspecialchars($c['name']) ?></h2>
                <table>
                    <thead><tr><th>Ürün</th><th>Fiyat</th><th>Durum</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($products as $p): ?>
                    <tr>
                        <td><?= htmlspecialchars($p['name']) ?></td>
                        <td><?= number_format((float)$p['price'], 2, ',', '.') ?> ₺</td>
                        <td><?= $p['is_available'] ? 'Gösteriliyor' : 'Gizli' ?></td>
                        <td class="flex">
                            <a href="?edit_product=<?= (int)$p['id'] ?>#urunler" class="btn btn-sm btn-ghost">Düzenle</a>
                            <form method="post" style="display:inline;" onsubmit="return confirm('Silmek istediğinize emin misiniz?');">
                                <input type="hidden" name="action" value="delete_product"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-danger">Sil</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endforeach; ?>
        </div>

        <div id="panel-resimler" class="tab-panel">
            <div class="card">
                <h2>Eklenen resimler</h2>
                <p style="margin-bottom:1rem;">Menüde fotoğrafı olan tüm ürünler. Düzenlemek için ürünler sekmesinden ilgili ürünü açın.</p>
                <?php if (empty($productsWithImages)): ?>
                <div class="images-empty">
                    <p>Henüz fotoğraf eklenmiş ürün yok.</p>
                    <p><a href="admin.php#urunler" class="tab-link" data-tab="urunler">Ürünler</a> sekmesinden ürün ekleyip fotoğraf yükleyebilirsiniz.</p>
                </div>
                <?php else: ?>
                <div class="images-grid">
                    <?php foreach ($productsWithImages as $p):
                        $imgSrc = strpos($p['image_url'], 'http') === 0 ? $p['image_url'] : (BASE_URL . '/' . $p['image_url']);
                    ?>
                    <div class="image-card">
                        <div class="img-wrap">
                            <img src="<?= htmlspecialchars($imgSrc) ?>" alt="<?= htmlspecialchars($p['name']) ?>" loading="lazy">
                        </div>
                        <div class="info">
                            <div class="name"><?= htmlspecialchars($p['name']) ?></div>
                            <div class="meta"><?= htmlspecialchars($p['category_name'] ?? '—') ?> · <?= number_format((float)$p['price'], 2, ',', '.') ?> ₺</div>
                            <div class="actions">
                                <a href="?edit_product=<?= (int)$p['id'] ?>#urunler" class="btn btn-sm btn-ghost">Düzenle</a>
                                <form method="post" style="display:inline; flex:1;" onsubmit="return confirm('Bu ürünün görseli kaldırılacak. Ürün silinmeyecek. Devam?');">
                                    <input type="hidden" name="action" value="remove_product_image">
                                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-remove">Görseli kaldır</button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div id="panel-faturalar" class="tab-panel">
            <div class="card">
                <h2>Faturalar</h2>
                <p style="margin-bottom:1rem;">Satış ve ödeme kayıtları. Sipariş teslim edildiğinde fatura otomatik oluşur.</p>

                <div class="invoice-summary" style="display:flex; flex-wrap:wrap; gap:1rem; margin-bottom:1.25rem;">
                    <div style="background: var(--surface2); padding:1rem 1.25rem; border-radius:8px; min-width:140px;">
                        <div style="font-size:0.8rem; color: var(--text-muted);">Toplam satış</div>
                        <div style="font-size:1.25rem; font-weight:600; color: var(--accent);"><?= number_format($invoiceSummary['total_sales'], 2, ',', '.') ?> ₺</div>
                    </div>
                    <div style="background: var(--surface2); padding:1rem 1.25rem; border-radius:8px; min-width:140px;">
                        <div style="font-size:0.8rem; color: var(--text-muted);">Sipariş sayısı</div>
                        <div style="font-size:1.25rem; font-weight:600;"><?= (int)$invoiceSummary['order_count'] ?></div>
                    </div>
                    <div style="background: var(--surface2); padding:1rem 1.25rem; border-radius:8px; min-width:140px;">
                        <div style="font-size:0.8rem; color: var(--text-muted);">Ortalama sipariş</div>
                        <div style="font-size:1.25rem; font-weight:600;"><?= number_format($invoiceSummary['average_order'], 2, ',', '.') ?> ₺</div>
                    </div>
                </div>

                <form method="get" action="admin.php#faturalar" style="margin-bottom:1rem; display:flex; flex-wrap:wrap; gap:0.5rem; align-items:center;">
                    <select name="invoice_period" onchange="this.form.submit();" style="width:auto; margin-bottom:0;">
                        <option value="">Tümü</option>
                        <option value="today" <?= $filterPeriod === 'today' ? 'selected' : '' ?>>Bugün</option>
                        <option value="week" <?= $filterPeriod === 'week' ? 'selected' : '' ?>>Bu hafta</option>
                    </select>
                    <input type="date" name="invoice_date_from" value="<?= htmlspecialchars($filterDateFrom) ?>" style="width:auto; margin-bottom:0;">
                    <input type="date" name="invoice_date_to" value="<?= htmlspecialchars($filterDateTo) ?>" style="width:auto; margin-bottom:0;">
                    <select name="invoice_payment" onchange="this.form.submit();" style="width:auto; margin-bottom:0;">
                        <option value="paid_or_cancelled" <?= $filterPaymentStatus === 'paid_or_cancelled' ? 'selected' : '' ?>>Ödendi + İptal</option>
                        <option value="">Tümü</option>
                        <option value="pending" <?= $filterPaymentStatus === 'pending' ? 'selected' : '' ?>>Beklemede</option>
                        <option value="paid" <?= $filterPaymentStatus === 'paid' ? 'selected' : '' ?>>Ödendi</option>
                        <option value="cancelled" <?= $filterPaymentStatus === 'cancelled' ? 'selected' : '' ?>>İptal</option>
                    </select>
                    <select name="invoice_type" style="width:auto; margin-bottom:0;">
                        <option value="">Tüm ödeme tipi</option>
                        <option value="nakit" <?= $filterPaymentType === 'nakit' ? 'selected' : '' ?>>Nakit</option>
                        <option value="kart" <?= $filterPaymentType === 'kart' ? 'selected' : '' ?>>Kart</option>
                    </select>
                    <input type="text" name="invoice_search" value="<?= htmlspecialchars($filterSearch) ?>" placeholder="Fatura / masa / sipariş no" style="width:160px; margin-bottom:0;">
                    <button type="submit" class="btn btn-sm">Filtrele</button>
                </form>

                <form method="post" style="margin-bottom:1rem;">
                    <input type="hidden" name="action" value="create_missing_invoices">
                    <button type="submit" class="btn btn-ghost btn-sm">Eksik faturaları oluştur</button>
                </form>

                <div class="card" style="margin-bottom:1.25rem;">
                    <h3 style="font-size:1rem; color: var(--text-muted); margin-bottom: 0.75rem;">Tarihe göre fatura kes</h3>
                    <p style="color: var(--text-muted); font-size: 0.9rem; margin-bottom: 1rem;">Belirttiğiniz tarih aralığındaki faturaların raporunu açar. Açılan sayfadan yazdırabilir veya PDF olarak kaydedebilirsiniz.</p>
                    <form method="get" action="admin_invoice_report.php" target="_blank" style="display:flex; flex-wrap:wrap; gap:0.75rem; align-items:center;">
                        <label style="display:inline-flex; align-items:center; gap:0.35rem; margin-bottom:0;">Başlangıç: <input type="date" name="date_from" value="<?= htmlspecialchars($filterDateFrom ?: date('Y-m-d')) ?>" style="width:auto; margin-bottom:0;"></label>
                        <label style="display:inline-flex; align-items:center; gap:0.35rem; margin-bottom:0;">Bitiş: <input type="date" name="date_to" value="<?= htmlspecialchars($filterDateTo ?: date('Y-m-d')) ?>" style="width:auto; margin-bottom:0;"></label>
                        <input type="hidden" name="payment_status" value="paid_or_cancelled">
                        <button type="submit" class="btn btn-sm">Fatura raporu aç</button>
                    </form>
                </div>

                <?php if (empty($invoices)): ?>
                <p style="color: var(--text-muted);">Fatura bulunamadı. Siparişler teslim edildiğinde fatura otomatik oluşur.</p>
                <?php else: ?>
                <form id="form-delete-invoices" method="post" style="margin-bottom:1rem;">
                    <input type="hidden" name="action" value="delete_invoices">
                    <button type="button" id="btn-remove-invoices" class="btn btn-ghost btn-sm" style="margin-bottom:1rem;">Seçilenleri iptal et</button>
                <table>
                    <thead>
                        <tr><th><input type="checkbox" id="invoice-select-all" title="Tümünü seç"></th><th>Fatura no</th><th>Sipariş no</th><th>Masa</th><th>Toplam</th><th>Ödeme durumu</th><th>Ödeme tipi</th><th>Tarih</th><th></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($invoices as $inv):
                        $created = $inv['created_at'] ? date('d.m.Y H:i', strtotime($inv['created_at'])) : '—';
                        $tableLabel = $inv['table_number'] ? (is_numeric(trim($inv['table_number'])) ? 'Masa ' . trim($inv['table_number']) : $inv['table_number']) : '—';
                    ?>
                    <tr>
                        <td><input type="checkbox" name="invoice_ids[]" value="<?= (int)$inv['id'] ?>" class="invoice-cb"></td>
                        <td>#<?= (int)$inv['id'] ?></td>
                        <td>#<?= (int)$inv['order_id'] ?></td>
                        <td><?= htmlspecialchars($tableLabel) ?></td>
                        <td><?= number_format((float)$inv['total'], 2, ',', '.') ?> ₺</td>
                        <td><?= $invoiceService->paymentStatusLabel($inv['payment_status']) ?></td>
                        <td><?= $invoiceService->paymentTypeLabel($inv['payment_type'] ?? '') ?></td>
                        <td><?= htmlspecialchars($created) ?></td>
                        <td><a href="admin_invoice.php?id=<?= (int)$inv['id'] ?>" class="btn btn-sm btn-ghost">Detay</a></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </form>
                <?php endif; ?>
            </div>
        </div>

        <div id="panel-garsonlar" class="tab-panel">
            <div class="card" style="margin-bottom: 1rem; background: rgba(201,162,39,0.08); border-color: rgba(201,162,39,0.25);">
                <p style="margin: 0; font-size: 0.95rem; color: var(--text);">
                    Burada oluşturduğunuz her garson, <strong>kullanıcı adı</strong> ve <strong>şifre</strong> ile garson giriş sayfasından giriş yapabilir. Sadece <strong>Aktif</strong> garsonlar giriş yapabilir.
                    <br><a href="waiter_login.php" target="_blank" rel="noopener" style="color: var(--accent); font-weight: 600; margin-top: 0.5rem; display: inline-block;">→ Garson girişi (waiter_login.php)</a>
                </p>
            </div>
            <div class="card">
                <h2><?= $editWaiter ? 'Garson düzenle' : 'Yeni garson ekle' ?></h2>
                <form method="post">
                    <input type="hidden" name="action" value="save_waiter">
                    <input type="hidden" name="waiter_id" value="<?= $editWaiter['id'] ?? '' ?>">
                    <label>Ad</label>
                    <input type="text" name="waiter_ad" value="<?= htmlspecialchars($editWaiter['ad'] ?? '') ?>" required placeholder="Ad">
                    <label>Soyad</label>
                    <input type="text" name="waiter_soyad" value="<?= htmlspecialchars($editWaiter['soyad'] ?? '') ?>" required placeholder="Soyad">
                    <label>Kullanıcı adı</label>
                    <input type="text" name="waiter_username" value="<?= htmlspecialchars($editWaiter['username'] ?? '') ?>" required placeholder="Kullanıcı adı" <?= $editWaiter ? '' : 'autocomplete="off"' ?>>
                    <label>Şifre <?= $editWaiter ? '<span style="color:var(--text-muted);font-weight:normal;">(boş bırakırsanız değişmez)</span>' : '' ?></label>
                    <input type="password" name="waiter_password" placeholder="<?= $editWaiter ? 'Yeni şifre (opsiyonel)' : 'Şifre' ?>" autocomplete="new-password">
                    <label>Telefon (opsiyonel)</label>
                    <input type="text" name="waiter_phone" value="<?= htmlspecialchars($editWaiter['phone'] ?? '') ?>" placeholder="05XX XXX XX XX">
                    <label><input type="checkbox" name="waiter_is_active" <?= ($editWaiter['is_active'] ?? 1) ? 'checked' : '' ?>> Aktif (giriş yapabilsin)</label>
                    <div class="flex" style="margin-top:1rem;">
                        <button type="submit" class="btn"><?= $editWaiter ? 'Güncelle' : 'Garson ekle' ?></button>
                        <?php if ($editWaiter): ?><a href="admin.php#garsonlar" class="btn btn-ghost">İptal</a><?php endif; ?>
                    </div>
                </form>
            </div>
            <div class="card">
                <h2>Garson listesi</h2>
                <table>
                    <thead><tr><th>ID</th><th>Ad Soyad</th><th>Kullanıcı adı</th><th>Telefon</th><th>Durum</th><th>Oluşturulma</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($waiters as $w): ?>
                    <tr>
                        <td><?= (int)$w['id'] ?></td>
                        <td><?= htmlspecialchars($w['ad'] . ' ' . $w['soyad']) ?></td>
                        <td><?= htmlspecialchars($w['username']) ?></td>
                        <td><?= htmlspecialchars($w['phone'] ?? '—') ?></td>
                        <td><?= $w['is_active'] ? 'Aktif' : 'Pasif' ?></td>
                        <td><?= !empty($w['created_at']) ? date('d.m.Y H:i', strtotime($w['created_at'])) : '—' ?></td>
                        <td class="flex">
                            <a href="?edit_waiter=<?= (int)$w['id'] ?>#garsonlar" class="btn btn-sm btn-ghost">Düzenle</a>
                            <form method="post" style="display:inline;">
                                <input type="hidden" name="action" value="toggle_waiter_active"><input type="hidden" name="id" value="<?= (int)$w['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-ghost"><?= $w['is_active'] ? 'Pasif yap' : 'Aktif yap' ?></button>
                            </form>
                            <form method="post" style="display:inline;" onsubmit="return confirm('Bu garson silinecek. Emin misiniz?');">
                                <input type="hidden" name="action" value="delete_waiter"><input type="hidden" name="id" value="<?= (int)$w['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-danger">Sil</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if (empty($waiters)): ?>
                <p style="color: var(--text-muted); margin-top: 0.75rem;">Henüz garson eklenmemiş.</p>
                <?php endif; ?>
            </div>
        </div>

        <div id="panel-odeme-al" class="tab-panel">
            <div class="card odeme-al">
                <h2>Ödeme al</h2>
                <?php if ($paymentSuccess): ?><div class="alert success">Ödeme alındı.</div><?php endif; ?>
                <?php if ($paymentError): ?><div class="alert error">Bu masada bekleyen ödeme bulunamadı veya ödeme yöntemi seçilmedi.</div><?php endif; ?>

                <?php if (!$paymentTableSelected): ?>
                <!-- Adım 1: Aktif masalar (sipariş durumuna göre) -->
                <p class="section-title">Aktif masalar (sipariş durumuna göre)</p>
                <p style="color: var(--text-muted); font-size: 0.9rem; margin-bottom: 1rem;">Siparişi olan tüm masalar aşağıda görünür. Duruma göre sıralanır: Yeni sipariş → Hazırlanıyor → Teslim edildi. Ödeme almak için masaya tıklayın.</p>
                <?php if (empty($activeTablesByStatus)): ?>
                <p style="color: var(--text-muted);">Şu an aktif masa yok. Müşteri sipariş verdiğinde masalar burada listelenir.</p>
                <?php else: ?>
                <div class="masalar-grid">
                    <?php foreach ($activeTablesByStatus as $t):
                        $label = is_numeric($t['table_number']) ? 'Masa ' . $t['table_number'] : htmlspecialchars($t['table_number']);
                        $statusKey = $t['status'];
                        $statusLabel = $paymentStatusLabels[$statusKey] ?? $statusKey;
                        $pending = $pendingByTable[$t['table_number']] ?? 0;
                        $hasPending = $pending > 0;
                        $statusClass = $statusKey === 'new' ? 'durum-yeni' : ($statusKey === 'preparing' ? 'durum-hazir' : 'durum-teslim');
                    ?>
                    <a href="admin.php?payment_table=<?= urlencode($t['table_number']) ?>#odeme-al" class="masa-kart masa-kart-<?= $statusKey ?>">
                        <span class="masa-adi"><?= $label ?></span>
                        <span class="masa-durum-badge <?= $statusClass ?>"><?= htmlspecialchars($statusLabel) ?></span>
                        <?php if ($hasPending): ?>
                        <span class="masa-tutar"><?= number_format($pending, 2, ',', '.') ?> ₺</span>
                        <span class="masa-durum">Ödeme bekliyor</span>
                        <?php else: ?>
                        <span class="masa-tutar masa-tutar-dim">—</span>
                        <?php endif; ?>
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <?php elseif ($paymentTableDetail && $paymentTableDetail['pending'] > 0): ?>
                <!-- Adım 2: Seçili masa – sipariş seçimi + seçilen toplam + ödeme yöntemi -->
                <a href="admin.php#odeme-al" class="geri-link">← Masalara dön</a>
                <p class="section-title"><?= htmlspecialchars($paymentTableDetail['label']) ?></p>

                <form method="post" id="form-odeme-al">
                    <input type="hidden" name="action" value="payment_collect">

                    <p class="section-title">Hangi siparişlerin ödemesini alacaksınız?</p>
                    <p style="color: var(--text-muted); font-size: 0.85rem; margin-bottom: 0.75rem;">Seçtiğiniz siparişlerin toplamı altta gösterilir. İstediğiniz siparişleri işaretleyin.</p>
                    <div style="margin-bottom: 0.75rem;">
                        <label style="cursor: pointer; font-size: 0.9rem;"><input type="checkbox" id="odeme-tumunu-sec" checked> Tümünü seç</label>
                    </div>
                    <div class="siparis-listesi odeme-siparis-secim">
                        <?php foreach ($paymentTableDetail['invoices'] as $inv):
                            $invTotal = (float)$inv['total'];
                        ?>
                        <label class="siparis-secim-satir">
                            <input type="checkbox" name="payment_invoice_ids[]" value="<?= (int)$inv['id'] ?>" class="odeme-siparis-cb" data-total="<?= number_format($invTotal, 2, '.', '') ?>">
                            <span class="siparis-secim-icerik">
                                <span class="siparis-baslik">Sipariş #<?= (int)$inv['order_id'] ?> · <?= date('d.m.Y H:i', strtotime($inv['created_at'])) ?></span>
                                <?php foreach ($inv['items'] ?? [] as $item): ?>
                                <span class="siparis-kalem">
                                    <?= (int)$item['quantity'] ?>× <?= htmlspecialchars($item['product_name']) ?> — <?= number_format((float)$item['unit_price'] * (int)$item['quantity'], 2, ',', '.') ?> ₺
                                </span>
                                <?php endforeach; ?>
                                <span class="siparis-secim-tutar"><?= number_format($invTotal, 2, ',', '.') ?> ₺</span>
                            </span>
                        </label>
                        <?php endforeach; ?>
                    </div>

                    <div class="toplam-kutu" id="odeme-secilen-toplam-kutu" style="margin-top: 1rem;">
                        <div class="toplam-etiket">Seçilen siparişlerin toplamı</div>
                        <div class="toplam-tutar" id="odeme-secilen-toplam">0,00 ₺</div>
                    </div>

                    <p class="section-title" style="margin-top: 1.25rem;">Ödemeyi al</p>
                    <label style="display: block; margin-bottom: 0.4rem; font-size: 0.9rem; color: var(--text-muted);">Ödeme yöntemi</label>
                    <select name="payment_type" id="odeme-yontem" required style="padding: 0.6rem 0.85rem; border-radius: var(--radius-sm); border: 1px solid var(--surface2); background: var(--bg); color: var(--text); margin-bottom: 1rem; width: 100%; max-width: 280px;">
                        <option value="">Seçin</option>
                        <option value="nakit">Nakit</option>
                        <option value="kart">Kart</option>
                    </select>
                    <button type="submit" class="btn" id="btn-odeme-alindi">Ödeme alındı</button>
                </form>
                <script>
                (function() {
                    var form = document.getElementById('form-odeme-al');
                    if (!form) return;
                    var totalEl = document.getElementById('odeme-secilen-toplam');
                    var checkboxes = form.querySelectorAll('.odeme-siparis-cb');
                    var btn = document.getElementById('btn-odeme-alindi');
                    var tumunuSec = document.getElementById('odeme-tumunu-sec');
                    function updateTotal() {
                        var sum = 0;
                        checkboxes.forEach(function(cb) {
                            if (cb.checked) sum += parseFloat(cb.getAttribute('data-total') || 0);
                        });
                        if (totalEl) totalEl.textContent = sum.toFixed(2).replace('.', ',') + ' ₺';
                        if (btn) btn.disabled = sum <= 0;
                        if (tumunuSec) tumunuSec.checked = Array.prototype.every.call(checkboxes, function(cb) { return cb.checked; });
                    }
                    checkboxes.forEach(function(cb) { cb.addEventListener('change', updateTotal); });
                    if (tumunuSec) tumunuSec.addEventListener('change', function() { checkboxes.forEach(function(cb) { cb.checked = tumunuSec.checked; }); updateTotal(); });
                    updateTotal();
                })();
                </script>
                <?php else: ?>
                <p style="color: var(--text-muted);">Bu masada bekleyen ödeme yok.</p>
                <a href="admin.php#odeme-al" class="geri-link">← Masalara dön</a>
                <?php endif; ?>
            </div>
        </div>
        </div><!-- .admin-main -->
        </div><!-- .admin-body -->

    <div id="invoice-confirm-modal" class="modal-overlay" aria-hidden="true">
        <div class="modal-box">
            <h3>İptal etmek istediğinizden emin misiniz?</h3>
            <p style="font-size: 0.9rem; color: var(--text-muted); margin: 0.5rem 0 0.75rem;">Onaylarsanız seçilen faturalar silinecektir. Bu işlem geri alınamaz.</p>
            <div id="invoice-confirm-list" class="invoice-list"></div>
            <div class="actions">
                <button type="button" id="invoice-confirm-no" class="btn btn-ghost">Hayır</button>
                <button type="button" id="invoice-confirm-yes" class="btn">Evet, sil</button>
            </div>
        </div>
    </div>

    <script>
    (function() {
        var navTabs = document.querySelectorAll('nav.tabs .tab-link');
        var panels = document.querySelectorAll('.tab-panel');
        function showTab(id) {
            var target = document.getElementById('panel-' + id);
            if (!target) return;
            panels.forEach(function(p) { p.classList.remove('active'); });
            navTabs.forEach(function(t) { t.classList.remove('active'); });
            target.classList.add('active');
            var tab = document.querySelector('nav.tabs .tab-link[data-tab="' + id + '"]');
            if (tab) tab.classList.add('active');
            history.replaceState(null, '', '#' + id);
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        navTabs.forEach(function(t) {
            t.addEventListener('click', function(e) {
                e.preventDefault();
                var id = this.getAttribute('data-tab');
                if (id) showTab(id);
            });
        });
        function applyHash() {
            var hash = (location.hash || '').slice(1).split('?')[0];
            if (hash && document.getElementById('panel-' + hash)) showTab(hash);
        }
        applyHash();
        window.addEventListener('hashchange', applyHash);

        var selectAll = document.getElementById('invoice-select-all');
        var formDelete = document.getElementById('form-delete-invoices');
        var btnRemove = document.getElementById('btn-remove-invoices');
        var modal = document.getElementById('invoice-confirm-modal');
        var listEl = document.getElementById('invoice-confirm-list');
        var btnYes = document.getElementById('invoice-confirm-yes');
        var btnNo = document.getElementById('invoice-confirm-no');
        if (selectAll && formDelete) {
            selectAll.addEventListener('change', function() {
                formDelete.querySelectorAll('.invoice-cb').forEach(function(cb) { cb.checked = selectAll.checked; });
            });
        }
        if (btnRemove && modal && listEl && btnYes && btnNo && formDelete) {
            btnRemove.addEventListener('click', function() {
                if (btnRemove.disabled) return;
                var checked = formDelete.querySelectorAll('.invoice-cb:checked');
                if (!checked.length) {
                    alert('Lütfen iptal etmek istediğiniz en az bir faturayı seçin.');
                    return;
                }
                var labels = [];
                checked.forEach(function(cb) {
                    var row = cb.closest('tr');
                    var no = row ? row.querySelector('td:nth-child(2)') : null;
                    labels.push(no ? no.textContent.trim() : '#');
                });
                listEl.textContent = labels.join(', ');
                modal.classList.add('active');
                modal.setAttribute('aria-hidden', 'false');
            });
            btnYes.addEventListener('click', function() {
                modal.classList.remove('active');
                modal.setAttribute('aria-hidden', 'true');
                formDelete.submit();
            });
            btnNo.addEventListener('click', function() {
                modal.classList.remove('active');
                modal.setAttribute('aria-hidden', 'true');
                var origText = btnRemove.textContent;
                btnRemove.disabled = true;
                btnRemove.classList.add('btn-no-cooldown');
                var sec = 10;
                btnRemove.textContent = 'Seçilenleri iptal et (' + sec + ' sn)';
                var t = setInterval(function() {
                    sec--;
                    if (sec <= 0) {
                        clearInterval(t);
                        btnRemove.disabled = false;
                        btnRemove.classList.remove('btn-no-cooldown');
                        btnRemove.textContent = origText;
                        return;
                    }
                    btnRemove.textContent = 'Seçilenleri iptal et (' + sec + ' sn)';
                }, 1000);
            });
        }
        document.querySelectorAll('.copy-token').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var input = this.closest('.masa-qr-token').querySelector('.token-input');
                if (!input) return;
                input.select();
                input.setSelectionRange(0, 99999);
                try {
                    document.execCommand('copy');
                    var t = this.textContent;
                    this.textContent = 'Kopyalandı!';
                    setTimeout(function() { btn.textContent = t; }, 1500);
                } catch (e) {
                    navigator.clipboard && navigator.clipboard.writeText(input.value).then(function() {
                        var t = btn.textContent;
                        btn.textContent = 'Kopyalandı!';
                        setTimeout(function() { btn.textContent = t; }, 1500);
                    });
                }
            });
        });
    })();
    </script>
</body>
</html>
