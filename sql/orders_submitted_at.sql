-- Sipariş mutfağa sadece "gönder" ile düşsün (taslak vs gönderilmiş ayrımı)
-- Çalıştırma: mysql -u root -p qr_menu < sql/orders_submitted_at.sql

USE qr_menu;

-- submitted_at: NULL = taslak (mutfakta görünmez), dolu = gönderilmiş (mutfakta görünür)
ALTER TABLE orders
    ADD COLUMN submitted_at TIMESTAMP NULL DEFAULT NULL AFTER updated_at;

-- Mevcut siparişleri "gönderilmiş" kabul et (mutfakta görünsünler)
UPDATE orders SET submitted_at = COALESCE(updated_at, created_at)
WHERE submitted_at IS NULL AND status IN ('new','preparing','ready','paid');

CREATE INDEX idx_orders_submitted ON orders (submitted_at);
