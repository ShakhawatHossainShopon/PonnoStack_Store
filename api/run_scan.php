<?php
/**
 * Starts a background scan job in ponnostack_store_agent and reports live status.
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$agentDir = 'C:\\Workspace\\ponnostack_store_agent';
$pythonBin = $agentDir . '\\venv\\Scripts\\python.exe';
$jobScript = $agentDir . '\\run_scan_job.py';
$statusFile = $agentDir . '\\data\\scan_status.json';

function readScanStatus(string $path): array {
    if (!file_exists($path)) {
        return ['running' => false, 'ok' => null, 'scope' => null, 'error' => ''];
    }
    $raw = @file_get_contents($path);
    $parsed = json_decode($raw ?: '{}', true);
    if (!is_array($parsed)) {
        return ['running' => false, 'ok' => null, 'scope' => null, 'error' => ''];
    }
    // Safety guard: if running flag is stale (> 15 mins old), treat as stopped
    if (!empty($parsed['running']) && !empty($parsed['started_at'])) {
        $started = strtotime($parsed['started_at']);
        if ($started !== false && (time() - $started) > 900) {
            $parsed['running'] = false;
            $parsed['ok'] = false;
            $parsed['error'] = 'Previous scan timed out.';
        }
    }
    return $parsed;
}

$action = $_REQUEST['action'] ?? 'status';

if ($action === 'start') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'error' => 'POST required']);
        exit;
    }

    $current = readScanStatus($statusFile);
    if (!empty($current['running'])) {
        echo json_encode(['ok' => true, 'already_running' => true, 'status' => $current]);
        exit;
    }

    $raw = file_get_contents('php://input');
    $payload = json_decode($raw ?: '{}', true) ?: [];
    $supplier = trim($payload['supplier'] ?? $_POST['supplier'] ?? 'all');
    $allowed = ['all', 'dropshipping_bd', 'shopbase_bd', 'dropify_bd'];
    if (!in_array($supplier, $allowed, true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid supplier scope']);
        exit;
    }

    if (!file_exists($pythonBin) || !file_exists($jobScript)) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Agent python or run_scan_job.py not found']);
        exit;
    }

    // Write initial running marker immediately so UI sees running=true right away
    @file_put_contents(
        $statusFile,
        json_encode([
            'running' => true,
            'scope' => $supplier,
            'started_at' => gmdate('c'),
            'finished_at' => null,
            'ok' => null,
            'error' => '',
        ], JSON_PRETTY_PRINT)
    );

    // Launch non-blocking background process on Windows
    $cmd = sprintf(
        'start "" /B /D "%s" "%s" "%s" %s > nul 2>&1',
        $agentDir,
        $pythonBin,
        $jobScript,
        escapeshellarg($supplier)
    );
    pclose(popen($cmd, 'r'));

    echo json_encode([
        'ok' => true,
        'started' => true,
        'scope' => $supplier,
    ]);
    exit;
}

// Default: GET action=status
$status = readScanStatus($statusFile);
$latestRun = $pdo->query('SELECT * FROM scan_runs ORDER BY id DESC LIMIT 1')->fetch() ?: null;

echo json_encode([
    'ok' => true,
    'status' => $status,
    'latest_run' => $latestRun,
]);
