-- Faturalar tablosu
-- Sipariş teslim edildiğinde otomatik kayıt oluşturulur.
USE qr_menu;

CREATE TABLE IF NOT EXISTS invoices (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL UNIQUE,
    table_number VARCHAR(20) DEFAULT NULL,
    total DECIMAL(10,2) NOT NULL,
    payment_type ENUM('nakit', 'kart', 'online') DEFAULT NULL,
    payment_status ENUM('pending', 'paid') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    INDEX idx_payment_status (payment_status),
    INDEX idx_created (created_at),
    INDEX idx_payment_type (payment_type)
) ENGINE=InnoDB;
