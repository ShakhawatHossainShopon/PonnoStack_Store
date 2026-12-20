<?php
declare(strict_types=1);

/**
 * Local JSON API Entrypoint for StoreApi (assets/js/api.js).
 * Routes all browser fetch requests directly into LocalStoreEngine (MySQL ponnostack_store_db).
 */

header('Content-Type: application/json; charset=utf-8');

try {
    require_once dirname(__DIR__) . '/LocalStoreEngine.php';

    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $endpoint = trim((string)($_GET['endpoint'] ?? ''), '/');

    if ($endpoint === '') {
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
    http_response_code((int)($res['status'] ?? 200));
    echo json_encode($res['body'] ?? $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'php_version' => PHP_VERSION,
        'file' => basename($e->getFile()) . ':' . $e->getLine(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
