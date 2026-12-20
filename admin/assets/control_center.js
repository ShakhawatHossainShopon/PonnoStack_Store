/**
 * Raw Vanilla JS Control Center v2:
 *  1) VPS & Agent Status — real ON/OFF toggle switch, live settlement polling, auto-refresh, accurate telemetry
 *  2) Run Scan & Change Monitor — scope picker, real-time % progress bar, 5-step pipeline, live timer, Stop button, rich results
 */

(function () {
    'use strict';

    const state = {
        selectedScope: 'all',
        eventFilter: 'all',
        pollTimer: null,
        clockTimer: null,
        vpsAutoTimer: null,
        vpsAutoRefresh: true,
        agentOnline: false,
        agentBusy: false,
        wasRunning: false,
        scanStartedMs: null,
    };

    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function fmtUptime(sec) {
        const s = Math.max(0, parseInt(sec || 0, 10));
        const d = Math.floor(s / 86400);
        const h = Math.floor((s % 86400) / 3600);
        const m = Math.floor((s % 3600) / 60);
        if (d > 0) return `${d}d ${h}h ${m}m`;
        if (h > 0) return `${h}h ${m}m`;
        return `${m}m ${s % 60}s`;
    }

    function fmtMMSS(sec) {
        const s = Math.max(0, parseInt(sec || 0, 10));
        const m = Math.floor(s / 60);
        const r = s % 60;
        return `${String(m).padStart(2, '0')}:${String(r).padStart(2, '0')}`;
    }

    async function fetchJson(url, opts) {
        const res = await fetch(url, opts || { headers: { Accept: 'application/json' } });
        const data = await res.json();
        return { ok: res.ok, status: res.status, data };
    }

    function setAgentToggleVisual(isOnline) {
        state.agentOnline = !!isOnline;
        const btn = document.getElementById('ccAgentToggleBtn');
        const knob = document.getElementById('ccAgentToggleKnob');
        const lbl = document.getElementById('ccAgentToggleText');
        if (!btn || !knob || !lbl) return;

        btn.setAttribute('aria-checked', isOnline ? 'true' : 'false');
        if (isOnline) {
            btn.classList.remove('bg-slate-300');
            btn.classList.add('bg-emerald-500');
            knob.classList.remove('translate-x-1');
            knob.classList.add('translate-x-6');
            lbl.textContent = 'এজেন্ট চালু (ON)';
            lbl.className = 'text-xs font-extrabold text-emerald-700';
        } else {
            btn.classList.remove('bg-emerald-500');
            btn.classList.add('bg-slate-300');
            knob.classList.remove('translate-x-6');
            knob.classList.add('translate-x-1');
            lbl.textContent = 'এজেন্ট বন্ধ (OFF)';
            lbl.className = 'text-xs font-extrabold text-rose-600';
        }
    }

    function setAgentActionBanner(visible, text) {
        const el = document.getElementById('ccAgentActionBanner');
        const tx = document.getElementById('ccAgentActionText');
        if (!el || !tx) return;
        if (visible) {
            tx.textContent = text || 'প্রক্রিয়াকরণ হচ্ছে...';
            el.classList.remove('hidden');
        } else {
            el.classList.add('hidden');
        }
    }

    // =========================================================================
    // 1. VPS & AGENT STATUS
    // =========================================================================
    function startVpsAutoRefresh() {
        if (state.vpsAutoTimer) clearInterval(state.vpsAutoTimer);
        if (!state.vpsAutoRefresh) return;
        state.vpsAutoTimer = setInterval(() => {
            const tabEl = document.getElementById('tabContentVpsStatus');
            if (tabEl && !tabEl.classList.contains('hidden') && !state.agentBusy) {
                loadVpsStatus(false);
            }
        }, 10000);
    }

    function toggleAutoRefresh() {
        state.vpsAutoRefresh = !state.vpsAutoRefresh;
        const btn = document.getElementById('ccAutoRefreshToggle');
        const dot = document.getElementById('ccAutoRefreshDot');
        const lbl = document.getElementById('ccAutoRefreshLabel');
        if (state.vpsAutoRefresh) {
            if (btn) btn.className = 'px-3 py-1.5 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl text-xs font-bold flex items-center space-x-1.5 transition cursor-pointer';
            if (dot) dot.className = 'w-2 h-2 rounded-full bg-emerald-500 animate-pulse';
            if (lbl) lbl.textContent = 'অটো রিফ্রেশ: চালু';
            startVpsAutoRefresh();
        } else {
            if (btn) btn.className = 'px-3 py-1.5 bg-slate-100 border border-slate-200 text-slate-600 rounded-xl text-xs font-bold flex items-center space-x-1.5 transition cursor-pointer';
            if (dot) dot.className = 'w-2 h-2 rounded-full bg-slate-400';
            if (lbl) lbl.textContent = 'অটো রিফ্রেশ: বন্ধ';
            if (state.vpsAutoTimer) clearInterval(state.vpsAutoTimer);
        }
    }

    async function loadVpsStatus(showNotice) {
        const refBtn = document.getElementById('ccVpsRefreshBtn');
        if (showNotice && refBtn) {
            refBtn.disabled = true;
            refBtn.classList.add('opacity-60');
        }
        try {
            const { data } = await fetchJson('../api/vps_status.php');
            if (!data || !data.ok) return null;

            const core = data.core_vps || {};
            const agent = data.agent || {};
            const health = core.system_health || {};
            const power = core.power || {};

            // Core state pill
            const badge = document.getElementById('ccCoreStateBadge');
            if (badge) {
                if (core.online) {
                    badge.className = 'px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200';
                    badge.textContent = `ONLINE · v${core.version || '1.1.0'} (${core.services_running || 0}/${core.services_total || 0})`;
                } else {
                    badge.className = 'px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200';
                    badge.textContent = 'Core-VPS OFFLINE';
                }
            }

            // KPIs
            const cpuEl = document.getElementById('ccCpuVal');
            if (cpuEl) {
                const cpu = health.cpu_percent ?? power.cpu_percent;
                const temp = health.cpu_temp_c !== undefined ? ` · ${Number(health.cpu_temp_c).toFixed(0)}°C` : '';
                cpuEl.textContent = cpu !== undefined ? `${Number(cpu).toFixed(1)}%${temp}` : '--%';
            }
            const coreMeta = document.getElementById('ccCoreMeta');
            if (coreMeta) {
                const wifi = health.wifi_ssid ? `${health.wifi_ssid} (${health.net_latency_ms ?? '-'}ms)` : (core.lan_ip || '127.0.0.1');
                coreMeta.textContent = `${wifi} · ${core.vps_mode || 'ACTIVE'}`;
            }

            const ramEl = document.getElementById('ccRamVal');
            if (ramEl) ramEl.textContent = health.ram_percent !== undefined ? `${Number(health.ram_percent).toFixed(1)}%` : '--%';
            const ramDetail = document.getElementById('ccRamDetail');
            if (ramDetail) {
                const used = health.ram_used_gb !== undefined ? Number(health.ram_used_gb).toFixed(2) : '--';
                const total = health.ram_total_gb !== undefined ? Number(health.ram_total_gb).toFixed(2) : '--';
                ramDetail.textContent = `${used} / ${total} GB ব্যবহৃত`;
            }

            const batEl = document.getElementById('ccBatteryVal');
            if (batEl) {
                const pct = power.battery_percent !== undefined ? `${power.battery_percent}%` : '--%';
                const ac = (power.ac_online !== undefined ? power.ac_online : power.ac_plugged);
                batEl.textContent = `${pct} ${ac ? '⚡ AC' : '🔋 Bat'}`;
            }
            const diskDetail = document.getElementById('ccDiskDetail');
            if (diskDetail) {
                const dPct = health.disk_c_percent ?? health.disk_percent;
                const dFree = health.disk_c_free_gb !== undefined ? ` (${Number(health.disk_c_free_gb).toFixed(0)} GB ফ্রি)` : '';
                diskDetail.textContent = `Disk C: ${dPct !== undefined ? Number(dPct).toFixed(1) + '%' : '--%'}${dFree}`;
            }

            const storeSvc = core.store_agent_service || {};
            const info = agent.info || {};
            const isAgentUp = !!(agent.online || (storeSvc.runtime_status || '').toUpperCase() === 'RUNNING');
            setAgentToggleVisual(isAgentUp);

            const upEl = document.getElementById('ccUptimeVal');
            if (upEl) upEl.textContent = isAgentUp ? fmtUptime(info.uptime_seconds || storeSvc.uptime_seconds || 0) : 'বন্ধ (OFF)';

            const sched = agent.scheduler || {};
            const schedVal = document.getElementById('ccSchedulerVal');
            if (schedVal) {
                const hh = String(sched.hour_bdt ?? sched.hour ?? 11).padStart(2, '0');
                const mm = String(sched.minute_bdt ?? sched.minute ?? 0).padStart(2, '0');
                schedVal.textContent = sched.enabled ? `প্রতিদিন ${hh}:${mm} BDT` : (isAgentUp ? 'শিডিউলার বন্ধ' : 'এজেন্ট বন্ধ আছে');
            }

            // Agent status card
            const agPill = document.getElementById('ccAgentStatusPill');
            if (agPill) {
                if (isAgentUp) {
                    agPill.className = 'px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200';
                    agPill.textContent = `● RUNNING · v${info.version || storeSvc.version || '1.1.0'}`;
                } else {
                    agPill.className = 'px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200';
                    agPill.textContent = '● STOPPED (বন্ধ)';
                }
            }
            const agDetail = document.getElementById('ccAgentDetailLine');
            if (agDetail) {
                agDetail.textContent = isAgentUp
                    ? `Endpoint: ${data.endpoints?.agent_base_url || 'http://127.0.0.1:5070'} · PID: ${info.pid || storeSvc.pid || '--'} · RAM: ${(info.ram_mb || storeSvc.ram_mb) ? Number(info.ram_mb || storeSvc.ram_mb).toFixed(1) + ' MB' : '--'}`
                    : `এজেন্ট বর্তমানে বন্ধ আছে। উপরের টোগল সুইচ অন করলে সাথে সাথে চালু হবে।`;
            }

            // Services table
            const tbody = document.getElementById('ccServicesTableBody');
            if (tbody) {
                const svcs = Array.isArray(core.services) ? core.services : [];
                if (!svcs.length) {
                    tbody.innerHTML = '<tr><td colspan="5" class="py-5 text-center text-slate-400">Core-VPS থেকে সার্ভিস তথ্য পাওয়া যায়নি।</td></tr>';
                } else {
                    tbody.innerHTML = svcs.map(s => {
                        const isRun = (s.runtime_status || '').toUpperCase() === 'RUNNING';
                        const pill = isRun
                            ? '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">● RUNNING</span>'
                            : `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">● ${esc(s.runtime_status || 'STOPPED')}</span>`;
                        return `
                            <tr class="hover:bg-slate-50/60">
                                <td class="py-2.5 pr-3 font-bold text-slate-900">${esc(s.display_name || s.service_id)}</td>
                                <td class="py-2.5 px-3 font-mono text-slate-600">:${esc(s.local_port || '--')}</td>
                                <td class="py-2.5 px-3">${pill}</td>
                                <td class="py-2.5 px-3 font-mono text-slate-500">v${esc(s.version || '--')}</td>
                                <td class="py-2.5 pl-3 text-right font-mono text-slate-600">${s.ram_mb ? Number(s.ram_mb).toFixed(1) + ' MB' : '—'} · PID ${esc(s.pid || '—')}</td>
                            </tr>`;
                    }).join('');
                }
            }

            // Suppliers grid
            const supGrid = document.getElementById('ccSuppliersGrid');
            const totalsPill = document.getElementById('ccCatalogSummaryPill');
            if (totalsPill && agent.catalog_totals) {
                const ct = agent.catalog_totals;
                totalsPill.textContent = `লাইভ ${ct.live_products ?? 0} · মোট ${ct.unified_products ?? 0} · ক্যাটাগরি ${ct.unified_categories ?? 0}`;
            }
            if (supGrid) {
                const sups = Array.isArray(agent.suppliers) ? agent.suppliers : [];
                if (!sups.length) {
                    supGrid.innerHTML = `<div class="col-span-full py-6 text-center text-xs text-slate-400">${isAgentUp ? 'সাপ্লায়ার তথ্য পাওয়া যায়নি।' : 'এজেন্ট বন্ধ আছে — চালু করলে ৩টি সাপ্লায়ারের স্ট্যাটাস দেখাবে।'}</div>`;
                } else {
                    supGrid.innerHTML = sups.map(sp => {
                        const st = String(sp.last_status || sp.status || 'OK').toUpperCase();
                        const ok = st !== 'ERROR';
                        return `
                            <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/70 space-y-1.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-extrabold text-xs text-slate-900 truncate">${esc(sp.supplier_name || sp.name || sp.supplier_id)}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${ok ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'}">${ok ? 'সক্রিয়' : 'ত্রুটি'}</span>
                                </div>
                                <div class="text-[11px] text-slate-500 font-mono">${esc(sp.fetch_mode || sp.mode || 'API/SCRAPER')}</div>
                                <div class="text-[11px] font-bold text-slate-700">র-পণ্য: ${esc(sp.products_count ?? 0)} টি · ক্যাটাগরি: ${esc(sp.categories_count ?? 0)}</div>
                            </div>`;
                    }).join('');
                }
            }

            // Scheduler box
            const schedBox = document.getElementById('ccSchedulerBox');
            if (schedBox) {
                const lastMysql = data.latest_mysql_scan;
                const hh = String(sched.hour_bdt ?? sched.hour ?? 11).padStart(2, '0');
                const mm = String(sched.minute_bdt ?? sched.minute ?? 0).padStart(2, '0');
                const nextRun = sched.next_run_iso ? sched.next_run_iso.replace('T', ' ').slice(0, 19) : '';
                schedBox.innerHTML = `
                    <div class="p-3 rounded-xl bg-indigo-50/70 border border-indigo-100 space-y-1">
                        <div class="font-bold text-indigo-900">অটো শিডিউলার: ${sched.enabled ? 'চালু (Active)' : 'বন্ধ'}</div>
                        <div class="text-[11px] text-indigo-700">প্রতিদিন ${hh}:${mm} (${esc(sched.timezone || 'Asia/Dhaka')})</div>
                        ${nextRun ? `<div class="text-[11px] text-indigo-600 font-mono">পরবর্তী: ${esc(nextRun)}</div>` : ''}
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                        <div class="font-bold text-slate-800">সর্বশেষ ডাটাবেস স্ক্যান</div>
                        <div class="text-[11px] text-slate-500">${lastMysql ? `Run #${lastMysql.id} · ${esc(lastMysql.created_at)} (${lastMysql.unified_products_count} টি পণ্য)` : 'এখনও কোনো স্ক্যান রেকর্ড নেই'}</div>
                    </div>`;
            }

            if (showNotice && window.Toast) {
                window.Toast.success('VPS ও এজেন্ট স্ট্যাটাস আপডেট হয়েছে।');
            }
            startVpsAutoRefresh();
            if (window.lucide) lucide.createIcons();
            return data;
        } catch (err) {
            console.error('loadVpsStatus error:', err);
            return null;
        } finally {
            if (refBtn) {
                refBtn.disabled = false;
                refBtn.classList.remove('opacity-60');
            }
        }
    }

    function toggleAgentPower() {
        if (state.agentBusy) return;
        const nextAction = state.agentOnline ? 'stop' : 'start';
        controlAgent(nextAction);
    }

    async function controlAgent(action) {
        if (state.agentBusy) return;
        state.agentBusy = true;
        const labels = {
            start: 'PonnoStack Store Agent চালু হচ্ছে... অনুগ্রহ করে কয়েক সেকেন্ড অপেক্ষা করুন।',
            stop: 'PonnoStack Store Agent বন্ধ করা হচ্ছে...',
            restart: 'PonnoStack Store Agent রিস্টার্ট হচ্ছে... অনুগ্রহ করে কয়েক সেকেন্ড অপেক্ষা করুন।',
        };
        setAgentActionBanner(true, labels[action] || 'প্রক্রিয়াকরণ হচ্ছে...');
        document.querySelectorAll('.cc-agent-ctrl-btn').forEach(b => {
            b.disabled = true;
            b.classList.add('opacity-60', 'cursor-wait');
        });

        try {
            const { data } = await fetchJson('../api/vps_status.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ action, service_id: 'ponnostack_store_agent' }),
            });

            if (!data || !data.ok) {
                if (window.Toast) window.Toast.error((data && data.error) || 'কমান্ড ব্যর্থ হয়েছে।');
                return;
            }

            // Wait and poll until desired state actually settles (up to 10 tries x 1s)
            const expectOnline = (action === 'start' || action === 'restart');
            for (let i = 0; i < 10; i++) {
                await new Promise(r => setTimeout(r, 1000));
                const snap = await loadVpsStatus(false);
                const nowUp = !!(snap && snap.agent && snap.agent.online);
                if (nowUp === expectOnline) {
                    break;
                }
            }

            if (window.Toast) {
                const msg = action === 'stop'
                    ? 'Store Agent সফলভাবে বন্ধ হয়েছে (STOPPED)।'
                    : (action === 'restart' ? 'Store Agent সফলভাবে রিস্টার্ট হয়েছে (RUNNING)!' : 'Store Agent সফলভাবে চালু হয়েছে (RUNNING)!');
                window.Toast.success(msg);
            }
        } catch (err) {
            if (window.Toast) window.Toast.error('Core-VPS যোগাযোগে সমস্যা হয়েছে।');
        } finally {
            state.agentBusy = false;
            setAgentActionBanner(false);
            document.querySelectorAll('.cc-agent-ctrl-btn').forEach(b => {
                b.disabled = false;
                b.classList.remove('opacity-60', 'cursor-wait');
            });
            await loadVpsStatus(false);
        }
    }

    // =========================================================================
    // 2. RUN SCAN & CHANGE MONITOR (REAL-TIME PROGRESS + STEPS + TIMER + STOP)
    // =========================================================================
    function selectScope(scope) {
        state.selectedScope = scope;
        document.querySelectorAll('.cc-scope-pill').forEach(btn => {
            const active = btn.getAttribute('data-scope') === scope;
            btn.className = active
                ? 'cc-scope-pill px-3 py-1.5 rounded-xl text-xs font-extrabold bg-slate-900 text-white cursor-pointer transition'
                : 'cc-scope-pill px-3 py-1.5 rounded-xl text-xs font-bold bg-white text-slate-700 border border-slate-200 hover:border-brand-400 cursor-pointer transition';
        });
    }

    function startLocalClock(startedAtIso, elapsedFallback) {
        if (state.clockTimer) clearInterval(state.clockTimer);
        let baseMs = startedAtIso ? Date.parse(startedAtIso) : NaN;
        if (isNaN(baseMs)) {
            baseMs = Date.now() - ((parseInt(elapsedFallback || 0, 10)) * 1000);
        }
        state.scanStartedMs = baseMs;
        const tick = () => {
            const el = document.getElementById('ccScanTimerBadge');
            if (!el || !state.scanStartedMs) return;
            const sec = Math.max(0, Math.floor((Date.now() - state.scanStartedMs) / 1000));
            el.textContent = fmtMMSS(sec);
        };
        tick();
        state.clockTimer = setInterval(tick, 1000);
    }

    function stopLocalClock() {
        if (state.clockTimer) {
            clearInterval(state.clockTimer);
            state.clockTimer = null;
        }
    }

    function renderScanSteps(steps) {
        const grid = document.getElementById('ccScanStepsGrid');
        if (!grid) return;
        const list = (Array.isArray(steps) && steps.length) ? steps : [
            { key: 'dropshipping_bd', label: 'DropshippingBD', status: 'pending', detail: 'অপেক্ষমান...' },
            { key: 'shopbase_bd', label: 'ShopBase BD', status: 'pending', detail: 'অপেক্ষমান...' },
            { key: 'dropify_bd', label: 'DropifyBD', status: 'pending', detail: 'অপেক্ষমান...' },
            { key: 'merge_hd', label: 'মার্জ ও HD ছবি', status: 'pending', detail: 'অপেক্ষমান...' },
            { key: 'mysql_sync', label: 'MySQL সিঙ্ক', status: 'pending', detail: 'অপেক্ষমান...' },
        ];

        const styles = {
            running: { box: 'border-amber-400 bg-amber-50/90', icon: '⏳', tag: 'text-amber-800' },
            done: { box: 'border-emerald-300 bg-emerald-50/80', icon: '✅', tag: 'text-emerald-800' },
            cached: { box: 'border-blue-200 bg-blue-50/70', icon: '💾', tag: 'text-blue-700' },
            error: { box: 'border-rose-300 bg-rose-50/80', icon: '❌', tag: 'text-rose-700' },
            pending: { box: 'border-slate-200 bg-white', icon: '○', tag: 'text-slate-500' },
        };

        grid.innerHTML = list.map(st => {
            const c = styles[st.status] || styles.pending;
            return `
                <div class="p-2.5 rounded-xl border ${c.box} transition">
                    <div class="flex items-center justify-between gap-1 text-[11px] font-extrabold text-slate-900">
                        <span class="truncate">${esc(st.label)}</span>
                        <span class="shrink-0">${c.icon}</span>
                    </div>
                    <div class="text-[10px] mt-1 font-semibold ${c.tag} truncate" title="${esc(st.detail)}">${esc(st.detail)}</div>
                </div>`;
        }).join('');
    }

    function renderScanUI(statusObj, latestRun, agentOnline) {
        const chip = document.getElementById('ccScanAgentChip');
        const progBox = document.getElementById('ccScanProgressBox');
        const banner = document.getElementById('ccScanBanner');
        const btnStart = document.getElementById('ccBtnStartScan');
        const btnStartTxt = document.getElementById('ccBtnStartScanText');
        const btnStop = document.getElementById('ccBtnStopScan');

        if (chip) {
            if (!agentOnline) {
                chip.className = 'px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200';
                chip.textContent = '● এজেন্ট বন্ধ';
            } else if (statusObj && statusObj.running) {
                chip.className = 'px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800 border border-amber-300 animate-pulse';
                chip.textContent = '● স্ক্যান চলছে';
            } else {
                chip.className = 'px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200';
                chip.textContent = '● এজেন্ট প্রস্তুত';
            }
        }

        const isRunning = !!(agentOnline && statusObj && statusObj.running);

        if (btnStart && btnStartTxt) {
            btnStart.disabled = isRunning || !agentOnline;
            btnStart.classList.toggle('opacity-60', isRunning || !agentOnline);
            btnStart.classList.toggle('cursor-not-allowed', isRunning || !agentOnline);
            btnStartTxt.textContent = isRunning ? 'স্ক্যান চলছে...' : 'স্ক্যান শুরু করুন';
        }
        if (btnStop) {
            btnStop.classList.toggle('hidden', !isRunning);
        }

        if (isRunning) {
            if (progBox) progBox.classList.remove('hidden');
            if (banner) banner.classList.add('hidden');
            const pct = Math.max(5, Math.min(99, parseInt(statusObj.progress_pct || 5, 10)));
            const bar = document.getElementById('ccScanProgressBar');
            const pctBadge = document.getElementById('ccScanPctBadge');
            const titleEl = document.getElementById('ccScanStageTitle');
            const subEl = document.getElementById('ccScanStageSub');
            if (bar) bar.style.width = `${pct}%`;
            if (pctBadge) pctBadge.textContent = `${pct}%`;
            if (titleEl) titleEl.textContent = statusObj.stage_label || `লাইভ স্ক্যান চলছে (${statusObj.scope || 'all'})...`;
            if (subEl) subEl.textContent = `স্কোপ: ${statusObj.scope || 'all'} · রিয়েল-টাইম আপডেট হচ্ছে...`;
            renderScanSteps(statusObj.steps);
            if (!state.clockTimer) {
                startLocalClock(statusObj.started_at, statusObj.elapsed_sec);
            }
            return;
        }

        // Not running
        stopLocalClock();
        if (progBox) progBox.classList.add('hidden');
        if (!banner) return;
        banner.classList.remove('hidden');

        if (!agentOnline) {
            banner.className = 'rounded-2xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2';
            banner.innerHTML = `
                <div>
                    <div class="font-extrabold">⚠ PonnoStack Store Agent (:5070) বন্ধ আছে</div>
                    <div class="mt-0.5">স্ক্যান চালাতে আগে "VPS ও এজেন্ট স্ট্যাটাস" ট্যাব থেকে এজেন্ট টোগল সুইচ চালু করুন।</div>
                </div>
                <button type="button" onclick="switchTab('vpsStatus')" class="px-3.5 py-1.5 bg-rose-600 hover:bg-rose-700 text-white font-bold rounded-xl text-xs cursor-pointer shrink-0">এজেন্ট চালু করুন &rarr;</button>`;
            return;
        }

        if (statusObj && statusObj.cancelled) {
            banner.className = 'rounded-2xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900';
            banner.innerHTML = `<div class="font-extrabold">⏹ সর্বশেষ স্ক্যান ইউজার বন্ধ করেছেন (Cancelled)</div><div class="mt-0.5">আগের MySQL ক্যাটালগ সম্পূর্ণ নিরাপদ আছে। যেকোনো সময় আবার স্ক্যান শুরু করতে পারবেন।</div>`;
            return;
        }

        if (statusObj && statusObj.ok === false && statusObj.error) {
            banner.className = 'rounded-2xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800';
            banner.innerHTML = `<div class="font-extrabold">❌ সর্বশেষ স্ক্যানে ত্রুটি হয়েছে</div><div class="mt-1 font-mono">${esc(statusObj.error)}</div>`;
            return;
        }

        if (latestRun) {
            const elapsedTxt = (statusObj && statusObj.elapsed_sec) ? ` · সময়: ${fmtMMSS(statusObj.elapsed_sec)}` : '';
            banner.className = 'rounded-2xl border border-emerald-200 bg-emerald-50/80 p-4 text-xs text-emerald-900 flex flex-col sm:flex-row sm:items-center justify-between gap-2';
            banner.innerHTML = `
                <div>
                    <div class="font-extrabold flex flex-wrap items-center gap-1.5">
                        <span>✅ সর্বশেষ স্ক্যান সফলভাবে সম্পন্ন হয়েছে</span>
                        <span class="px-2 py-0.5 rounded-md bg-emerald-600 text-white text-[10px] font-mono">Run #${esc(latestRun.id)}</span>
                        ${elapsedTxt ? `<span class="px-2 py-0.5 rounded-md bg-white border border-emerald-200 text-emerald-800 text-[10px] font-mono">${esc(elapsedTxt.replace(' · ', ''))}</span>` : ''}
                    </div>
                    <div class="text-[11px] text-emerald-800 mt-1">
                        সময়: <strong>${esc(latestRun.created_at)}</strong> · স্কোপ: <strong>${esc(latestRun.scope)}</strong> ·
                        র-পণ্য: <strong>${esc(latestRun.raw_products_count)}</strong> &rarr; ইউনিফাইড: <strong>${esc(latestRun.unified_products_count)}</strong>
                    </div>
                </div>
                <span class="px-3 py-1 rounded-xl bg-white border border-emerald-200 text-emerald-700 font-black text-[11px] shrink-0">১০০% সম্পন্ন</span>`;
            return;
        }

        banner.className = 'rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs text-slate-600';
        banner.textContent = 'এখনও কোনো স্ক্যান চালানো হয়নি। উপরের "স্ক্যান শুরু করুন" বাটনে ক্লিক করুন।';
    }

    async function pollScanStatus() {
        try {
            const { data } = await fetchJson('../api/run_scan.php?action=status');
            if (!data || !data.ok) return;
            const running = !!(data.agent_online !== false && data.status && data.status.running);
            renderScanUI(data.status, data.latest_run, data.agent_online !== false);

            if (running) {
                state.wasRunning = true;
                if (!state.pollTimer) {
                    state.pollTimer = setInterval(pollScanStatus, 1800);
                }
            } else {
                if (state.pollTimer) {
                    clearInterval(state.pollTimer);
                    state.pollTimer = null;
                }
                if (state.wasRunning) {
                    state.wasRunning = false;
                    if (data.status && data.status.cancelled) {
                        if (window.Toast) window.Toast.warning('স্ক্যানটি বন্ধ করা হয়েছে।');
                    } else if (data.status && data.status.ok === false) {
                        if (window.Toast) window.Toast.error('স্ক্যানে ত্রুটি হয়েছে।');
                    } else {
                        if (window.Toast) window.Toast.success('সাপ্লায়ার স্ক্যান ও MySQL সিঙ্ক ১০০% সম্পন্ন হয়েছে!');
                    }
                    await loadScanMonitor(false);
                    if (typeof window.loadProducts === 'function') window.loadProducts();
                    if (typeof window.loadCategories === 'function') window.loadCategories();
                }
            }
        } catch (err) {
            console.error('pollScanStatus error:', err);
        }
    }

    async function startSelectedScan() {
        await startScan(state.selectedScope || 'all');
    }

    async function startScan(supplier) {
        const btnStart = document.getElementById('ccBtnStartScan');
        const btnStartTxt = document.getElementById('ccBtnStartScanText');
        if (btnStart) btnStart.disabled = true;
        if (btnStartTxt) btnStartTxt.textContent = 'শুরু হচ্ছে...';

        // Optimistic immediate progress panel so user gets instant feedback
        renderScanUI({
            running: true,
            scope: supplier,
            progress_pct: 5,
            stage_label: `স্ক্যান শুরু হচ্ছে (${supplier})...`,
            steps: [],
        }, null, true);

        try {
            const { data } = await fetchJson('../api/run_scan.php?action=start', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ supplier }),
            });
            if (data && (data.ok || data.started || data.already_running)) {
                state.wasRunning = true;
                if (window.Toast) window.Toast.info(`লাইভ স্ক্যান শুরু হয়েছে (${supplier})!`);
                await pollScanStatus();
            } else {
                if (window.Toast) window.Toast.error((data && (data.error || data.message)) || 'স্ক্যান শুরু করা যায়নি।');
                await pollScanStatus();
            }
        } catch (err) {
            if (window.Toast) window.Toast.error('স্ক্যান এজেন্টে সংযোগ করা যায়নি।');
            await pollScanStatus();
        }
    }

    async function stopScan() {
        const btnStop = document.getElementById('ccBtnStopScan');
        const btnStopTxt = document.getElementById('ccBtnStopScanText');
        if (btnStop) btnStop.disabled = true;
        if (btnStopTxt) btnStopTxt.textContent = 'বন্ধ হচ্ছে...';
        try {
            const { data } = await fetchJson('../api/run_scan.php?action=stop', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({}),
            });
            if (data && data.ok) {
                if (window.Toast) window.Toast.warning(data.message || 'স্ক্যান বন্ধের নির্দেশ পাঠানো হয়েছে।');
            } else {
                if (window.Toast) window.Toast.error((data && data.error) || 'স্ক্যান বন্ধ করা যায়নি।');
            }
            await pollScanStatus();
        } catch (err) {
            if (window.Toast) window.Toast.error('এজেন্টের সাথে যোগাযোগ ব্যর্থ।');
        } finally {
            if (btnStop) btnStop.disabled = false;
            if (btnStopTxt) btnStopTxt.textContent = 'স্ক্যান বন্ধ করুন';
        }
    }

    function setEventFilter(ef) {
        state.eventFilter = ef;
        document.querySelectorAll('.cc-ef-btn').forEach(btn => {
            const active = btn.getAttribute('data-ef') === ef;
            btn.className = active
                ? 'cc-ef-btn px-2.5 py-1 rounded-lg text-[11px] font-bold bg-slate-900 text-white cursor-pointer'
                : 'cc-ef-btn px-2.5 py-1 rounded-lg text-[11px] font-bold bg-slate-100 text-slate-700 hover:bg-slate-200 cursor-pointer';
        });
        loadScanMonitor(false);
    }

    async function loadScanMonitor(showNotice) {
        await pollScanStatus();
        try {
            const runSelect = document.getElementById('ccScanRunSelect');
            const selectedRun = runSelect ? runSelect.value : '';
            const qs = new URLSearchParams({ event_type: state.eventFilter });
            if (selectedRun) qs.set('run_id', selectedRun);

            const { data } = await fetchJson(`../api/scan_monitor.php?${qs.toString()}`);
            if (!data || !data.ok) return;

            if (runSelect && Array.isArray(data.runs)) {
                const prev = runSelect.value;
                runSelect.innerHTML = data.runs.map(r =>
                    `<option value="${r.id}">Run #${r.id} · ${esc(r.scope)} (${esc(r.created_at)})</option>`
                ).join('') || '<option value="">কোনো স্ক্যান নেই</option>';
                if (prev && data.runs.some(r => String(r.id) === String(prev))) {
                    runSelect.value = prev;
                }
            }

            // Update visual Result KPI Cards
            const ct = data.catalog_totals || {};
            const lr = data.latest_run || {};
            const setTxt = (id, val) => { const e = document.getElementById(id); if (e) e.textContent = val; };
            setTxt('ccResLiveCount', ct.live_products ?? 0);
            setTxt('ccResUnifiedSub', `মোট ইউনিফাইড: ${ct.total_products ?? 0} · ক্যাটাগরি: ${ct.unified_categories ?? 0}`);
            setTxt('ccResNewCount', lr.new_products_count ?? 0);
            setTxt('ccResOosCount', lr.stock_out_events_count ?? 0);
            setTxt('ccResPriceCount', lr.price_changes_count ?? 0);

            const totalsEl = document.getElementById('ccScanTotalsSummary');
            if (totalsEl) {
                totalsEl.textContent = `মোট ${ct.total_products || 0} · লাইভ ${ct.live_products || 0} · ৳০ লুকানো ${ct.hidden_zero_price || 0} · স্টক আউট ${ct.out_of_stock || 0}`;
            }

            // Supplier breakdown table
            const supBody = document.getElementById('ccSupplierBreakdownBody');
            if (supBody) {
                const rows = Array.isArray(data.supplier_breakdown) ? data.supplier_breakdown : [];
                if (!rows.length) {
                    supBody.innerHTML = '<tr><td colspan="6" class="py-6 text-center text-slate-400">কোনো সাপ্লায়ার ডাটা নেই।</td></tr>';
                } else {
                    supBody.innerHTML = rows.map(r => `
                        <tr class="hover:bg-slate-50/70">
                            <td class="py-2.5 pr-3 font-extrabold text-slate-900">${esc(r.winner_supplier_name || r.winner_supplier_id)}</td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-slate-800">${esc(r.total)}</td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-emerald-700">${esc(r.live_count)}</td>
                            <td class="py-2.5 px-3 text-right font-mono text-amber-700">${esc(r.zero_price_count)}</td>
                            <td class="py-2.5 px-3 text-right font-mono text-rose-600">${esc(r.oos_count)}</td>
                            <td class="py-2.5 pl-3 text-right font-mono font-bold text-emerald-700">${r.avg_profit !== null ? '+৳' + esc(r.avg_profit) : '—'}</td>
                        </tr>`).join('');
                }
            }

            // Change events table
            const evBody = document.getElementById('ccScanEventsBody');
            if (evBody) {
                const events = Array.isArray(data.events) ? data.events : [];
                if (!events.length) {
                    evBody.innerHTML = '<tr><td colspan="5" class="py-8 text-center text-slate-400">এই ফিল্টারে কোনো পরিবর্তন ইভেন্ট পাওয়া যায়নি।</td></tr>';
                } else {
                    const badgeMap = {
                        NEW_PRODUCT: 'bg-emerald-50 text-emerald-700 border-emerald-200',
                        STOCK_OUT: 'bg-rose-50 text-rose-700 border-rose-200',
                        BACK_IN_STOCK: 'bg-blue-50 text-blue-700 border-blue-200',
                        PRICE_CHANGE: 'bg-amber-50 text-amber-800 border-amber-200',
                    };
                    evBody.innerHTML = events.map(ev => {
                        const cls = badgeMap[ev.event_type] || 'bg-slate-100 text-slate-700 border-slate-200';
                        return `
                            <tr class="hover:bg-slate-50/70">
                                <td class="py-2.5 pr-3"><span class="px-2 py-0.5 rounded-md border text-[10px] font-black ${cls}">${esc(ev.event_type)}</span></td>
                                <td class="py-2.5 px-3">
                                    <div class="font-bold text-slate-900">${esc(ev.product_name)}</div>
                                    <div class="text-[10px] text-slate-400">${esc(ev.category)} · ${esc(ev.unified_id)}</div>
                                </td>
                                <td class="py-2.5 px-3 text-slate-600 font-semibold">${esc(ev.supplier_name)}</td>
                                <td class="py-2.5 px-3 font-mono text-[11px] text-slate-700">${esc(ev.old_value || '—')} &rarr; <strong>${esc(ev.new_value || '—')}</strong></td>
                                <td class="py-2.5 pl-3 text-right font-mono text-[10px] text-slate-400">${esc(ev.created_at)}</td>
                            </tr>`;
                    }).join('');
                }
            }
            if (showNotice && window.Toast) {
                window.Toast.success('স্ক্যান মনিটর আপডেট হয়েছে।');
            }
            if (window.lucide) lucide.createIcons();
        } catch (err) {
            console.error('loadScanMonitor error:', err);
        }
    }

    window.ControlCenter = {
        loadVpsStatus,
        toggleAutoRefresh,
        toggleAgentPower,
        controlAgent,
        selectScope,
        startSelectedScan,
        startScan,
        stopScan,
        loadScanMonitor,
        setEventFilter,
    };
})();
