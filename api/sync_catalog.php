<?php
/**
 * Receives cleansed & merged categories + products from ponnostack_store_agent in chunked batches.
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';
$pdo = LocalDb::connect();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);

if (!is_array($payload) || !isset($payload['products']) || !is_array($payload['products'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload: products array required']);
    exit;
}

$mode = ($payload['mode'] ?? 'replace') === 'append' ? 'append' : 'replace';
$products = $payload['products'];
$categories = is_array($payload['unified_categories'] ?? null) ? $payload['unified_categories'] : [];
$scanRun = is_array($payload['scan_run'] ?? null) ? $payload['scan_run'] : null;
$scanEvents = is_array($payload['scan_events'] ?? null) ? $payload['scan_events'] : [];

try {
    $pdo->beginTransaction();

    if ($mode === 'replace') {
        $pdo->exec('DELETE FROM products');
        if ($categories) {
            $pdo->exec('DELETE FROM unified_categories');
            $catStmt = $pdo->prepare(
                'INSERT INTO unified_categories (
                    slug, name, raw_categories_count, raw_categories_json, products_count, in_stock_count
                ) VALUES (
                    :slug, :name, :raw_categories_count, :raw_categories_json, :products_count, :in_stock_count
                )'
            );
            foreach ($categories as $c) {
                $catStmt->execute([
                    ':slug' => $c['slug'] ?? 'other',
                    ':name' => $c['name'] ?? 'Other',
                    ':raw_categories_count' => (int)($c['raw_categories_count'] ?? 0),
                    ':raw_categories_json' => json_encode($c['raw_categories'] ?? [], JSON_UNESCAPED_UNICODE),
                    ':products_count' => (int)($c['products_count'] ?? 0),
                    ':in_stock_count' => (int)($c['in_stock_count'] ?? 0),
                ]);
            }
        }
    }

    $stmt = $pdo->prepare(
        'INSERT INTO products (
            unified_id, name, description, category, category_slug,
            winner_supplier_id, winner_supplier_name, winner_product_url, winner_sku,
            wholesale_price, retail_price, price_status,
            in_stock, stock_qty, rating, review_count,
            images_json, variants_json, supplier_count, suppliers_json
        ) VALUES (
            :unified_id, :name, :description, :category, :category_slug,
            :winner_supplier_id, :winner_supplier_name, :winner_product_url, :winner_sku,
            :wholesale_price, :retail_price, :price_status,
            :in_stock, :stock_qty, :rating, :review_count,
            :images_json, :variants_json, :supplier_count, :suppliers_json
        )
        ON DUPLICATE KEY UPDATE
            name = VALUES(name),
            description = VALUES(description),
            category = VALUES(category),
            category_slug = VALUES(category_slug),
            winner_supplier_id = VALUES(winner_supplier_id),
            winner_supplier_name = VALUES(winner_supplier_name),
            winner_product_url = VALUES(winner_product_url),
            winner_sku = VALUES(winner_sku),
            wholesale_price = VALUES(wholesale_price),
            retail_price = VALUES(retail_price),
            price_status = VALUES(price_status),
            in_stock = VALUES(in_stock),
            stock_qty = VALUES(stock_qty),
            rating = VALUES(rating),
            review_count = VALUES(review_count),
            images_json = VALUES(images_json),
            variants_json = VALUES(variants_json),
            supplier_count = VALUES(supplier_count),
            suppliers_json = VALUES(suppliers_json)'
    );

    foreach ($products as $p) {
        $stmt->execute([
            ':unified_id' => $p['unified_id'],
            ':name' => mb_substr($p['name'] ?? '', 0, 255),
            ':description' => $p['description'] ?? '',
            ':category' => $p['category'] ?? 'Other',
            ':category_slug' => $p['category_slug'] ?? 'other',
            ':winner_supplier_id' => $p['winner_supplier_id'] ?? '',
            ':winner_supplier_name' => $p['winner_supplier_name'] ?? '',
            ':winner_product_url' => mb_substr($p['winner_product_url'] ?? '', 0, 500),
            ':winner_sku' => mb_substr($p['winner_sku'] ?? '', 0, 120),
            ':wholesale_price' => (float)($p['wholesale_price'] ?? 0),
            ':retail_price' => (float)($p['retail_price'] ?? 0),
            ':price_status' => $p['price_status'] ?? 'AVAILABLE',
            ':in_stock' => !empty($p['in_stock']) ? 1 : 0,
            ':stock_qty' => isset($p['stock_qty']) && $p['stock_qty'] !== null ? (int)$p['stock_qty'] : null,
            ':rating' => (float)($p['rating'] ?? 0),
            ':review_count' => (int)($p['review_count'] ?? 0),
            ':images_json' => json_encode($p['images'] ?? [], JSON_UNESCAPED_UNICODE),
            ':variants_json' => json_encode($p['variants'] ?? [], JSON_UNESCAPED_UNICODE),
            ':supplier_count' => (int)($p['supplier_count'] ?? 1),
            ':suppliers_json' => json_encode($p['suppliers'] ?? [], JSON_UNESCAPED_UNICODE),
        ]);
    }

    $logStmt = $pdo->prepare('INSERT INTO sync_logs (products_received) VALUES (?)');
    $logStmt->execute([count($products)]);

    $scanRunId = null;
    if ($mode === 'replace' && $scanRun !== null) {
        $runStmt = $pdo->prepare(
            'INSERT INTO scan_runs (
                scope, suppliers_count, raw_products_count, unified_products_count,
                duplicates_merged, in_stock_count, out_of_stock_count,
                new_products_count, stock_out_events_count, back_in_stock_count, price_changes_count
            ) VALUES (
                :scope, :suppliers_count, :raw_products_count, :unified_products_count,
                :duplicates_merged, :in_stock_count, :out_of_stock_count,
                :new_products_count, :stock_out_events_count, :back_in_stock_count, :price_changes_count
            )'
        );
        $runStmt->execute([
            ':scope' => $scanRun['scope'] ?? 'all',
            ':suppliers_count' => (int)($scanRun['suppliers_count'] ?? 0),
            ':raw_products_count' => (int)($scanRun['raw_products_count'] ?? 0),
            ':unified_products_count' => (int)($scanRun['unified_products_count'] ?? 0),
            ':duplicates_merged' => (int)($scanRun['duplicates_merged'] ?? 0),
            ':in_stock_count' => (int)($scanRun['in_stock_count'] ?? 0),
            ':out_of_stock_count' => (int)($scanRun['out_of_stock_count'] ?? 0),
            ':new_products_count' => (int)($scanRun['new_products_count'] ?? 0),
            ':stock_out_events_count' => (int)($scanRun['stock_out_events_count'] ?? 0),
            ':back_in_stock_count' => (int)($scanRun['back_in_stock_count'] ?? 0),
            ':price_changes_count' => (int)($scanRun['price_changes_count'] ?? 0),
        ]);
        $scanRunId = (int)$pdo->lastInsertId();

        if ($scanEvents) {
            $evStmt = $pdo->prepare(
                'INSERT INTO scan_events (
                    scan_run_id, event_type, unified_id, product_name, category,
                    supplier_name, product_url, old_value, new_value
                ) VALUES (
                    :scan_run_id, :event_type, :unified_id, :product_name, :category,
                    :supplier_name, :product_url, :old_value, :new_value
                )'
            );
            foreach ($scanEvents as $ev) {
                $evStmt->execute([
                    ':scan_run_id' => $scanRunId,
                    ':event_type' => $ev['event_type'] ?? 'CHANGE',
                    ':unified_id' => $ev['unified_id'] ?? '',
                    ':product_name' => mb_substr($ev['product_name'] ?? '', 0, 255),
                    ':category' => mb_substr($ev['category'] ?? '', 0, 120),
                    ':supplier_name' => mb_substr($ev['supplier_name'] ?? '', 0, 120),
                    ':product_url' => mb_substr($ev['product_url'] ?? '', 0, 500),
                    ':old_value' => mb_substr($ev['old_value'] ?? '', 0, 120),
                    ':new_value' => mb_substr($ev['new_value'] ?? '', 0, 120),
                ]);
            }
        }
    }

    $pdo->commit();
    echo json_encode([
        'ok' => true,
        'mode' => $mode,
        'synced_count' => count($products),
        'categories_synced' => count($categories),
        'scan_run_id' => $scanRunId,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
