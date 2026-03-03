<?php
declare(strict_types=1);

ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/core/Database.php';
require __DIR__ . '/../app/services/TableService.php';
require __DIR__ . '/../app/services/ProductService.php';
require __DIR__ . '/../app/services/SepetService.php';

session_start();

/* ================= DATABASE ================= */
$pdo = Database::getInstance();

/* ================= SERVICES ================= */
$tableService   = new TableService($pdo);
$productService = new ProductService($pdo);
$sepetService   = new SepetService();

/* ================= TOKEN ================= */
$token = $_GET['token'] ?? '';

if (!$token) {
    die("Token yok.");
}

$table = $tableService->findByToken($token);

if (!$table) {
    die("Geçersiz veya pasif masa.");
}

/* ================= SEPET POST ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add'])) {

    $productId = (int)($_POST['product_id'] ?? 0);

    if ($productId > 0) {
        $sepetService->add($token, $productId);
    }

    header("Location: index.php?token=" . urlencode($token));
    exit;
}

/* ================= ACTIVE ORDER CHECK ================= */
$activeOrderStatus = null;

$stmt = $pdo->prepare("
    SELECT status 
    FROM orders 
    WHERE table_id=? 
    AND status IN ('new','preparing')
    ORDER BY id DESC
    LIMIT 1
");
$stmt->execute([$table['id']]);
$activeOrder = $stmt->fetch();

if ($activeOrder) {
    $activeOrderStatus = $activeOrder['status'];
}

function orderStatusText(?string $status): ?string
{
    return match($status) {
        'new'       => 'Siparişiniz mutfağa iletildi.',
        'preparing' => 'Siparişiniz hazırlanıyor...',
        default     => null
    };
}

/* ================= DATA ================= */
$products  = $productService->getActiveProducts();
$cartCount = $sepetService->count($token);
?>

<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<title><?= htmlspecialchars($table['name']) ?> - Menü</title>

<style>
body {
    font-family: Arial, sans-serif;
    background: #f5f5f5;
    padding: 20px;
}

.top-bar {
    display:flex;
    justify-content:space-between;
    align-items:center;
    margin-bottom:20px;
}

.cart-link {
    background:#111;
    color:#fff;
    padding:8px 14px;
    border-radius:20px;
    text-decoration:none;
    font-size:14px;
}

.status-box {
    background:#fff3cd;
    padding:15px;
    border-radius:8px;
    margin-bottom:20px;
    font-weight:bold;
}

.product {
    background:#fff;
    padding:15px;
    margin-bottom:15px;
    border-radius:8px;
    box-shadow:0 3px 8px rgba(0,0,0,0.08);
}

.price {
    float:right;
    font-weight:bold;
}

.btn {
    margin-top:10px;
    padding:8px 12px;
    border:none;
    background:#111;
    color:#fff;
    cursor:pointer;
    border-radius:6px;
}

.btn:hover {
    opacity:0.9;
}
</style>
</head>
<body>

<div class="top-bar">
    <h1><?= htmlspecialchars($table['name']) ?> Menü</h1>

    <a class="cart-link" href="sepet.php?token=<?= htmlspecialchars($token) ?>">
        🛒 Sepet (<?= $cartCount ?>)
    </a>
</div>

<?php if ($activeOrderStatus): ?>
    <div class="status-box">
        <?= orderStatusText($activeOrderStatus) ?>
    </div>
<?php endif; ?>

<?php foreach ($products as $product): ?>
    <div class="product">

        <span><?= htmlspecialchars($product['name']) ?></span>
        <span class="price">
            <?= number_format((float)$product['price'], 2) ?> ₺
        </span>

        <div style="clear: both;"></div>

        <small><?= htmlspecialchars($product['category_name']) ?></small>

        <form method="post">
            <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
            <button class="btn" type="submit" name="add">
                Sepete Ekle
            </button>
        </form>

    </div>
<?php endforeach; ?>

</body>
</html>