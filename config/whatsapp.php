<?php
/**
 * WhatsApp Business Cloud API - Karşılama botu ayarları
 *
 * Meta for Developers > WhatsApp > API Setup üzerinden alınır.
 * https://developers.facebook.com/apps
 */

/** Webhook doğrulama için kullanacağınız token (Meta'da aynısını girin) */
define('WHATSAPP_VERIFY_TOKEN', 'cafe_system_webhook_verify_123');

/** WhatsApp Cloud API kalıcı erişim token'ı (Meta Business hesabından) */
define('WHATSAPP_ACCESS_TOKEN', '');

/** Telefon numarası ID (API Setup > Phone number ID) */
define('WHATSAPP_PHONE_NUMBER_ID', '');

/** Karşılama mesajı (gelen her mesaja otomatik yanıt) */
define('WHATSAPP_WELCOME_MESSAGE', "Merhaba! Hoş geldiniz. 🍽️ Nasıl yardımcı olabiliriz? Sipariş veya rezervasyon için yazabilirsiniz.");

/** API versiyonu */
define('WHATSAPP_API_VERSION', 'v21.0');
