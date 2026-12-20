<?php
/**
 * Live test endpoint: scrapes 5 products from DropifyBD for localhost testing.
 */
header('Content-Type: application/json; charset=utf-8');

$categoryUrl = trim($_GET['category_url'] ?? 'https://dropifybd.com/product-category/earbuds-headphones');
$offset = max(0, (int)($_GET['offset'] ?? 0));
$limit = 5;

if (!preg_match('#^https://dropifybd\.com/#i', $categoryUrl)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid DropifyBD category URL']);
    exit;
}

function fetchHtml(string $url): string {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
        ]);
        $res = curl_exec($ch);
        curl_close($ch);
        if (is_string($res) && $res !== '') {
            return $res;
        }
    }
    $ctx = stream_context_create([
        'http' => ['timeout' => 20, 'header' => "User-Agent: Mozilla/5.0\r\n"],
        'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
    ]);
    return @file_get_contents($url, false, $ctx) ?: '';
}

$catHtml = fetchHtml($categoryUrl);
if ($catHtml === '') {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => 'Failed to fetch DropifyBD category page']);
    exit;
}

preg_match_all('/href=["\']((?:https?:\/\/dropifybd\.com)?\/view-product\/[^"\']+)["\']/i', $catHtml, $matches);
$allUrls = [];
foreach ($matches[1] ?? [] as $u) {
    $full = str_starts_with($u, 'http') ? $u : 'https://dropifybd.com' . $u;
    if (!in_array($full, $allUrls, true)) {
        $allUrls[] = $full;
    }
}

$slice = array_slice($allUrls, $offset, $limit);
$products = [];

foreach ($slice as $pUrl) {
    $body = fetchHtml($pUrl);
    if ($body === '') {
        continue;
    }

    $title = basename($pUrl);
    if (preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $body, $m)) {
        $title = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    $image = '';
    if (preg_match('/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']/i', $body, $m)) {
        $image = $m[1];
    } elseif (preg_match('/<img[^>]+src=["\']([^"\']*product-images[^"\']+)["\']/i', $body, $m)) {
        $image = $m[1];
    }
    if ($image !== '' && !str_starts_with($image, 'http')) {
        $image = 'https://dropifybd.com/' . ltrim($image, '/');
    }

    $stock = 'Check';
    if (preg_match('/out\s*of\s*stock|স্টক\s*শেষ/i', $body)) {
        $stock = 'Out of Stock';
    } elseif (preg_match('/in\s*stock|স্টকে\s*আছে|stock/i', $body)) {
        $stock = 'In Stock';
    }

    $price = 'Login Required';
    if (preg_match('/৳\s*[\d,]+|BDT\s*[\d,]+/u', $body, $m)) {
        $price = $m[0];
    }

    $products[] = [
        'title' => $title,
        'url' => $pUrl,
        'image' => $image,
        'stock' => $stock,
        'price' => $price,
    ];
}

echo json_encode([
    'ok' => true,
    'total_found' => count($allUrls),
    'offset' => $offset,
    'next_offset' => ($offset + $limit < count($allUrls)) ? ($offset + $limit) : 0,
    'products' => $products,
], JSON_UNESCAPED_UNICODE);
