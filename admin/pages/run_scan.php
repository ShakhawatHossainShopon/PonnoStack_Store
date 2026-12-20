                <!-- TAB: RUN SCAN & CHANGE MONITOR -->
                <section id="tabContentRunScan" class="space-y-5 hidden">

                    <!-- Header & Interactive Scan Control Panel -->
                    <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs space-y-4">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div>
                                <div class="flex items-center space-x-2.5">
                                    <span class="w-8 h-8 rounded-xl bg-brand-50 text-brand-600 border border-brand-200 flex items-center justify-center">
                                        <i data-lucide="radar" class="w-4 h-4"></i>
                                    </span>
                                    <h2 class="text-base font-extrabold text-slate-900">রান স্ক্যান ও চেঞ্জ মনিটর</h2>
                                    <span id="ccScanAgentChip" class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 border border-slate-200">যাচাই হচ্ছে...</span>
                                </div>
                                <p class="text-xs text-slate-500 mt-1">সাপ্লায়ার সিলেক্ট করে স্ক্যান শুরু করুন — রিয়েল-টাইম প্রগ্রেস বার, প্রতিটি ধাপ ও ফলাফল সাথে সাথে দেখতে পাবেন।</p>
                            </div>
                            <button type="button" onclick="window.ControlCenter && window.ControlCenter.loadScanMonitor(true)"
                                class="px-3.5 py-2 bg-white hover:bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 flex items-center space-x-1.5 transition shadow-2xs self-start sm:self-auto cursor-pointer">
                                <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
                                <span>রিফ্রেশ</span>
                            </button>
                        </div>

                        <!-- Scope Picker + Start / Stop Controls -->
                        <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                            <div class="space-y-1.5">
                                <div class="text-[11px] font-bold text-slate-500">স্ক্যান স্কোপ নির্বাচন করুন:</div>
                                <div class="flex flex-wrap items-center gap-1.5" id="ccScanScopePills">
                                    <button type="button" onclick="window.ControlCenter.selectScope('all')" data-scope="all"
                                        class="cc-scope-pill px-3 py-1.5 rounded-xl text-xs font-extrabold bg-slate-900 text-white cursor-pointer transition">সব ৩ সাপ্লায়ার</button>
                                    <button type="button" onclick="window.ControlCenter.selectScope('dropshipping_bd')" data-scope="dropshipping_bd"
                                        class="cc-scope-pill px-3 py-1.5 rounded-xl text-xs font-bold bg-white text-slate-700 border border-slate-200 hover:border-brand-400 cursor-pointer transition">DropshippingBD</button>
                                    <button type="button" onclick="window.ControlCenter.selectScope('shopbase_bd')" data-scope="shopbase_bd"
                                        class="cc-scope-pill px-3 py-1.5 rounded-xl text-xs font-bold bg-white text-slate-700 border border-slate-200 hover:border-brand-400 cursor-pointer transition">ShopBase BD</button>
                                    <button type="button" onclick="window.ControlCenter.selectScope('dropify_bd')" data-scope="dropify_bd"
                                        class="cc-scope-pill px-3 py-1.5 rounded-xl text-xs font-bold bg-white text-slate-700 border border-slate-200 hover:border-brand-400 cursor-pointer transition">DropifyBD</button>
                                </div>
                            </div>

                            <div class="flex items-center gap-2 shrink-0">
                                <button type="button" id="ccBtnStartScan" onclick="window.ControlCenter && window.ControlCenter.startSelectedScan()"
                                    class="px-5 py-2.5 bg-brand-600 hover:bg-brand-700 text-white rounded-xl text-xs font-extrabold flex items-center space-x-2 transition shadow-sm cursor-pointer">
                                    <i data-lucide="play" class="w-4 h-4"></i>
                                    <span id="ccBtnStartScanText">স্ক্যান শুরু করুন</span>
                                </button>
                                <button type="button" id="ccBtnStopScan" onclick="window.ControlCenter && window.ControlCenter.stopScan()"
                                    class="hidden px-4 py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-extrabold flex items-center space-x-1.5 transition shadow-sm cursor-pointer">
                                    <i data-lucide="square" class="w-3.5 h-3.5"></i>
                                    <span id="ccBtnStopScanText">স্ক্যান বন্ধ করুন</span>
                                </button>
                            </div>
                        </div>

                        <!-- Live Progress Bar & 5-Step Pipeline Card -->
                        <div id="ccScanProgressBox" class="hidden rounded-2xl border border-amber-300 bg-gradient-to-br from-amber-50/90 via-white to-orange-50/70 p-4 sm:p-5 space-y-4 shadow-2xs">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <div class="flex items-center space-x-2.5">
                                    <svg class="animate-spin w-5 h-5 text-brand-600 shrink-0" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                    </svg>
                                    <div>
                                        <div id="ccScanStageTitle" class="text-sm font-black text-slate-900">স্ক্যান চলছে...</div>
                                        <div id="ccScanStageSub" class="text-[11px] text-slate-600">অনুগ্রহ করে অপেক্ষা করুন</div>
                                    </div>
                                </div>
                                <div class="flex items-center space-x-2 self-start sm:self-auto">
                                    <span id="ccScanTimerBadge" class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-xs font-mono font-black text-slate-800">00:00</span>
                                    <span id="ccScanPctBadge" class="px-2.5 py-1 rounded-lg bg-brand-600 text-white text-xs font-mono font-black">0%</span>
                                </div>
                            </div>

                            <!-- Animated Progress Bar -->
                            <div class="w-full h-3 bg-slate-200/80 rounded-full overflow-hidden">
                                <div id="ccScanProgressBar" class="h-full bg-gradient-to-r from-brand-500 via-orange-500 to-emerald-500 rounded-full transition-all duration-500 ease-out" style="width: 5%"></div>
                            </div>

                            <!-- Step-by-Step Pipeline Cards -->
                            <div id="ccScanStepsGrid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5">
                                <!-- Populated dynamically -->
                            </div>
                        </div>

                        <!-- Persistent Scan Confirmation Banner (Shown when idle / finished / error) -->
                        <div id="ccScanBanner" class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs text-slate-700">
                            স্ক্যান স্ট্যাটাস লোড হচ্ছে...
                        </div>

                        <!-- Visual Result KPI Cards (Click to Filter Events Below) -->
                        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                            <button type="button" onclick="window.ControlCenter.setEventFilter('all')"
                                class="text-left p-3.5 rounded-2xl bg-emerald-50/70 hover:bg-emerald-50 border border-emerald-200 transition cursor-pointer">
                                <div class="text-[11px] font-bold text-emerald-700">লাইভ স্টোরফ্রন্ট পণ্য</div>
                                <div id="ccResLiveCount" class="text-2xl font-black text-emerald-900 font-mono mt-0.5">--</div>
                                <div id="ccResUnifiedSub" class="text-[10px] text-emerald-700/80 mt-0.5">মোট ইউনিফাইড: --</div>
                            </button>

                            <button type="button" onclick="window.ControlCenter.setEventFilter('NEW_PRODUCT')"
                                class="text-left p-3.5 rounded-2xl bg-blue-50/70 hover:bg-blue-50 border border-blue-200 transition cursor-pointer">
                                <div class="text-[11px] font-bold text-blue-700">নতুন পণ্য (সর্বশেষ স্ক্যান)</div>
                                <div id="ccResNewCount" class="text-2xl font-black text-blue-900 font-mono mt-0.5">0</div>
                                <div class="text-[10px] text-blue-700/80 mt-0.5">ফিল্টার করতে ক্লিক করুন</div>
                            </button>

                            <button type="button" onclick="window.ControlCenter.setEventFilter('STOCK_OUT')"
                                class="text-left p-3.5 rounded-2xl bg-rose-50/70 hover:bg-rose-50 border border-rose-200 transition cursor-pointer">
                                <div class="text-[11px] font-bold text-rose-700">স্টক আউট ইভেন্ট</div>
                                <div id="ccResOosCount" class="text-2xl font-black text-rose-900 font-mono mt-0.5">0</div>
                                <div class="text-[10px] text-rose-700/80 mt-0.5">স্টোরফ্রন্ট থেকে অটো-লুকানো</div>
                            </button>

                            <button type="button" onclick="window.ControlCenter.setEventFilter('PRICE_CHANGE')"
                                class="text-left p-3.5 rounded-2xl bg-amber-50/70 hover:bg-amber-50 border border-amber-200 transition cursor-pointer">
                                <div class="text-[11px] font-bold text-amber-800">দাম পরিবর্তন</div>
                                <div id="ccResPriceCount" class="text-2xl font-black text-amber-900 font-mono mt-0.5">0</div>
                                <div class="text-[10px] text-amber-800/80 mt-0.5">সর্বশেষ স্ক্যানে আপডেট</div>
                            </button>
                        </div>
                    </div>

                    <!-- Supplier Breakdown Table -->
                    <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <h3 class="text-sm font-extrabold text-slate-900 flex items-center space-x-2">
                                <i data-lucide="bar-chart-3" class="w-4 h-4 text-emerald-600"></i>
                                <span>সাপ্লায়ার ভিত্তিক ক্যাটালগ সারাংশ (MySQL Live)</span>
                            </h3>
                            <div id="ccScanTotalsSummary" class="text-xs font-bold text-slate-500">--</div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead>
                                    <tr class="border-b border-slate-100 text-[11px] text-slate-500 uppercase">
                                        <th class="py-2 pr-3 font-bold">সাপ্লায়ার</th>
                                        <th class="py-2 px-3 font-bold text-right">মোট ইউনিফাইড</th>
                                        <th class="py-2 px-3 font-bold text-right">লাইভ (স্টোরফ্রন্ট)</th>
                                        <th class="py-2 px-3 font-bold text-right">৳০ লুকানো</th>
                                        <th class="py-2 px-3 font-bold text-right">স্টক আউট</th>
                                        <th class="py-2 pl-3 font-bold text-right">গড় প্রফিট</th>
                                    </tr>
                                </thead>
                                <tbody id="ccSupplierBreakdownBody" class="divide-y divide-slate-100">
                                    <tr><td colspan="6" class="py-6 text-center text-slate-400">লোড হচ্ছে...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Scan Change Events Monitor -->
                    <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs space-y-4">
                        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 border-b border-slate-100 pb-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <i data-lucide="activity" class="w-4 h-4 text-brand-600"></i>
                                <h3 class="text-sm font-extrabold text-slate-900">পরিবর্তন তালিকা (Change Events)</h3>
                                <select id="ccScanRunSelect" onchange="window.ControlCenter && window.ControlCenter.loadScanMonitor()"
                                    class="px-2.5 py-1 bg-slate-50 border border-slate-200 rounded-lg text-xs font-bold text-slate-700">
                                    <option value="">সর্বশেষ স্ক্যান</option>
                                </select>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5" id="ccEventFilterPills">
                                <button type="button" onclick="window.ControlCenter.setEventFilter('all')" data-ef="all"
                                    class="cc-ef-btn px-2.5 py-1 rounded-lg text-[11px] font-bold bg-slate-900 text-white cursor-pointer">সব</button>
                                <button type="button" onclick="window.ControlCenter.setEventFilter('NEW_PRODUCT')" data-ef="NEW_PRODUCT"
                                    class="cc-ef-btn px-2.5 py-1 rounded-lg text-[11px] font-bold bg-slate-100 text-slate-700 cursor-pointer">নতুন পণ্য</button>
                                <button type="button" onclick="window.ControlCenter.setEventFilter('STOCK_OUT')" data-ef="STOCK_OUT"
                                    class="cc-ef-btn px-2.5 py-1 rounded-lg text-[11px] font-bold bg-slate-100 text-slate-700 cursor-pointer">স্টক আউট</button>
                                <button type="button" onclick="window.ControlCenter.setEventFilter('BACK_IN_STOCK')" data-ef="BACK_IN_STOCK"
                                    class="cc-ef-btn px-2.5 py-1 rounded-lg text-[11px] font-bold bg-slate-100 text-slate-700 cursor-pointer">স্টক ফেরত</button>
                                <button type="button" onclick="window.ControlCenter.setEventFilter('PRICE_CHANGE')" data-ef="PRICE_CHANGE"
                                    class="cc-ef-btn px-2.5 py-1 rounded-lg text-[11px] font-bold bg-slate-100 text-slate-700 cursor-pointer">দাম পরিবর্তন</button>
                            </div>
                        </div>

                        <div class="overflow-x-auto max-h-[420px] overflow-y-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="sticky top-0 bg-white">
                                    <tr class="border-b border-slate-100 text-[11px] text-slate-500 uppercase">
                                        <th class="py-2 pr-3 font-bold">ধরন</th>
                                        <th class="py-2 px-3 font-bold">পণ্য ও ক্যাটাগরি</th>
                                        <th class="py-2 px-3 font-bold">সাপ্লায়ার</th>
                                        <th class="py-2 px-3 font-bold">পূর্বের মান &rarr; নতুন মান</th>
                                        <th class="py-2 pl-3 font-bold text-right">সময়</th>
                                    </tr>
                                </thead>
                                <tbody id="ccScanEventsBody" class="divide-y divide-slate-100">
                                    <tr><td colspan="5" class="py-8 text-center text-slate-400">লোড হচ্ছে...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                </section>
