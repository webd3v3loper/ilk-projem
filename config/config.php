<?php
/**
 * QR Menü - Uygulama yapılandırması
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'qr_menu');
define('DB_USER', 'root');
define('DB_PASS', '');

define('SITE_NAME', 'Sipariş oluştur');
/** Menü sayfasında header altında görünen tagline */
define('SITE_TAGLINE', 'menu');
// Aynı ağdaki telefondan erişimde linklerin doğru çalışması için BASE_URL otomatik ayarlanır
if (php_sapi_name() !== 'cli' && !empty($_SERVER['HTTP_HOST'])) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    define('BASE_URL', $scheme . '://' . $_SERVER['HTTP_HOST'] . '/cafe-system/public');
} else {
    define('BASE_URL', 'http://localhost/cafe-system/public');
}

/**
 * QR kod / menü linki adresi (telefon QR okutunca açılacak adres).
 * Boş bırakırsanız BASE_URL kullanılır. Ngrok adresi ile QR'lar her zaman telefonda açılır.
 */
define('BASE_URL_MENU', 'https://nonreticently-regional-lina.ngrok-free.dev/cafe-system/public');

/** Fatura / işletme bilgileri (fatura başlığında kullanılır) */
define('INVOICE_COMPANY_NAME', 'Kafe Menü');
define('INVOICE_ADDRESS', 'Örnek Mah. Menü Cad. No:1');
define('INVOICE_TAX_OFFICE', '');
define('INVOICE_TAX_NUMBER', '');

/** Ürün fotoğrafı: max dosya boyutu (byte) */
define('UPLOAD_MAX_SIZE', 2 * 1024 * 1024); // 2 MB

// Hata raporlama (geliştirme için)
error_reporting(E_ALL);
ini_set('display_errors', 1);

date_default_timezone_set('Europe/Istanbul');
