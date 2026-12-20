<?php
declare(strict_types=1);

/**
 * Core-VPS & PonnoStack Store Agent Live Telemetry + Service Control API (Raw PHP).
 * GET  -> Combined Core-VPS + Store Agent status (CPU, RAM, Disk, Battery, Uptime, Suppliers, Scheduler, Last Scan)
 * POST -> Manual Start / Restart / Stop of ponnostack_store_agent via Core-VPS API
 */

header('Content-Type: application/json; charset=utf-8');
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/agent.php';

$pdo = LocalDb::connect();
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $body = json_decode($raw ?: '{}', true);
    if (!is_array($body)) {
        $body = [];
    }
    $action = strtolower(trim((string)($body['action'] ?? '')));
    if (!in_array($action, ['start', 'restart', 'stop'], true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid action. Allowed: start, restart, stop']);
        exit;
    }

    $serviceId = trim((string)($body['service_id'] ?? 'ponnostack_store_agent'));
    if ($serviceId !== 'ponnostack_store_agent') {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Only ponnostack_store_agent can be controlled from Store Admin']);
        exit;
    }

    $res = psHttpJson('POST', CORE_VPS_BASE_URL . "/api/core/services/{$serviceId}/{$action}", [], 25);
    if (!$res['ok'] || !is_array($res['data'])) {
        http_response_code(502);
        echo json_encode([
            'ok' => false,
            'error' => 'Core-VPS unreachable (' . CORE_VPS_BASE_URL . '): ' . ($res['error'] ?: 'Unknown error'),
        ]);
        exit;
    }

    echo json_encode([
        'ok' => !empty($res['data']['success']),
        'message' => (string)($res['data']['message'] ?? "Action {$action} executed"),
        'service' => $res['data']['data'] ?? null,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$coreRes = psHttpJson('GET', CORE_VPS_BASE_URL . '/api/core/snapshot', null, 3);
$agentRes = psHttpJson('GET', AGENT_BASE_URL . '/status', null, 3);

$coreData = ($coreRes['ok'] && is_array($coreRes['data']['data'] ?? null)) ? $coreRes['data']['data'] : null;
$agentData = ($agentRes['ok'] && is_array($agentRes['data'] ?? null)) ? $agentRes['data'] : null;
$telemetrySource = ($coreData !== null || $agentData !== null) ? 'direct' : 'heartbeat';
$heartbeatAgeSec = null;

// Fallback to latest pushed heartbeat from MySQL when running on shared hosting (no direct access to 127.0.0.1)
if ($coreData === null || $agentData === null) {
    try {
        $hbRow = $pdo->query("
            SELECT core_data_json, agent_data_json, TIMESTAMPDIFF(SECOND, updated_at, NOW()) AS age_sec
            FROM vps_heartbeat WHERE id = 1 LIMIT 1
        ")->fetch();
        if (is_array($hbRow)) {
            $heartbeatAgeSec = (int)($hbRow['age_sec'] ?? 99999);
            if ($heartbeatAgeSec <= 120) {
                if ($coreData === null && !empty($hbRow['core_data_json'])) {
                    $dec = json_decode((string)$hbRow['core_data_json'], true);
                    if (is_array($dec)) $coreData = $dec;
                }
                if ($agentData === null && !empty($hbRow['agent_data_json'])) {
                    $dec = json_decode((string)$hbRow['agent_data_json'], true);
                    if (is_array($dec)) $agentData = $dec;
                }
            }
        }
    } catch (\Throwable $e) {
        // Table not created yet — keep offline cleanly
    }
}

$latestMysqlRun = $pdo->query('SELECT * FROM scan_runs ORDER BY id DESC LIMIT 1')->fetch() ?: null;

$storeSvc = null;
$allServices = [];
if (is_array($coreData['services']['services'] ?? null)) {
    foreach ($coreData['services']['services'] as $svc) {
        $compact = [
            'service_id' => $svc['service_id'] ?? '',
            'display_name' => $svc['display_name'] ?? '',
            'local_port' => $svc['local_port'] ?? null,
            'runtime_status' => $svc['runtime_status'] ?? 'UNKNOWN',
            'health_ok' => $svc['health_ok'] ?? null,
            'version' => $svc['version'] ?? null,
            'ram_mb' => $svc['ram_mb'] ?? null,
            'uptime_seconds' => $svc['uptime_seconds'] ?? 0,
            'pid' => $svc['pid'] ?? null,
        ];
        $allServices[] = $compact;
        if (($svc['service_id'] ?? '') === 'ponnostack_store_agent') {
            $storeSvc = $compact;
        }
    }
}

echo json_encode([
    'ok' => true,
    'timestamp' => gmdate('c'),
    'telemetry_source' => $telemetrySource,
    'heartbeat_age_sec' => $heartbeatAgeSec,
    'endpoints' => [
        'agent_base_url' => AGENT_BASE_URL,
        'core_vps_base_url' => CORE_VPS_BASE_URL,
    ],
    'core_vps' => [
        'online' => $coreData !== null,
        'version' => $coreData['version'] ?? null,
        'lan_ip' => $coreData['lan_ip'] ?? null,
        'vps_status' => $coreData['vps_status'] ?? 'OFFLINE',
        'state_code' => $coreData['state_code'] ?? 'OFFLINE',
        'vps_mode' => $coreData['vps_mode'] ?? null,
        'lid_state' => $coreData['lid_state'] ?? null,
        'power' => $coreData['power'] ?? ($agentData['vps']['power'] ?? []),
        'system_health' => $coreData['system_health'] ?? ($agentData['vps']['system_health'] ?? []),
        'services_total' => (int)($coreData['services']['total_count'] ?? count($allServices)),
        'services_running' => (int)($coreData['services']['running_count'] ?? 0),
        'services' => $allServices,
        'store_agent_service' => $storeSvc,
        'error' => $coreData === null ? $coreRes['error'] : '',
    ],
    'agent' => [
        'online' => $agentData !== null,
        'info' => $agentData['agent'] ?? null,
        'suppliers' => $agentData['suppliers'] ?? [],
        'scheduler' => $agentData['scheduler'] ?? null,
        'scan' => $agentData['scan'] ?? null,
        'catalog_totals' => $agentData['catalog_totals'] ?? null,
        'error' => $agentData === null ? $agentRes['error'] : '',
    ],
    'latest_mysql_scan' => $latestMysqlRun,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
