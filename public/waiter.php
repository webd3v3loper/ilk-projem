<?php
/**
 * Garson paneli – giriş sonrası ana menü. Mutfak, Ödeme al, Menü önizleme.
 */
session_start();
require_once __DIR__ . '/../app/bootstrap.php';

if (empty($_SESSION['waiter_id'])) {
    header('Location: waiter_login.php', true, 303);
    exit;
}

$waiterName = $_SESSION['waiter_name'] ?? 'Garson';

if (isset($_GET['logout']) || (isset($_POST['action']) && $_POST['action'] === 'logout')) {
    session_destroy();
    header('Location: waiter_login.php', true, 303);
    exit;
}

$pageTitle = 'Garson Paneli';
$menuItems = [
    [
        'title' => 'Sipariş ekle',
        'desc' => 'Masa seçip o masaya ürün ekleyin',
        'url' => 'waiter_tables.php',
        'icon' => '➕',
    ],
    [
        'title' => 'Mutfak',
        'desc' => 'Verilen siparişlerin durumunu görüntüleyin (Yeni, Hazırlanıyor, Teslim edildi)',
        'url' => 'waiter_kitchen.php',
        'icon' => '🍳',
    ],
    [
        'title' => 'Ödeme al',
        'desc' => 'Masaları görüntüle, tahsilat yap',
        'url' => 'payment.php',
        'icon' => '💳',
    ],
    [
        'title' => 'Menü önizleme',
        'desc' => 'Müşteri menüsünü görüntüle (masa 0 önizleme)',
        'url' => 'index.php?table=0',
        'icon' => '📋',
    ],
];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0c0b0a">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="stylesheet" href="assets/css/theme.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,400&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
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
            min-height: 100vh;
            min-height: 100dvh;
            padding: max(var(--space-2xl), env(safe-area-inset-top, 0)) max(var(--space-lg), env(safe-area-inset-right, 0)) max(var(--space-2xl), env(safe-area-inset-bottom, 0)) max(var(--space-lg), env(safe-area-inset-left, 0));
            background: var(--bg);
            color: var(--text);
            overflow-x: hidden;
            box-sizing: border-box;
        }
        .waiter-wrap {
            max-width: 520px;
            margin: 0 auto;
        }
        .waiter-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: var(--space-md);
            margin-bottom: var(--space-3xl);
            padding-bottom: var(--space-xl);
            border-bottom: 1px solid var(--border);
        }
        .waiter-header h1 {
            font-family: var(--font-serif);
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--accent);
            margin: 0;
            letter-spacing: 0.02em;
        }
        .waiter-header .user {
            color: var(--text-muted);
            font-size: 0.9rem;
            margin-top: var(--space-xs);
        }
        .waiter-header .btn-logout {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: var(--space-sm) var(--space-xl);
            background: rgba(255,255,255,0.06);
            border: 1px solid var(--border);
            border-radius: var(--radius-sm);
            color: var(--text-muted);
            font-size: 0.9rem;
            transition: border-color 0.2s, color 0.2s, background 0.2s;
            cursor: pointer;
            font-family: inherit;
            -webkit-tap-highlight-color: transparent;
            touch-action: manipulation;
        }
        .waiter-header .btn-logout:hover,
        .waiter-header .btn-logout:active {
            border-color: var(--accent);
            color: var(--accent);
            background: var(--accent-dim);
        }
        .waiter-menu-title {
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: var(--text-muted);
            margin-bottom: var(--space-lg);
        }
        .waiter-menu-grid {
            display: flex;
            flex-direction: column;
            gap: var(--space-md);
        }
        .waiter-menu-card {
            display: block;
            background: linear-gradient(145deg, var(--surface) 0%, var(--surface2) 100%);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: var(--space-xl) var(--space-2xl);
            text-decoration: none;
            color: var(--text);
            transition: border-color 0.2s var(--ease), transform 0.2s var(--ease), box-shadow 0.2s var(--ease);
            -webkit-tap-highlight-color: transparent;
            touch-action: manipulation;
            min-height: 44px;
        }
        .waiter-menu-card:hover {
            border-color: rgba(201, 162, 39, 0.4);
            box-shadow: 0 6px 20px rgba(0,0,0,0.3);
        }
        @media (hover: hover) {
            .waiter-menu-card:hover { transform: translateY(-2px); }
        }
        .waiter-menu-card:active {
            transform: translateY(0);
        }
        .waiter-menu-card-inner {
            display: flex;
            align-items: center;
            gap: var(--space-lg);
        }
        .waiter-menu-card .icon {
            width: 48px;
            height: 48px;
            flex-shrink: 0;
            background: var(--accent-dim);
            border-radius: var(--radius-sm);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }
        .waiter-menu-card .content {
            flex: 1;
            min-width: 0;
        }
        .waiter-menu-card .content h2 {
            font-family: var(--font-serif);
            font-size: 1.15rem;
            font-weight: 600;
            color: var(--text);
            margin: 0 0 var(--space-xs) 0;
        }
        .waiter-menu-card .content p {
            font-size: 0.85rem;
            color: var(--text-muted);
            line-height: 1.45;
            margin: 0;
        }
        .waiter-menu-card .arrow {
            flex-shrink: 0;
            color: var(--text-muted);
            font-size: 1rem;
        }
        @media (max-width: 540px) {
            body {
                padding-left: max(var(--space-md), env(safe-area-inset-left, 0));
                padding-right: max(var(--space-md), env(safe-area-inset-right, 0));
                padding-bottom: max(var(--space-2xl), env(safe-area-inset-bottom, 0));
            }
            .waiter-header h1 { font-size: 1.25rem; }
            .waiter-header .user { font-size: 0.85rem; }
            .waiter-menu-card {
                padding: var(--space-lg) var(--space-xl);
                min-height: 56px;
            }
            .waiter-menu-card .icon {
                width: 44px;
                height: 44px;
                font-size: 1.35rem;
            }
            .waiter-menu-card .content h2 { font-size: 1.05rem; }
            .waiter-menu-card .content p { font-size: 0.8125rem; }
        }
    </style>
</head>
<body>
    <div class="waiter-wrap">
        <header class="waiter-header">
            <div>
                <h1>Garson Paneli</h1>
                <p class="user"><?= htmlspecialchars($waiterName) ?></p>
            </div>
            <form method="post" action="" style="display:inline;">
                <input type="hidden" name="action" value="logout">
                <button type="submit" class="btn-logout">Çıkış yap</button>
            </form>
        </header>

        <p class="waiter-menu-title">Menü</p>
        <nav class="waiter-menu-grid">
            <?php foreach ($menuItems as $item): ?>
            <a href="<?= htmlspecialchars($item['url']) ?>" class="waiter-menu-card">
                <div class="waiter-menu-card-inner">
                    <span class="icon"><?= $item['icon'] ?></span>
                    <div class="content">
                        <h2><?= htmlspecialchars($item['title']) ?></h2>
                        <p><?= htmlspecialchars($item['desc']) ?></p>
                    </div>
                    <span class="arrow" aria-hidden="true">→</span>
                </div>
            </a>
            <?php endforeach; ?>
        </nav>
    </div>
</body>
</html>
