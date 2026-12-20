<?php
declare(strict_types=1);

/**
 * Core-VPS & Store Agent HTTP configuration for PonnoStack Store Client.
 * Uses environment overrides with localhost defaults (zero hardcoded PC filesystem paths).
 */

require_once dirname(__DIR__) . '/Env.php';
if (file_exists(dirname(__DIR__) . '/.env')) {
    Env::load(dirname(__DIR__) . '/.env');
}
if (file_exists(dirname(__DIR__) . '/.env.local')) {
    Env::load(dirname(__DIR__) . '/.env.local');
}

if (!defined('AGENT_BASE_URL')) {
    define('AGENT_BASE_URL', rtrim((string)Env::get('AGENT_BASE_URL', 'http://127.0.0.1:5070'), '/'));
}
if (!defined('CORE_VPS_BASE_URL')) {
    define('CORE_VPS_BASE_URL', rtrim((string)Env::get('CORE_VPS_BASE_URL', 'http://127.0.0.1:5050'), '/'));
}

/**
 * Lightweight JSON HTTP client (cURL with stream context fallback).
 *
 * @return array{ok:bool, status:int, data:array<string,mixed>|null, error:string}
 */
function psHttpJson(string $method, string $url, ?array $payload = null, int $timeoutSec = 8): array
{
    $method = strtoupper($method);
    $body = $payload !== null ? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $headers = ['Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $timeoutSec,
            CURLOPT_CONNECTTIMEOUT => min(4, $timeoutSec),
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'status' => 0, 'data' => null, 'error' => $err ?: 'Connection failed'];
        }
        $decoded = json_decode((string)$raw, true);
        return [
            'ok' => $status >= 200 && $status < 300,
            'status' => $status,
            'data' => is_array($decoded) ? $decoded : null,
            'error' => ($status >= 200 && $status < 300) ? '' : ("HTTP {$status}: " . substr((string)$raw, 0, 200)),
        ];
    }

    $opts = [
        'http' => [
            'method' => $method,
            'timeout' => $timeoutSec,
            'ignore_errors' => true,
            'header' => "Accept: application/json\r\n" . ($body !== null ? "Content-Type: application/json\r\n" : ''),
            'content' => $body ?? '',
        ],
    ];
    $ctx = stream_context_create($opts);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'Unable to reach endpoint'];
    }
    $status = 200;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
        $status = (int)$m[1];
    }
    $decoded = json_decode($raw, true);
    return [
        'ok' => $status >= 200 && $status < 300,
        'status' => $status,
        'data' => is_array($decoded) ? $decoded : null,
        'error' => ($status >= 200 && $status < 300) ? '' : ("HTTP {$status}"),
    ];
}
