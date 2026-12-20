-- PonnoStack Store (ponnostack.shop) MVP Schema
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

CREATE TABLE IF NOT EXISTS unified_categories (
    slug VARCHAR(100) PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    raw_categories_count INT NOT NULL DEFAULT 0,
    raw_categories_json LONGTEXT NULL,
    products_count INT NOT NULL DEFAULT 0,
    in_stock_count INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS products;
CREATE TABLE products (
    unified_id VARCHAR(32) PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    description TEXT NULL,
    category VARCHAR(120) NOT NULL,
    category_slug VARCHAR(100) NOT NULL,
    winner_supplier_id VARCHAR(64) NOT NULL,
    winner_supplier_name VARCHAR(120) NOT NULL,
    winner_product_url VARCHAR(500) DEFAULT '',
    winner_sku VARCHAR(120) DEFAULT '',
    wholesale_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    retail_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    price_status VARCHAR(32) NOT NULL DEFAULT 'AVAILABLE',
    in_stock TINYINT(1) NOT NULL DEFAULT 1,
    stock_qty INT NULL,
    rating DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    review_count INT NOT NULL DEFAULT 0,
    images_json LONGTEXT NULL,
    variants_json LONGTEXT NULL,
    supplier_count INT NOT NULL DEFAULT 1,
    suppliers_json LONGTEXT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_cat_stock_price (category_slug, in_stock, retail_price),
    INDEX idx_winner_supplier (winner_supplier_id),
    INDEX idx_name (name(100))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_code VARCHAR(32) NOT NULL UNIQUE,
    customer_name VARCHAR(150) NOT NULL,
    customer_phone VARCHAR(32) NOT NULL,
    customer_address TEXT NOT NULL,
    delivery_area VARCHAR(32) NOT NULL DEFAULT 'inside_dhaka',
    delivery_charge DECIMAL(10,2) NOT NULL DEFAULT 70.00,
    subtotal DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_wholesale DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    estimated_profit DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    payment_method VARCHAR(32) NOT NULL DEFAULT 'COD',
    status VARCHAR(32) NOT NULL DEFAULT 'Pending',
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_status_created (status, created_at DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    unified_id VARCHAR(32) NOT NULL,
    product_name VARCHAR(255) NOT NULL,
    variant_label VARCHAR(120) DEFAULT '',
    supplier_name VARCHAR(120) NOT NULL,
    supplier_url VARCHAR(500) DEFAULT '',
    sku VARCHAR(120) DEFAULT '',
    qty INT NOT NULL DEFAULT 1,
    wholesale_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    retail_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    line_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sync_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    products_received INT NOT NULL DEFAULT 0,
    synced_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS scan_runs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    scope VARCHAR(64) NOT NULL DEFAULT 'all',
    suppliers_count INT NOT NULL DEFAULT 0,
    raw_products_count INT NOT NULL DEFAULT 0,
    unified_products_count INT NOT NULL DEFAULT 0,
    duplicates_merged INT NOT NULL DEFAULT 0,
    in_stock_count INT NOT NULL DEFAULT 0,
    out_of_stock_count INT NOT NULL DEFAULT 0,
    new_products_count INT NOT NULL DEFAULT 0,
    stock_out_events_count INT NOT NULL DEFAULT 0,
    back_in_stock_count INT NOT NULL DEFAULT 0,
    price_changes_count INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS scan_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    scan_run_id INT NOT NULL,
    event_type VARCHAR(32) NOT NULL,
    unified_id VARCHAR(32) NOT NULL,
    product_name VARCHAR(255) NOT NULL,
    category VARCHAR(120) DEFAULT '',
    supplier_name VARCHAR(120) DEFAULT '',
    product_url VARCHAR(500) DEFAULT '',
    old_value VARCHAR(120) DEFAULT '',
    new_value VARCHAR(120) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_run_type (scan_run_id, event_type),
    FOREIGN KEY (scan_run_id) REFERENCES scan_runs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
