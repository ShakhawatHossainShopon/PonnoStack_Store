<?php
declare(strict_types=1);

/**
 * Receives periodic live Core-VPS + Store Agent telemetry heartbeat from the laptop agent.
 * Eliminates the need for inbound ports or tunnels on shared hosting.
 */

header('Content-Type: application/json; charset=utf-8');
require_once dirname(__DIR__) . '/config/db.php';

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

try {
    $pdo = LocalDb::connect();
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS vps_heartbeat (
            id INT PRIMARY KEY DEFAULT 1,
            core_data_json LONGTEXT NULL,
            agent_data_json LONGTEXT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $raw = file_get_contents('php://input');
    $body = json_decode($raw ?: '{}', true);
    if (!is_array($body)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
        exit;
    }

    $coreJson = isset($body['core_data']) ? json_encode($body['core_data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    $agentJson = isset($body['agent_data']) ? json_encode($body['agent_data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;

    $stmt = $pdo->prepare("
        INSERT INTO vps_heartbeat (id, core_data_json, agent_data_json, updated_at)
        VALUES (1, :core, :agent, NOW())
        ON DUPLICATE KEY UPDATE
            core_data_json = VALUES(core_data_json),
            agent_data_json = VALUES(agent_data_json),
            updated_at = NOW()
    ");
    $stmt->execute([
        ':core' => $coreJson,
        ':agent' => $agentJson,
    ]);

    // Ensure command queue table exists & return any pending remote commands (e.g. START_SCAN / STOP_SCAN)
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
    // When a START_SCAN command finishes (or cancels), clear stale SENT rows so UI doesn't stay stuck at 6%
    $scanStage = strtoupper((string)($body['agent_data']['scan']['stage'] ?? ''));
    $scanRunning = !empty($body['agent_data']['scan']['running']);
    if ($scanRunning || in_array($scanStage, ['COMPLETED', 'FAILED', 'CANCELLED'], true)) {
        $pdo->exec("UPDATE vps_commands SET status = 'DONE' WHERE status = 'SENT' AND command = 'START_SCAN'");
    }

    $pending = $pdo->query("
        SELECT id, command, payload_json
        FROM vps_commands
        WHERE status = 'PENDING'
        ORDER BY id ASC
        LIMIT 5
    ")->fetchAll();
    if ($pending) {
        $ids = array_map(static fn($r) => (int)$r['id'], $pending);
        $in = implode(',', $ids);
        $pdo->exec("UPDATE vps_commands SET status = 'SENT', executed_at = NOW() WHERE id IN ({$in})");
    }

    echo json_encode([
        'ok' => true,
        'timestamp' => gmdate('c'),
        'pending_commands' => $pending,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
