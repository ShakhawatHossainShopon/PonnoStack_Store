<?php
require_once __DIR__ . '/config/db.php';

$category = trim($_GET['category'] ?? '');
$search = trim($_GET['q'] ?? '');

$sql = 'SELECT * FROM products WHERE 1=1';
$params = [];
if ($category !== '') {
    $sql .= ' AND category = ?';
    $params[] = $category;
}
if ($search !== '') {
    $sql .= ' AND (title LIKE ? OR description LIKE ? OR brand LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}
$sql .= ' ORDER BY market_demand_score DESC, supplier_count DESC, selling_price ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

$cats = $pdo->query('SELECT category, COUNT(*) AS cnt FROM products GROUP BY category ORDER BY cnt DESC')->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PonnoStack Store — Phase 1 Ranked Catalog Inspector</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen p-6">
    <div class="max-w-6xl mx-auto space-y-6">
        <div class="bg-white border border-slate-200 rounded-xl p-5 flex flex-wrap items-center justify-between gap-4 shadow-sm">
            <div>
                <h1 class="text-xl font-bold text-slate-900">PonnoStack Store — Phase 1 Ranked Catalog</h1>
                <p class="text-sm text-slate-500">Deduplicated multi-dropshipper products ranked by Bangladesh market demand</p>
            </div>
            <form method="GET" class="flex gap-2">
                <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search products..." class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm">
                <button class="bg-indigo-600 text-white px-4 py-1.5 rounded-lg text-sm font-medium">Search</button>
            </form>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="index.php" class="px-3 py-1.5 rounded-lg text-xs font-semibold <?= $category === '' ? 'bg-indigo-600 text-white' : 'bg-white border border-slate-200 text-slate-700' ?>">All Categories</a>
            <?php foreach ($cats as $c): ?>
                <a href="?category=<?= urlencode($c['category']) ?>" class="px-3 py-1.5 rounded-lg text-xs font-semibold <?= $category === $c['category'] ? 'bg-indigo-600 text-white' : 'bg-white border border-slate-200 text-slate-700' ?>">
                    <?= htmlspecialchars($c['category']) ?> (<?= (int)$c['cnt'] ?>)
                </a>
            <?php endforeach; ?>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php foreach ($products as $p):
                $variants = json_decode($p['variants_json'] ?? '[]', true) ?: [];
                $attrs = json_decode($p['attributes_json'] ?? '{}', true) ?: [];
                $backups = json_decode($p['backup_suppliers_json'] ?? '[]', true) ?: [];
            ?>
            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm flex flex-col justify-between space-y-3">
                <div class="space-y-2">
                    <div class="flex items-center justify-between text-xs">
                        <span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 font-semibold"><?= htmlspecialchars($p['category']) ?></span>
                        <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-bold">Demand: <?= htmlspecialchars($p['market_demand_score']) ?></span>
                    </div>
                    <h2 class="font-semibold text-slate-900 text-sm"><?= htmlspecialchars($p['title']) ?></h2>
                    <div class="text-xs text-slate-500"><?= htmlspecialchars($p['demand_reason']) ?></div>
                    <div class="text-xs text-slate-700 pt-1">
                        <strong>Sell:</strong> ৳<?= number_format((float)$p['selling_price'], 0) ?>
                        <span class="text-slate-400">· Cost: ৳<?= number_format((float)$p['cost_price'], 0) ?></span>
                        <span class="text-slate-400">· Stock: <?= (int)$p['total_stock'] ?></span>
                    </div>
                    <div class="text-xs text-slate-600">
                        <strong>Variants:</strong> <?= count($variants) ?> | <strong>Suppliers:</strong> <?= (int)$p['supplier_count'] ?> (Backups: <?= count($backups) ?>)
                    </div>
                    <?php if ($attrs): ?>
                        <div class="flex flex-wrap gap-1 pt-1">
                            <?php foreach ($attrs as $k => $v): ?>
                                <span class="text-[11px] bg-slate-100 text-slate-700 px-2 py-0.5 rounded"><?= htmlspecialchars($k . ': ' . $v) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="pt-2 border-t border-slate-100 flex items-center justify-between text-xs">
                    <span class="font-medium text-slate-700">Winner: <?= htmlspecialchars($p['winner_supplier_name']) ?></span>
                    <a href="<?= htmlspecialchars($p['winner_supplier_url']) ?>" target="_blank" class="text-indigo-600 font-semibold hover:underline">Order Link &rarr;</a>
                </div>
            </div>
            <?php endforeach; ?>
            <?php if (!$products): ?>
                <div class="col-span-full bg-white border border-slate-200 rounded-xl p-8 text-center text-sm text-slate-500">
                    No products synced yet. Run <code>python cli.py sync</code> in <code>ponnostack_store_agent</code> with <code>PONNOSTACK_STORE_PUSH_URL=http://localhost/PonnoStack_Store/api/sync_catalog.php</code>.
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
