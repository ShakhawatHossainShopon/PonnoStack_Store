<?php
require_once __DIR__ . '/config/db.php';

$eventFilter = $_GET['type'] ?? 'ALL';
$allowedTypes = ['ALL', 'STOCK_OUT', 'NEW_PRODUCT', 'BACK_IN_STOCK', 'PRICE_CHANGE'];
if (!in_array($eventFilter, $allowedTypes, true)) {
    $eventFilter = 'ALL';
}

$selectedRunId = (int)($_GET['run_id'] ?? 0);

$runs = $pdo->query('SELECT * FROM scan_runs ORDER BY id DESC LIMIT 20')->fetchAll();
$latestRun = $runs[0] ?? null;
$activeRun = $latestRun;
if ($selectedRunId > 0) {
    foreach ($runs as $r) {
        if ((int)$r['id'] === $selectedRunId) {
            $activeRun = $r;
            break;
        }
    }
}

$events = [];
if ($activeRun) {
    $sql = 'SELECT * FROM scan_events WHERE scan_run_id = ?';
    $params = [(int)$activeRun['id']];
    if ($eventFilter !== 'ALL') {
        $sql .= ' AND event_type = ?';
        $params[] = $eventFilter;
    }
    $sql .= ' ORDER BY FIELD(event_type, "STOCK_OUT", "NEW_PRODUCT", "BACK_IN_STOCK", "PRICE_CHANGE"), id ASC LIMIT 200';
    $evStmt = $pdo->prepare($sql);
    $evStmt->execute($params);
    $events = $evStmt->fetchAll();
}

$kpiProducts = $pdo->query(
    'SELECT
        COUNT(*) AS total_products,
        SUM(in_stock = 1 AND wholesale_price > 0 AND retail_price > 0) AS live_storefront,
        SUM(in_stock = 0) AS out_of_stock
     FROM products'
)->fetch();

$orderCount = (int)$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
$catCount = (int)$pdo->query('SELECT COUNT(*) FROM unified_categories')->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Run Scan — PonnoStack Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen">

    <header class="bg-slate-900 text-white">
        <div class="max-w-7xl mx-auto px-4 py-3.5 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-lg bg-indigo-500 text-white font-bold flex items-center justify-center text-sm">PS</span>
                <div>
                    <div class="font-bold leading-none">PonnoStack Admin Dashboard</div>
                    <div class="text-[11px] text-slate-400">Live Stock-Out, New Products &amp; Price Change Scanner</div>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
                <a href="admin.php?tab=orders" class="px-3 py-1.5 rounded-lg text-slate-300 hover:bg-slate-800">
                    Orders (<?= $orderCount ?>)
                </a>
                <a href="admin.php?tab=products" class="px-3 py-1.5 rounded-lg text-slate-300 hover:bg-slate-800">
                    Products (<?= (int)$kpiProducts['total_products'] ?>)
                </a>
                <a href="admin.php?tab=categories" class="px-3 py-1.5 rounded-lg text-slate-300 hover:bg-slate-800">
                    Categories (<?= $catCount ?>)
                </a>
                <a href="scan.php" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white">
                    Run Scan
                </a>
                <a href="index.php" class="px-3 py-1.5 rounded-lg bg-white text-slate-900 hover:bg-slate-100 ml-1">
                    View Storefront &rarr;
                </a>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 py-6 space-y-6">

        <!-- Scan Control Panel -->
        <section class="bg-white border border-slate-200 rounded-2xl p-6 shadow-sm space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-xl font-bold text-slate-900">Supplier Rescan &amp; Change Monitor</h1>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Scans live supplier feeds, automatically detects <strong>Stock-Out</strong>, <strong>New Products</strong>, <strong>Back in Stock</strong>, and <strong>Price Changes</strong>, then updates the storefront.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <select id="scan-scope" class="border border-slate-300 rounded-xl px-3.5 py-2.5 text-xs font-semibold bg-slate-50 text-slate-800">
                        <option value="all">All 3 Suppliers (Full Scan ~60-75s)</option>
                        <option value="dropshipping_bd">DropshippingBD Only (REST API ~3s)</option>
                        <option value="shopbase_bd">ShopBase BD Only (JSON ~15s)</option>
                        <option value="dropify_bd">DropifyBD Only (Scraper ~45s)</option>
                    </select>
                    <button id="btn-run-scan" onclick="startScan()"
                            class="bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white px-5 py-2.5 rounded-xl text-xs font-bold shadow-sm cursor-pointer transition">
                        Run Scan Now
                    </button>
                </div>
            </div>

            <!-- Live Progress Banner -->
            <div id="scan-banner" class="hidden rounded-xl border px-4 py-3 text-xs flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <span id="scan-dot" class="w-2.5 h-2.5 rounded-full bg-indigo-600 animate-ping"></span>
                    <span id="scan-banner-text" class="font-semibold"></span>
                </div>
                <span id="scan-timer" class="font-mono text-slate-500"></span>
            </div>
        </section>

        <!-- Latest Scan Summary Cards -->
        <section class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
                <div class="text-xs text-slate-500">New Products</div>
                <div class="text-2xl font-bold text-emerald-700 mt-1"><?= (int)($activeRun['new_products_count'] ?? 0) ?></div>
                <div class="text-[11px] text-slate-400">Added in scan</div>
            </div>
            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
                <div class="text-xs text-slate-500">Stock-Out Detected</div>
                <div class="text-2xl font-bold text-rose-600 mt-1"><?= (int)($activeRun['stock_out_events_count'] ?? 0) ?></div>
                <div class="text-[11px] text-slate-400">Auto-hidden</div>
            </div>
            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
                <div class="text-xs text-slate-500">Back in Stock</div>
                <div class="text-2xl font-bold text-indigo-700 mt-1"><?= (int)($activeRun['back_in_stock_count'] ?? 0) ?></div>
                <div class="text-[11px] text-slate-400">Restored live</div>
            </div>
            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
                <div class="text-xs text-slate-500">Price Changes</div>
                <div class="text-2xl font-bold text-amber-600 mt-1"><?= (int)($activeRun['price_changes_count'] ?? 0) ?></div>
                <div class="text-[11px] text-slate-400">Wholesale updated</div>
            </div>
            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
                <div class="text-xs text-slate-500">Live on Storefront</div>
                <div class="text-2xl font-bold text-slate-900 mt-1"><?= number_format((int)$kpiProducts['live_storefront']) ?></div>
                <div class="text-[11px] text-emerald-600">In Stock &amp; Priced</div>
            </div>
            <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
                <div class="text-xs text-slate-500">Total Out of Stock</div>
                <div class="text-2xl font-bold text-slate-700 mt-1"><?= number_format((int)$kpiProducts['out_of_stock']) ?></div>
                <div class="text-[11px] text-slate-400">Tracked in DB</div>
            </div>
        </section>

        <!-- Detected Change Events -->
        <section class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold text-slate-900">
                        Detected Changes
                        <?php if ($activeRun): ?>
                            <span class="text-xs font-normal text-slate-500">
                                — Scan #<?= (int)$activeRun['id'] ?> (<?= htmlspecialchars($activeRun['scope']) ?> · <?= htmlspecialchars($activeRun['created_at']) ?>)
                            </span>
                        <?php endif; ?>
                    </h2>
                </div>
                <div class="flex flex-wrap gap-1.5 text-xs font-semibold">
                    <?php
                    $runParam = $activeRun ? '&run_id=' . (int)$activeRun['id'] : '';
                    $pills = [
                        'ALL' => 'All Changes',
                        'STOCK_OUT' => 'Stock Out',
                        'NEW_PRODUCT' => 'New Products',
                        'BACK_IN_STOCK' => 'Back in Stock',
                        'PRICE_CHANGE' => 'Price Changes',
                    ];
                    foreach ($pills as $code => $label):
                        $active = $eventFilter === $code;
                    ?>
                        <a href="scan.php?type=<?= $code . $runParam ?>"
                           class="px-3 py-1.5 rounded-lg <?= $active ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
                            <?= $label ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if (!$activeRun): ?>
                <div class="py-10 text-center text-sm text-slate-500">
                    No scan recorded yet. Click <strong>Run Scan Now</strong> above to perform your first live rescan and track changes!
                </div>
            <?php elseif (!$events): ?>
                <div class="py-8 text-center text-xs text-slate-500 bg-slate-50 rounded-xl border border-slate-100">
                    No changes detected for this filter in Scan #<?= (int)$activeRun['id'] ?> — all product stock and prices matched the previous snapshot.
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 text-slate-500 uppercase">
                            <tr>
                                <th class="px-3 py-2.5">Event</th>
                                <th class="px-3 py-2.5">Product</th>
                                <th class="px-3 py-2.5">Category</th>
                                <th class="px-3 py-2.5">Supplier</th>
                                <th class="px-3 py-2.5">Before &rarr; After</th>
                                <th class="px-3 py-2.5">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($events as $ev):
                                $badge = match ($ev['event_type']) {
                                    'STOCK_OUT' => 'bg-rose-50 text-rose-700',
                                    'NEW_PRODUCT' => 'bg-emerald-50 text-emerald-700',
                                    'BACK_IN_STOCK' => 'bg-indigo-50 text-indigo-700',
                                    'PRICE_CHANGE' => 'bg-amber-50 text-amber-700',
                                    default => 'bg-slate-100 text-slate-700',
                                };
                            ?>
                            <tr class="hover:bg-slate-50">
                                <td class="px-3 py-2.5">
                                    <span class="px-2 py-0.5 rounded-full font-semibold <?= $badge ?>"><?= htmlspecialchars($ev['event_type']) ?></span>
                                </td>
                                <td class="px-3 py-2.5 font-semibold text-slate-900 max-w-sm truncate"><?= htmlspecialchars($ev['product_name']) ?></td>
                                <td class="px-3 py-2.5 text-slate-600"><?= htmlspecialchars($ev['category']) ?></td>
                                <td class="px-3 py-2.5 font-medium"><?= htmlspecialchars($ev['supplier_name']) ?></td>
                                <td class="px-3 py-2.5">
                                    <span class="text-slate-400"><?= htmlspecialchars($ev['old_value']) ?></span>
                                    <span class="mx-1">&rarr;</span>
                                    <strong class="text-slate-900"><?= htmlspecialchars($ev['new_value']) ?></strong>
                                </td>
                                <td class="px-3 py-2.5">
                                    <?php if (!empty($ev['product_url'])): ?>
                                        <a href="<?= htmlspecialchars($ev['product_url']) ?>" target="_blank" class="text-indigo-600 font-semibold hover:underline">Open &rarr;</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <!-- Scan History -->
        <section class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm space-y-3">
            <h2 class="text-base font-bold text-slate-900">Scan History</h2>
            <?php if (!$runs): ?>
                <p class="text-xs text-slate-500">No scans run yet.</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 text-slate-500 uppercase">
                            <tr>
                                <th class="px-3 py-2">Run #</th>
                                <th class="px-3 py-2">Scope</th>
                                <th class="px-3 py-2">Unified Products</th>
                                <th class="px-3 py-2">New</th>
                                <th class="px-3 py-2">Stock-Out</th>
                                <th class="px-3 py-2">Back in Stock</th>
                                <th class="px-3 py-2">Price Changes</th>
                                <th class="px-3 py-2">Time</th>
                                <th class="px-3 py-2">Inspect</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($runs as $r): ?>
                            <tr class="hover:bg-slate-50 <?= ($activeRun && (int)$activeRun['id'] === (int)$r['id']) ? 'bg-indigo-50/40' : '' ?>">
                                <td class="px-3 py-2 font-mono font-bold">#<?= (int)$r['id'] ?></td>
                                <td class="px-3 py-2 font-semibold"><?= htmlspecialchars($r['scope']) ?></td>
                                <td class="px-3 py-2"><?= number_format((int)$r['unified_products_count']) ?></td>
                                <td class="px-3 py-2 text-emerald-700 font-semibold">+<?= (int)$r['new_products_count'] ?></td>
                                <td class="px-3 py-2 text-rose-600 font-semibold"><?= (int)$r['stock_out_events_count'] ?></td>
                                <td class="px-3 py-2 text-indigo-700 font-semibold"><?= (int)$r['back_in_stock_count'] ?></td>
                                <td class="px-3 py-2 text-amber-600 font-semibold"><?= (int)$r['price_changes_count'] ?></td>
                                <td class="px-3 py-2 text-slate-500"><?= htmlspecialchars($r['created_at']) ?></td>
                                <td class="px-3 py-2">
                                    <a href="scan.php?run_id=<?= (int)$r['id'] ?>" class="text-indigo-600 font-semibold hover:underline">View</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

    </main>

    <script>
        let pollTimer = null;
        let startMs = null;

        function setBanner(type, text, showPulse) {
            const el = document.getElementById('scan-banner');
            const dot = document.getElementById('scan-dot');
            const txt = document.getElementById('scan-banner-text');
            el.classList.remove('hidden', 'bg-indigo-50', 'border-indigo-200', 'text-indigo-900',
                                'bg-emerald-50', 'border-emerald-200', 'text-emerald-900',
                                'bg-rose-50', 'border-rose-200', 'text-rose-900');
            if (type === 'running') {
                el.classList.add('bg-indigo-50', 'border-indigo-200', 'text-indigo-900');
                dot.className = 'w-2.5 h-2.5 rounded-full bg-indigo-600 animate-ping';
            } else if (type === 'done') {
                el.classList.add('bg-emerald-50', 'border-emerald-200', 'text-emerald-900');
                dot.className = 'w-2.5 h-2.5 rounded-full bg-emerald-600';
            } else {
                el.classList.add('bg-rose-50', 'border-rose-200', 'text-rose-900');
                dot.className = 'w-2.5 h-2.5 rounded-full bg-rose-600';
            }
            txt.textContent = text;
        }

        async function startScan() {
            const scope = document.getElementById('scan-scope').value;
            const btn = document.getElementById('btn-run-scan');
            btn.disabled = true;
            btn.textContent = 'Scanning...';
            startMs = Date.now();
            setBanner('running', `Running live scan (${scope}) — fetching suppliers, detecting stock-outs & new products...`, true);

            try {
                const res = await fetch('api/run_scan.php?action=start', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ supplier: scope })
                });
                const data = await res.json();
                if (!data.ok) {
                    setBanner('error', data.error || 'Failed to start scan', false);
                    btn.disabled = false;
                    btn.textContent = 'Run Scan Now';
                    return;
                }
                startPolling();
            } catch (err) {
                setBanner('error', 'Error: ' + err.message, false);
                btn.disabled = false;
                btn.textContent = 'Run Scan Now';
            }
        }

        function startPolling() {
            if (pollTimer) clearInterval(pollTimer);
            pollTimer = setInterval(async () => {
                if (startMs) {
                    const sec = Math.floor((Date.now() - startMs) / 1000);
                    document.getElementById('scan-timer').textContent = `${sec}s elapsed`;
                }
                try {
                    const res = await fetch('api/run_scan.php?action=status');
                    const data = await res.json();
                    const st = data.status || {};
                    if (!st.running) {
                        clearInterval(pollTimer);
                        pollTimer = null;
                        document.getElementById('btn-run-scan').disabled = false;
                        document.getElementById('btn-run-scan').textContent = 'Run Scan Now';
                        if (st.ok === false) {
                            setBanner('error', 'Scan failed: ' + (st.error || 'Unknown error'), false);
                        } else {
                            setBanner('done', 'Scan completed! Refreshing latest changes...', false);
                            setTimeout(() => window.location.reload(), 900);
                        }
                    }
                } catch {}
            }, 2000);
        }

        // Check on page load if a scan is already running
        (async () => {
            try {
                const res = await fetch('api/run_scan.php?action=status');
                const data = await res.json();
                if (data.status && data.status.running) {
                    document.getElementById('btn-run-scan').disabled = true;
                    document.getElementById('btn-run-scan').textContent = 'Scanning...';
                    startMs = Date.now();
                    setBanner('running', `Scan in progress (${data.status.scope || 'all'})...`, true);
                    startPolling();
                }
            } catch {}
        })();
    </script>
</body>
</html>
