<?php
declare(strict_types=1);

/**
 * Client Storefront - Dedicated Search Results Page (/search?q=...)
 * Shows ONLY matching products cleanly without rendering the Category Grid Showcase above results.
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/sample_data.php';
require_once __DIR__ . '/views/template_cards.php';

$searchQuery = trim((string)($_GET['q'] ?? ''));
$activeCatSlug = trim((string)($_GET['cat'] ?? ''));

$productsRes = ApiClient::get('products', ['status' => 'active']);
$allProducts = (!empty($productsRes['success']) && is_array($productsRes['data'])) ? $productsRes['data'] : [];

// 1. Filter strictly by search query
$matchedProducts = $allProducts;
if ($searchQuery !== '') {
    $searchLower = mb_strtolower($searchQuery, 'UTF-8');
    $matchedProducts = array_values(array_filter($allProducts, function ($p) use ($searchLower) {
        $pName = mb_strtolower((string)($p['name'] ?? ''), 'UTF-8');
        $pCat  = mb_strtolower((string)($p['category_name'] ?? ''), 'UTF-8');
        $pDesc = mb_strtolower(strip_tags((string)($p['description'] ?? '')), 'UTF-8');
        return str_contains($pName, $searchLower) || str_contains($pCat, $searchLower) || str_contains($pDesc, $searchLower);
    }));
}

// Compute matching category chips strictly from matched results
$matchedCatMap = [];
foreach ($matchedProducts as $mp) {
    $slug = (string)($mp['category_slug'] ?? '');
    $name = (string)($mp['category_name'] ?? '');
    if ($slug !== '' && $name !== '') {
        if (!isset($matchedCatMap[$slug])) {
            $matchedCatMap[$slug] = ['slug' => $slug, 'name' => $name, 'count' => 0];
        }
        $matchedCatMap[$slug]['count']++;
    }
}

// 2. Optional category refinement inside search results
$displayProducts = $matchedProducts;
if ($activeCatSlug !== '') {
    $displayProducts = array_values(array_filter($matchedProducts, function ($p) use ($activeCatSlug) {
        return ($p['category_slug'] ?? '') === $activeCatSlug || ($p['category_uuid'] ?? '') === $activeCatSlug;
    }));
}

$pageTitle = ($searchQuery !== '' ? 'সার্চ রেজাল্ট: ' . htmlspecialchars($searchQuery) : 'পণ্য খুঁজুন') . ' | ' . htmlspecialchars($storeName);
$seoTitle = $pageTitle;
$seoDescription = ($searchQuery !== '' ? '"' . $searchQuery . '" এর সার্চ রেজাল্ট — ' : '') . $storeName;

require_once __DIR__ . '/views/header.php';
?>

<main class="max-w-6xl mx-auto px-4 py-6 sm:py-8 space-y-6 flex-1">

    <!-- Breadcrumbs -->
    <nav class="flex items-center space-x-2 text-xs font-medium text-slate-500">
        <a href="./" class="hover:text-brand-600 transition flex items-center space-x-1">
            <i data-lucide="home" class="w-3.5 h-3.5"></i>
            <span>হোম</span>
        </a>
        <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-slate-400"></i>
        <span class="text-slate-900 font-bold">সার্চ রেজাল্ট</span>
        <?php if ($searchQuery !== ''): ?>
            <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-slate-400"></i>
            <span class="text-brand-600 font-bold truncate max-w-xs">"<?= htmlspecialchars($searchQuery) ?>"</span>
        <?php endif; ?>
    </nav>

    <!-- Dedicated Search Bar & Results Summary Card -->
    <div class="bg-white border border-slate-200 rounded-3xl p-5 sm:p-6 shadow-xs space-y-4">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <h1 class="text-xl sm:text-2xl font-black text-slate-900 flex items-center space-x-2">
                    <i data-lucide="search" class="w-5 h-5 text-brand-600"></i>
                    <span><?= $searchQuery !== '' ? '"' . htmlspecialchars($searchQuery) . '" — সার্চ রেজাল্ট' : 'পণ্য খুঁজুন' ?></span>
                </h1>
                <p class="text-xs text-slate-500 mt-1">
                    সর্বমোট <strong class="text-slate-900"><?= count($displayProducts) ?></strong> টি ম্যাচিং পণ্য পাওয়া গেছে
                </p>
            </div>

            <!-- Inline Search Form -->
            <form action="search" method="GET" class="flex items-center gap-2 w-full md:w-auto md:min-w-[340px]">
                <div class="relative flex-1">
                    <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                    <input type="text" name="q" value="<?= htmlspecialchars($searchQuery) ?>" placeholder="পণ্য বা কীওয়ার্ড লিখুন..."
                        class="w-full pl-10 pr-4 py-2.5 bg-slate-50 focus:bg-white border border-slate-300 rounded-xl text-xs sm:text-sm text-slate-900 focus:outline-none focus:border-brand-600 transition">
                </div>
                <button type="submit" class="px-5 py-2.5 bg-brand-600 hover:bg-brand-700 text-white text-xs font-extrabold rounded-xl transition shadow-xs cursor-pointer shrink-0">
                    খুঁজুন
                </button>
            </form>
        </div>

        <!-- Matching Category Filter Pills + Sort Dropdown -->
        <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-3 flex-wrap sm:flex-nowrap">
            <div class="flex items-center space-x-2 overflow-x-auto pb-1 sm:pb-0 flex-1 min-w-0 no-scrollbar">
                <a href="search?q=<?= urlencode($searchQuery) ?>"
                   class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition shrink-0 whitespace-nowrap <?= $activeCatSlug === '' ? 'bg-brand-600 text-white shadow-xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
                    সব রেজাল্ট (<?= count($matchedProducts) ?>)
                </a>
                <?php foreach ($matchedCatMap as $mc): ?>
                    <?php $isSel = ($activeCatSlug === $mc['slug']); ?>
                    <a href="search?q=<?= urlencode($searchQuery) ?>&cat=<?= urlencode($mc['slug']) ?>"
                       class="px-3 py-1.5 rounded-xl text-xs font-bold transition shrink-0 whitespace-nowrap flex items-center space-x-1.5 <?= $isSel ? 'bg-brand-600 text-white shadow-xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
                        <span><?= htmlspecialchars($mc['name']) ?></span>
                        <span class="text-[10px] px-1.5 py-0.5 rounded-full <?= $isSel ? 'bg-brand-700 text-white' : 'bg-white text-slate-500' ?>"><?= $mc['count'] ?></span>
                    </a>
                <?php endforeach; ?>
            </div>

            <div class="flex items-center space-x-2 shrink-0 text-xs">
                <span class="text-slate-400 font-medium">সর্ট:</span>
                <select id="searchSortSelect" onchange="sortSearchResults(this.value)" class="px-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 font-bold focus:outline-none focus:ring-2 focus:ring-brand-500 cursor-pointer">
                    <option value="default">ডিফল্ট</option>
                    <option value="price_asc">দাম: কম থেকে বেশি</option>
                    <option value="price_desc">দাম: বেশি থেকে কম</option>
                    <option value="discount">অফার ও ছাড়</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Search Results Product Grid -->
    <div id="searchProductsGrid" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-5">
        <?php if (!empty($displayProducts)): ?>
            <?php
            $initialLimit = 12;
            $initialItems = array_slice($displayProducts, 0, $initialLimit);
            foreach ($initialItems as $prod):
            ?>
                <?= renderCategoryProductCard($prod, $storeCurrency) ?>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="col-span-full bg-white border border-slate-200 rounded-3xl p-12 text-center shadow-xs">
                <div class="w-16 h-16 bg-brand-50 text-brand-500 rounded-full flex items-center justify-center mx-auto mb-3">
                    <i data-lucide="search-x" class="w-8 h-8"></i>
                </div>
                <h3 class="text-base font-extrabold text-slate-900 mb-1">কোনো ম্যাচিং পণ্য পাওয়া যায়নি</h3>
                <p class="text-xs text-slate-500 max-w-sm mx-auto mb-4">
                    "<?= htmlspecialchars($searchQuery) ?>" দিয়ে কোনো পণ্য খুঁজে পাওয়া যায়নি। অন্য কীওয়ার্ড দিয়ে চেষ্টা করুন অথবা সকল পণ্য দেখুন।
                </p>
                <a href="./" class="inline-flex items-center space-x-1.5 px-4 py-2 bg-brand-600 hover:bg-brand-700 text-white text-xs font-bold rounded-xl transition shadow-xs">
                    <i data-lucide="home" class="w-4 h-4"></i>
                    <span>হোমপেজে ফিরে যান</span>
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- Skeleton Loader for Infinite Scroll -->
    <div id="searchSkeletonContainer" class="hidden grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-5 pt-2">
        <?= renderProductSkeletonCard(4) ?>
    </div>

    <!-- Infinite Scroll Trigger -->
    <?php if (!empty($displayProducts)): ?>
    <div id="searchInfiniteTrigger" class="py-4 w-full flex items-center justify-center">
        <span id="searchAllLoadedBadge" class="<?= count($displayProducts) <= 12 ? '' : 'hidden' ?> text-xs font-bold text-slate-400 py-3 flex items-center space-x-1.5">
            <i data-lucide="check-circle" class="w-4 h-4 text-emerald-500"></i>
            <span>সকল সার্চ রেজাল্ট প্রদর্শিত হয়েছে</span>
        </span>
    </div>
    <?php endif; ?>

</main>

<script>
    let searchPage = 2;
    const searchLimit = 12;
    const searchQueryVal = <?= json_encode($searchQuery, JSON_UNESCAPED_UNICODE) ?>;
    const searchCatVal = <?= json_encode($activeCatSlug, JSON_UNESCAPED_UNICODE) ?>;
    let searchSortVal = '';
    let searchHasMore = <?= count($displayProducts) > 12 ? 'true' : 'false' ?>;
    let searchLoading = false;

    function loadMoreSearchProducts(reset = false) {
        if (searchLoading) return;
        if (!reset && !searchHasMore) return;

        searchLoading = true;
        $('#searchSkeletonContainer').removeClass('hidden');

        if (reset) {
            searchPage = 1;
            searchHasMore = true;
            $('#searchProductsGrid').empty();
            $('#searchAllLoadedBadge').addClass('hidden');
        }

        $.ajax({
            url: 'ajax_products.php',
            type: 'GET',
            data: {
                page: searchPage,
                limit: searchLimit,
                category: searchCatVal,
                q: searchQueryVal,
                sort: searchSortVal,
                card_type: 'category'
            },
            dataType: 'json',
            success: function(res) {
                $('#searchSkeletonContainer').addClass('hidden');
                if (res && res.success && res.html) {
                    const parsedNodes = $.parseHTML(res.html.trim());
                    const elementCards = $(parsedNodes).filter(function() { return this.nodeType === 1; }).get();
                    if (elementCards.length > 0) {
                        $('#searchProductsGrid').append(elementCards);
                        if (window.lucide) lucide.createIcons();
                    }
                    searchPage++;
                    searchHasMore = !!res.has_more;
                    if (!searchHasMore) $('#searchAllLoadedBadge').removeClass('hidden');
                } else {
                    searchHasMore = false;
                    $('#searchAllLoadedBadge').removeClass('hidden');
                }
                searchLoading = false;
            },
            error: function() {
                $('#searchSkeletonContainer').addClass('hidden');
                searchLoading = false;
            }
        });
    }

    function sortSearchResults(type) {
        searchSortVal = type;
        loadMoreSearchProducts(true);
    }

    $(document).ready(function() {
        if (window.lucide) lucide.createIcons();
        if ('IntersectionObserver' in window) {
            const triggerEl = document.getElementById('searchInfiniteTrigger');
            if (triggerEl) {
                const observer = new IntersectionObserver(function(entries) {
                    if (entries[0].isIntersecting) loadMoreSearchProducts(false);
                }, { rootMargin: '400px' });
                observer.observe(triggerEl);
            }
        }
    });
</script>

<?php require_once __DIR__ . '/views/footer.php'; ?>
