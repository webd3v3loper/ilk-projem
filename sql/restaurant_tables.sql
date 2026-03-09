-- Masalar: her masanın benzersiz token'ı ile QR linki
-- Çalıştırma: mysql -u root -p qr_menu < sql/restaurant_tables.sql

CREATE TABLE IF NOT EXISTS restaurant_tables (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    table_number INT UNSIGNED NOT NULL,
    token VARCHAR(32) NOT NULL,
    sort_order INT UNSIGNED DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_token (token),
    UNIQUE KEY uk_table_number (table_number),
    INDEX idx_sort (sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
