-- QR Menü veritabanı şeması
-- MySQL'de çalıştırın: mysql -u root -p < sql/schema.sql
-- veya phpMyAdmin'de bu dosyayı içe aktarın

CREATE DATABASE IF NOT EXISTS qr_menu CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE qr_menu;

-- Kategoriler (İçecekler, Yemekler, Tatlılar vb.)
CREATE TABLE categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    sort_order INT DEFAULT 0,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Ürünler
CREATE TABLE products (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    description TEXT DEFAULT NULL,
    price DECIMAL(10,2) NOT NULL,
    image_url VARCHAR(500) DEFAULT NULL,
    is_available TINYINT(1) DEFAULT 1,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE,
    INDEX idx_category_active (category_id, is_available)
) ENGINE=InnoDB;

-- Örnek veriler
INSERT INTO categories (name, description, sort_order) VALUES
('İçecekler', 'Sıcak ve soğuk içecekler', 1),
('Ana Yemekler', 'Günlük menü ve ana yemekler', 2),
('Tatlılar', 'Tatlı ve pastalar', 3),
('Atıştırmalıklar', 'Ara öğün ve atıştırmalıklar', 4);

INSERT INTO products (category_id, name, description, price, sort_order) VALUES
(1, 'Türk Kahvesi', 'Geleneksel Türk kahvesi', 35.00, 1),
(1, 'Çay', 'Demleme çay', 15.00, 2),
(1, 'Latte', 'Sütlü espresso', 55.00, 3),
(1, 'Filtre Kahve', 'Americano', 45.00, 4),
(1, 'Limonata', 'Taze limonata', 40.00, 5),
(2, 'Mantı', 'Ev yapımı mantı, sarımsaklı yoğurt', 120.00, 1),
(2, 'Köfte', 'Izgara köfte, pilav, salata', 95.00, 2),
(2, 'Lahmacun', 'İnce hamur, kıymalı (2 adet)', 70.00, 3),
(3, 'Künefe', 'Sıcak künefe, antep fıstığı', 85.00, 1),
(3, 'Baklava', '2 dilim baklava', 65.00, 2),
(4, 'Simit', 'Taze simit, peynir', 45.00, 1),
(4, 'Tost', 'Kaşarlı tost', 55.00, 2);

-- Siparişler (mutfak paneli)
CREATE TABLE IF NOT EXISTS orders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    status ENUM('new', 'preparing', 'delivered', 'cancelled') NOT NULL DEFAULT 'new',
    table_number VARCHAR(20) DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_status (status),
    INDEX idx_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED DEFAULT NULL,
    product_name VARCHAR(150) NOT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    unit_price DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    INDEX idx_order (order_id)
) ENGINE=InnoDB;

-- Faturalar (sipariş teslim edilince oluşturulur)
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
    INDEX idx_created (created_at)
) ENGINE=InnoDB;
