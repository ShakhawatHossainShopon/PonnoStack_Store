<?php
require_once __DIR__ . '/config/db.php';

$categorySlug = trim($_GET['category'] ?? '');
$search = trim($_GET['q'] ?? '');
$sort = trim($_GET['sort'] ?? 'featured');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 24;
$offset = ($page - 1) * $perPage;

// Storefront rule: ONLY in-stock AND retail_price > 0 (never show ৳0 products)
$where = 'WHERE in_stock = 1 AND wholesale_price > 0 AND retail_price > 0';
$params = [];

if ($categorySlug !== '') {
    $where .= ' AND category_slug = ?';
    $params[] = $categorySlug;
}
if ($search !== '') {
    $where .= ' AND (name LIKE ? OR description LIKE ? OR category LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}

$orderBy = match ($sort) {
    'price_asc' => 'ORDER BY retail_price ASC, name ASC',
    'price_desc' => 'ORDER BY retail_price DESC, name ASC',
    default => 'ORDER BY supplier_count DESC, rating DESC, name ASC',
};

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM products {$where}");
$countStmt->execute($params);
$totalProducts = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalProducts / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$sql = "SELECT * FROM products {$where} {$orderBy} LIMIT {$perPage} OFFSET {$offset}";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Categories with visible priced in-stock products
$categories = $pdo->query(
    'SELECT category_slug AS slug, category AS name, COUNT(*) AS cnt
     FROM products
     WHERE in_stock = 1 AND wholesale_price > 0 AND retail_price > 0
     GROUP BY category_slug, category
     ORDER BY cnt DESC, name ASC'
)->fetchAll();

$totalStorefrontAll = (int)$pdo->query(
    'SELECT COUNT(*) FROM products WHERE in_stock = 1 AND wholesale_price > 0 AND retail_price > 0'
)->fetchColumn();

function buildQuery(array $overrides = []): string {
    $base = [
        'category' => $_GET['category'] ?? '',
        'q' => $_GET['q'] ?? '',
        'sort' => $_GET['sort'] ?? 'featured',
        'page' => $_GET['page'] ?? 1,
    ];
    $merged = array_merge($base, $overrides);
    $clean = array_filter($merged, fn($v) => $v !== '' && $v !== null && !($v === 'featured'));
    return '?' . http_build_query($clean);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PonnoStack Store — Shop Online in Bangladesh</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen flex flex-col">

    <!-- Navbar -->
    <header class="bg-white border-b border-slate-200 sticky top-0 z-30">
        <div class="max-w-7xl mx-auto px-4 py-3 flex flex-wrap items-center justify-between gap-3">
            <a href="index.php" class="flex items-center gap-2">
                <span class="w-8 h-8 rounded-lg bg-indigo-600 text-white font-bold flex items-center justify-center text-sm">PS</span>
                <div>
                    <div class="font-bold text-slate-900 leading-none">PonnoStack Store</div>
                    <div class="text-[11px] text-slate-500">ponnostack.shop · Cash on Delivery</div>
                </div>
            </a>

            <form method="GET" class="flex-1 max-w-md flex gap-2">
                <?php if ($categorySlug !== ''): ?>
                    <input type="hidden" name="category" value="<?= htmlspecialchars($categorySlug) ?>">
                <?php endif; ?>
                <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search T-shirts, earbuds, bags, watches..."
                       class="w-full border border-slate-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
                <button class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-medium cursor-pointer">Search</button>
            </form>

            <div class="flex items-center gap-2.5">
                <a href="checkout.php" class="relative inline-flex items-center gap-2 bg-slate-900 hover:bg-slate-800 text-white px-3.5 py-2 rounded-lg text-xs font-semibold">
                    <span>Cart / Checkout</span>
                    <span id="cart-badge" class="px-1.5 py-0.5 rounded-full bg-indigo-500 text-white text-[11px] font-bold">0</span>
                </a>
                <a href="admin.php" class="border border-slate-300 hover:bg-slate-100 text-slate-700 px-3.5 py-2 rounded-lg text-xs font-semibold">
                    Admin Panel
                </a>
            </div>
        </div>
    </header>

    <main class="max-w-7xl w-full mx-auto px-4 py-6 flex-1 space-y-5">

        <!-- Category Pills -->
        <section class="bg-white border border-slate-200 rounded-xl p-4 space-y-3 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="text-xs font-bold uppercase tracking-wide text-slate-500">Shop by Category</div>
                <div class="flex items-center gap-2 text-xs text-slate-500">
                    <span>Showing <strong class="text-slate-900"><?= number_format($totalProducts) ?></strong> in-stock products</span>
                    <select onchange="window.location.href=this.value" class="border border-slate-300 rounded-lg px-2.5 py-1 text-xs text-slate-700 bg-white">
                        <option value="<?= htmlspecialchars(buildQuery(['sort' => 'featured', 'page' => 1])) ?>" <?= $sort === 'featured' ? 'selected' : '' ?>>Sort: Featured</option>
                        <option value="<?= htmlspecialchars(buildQuery(['sort' => 'price_asc', 'page' => 1])) ?>" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
                        <option value="<?= htmlspecialchars(buildQuery(['sort' => 'price_desc', 'page' => 1])) ?>" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
                    </select>
                </div>
            </div>

            <div class="flex flex-wrap gap-1.5">
                <a href="index.php" class="px-3 py-1.5 rounded-lg text-xs font-semibold transition <?= $categorySlug === '' ? 'bg-indigo-600 text-white' : 'bg-slate-100 hover:bg-slate-200 text-slate-700' ?>">
                    All (<?= number_format($totalStorefrontAll) ?>)
                </a>
                <?php foreach ($categories as $cat): ?>
                    <a href="<?= htmlspecialchars(buildQuery(['category' => $cat['slug'], 'page' => 1])) ?>"
                       class="px-3 py-1.5 rounded-lg text-xs font-semibold transition <?= $categorySlug === $cat['slug'] ? 'bg-indigo-600 text-white' : 'bg-slate-100 hover:bg-slate-200 text-slate-700' ?>">
                        <?= htmlspecialchars($cat['name']) ?> (<?= (int)$cat['cnt'] ?>)
                    </a>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Product Grid -->
        <?php if (!$products): ?>
            <div class="bg-white border border-slate-200 rounded-xl p-12 text-center text-sm text-slate-500">
                No products matched your search. <a href="index.php" class="text-indigo-600 font-semibold hover:underline">Reset filters</a>
            </div>
        <?php else: ?>
            <section class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                <?php foreach ($products as $p):
                    $images = json_decode($p['images_json'] ?? '[]', true) ?: [];
                    $variants = json_decode($p['variants_json'] ?? '[]', true) ?: [];
                    $thumb = $images[0] ?? '';
                    $modalPayload = htmlspecialchars(json_encode([
                        'unified_id' => $p['unified_id'],
                        'name' => $p['name'],
                        'category' => $p['category'],
                        'description' => $p['description'] ?? '',
                        'retail_price' => (float)$p['retail_price'],
                        'images' => $images,
                        'variants' => $variants,
                    ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                ?>
                <article class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-sm hover:shadow-md transition flex flex-col justify-between">
                    <div>
                        <div class="relative bg-slate-100 h-52 overflow-hidden cursor-pointer" onclick='openProductModal(<?= $modalPayload ?>)'>
                            <?php if ($thumb): ?>
                                <img src="<?= htmlspecialchars($thumb) ?>" alt="<?= htmlspecialchars($p['name']) ?>" loading="lazy"
                                     class="w-full h-full object-cover hover:scale-105 transition duration-300"
                                     onerror="this.parentElement.innerHTML='<div class=\'w-full h-full flex items-center justify-center text-xs text-slate-400\'>No Image</div>'">
                            <?php else: ?>
                                <div class="w-full h-full flex items-center justify-center text-xs text-slate-400">No Image</div>
                            <?php endif; ?>
                            <span class="absolute top-2 left-2 px-2 py-0.5 rounded-md bg-white/90 text-slate-800 text-[11px] font-semibold shadow-sm">
                                <?= htmlspecialchars($p['category']) ?>
                            </span>
                            <?php if (count($variants) > 1): ?>
                                <span class="absolute bottom-2 right-2 px-2 py-0.5 rounded-md bg-slate-900/80 text-white text-[11px] font-medium">
                                    <?= count($variants) ?> options
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="p-3.5 space-y-1.5">
                            <h2 class="text-sm font-semibold text-slate-900 line-clamp-2 min-h-[2.5rem] cursor-pointer hover:text-indigo-600"
                                onclick='openProductModal(<?= $modalPayload ?>)'>
                                <?= htmlspecialchars($p['name']) ?>
                            </h2>
                            <div class="flex items-baseline justify-between pt-1">
                                <span class="text-lg font-bold text-indigo-700">৳<?= number_format((float)$p['retail_price'], 0) ?></span>
                                <span class="text-[11px] font-semibold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full">In Stock</span>
                            </div>
                        </div>
                    </div>

                    <div class="p-3 pt-0 grid grid-cols-2 gap-2">
                        <button onclick='addToCart(<?= $modalPayload ?>, "", false)'
                                class="border border-indigo-600 text-indigo-700 hover:bg-indigo-50 py-1.5 rounded-lg text-xs font-semibold cursor-pointer transition">
                            Add to Cart
                        </button>
                        <button onclick='addToCart(<?= $modalPayload ?>, "", true)'
                                class="bg-indigo-600 hover:bg-indigo-700 text-white py-1.5 rounded-lg text-xs font-semibold cursor-pointer transition">
                            Buy Now
                        </button>
                    </div>
                </article>
                <?php endforeach; ?>
            </section>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <nav class="flex items-center justify-center gap-2 pt-4">
                    <?php if ($page > 1): ?>
                        <a href="<?= htmlspecialchars(buildQuery(['page' => $page - 1])) ?>" class="px-3.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold hover:bg-slate-100">&larr; Previous</a>
                    <?php endif; ?>
                    <span class="px-3 py-1.5 text-xs font-medium text-slate-600">Page <?= $page ?> of <?= $totalPages ?></span>
                    <?php if ($page < $totalPages): ?>
                        <a href="<?= htmlspecialchars(buildQuery(['page' => $page + 1])) ?>" class="px-3.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold hover:bg-slate-100">Next &rarr;</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <!-- Product Quick View Modal -->
    <div id="product-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto shadow-xl border border-slate-200">
            <div class="p-4 border-b border-slate-100 flex items-center justify-between">
                <span id="modal-category" class="text-xs font-semibold px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700"></span>
                <button onclick="closeProductModal()" class="text-slate-400 hover:text-slate-700 text-lg font-bold px-2 cursor-pointer">&times;</button>
            </div>
            <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-5">
                <div class="space-y-2">
                    <img id="modal-main-img" src="" alt="" class="w-full h-64 object-cover rounded-xl border border-slate-200 bg-slate-50">
                    <div id="modal-thumbs" class="flex flex-wrap gap-1.5"></div>
                </div>
                <div class="flex flex-col justify-between space-y-4">
                    <div class="space-y-2">
                        <h3 id="modal-title" class="text-lg font-bold text-slate-900"></h3>
                        <div id="modal-price" class="text-2xl font-extrabold text-indigo-700"></div>
                        <div id="modal-variants-wrap" class="hidden space-y-1.5 pt-2">
                            <div class="text-xs font-semibold text-slate-600">Select Option:</div>
                            <div id="modal-variants" class="flex flex-wrap gap-1.5"></div>
                        </div>
                        <p id="modal-desc" class="text-xs text-slate-600 whitespace-pre-line leading-relaxed pt-2 max-h-40 overflow-y-auto"></p>
                    </div>
                    <div class="grid grid-cols-2 gap-2 pt-2">
                        <button id="modal-add-btn" class="border border-indigo-600 text-indigo-700 hover:bg-indigo-50 py-2.5 rounded-lg text-xs font-semibold cursor-pointer">Add to Cart</button>
                        <button id="modal-buy-btn" class="bg-indigo-600 hover:bg-indigo-700 text-white py-2.5 rounded-lg text-xs font-semibold cursor-pointer">Order Now (COD)</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast -->
    <div id="toast" class="hidden fixed bottom-5 right-5 z-50 bg-slate-900 text-white px-4 py-2.5 rounded-xl text-xs font-semibold shadow-lg"></div>

    <script>
        const CART_KEY = 'ponnostack_cart_v1';
        let activeModalProduct = null;
        let selectedVariantLabel = '';

        function getCart() {
            try { return JSON.parse(localStorage.getItem(CART_KEY) || '[]'); } catch { return []; }
        }
        function saveCart(cart) {
            localStorage.setItem(CART_KEY, JSON.stringify(cart));
            updateCartBadge();
        }
        function updateCartBadge() {
            const count = getCart().reduce((sum, it) => sum + (it.qty || 1), 0);
            document.getElementById('cart-badge').textContent = count;
        }
        function showToast(msg) {
            const el = document.getElementById('toast');
            el.textContent = msg;
            el.classList.remove('hidden');
            setTimeout(() => el.classList.add('hidden'), 2200);
        }
        function addToCart(product, variantLabel, goCheckout) {
            const cart = getCart();
            const key = product.unified_id + '::' + (variantLabel || '');
            const existing = cart.find(i => (i.unified_id + '::' + (i.variant_label || '')) === key);
            if (existing) {
                existing.qty = (existing.qty || 1) + 1;
            } else {
                cart.push({
                    unified_id: product.unified_id,
                    name: product.name,
                    retail_price: product.retail_price,
                    image: (product.images && product.images[0]) || '',
                    variant_label: variantLabel || '',
                    qty: 1
                });
            }
            saveCart(cart);
            if (goCheckout) {
                window.location.href = 'checkout.php';
            } else {
                showToast('Added to cart!');
            }
        }

        function openProductModal(p) {
            activeModalProduct = p;
            selectedVariantLabel = '';
            document.getElementById('modal-category').textContent = p.category;
            document.getElementById('modal-title').textContent = p.name;
            document.getElementById('modal-price').textContent = '৳' + Math.round(p.retail_price).toLocaleString();
            document.getElementById('modal-desc').textContent = p.description || 'Cash on Delivery available across Bangladesh.';

            const mainImg = document.getElementById('modal-main-img');
            mainImg.src = (p.images && p.images[0]) || '';
            const thumbs = document.getElementById('modal-thumbs');
            thumbs.innerHTML = (p.images || []).slice(0, 8).map(img => `
                <img src="${img}" onclick="document.getElementById('modal-main-img').src='${img}'"
                     class="w-12 h-12 object-cover rounded-lg border border-slate-200 cursor-pointer hover:border-indigo-500">
            `).join('');

            const vWrap = document.getElementById('modal-variants-wrap');
            const vBox = document.getElementById('modal-variants');
            const designVars = (p.variants || []).filter(v => v.label);
            if (designVars.length > 1) {
                vWrap.classList.remove('hidden');
                selectedVariantLabel = designVars[0].label;
                vBox.innerHTML = designVars.map((v, idx) => `
                    <button type="button" onclick="pickVariant(this, '${v.label.replace(/'/g, "\\'")}', '${(v.image || '').replace(/'/g, "\\'")}')"
                            class="variant-pill px-2.5 py-1 rounded-lg text-xs border cursor-pointer ${idx === 0 ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-slate-50 text-slate-700 border-slate-300'}">
                        ${v.label}
                    </button>
                `).join('');
            } else {
                vWrap.classList.add('hidden');
            }

            document.getElementById('modal-add-btn').onclick = () => addToCart(activeModalProduct, selectedVariantLabel, false);
            document.getElementById('modal-buy-btn').onclick = () => addToCart(activeModalProduct, selectedVariantLabel, true);
            document.getElementById('product-modal').classList.remove('hidden');
        }

        function pickVariant(btn, label, img) {
            selectedVariantLabel = label;
            if (img) document.getElementById('modal-main-img').src = img;
            document.querySelectorAll('.variant-pill').forEach(b => {
                b.className = 'variant-pill px-2.5 py-1 rounded-lg text-xs border cursor-pointer bg-slate-50 text-slate-700 border-slate-300';
            });
            btn.className = 'variant-pill px-2.5 py-1 rounded-lg text-xs border cursor-pointer bg-indigo-600 text-white border-indigo-600';
        }

        function closeProductModal() {
            document.getElementById('product-modal').classList.add('hidden');
        }

        updateCartBadge();
    </script>
</body>
</html>
