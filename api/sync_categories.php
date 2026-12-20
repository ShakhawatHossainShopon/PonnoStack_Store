<?php
/**
 * Receives fetched categories from the 4 suppliers via ponnostack_store_agent.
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

if (!is_array($payload) || !isset($payload['suppliers']) || !is_array($payload['suppliers'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload: suppliers array required']);
    exit;
}

$suppliers = $payload['suppliers'];
$categories = is_array($payload['categories'] ?? null) ? $payload['categories'] : [];

try {
    $pdo->beginTransaction();
    $pdo->exec('DELETE FROM supplier_categories');
    $pdo->exec('DELETE FROM supplier_status');

    $statusStmt = $pdo->prepare(
        'INSERT INTO supplier_status (supplier_id, supplier_name, status, source_url, categories_count, error)
         VALUES (:supplier_id, :supplier_name, :status, :source_url, :categories_count, :error)'
    );

    foreach ($suppliers as $s) {
        $statusStmt->execute([
            ':supplier_id' => $s['supplier_id'] ?? '',
            ':supplier_name' => $s['supplier_name'] ?? '',
            ':status' => $s['status'] ?? 'UNKNOWN',
            ':source_url' => $s['source_url'] ?? '',
            ':categories_count' => (int)($s['categories_count'] ?? 0),
            ':error' => $s['error'] ?? '',
        ]);
    }

    $catStmt = $pdo->prepare(
        'INSERT INTO supplier_categories (supplier_id, supplier_name, name, slug, url, product_count)
         VALUES (:supplier_id, :supplier_name, :name, :slug, :url, :product_count)'
    );

    foreach ($categories as $c) {
        $catStmt->execute([
            ':supplier_id' => $c['supplier_id'] ?? '',
            ':supplier_name' => $c['supplier_name'] ?? '',
            ':name' => $c['name'] ?? '',
            ':slug' => $c['slug'] ?? '',
            ':url' => $c['url'] ?? '',
            ':product_count' => isset($c['product_count']) ? (int)$c['product_count'] : null,
        ]);
    }

    $pdo->commit();
    echo json_encode([
        'ok' => true,
        'suppliers_count' => count($suppliers),
        'categories_count' => count($categories),
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
