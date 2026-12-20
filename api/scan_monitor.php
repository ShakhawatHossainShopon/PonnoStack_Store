<?php
declare(strict_types=1);

/**
 * Scan History, Change Events & Supplier Breakdown API (Raw PHP + MySQL).
 */

header('Content-Type: application/json; charset=utf-8');
require_once dirname(__DIR__) . '/config/db.php';

$pdo = LocalDb::connect();
$eventType = trim((string)($_GET['event_type'] ?? 'all'));
$runId = isset($_GET['run_id']) ? (int)$_GET['run_id'] : 0;

$runs = $pdo->query('SELECT * FROM scan_runs ORDER BY id DESC LIMIT 20')->fetchAll();
$latestRun = $runs[0] ?? null;
$selectedRunId = $runId > 0 ? $runId : ($latestRun ? (int)$latestRun['id'] : 0);

$events = [];
if ($selectedRunId > 0) {
    $sql = 'SELECT * FROM scan_events WHERE scan_run_id = :rid';
    $params = [':rid' => $selectedRunId];
    if ($eventType !== '' && $eventType !== 'all') {
        $sql .= ' AND event_type = :et';
        $params[':et'] = $eventType;
    }
    $sql .= ' ORDER BY id DESC LIMIT 250';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $events = $stmt->fetchAll();
}

$supplierBreakdown = $pdo->query("
    SELECT winner_supplier_id, winner_supplier_name,
           COUNT(*) AS total,
           SUM(CASE WHEN in_stock = 1 AND retail_price > 0 THEN 1 ELSE 0 END) AS live_count,
           SUM(CASE WHEN retail_price <= 0 THEN 1 ELSE 0 END) AS zero_price_count,
           SUM(CASE WHEN in_stock = 0 THEN 1 ELSE 0 END) AS oos_count,
           ROUND(AVG(CASE WHEN retail_price > 0 THEN retail_price - wholesale_price ELSE NULL END), 0) AS avg_profit
    FROM products
    GROUP BY winner_supplier_id, winner_supplier_name
    ORDER BY total DESC
")->fetchAll();

$catalogTotals = $pdo->query("
    SELECT COUNT(*) AS total_products,
           SUM(CASE WHEN in_stock = 1 AND retail_price > 0 THEN 1 ELSE 0 END) AS live_products,
           SUM(CASE WHEN retail_price <= 0 THEN 1 ELSE 0 END) AS hidden_zero_price,
           SUM(CASE WHEN in_stock = 0 THEN 1 ELSE 0 END) AS out_of_stock,
           (SELECT COUNT(*) FROM unified_categories) AS unified_categories
    FROM products
")->fetch() ?: [];

echo json_encode([
    'ok' => true,
    'selected_run_id' => $selectedRunId,
    'latest_run' => $latestRun,
    'runs' => $runs,
    'events' => $events,
    'supplier_breakdown' => $supplierBreakdown,
    'catalog_totals' => $catalogTotals,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
