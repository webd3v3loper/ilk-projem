<?php
/**
 * Şablon arka plan resmi – tüm sayfalarda görünür (BASE_URL ile doğru yol).
 * Resmi değiştirmek için: public/img/ klasörüne yeni resim koyun ve aşağıdaki dosya adını güncelleyin.
 */
if (!defined('BASE_URL')) {
    return;
}
$bgImage = 'restoranback.jpg';
$bgUrl = rtrim(BASE_URL, '/') . '/img/' . $bgImage;
?>
<div class="bg-layer" role="presentation" aria-hidden="true">
    <img src="<?= htmlspecialchars($bgUrl) ?>" alt="" loading="eager">
</div>
