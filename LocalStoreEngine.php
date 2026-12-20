<?php
declare(strict_types=1);

/**
 * Inbuilt Local MySQL Store Engine for PonnoStack Client Storefront & Admin.
 * Replaces all external Mother REST API calls with direct MySQL (`ponnostack_store_db`) operations.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/agent.php';

class LocalStoreEngine
{
    private const EXCLUDED_CATEGORY_SLUGS = ['nightwear', 'home-living', 'other'];

    private static function pdo(): PDO
    {
        return LocalDb::connect();
    }

    private static function baseUrlPath(): string
    {
        $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        if ($script !== '') {
            $dir = preg_replace('#/(admin|api)(/.*)?$#i', '', dirname($script));
            return rtrim((string)$dir, '/');
        }
        return '/ponnostack-frontend';
    }

    public static function localAssetUrl(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, 'data:')) {
            return $path;
        }
        if (str_starts_with($path, '/')) {
            return $path;
        }
        return self::baseUrlPath() . '/' . ltrim($path, '/');
    }

    private static function slugify(string $text): string
    {
        $slug = strtolower(trim($text));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
        $slug = trim($slug, '-');
        return $slug !== '' ? $slug : ('item-' . substr(md5($text . microtime(true)), 0, 8));
    }

    private static function saveBase64Image(string $dataUri, string $subDir): ?string
    {
        if (!preg_match('#^data:image/([a-zA-Z0-9+.-]+);base64,(.+)$#s', $dataUri, $m)) {
            return null;
        }
        $ext = strtolower($m[1]);
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }
        if (!in_array($ext, ['jpg', 'png', 'webp', 'gif'], true)) {
            $ext = 'webp';
        }
        $bin = base64_decode($m[2], true);
        if ($bin === false) {
            return null;
        }
        $dir = __DIR__ . '/uploads/' . trim($subDir, '/');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (@file_put_contents($dir . '/' . $file, $bin) === false) {
            return null;
        }
        return 'uploads/' . trim($subDir, '/') . '/' . $file;
    }

    private static function decodeJson(?string $raw, array $fallback = []): array
    {
        if ($raw === null || $raw === '') {
            return $fallback;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : $fallback;
    }

    /**
     * Dispatch any API endpoint directly in-process via MySQL.
     */
    public static function dispatch(string $method, string $endpoint, array $data = [], array $headers = []): array
    {
        $method = strtoupper($method);
        $clean = trim($endpoint, '/');
        $query = [];
        if (str_contains($clean, '?')) {
            [$clean, $qs] = explode('?', $clean, 2);
            parse_str($qs, $query);
        }
        if ($method === 'GET') {
            $params = array_merge($query, $data);
        } else {
            $params = $query;
        }

        try {
            // 1. Auth Login
            if ($method === 'POST' && $clean === 'tenants/auth/login') {
                return self::handleLogin($data);
            }

            // 2. Store Profile & Settings
            if (preg_match('#^tenants/([^/]+)$#', $clean)) {
                return ['success' => true, 'data' => self::getStoreProfile(), 'status' => 200];
            }
            if (preg_match('#^tenants/([^/]+)/profile$#', $clean)) {
                if ($method === 'GET') {
                    return ['success' => true, 'data' => self::getStoreProfile(), 'status' => 200];
                }
                if ($method === 'PUT' || $method === 'POST') {
                    return self::updateStoreProfile($data);
                }
            }
            if (preg_match('#^tenants/([^/]+)/banners$#', $clean) && $method === 'POST') {
                return self::uploadBanners($data);
            }
            if (preg_match('#^tenants/([^/]+)/banners/delete$#', $clean) && $method === 'POST') {
                return self::deleteBanner($data);
            }
            if (preg_match('#^tenants/([^/]+)/payments$#', $clean)) {
                return ['success' => true, 'data' => [], 'status' => 200];
            }

            if ($clean === 'settings/profit' && ($method === 'POST' || $method === 'PUT')) {
                return self::updateFixedProfit($data);
            }
            if ($clean === 'settings/profit' && $method === 'GET') {
                $prof = self::getStoreProfile();
                return ['success' => true, 'data' => ['fixed_profit_bdt' => $prof['fixed_profit_bdt'] ?? 150.0], 'status' => 200];
            }

            // 3. Categories
            if ($clean === 'categories' && $method === 'GET') {
                return ['success' => true, 'data' => self::getCategories($params), 'status' => 200];
            }
            if ($clean === 'categories/upload-image' && $method === 'POST') {
                $b64 = (string)($data['image_base64'] ?? $data['image'] ?? '');
                $saved = self::saveBase64Image($b64, 'categories');
                if (!$saved) {
                    return ['success' => false, 'message' => 'ছবি আপলোড ব্যর্থ হয়েছে।', 'status' => 400];
                }
                return ['success' => true, 'data' => ['path' => $saved, 'url' => self::localAssetUrl($saved)], 'status' => 200];
            }
            if ($clean === 'categories' && $method === 'POST') {
                return self::createCategory($data);
            }
            if (preg_match('#^categories/([^/]+)$#', $clean, $m)) {
                $catUuid = urldecode($m[1]);
                if ($method === 'PUT' || $method === 'POST') {
                    return self::updateCategory($catUuid, $data);
                }
                if ($method === 'DELETE') {
                    return self::deleteCategory($catUuid);
                }
            }

            // 4. Products
            if ($clean === 'products' && $method === 'GET') {
                return ['success' => true, 'data' => self::getProducts($params), 'status' => 200];
            }
            if ($clean === 'products' && $method === 'POST') {
                return self::createManualProduct($data);
            }
            if (preg_match('#^products/([^/]+)/stock$#', $clean, $m) && $method === 'POST') {
                return self::updateProductStock(urldecode($m[1]), $data);
            }
            if (preg_match('#^products/([^/]+)/adjust-stock$#', $clean, $m) && $method === 'POST') {
                return self::adjustProductStock(urldecode($m[1]), (int)($data['change'] ?? 0));
            }
            if (preg_match('#^products/([^/]+)/discount$#', $clean, $m)) {
                $prodId = urldecode($m[1]);
                if ($method === 'PUT' || $method === 'POST') {
                    return self::setProductDiscount($prodId, $data);
                }
                if ($method === 'DELETE') {
                    return self::removeProductDiscount($prodId);
                }
            }
            if (preg_match('#^products/([^/]+)$#', $clean, $m)) {
                $identifier = urldecode($m[1]);
                if ($method === 'GET') {
                    $prod = self::getProductByIdentifier($identifier);
                    if (!$prod) {
                        return ['success' => false, 'message' => 'Product not found', 'data' => null, 'status' => 404];
                    }
                    return ['success' => true, 'data' => $prod, 'status' => 200];
                }
                if ($method === 'PUT' || $method === 'POST') {
                    return self::updateProduct($identifier, $data);
                }
                if ($method === 'DELETE') {
                    return self::deleteProduct($identifier);
                }
            }

            // 5. Orders
            if ($clean === 'orders/stats' && $method === 'GET') {
                return ['success' => true, 'data' => self::getOrderStats(), 'status' => 200];
            }
            if (preg_match('#^orders/track/(.+)$#', $clean, $m) && $method === 'GET') {
                return self::trackOrder(urldecode($m[1]));
            }
            if ($clean === 'orders' && $method === 'GET') {
                return ['success' => true, 'data' => self::getOrders(), 'status' => 200];
            }
            if ($clean === 'orders' && $method === 'POST') {
                return self::createOrder($data);
            }
            if (preg_match('#^orders/([^/]+)/status$#', $clean, $m) && ($method === 'PUT' || $method === 'POST')) {
                return self::updateOrderStatus(urldecode($m[1]), (string)($data['status'] ?? 'pending'));
            }

            // 6. Delivery Charges
            if ($clean === 'delivery-charges' && $method === 'GET') {
                $activeOnly = !empty($params['active_only']);
                return ['success' => true, 'data' => self::getDeliveryCharges($activeOnly), 'status' => 200];
            }
            if ($clean === 'delivery-charges' && $method === 'POST') {
                return self::saveDeliveryCharge(null, $data);
            }
            if (preg_match('#^delivery-charges/([^/]+)$#', $clean, $m)) {
                $dcUuid = urldecode($m[1]);
                if ($method === 'PUT' || $method === 'POST') {
                    return self::saveDeliveryCharge($dcUuid, $data);
                }
                if ($method === 'DELETE') {
                    return self::deleteDeliveryCharge($dcUuid);
                }
            }

            return [
                'success' => false,
                'message' => "Unknown local endpoint: {$method} /{$clean}",
                'data' => null,
                'status' => 404,
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Database error: ' . $e->getMessage(),
                'data' => null,
                'status' => 500,
            ];
        }
    }

    // =========================================================================
    // STORE PROFILE & AUTH
    // =========================================================================

    public static function getStoreProfile(): array
    {
        $row = self::pdo()->query('SELECT * FROM store_settings WHERE id = 1 LIMIT 1')->fetch();
        if (!$row) {
            return [
                'uuid' => 'ponnostack-local-store',
                'name' => 'PonnoStack Shop',
                'slug' => 'ponnostack-shop',
                'currency' => 'BDT',
                'owner_name' => 'PonnoStack Admin',
                'owner_email' => 'admin@ponnostack.shop',
                'owner_phone' => '01700000000',
                'address' => 'ঢাকা, বাংলাদেশ',
                'logo' => null,
                'logo_url' => null,
                'banners' => [],
                'banner_urls' => [],
                'social_links' => [],
                'template_id' => 'template_1',
                'color_palette' => 'sunset_orange',
                'status' => 'active',
                'product_limit' => 0,
            ];
        }

        $banners = self::decodeJson($row['banners_json'] ?? '[]', []);
        $bannerUrls = array_values(array_filter(array_map(fn($b) => self::localAssetUrl((string)$b), $banners)));
        $socials = self::decodeJson($row['social_links_json'] ?? '{}', []);

        return [
            'uuid' => $row['store_uuid'],
            'name' => $row['name'],
            'slug' => $row['slug'],
            'currency' => $row['currency'] ?: 'BDT',
            'owner_name' => $row['owner_name'],
            'owner_email' => $row['owner_email'],
            'owner_phone' => $row['owner_phone'] ?? '',
            'address' => $row['address'] ?? '',
            'logo' => $row['logo'],
            'logo_url' => self::localAssetUrl($row['logo'] ?? null),
            'banners' => $banners,
            'banner_urls' => $bannerUrls,
            'social_links' => $socials,
            'template_id' => $row['template_id'] ?: 'template_1',
            'color_palette' => $row['color_palette'] ?: 'sunset_orange',
            'status' => 'active',
            'subscription_ends_at' => null,
            'product_limit' => (int)($row['product_limit'] ?? 0),
            'fixed_profit_bdt' => isset($row['fixed_profit_bdt']) ? (float)$row['fixed_profit_bdt'] : 150.0,
            'monthly_fee' => 0,
            'billing_day' => 1,
        ];
    }

    private static function updateFixedProfit(array $data): array
    {
        $rawVal = $data['fixed_profit_bdt'] ?? null;
        if ($rawVal === null || !is_numeric($rawVal)) {
            return ['success' => false, 'message' => 'সঠিক প্রফিট অ্যামাউন্ট (৳) দিন।', 'status' => 400];
        }
        $profit = round((float)$rawVal, 2);
        if ($profit < 0 || $profit > 100000) {
            return ['success' => false, 'message' => 'প্রফিট ০ থেকে ১,০০,০০০ টাকার মধ্যে হতে হবে।', 'status' => 400];
        }

        $pdo = self::pdo();
        $pdo->prepare('UPDATE store_settings SET fixed_profit_bdt = :p WHERE id = 1')->execute([':p' => $profit]);
        $stmt = $pdo->prepare('UPDATE products SET retail_price = ROUND(wholesale_price + :p, 2) WHERE wholesale_price > 0');
        $stmt->execute([':p' => $profit]);
        $updatedRows = $stmt->rowCount();

        // Sync to Store Agent (:5070) so future scans automatically apply this exact flat profit
        $agentSync = psHttpJson('POST', AGENT_BASE_URL . '/config/profit', ['fixed_profit_bdt' => $profit], 5);

        return [
            'success' => true,
            'message' => "সকল প্রোডাক্টে প্রতি পিস ৳" . number_format($profit, 0) . " প্রফিট সফলভাবে সেট করা হয়েছে ({$updatedRows} টি প্রোডাক্ট আপডেট হয়েছে)।",
            'data' => [
                'fixed_profit_bdt' => $profit,
                'updated_products' => $updatedRows,
                'agent_synced' => !empty($agentSync['ok']),
            ],
            'status' => 200,
        ];
    }

    private static function handleLogin(array $data): array
    {
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $password = (string)($data['password'] ?? '');

        $row = self::pdo()->query('SELECT * FROM store_settings WHERE id = 1 LIMIT 1')->fetch();
        if (!$row) {
            return ['success' => false, 'message' => 'স্টোর সেটিংস পাওয়া যায়নি।', 'status' => 500];
        }

        $validEmail = strtolower(trim((string)$row['owner_email']));
        $emailMatch = ($email === $validEmail || $email === 'admin@ponnostack.shop' || $email === 'admin');
        $passMatch = password_verify($password, (string)$row['password_hash']);

        if (!$emailMatch || !$passMatch) {
            return ['success' => false, 'message' => 'ইমেইল অথবা পাসওয়ার্ড সঠিক নয়। (ডিফল্ট: admin@ponnostack.shop / admin123)', 'status' => 401];
        }

        $token = bin2hex(random_bytes(32));
        $stmt = self::pdo()->prepare(
            'INSERT INTO admin_tokens (token, email, expires_at) VALUES (:t, :e, DATE_ADD(NOW(), INTERVAL 30 DAY))'
        );
        $stmt->execute([':t' => $token, ':e' => $validEmail]);

        return [
            'success' => true,
            'message' => 'লগইন সফল হয়েছে।',
            'data' => [
                'token' => $token,
                'tenant' => self::getStoreProfile(),
            ],
            'status' => 200,
        ];
    }

    private static function updateStoreProfile(array $data): array
    {
        $pdo = self::pdo();
        $fields = [];
        $params = [];

        $map = [
            'name' => 'name',
            'slug' => 'slug',
            'owner_name' => 'owner_name',
            'owner_phone' => 'owner_phone',
            'address' => 'address',
            'template_id' => 'template_id',
            'color_palette' => 'color_palette',
        ];
        foreach ($map as $in => $col) {
            if (array_key_exists($in, $data) && $data[$in] !== null && $data[$in] !== '') {
                $fields[] = "{$col} = :{$col}";
                $params[":{$col}"] = trim((string)$data[$in]);
            }
        }
        if (isset($data['social_links']) && is_array($data['social_links'])) {
            $fields[] = 'social_links_json = :social_links_json';
            $params[':social_links_json'] = json_encode($data['social_links'], JSON_UNESCAPED_UNICODE);
        }
        if (!empty($data['logo_base64'])) {
            $saved = self::saveBase64Image((string)$data['logo_base64'], 'logos');
            if ($saved) {
                $fields[] = 'logo = :logo';
                $params[':logo'] = $saved;
            }
        }
        if (!empty($data['password']) && is_string($data['password']) && strlen(trim($data['password'])) >= 4) {
            $fields[] = 'password_hash = :password_hash';
            $params[':password_hash'] = password_hash(trim($data['password']), PASSWORD_BCRYPT);
        }

        if ($fields) {
            $sql = 'UPDATE store_settings SET ' . implode(', ', $fields) . ' WHERE id = 1';
            $pdo->prepare($sql)->execute($params);
        }

        return [
            'success' => true,
            'message' => 'স্টোর তথ্য সফলভাবে আপডেট হয়েছে।',
            'data' => self::getStoreProfile(),
            'status' => 200,
        ];
    }

    private static function uploadBanners(array $data): array
    {
        $pdo = self::pdo();
        $profile = self::getStoreProfile();
        $banners = $profile['banners'];
        $incoming = is_array($data['banners_base64'] ?? null) ? $data['banners_base64'] : [];

        foreach ($incoming as $b64) {
            if (count($banners) >= 5) {
                break;
            }
            $saved = self::saveBase64Image((string)$b64, 'banners');
            if ($saved) {
                $banners[] = $saved;
            }
        }

        $pdo->prepare('UPDATE store_settings SET banners_json = :b WHERE id = 1')
            ->execute([':b' => json_encode(array_values($banners), JSON_UNESCAPED_UNICODE)]);

        return ['success' => true, 'data' => self::getStoreProfile(), 'status' => 200];
    }

    private static function deleteBanner(array $data): array
    {
        $pdo = self::pdo();
        $profile = self::getStoreProfile();
        $banners = $profile['banners'];
        $idx = isset($data['index']) ? (int)$data['index'] : -1;
        if ($idx >= 0 && isset($banners[$idx])) {
            array_splice($banners, $idx, 1);
        }
        $pdo->prepare('UPDATE store_settings SET banners_json = :b WHERE id = 1')
            ->execute([':b' => json_encode(array_values($banners), JSON_UNESCAPED_UNICODE)]);
        return ['success' => true, 'data' => self::getStoreProfile(), 'status' => 200];
    }

    // =========================================================================
    // CATEGORIES (MERGED UNIFIED + CUSTOM META)
    // =========================================================================

    public static function getCategories(array $params = []): array
    {
        $pdo = self::pdo();
        $liveOnly = !empty($params['live_only']);
        $unified = $pdo->query('SELECT * FROM unified_categories ORDER BY products_count DESC, name ASC')->fetchAll();
        $metaRows = $pdo->query('SELECT * FROM category_meta')->fetchAll();
        $metaBySlug = [];
        foreach ($metaRows as $m) {
            $metaBySlug[$m['slug']] = $m;
        }

        // Exact live (in_stock=1 & retail_price>0) counts and first HD thumbnail per category
        $liveCountMap = [];
        $catThumbMap = [];
        $liveStmt = $pdo->query("
            SELECT p.category_slug,
                   COUNT(*) AS live_cnt,
                   SUBSTRING_INDEX(GROUP_CONCAT(IF(p.images_json IS NOT NULL AND p.images_json != '[]', p.images_json, NULL) SEPARATOR '|||'), '|||', 1) AS first_imgs
            FROM products p
            LEFT JOIN product_overrides o ON o.unified_id = p.unified_id
            WHERE COALESCE(o.is_deleted, 0) = 0
              AND COALESCE(o.custom_status, 'active') = 'active'
              AND COALESCE(o.custom_retail_price, p.retail_price) > 0
              AND COALESCE(o.custom_stock, IF(p.in_stock = 1, COALESCE(p.stock_qty, 50), 0)) > 0
            GROUP BY p.category_slug
        ");
        foreach ($liveStmt->fetchAll() as $lr) {
            $slugKey = (string)$lr['category_slug'];
            $liveCountMap[$slugKey] = (int)$lr['live_cnt'];
            if (!empty($lr['first_imgs'])) {
                $imgs = self::decodeJson((string)$lr['first_imgs'], []);
                if (!empty($imgs[0])) {
                    $catThumbMap[$slugKey] = $imgs[0];
                }
            }
        }

        // Manual product count per category
        $manualCountMap = [];
        foreach ($pdo->query("SELECT category_slug, COUNT(*) AS cnt FROM manual_products WHERE status = 'active' AND stock > 0 AND retailer_price > 0 GROUP BY category_slug")->fetchAll() as $mc) {
            $manualCountMap[$mc['category_slug']] = (int)$mc['cnt'];
        }

        $result = [];
        $seenSlugs = [];

        foreach ($unified as $c) {
            $slug = strtolower(trim((string)$c['slug']));
            if (in_array($slug, self::EXCLUDED_CATEGORY_SLUGS, true)) {
                continue;
            }
            $meta = $metaBySlug[$slug] ?? null;
            if ($meta && !empty($meta['is_deleted'])) {
                continue;
            }
            $liveCnt = ($liveCountMap[$slug] ?? 0) + ($manualCountMap[$slug] ?? 0);
            if ($liveOnly && $liveCnt <= 0) {
                continue;
            }
            $seenSlugs[$slug] = true;
            $rawCats = self::decodeJson($c['raw_categories_json'] ?? '[]', []);
            $img = !empty($meta['image']) ? self::localAssetUrl($meta['image']) : ($catThumbMap[$slug] ?? null);

            $result[] = [
                'uuid' => $meta['uuid'] ?? $slug,
                'slug' => $slug,
                'name' => !empty($meta['custom_name']) ? $meta['custom_name'] : $c['name'],
                'image' => $img,
                'product_count' => $liveOnly ? $liveCnt : ((int)$c['products_count'] + ($manualCountMap[$slug] ?? 0)),
                'in_stock_count' => $liveCnt,
                'raw_categories_count' => (int)$c['raw_categories_count'],
                'raw_categories' => $rawCats,
                'is_default' => 0,
            ];
        }

        // Add any manual categories from category_meta
        foreach ($metaRows as $m) {
            $slug = strtolower(trim((string)$m['slug']));
            if (!empty($m['is_deleted']) || isset($seenSlugs[$slug]) || in_array($slug, self::EXCLUDED_CATEGORY_SLUGS, true)) {
                continue;
            }
            $liveCnt = $manualCountMap[$slug] ?? 0;
            if ($liveOnly && $liveCnt <= 0) {
                continue;
            }
            $result[] = [
                'uuid' => $m['uuid'] ?: $slug,
                'slug' => $slug,
                'name' => $m['custom_name'] ?: ucfirst($slug),
                'image' => !empty($m['image']) ? self::localAssetUrl($m['image']) : null,
                'product_count' => $liveCnt,
                'in_stock_count' => $liveCnt,
                'raw_categories_count' => 0,
                'raw_categories' => [],
                'is_default' => !empty($m['is_default']) ? 1 : 0,
            ];
        }

        usort($result, fn($a, $b) => ((int)$b['in_stock_count']) <=> ((int)$a['in_stock_count']));
        return $result;
    }

    private static function createCategory(array $data): array
    {
        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') {
            return ['success' => false, 'message' => 'ক্যাটাগরির নাম আবশ্যক।', 'status' => 400];
        }
        $slug = self::slugify($name);
        $image = !empty($data['image']) ? trim((string)$data['image']) : null;
        if (!empty($data['image_base64'])) {
            $saved = self::saveBase64Image((string)$data['image_base64'], 'categories');
            if ($saved) {
                $image = $saved;
            }
        }

        $stmt = self::pdo()->prepare("
            INSERT INTO category_meta (slug, uuid, custom_name, image, is_manual, is_default, is_deleted)
            VALUES (:slug, :uuid, :name, :image, 1, 0, 0)
            ON DUPLICATE KEY UPDATE custom_name = VALUES(custom_name), image = COALESCE(VALUES(image), image), is_deleted = 0
        ");
        $stmt->execute([':slug' => $slug, ':uuid' => $slug, ':name' => $name, ':image' => $image]);

        return ['success' => true, 'message' => 'ক্যাটাগরি তৈরি হয়েছে।', 'data' => ['uuid' => $slug, 'slug' => $slug, 'name' => $name], 'status' => 200];
    }

    private static function updateCategory(string $uuid, array $data): array
    {
        $name = trim((string)($data['name'] ?? ''));
        $image = array_key_exists('image', $data) ? trim((string)$data['image']) : null;
        if (!empty($data['image_base64'])) {
            $saved = self::saveBase64Image((string)$data['image_base64'], 'categories');
            if ($saved) {
                $image = $saved;
            }
        }

        $stmt = self::pdo()->prepare("
            INSERT INTO category_meta (slug, uuid, custom_name, image, is_manual, is_default, is_deleted)
            VALUES (:slug, :uuid, :name, :image, 0, 0, 0)
            ON DUPLICATE KEY UPDATE
                custom_name = IF(:name2 != '', :name3, custom_name),
                image = IF(:img_set = 1, :img2, image),
                is_deleted = 0
        ");
        $stmt->execute([
            ':slug' => $uuid,
            ':uuid' => $uuid,
            ':name' => $name !== '' ? $name : null,
            ':image' => $image,
            ':name2' => $name,
            ':name3' => $name,
            ':img_set' => ($image !== null && $image !== '') ? 1 : 0,
            ':img2' => $image,
        ]);

        return ['success' => true, 'message' => 'ক্যাটাগরি আপডেট হয়েছে।', 'data' => ['uuid' => $uuid, 'slug' => $uuid, 'name' => $name], 'status' => 200];
    }

    private static function deleteCategory(string $uuid): array
    {
        $stmt = self::pdo()->prepare("
            INSERT INTO category_meta (slug, uuid, is_deleted) VALUES (:slug, :uuid, 1)
            ON DUPLICATE KEY UPDATE is_deleted = 1
        ");
        $stmt->execute([':slug' => $uuid, ':uuid' => $uuid]);
        return ['success' => true, 'message' => 'ক্যাটাগরি মুছে ফেলা হয়েছে।', 'status' => 200];
    }

    // =========================================================================
    // PRODUCTS (SUPPLIER CATALOG + OVERRIDES + MANUAL PRODUCTS)
    // =========================================================================

    private static function extractVariants(array $rawVariants, int $defaultStock): array
    {
        $sizes = [];
        $colors = [];
        $seenSizes = [];
        $seenColors = [];

        $bnDigits = ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'];
        $toBn = static fn(int $n): string => strtr((string)$n, $bnDigits);
        $catalogIdx = 0;

        foreach ($rawVariants as $v) {
            if (!is_array($v)) {
                continue;
            }
            // Format A: Smart merged design variants -> ক্যাটালগ ১, ক্যাটালগ ২, ক্যাটালগ ৩...
            if (($v['type'] ?? '') === 'design_variant') {
                $catalogIdx++;
                $rawLabel = trim((string)($v['label'] ?? ''));
                if ($rawLabel === '' || preg_match('/^Option\s+(\d+)$/i', $rawLabel, $om)) {
                    $num = !empty($om[1]) ? (int)$om[1] : $catalogIdx;
                    $label = 'ক্যাটালগ ' . $toBn($num);
                } else {
                    $label = $rawLabel;
                }
                if (isset($seenColors[$label])) {
                    continue;
                }
                $seenColors[$label] = true;
                $vInStock = array_key_exists('in_stock', $v) ? !empty($v['in_stock']) : ($defaultStock > 0);
                $colors[] = [
                    'name' => $label,
                    'stock' => $vInStock ? max(1, $defaultStock) : 0,
                    'code' => null,
                    'image' => (string)($v['image'] ?? ''),
                    'sku' => (string)($v['sku'] ?? ''),
                    'url' => (string)($v['url'] ?? ''),
                    'is_catalog' => true,
                ];
                continue;
            }

            // Format B: WooCommerce attributes {attribute: "Size"|"Color"|..., options: [...]}
            $attr = strtolower(trim((string)($v['attribute'] ?? $v['name'] ?? '')));
            $opts = is_array($v['options'] ?? null) ? $v['options'] : [];
            if (!$opts) {
                continue;
            }

            if (str_contains($attr, 'size') || str_contains($attr, 'সাইজ') || str_contains($attr, 'inch') || str_contains($attr, 'length')) {
                foreach ($opts as $opt) {
                    $oName = trim((string)$opt);
                    if ($oName !== '' && !isset($seenSizes[$oName])) {
                        $seenSizes[$oName] = true;
                        $sizes[] = ['name' => $oName, 'stock' => $defaultStock];
                    }
                }
            } else {
                foreach ($opts as $opt) {
                    $oName = trim((string)$opt);
                    if ($oName !== '' && !isset($seenColors[$oName])) {
                        $seenColors[$oName] = true;
                        $colors[] = ['name' => $oName, 'stock' => $defaultStock, 'code' => null, 'image' => ''];
                    }
                }
            }
        }

        return [$sizes, $colors];
    }

    private static function formatUnifiedProductRow(array $row): array
    {
        $uid = (string)$row['unified_id'];
        $name = !empty($row['custom_name']) ? (string)$row['custom_name'] : (string)$row['name'];
        $slug = !empty($row['custom_slug']) ? (string)$row['custom_slug'] : $uid;
        $catSlug = !empty($row['custom_category_slug']) ? (string)$row['custom_category_slug'] : (string)$row['category_slug'];
        $catName = (string)($row['category'] ?? 'Other');
        $description = ($row['custom_description'] !== null && $row['custom_description'] !== '')
            ? (string)$row['custom_description']
            : (string)($row['description'] ?? '');

        $mainPrice = ($row['custom_main_price'] !== null) ? (float)$row['custom_main_price'] : (float)$row['wholesale_price'];
        $retailPrice = ($row['custom_retail_price'] !== null) ? (float)$row['custom_retail_price'] : (float)$row['retail_price'];
        $profit = max(0.0, round($retailPrice - $mainPrice, 2));
        $profitMargin = $retailPrice > 0 ? round(($profit / $retailPrice) * 100, 1) : 0.0;

        if ($row['custom_stock'] !== null) {
            $stock = max(0, (int)$row['custom_stock']);
        } elseif (empty($row['in_stock'])) {
            $stock = 0;
        } elseif ($row['stock_qty'] !== null) {
            $stock = max(0, (int)$row['stock_qty']);
        } else {
            // Live in-stock supplier item without explicit integer qty -> default 50 available
            $stock = 50;
        }

        $images = ($row['custom_images_json'] !== null && $row['custom_images_json'] !== '')
            ? self::decodeJson($row['custom_images_json'], [])
            : self::decodeJson($row['images_json'] ?? '[]', []);
        $images = array_values(array_filter(array_map(fn($u) => self::localAssetUrl((string)$u), $images)));

        $rawVariants = self::decodeJson($row['variants_json'] ?? '[]', []);
        [$extractedSizes, $extractedColors] = self::extractVariants($rawVariants, $stock);

        $sizes = ($row['custom_sizes_json'] !== null && $row['custom_sizes_json'] !== '')
            ? self::decodeJson($row['custom_sizes_json'], $extractedSizes)
            : $extractedSizes;
        $colors = ($row['custom_colors_json'] !== null && $row['custom_colors_json'] !== '')
            ? self::decodeJson($row['custom_colors_json'], $extractedColors)
            : $extractedColors;

        // Discount logic
        $discountPercent = (int)($row['discount_percent'] ?? 0);
        $discountEndsAt = $row['discount_ends_at'] ?? null;
        $hasDiscount = false;
        if ($discountPercent > 0 && $retailPrice > 0) {
            if (empty($discountEndsAt) || strtotime((string)$discountEndsAt) > time()) {
                $hasDiscount = true;
            }
        }
        $effectivePrice = $hasDiscount ? round($retailPrice * (1 - ($discountPercent / 100)), 2) : $retailPrice;

        $isLiveStorefront = ($stock > 0 && $retailPrice > 0 && ($row['custom_status'] ?? 'active') === 'active');
        $status = $row['custom_status'] ?? ($isLiveStorefront ? 'active' : 'inactive');

        return [
            'uuid' => $uid,
            'unified_id' => $uid,
            'slug' => $slug,
            'name' => $name,
            'description' => $description,
            'category_uuid' => $catSlug,
            'category_slug' => $catSlug,
            'category_name' => $catName,
            'main_price' => $mainPrice,
            'retailer_price' => $retailPrice,
            'effective_price' => $effectivePrice,
            'profit' => $profit,
            'profit_margin' => $profitMargin,
            'stock' => $stock,
            'in_stock' => $stock > 0 ? 1 : 0,
            'status' => $status,
            'price_status' => (string)($row['price_status'] ?? ($retailPrice > 0 ? 'AVAILABLE' : 'PRICE_LOCKED')),
            'has_discount' => $hasDiscount,
            'discount_percent' => $hasDiscount ? $discountPercent : 0,
            'discount_ends_at' => $hasDiscount ? $discountEndsAt : null,
            'images' => $images,
            'image' => $images[0] ?? null,
            'image_url' => $images[0] ?? null,
            'primary_image_url' => $images[0] ?? null,
            'sizes' => $sizes,
            'colors' => $colors,
            'variants_count' => count($sizes) + count($colors),
            'winner_supplier_id' => (string)($row['winner_supplier_id'] ?? ''),
            'winner_supplier_name' => (string)($row['winner_supplier_name'] ?? 'Manual'),
            'winner_product_url' => (string)($row['winner_product_url'] ?? ''),
            'winner_sku' => (string)($row['winner_sku'] ?? ''),
            'supplier_count' => (int)($row['supplier_count'] ?? 1),
            'suppliers' => self::decodeJson($row['suppliers_json'] ?? '[]', []),
            'is_manual' => !empty($row['is_manual']),
            'updated_at' => $row['updated_at'] ?? null,
        ];
    }

    public static function getProducts(array $params = []): array
    {
        $pdo = self::pdo();
        $activeOnly = (isset($params['status']) && strtolower((string)$params['status']) === 'active');
        $discountOnly = !empty($params['discount_only']);
        $limit = isset($params['limit']) ? max(0, (int)$params['limit']) : 0;

        $sql = "
            SELECT p.*,
                   o.custom_name, o.custom_slug, o.custom_category_slug, o.custom_description,
                   o.custom_main_price, o.custom_retail_price, o.custom_stock, o.custom_status,
                   o.custom_sizes_json, o.custom_colors_json, o.custom_images_json,
                   COALESCE(o.discount_percent, 0) AS discount_percent,
                   o.discount_ends_at,
                   COALESCE(o.is_deleted, 0) AS is_deleted
            FROM products p
            LEFT JOIN product_overrides o ON o.unified_id = p.unified_id
            WHERE COALESCE(o.is_deleted, 0) = 0
            ORDER BY p.in_stock DESC, (p.retail_price > 0) DESC, p.category_slug ASC, p.name ASC
        ";
        $rows = $pdo->query($sql)->fetchAll();

        $out = [];

        // Include manual admin products first
        $manualRows = $pdo->query('SELECT * FROM manual_products ORDER BY created_at DESC')->fetchAll();
        foreach ($manualRows as $m) {
            $mapped = self::formatUnifiedProductRow([
                'unified_id' => $m['unified_id'],
                'name' => $m['name'],
                'description' => $m['description'],
                'category' => $m['category'],
                'category_slug' => $m['category_slug'],
                'wholesale_price' => $m['main_price'],
                'retail_price' => $m['retailer_price'],
                'in_stock' => ((int)$m['stock'] > 0) ? 1 : 0,
                'stock_qty' => (int)$m['stock'],
                'price_status' => ((float)$m['retailer_price'] > 0) ? 'AVAILABLE' : 'PRICE_LOCKED',
                'images_json' => $m['images_json'],
                'variants_json' => '[]',
                'custom_slug' => $m['slug'],
                'custom_status' => $m['status'],
                'custom_sizes_json' => $m['sizes_json'],
                'custom_colors_json' => $m['colors_json'],
                'discount_percent' => $m['discount_percent'],
                'discount_ends_at' => $m['discount_ends_at'],
                'winner_supplier_id' => 'manual',
                'winner_supplier_name' => 'Manual Store',
                'winner_product_url' => '',
                'winner_sku' => $m['unified_id'],
                'supplier_count' => 1,
                'suppliers_json' => '[]',
                'is_manual' => true,
                'updated_at' => $m['updated_at'],
            ]);
            if ($activeOnly && ($mapped['stock'] <= 0 || $mapped['retailer_price'] <= 0 || $mapped['status'] !== 'active')) {
                continue;
            }
            if ($discountOnly && empty($mapped['has_discount'])) {
                continue;
            }
            $out[] = $mapped;
        }

        foreach ($rows as $row) {
            $item = self::formatUnifiedProductRow($row);
            if (in_array(strtolower((string)$item['category_slug']), self::EXCLUDED_CATEGORY_SLUGS, true)) {
                continue;
            }
            if ($activeOnly) {
                // Storefront strictly hides out-of-stock & ৳0 price-locked items
                if ($item['stock'] <= 0 || $item['retailer_price'] <= 0 || $item['status'] !== 'active') {
                    continue;
                }
            }
            if ($discountOnly && empty($item['has_discount'])) {
                continue;
            }
            $out[] = $item;
        }

        // Deterministic once-shuffled multi-category round-robin interleaving for storefront catalog
        // Ensures homepage/catalog shows varied categories per row without re-shuffling on refresh or infinite scroll
        if ($activeOnly && count($out) > 1) {
            $buckets = [];
            foreach ($out as $it) {
                $cKey = (string)($it['category_slug'] ?: 'misc');
                $buckets[$cKey][] = $it;
            }
            // Deterministic shuffle of items inside each category bucket
            foreach ($buckets as $cKey => &$bItems) {
                usort($bItems, static function ($a, $b) {
                    return strcmp(md5('ps_mix_v1:' . $a['unified_id']), md5('ps_mix_v1:' . $b['unified_id']));
                });
            }
            unset($bItems);

            // Deterministic category rotation order (varied across fashion, gadgets, bags, watches, etc.)
            $catKeys = array_keys($buckets);
            usort($catKeys, static function ($a, $b) {
                return strcmp(md5('ps_cat_v1:' . $a), md5('ps_cat_v1:' . $b));
            });

            $interleaved = [];
            $round = 0;
            $remaining = true;
            while ($remaining) {
                $remaining = false;
                foreach ($catKeys as $ck) {
                    if (isset($buckets[$ck][$round])) {
                        $interleaved[] = $buckets[$ck][$round];
                        $remaining = true;
                    }
                }
                $round++;
            }
            $out = $interleaved;
        }

        if ($limit > 0 && count($out) > $limit) {
            $out = array_slice($out, 0, $limit);
        }
        return $out;
    }

    public static function getProductByIdentifier(string $identifier): ?array
    {
        $pdo = self::pdo();

        // Check manual products first
        $mStmt = $pdo->prepare('SELECT * FROM manual_products WHERE unified_id = :u OR slug = :s LIMIT 1');
        $mStmt->execute([':u' => $identifier, ':s' => $identifier]);
        $m = $mStmt->fetch();
        if ($m) {
            return self::formatUnifiedProductRow([
                'unified_id' => $m['unified_id'],
                'name' => $m['name'],
                'description' => $m['description'],
                'category' => $m['category'],
                'category_slug' => $m['category_slug'],
                'wholesale_price' => $m['main_price'],
                'retail_price' => $m['retailer_price'],
                'in_stock' => ((int)$m['stock'] > 0) ? 1 : 0,
                'stock_qty' => (int)$m['stock'],
                'price_status' => ((float)$m['retailer_price'] > 0) ? 'AVAILABLE' : 'PRICE_LOCKED',
                'images_json' => $m['images_json'],
                'variants_json' => '[]',
                'custom_slug' => $m['slug'],
                'custom_status' => $m['status'],
                'custom_sizes_json' => $m['sizes_json'],
                'custom_colors_json' => $m['colors_json'],
                'discount_percent' => $m['discount_percent'],
                'discount_ends_at' => $m['discount_ends_at'],
                'winner_supplier_id' => 'manual',
                'winner_supplier_name' => 'Manual Store',
                'winner_product_url' => '',
                'winner_sku' => $m['unified_id'],
                'supplier_count' => 1,
                'suppliers_json' => '[]',
                'is_manual' => true,
                'updated_at' => $m['updated_at'],
            ]);
        }

        $stmt = $pdo->prepare("
            SELECT p.*,
                   o.custom_name, o.custom_slug, o.custom_category_slug, o.custom_description,
                   o.custom_main_price, o.custom_retail_price, o.custom_stock, o.custom_status,
                   o.custom_sizes_json, o.custom_colors_json, o.custom_images_json,
                   COALESCE(o.discount_percent, 0) AS discount_percent,
                   o.discount_ends_at,
                   COALESCE(o.is_deleted, 0) AS is_deleted
            FROM products p
            LEFT JOIN product_overrides o ON o.unified_id = p.unified_id
            WHERE (p.unified_id = :u OR o.custom_slug = :s) AND COALESCE(o.is_deleted, 0) = 0
            LIMIT 1
        ");
        $stmt->execute([':u' => $identifier, ':s' => $identifier]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $formatted = self::formatUnifiedProductRow($row);
        if (in_array(strtolower((string)$formatted['category_slug']), self::EXCLUDED_CATEGORY_SLUGS, true)) {
            return null;
        }
        return $formatted;
    }

    private static function createManualProduct(array $data): array
    {
        $pdo = self::pdo();
        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') {
            return ['success' => false, 'message' => 'প্রোডাক্টের নাম আবশ্যক।', 'status' => 400];
        }
        $uid = 'MAN-' . strtoupper(bin2hex(random_bytes(5)));
        $slug = self::slugify((string)($data['slug'] ?? $name));
        $catSlug = trim((string)($data['category_uuid'] ?? $data['category_slug'] ?? 'other'));
        $catName = $catSlug;
        foreach (self::getCategories() as $c) {
            if ($c['uuid'] === $catSlug || $c['slug'] === $catSlug) {
                $catName = $c['name'];
                $catSlug = $c['slug'];
                break;
            }
        }

        $images = is_array($data['images'] ?? null) ? $data['images'] : [];
        foreach (is_array($data['images_base64'] ?? null) ? $data['images_base64'] : [] as $b64) {
            $saved = self::saveBase64Image((string)$b64, 'products');
            if ($saved) {
                $images[] = $saved;
            }
        }

        $stmt = $pdo->prepare("
            INSERT INTO manual_products (
                unified_id, slug, name, description, category, category_slug,
                main_price, retailer_price, stock, status, images_json, sizes_json, colors_json
            ) VALUES (
                :uid, :slug, :name, :desc, :cat, :cslug, :mp, :rp, :st, :status, :imgs, :sizes, :colors
            )
        ");
        $stmt->execute([
            ':uid' => $uid,
            ':slug' => $slug,
            ':name' => $name,
            ':desc' => trim((string)($data['description'] ?? '')),
            ':cat' => $catName,
            ':cslug' => $catSlug,
            ':mp' => (float)($data['main_price'] ?? 0),
            ':rp' => (float)($data['retailer_price'] ?? 0),
            ':st' => max(0, (int)($data['stock'] ?? 0)),
            ':status' => (string)($data['status'] ?? 'active'),
            ':imgs' => json_encode(array_values($images), JSON_UNESCAPED_UNICODE),
            ':sizes' => json_encode($data['sizes'] ?? [], JSON_UNESCAPED_UNICODE),
            ':colors' => json_encode($data['colors'] ?? [], JSON_UNESCAPED_UNICODE),
        ]);

        return ['success' => true, 'message' => 'প্রোডাক্ট সফলভাবে যুক্ত হয়েছে।', 'data' => self::getProductByIdentifier($uid), 'status' => 200];
    }

    private static function updateProduct(string $uid, array $data): array
    {
        $pdo = self::pdo();
        $images = is_array($data['images'] ?? null) ? $data['images'] : [];
        foreach (is_array($data['images_base64'] ?? null) ? $data['images_base64'] : [] as $b64) {
            $saved = self::saveBase64Image((string)$b64, 'products');
            if ($saved) {
                $images[] = $saved;
            }
        }

        // Check if manual product
        $check = $pdo->prepare('SELECT unified_id FROM manual_products WHERE unified_id = ? LIMIT 1');
        $check->execute([$uid]);
        if ($check->fetch()) {
            $catSlug = trim((string)($data['category_uuid'] ?? 'other'));
            $catName = $catSlug;
            foreach (self::getCategories() as $c) {
                if ($c['uuid'] === $catSlug || $c['slug'] === $catSlug) {
                    $catName = $c['name'];
                    $catSlug = $c['slug'];
                    break;
                }
            }
            $pdo->prepare("
                UPDATE manual_products SET
                    name = :name, slug = :slug, description = :desc, category = :cat, category_slug = :cslug,
                    main_price = :mp, retailer_price = :rp, stock = :st, status = :status,
                    images_json = :imgs, sizes_json = :sizes, colors_json = :colors
                WHERE unified_id = :uid
            ")->execute([
                ':uid' => $uid,
                ':name' => trim((string)($data['name'] ?? '')),
                ':slug' => self::slugify((string)($data['slug'] ?? $data['name'] ?? $uid)),
                ':desc' => trim((string)($data['description'] ?? '')),
                ':cat' => $catName,
                ':cslug' => $catSlug,
                ':mp' => (float)($data['main_price'] ?? 0),
                ':rp' => (float)($data['retailer_price'] ?? 0),
                ':st' => max(0, (int)($data['stock'] ?? 0)),
                ':status' => (string)($data['status'] ?? 'active'),
                ':imgs' => json_encode(array_values($images), JSON_UNESCAPED_UNICODE),
                ':sizes' => json_encode($data['sizes'] ?? [], JSON_UNESCAPED_UNICODE),
                ':colors' => json_encode($data['colors'] ?? [], JSON_UNESCAPED_UNICODE),
            ]);
            return ['success' => true, 'data' => self::getProductByIdentifier($uid), 'status' => 200];
        }

        // Supplier product override
        $pdo->prepare("
            INSERT INTO product_overrides (
                unified_id, custom_name, custom_slug, custom_category_slug, custom_description,
                custom_main_price, custom_retail_price, custom_stock, custom_status,
                custom_sizes_json, custom_colors_json, custom_images_json
            ) VALUES (
                :uid, :name, :slug, :cslug, :desc, :mp, :rp, :st, :status, :sizes, :colors, :imgs
            )
            ON DUPLICATE KEY UPDATE
                custom_name = VALUES(custom_name),
                custom_slug = VALUES(custom_slug),
                custom_category_slug = VALUES(custom_category_slug),
                custom_description = VALUES(custom_description),
                custom_main_price = VALUES(custom_main_price),
                custom_retail_price = VALUES(custom_retail_price),
                custom_stock = VALUES(custom_stock),
                custom_status = VALUES(custom_status),
                custom_sizes_json = VALUES(custom_sizes_json),
                custom_colors_json = VALUES(custom_colors_json),
                custom_images_json = VALUES(custom_images_json)
        ")->execute([
            ':uid' => $uid,
            ':name' => trim((string)($data['name'] ?? '')),
            ':slug' => trim((string)($data['slug'] ?? '')) ?: null,
            ':cslug' => trim((string)($data['category_uuid'] ?? '')) ?: null,
            ':desc' => trim((string)($data['description'] ?? '')),
            ':mp' => (float)($data['main_price'] ?? 0),
            ':rp' => (float)($data['retailer_price'] ?? 0),
            ':st' => max(0, (int)($data['stock'] ?? 0)),
            ':status' => (string)($data['status'] ?? 'active'),
            ':sizes' => json_encode($data['sizes'] ?? [], JSON_UNESCAPED_UNICODE),
            ':colors' => json_encode($data['colors'] ?? [], JSON_UNESCAPED_UNICODE),
            ':imgs' => !empty($images) ? json_encode(array_values($images), JSON_UNESCAPED_UNICODE) : null,
        ]);

        return ['success' => true, 'data' => self::getProductByIdentifier($uid), 'status' => 200];
    }

    private static function deleteProduct(string $uid): array
    {
        $pdo = self::pdo();
        $stmt = $pdo->prepare('DELETE FROM manual_products WHERE unified_id = ?');
        $stmt->execute([$uid]);
        if ($stmt->rowCount() === 0) {
            $pdo->prepare('INSERT INTO product_overrides (unified_id, is_deleted) VALUES (?, 1) ON DUPLICATE KEY UPDATE is_deleted = 1')
                ->execute([$uid]);
        }
        return ['success' => true, 'message' => 'প্রোডাক্ট মুছে ফেলা হয়েছে।', 'status' => 200];
    }

    private static function updateProductStock(string $uid, array $data): array
    {
        $pdo = self::pdo();
        $stock = max(0, (int)($data['stock'] ?? 0));
        $sizesJson = isset($data['sizes']) ? json_encode($data['sizes'], JSON_UNESCAPED_UNICODE) : null;
        $colorsJson = isset($data['colors']) ? json_encode($data['colors'], JSON_UNESCAPED_UNICODE) : null;

        $check = $pdo->prepare('SELECT unified_id FROM manual_products WHERE unified_id = ? LIMIT 1');
        $check->execute([$uid]);
        if ($check->fetch()) {
            $pdo->prepare('UPDATE manual_products SET stock = :st, sizes_json = COALESCE(:sz, sizes_json), colors_json = COALESCE(:cl, colors_json) WHERE unified_id = :uid')
                ->execute([':st' => $stock, ':sz' => $sizesJson, ':cl' => $colorsJson, ':uid' => $uid]);
        } else {
            $pdo->prepare("
                INSERT INTO product_overrides (unified_id, custom_stock, custom_sizes_json, custom_colors_json)
                VALUES (:uid, :st, :sz, :cl)
                ON DUPLICATE KEY UPDATE
                    custom_stock = VALUES(custom_stock),
                    custom_sizes_json = COALESCE(VALUES(custom_sizes_json), custom_sizes_json),
                    custom_colors_json = COALESCE(VALUES(custom_colors_json), custom_colors_json)
            ")->execute([':uid' => $uid, ':st' => $stock, ':sz' => $sizesJson, ':cl' => $colorsJson]);
        }

        return ['success' => true, 'data' => self::getProductByIdentifier($uid), 'status' => 200];
    }

    private static function adjustProductStock(string $uid, int $change): array
    {
        $prod = self::getProductByIdentifier($uid);
        if (!$prod) {
            return ['success' => false, 'message' => 'Product not found', 'status' => 404];
        }
        $newStock = max(0, ((int)$prod['stock']) + $change);
        return self::updateProductStock($uid, ['stock' => $newStock]);
    }

    private static function setProductDiscount(string $uid, array $data): array
    {
        $pdo = self::pdo();
        $percent = max(0, min(95, (int)($data['discount_percent'] ?? 0)));
        $endsAt = !empty($data['discount_ends_at']) ? (string)$data['discount_ends_at'] : null;

        $check = $pdo->prepare('SELECT unified_id FROM manual_products WHERE unified_id = ? LIMIT 1');
        $check->execute([$uid]);
        if ($check->fetch()) {
            $pdo->prepare('UPDATE manual_products SET discount_percent = :p, discount_ends_at = :e WHERE unified_id = :u')
                ->execute([':p' => $percent, ':e' => $endsAt, ':u' => $uid]);
        } else {
            $pdo->prepare("
                INSERT INTO product_overrides (unified_id, discount_percent, discount_ends_at)
                VALUES (:u, :p, :e)
                ON DUPLICATE KEY UPDATE discount_percent = VALUES(discount_percent), discount_ends_at = VALUES(discount_ends_at)
            ")->execute([':u' => $uid, ':p' => $percent, ':e' => $endsAt]);
        }
        return ['success' => true, 'data' => self::getProductByIdentifier($uid), 'status' => 200];
    }

    private static function removeProductDiscount(string $uid): array
    {
        return self::setProductDiscount($uid, ['discount_percent' => 0, 'discount_ends_at' => null]);
    }

    // =========================================================================
    // ORDERS (100% LOCAL MYSQL)
    // =========================================================================

    private static function normalizeOrderStatus(string $status): string
    {
        $s = strtolower(trim($status));
        if (in_array($s, ['pending', 'processing', 'delivered', 'cancel'], true)) {
            return $s;
        }
        if ($s === 'cancelled' || $s === 'canceled') {
            return 'cancel';
        }
        if ($s === 'confirmed' || $s === 'shipped') {
            return 'processing';
        }
        return 'pending';
    }

    private static function formatOrderRow(array $o, array $items): array
    {
        $status = self::normalizeOrderStatus((string)($o['status'] ?? 'pending'));
        $formattedItems = [];
        $calcWholesale = 0.0;
        $calcSubtotal = 0.0;
        foreach ($items as $it) {
            $qty = (int)($it['qty'] ?? 1);
            $unit = (float)($it['retail_price'] ?? 0);
            $whUnit = (float)($it['wholesale_price'] ?? 0);
            $lineTotal = (float)($it['line_total'] ?? ($unit * $qty));
            $lineWholesale = round($whUnit * $qty, 2);
            $lineProfit = round(max(0.0, $lineTotal - $lineWholesale), 2);
            $calcWholesale += $lineWholesale;
            $calcSubtotal += $lineTotal;

            $formattedItems[] = [
                'id' => (int)$it['id'],
                'product_uuid' => $it['unified_id'],
                'product_name' => $it['product_name'],
                'product_image' => $it['product_image'] ?? null,
                'size' => $it['size'] ?? null,
                'color' => $it['color'] ?: ($it['variant_label'] ?: null),
                'supplier_name' => $it['supplier_name'] ?? '',
                'supplier_url' => $it['supplier_url'] ?? '',
                'sku' => $it['sku'] ?? '',
                'quantity' => $qty,
                'unit_price' => $unit,
                'wholesale_price' => $whUnit,
                'line_wholesale' => $lineWholesale,
                'unit_profit' => round(max(0.0, $unit - $whUnit), 2),
                'line_profit' => $lineProfit,
                'total_price' => $lineTotal,
            ];
        }

        $totalWholesale = ((float)($o['total_wholesale'] ?? 0)) > 0 ? (float)$o['total_wholesale'] : round($calcWholesale, 2);
        $subtotalVal = ((float)($o['subtotal'] ?? 0)) > 0 ? (float)$o['subtotal'] : round($calcSubtotal, 2);
        $estProfit = round(max(0.0, $subtotalVal - $totalWholesale), 2);

        return [
            'id' => (int)$o['id'],
            'uuid' => $o['uuid'] ?: ('ord-' . $o['id']),
            'order_number' => $o['order_code'],
            'customer_name' => $o['customer_name'],
            'customer_phone' => $o['customer_phone'],
            'customer_email' => $o['customer_email'] ?? null,
            'division' => $o['division'] ?: 'ঢাকা',
            'district' => $o['district'] ?: 'ঢাকা',
            'upazilla' => $o['upazilla'] ?: '',
            'delivery_address' => $o['customer_address'],
            'delivery_zone' => $o['delivery_area'] ?: 'inside_dhaka',
            'delivery_charge' => (float)$o['delivery_charge'],
            'subtotal' => $subtotalVal,
            'total_amount' => (float)$o['total_amount'],
            'total_wholesale' => $totalWholesale,
            'estimated_profit' => $estProfit,
            'payment_method' => $o['payment_method'] ?: 'cash_on_delivery',
            'status' => $status,
            'created_at' => $o['created_at'],
            'items' => $formattedItems,
        ];
    }

    public static function getOrders(): array
    {
        $pdo = self::pdo();
        $orders = $pdo->query('SELECT * FROM orders ORDER BY id DESC LIMIT 300')->fetchAll();
        if (!$orders) {
            return [];
        }
        $ids = array_map(fn($r) => (int)$r['id'], $orders);
        $in = implode(',', $ids);
        $itemsByOrder = [];
        foreach ($pdo->query("SELECT * FROM order_items WHERE order_id IN ({$in}) ORDER BY id ASC")->fetchAll() as $it) {
            $itemsByOrder[(int)$it['order_id']][] = $it;
        }
        return array_map(fn($o) => self::formatOrderRow($o, $itemsByOrder[(int)$o['id']] ?? []), $orders);
    }

    public static function getOrderStats(): array
    {
        $orders = self::getOrders();
        $stats = [
            'total' => count($orders),
            'pending' => 0,
            'processing' => 0,
            'delivered' => 0,
            'cancel' => 0,
            'delivered_revenue' => 0.0,
            'delivered_item_sales' => 0.0,
            'delivered_buying_cost' => 0.0,
            'delivered_delivery_fee' => 0.0,
            'delivered_profit' => 0.0,
            'active_profit' => 0.0,
        ];
        foreach ($orders as $o) {
            $s = $o['status'];
            if (isset($stats[$s])) {
                $stats[$s]++;
            }
            if ($s === 'delivered') {
                $stats['delivered_revenue'] += (float)$o['total_amount'];
                $stats['delivered_item_sales'] += (float)$o['subtotal'];
                $stats['delivered_buying_cost'] += (float)$o['total_wholesale'];
                $stats['delivered_delivery_fee'] += (float)$o['delivery_charge'];
                $stats['delivered_profit'] += (float)$o['estimated_profit'];
            } elseif ($s === 'pending' || $s === 'processing') {
                $stats['active_profit'] += (float)$o['estimated_profit'];
            }
        }
        return $stats;
    }

    private static function createOrder(array $data): array
    {
        $pdo = self::pdo();
        $name = trim((string)($data['customer_name'] ?? ''));
        $phone = trim((string)($data['customer_phone'] ?? ''));
        $address = trim((string)($data['delivery_address'] ?? ''));
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];

        if ($name === '' || $phone === '' || $address === '' || empty($items)) {
            return ['success' => false, 'message' => 'অর্ডারের সকল তথ্য সঠিকভাবে প্রদান করুন।', 'status' => 400];
        }

        $deliveryCharge = (float)($data['delivery_charge'] ?? 80.0);
        $zone = trim((string)($data['delivery_zone'] ?? 'inside_dhaka'));
        $subtotal = 0.0;
        $totalWholesale = 0.0;
        $preparedItems = [];

        foreach ($items as $it) {
            $pUid = trim((string)($it['product_uuid'] ?? ''));
            $qty = max(1, (int)($it['quantity'] ?? 1));
            $prod = $pUid !== '' ? self::getProductByIdentifier($pUid) : null;
            $unitPrice = $prod ? (float)$prod['effective_price'] : (float)($it['unit_price'] ?? 0);
            $wholesale = $prod ? (float)$prod['main_price'] : 0.0;
            $lineTotal = round($unitPrice * $qty, 2);
            $subtotal += $lineTotal;
            $totalWholesale += ($wholesale * $qty);

            // Resolve exact supplier URL, SKU & image for selected Catalog option (e.g. ক্যাটালগ ৩)
            $chosenColor = !empty($it['color']) ? trim((string)$it['color']) : null;
            $supUrl = $prod['winner_product_url'] ?? '';
            $supSku = $prod['winner_sku'] ?? '';
            $itemImg = $prod['image'] ?? null;
            if ($prod && $chosenColor && is_array($prod['colors'] ?? null)) {
                foreach ($prod['colors'] as $cOpt) {
                    if (is_array($cOpt) && trim((string)($cOpt['name'] ?? '')) === $chosenColor) {
                        if (!empty($cOpt['url'])) {
                            $supUrl = (string)$cOpt['url'];
                        }
                        if (!empty($cOpt['sku'])) {
                            $supSku = (string)$cOpt['sku'];
                        }
                        if (!empty($cOpt['image'])) {
                            $itemImg = (string)$cOpt['image'];
                        }
                        break;
                    }
                }
            }

            $preparedItems[] = [
                'unified_id' => $prod['unified_id'] ?? ($pUid ?: 'ITEM'),
                'product_name' => $prod['name'] ?? trim((string)($it['product_name'] ?? 'Product')),
                'variant_label' => trim(implode(' / ', array_filter([$it['size'] ?? '', $chosenColor ?? '']))),
                'size' => !empty($it['size']) ? trim((string)$it['size']) : null,
                'color' => $chosenColor,
                'product_image' => $itemImg,
                'supplier_name' => $prod['winner_supplier_name'] ?? 'Manual Store',
                'supplier_url' => $supUrl,
                'sku' => $supSku,
                'qty' => $qty,
                'wholesale_price' => $wholesale,
                'retail_price' => $unitPrice,
                'line_total' => $lineTotal,
            ];
        }

        $totalAmount = round($subtotal + $deliveryCharge, 2);
        $estProfit = round(max(0.0, $subtotal - $totalWholesale), 2);
        $orderCode = 'PS-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $uuid = 'ord-' . bin2hex(random_bytes(8));

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("
                INSERT INTO orders (
                    uuid, order_code, customer_name, customer_phone, customer_email,
                    customer_address, division, district, upazilla,
                    delivery_area, delivery_charge, subtotal, total_amount,
                    total_wholesale, estimated_profit, payment_method, status
                ) VALUES (
                    :uuid, :code, :cname, :cphone, :cemail,
                    :caddr, :div, :dist, :upz,
                    :area, :dcharge, :sub, :tot,
                    :wh, :prof, 'cash_on_delivery', 'pending'
                )
            ");
            $stmt->execute([
                ':uuid' => $uuid,
                ':code' => $orderCode,
                ':cname' => $name,
                ':cphone' => $phone,
                ':cemail' => !empty($data['customer_email']) ? trim((string)$data['customer_email']) : null,
                ':caddr' => $address,
                ':div' => trim((string)($data['division'] ?? 'ঢাকা')),
                ':dist' => trim((string)($data['district'] ?? 'ঢাকা')),
                ':upz' => trim((string)($data['upazilla'] ?? '')),
                ':area' => $zone,
                ':dcharge' => $deliveryCharge,
                ':sub' => $subtotal,
                ':tot' => $totalAmount,
                ':wh' => $totalWholesale,
                ':prof' => $estProfit,
            ]);
            $orderId = (int)$pdo->lastInsertId();

            $iStmt = $pdo->prepare("
                INSERT INTO order_items (
                    order_id, unified_id, product_name, variant_label, size, color, product_image,
                    supplier_name, supplier_url, sku, qty, wholesale_price, retail_price, line_total
                ) VALUES (
                    :oid, :uid, :pname, :vlabel, :sz, :cl, :img,
                    :sname, :surl, :sku, :qty, :wh, :rp, :lt
                )
            ");
            foreach ($preparedItems as $pi) {
                $iStmt->execute([
                    ':oid' => $orderId,
                    ':uid' => $pi['unified_id'],
                    ':pname' => $pi['product_name'],
                    ':vlabel' => $pi['variant_label'],
                    ':sz' => $pi['size'],
                    ':cl' => $pi['color'],
                    ':img' => $pi['product_image'],
                    ':sname' => $pi['supplier_name'],
                    ':surl' => $pi['supplier_url'],
                    ':sku' => $pi['sku'],
                    ':qty' => $pi['qty'],
                    ':wh' => $pi['wholesale_price'],
                    ':rp' => $pi['retail_price'],
                    ':lt' => $pi['line_total'],
                ]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $row = $pdo->query("SELECT * FROM orders WHERE id = {$orderId} LIMIT 1")->fetch();
        $savedItems = $pdo->query("SELECT * FROM order_items WHERE order_id = {$orderId}")->fetchAll();

        return [
            'success' => true,
            'message' => 'অর্ডার সফলভাবে গৃহীত হয়েছে।',
            'data' => self::formatOrderRow($row, $savedItems),
            'status' => 200,
        ];
    }

    private static function updateOrderStatus(string $uuid, string $newStatus): array
    {
        $status = self::normalizeOrderStatus($newStatus);
        $pdo = self::pdo();
        $stmt = $pdo->prepare('UPDATE orders SET status = :st WHERE uuid = :u OR order_code = :c');
        $stmt->execute([':st' => $status, ':u' => $uuid, ':c' => $uuid]);
        return ['success' => true, 'message' => 'অর্ডার স্ট্যাটাস আপডেট হয়েছে।', 'data' => ['uuid' => $uuid, 'status' => $status], 'status' => 200];
    }

    private static function trackOrder(string $orderNumber): array
    {
        $pdo = self::pdo();
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE order_code = :c OR uuid = :u LIMIT 1');
        $stmt->execute([':c' => trim($orderNumber), ':u' => trim($orderNumber)]);
        $row = $stmt->fetch();
        if (!$row) {
            return ['success' => false, 'message' => 'এই নম্বরে কোনো অর্ডার খুঁজে পাওয়া যায়নি।', 'status' => 404];
        }
        $items = $pdo->query('SELECT * FROM order_items WHERE order_id = ' . (int)$row['id'])->fetchAll();
        $order = self::formatOrderRow($row, $items);
        $s = $order['status'];
        $isCancelled = ($s === 'cancel');

        $steps = [
            [
                'icon' => 'check-circle',
                'title' => 'অর্ডার গৃহীত হয়েছে (Pending)',
                'subtitle' => 'আপনার অর্ডারটি আমাদের সিস্টেমে সফলভাবে জমা হয়েছে।',
                'completed' => !$isCancelled,
                'current' => ($s === 'pending'),
            ],
            [
                'icon' => 'package',
                'title' => 'প্রসেসিং ও প্যাকেজিং (Processing)',
                'subtitle' => 'পণ্যটি সাপ্লায়ার থেকে যাচাই ও প্যাকেজিং করা হচ্ছে।',
                'completed' => in_array($s, ['processing', 'delivered'], true),
                'current' => ($s === 'processing'),
            ],
            [
                'icon' => 'truck',
                'title' => 'ডেলিভারি সম্পন্ন (Delivered)',
                'subtitle' => 'পণ্যটি সফলভাবে গ্রাহকের হাতে পৌঁছে দেওয়া হয়েছে।',
                'completed' => ($s === 'delivered'),
                'current' => ($s === 'delivered'),
            ],
        ];

        return [
            'success' => true,
            'data' => [
                'order' => $order,
                'roadmap' => [
                    'is_cancelled' => $isCancelled,
                    'steps' => $steps,
                ],
            ],
            'status' => 200,
        ];
    }

    // =========================================================================
    // DELIVERY CHARGES
    // =========================================================================

    public static function getDeliveryCharges(bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM delivery_charges' . ($activeOnly ? " WHERE status = 'active'" : '') . ' ORDER BY sort_order ASC, title ASC';
        return self::pdo()->query($sql)->fetchAll();
    }

    private static function saveDeliveryCharge(?string $uuid, array $data): array
    {
        $pdo = self::pdo();
        $title = trim((string)($data['title'] ?? ''));
        if ($title === '') {
            return ['success' => false, 'message' => 'ডেলিভারি জোনের নাম আবশ্যক।', 'status' => 400];
        }
        $id = $uuid ?: ('dc-' . bin2hex(random_bytes(5)));
        $code = trim((string)($data['code'] ?? '')) ?: self::slugify($title);
        $amount = max(0.0, (float)($data['amount'] ?? 80));
        $desc = trim((string)($data['description'] ?? ''));
        $status = (string)($data['status'] ?? 'active');
        $sort = (int)($data['sort_order'] ?? 1);
        $isDef = !empty($data['is_default']) ? 1 : 0;

        if ($isDef === 1) {
            $pdo->exec('UPDATE delivery_charges SET is_default = 0');
        }

        $pdo->prepare("
            INSERT INTO delivery_charges (uuid, title, code, amount, description, status, is_default, sort_order)
            VALUES (:u, :t, :c, :a, :d, :s, :def, :so)
            ON DUPLICATE KEY UPDATE
                title = VALUES(title), code = VALUES(code), amount = VALUES(amount),
                description = VALUES(description), status = VALUES(status),
                is_default = VALUES(is_default), sort_order = VALUES(sort_order)
        ")->execute([
            ':u' => $id, ':t' => $title, ':c' => $code, ':a' => $amount,
            ':d' => $desc, ':s' => $status, ':def' => $isDef, ':so' => $sort,
        ]);

        return ['success' => true, 'data' => ['uuid' => $id], 'status' => 200];
    }

    private static function deleteDeliveryCharge(string $uuid): array
    {
        self::pdo()->prepare('DELETE FROM delivery_charges WHERE uuid = ?')->execute([$uuid]);
        return ['success' => true, 'message' => 'ডেলিভারি চার্জ মুছে ফেলা হয়েছে।', 'status' => 200];
    }
}
