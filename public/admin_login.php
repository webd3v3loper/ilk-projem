<?php
/**
 * Admin girişi – server-side doğrulama, şifre password_verify ile.
 */
session_start();
require_once __DIR__ . '/../app/bootstrap.php';

if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: admin_login.php', true, 303);
    exit;
}

if (!defined('ADMIN_PASSWORD_HASH') || ADMIN_PASSWORD_HASH === '') {
    $error = 'Admin şifresi tanımlanmadı. .env dosyasında ADMIN_PASSWORD_HASH ayarlayın (php -r "echo password_hash(\'sifre\', PASSWORD_DEFAULT);").';
    $noHash = true;
} else {
    $error = '';
    $noHash = false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$noHash) {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($username === '' || $password === '') {
        $error = 'Kullanıcı adı ve şifre girin.';
    } elseif ($username !== ADMIN_USERNAME || !password_verify($password, ADMIN_PASSWORD_HASH)) {
        $error = 'Kullanıcı adı veya şifre hatalı.';
    } else {
        $_SESSION['admin_id'] = 1;
        session_regenerate_id(true);
        header('Location: admin.php', true, 303);
        exit;
    }
}

$pageTitle = 'Admin Girişi';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="stylesheet" href="assets/css/theme.css">
    <style>
        body { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1.5rem; background: var(--bg); color: var(--text); }
        .login-box { width: 100%; max-width: 360px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 2rem; box-shadow: var(--shadow); }
        .login-box h1 { font-size: 1.25rem; margin-bottom: 1.5rem; color: var(--accent); text-align: center; }
        .login-box label { display: block; margin-bottom: 0.35rem; font-size: 0.9rem; color: var(--text-muted); }
        .login-box input[type="text"], .login-box input[type="password"] {
            width: 100%; padding: 0.65rem 0.75rem; margin-bottom: 1rem; border: 1px solid var(--border); border-radius: var(--radius-sm);
            background: var(--bg); color: var(--text); font-size: 1rem; box-sizing: border-box;
        }
        .login-box .btn { width: 100%; padding: 0.75rem; margin-top: 0.5rem; background: var(--accent); color: var(--bg); border: none; border-radius: var(--radius-sm); font-size: 1rem; font-weight: 600; cursor: pointer; }
        .login-box .error { background: var(--error-bg); color: #ef9a9a; padding: 0.75rem; border-radius: var(--radius-sm); margin-bottom: 1rem; font-size: 0.9rem; }
    </style>
</head>
<body>
    <div class="login-box">
        <h1>Admin Girişi</h1>
        <?php if ($error !== ''): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <?php if ($noHash): ?>
        <p style="color: var(--text-muted); font-size: 0.9rem;">Giriş yapmak için .env dosyasında <code>ADMIN_USERNAME</code> ve <code>ADMIN_PASSWORD_HASH</code> tanımlayın.</p>
        <?php else: ?>
        <form method="post" action="">
            <label for="username">Kullanıcı adı</label>
            <input type="text" id="username" name="username" required autocomplete="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
            <label for="password">Şifre</label>
            <input type="password" id="password" name="password" required autocomplete="current-password">
            <button type="submit" class="btn">Giriş yap</button>
        </form>
        <?php endif; ?>
    </div>
</body>
</html>
