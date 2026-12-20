<?php
require_once __DIR__ . '/config/db.php';

$suppliers = $pdo->query('SELECT * FROM supplier_status ORDER BY supplier_name ASC')->fetchAll();
$cats = $pdo->query('SELECT * FROM supplier_categories ORDER BY supplier_name ASC, name ASC')->fetchAll();

$bySupplier = [];
foreach ($cats as $c) {
    $bySupplier[$c['supplier_id']][] = $c;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PonnoStack Store — Supplier Categories</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen p-6">
    <div class="max-w-6xl mx-auto space-y-6">
        <div class="bg-white border border-slate-200 rounded-xl p-5 flex flex-wrap items-center justify-between gap-4 shadow-sm">
            <div>
                <h1 class="text-xl font-bold text-slate-900">PonnoStack Store — 4 Supplier Categories</h1>
                <p class="text-sm text-slate-500">Live fetched categories from DropShop BD, Uddoog Hub, Reseller Express BD &amp; Gadget Bazaar BD</p>
            </div>
            <div class="text-xs text-slate-500">
                Total Categories: <strong class="text-slate-900"><?= count($cats) ?></strong>
            </div>
        </div>

        <?php if (!$suppliers): ?>
            <div class="bg-white border border-slate-200 rounded-xl p-8 text-center text-sm text-slate-500">
                No supplier fetch run yet. Configure the 4 supplier URLs in <code>ponnostack_store_agent/.env</code> and run <code>.\venv\Scripts\python cli.py fetch</code>.
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <?php foreach ($suppliers as $s):
                    $items = $bySupplier[$s['supplier_id']] ?? [];
                    $badgeClass = $s['status'] === 'OK'
                        ? 'bg-emerald-50 text-emerald-700'
                        : ($s['status'] === 'NOT_CONFIGURED' ? 'bg-amber-50 text-amber-700' : 'bg-rose-50 text-rose-700');
                ?>
                <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm space-y-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="font-bold text-slate-900"><?= htmlspecialchars($s['supplier_name']) ?></h2>
                            <div class="text-xs text-slate-400 font-mono"><?= htmlspecialchars($s['supplier_id']) ?></div>
                        </div>
                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold <?= $badgeClass ?>">
                            <?= htmlspecialchars($s['status']) ?> (<?= (int)$s['categories_count'] ?>)
                        </span>
                    </div>

                    <?php if (!empty($s['source_url'])): ?>
                        <div class="text-xs text-slate-500 truncate">
                            Source: <a href="<?= htmlspecialchars($s['source_url']) ?>" target="_blank" class="text-indigo-600 hover:underline"><?= htmlspecialchars($s['source_url']) ?></a>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($s['error'])): ?>
                        <div class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg p-2.5">
                            <?= htmlspecialchars($s['error']) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($items): ?>
                        <div class="flex flex-wrap gap-1.5 pt-1">
                            <?php foreach ($items as $cat): ?>
                                <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-800 text-xs font-medium">
                                    <?= htmlspecialchars($cat['name']) ?>
                                    <?php if ($cat['product_count'] !== null): ?>
                                        <span class="text-slate-400">(<?= (int)$cat['product_count'] ?>)</span>
                                    <?php endif; ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
