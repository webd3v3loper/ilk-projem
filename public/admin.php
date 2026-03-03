<?php
declare(strict_types=1);

ini_set('display_errors', '1');
error_reporting(E_ALL);

require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/core/Database.php';
require __DIR__ . '/../app/services/TableService.php';
require __DIR__ . '/../app/services/ProductService.php';
require __DIR__ . '/../app/services/CategoryService.php';

session_start();

$pdo = Database::getInstance();

$tableService    = new TableService($pdo);
$productService  = new ProductService($pdo);
$categoryService = new CategoryService($pdo);

$page = (string)($_GET['page'] ?? 'masalar');

/* ================= POST ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* ===== MASA: Toplu oluştur ===== */
    if (isset($_POST['generate_tables'])) {
        $count = (int)($_POST['table_count'] ?? 0);
        if ($count >= 1 && $count <= 50) {
            $tableService->generateTables($count);
        }
        header("Location: admin.php?page=masalar");
        exit;
    }

    /* ===== MASA: Aktif/Pasif ===== */
    if (isset($_POST['toggle_table'])) {
        $id = (int)($_POST['table_id'] ?? 0);
        if ($id > 0) {
            $tableService->toggle($id);
        }
        header("Location: admin.php?page=masalar");
        exit;
    }

    /* ===== MASA: Sil (sadece pasif) ===== */
    if (isset($_POST['delete_table'])) {
        $id = (int)($_POST['table_id'] ?? 0);
        if ($id > 0) {
            $tableService->delete($id);
        }
        header("Location: admin.php?page=masalar");
        exit;
    }

    /* ===== ÜRÜN: Ekle ===== */
    if (isset($_POST['add_product'])) {
        $name  = trim((string)($_POST['name'] ?? ''));
        $price = (float)($_POST['price'] ?? 0);
        $catId = (int)($_POST['category_id'] ?? 0);

        if ($name !== '' && $price > 0 && $catId > 0) {
            $productService->create($name, $price, $catId);
        }
        header("Location: admin.php?page=urunler");
        exit;
    }

    /* ===== ÜRÜN: Aktif/Pasif ===== */
    if (isset($_POST['toggle_product'])) {
        $id = (int)($_POST['product_id'] ?? 0);
        if ($id > 0) {
            $productService->toggle($id);
        }
        header("Location: admin.php?page=urunler");
        exit;
    }

    /* ===== ÜRÜN: Sil ===== */
    if (isset($_POST['delete_product'])) {
        $id = (int)($_POST['product_id'] ?? 0);
        if ($id > 0) {
            $productService->delete($id);
        }
        header("Location: admin.php?page=urunler");
        exit;
    }

    /* ===== SİPARİŞ: Onayla (new -> preparing) ===== */
    if (isset($_POST['approve_order'])) {
        $orderId = (int)($_POST['order_id'] ?? 0);
        if ($orderId > 0) {
            $stmt = $pdo->prepare("UPDATE orders SET status='preparing' WHERE id=? AND status='new'");
            $stmt->execute([$orderId]);
        }
        header("Location: admin.php?page=siparisler");
        exit;
    }
}

/* ================= DATA ================= */
$tables     = $tableService->all();
$categories = $categoryService->all();
$products   = $productService->all();

/* Siparişler: yeni + hazırlanıyor göster */
$orders = $pdo->query("
    SELECT o.id, o.status, o.created_at, t.name AS table_name
    FROM orders o
    JOIN tables t ON t.id = o.table_id
    WHERE o.status IN ('new','preparing')
    ORDER BY o.id DESC
")->fetchAll();

function navLink(string $key, string $label, string $current): string {
    $cls = $key === $current ? 'active' : '';
    return '<a class="'.$cls.'" href="admin.php?page='.h($key).'">'.h($label).'</a>';
}

function statusText(string $st): string {
    return match($st) {
        'new' => 'Yeni',
        'preparing' => 'Hazırlanıyor',
        default => $st
    };
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>QR Menü Admin</title>
<style>
    body{font-family:Arial;background:#f4f6f9;padding:32px;}
    h1{margin:0 0 18px;}
    .nav{margin-bottom:22px;}
    .nav a{margin-right:16px;text-decoration:none;font-weight:700;color:#333;padding:8px 10px;border-radius:8px;}
    .nav a.active{background:#111;color:#fff;}
    .card{background:#fff;padding:18px;border-radius:12px;margin-bottom:18px;box-shadow:0 4px 12px rgba(0,0,0,.08);}
    table{width:100%;border-collapse:collapse;}
    th,td{padding:12px;border-bottom:1px solid #eee;text-align:left;font-size:14px;vertical-align:middle;}
    th{background:rgba(0,0,0,.03);font-weight:800;}
    button{padding:8px 12px;background:#111;color:#fff;border:none;border-radius:8px;cursor:pointer;}
    button.danger{background:#c0392b;}
    button.secondary{background:#2c3e50;}
    select,input{padding:10px;border-radius:8px;border:1px solid #ddd;margin-right:10px;}
    .row-actions form{display:inline-block;margin-right:8px;}
    .badge{display:inline-block;padding:4px 10px;border-radius:999px;background:rgba(0,0,0,.06);font-size:12px;font-weight:700;}
    .badge.new{background:rgba(241, 196, 15,.25);}
    .badge.preparing{background:rgba(46, 204, 113,.20);}
</style>
</head>
<body>

<h1>QR Menü Admin</h1>

<div class="nav">
    <?= navLink('masalar', 'Masalar', $page) ?>
    <?= navLink('urunler', 'Ürünler', $page) ?>
    <?= navLink('siparisler', 'Siparişler', $page) ?>
</div>

<?php if ($page === 'masalar'): ?>

    <div class="card">
        <h2>Masaları Oluştur</h2>
        <form method="post">
            <select name="table_count" required>
                <option value="">1–50 arası seç</option>
                <?php for ($i=1; $i<=50; $i++): ?>
                    <option value="<?= $i ?>"><?= $i ?> Masa</option>
                <?php endfor; ?>
            </select>
            <button name="generate_tables" value="1">Oluştur</button>
        </form>
        <p style="margin-top:10px;opacity:.7;font-size:13px;">
            Not: “Oluştur” toplam masa sayısını o rakama tamamlar (eksikse ekler).
        </p>
    </div>

    <div class="card">
        <h2>Masalar</h2>
        <table>
            <tr>
                <th>ID</th>
                <th>Masa</th>
                <th>Durum</th>
                <th>QR</th>
                <th>İşlem</th>
            </tr>

            <?php foreach ($tables as $t): ?>
                <tr>
                    <td><?= (int)$t['id'] ?></td>
                    <td><?= h((string)$t['name']) ?></td>
                    <td><?= ((int)$t['is_active'] === 1) ? 'Aktif' : 'Pasif' ?></td>
                    <td>
                        <?php if ((int)$t['is_active'] === 1): ?>
                            <img
                              alt="qr"
                              src="https://api.qrserver.com/v1/create-qr-code/?size=90x90&data=<?= urlencode('http://localhost/cafe-system/public/index.php?token='.$t['token']) ?>">
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>
                    <td class="row-actions">
                        <form method="post">
                            <input type="hidden" name="table_id" value="<?= (int)$t['id'] ?>">
                            <button class="secondary" name="toggle_table" value="1">Aktif/Pasif</button>
                        </form>

                        <?php if ((int)$t['is_active'] === 0): ?>
                            <form method="post" onsubmit="return confirm('Pasif masa silinsin mi?');">
                                <input type="hidden" name="table_id" value="<?= (int)$t['id'] ?>">
                                <button class="danger" name="delete_table" value="1">Sil</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>

<?php elseif ($page === 'urunler'): ?>

    <div class="card">
        <h2>Yeni Ürün</h2>
        <form method="post">
            <input type="text" name="name" placeholder="Ürün adı" required>
            <input type="number" step="0.01" name="price" placeholder="Fiyat (₺)" required>
            <select name="category_id" required>
                <option value="">Kategori seç</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int)$c['id'] ?>"><?= h((string)$c['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button name="add_product" value="1">Ekle</button>
        </form>
    </div>

    <div class="card">
        <h2>Ürünler</h2>
        <table>
            <tr>
                <th>ID</th>
                <th>Ad</th>
                <th>Kategori</th>
                <th>Fiyat</th>
                <th>Durum</th>
                <th>İşlem</th>
            </tr>
            <?php foreach ($products as $p): ?>
                <tr>
                    <td><?= (int)$p['id'] ?></td>
                    <td><?= h((string)$p['name']) ?></td>
                    <td><?= h((string)$p['category_name']) ?></td>
                    <td><?= number_format((float)$p['price'], 2) ?> ₺</td>
                    <td><?= ((int)$p['is_active'] === 1) ? 'Aktif' : 'Pasif' ?></td>
                    <td class="row-actions">
                        <form method="post">
                            <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                            <button class="secondary" name="toggle_product" value="1">Aktif/Pasif</button>
                        </form>
                        <form method="post" onsubmit="return confirm('Ürün silinsin mi?');">
                            <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                            <button class="danger" name="delete_product" value="1">Sil</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>

<?php elseif ($page === 'siparisler'): ?>

    <div class="card">
        <h2>Siparişler</h2>
        <?php if (!$orders): ?>
            <p>Aktif sipariş yok.</p>
        <?php else: ?>
            <table>
                <tr>
                    <th>ID</th>
                    <th>Masa</th>
                    <th>Durum</th>
                    <th>Tarih</th>
                    <th></th>
                </tr>
                <?php foreach ($orders as $o): ?>
                    <tr>
                        <td>#<?= (int)$o['id'] ?></td>
                        <td><?= h((string)$o['table_name']) ?></td>
                        <td>
                            <?php if ($o['status'] === 'new'): ?>
                                <span class="badge new">Yeni</span>
                            <?php else: ?>
                                <span class="badge preparing">Hazırlanıyor</span>
                            <?php endif; ?>
                        </td>
                        <td><?= h((string)$o['created_at']) ?></td>
                        <td>
                            <?php if ($o['status'] === 'new'): ?>
                                <form method="post">
                                    <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                    <button name="approve_order" value="1">Onayla</button>
                                </form>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </div>

<?php else: ?>

    <div class="card">
        <p>Sayfa bulunamadı.</p>
    </div>

<?php endif; ?>

</body>
</html>
</body>
</html>