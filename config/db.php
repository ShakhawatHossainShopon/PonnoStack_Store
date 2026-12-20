<?php
declare(strict_types=1);

/**
 * Inbuilt Local MySQL Database Connection & Idempotent Schema Migration
 * Connects directly to ponnostack_store_db (zero external REST API).
 */

require_once dirname(__DIR__) . '/Env.php';
if (file_exists(dirname(__DIR__) . '/.env')) {
    Env::load(dirname(__DIR__) . '/.env');
}
if (file_exists(dirname(__DIR__) . '/.env.local')) {
    Env::load(dirname(__DIR__) . '/.env.local');
}

class LocalDb
{
    private static ?PDO $pdo = null;
    private static bool $migrated = false;

    public static function connect(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $host = Env::get('DB_HOST', '127.0.0.1');
        $port = Env::get('DB_PORT', '3306');
        $name = Env::get('DB_NAME', 'ponnostack_store_db');
        $user = Env::get('DB_USER', 'root');
        $pass = Env::get('DB_PASS', '');

        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        self::$pdo = $pdo;
        if (!self::$migrated) {
            self::ensureSchema($pdo);
            self::$migrated = true;
        }

        return self::$pdo;
    }

    private static function columnExists(PDO $pdo, string $table, string $column): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $stmt->execute([$table, $column]);
        return (int)$stmt->fetchColumn() > 0;
    }

    private static function ensureSchema(PDO $pdo): void
    {
        // 1. Store settings & theme profile
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS store_settings (
                id INT PRIMARY KEY DEFAULT 1,
                store_uuid VARCHAR(64) NOT NULL,
                name VARCHAR(180) NOT NULL DEFAULT 'PonnoStack Shop',
                slug VARCHAR(120) NOT NULL DEFAULT 'ponnostack-shop',
                currency VARCHAR(16) NOT NULL DEFAULT 'BDT',
                owner_name VARCHAR(150) NOT NULL DEFAULT 'PonnoStack Admin',
                owner_email VARCHAR(180) NOT NULL DEFAULT 'admin@ponnostack.shop',
                owner_phone VARCHAR(40) NOT NULL DEFAULT '01700000000',
                address TEXT NULL,
                logo VARCHAR(500) NULL,
                banners_json LONGTEXT NULL,
                social_links_json LONGTEXT NULL,
                template_id VARCHAR(64) NOT NULL DEFAULT 'template_1',
                color_palette VARCHAR(64) NOT NULL DEFAULT 'sunset_orange',
                status VARCHAR(32) NOT NULL DEFAULT 'active',
                product_limit INT NOT NULL DEFAULT 0,
                fixed_profit_bdt DECIMAL(10,2) NOT NULL DEFAULT 150.00,
                password_hash VARCHAR(255) NOT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        if (!self::columnExists($pdo, 'store_settings', 'fixed_profit_bdt')) {
            $pdo->exec('ALTER TABLE store_settings ADD COLUMN fixed_profit_bdt DECIMAL(10,2) NOT NULL DEFAULT 150.00 AFTER product_limit');
        }

        // Seed default store settings if empty
        $cnt = (int)$pdo->query('SELECT COUNT(*) FROM store_settings')->fetchColumn();
        if ($cnt === 0) {
            $defaultHash = password_hash('admin123', PASSWORD_BCRYPT);
            $stmt = $pdo->prepare("
                INSERT INTO store_settings (
                    id, store_uuid, name, slug, currency, owner_name, owner_email, owner_phone,
                    address, banners_json, social_links_json, template_id, color_palette, status, product_limit, password_hash
                ) VALUES (
                    1, 'ponnostack-local-store', 'PonnoStack Shop', 'ponnostack-shop', 'BDT',
                    'PonnoStack Admin', 'admin@ponnostack.shop', '01700000000',
                    'ঢাকা, বাংলাদেশ', '[]', '{\"facebook\":\"\",\"instagram\":\"\",\"whatsapp\":\"\",\"youtube\":\"\",\"tiktok\":\"\"}',
                    'template_1', 'sunset_orange', 'active', 0, :hash
                )
            ");
            $stmt->execute([':hash' => $defaultHash]);
        }

        // 2. Delivery charges table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS delivery_charges (
                uuid VARCHAR(64) PRIMARY KEY,
                title VARCHAR(180) NOT NULL,
                code VARCHAR(80) NOT NULL,
                amount DECIMAL(10,2) NOT NULL DEFAULT 80.00,
                description VARCHAR(255) NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                is_default TINYINT(1) NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $dcCnt = (int)$pdo->query('SELECT COUNT(*) FROM delivery_charges')->fetchColumn();
        if ($dcCnt === 0) {
            $pdo->exec("
                INSERT INTO delivery_charges (uuid, title, code, amount, description, status, is_default, sort_order) VALUES
                ('dc-inside-dhaka', 'ঢাকার ভেতরে (Inside Dhaka)', 'inside_dhaka', 80.00, 'হোম ডেলিভারি (২৪-৪৮ ঘণ্টা)', 'active', 1, 1),
                ('dc-outside-dhaka', 'ঢাকার বাইরে (Outside Dhaka)', 'outside_dhaka', 150.00, 'কুরিয়ার হোম ডেলিভারি (২-৩ দিন)', 'active', 0, 2)
            ");
        }

        // 3. Persistent category metadata (survives agent rescans)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS category_meta (
                slug VARCHAR(120) PRIMARY KEY,
                uuid VARCHAR(64) NOT NULL,
                custom_name VARCHAR(180) NULL,
                image VARCHAR(500) NULL,
                is_manual TINYINT(1) NOT NULL DEFAULT 0,
                is_default TINYINT(1) NOT NULL DEFAULT 0,
                is_deleted TINYINT(1) NOT NULL DEFAULT 0,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 4. Persistent product overrides (discounts, manual stock/price edits survive rescans)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS product_overrides (
                unified_id VARCHAR(64) PRIMARY KEY,
                custom_name VARCHAR(255) NULL,
                custom_slug VARCHAR(255) NULL,
                custom_category_slug VARCHAR(120) NULL,
                custom_description LONGTEXT NULL,
                custom_main_price DECIMAL(10,2) NULL,
                custom_retail_price DECIMAL(10,2) NULL,
                custom_stock INT NULL,
                custom_status VARCHAR(20) NULL,
                custom_sizes_json LONGTEXT NULL,
                custom_colors_json LONGTEXT NULL,
                custom_images_json LONGTEXT NULL,
                discount_percent INT NOT NULL DEFAULT 0,
                discount_ends_at DATETIME NULL,
                is_deleted TINYINT(1) NOT NULL DEFAULT 0,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 5. Manual admin-created products (never deleted by supplier rescan)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS manual_products (
                unified_id VARCHAR(64) PRIMARY KEY,
                slug VARCHAR(255) NOT NULL,
                name VARCHAR(255) NOT NULL,
                description LONGTEXT NULL,
                category VARCHAR(150) NOT NULL DEFAULT 'Other',
                category_slug VARCHAR(120) NOT NULL DEFAULT 'other',
                main_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                retailer_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                stock INT NOT NULL DEFAULT 10,
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                images_json LONGTEXT NULL,
                sizes_json LONGTEXT NULL,
                colors_json LONGTEXT NULL,
                discount_percent INT NOT NULL DEFAULT 0,
                discount_ends_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 6. Safely extend existing `orders` & `order_items` tables with storefront fields
        $orderAdditions = [
            'uuid' => "ALTER TABLE orders ADD COLUMN uuid VARCHAR(64) NULL AFTER id",
            'customer_email' => "ALTER TABLE orders ADD COLUMN customer_email VARCHAR(180) NULL AFTER customer_phone",
            'division' => "ALTER TABLE orders ADD COLUMN division VARCHAR(80) NULL AFTER customer_address",
            'district' => "ALTER TABLE orders ADD COLUMN district VARCHAR(80) NULL AFTER division",
            'upazilla' => "ALTER TABLE orders ADD COLUMN upazilla VARCHAR(80) NULL AFTER district",
        ];
        foreach ($orderAdditions as $col => $sql) {
            if (!self::columnExists($pdo, 'orders', $col)) {
                $pdo->exec($sql);
            }
        }
        // Backfill uuid on any existing orders
        $pdo->exec("UPDATE orders SET uuid = CONCAT('ord-', id) WHERE uuid IS NULL OR uuid = ''");

        $itemAdditions = [
            'size' => "ALTER TABLE order_items ADD COLUMN size VARCHAR(80) NULL AFTER variant_label",
            'color' => "ALTER TABLE order_items ADD COLUMN color VARCHAR(120) NULL AFTER size",
            'product_image' => "ALTER TABLE order_items ADD COLUMN product_image VARCHAR(500) NULL AFTER color",
        ];
        foreach ($itemAdditions as $col => $sql) {
            if (!self::columnExists($pdo, 'order_items', $col)) {
                $pdo->exec($sql);
            }
        }

        // 7. Admin sessions / tokens table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS admin_tokens (
                token VARCHAR(128) PRIMARY KEY,
                email VARCHAR(180) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                expires_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
}

// Convenience singleton handle for legacy sync_catalog.php / sync_categories.php endpoints
if (!isset($pdo)) {
    $pdo = LocalDb::connect();
}
