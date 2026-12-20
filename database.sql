-- PonnoStack Store (ponnostack.shop) Phase 1 Schema
CREATE DATABASE IF NOT EXISTS ponnostack_store_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ponnostack_store_db;

CREATE TABLE IF NOT EXISTS products (
    unified_id VARCHAR(32) PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    category VARCHAR(100) NOT NULL,
    brand VARCHAR(100) DEFAULT '',
    winner_supplier_id VARCHAR(64) NOT NULL,
    winner_supplier_name VARCHAR(120) NOT NULL,
    winner_supplier_url VARCHAR(500) NOT NULL,
    cost_price DECIMAL(10,2) NOT NULL,
    selling_price DECIMAL(10,2) NOT NULL,
    total_stock INT NOT NULL DEFAULT 0,
    images_json JSON NULL,
    description TEXT NULL,
    variants_json JSON NULL,
    attributes_json JSON NULL,
    backup_suppliers_json JSON NULL,
    supplier_count INT NOT NULL DEFAULT 1,
    market_demand_score DECIMAL(5,1) NOT NULL DEFAULT 0.0,
    demand_reason VARCHAR(500) DEFAULT '',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_category_rank (category, market_demand_score DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sync_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    products_received INT NOT NULL DEFAULT 0,
    synced_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
