                <!-- TAB: VPS & AGENT STATUS (Core-VPS + ponnostack_store_agent Control Center) -->
                <section id="tabContentVpsStatus" class="space-y-5 hidden">

                    <!-- Header Bar -->
                    <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 border border-emerald-200 flex items-center justify-center">
                                    <i data-lucide="server" class="w-4 h-4"></i>
                                </span>
                                <h2 class="text-base font-extrabold text-slate-900">VPS ও এজেন্ট স্ট্যাটাস</h2>
                                <span id="ccCoreStateBadge" class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 border border-slate-200">যাচাই হচ্ছে...</span>
                            </div>
                            <p class="text-xs text-slate-500 mt-1">Core-VPS (:5050) ও PonnoStack Store Agent (:5070)-এর লাইভ হেলথ, অন/অফ টোগল ও সাপ্লায়ার মনিটর।</p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <!-- Auto Refresh Toggle -->
                            <button type="button" id="ccAutoRefreshToggle" onclick="window.ControlCenter && window.ControlCenter.toggleAutoRefresh()"
                                class="px-3 py-1.5 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl text-xs font-bold flex items-center space-x-1.5 transition cursor-pointer">
                                <span id="ccAutoRefreshDot" class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                <span id="ccAutoRefreshLabel">অটো রিফ্রেশ: চালু</span>
                            </button>

                            <button type="button" id="ccVpsRefreshBtn" onclick="window.ControlCenter && window.ControlCenter.loadVpsStatus(true)"
                                class="px-3.5 py-1.5 bg-white hover:bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 flex items-center space-x-1.5 transition shadow-2xs cursor-pointer">
                                <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
                                <span>রিফ্রেশ</span>
                            </button>
                        </div>
                    </div>

                    <!-- Top Telemetry KPI Strip -->
                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
                        <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-2xs">
                            <div class="text-[11px] font-bold text-slate-500 flex items-center justify-between">
                                <span>CPU ও তাপমাত্রা</span>
                                <i data-lucide="cpu" class="w-4 h-4 text-blue-500"></i>
                            </div>
                            <div id="ccCpuVal" class="text-2xl font-black text-slate-900 mt-1.5 font-mono">--%</div>
                            <div id="ccCoreMeta" class="text-[11px] text-slate-400 mt-1 truncate">লোড হচ্ছে...</div>
                        </div>

                        <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-2xs">
                            <div class="text-[11px] font-bold text-slate-500 flex items-center justify-between">
                                <span>RAM মেমোরি</span>
                                <i data-lucide="memory-stick" class="w-4 h-4 text-indigo-500"></i>
                            </div>
                            <div id="ccRamVal" class="text-2xl font-black text-slate-900 mt-1.5 font-mono">--%</div>
                            <div id="ccRamDetail" class="text-[11px] text-slate-400 mt-1 truncate">-- / -- GB</div>
                        </div>

                        <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-2xs">
                            <div class="text-[11px] font-bold text-slate-500 flex items-center justify-between">
                                <span>পাওয়ার ও ডিস্ক</span>
                                <i data-lucide="battery-charging" class="w-4 h-4 text-emerald-500"></i>
                            </div>
                            <div id="ccBatteryVal" class="text-2xl font-black text-slate-900 mt-1.5 font-mono">--%</div>
                            <div id="ccDiskDetail" class="text-[11px] text-slate-400 mt-1 truncate">Disk: --%</div>
                        </div>

                        <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-2xs">
                            <div class="text-[11px] font-bold text-slate-500 flex items-center justify-between">
                                <span>এজেন্ট আপটাইম</span>
                                <i data-lucide="clock" class="w-4 h-4 text-amber-500"></i>
                            </div>
                            <div id="ccUptimeVal" class="text-2xl font-black text-slate-900 mt-1.5 font-mono">--</div>
                            <div id="ccSchedulerVal" class="text-[11px] text-slate-400 mt-1 truncate">শিডিউলার লোড হচ্ছে...</div>
                        </div>
                    </div>

                    <!-- Store Agent Service Control Card (With Real ON/OFF Toggle Switch & Inline Loader) -->
                    <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs space-y-4">
                        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 border-b border-slate-100 pb-4">
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-sm font-extrabold text-slate-900">PonnoStack Store Agent (:5070)</h3>
                                    <span id="ccAgentStatusPill" class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600">যাচাই হচ্ছে...</span>
                                </div>
                                <p id="ccAgentDetailLine" class="text-xs text-slate-500">সার্ভিস তথ্য লোড হচ্ছে...</p>
                            </div>

                            <!-- ON/OFF Toggle Switch + Restart Button -->
                            <div class="flex flex-wrap items-center gap-3">
                                <div class="flex items-center space-x-2.5 px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200">
                                    <span id="ccAgentToggleText" class="text-xs font-extrabold text-slate-700">এজেন্ট চালু</span>
                                    <button type="button" role="switch" aria-checked="false" id="ccAgentToggleBtn"
                                        onclick="window.ControlCenter && window.ControlCenter.toggleAgentPower()"
                                        class="cc-agent-ctrl-btn relative inline-flex h-6 w-11 items-center rounded-full bg-slate-300 transition-colors duration-200 focus:outline-none cursor-pointer">
                                        <span id="ccAgentToggleKnob" class="inline-block h-4 w-4 transform rounded-full bg-white shadow transition-transform duration-200 translate-x-1"></span>
                                    </button>
                                </div>

                                <button type="button" id="ccAgentRestartBtn" onclick="window.ControlCenter && window.ControlCenter.controlAgent('restart')"
                                    class="cc-agent-ctrl-btn px-3.5 py-2 bg-amber-500 hover:bg-amber-600 text-white rounded-xl text-xs font-extrabold flex items-center space-x-1.5 transition cursor-pointer shadow-2xs">
                                    <i data-lucide="rotate-cw" class="w-3.5 h-3.5"></i>
                                    <span>রিস্টার্ট</span>
                                </button>
                            </div>
                        </div>

                        <!-- Live Action Progress Banner (Shown while Starting / Stopping / Restarting) -->
                        <div id="ccAgentActionBanner" class="hidden rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-xs text-blue-900 flex items-center space-x-3">
                            <svg class="animate-spin w-4 h-4 text-blue-600 shrink-0" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                            </svg>
                            <span id="ccAgentActionText" class="font-bold">কমান্ড প্রক্রিয়াকরণ হচ্ছে...</span>
                        </div>

                        <!-- Core-VPS Registered Services Table -->
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead>
                                    <tr class="border-b border-slate-100 text-[11px] text-slate-500 uppercase">
                                        <th class="py-2 pr-3 font-bold">Core-VPS সার্ভিস</th>
                                        <th class="py-2 px-3 font-bold">পোর্ট</th>
                                        <th class="py-2 px-3 font-bold">স্ট্যাটাস</th>
                                        <th class="py-2 px-3 font-bold">ভার্সন</th>
                                        <th class="py-2 pl-3 font-bold text-right">RAM / PID</th>
                                    </tr>
                                </thead>
                                <tbody id="ccServicesTableBody" class="divide-y divide-slate-100">
                                    <tr><td colspan="5" class="py-6 text-center text-slate-400">লোড হচ্ছে...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Connected 3 Suppliers & Scheduler Grid -->
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                        <div class="lg:col-span-2 bg-white border border-slate-200 rounded-2xl p-5 shadow-xs space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-sm font-extrabold text-slate-900 flex items-center space-x-2">
                                    <i data-lucide="plug-zap" class="w-4 h-4 text-brand-600"></i>
                                    <span>যুক্ত সাপ্লায়ারসমূহ (৩টি লকড সাপ্লায়ার)</span>
                                </h3>
                                <span id="ccCatalogSummaryPill" class="px-2.5 py-0.5 rounded-lg bg-slate-100 text-[11px] font-bold text-slate-700">--</span>
                            </div>
                            <div id="ccSuppliersGrid" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div class="col-span-full py-6 text-center text-xs text-slate-400">লোড হচ্ছে...</div>
                            </div>
                        </div>

                        <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs space-y-3">
                            <h3 class="text-sm font-extrabold text-slate-900 flex items-center space-x-2">
                                <i data-lucide="calendar-clock" class="w-4 h-4 text-indigo-600"></i>
                                <span>দৈনিক অটো-রিস্ক্যান শিডিউলার</span>
                            </h3>
                            <div id="ccSchedulerBox" class="space-y-2 text-xs text-slate-600">
                                <div class="py-4 text-center text-slate-400">লোড হচ্ছে...</div>
                            </div>
                        </div>
                    </div>

                </section>
