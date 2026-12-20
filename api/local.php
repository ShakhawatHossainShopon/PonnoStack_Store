<?php
declare(strict_types=1);

/**
 * Local JSON API Entrypoint for StoreApi (assets/js/api.js).
 * Routes all browser fetch requests directly into LocalStoreEngine (MySQL ponnostack_store_db).
 */

header('Content-Type: application/json; charset=utf-8');
require_once dirname(__DIR__) . '/LocalStoreEngine.php';

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$endpoint = trim((string)($_GET['endpoint'] ?? ''), '/');

if ($endpoint === '') {
    // Also support PATH_INFO fallback
    $pathInfo = trim((string)($_SERVER['PATH_INFO'] ?? ''), '/');
    $endpoint = $pathInfo;
}

$data = [];
if ($method === 'GET') {
    $data = $_GET;
    unset($data['endpoint']);
} else {
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw ?: '{}', true);
    if (is_array($decoded)) {
        $data = $decoded;
    } elseif (!empty($_POST)) {
        $data = $_POST;
    }
}

$res = LocalStoreEngine::dispatch($method, $endpoint, $data);
$httpCode = (int)($res['status'] ?? (!empty($res['success']) ? 200 : 400));
if ($httpCode < 200 || $httpCode > 599) {
    $httpCode = 200;
}
http_response_code($httpCode);
echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
