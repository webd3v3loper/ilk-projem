<?php
/**
 * QR Menü - Uygulama yapılandırması
 * Gizli bilgiler .env'den, diğer ayarlar burada (veya .env ile override).
 */
require_once __DIR__ . '/load_env.php';

define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'qr_menu');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');

define('SITE_NAME', getenv('SITE_NAME') ?: 'Sipariş oluştur');
define('SITE_TAGLINE', getenv('SITE_TAGLINE') ?: 'menu');

if (php_sapi_name() !== 'cli' && !empty($_SERVER['HTTP_HOST'])) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    define('BASE_URL', $scheme . '://' . $_SERVER['HTTP_HOST'] . '/cafe-system/public');
} else {
    define('BASE_URL', getenv('BASE_URL') ?: 'http://localhost/cafe-system/public');
}

define('BASE_URL_MENU', getenv('BASE_URL_MENU') ?: 'https://nonreticently-regional-lina.ngrok-free.dev/cafe-system/public');

define('INVOICE_COMPANY_NAME', getenv('INVOICE_COMPANY_NAME') ?: 'Kafe Menü');
define('INVOICE_ADDRESS', getenv('INVOICE_ADDRESS') ?: 'Örnek Mah. Menü Cad. No:1');
define('INVOICE_TAX_OFFICE', getenv('INVOICE_TAX_OFFICE') ?: '');
define('INVOICE_TAX_NUMBER', getenv('INVOICE_TAX_NUMBER') ?: '');

define('UPLOAD_MAX_SIZE', (int) (getenv('UPLOAD_MAX_SIZE') ?: (2 * 1024 * 1024)));

/** Admin girişi (hash .env'de) */
define('ADMIN_USERNAME', getenv('ADMIN_USERNAME') ?: 'admin');
define('ADMIN_PASSWORD_HASH', getenv('ADMIN_PASSWORD_HASH') ?: '');

/** Ortam: production'da hata gösterme */
define('APP_ENV', getenv('APP_ENV') ?: 'development');
error_reporting(E_ALL);
ini_set('display_errors', APP_ENV === 'production' ? '0' : '1');
ini_set('log_errors', '1');

date_default_timezone_set('Europe/Istanbul');
