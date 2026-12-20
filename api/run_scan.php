<?php
declare(strict_types=1);

/**
 * Triggers & monitors live supplier scans via Core-VPS ponnostack_store_agent HTTP API.
 * Zero hardcoded local PC paths — uses AGENT_BASE_URL from config/agent.php.
 */

header('Content-Type: application/json; charset=utf-8');
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/agent.php';

$pdo = LocalDb::connect();
$action = (string)($_REQUEST['action'] ?? 'status');

if ($action === 'stop') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'error' => 'POST required']);
        exit;
    }
    $res = psHttpJson('POST', AGENT_BASE_URL . '/scan/stop', [], 10);
    if (!$res['ok'] || !is_array($res['data'])) {
        http_response_code(502);
        echo json_encode(['ok' => false, 'error' => 'Store Agent unreachable: ' . ($res['error'] ?: 'Unknown')]);
        exit;
    }
    echo json_encode($res['data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'start') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'error' => 'POST required']);
        exit;
    }

    $raw = file_get_contents('php://input');
    $payload = json_decode($raw ?: '{}', true);
    if (!is_array($payload)) {
        $payload = [];
    }
    $supplier = trim((string)($payload['supplier'] ?? $_POST['supplier'] ?? 'all'));
    $allowed = ['all', 'dropshipping_bd', 'shopbase_bd', 'dropify_bd'];
    if (!in_array($supplier, $allowed, true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid supplier scope']);
        exit;
    }

    $res = psHttpJson('POST', AGENT_BASE_URL . '/scan/start', ['supplier' => $supplier], 10);
    if (!$res['ok'] || !is_array($res['data'])) {
        http_response_code(502);
        echo json_encode([
            'ok' => false,
            'error' => 'Store Agent unreachable (' . AGENT_BASE_URL . '): ' . ($res['error'] ?: 'Check Core-VPS service'),
        ]);
        exit;
    }

    echo json_encode($res['data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$agentRes = psHttpJson('GET', AGENT_BASE_URL . '/scan/status', null, 5);
$latestRun = $pdo->query('SELECT * FROM scan_runs ORDER BY id DESC LIMIT 1')->fetch() ?: null;

if (!$agentRes['ok'] || !is_array($agentRes['data'])) {
    echo json_encode([
        'ok' => true,
        'agent_online' => false,
        'status' => [
            'running' => false,
            'ok' => false,
            'scope' => null,
            'error' => 'Store Agent offline (' . AGENT_BASE_URL . ')',
        ],
        'latest_run' => $latestRun,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

echo json_encode([
    'ok' => true,
    'agent_online' => true,
    'status' => $agentRes['data']['status'] ?? ['running' => false, 'ok' => null, 'error' => ''],
    'latest_run' => $latestRun,
    'agent_latest_run' => $agentRes['data']['latest_run'] ?? null,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
