<?php
require_once __DIR__ . '/config/db.php';

$tab = $_GET['tab'] ?? 'orders';
if (!in_array($tab, ['orders', 'products', 'categories'], true)) {
    $tab = 'orders';
}

// KPI Stats
$kpiProducts = $pdo->query(
    'SELECT
        COUNT(*) AS total_products,
        SUM(in_stock = 1 AND wholesale_price > 0 AND retail_price > 0) AS live_storefront,
        SUM(retail_price = 0) AS hidden_zero,
        SUM(in_stock = 0) AS out_of_stock,
        SUM(supplier_count > 1) AS multi_supplier
     FROM products'
)->fetch();

$kpiOrders = $pdo->query(
    'SELECT
        COUNT(*) AS total_orders,
        SUM(status = "Pending") AS pending_orders,
        COALESCE(SUM(total_amount), 0) AS total_revenue,
        COALESCE(SUM(estimated_profit), 0) AS total_profit
     FROM orders'
)->fetch();

$unifiedCats = $pdo->query(
    'SELECT * FROM unified_categories ORDER BY products_count DESC, name ASC'
)->fetchAll();

// Tab 1: Orders + Items
$orders = [];
$orderItemsMap = [];
if ($tab === 'orders') {
    $orders = $pdo->query('SELECT * FROM orders ORDER BY id DESC LIMIT 100')->fetchAll();
    if ($orders) {
        $ids = implode(',', array_map(fn($o) => (int)$o['id'], $orders));
        $items = $pdo->query("SELECT * FROM order_items WHERE order_id IN ({$ids}) ORDER BY id ASC")->fetchAll();
        foreach ($items as $it) {
            $orderItemsMap[$it['order_id']][] = $it;
        }
    }
}

// Tab 2: Products Inspector
$filter = $_GET['filter'] ?? 'live';
$search = trim($_GET['q'] ?? '');
$catFilter = trim($_GET['cat'] ?? '');
$adminProducts = [];
if ($tab === 'products') {
    $where = 'WHERE 1=1';
    $params = [];
    if ($filter === 'live') {
        $where .= ' AND in_stock = 1 AND wholesale_price > 0 AND retail_price > 0';
    } elseif ($filter === 'hidden_zero') {
        $where .= ' AND retail_price = 0';
    } elseif ($filter === 'oos') {
        $where .= ' AND in_stock = 0';
    } elseif ($filter === 'multi') {
        $where .= ' AND supplier_count > 1';
    }
    if ($catFilter !== '') {
        $where .= ' AND category_slug = ?';
        $params[] = $catFilter;
    }
    if ($search !== '') {
        $where .= ' AND (name LIKE ? OR winner_supplier_name LIKE ? OR winner_sku LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like);
    }
    $stmt = $pdo->prepare("SELECT * FROM products {$where} ORDER BY supplier_count DESC, retail_price DESC LIMIT 100");
    $stmt->execute($params);
    $adminProducts = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard — PonnoStack Store</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen">

    <header class="bg-slate-900 text-white">
        <div class="max-w-7xl mx-auto px-4 py-3.5 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-lg bg-indigo-500 text-white font-bold flex items-center justify-center text-sm">PS</span>
                <div>
                    <div class="font-bold leading-none">PonnoStack Admin Dashboard</div>
                    <div class="text-[11px] text-slate-400">Orders, Cleansed Products &amp; Merged Categories</div>
                </div>
            </div>
            <div class="flex items-center gap-2 text-xs font-semibold">
                <a href="admin.php?tab=orders" class="px-3 py-1.5 rounded-lg <?= $tab === 'orders' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800' ?>">
                    Orders (<?= (int)$kpiOrders['total_orders'] ?>)
                </a>
                <a href="admin.php?tab=products" class="px-3 py-1.5 rounded-lg <?= $tab === 'products' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800' ?>">
                    Products (<?= (int)$kpiProducts['total_products'] ?>)
                </a>
                <a href="admin.php?tab=categories" class="px-3 py-1.5 rounded-lg <?= $tab === 'categories' ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-800' ?>">
                    Categories (<?= count($unifiedCats) ?>)
                </a>
                <a href="scan.php" class="px-3 py-1.5 rounded-lg bg-emerald-600/90 hover:bg-emerald-600 text-white">
                    Run Scan
                </a>
                <a href="index.php" class="px-3 py-1.5 rounded-lg bg-white text-slate-900 hover:bg-slate-100 ml-2">
                    View Storefront &rarr;
                </a>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 py-6 space-y-6">
        <!-- KPI Cards -->
        <section class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
                <div class="text-xs text-slate-500">Total Orders</div>
                <div class="text-2xl font-bold mt-1"><?= (int)$kpiOrders['total_orders'] ?></div>
                <div class="text-[11px] text-amber-600 font-semibold">Pending: <?= (int)$kpiOrders['pending_orders'] ?></div>
            </div>
            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
                <div class="text-xs text-slate-500">Est. Profit</div>
                <div class="text-2xl font-bold text-emerald-700 mt-1">৳<?= number_format((float)$kpiOrders['total_profit'], 0) ?></div>
                <div class="text-[11px] text-slate-400">Rev: ৳<?= number_format((float)$kpiOrders['total_revenue'], 0) ?></div>
            </div>
            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
                <div class="text-xs text-slate-500">Live on Store</div>
                <div class="text-2xl font-bold text-indigo-700 mt-1"><?= number_format((int)$kpiProducts['live_storefront']) ?></div>
                <div class="text-[11px] text-emerald-600">In Stock &amp; Priced</div>
            </div>
            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
                <div class="text-xs text-slate-500">Hidden (৳0 Price)</div>
                <div class="text-2xl font-bold text-amber-600 mt-1"><?= number_format((int)$kpiProducts['hidden_zero']) ?></div>
                <div class="text-[11px] text-slate-400">DropifyBD locked</div>
            </div>
            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
                <div class="text-xs text-slate-500">Out of Stock</div>
                <div class="text-2xl font-bold text-rose-600 mt-1"><?= number_format((int)$kpiProducts['out_of_stock']) ?></div>
                <div class="text-[11px] text-slate-400">Auto-hidden</div>
            </div>
            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
                <div class="text-xs text-slate-500">Multi-Supplier</div>
                <div class="text-2xl font-bold mt-1"><?= number_format((int)$kpiProducts['multi_supplier']) ?></div>
                <div class="text-[11px] text-slate-400">Best cost winner</div>
            </div>
        </section>

        <?php if ($tab === 'orders'): ?>
            <!-- TAB 1: ORDERS -->
            <section class="space-y-4">
                <div class="flex items-center justify-between">
                    <h1 class="text-lg font-bold">Order Management</h1>
                    <span class="text-xs text-slate-500">Click supplier links to place dropshipper fulfillment orders</span>
                </div>

                <?php if (!$orders): ?>
                    <div class="bg-white border border-slate-200 rounded-xl p-10 text-center text-sm text-slate-500">
                        No orders yet. Place a test COD order from <a href="index.php" class="text-indigo-600 font-semibold underline">the storefront</a>!
                    </div>
                <?php else: ?>
                    <?php foreach ($orders as $o):
                        $oItems = $orderItemsMap[$o['id']] ?? [];
                    ?>
                    <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="font-mono font-bold text-indigo-700"><?= htmlspecialchars($o['order_code']) ?></span>
                                    <span class="text-xs text-slate-400"><?= htmlspecialchars($o['created_at']) ?></span>
                                </div>
                                <div class="text-sm font-semibold text-slate-900 mt-0.5">
                                    <?= htmlspecialchars($o['customer_name']) ?> · <span class="text-slate-600"><?= htmlspecialchars($o['customer_phone']) ?></span>
                                </div>
                                <div class="text-xs text-slate-500"><?= htmlspecialchars($o['customer_address']) ?> (<?= htmlspecialchars($o['delivery_area']) ?>)</div>
                                <?php if (!empty($o['notes'])): ?>
                                    <div class="text-xs text-amber-700 mt-1">Note: <?= htmlspecialchars($o['notes']) ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="flex flex-wrap items-center gap-3">
                                <div class="text-right text-xs">
                                    <div>Total: <strong class="text-sm text-slate-900">৳<?= number_format((float)$o['total_amount'], 0) ?></strong></div>
                                    <div class="text-emerald-700 font-semibold">Est. Profit: ৳<?= number_format((float)$o['estimated_profit'], 0) ?></div>
                                </div>
                                <select onchange="updateOrderStatus(<?= (int)$o['id'] ?>, this.value)"
                                        class="border border-slate-300 rounded-lg px-3 py-1.5 text-xs font-semibold bg-slate-50">
                                    <?php foreach (['Pending', 'Confirmed', 'Processing', 'Shipped', 'Delivered', 'Cancelled'] as $st): ?>
                                        <option value="<?= $st ?>" <?= $o['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-xs text-left">
                                <thead class="text-slate-500 uppercase bg-slate-50">
                                    <tr>
                                        <th class="px-3 py-2">Product</th>
                                        <th class="px-3 py-2">Qty</th>
                                        <th class="px-3 py-2">Wholesale</th>
                                        <th class="px-3 py-2">Retail</th>
                                        <th class="px-3 py-2">Winner Supplier &amp; Fulfillment Link</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php foreach ($oItems as $it): ?>
                                    <tr>
                                        <td class="px-3 py-2 font-medium">
                                            <?= htmlspecialchars($it['product_name']) ?>
                                            <?php if (!empty($it['variant_label'])): ?>
                                                <span class="text-slate-400">(<?= htmlspecialchars($it['variant_label']) ?>)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2 font-bold"><?= (int)$it['qty'] ?></td>
                                        <td class="px-3 py-2 text-slate-600">৳<?= number_format((float)$it['wholesale_price'], 0) ?></td>
                                        <td class="px-3 py-2 font-semibold text-indigo-700">৳<?= number_format((float)$it['retail_price'], 0) ?></td>
                                        <td class="px-3 py-2">
                                            <span class="font-semibold"><?= htmlspecialchars($it['supplier_name']) ?></span>
                                            <?php if (!empty($it['supplier_url'])): ?>
                                                · <a href="<?= htmlspecialchars($it['supplier_url']) ?>" target="_blank" class="text-indigo-600 font-semibold hover:underline">Open Supplier Page &rarr;</a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>

        <?php elseif ($tab === 'products'): ?>
            <!-- TAB 2: PRODUCTS -->
            <section class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap gap-1.5 text-xs font-semibold">
                        <a href="admin.php?tab=products&filter=live" class="px-3 py-1.5 rounded-lg <?= $filter === 'live' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700' ?>">Live on Store</a>
                        <a href="admin.php?tab=products&filter=hidden_zero" class="px-3 py-1.5 rounded-lg <?= $filter === 'hidden_zero' ? 'bg-amber-600 text-white' : 'bg-slate-100 text-slate-700' ?>">Hidden ৳0 (DropifyBD)</a>
                        <a href="admin.php?tab=products&filter=oos" class="px-3 py-1.5 rounded-lg <?= $filter === 'oos' ? 'bg-rose-600 text-white' : 'bg-slate-100 text-slate-700' ?>">Out of Stock</a>
                        <a href="admin.php?tab=products&filter=multi" class="px-3 py-1.5 rounded-lg <?= $filter === 'multi' ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-700' ?>">Multi-Supplier</a>
                        <a href="admin.php?tab=products&filter=all" class="px-3 py-1.5 rounded-lg <?= $filter === 'all' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700' ?>">All</a>
                    </div>

                    <form method="GET" class="flex gap-2">
                        <input type="hidden" name="tab" value="products">
                        <input type="hidden" name="filter" value="<?= htmlspecialchars($filter) ?>">
                        <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search product, SKU, supplier..."
                               class="border border-slate-300 rounded-lg px-3 py-1.5 text-xs w-56">
                        <button class="bg-indigo-600 text-white px-3.5 py-1.5 rounded-lg text-xs font-semibold cursor-pointer">Filter</button>
                    </form>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 text-slate-500 uppercase">
                            <tr>
                                <th class="px-3 py-2.5">Product</th>
                                <th class="px-3 py-2.5">Category</th>
                                <th class="px-3 py-2.5">Wholesale</th>
                                <th class="px-3 py-2.5">Retail</th>
                                <th class="px-3 py-2.5">Margin</th>
                                <th class="px-3 py-2.5">Stock</th>
                                <th class="px-3 py-2.5">Winner Supplier</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($adminProducts as $p):
                                $imgs = json_decode($p['images_json'] ?? '[]', true) ?: [];
                                $vars = json_decode($p['variants_json'] ?? '[]', true) ?: [];
                                $margin = (float)$p['retail_price'] - (float)$p['wholesale_price'];
                            ?>
                            <tr class="hover:bg-slate-50">
                                <td class="px-3 py-2.5 flex items-center gap-2.5 max-w-xs">
                                    <?php if (!empty($imgs[0])): ?>
                                        <img src="<?= htmlspecialchars($imgs[0]) ?>" class="w-10 h-10 object-cover rounded border border-slate-200 shrink-0" loading="lazy">
                                    <?php endif; ?>
                                    <div class="min-w-0">
                                        <div class="font-semibold text-slate-900 truncate"><?= htmlspecialchars($p['name']) ?></div>
                                        <div class="text-[11px] text-slate-400"><?= count($vars) ?> variants · <?= (int)$p['supplier_count'] ?> supplier(s)</div>
                                    </div>
                                </td>
                                <td class="px-3 py-2.5"><?= htmlspecialchars($p['category']) ?></td>
                                <td class="px-3 py-2.5 font-medium"><?= (float)$p['wholesale_price'] > 0 ? '৳' . number_format((float)$p['wholesale_price'], 0) : '<span class="text-amber-600">Locked</span>' ?></td>
                                <td class="px-3 py-2.5 font-bold text-indigo-700"><?= (float)$p['retail_price'] > 0 ? '৳' . number_format((float)$p['retail_price'], 0) : '—' ?></td>
                                <td class="px-3 py-2.5 text-emerald-700 font-semibold"><?= $margin > 0 ? '+৳' . number_format($margin, 0) : '—' ?></td>
                                <td class="px-3 py-2.5">
                                    <?php if ((int)$p['in_stock']): ?>
                                        <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-semibold">In Stock</span>
                                    <?php else: ?>
                                        <span class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 font-semibold">Out of Stock</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-3 py-2.5">
                                    <a href="<?= htmlspecialchars($p['winner_product_url']) ?>" target="_blank" class="text-indigo-600 font-semibold hover:underline">
                                        <?= htmlspecialchars($p['winner_supplier_name']) ?> &rarr;
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        <?php else: ?>
            <!-- TAB 3: MERGED CATEGORIES -->
            <section class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <?php foreach ($unifiedCats as $uc):
                    $rawSources = json_decode($uc['raw_categories_json'] ?? '[]', true) ?: [];
                ?>
                <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm space-y-2.5">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="font-bold text-slate-900"><?= htmlspecialchars($uc['name']) ?></h2>
                            <div class="text-[11px] font-mono text-slate-400"><?= htmlspecialchars($uc['slug']) ?></div>
                        </div>
                        <div class="text-right text-xs">
                            <span class="px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700 font-bold"><?= (int)$uc['products_count'] ?> products</span>
                            <div class="text-[11px] text-slate-400 mt-1"><?= count($rawSources) ?> merged raw categories</div>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-1.5 pt-1">
                        <?php foreach ($rawSources as $rs): ?>
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[11px]">
                                <?= htmlspecialchars($rs['raw_name'] ?? '') ?>
                                <span class="text-slate-400">(<?= htmlspecialchars($rs['supplier_name'] ?? '') ?>)</span>
                            </span>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </main>

    <script>
        async function updateOrderStatus(orderId, status) {
            const res = await fetch('api/order.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'update_status', order_id: orderId, status })
            });
            const data = await res.json();
            if (!data.ok) alert(data.error || 'Failed to update status');
        }
    </script>
</body>
</html>
