-- Siparişe checkout'ta seçilen ödeme tipini kaydetmek için (bir kez çalıştırın)
ALTER TABLE orders ADD COLUMN payment_type VARCHAR(20) DEFAULT NULL AFTER notes;
