-- PonnoStack Store (ponnostack.shop) v1 Minimal Category Schema
CREATE DATABASE IF NOT EXISTS ponnostack_store_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ponnostack_store_db;

CREATE TABLE IF NOT EXISTS supplier_status (
    supplier_id VARCHAR(64) PRIMARY KEY,
    supplier_name VARCHAR(120) NOT NULL,
    status VARCHAR(32) NOT NULL,
    source_url VARCHAR(500) DEFAULT '',
    categories_count INT NOT NULL DEFAULT 0,
    error TEXT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS supplier_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    supplier_id VARCHAR(64) NOT NULL,
    supplier_name VARCHAR(120) NOT NULL,
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(255) DEFAULT '',
    url VARCHAR(500) DEFAULT '',
    product_count INT NULL,
    fetched_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_supplier_cat (supplier_id, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
