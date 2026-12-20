                <!-- TAB 2: প্রোডাক্টস ও ইনভেন্টরি ম্যানেজমেন্ট (PRODUCTS & STOCK) -->
                <section id="tabContentProducts" class="space-y-6 hidden">
                    
                    <div class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
                        
                        <!-- Header & Actions Toolbar -->
                        <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div>
                                <div class="flex items-center space-x-2.5">
                                    <h2 class="text-base font-bold text-slate-900" data-i18n="productsTitle">প্রোডাক্ট ক্যাটালগ</h2>
                                    <div id="productLimitBadge"></div>
                                </div>
                                <p class="text-xs text-slate-500 mt-0.5">সকল সাপ্লায়ার ও ম্যানুয়াল প্রোডাক্ট পরিচালনা করুন। স্টক আউট ও ৳০ প্রোডাক্ট স্বয়ংক্রিয়ভাবে স্টোরফ্রন্ট থেকে লুকানো থাকে।</p>
                            </div>
                            <button type="button" onclick="openProductCreatePage()"
                                class="px-4 py-2 bg-brand-600 hover:bg-brand-700 text-white rounded-xl text-xs font-bold flex items-center space-x-2 transition shadow-xs self-start sm:self-auto cursor-pointer">
                                <i data-lucide="plus" class="w-4 h-4"></i>
                                <span data-i18n="btnAddProduct">নতুন প্রোডাক্ট যোগ করুন</span>
                            </button>
                        </div>

                        <!-- Editable Global Fixed Profit Control Bar -->
                        <div class="px-5 py-3.5 bg-gradient-to-r from-emerald-50/90 via-teal-50/50 to-white border-b border-emerald-200/80 flex flex-col md:flex-row md:items-center justify-between gap-3">
                            <div class="flex items-center space-x-2.5">
                                <span class="w-8 h-8 rounded-xl bg-emerald-600 text-white flex items-center justify-center shrink-0 shadow-2xs">
                                    <i data-lucide="badge-dollar-sign" class="w-4 h-4"></i>
                                </span>
                                <div>
                                    <div class="text-xs font-extrabold text-emerald-950">প্রতি প্রোডাক্টে ফিক্সড প্রফিট মার্জিন (৳)</div>
                                    <div class="text-[11px] text-emerald-700">সূত্র: <strong>বিক্রয় দাম = কেনার দাম (হোলসেল) + আপনার ফিক্সড প্রফিট (৳)</strong> — সব প্রোডাক্ট ও ভবিষ্যতের স্ক্যানে প্রযোজ্য</div>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <div class="relative">
                                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-black text-emerald-700">৳</span>
                                    <input type="number" id="globalFixedProfitInput" min="0" max="100000" step="1"
                                        value="<?= htmlspecialchars((string)(int)round((float)($store['fixed_profit_bdt'] ?? 150))) ?>"
                                        class="w-28 pl-7 pr-3 py-2 bg-white border border-emerald-300 rounded-xl text-xs font-black font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                </div>
                                <button type="button" id="btnSaveGlobalProfit" onclick="saveGlobalFixedProfit()"
                                    class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-extrabold flex items-center space-x-1.5 transition shadow-xs cursor-pointer">
                                    <i data-lucide="check-circle" class="w-3.5 h-3.5"></i>
                                    <span id="btnSaveGlobalProfitText">সেভ ও প্রয়োগ করুন</span>
                                </button>
                            </div>
                        </div>

                        <!-- Search & Filter Bar with Supplier, Category & Status Filters -->
                        <div class="p-4 bg-slate-50/50 border-b border-slate-100 flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-2.5">
                            <div class="relative flex-1 w-full lg:max-w-xs">
                                <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-2.5"></i>
                                <input type="text" id="prodSearchInput" placeholder="প্রোডাক্টের নাম, SKU বা ID খুঁজুন..."
                                    class="w-full pl-9 pr-4 py-1.5 bg-white border border-slate-300 rounded-xl text-xs text-slate-900 placeholder:text-slate-400 focus:outline-none focus:border-brand-600 shadow-xs">
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <select id="prodSupplierFilter" onchange="productsCurrentPage=1; renderProducts(productsData);"
                                    class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-brand-600 shadow-xs">
                                    <option value="all">সব সাপ্লায়ার</option>
                                    <option value="dropshipping_bd">DropshippingBD</option>
                                    <option value="shopbase_bd">ShopBase BD</option>
                                    <option value="dropify_bd">DropifyBD</option>
                                    <option value="manual">Manual Store</option>
                                </select>

                                <select id="prodCategoryFilter" onchange="productsCurrentPage=1; renderProducts(productsData);"
                                    class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-brand-600 shadow-xs max-w-[170px]">
                                    <option value="all">সব ক্যাটাগরি</option>
                                </select>

                                <select id="prodVisibilityFilter" onchange="productsCurrentPage=1; renderProducts(productsData);"
                                    class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-brand-600 shadow-xs">
                                    <option value="all">সব স্ট্যাটাস</option>
                                    <option value="live">লাইভ (স্টকে ও দামযুক্ত)</option>
                                    <option value="zero_price">৳০ লুকানো (Dropify)</option>
                                    <option value="oos">স্টক আউট</option>
                                    <option value="variants">ভ্যারিয়েন্টযুক্ত</option>
                                </select>

                                <select id="prodSortFilter" onchange="productsCurrentPage=1; renderProducts(productsData);"
                                    class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-brand-600 shadow-xs">
                                    <option value="default">সর্ট: ডিফল্ট</option>
                                    <option value="price_asc">দাম: কম &rarr; বেশি</option>
                                    <option value="price_desc">দাম: বেশি &rarr; কম</option>
                                    <option value="name_asc">নাম: A &rarr; Z</option>
                                </select>

                                <button type="button" onclick="loadProducts()" class="p-2 text-slate-600 hover:text-slate-900 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 transition shadow-xs" title="রিফ্রেশ">
                                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Small Grid View (Mobile-First, Highly Visual, Prominent Stock & Status) -->
                        <div id="productGridContainer" class="p-3 sm:p-5 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-4">
                            <!-- Populated dynamically via JS -->
                            <div class="col-span-full py-12 text-center text-slate-500" data-i18n="loading">লোড হচ্ছে...</div>
                        </div>

                        <!-- Inventory / Products Pagination -->
                        <div id="productsPagination" class="hidden p-4 bg-slate-50/50 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3">
                            <div id="productsPaginationSummary" class="text-xs font-medium text-slate-500 text-center sm:text-left"></div>
                            <div id="productsPaginationButtons" class="flex items-center gap-1.5 flex-wrap justify-center"></div>
                        </div>
                    </div>

                </section>
