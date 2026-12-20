<?php
/**
 * Handles customer order creation (checkout) and admin order status updates.
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload']);
    exit;
}

$action = $payload['action'] ?? 'create';

if ($action === 'update_status') {
    $orderId = (int)($payload['order_id'] ?? 0);
    $status = trim($payload['status'] ?? '');
    $allowed = ['Pending', 'Confirmed', 'Processing', 'Shipped', 'Delivered', 'Cancelled'];
    if ($orderId <= 0 || !in_array($status, $allowed, true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid order_id or status']);
        exit;
    }
    $stmt = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?');
    $stmt->execute([$status, $orderId]);
    echo json_encode(['ok' => true, 'order_id' => $orderId, 'status' => $status]);
    exit;
}

// Create new COD order
$customerName = trim($payload['customer_name'] ?? '');
$customerPhone = trim($payload['customer_phone'] ?? '');
$customerAddress = trim($payload['customer_address'] ?? '');
$deliveryArea = ($payload['delivery_area'] ?? 'inside_dhaka') === 'outside_dhaka' ? 'outside_dhaka' : 'inside_dhaka';
$notes = trim($payload['notes'] ?? '');
$items = is_array($payload['items'] ?? null) ? $payload['items'] : [];

if ($customerName === '' || $customerPhone === '' || $customerAddress === '' || !$items) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Customer name, phone, address, and at least 1 cart item are required']);
    exit;
}

$deliveryCharge = $deliveryArea === 'outside_dhaka' ? 130.0 : 70.0;

try {
    $pdo->beginTransaction();

    $subtotal = 0.0;
    $totalWholesale = 0.0;
    $verifiedItems = [];

    $prodStmt = $pdo->prepare(
        'SELECT unified_id, name, winner_supplier_name, winner_product_url, winner_sku,
                wholesale_price, retail_price, in_stock
         FROM products WHERE unified_id = ?'
    );

    foreach ($items as $it) {
        $uid = trim($it['unified_id'] ?? '');
        $qty = max(1, min(20, (int)($it['qty'] ?? 1)));
        $variantLabel = mb_substr(trim($it['variant_label'] ?? ''), 0, 120);

        $prodStmt->execute([$uid]);
        $prod = $prodStmt->fetch();
        if (!$prod || !(int)$prod['in_stock'] || (float)$prod['retail_price'] <= 0) {
            $pdo->rollBack();
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => "Product unavailable or invalid price: {$uid}"]);
            exit;
        }

        $retail = (float)$prod['retail_price'];
        $wholesale = (float)$prod['wholesale_price'];
        $lineTotal = $retail * $qty;

        $subtotal += $lineTotal;
        $totalWholesale += ($wholesale * $qty);

        $verifiedItems[] = [
            'unified_id' => $prod['unified_id'],
            'product_name' => $prod['name'],
            'variant_label' => $variantLabel,
            'supplier_name' => $prod['winner_supplier_name'],
            'supplier_url' => $prod['winner_product_url'],
            'sku' => $prod['winner_sku'],
            'qty' => $qty,
            'wholesale_price' => $wholesale,
            'retail_price' => $retail,
            'line_total' => $lineTotal,
        ];
    }

    $totalAmount = $subtotal + $deliveryCharge;
    $estimatedProfit = max(0.0, $subtotal - $totalWholesale);
    $orderCode = 'PS-ORD-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));

    $orderStmt = $pdo->prepare(
        'INSERT INTO orders (
            order_code, customer_name, customer_phone, customer_address,
            delivery_area, delivery_charge, subtotal, total_amount,
            total_wholesale, estimated_profit, payment_method, status, notes
        ) VALUES (
            :order_code, :customer_name, :customer_phone, :customer_address,
            :delivery_area, :delivery_charge, :subtotal, :total_amount,
            :total_wholesale, :estimated_profit, "COD", "Pending", :notes
        )'
    );
    $orderStmt->execute([
        ':order_code' => $orderCode,
        ':customer_name' => $customerName,
        ':customer_phone' => $customerPhone,
        ':customer_address' => $customerAddress,
        ':delivery_area' => $deliveryArea,
        ':delivery_charge' => $deliveryCharge,
        ':subtotal' => $subtotal,
        ':total_amount' => $totalAmount,
        ':total_wholesale' => $totalWholesale,
        ':estimated_profit' => $estimatedProfit,
        ':notes' => $notes,
    ]);

    $orderId = (int)$pdo->lastInsertId();

    $itemStmt = $pdo->prepare(
        'INSERT INTO order_items (
            order_id, unified_id, product_name, variant_label, supplier_name,
            supplier_url, sku, qty, wholesale_price, retail_price, line_total
        ) VALUES (
            :order_id, :unified_id, :product_name, :variant_label, :supplier_name,
            :supplier_url, :sku, :qty, :wholesale_price, :retail_price, :line_total
        )'
    );

    foreach ($verifiedItems as $vi) {
        $itemStmt->execute([
            ':order_id' => $orderId,
            ':unified_id' => $vi['unified_id'],
            ':product_name' => $vi['product_name'],
            ':variant_label' => $vi['variant_label'],
            ':supplier_name' => $vi['supplier_name'],
            ':supplier_url' => $vi['supplier_url'],
            ':sku' => $vi['sku'],
            ':qty' => $vi['qty'],
            ':wholesale_price' => $vi['wholesale_price'],
            ':retail_price' => $vi['retail_price'],
            ':line_total' => $vi['line_total'],
        ]);
    }

    $pdo->commit();
    echo json_encode([
        'ok' => true,
        'order_id' => $orderId,
        'order_code' => $orderCode,
        'subtotal' => $subtotal,
        'delivery_charge' => $deliveryCharge,
        'total_amount' => $totalAmount,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
