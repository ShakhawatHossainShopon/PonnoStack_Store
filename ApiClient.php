<?php
declare(strict_types=1);

/**
 * Inbuilt Local API Client (PHP)
 *
 * Keeps the exact ApiClient public interface used across ponnostack-frontend,
 * while routing 100% of calls directly to LocalStoreEngine (local MySQL ponnostack_store_db)
 * with ZERO dependency on external Mother REST APIs.
 */

require_once __DIR__ . '/LocalStoreEngine.php';

class ApiClient
{
    private static ?array $config = null;
    private static ?array $storeCache = null;

    private static function init(): void
    {
        if (self::$config === null) {
            self::$config = require __DIR__ . '/config.php';
        }
    }

    /**
     * Resolve local base path (e.g. "/ponnostack-frontend") dynamically from SCRIPT_NAME.
     */
    public static function getBasePath(): string
    {
        $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        if ($script !== '') {
            $dir = preg_replace('#/(admin|api)(/.*)?$#i', '', dirname($script));
            return rtrim((string)$dir, '/');
        }
        return '/ponnostack-frontend';
    }

    /**
     * Returns local inbuilt API endpoint URL for browser StoreApi.
     */
    public static function getApiUrl(): string
    {
        return self::getBasePath() . '/api/local.php';
    }

    public static function detectSubdomain(): ?string
    {
        return null;
    }

    public static function getStoreIdentifier(): string
    {
        self::init();
        if (!empty(self::$storeCache['uuid'])) {
            return (string)self::$storeCache['uuid'];
        }
        return 'ponnostack-local-store';
    }

    public static function getStoreUuid(): string
    {
        return self::getStoreIdentifier();
    }

    public static function getPortalUrl(): string
    {
        return self::getBasePath() . '/admin/';
    }

    public static function getBkashNumber(): string
    {
        self::init();
        return trim((string)(self::$config['bkash_number'] ?? ''));
    }

    public static function getMotherRootUrl(): string
    {
        return self::getBasePath();
    }

    public static function assetUrl(?string $relativePath): ?string
    {
        return LocalStoreEngine::localAssetUrl($relativePath);
    }

    public static function request(string $method, string $endpoint, array $data = [], array $customHeaders = []): array
    {
        return LocalStoreEngine::dispatch($method, $endpoint, $data, $customHeaders);
    }

    public static function get(string $endpoint, array $params = []): array
    {
        return self::request('GET', $endpoint, $params);
    }

    public static function post(string $endpoint, array $body = []): array
    {
        return self::request('POST', $endpoint, $body);
    }

    public static function getStore(bool $forceRefresh = false): ?array
    {
        if (self::$storeCache !== null && !$forceRefresh) {
            return self::$storeCache;
        }
        self::$storeCache = LocalStoreEngine::getStoreProfile();
        return self::$storeCache;
    }
}
