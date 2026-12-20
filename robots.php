<?php
/**
 * Dynamic Robots.txt Generator for Zellomarket
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
    || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
$protocol = $isHttps ? 'https://' : 'http://';
$host = $_SERVER['HTTP_HOST'] ?? 'zellomarket.ponnostack.shop';
$baseDir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$baseUrl = $protocol . $host . $baseDir;

echo "User-agent: *\n";
echo "Allow: /\n";
echo "Disallow: /admin/\n";
echo "Disallow: /api/\n";
echo "Disallow: /config/\n";
echo "Disallow: /checkout\n";
echo "Disallow: /search\n";
echo "\n";
echo "Sitemap: {$baseUrl}/sitemap.xml\n";
