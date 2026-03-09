<?php
/**
 * Garson – masa listesi. Masaya tıklanınca o masaya sipariş ekleme (menü) sayfasına gider.
 */
session_start();
require_once __DIR__ . '/../app/bootstrap.php';

use App\Services\TableService;

if (empty($_SESSION['waiter_id'])) {
    header('Location: waiter_login.php', true, 303);
    exit;
}

$tableService = new TableService();
$tables = $tableService->getAll();
$waiterName = $_SESSION['waiter_name'] ?? 'Garson';
$pageTitle = 'Masa seç – Sipariş ekle';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0c0b0a">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="stylesheet" href="assets/css/theme.css">
    <style>
        :root { --space-sm: 0.5rem; --space-md: 0.75rem; --space-lg: 1rem; --space-xl: 1.25rem; --space-2xl: 1.5rem; }
        html { -webkit-text-size-adjust: 100%; }
        body {
            min-height: 100vh;
            min-height: 100dvh;
            padding: max(var(--space-2xl), env(safe-area-inset-top)) max(var(--space-lg), env(safe-area-inset-right)) max(var(--space-2xl), env(safe-area-inset-bottom)) max(var(--space-lg), env(safe-area-inset-left));
            background: var(--bg);
            color: var(--text);
            box-sizing: border-box;
        }
        .waiter-wrap { max-width: 520px; margin: 0 auto; }
        .waiter-header { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: var(--space-md); margin-bottom: var(--space-2xl); padding-bottom: var(--space-xl); border-bottom: 1px solid var(--border); }
        .waiter-header h1 { font-family: var(--font-serif); font-size: 1.35rem; font-weight: 600; color: var(--accent); margin: 0; }
        .waiter-header .user { color: var(--text-muted); font-size: 0.9rem; margin-top: 0.2rem; }
        .waiter-header .btn-back {
            display: inline-flex; align-items: center; justify-content: center;
            min-height: 44px; padding: var(--space-sm) var(--space-lg);
            background: rgba(255,255,255,0.06); border: 1px solid var(--border); border-radius: var(--radius-sm);
            color: var(--text-muted); text-decoration: none; font-size: 0.9rem;
            transition: border-color 0.2s, color 0.2s;
            -webkit-tap-highlight-color: transparent;
            touch-action: manipulation;
        }
        .waiter-header .btn-back:hover { border-color: var(--accent); color: var(--accent); }
        .page-desc { font-size: 0.9rem; color: var(--text-muted); margin-bottom: var(--space-xl); }
        .tables-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(100px, 1fr)); gap: var(--space-md); }
        .table-card {
            display: flex; align-items: center; justify-content: center;
            min-height: 52px; padding: var(--space-lg);
            background: linear-gradient(145deg, var(--surface) 0%, var(--surface2) 100%);
            border: 1px solid var(--border); border-radius: var(--radius);
            color: var(--text); text-decoration: none; font-weight: 600; font-size: 1.1rem;
            transition: border-color 0.2s, transform 0.2s;
            -webkit-tap-highlight-color: transparent;
            touch-action: manipulation;
        }
        .table-card:hover { border-color: rgba(201,162,39,0.4); }
        @media (hover: hover) { .table-card:hover { transform: translateY(-2px); } }
        .table-card:active { transform: translateY(0); }
        .empty-msg { color: var(--text-muted); font-size: 0.95rem; }
        @media (max-width: 480px) {
            body { padding-left: max(var(--space-md), env(safe-area-inset-left)); padding-right: max(var(--space-md), env(safe-area-inset-right)); }
            .waiter-header h1 { font-size: 1.2rem; }
            .tables-grid { grid-template-columns: repeat(2, 1fr); gap: var(--space-sm); }
            .table-card { min-height: 48px; font-size: 1rem; padding: var(--space-md); }
        }
    </style>
</head>
<body>
    <div class="waiter-wrap">
        <header class="waiter-header">
            <div>
                <h1>Sipariş ekle</h1>
                <p class="user"><?= htmlspecialchars($waiterName) ?></p>
            </div>
            <a href="waiter.php" class="btn-back">← Paneline dön</a>
        </header>
        <p class="page-desc">Sipariş eklemek istediğiniz masaya tıklayın. Menü açılır ve o masaya ürün ekleyebilirsiniz.</p>
        <?php if (empty($tables)): ?>
        <p class="empty-msg">Henüz masa tanımlı değil. Admin panelinden masaları oluşturun.</p>
        <?php else: ?>
        <div class="tables-grid">
            <?php foreach ($tables as $t):
                $tn = trim((string)($t['table_number'] ?? ''));
                $label = is_numeric($tn) ? 'Masa ' . $tn : htmlspecialchars($tn);
            ?>
            <a href="index.php?waiter_table=<?= urlencode($tn) ?>" class="table-card"><?= $label ?></a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</body>
</html>
