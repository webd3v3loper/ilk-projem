<?php
/**
 * Garson girişi – kullanıcı adı ve şifre ile. Sadece aktif garsonlar giriş yapabilir.
 */
session_start();
require_once __DIR__ . '/../app/bootstrap.php';

use App\Services\WaiterService;

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($username === '' || $password === '') {
        $error = 'Kullanıcı adı ve şifre girin.';
    } else {
        $waiterService = new WaiterService();
        $waiter = $waiterService->attemptLogin($username, $password);
        if ($waiter) {
            $_SESSION['waiter_id'] = (int) $waiter['id'];
            $_SESSION['waiter_name'] = trim($waiter['ad'] . ' ' . $waiter['soyad']);
            $_SESSION['waiter_username'] = $waiter['username'];
            session_regenerate_id(true);
            header('Location: waiter.php', true, 303);
            exit;
        }
        $error = 'Kullanıcı adı veya şifre hatalı, ya da hesabınız pasif.';
    }
}

$pageTitle = 'Garson Girişi';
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
    <style>
        html { -webkit-text-size-adjust: 100%; }
        body {
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: max(1.5rem, env(safe-area-inset-top)) max(1.5rem, env(safe-area-inset-right)) max(1.5rem, env(safe-area-inset-bottom)) max(1.5rem, env(safe-area-inset-left));
            background: var(--bg);
            color: var(--text);
            box-sizing: border-box;
        }
        .login-box {
            width: 100%;
            max-width: 360px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 2rem;
            box-shadow: var(--shadow);
            box-sizing: border-box;
        }
        .login-box h1 { font-size: 1.25rem; margin-bottom: 1.5rem; color: var(--accent); text-align: center; }
        .login-box label { display: block; margin-bottom: 0.35rem; font-size: 0.9rem; color: var(--text-muted); }
        .login-box input[type="text"],
        .login-box input[type="password"] {
            width: 100%;
            min-height: 48px;
            padding: 0.75rem 1rem;
            margin-bottom: 1rem;
            border: 1px solid var(--border);
            border-radius: var(--radius-sm);
            background: var(--bg);
            color: var(--text);
            font-size: 16px;
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }
        .login-box input[type="text"]:hover, .login-box input[type="password"]:hover,
        .login-box input[type="text"]:focus, .login-box input[type="password"]:focus {
            background: var(--bg);
            color: var(--text);
            border-color: rgba(201,162,39,0.4);
            outline: none;
        }
        .login-box input:-webkit-autofill,
        .login-box input:-webkit-autofill:hover,
        .login-box input:-webkit-autofill:focus {
            -webkit-text-fill-color: var(--text);
            -webkit-box-shadow: 0 0 0 1000px var(--bg) inset;
            box-shadow: 0 0 0 1000px var(--bg) inset;
        }
        .login-box .btn {
            width: 100%;
            min-height: 48px;
            padding: 0.85rem 1rem;
            margin-top: 0.5rem;
            background: var(--accent);
            color: var(--bg);
            border: none;
            border-radius: var(--radius-sm);
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            -webkit-tap-highlight-color: transparent;
            touch-action: manipulation;
        }
        .login-box .btn:hover { opacity: 0.95; }
        .login-box .btn:active { transform: scale(0.98); }
        .login-box .error { background: var(--error-bg); color: #ef9a9a; padding: 0.75rem 1rem; border-radius: var(--radius-sm); margin-bottom: 1rem; font-size: 0.9rem; }
    </style>
</head>
<body>
    <div class="login-box">
        <h1>Garson Girişi</h1>
        <?php if ($error !== ''): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <form method="post" action="">
            <label for="username">Kullanıcı adı</label>
            <input type="text" id="username" name="username" required autocomplete="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" placeholder="Kullanıcı adı">
            <label for="password">Şifre</label>
            <input type="password" id="password" name="password" required autocomplete="current-password" placeholder="Şifre">
            <button type="submit" class="btn">Giriş yap</button>
        </form>
    </div>
</body>
</html>
