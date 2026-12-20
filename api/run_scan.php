<?php
declare(strict_types=1);

/**
 * Triggers & monitors live supplier scans via Core-VPS ponnostack_store_agent.
 * Uses direct HTTP on localhost, and seamlessly falls back to MySQL heartbeat + command queue on live hosting.
 */

header('Content-Type: application/json; charset=utf-8');
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/agent.php';

$pdo = LocalDb::connect();
$action = (string)($_REQUEST['action'] ?? 'status');

function _ensureCommandsTable(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS vps_commands (
            id INT AUTO_INCREMENT PRIMARY KEY,
            command VARCHAR(32) NOT NULL,
            payload_json TEXT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'PENDING',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            executed_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function _loadFreshHeartbeatAgent(PDO $pdo): ?array
{
    try {
        $row = $pdo->query("
            SELECT agent_data_json, TIMESTAMPDIFF(SECOND, updated_at, NOW()) AS age_sec
            FROM vps_heartbeat WHERE id = 1 LIMIT 1
        ")->fetch();
        if (is_array($row) && (int)($row['age_sec'] ?? 99999) <= 120 && !empty($row['agent_data_json'])) {
            $dec = json_decode((string)$row['agent_data_json'], true);
            if (is_array($dec)) {
                return $dec;
            }
        }
    } catch (\Throwable $e) {
        // Ignore if table not created yet
    }
    return null;
}

if ($action === 'stop') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'error' => 'POST required']);
        exit;
    }
    $res = psHttpJson('POST', AGENT_BASE_URL . '/scan/stop', [], 4);
    if ($res['ok'] && is_array($res['data'])) {
        echo json_encode($res['data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    // Queue remote stop via heartbeat if agent is online remotely
    if (_loadFreshHeartbeatAgent($pdo) !== null) {
        _ensureCommandsTable($pdo);
        $pdo->exec("INSERT INTO vps_commands (command, payload_json, status) VALUES ('STOP_SCAN', '{}', 'PENDING')");
        echo json_encode([
            'ok' => true,
            'queued' => true,
            'message' => 'স্ক্যান বন্ধের নির্দেশ পাঠানো হয়েছে — ২৫ সেকেন্ডের মধ্যে বন্ধ হবে।',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => 'Store Agent unreachable: ' . ($res['error'] ?: 'Unknown')]);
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

    $res = psHttpJson('POST', AGENT_BASE_URL . '/scan/start', ['supplier' => $supplier], 4);
    if ($res['ok'] && is_array($res['data'])) {
        echo json_encode($res['data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Queue remote scan via heartbeat when running on live hosting
    $hbAgent = _loadFreshHeartbeatAgent($pdo);
    if ($hbAgent !== null) {
        _ensureCommandsTable($pdo);
        $stmt = $pdo->prepare("INSERT INTO vps_commands (command, payload_json, status) VALUES ('START_SCAN', :payload, 'PENDING')");
        $stmt->execute([':payload' => json_encode(['supplier' => $supplier])]);
        echo json_encode([
            'ok' => true,
            'started' => true,
            'queued' => true,
            'scope' => $supplier,
            'status' => [
                'running' => true,
                'scope' => $supplier,
                'progress_pct' => 5,
                'stage' => 'QUEUED',
                'stage_label' => 'ল্যাপটপ এজেন্টে স্ক্যান কমান্ড পাঠানো হয়েছে (সর্বোচ্চ ২৫ সেকেন্ডে শুরু হবে)...',
                'steps' => [],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    http_response_code(502);
    echo json_encode([
        'ok' => false,
        'error' => 'Store Agent unreachable (' . AGENT_BASE_URL . '): ' . ($res['error'] ?: 'Check Core-VPS service'),
    ]);
    exit;
}

$agentRes = psHttpJson('GET', AGENT_BASE_URL . '/scan/status', null, 3);
$latestRun = $pdo->query('SELECT * FROM scan_runs ORDER BY id DESC LIMIT 1')->fetch() ?: null;

if (!$agentRes['ok'] || !is_array($agentRes['data'])) {
    $hbAgent = _loadFreshHeartbeatAgent($pdo);
    if ($hbAgent !== null) {
        $scanState = is_array($hbAgent['scan'] ?? null) ? $hbAgent['scan'] : ['running' => false, 'ok' => true, 'error' => ''];
        // Prevent premature "Completed!" flash while a queued START_SCAN is waiting for the next laptop heartbeat
        if (empty($scanState['running'])) {
            try {
                $queuedCmd = $pdo->query("
                    SELECT id, payload_json, status, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age_sec
                    FROM vps_commands
                    WHERE command = 'START_SCAN'
                      AND (
                        (status = 'PENDING' AND TIMESTAMPDIFF(SECOND, created_at, NOW()) <= 90)
                        OR (status = 'SENT' AND TIMESTAMPDIFF(SECOND, executed_at, NOW()) <= 40)
                      )
                    ORDER BY id DESC LIMIT 1
                ")->fetch();
                if (is_array($queuedCmd)) {
                    $pObj = json_decode((string)($queuedCmd['payload_json'] ?? '{}'), true);
                    $scope = is_array($pObj) ? (string)($pObj['supplier'] ?? 'all') : 'all';
                    $scanState = [
                        'running' => true,
                        'scope' => $scope,
                        'progress_pct' => 6,
                        'stage' => 'QUEUED',
                        'stage_label' => 'ল্যাপটপ এজেন্টে স্ক্যান শুরু হচ্ছে (' . (int)($queuedCmd['age_sec'] ?? 0) . 's)...',
                        'steps' => [],
                    ];
                }
            } catch (\Throwable $e) {
                // Ignore if vps_commands table not created yet
            }
        }
        echo json_encode([
            'ok' => true,
            'agent_online' => true,
            'telemetry_source' => 'heartbeat',
            'status' => $scanState,
            'latest_run' => $latestRun,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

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
    'telemetry_source' => 'direct',
    'status' => $agentRes['data']['status'] ?? ['running' => false, 'ok' => null, 'error' => ''],
    'latest_run' => $latestRun,
    'agent_latest_run' => $agentRes['data']['latest_run'] ?? null,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
