<?php
/**
 * Receives cleaned, deduplicated, BD-market-ranked catalog from ponnostack_store_agent.
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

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

$products = $payload['products'];

try {
    $pdo->beginTransaction();
    $pdo->exec('DELETE FROM products');

    $stmt = $pdo->prepare(
        'INSERT INTO products (
            unified_id, title, category, brand,
            winner_supplier_id, winner_supplier_name, winner_supplier_url,
            cost_price, selling_price, total_stock,
            images_json, description, variants_json, attributes_json,
            backup_suppliers_json, supplier_count, market_demand_score, demand_reason
        ) VALUES (
            :unified_id, :title, :category, :brand,
            :winner_supplier_id, :winner_supplier_name, :winner_supplier_url,
            :cost_price, :selling_price, :total_stock,
            :images_json, :description, :variants_json, :attributes_json,
            :backup_suppliers_json, :supplier_count, :market_demand_score, :demand_reason
        )'
    );

    foreach ($products as $p) {
        $stmt->execute([
            ':unified_id' => $p['unified_id'],
            ':title' => $p['title'],
            ':category' => $p['category'],
            ':brand' => $p['brand'] ?? '',
            ':winner_supplier_id' => $p['winner_supplier_id'],
            ':winner_supplier_name' => $p['winner_supplier_name'],
            ':winner_supplier_url' => $p['winner_supplier_url'],
            ':cost_price' => $p['cost_price'],
            ':selling_price' => $p['selling_price'],
            ':total_stock' => $p['total_stock'],
            ':images_json' => json_encode($p['images'] ?? [], JSON_UNESCAPED_UNICODE),
            ':description' => $p['description'] ?? '',
            ':variants_json' => json_encode($p['variants'] ?? [], JSON_UNESCAPED_UNICODE),
            ':attributes_json' => json_encode($p['attributes'] ?? [], JSON_UNESCAPED_UNICODE),
            ':backup_suppliers_json' => json_encode($p['backup_suppliers'] ?? [], JSON_UNESCAPED_UNICODE),
            ':supplier_count' => $p['supplier_count'] ?? 1,
            ':market_demand_score' => $p['market_demand_score'] ?? 0,
            ':demand_reason' => $p['demand_reason'] ?? '',
        ]);
    }

    $logStmt = $pdo->prepare('INSERT INTO sync_logs (products_received) VALUES (?)');
    $logStmt->execute([count($products)]);

    $pdo->commit();
    echo json_encode(['ok' => true, 'synced_count' => count($products)]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
