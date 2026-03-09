-- Aktif sipariş mantığı: table_id, total, closed_at, status (ready, paid)
-- Çalıştırma: mysql -u root -p qr_menu < sql/orders_alter_active_order.sql
-- Not: Önce sql/restaurant_tables.sql çalıştırın (masa tablosu yoksa FK atlanır).

USE qr_menu;

-- 1) table_id ekle
ALTER TABLE orders
    ADD COLUMN table_id INT UNSIGNED DEFAULT NULL AFTER id,
    ADD INDEX idx_table_id (table_id);

-- 2) total ve closed_at ekle
ALTER TABLE orders
    ADD COLUMN total DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER notes,
    ADD COLUMN closed_at TIMESTAMP NULL DEFAULT NULL AFTER updated_at,
    ADD INDEX idx_closed_at (closed_at);

-- 3) status: delivered -> ready, paid ekle
UPDATE orders SET status = 'ready' WHERE status = 'delivered';
ALTER TABLE orders
    MODIFY COLUMN status ENUM('new','preparing','ready','paid','cancelled') NOT NULL DEFAULT 'new';

-- 4) table_id doldur (restaurant_tables varsa)
UPDATE orders o
INNER JOIN restaurant_tables rt ON rt.table_number = o.table_number
SET o.table_id = rt.id
WHERE o.table_number IS NOT NULL AND o.table_number != '' AND o.table_id IS NULL;

-- 5) FK (restaurant_tables tablosu varsa çalıştırın; yoksa bu satırı atlayın)
-- ALTER TABLE orders ADD CONSTRAINT fk_orders_table FOREIGN KEY (table_id) REFERENCES restaurant_tables(id) ON DELETE SET NULL;
