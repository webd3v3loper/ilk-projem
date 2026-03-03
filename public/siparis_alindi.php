<?php
declare(strict_types=1);
$token = $_GET['token'] ?? '';
?>

<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Sipariş Alındı</title>
<style>
body { font-family:Arial; text-align:center; padding:60px; background:#f5f5f5; }
.card { background:#fff; padding:40px; border-radius:10px; display:inline-block; }
</style>
</head>
<body>

<div class="card">
    <h2>✅ Siparişiniz Alındı</h2>
    <p>Mutfak hazırlanıyor...</p>
    <br>
    <a href="index.php?token=<?= htmlspecialchars($token) ?>">
        Menüye Dön
    </a>
</div>

</body>
</html>