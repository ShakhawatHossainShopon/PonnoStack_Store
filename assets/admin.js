(function () {
  'use strict';

  // Pure Vanilla JS Admin Controller for PonnoStack_Store (ZERO Vue / ZERO frameworks)
  const state = {
    tab: window.PS_INITIAL_TAB || 'vps',
    prodFilter: 'live',
    prodCat: '',
    prodSupplier: '',
    prodSort: 'default',
    prodSearch: '',
    prodPage: 1,
    prodPerPage: 50,
    orderStatus: 'ALL',
    scanRunId: 0,
    scanEvType: 'ALL',
    scanRunning: false,
    scanStartEpoch: null,
    vpsTimer: null,
    scanPollTimer: null,
    scanClockTimer: null,
    searchDebounce: null,
  };

  const TAB_TITLES = {
    vps: ['VPS & Agent Control Center', 'Core-VPS + PonnoStack Store Agent (:5070) লাইভ মনিটরিং'],
    scan: ['Run Scan & Change Monitor', 'লাইভ সাপ্লায়ার স্ক্যান, Stock-Out, New Product ও Price Change ট্র্যাকার'],
    orders: ['Order Management (COD)', 'কাস্টমার অর্ডার স্ট্যাটাস এবং সাপ্লায়ার ফুলফিলমেন্ট লিংক'],
    products: ['Products Inspector', 'Live, Hidden ৳0 (Dropify), Out of Stock ও Multi-Supplier প্রোডাক্ট'],
    categories: ['Merged Categories Manager', 'বাংলা + ইংরেজি ইউনিফাইড ক্যাটাগরি ম্যাপিং'],
  };

  function esc(v) {
    return String(v ?? '').replace(/[&<>"']/g, (ch) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[ch]));
  }

  function fmtUptime(sec) {
    const s = Math.max(0, Math.floor(Number(sec) || 0));
    if (s < 60) return `${s}s`;
    const d = Math.floor(s / 86400);
    const h = Math.floor((s % 86400) / 3600);
    const m = Math.floor((s % 3600) / 60);
    if (d > 0) return `${d}d ${h}h ${m}m`;
    if (h > 0) return `${h}h ${m}m`;
    return `${m}m ${s % 60}s`;
  }

  function fmtMoney(v) {
    return '৳' + Math.round(Number(v || 0)).toLocaleString('en-US');
  }

  let toastTimer = null;
  function showToast(msg, isErr = false) {
    const el = document.getElementById('ps-toast');
    el.textContent = msg;
    el.className = `fixed bottom-5 right-5 z-50 px-4 py-3 rounded-xl shadow-lg text-xs font-bold text-white ${isErr ? 'bg-rose-600' : 'bg-[#00684A]'}`;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => el.classList.add('hidden'), 3800);
  }

  async function fetchJson(url, opts = {}) {
    const r = await fetch(url, opts);
    const data = await r.json().catch(() => null);
    if (!r.ok || !data) {
      throw new Error((data && data.error) || `HTTP ${r.status}`);
    }
    return data;
  }

  // ---------- Tab Routing (Zero Page Reloads) ----------
  function switchTab(tabName) {
    if (!TAB_TITLES[tabName]) tabName = 'vps';
    state.tab = tabName;

    document.querySelectorAll('.tab-pane').forEach((p) => p.classList.remove('active'));
    const target = document.getElementById(`pane-${tabName}`);
    if (target) target.classList.add('active');

    document.querySelectorAll('[data-tab]').forEach((b) => {
      b.classList.toggle('active', b.dataset.tab === tabName);
    });

    const [title, sub] = TAB_TITLES[tabName];
    document.getElementById('topbar-title').textContent = title;
    document.getElementById('topbar-sub').textContent = sub;

    const url = new URL(window.location.href);
    url.searchParams.set('tab', tabName);
    window.history.replaceState({}, '', url.toString());

    if (tabName === 'vps') loadVpsStatus();
    if (tabName === 'scan') { loadScanMonitor(); pollScanStatus(); }
    if (tabName === 'orders') loadOrders();
    if (tabName === 'products') loadProducts();
    if (tabName === 'categories') loadCategories();
  }
  window.switchTab = switchTab;

  // ---------- Global Summary KPIs ----------
  async function loadSummary() {
    try {
      const d = await fetchJson('api/admin_data.php?action=summary');
      const o = d.orders || {};
      const p = d.products || {};
      document.getElementById('kpi-total-orders').textContent = Number(o.total_orders || 0).toLocaleString();
      document.getElementById('kpi-pending-orders').textContent = `Pending: ${Number(o.pending_orders || 0)}`;
      document.getElementById('kpi-total-profit').textContent = fmtMoney(o.total_profit);
      document.getElementById('kpi-total-revenue').textContent = `Rev: ${fmtMoney(o.total_revenue)}`;
      document.getElementById('kpi-live-products').textContent = Number(p.live_storefront || 0).toLocaleString();
      document.getElementById('kpi-hidden-zero').textContent = Number(p.hidden_zero || 0).toLocaleString();
      document.getElementById('kpi-oos').textContent = Number(p.out_of_stock || 0).toLocaleString();
      document.getElementById('kpi-multi').textContent = Number(p.multi_supplier || 0).toLocaleString();

      document.getElementById('nav-orders-count').textContent = Number(o.total_orders || 0);
      document.getElementById('nav-products-count').textContent = Number(p.total_products || 0);
      document.getElementById('nav-cats-count').textContent = Number(d.categories_count || 0);
    } catch (_) {}
  }

  // ---------- TAB 1: VPS & Agent Control Center ----------
  async function loadVpsStatus() {
    try {
      const d = await fetchJson('api/vps_status.php');
      const vps = d.core_vps || {};
      const ag = d.agent || {};
      const sh = vps.system_health || {};
      const pw = vps.power || {};
      const agInfo = ag.info || {};
      const sched = ag.scheduler || null;

      const allOk = vps.online && ag.online;
      const topBadge = document.getElementById('top-vps-badge');
      const dot = document.getElementById('nav-agent-dot');
      if (allOk) {
        topBadge.className = 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold bg-emerald-50 text-[#00684A] border border-emerald-200';
        topBadge.innerHTML = '<span class="w-2 h-2 rounded-full bg-[#00684A] animate-pulse"></span><span>Core-VPS &amp; Agent ONLINE</span>';
        dot.className = 'w-2 h-2 rounded-full bg-[#00684A]';
      } else {
        topBadge.className = 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200';
        topBadge.innerHTML = `<span class="w-2 h-2 rounded-full bg-rose-500"></span><span>${vps.online ? 'Store Agent OFFLINE' : 'Core-VPS OFFLINE'}</span>`;
        dot.className = 'w-2 h-2 rounded-full bg-rose-500';
      }

      const stPill = document.getElementById('vps-state-pill');
      stPill.className = allOk
        ? 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-[#00684A] border border-emerald-200'
        : 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-800 border border-amber-200';
      stPill.innerHTML = `<span class="w-2 h-2 rounded-full ${allOk ? 'bg-[#00684A]' : 'bg-amber-500'}"></span><span>${esc(vps.vps_status || 'OFFLINE')} · Agent ${ag.online ? 'ONLINE' : 'STOPPED'}</span>`;

      document.getElementById('vps-version-pill').textContent = `Core-VPS v${vps.version || '—'}`;
      document.getElementById('agent-version-pill').textContent = `Store Agent v${agInfo.version || (vps.store_agent_service && vps.store_agent_service.version) || '—'}`;
      document.getElementById('vps-meta-line').textContent =
        `LAN: ${vps.lan_ip || '127.0.0.1'} · Mode: ${vps.vps_mode || '—'} · Wi-Fi: ${sh.wifi_ssid || '—'} (${sh.net_latency_ms ?? '—'}ms) · Services: ${vps.services_running || 0}/${vps.services_total || 0} Running`;

      const cpuVal = sh.cpu_percent ?? pw.cpu_percent ?? '—';
      document.getElementById('tel-cpu').textContent = cpuVal !== '—' ? `${cpuVal}%` : '—';
      document.getElementById('tel-temp').textContent = sh.cpu_temp_c ? `Temp: ${sh.cpu_temp_c}°C` : `Lid: ${vps.lid_state || '—'}`;

      document.getElementById('tel-ram').textContent = sh.ram_percent != null ? `${sh.ram_percent}%` : '—';
      document.getElementById('tel-ram-sub').textContent = sh.ram_used_gb != null ? `${sh.ram_used_gb} / ${sh.ram_total_gb} GB` : '—';

      const svcRam = agInfo.ram_mb ?? (vps.store_agent_service && vps.store_agent_service.ram_mb);
      const svcPid = agInfo.pid ?? (vps.store_agent_service && vps.store_agent_service.pid);
      document.getElementById('tel-agent-ram').textContent = svcRam != null ? `${svcRam} MB` : 'OFFLINE';
      document.getElementById('tel-agent-pid').textContent = `PID: ${svcPid || '—'} · Port ${agInfo.port || 5070}`;

      document.getElementById('tel-uptime').textContent = ag.online ? fmtUptime(agInfo.uptime_seconds) : '0s';
      document.getElementById('tel-vps-uptime').textContent = `VPS: ${fmtUptime(sh.windows_uptime_sec || pw.uptime_seconds || 0)}`;

      document.getElementById('tel-power').textContent = pw.battery_percent != null ? `${pw.battery_percent}% ${pw.ac_online ? 'AC' : 'BAT'}` : '—';
      document.getElementById('tel-disk').textContent = sh.disk_c_free_gb != null ? `Disk C: ${sh.disk_c_free_gb}GB free` : '—';

      if (sched) {
        document.getElementById('tel-sched').textContent = sched.running ? sched.schedule_label : 'Paused';
        document.getElementById('tel-sched-next').textContent = sched.next_run_iso
          ? `Next: ${sched.next_run_iso.replace('T', ' ').slice(0, 16)}`
          : 'Not scheduled';
      } else {
        document.getElementById('tel-sched').textContent = 'Offline';
        document.getElementById('tel-sched-next').textContent = 'Start agent to enable';
      }

      // Update live scan pill in sidebar
      const scanRun = Boolean(ag.scan && ag.scan.running);
      document.getElementById('nav-scan-pill').classList.toggle('hidden', !scanRun);

      // Render 3 Suppliers
      const sups = ag.suppliers || [];
      const supTbody = document.getElementById('vps-suppliers-tbody');
      if (!sups.length) {
        supTbody.innerHTML = '<tr><td colspan="6" class="px-3 py-6 text-center text-slate-400">Store Agent offline — start agent to view suppliers</td></tr>';
      } else {
        supTbody.innerHTML = sups.map((s) => {
          const stCls = s.last_status === 'OK' ? 'bg-emerald-50 text-[#00684A]' : s.last_status === 'ERROR' ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-600';
          return `
            <tr class="hover:bg-slate-50/70">
              <td class="px-3 py-2.5">
                <div class="font-bold text-slate-900">${esc(s.supplier_name)}</div>
                <div class="text-[10px] text-slate-400 font-mono">${esc(s.supplier_id)}</div>
              </td>
              <td class="px-3 py-2.5"><span class="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 font-mono text-[10px] font-bold">${esc(s.fetch_mode)}</span></td>
              <td class="px-3 py-2.5"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${stCls}">${esc(s.last_status)}</span></td>
              <td class="px-3 py-2.5 text-right font-mono font-semibold">${Number(s.categories_count || 0)}</td>
              <td class="px-3 py-2.5 text-right font-mono font-bold text-slate-900">${Number(s.products_count || 0).toLocaleString()}</td>
              <td class="px-3 py-2.5 text-right font-mono font-bold text-[#00684A]">${Number(s.in_stock_count || 0).toLocaleString()}</td>
            </tr>`;
        }).join('');
      }

      // Render Core-VPS Services list
      const svcs = vps.services || [];
      const svcWrap = document.getElementById('vps-services-list');
      if (!svcs.length) {
        svcWrap.innerHTML = '<div class="text-xs text-slate-400 text-center py-4">Core-VPS offline</div>';
      } else {
        svcWrap.innerHTML = svcs.map((s) => {
          const isRun = s.runtime_status === 'RUNNING';
          return `
            <div class="p-3 rounded-xl border ${s.service_id === 'ponnostack_store_agent' ? 'border-emerald-200 bg-emerald-50/40' : 'border-slate-200 bg-slate-50/50'} flex items-center justify-between gap-2">
              <div class="min-w-0">
                <div class="text-xs font-bold text-slate-900 truncate">${esc(s.display_name)}</div>
                <div class="text-[10px] text-slate-500 font-mono">:${esc(s.local_port || '—')} · v${esc(s.version || '—')} · ${s.ram_mb != null ? `${s.ram_mb}MB` : '—'}</div>
              </div>
              <span class="shrink-0 px-2 py-0.5 rounded-full text-[10px] font-bold ${isRun ? 'bg-emerald-100 text-[#00684A]' : 'bg-rose-100 text-rose-700'}">${esc(s.runtime_status)}</span>
            </div>`;
        }).join('');
      }
    } catch (err) {
      document.getElementById('vps-meta-line').textContent = `Telemetry error: ${err.message}`;
    }
  }

  async function controlStoreAgent(action) {
    if (action === 'stop' && !confirm('PonnoStack Store Agent (:5070) বন্ধ করবেন?')) return;
    document.querySelectorAll('.btn-svc-ctrl').forEach((b) => (b.disabled = true));
    showToast(`Sending ${action.toUpperCase()} command to Core-VPS...`);
    try {
      const res = await fetchJson('api/vps_status.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action, service_id: 'ponnostack_store_agent' }),
      });
      showToast(res.message || `Agent ${action} completed`, !res.ok);
      setTimeout(loadVpsStatus, 1000);
    } catch (err) {
      showToast(err.message, true);
    } finally {
      document.querySelectorAll('.btn-svc-ctrl').forEach((b) => (b.disabled = false));
    }
  }
  window.controlStoreAgent = controlStoreAgent;

  // ---------- TAB 2: Run Scan & Change Monitor ----------
  function fmtIsoBdt(iso) {
    if (!iso) return '—';
    const ms = Date.parse(iso);
    if (!Number.isFinite(ms)) return String(iso);
    const d = new Date(ms + 6 * 3600 * 1000);
    const pad = (n) => String(n).padStart(2, '0');
    let h = d.getUTCHours();
    const ampm = h >= 12 ? 'PM' : 'AM';
    h = h % 12 || 12;
    return `${pad(d.getUTCDate())}-${pad(d.getUTCMonth() + 1)}-${d.getUTCFullYear()} ${h}:${pad(d.getUTCMinutes())}:${pad(d.getUTCSeconds())} ${ampm} BDT`;
  }

  function renderScanSupplierCards(agentRun) {
    const box = document.getElementById('scan-suppliers-breakdown');
    if (!box) return;
    const sups = (agentRun && agentRun.summary && Array.isArray(agentRun.summary.suppliers))
      ? agentRun.summary.suppliers
      : [];
    if (!sups.length) {
      box.innerHTML = '<div class="col-span-3 text-xs text-slate-400">No supplier breakdown available yet.</div>';
      return;
    }
    box.innerHTML = sups.map((s) => {
      const ok = s.status === 'OK' || s.status === 'CACHED';
      const badgeCls = s.status === 'OK'
        ? 'bg-emerald-100 text-[#00684A]'
        : s.status === 'CACHED'
        ? 'bg-slate-100 text-slate-700'
        : 'bg-rose-100 text-rose-700';
      return `
        <div class="rounded-xl border ${ok ? 'border-slate-200 bg-slate-50/70' : 'border-rose-200 bg-rose-50/50'} p-3.5">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-extrabold text-slate-900">${esc(s.supplier_name || s.supplier_id)}</span>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${badgeCls}">${esc(s.status)}</span>
          </div>
          <div class="text-[11px] text-slate-600 mt-1.5 font-mono">
            Categories: <strong>${Number(s.categories_count || 0)}</strong> · Fetched: <strong>${Number(s.products_count || 0).toLocaleString()}</strong>
          </div>
          ${s.error ? `<div class="text-[10px] text-rose-600 mt-1">${esc(s.error)}</div>` : ''}
        </div>`;
    }).join('');
  }

  function updateScanBanner(st, agentLatestRun = null) {
    const banner = document.getElementById('scan-banner');
    const txt = document.getElementById('scan-banner-text');
    const dot = document.getElementById('scan-dot');
    const btn = document.getElementById('btn-run-scan');
    const timerEl = document.getElementById('scan-timer');

    if (agentLatestRun) {
      renderScanSupplierCards(agentLatestRun);
    }

    if (st && st.running) {
      state.scanRunning = true;
      btn.disabled = true;
      btn.textContent = 'Scanning...';
      banner.className = 'rounded-xl border border-emerald-200 bg-emerald-50 text-[#00684A] px-4 py-3 text-xs flex items-center justify-between gap-3';
      dot.className = 'w-2.5 h-2.5 rounded-full bg-[#00684A] animate-ping';
      txt.textContent = `Live scan running (Scope: ${st.scope || 'all'}) — fetching suppliers & syncing MySQL...`;
      document.getElementById('nav-scan-pill').classList.remove('hidden');

      if (!state.scanStartEpoch) {
        state.scanStartEpoch = st.started_at ? Math.floor(new Date(st.started_at).getTime() / 1000) : Math.floor(Date.now() / 1000);
      }
      if (!state.scanClockTimer) {
        state.scanClockTimer = setInterval(() => {
          const elap = Math.max(0, Math.floor(Date.now() / 1000) - state.scanStartEpoch);
          timerEl.textContent = `${elap}s elapsed`;
        }, 1000);
      }
      if (!state.scanPollTimer) {
        state.scanPollTimer = setInterval(pollScanStatus, 2500);
      }
    } else {
      const wasRunning = state.scanRunning;
      state.scanRunning = false;
      state.scanStartEpoch = null;
      btn.disabled = false;
      btn.textContent = 'Run Scan Now';
      document.getElementById('nav-scan-pill').classList.add('hidden');
      if (state.scanClockTimer) { clearInterval(state.scanClockTimer); state.scanClockTimer = null; }
      if (state.scanPollTimer) { clearInterval(state.scanPollTimer); state.scanPollTimer = null; }

      if (st && st.error) {
        banner.className = 'rounded-xl border border-rose-200 bg-rose-50 text-rose-800 px-4 py-3 text-xs flex items-center justify-between gap-3';
        dot.className = 'w-2.5 h-2.5 rounded-full bg-rose-600';
        txt.textContent = `Last scan error: ${st.error}`;
        timerEl.textContent = st.finished_at ? fmtIsoBdt(st.finished_at) : '';
      } else if (st && st.ok === true) {
        const stats = st.stats || {};
        const catPush = (st.push_results && st.push_results.catalog_push) || {};
        let durTxt = '';
        if (st.started_at && st.finished_at) {
          const sec = Math.max(1, Math.round((Date.parse(st.finished_at) - Date.parse(st.started_at)) / 1000));
          durTxt = ` · ${sec}s`;
        }
        const pushNote = catPush.pushed
          ? `MySQL Synced (${Number(catPush.total_products || stats.unified_products_count || 0).toLocaleString()} products, ${Number(catPush.categories_count || stats.unified_categories_count || 0)} categories)`
          : 'Synced locally';
        banner.className = 'rounded-xl border border-emerald-200 bg-emerald-50 text-[#00684A] px-4 py-3 text-xs flex flex-wrap items-center justify-between gap-3';
        dot.className = 'w-2.5 h-2.5 rounded-full bg-[#00684A]';
        txt.textContent = `Scan Confirmed OK (Run #${stats.run_id || '—'} · Scope: ${st.scope || 'all'}${durTxt}) — ${pushNote}`;
        timerEl.textContent = st.finished_at ? `Finished: ${fmtIsoBdt(st.finished_at)}` : 'Completed';
        if (wasRunning) {
          showToast('Catalog scan finished & MySQL updated!');
          loadSummary();
          loadScanMonitor();
          loadVpsStatus();
        }
      } else {
        banner.classList.add('hidden');
      }
    }
  }

  async function pollScanStatus() {
    try {
      const d = await fetchJson('api/run_scan.php?action=status');
      updateScanBanner(d.status || { running: false }, d.agent_latest_run || null);
    } catch (_) {}
  }

  async function startLiveScan() {
    const scope = document.getElementById('scan-scope').value || 'all';
    try {
      const res = await fetchJson('api/run_scan.php?action=start', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ supplier: scope }),
      });
      showToast(res.already_running ? 'Scan already running...' : `Live scan started (${scope})`);
      updateScanBanner(res.status || { running: true, scope, started_at: new Date().toISOString() });
    } catch (err) {
      showToast(err.message, true);
    }
  }
  window.startLiveScan = startLiveScan;

  async function loadScanMonitor() {
    try {
      const qs = new URLSearchParams({
        action: 'scan_monitor',
        run_id: String(state.scanRunId || 0),
        type: state.scanEvType || 'ALL',
      });
      const d = await fetchJson(`api/admin_data.php?${qs}`);
      const runs = d.runs || [];
      const active = d.active_run || null;
      const events = d.events || [];

      const sel = document.getElementById('scan-run-select');
      if (!runs.length) {
        sel.innerHTML = '<option value="0">No scan runs yet</option>';
      } else {
        sel.innerHTML = runs.map((r) =>
          `<option value="${r.id}" ${active && Number(active.id) === Number(r.id) ? 'selected' : ''}>Run #${r.id} · ${esc(r.scope)} · ${esc(r.created_at)} (${r.unified_products_count} items)</option>`
        ).join('');
      }

      document.getElementById('sc-kpi-new').textContent = active ? Number(active.new_products_count || 0) : 0;
      document.getElementById('sc-kpi-oos').textContent = active ? Number(active.stock_out_events_count || 0) : 0;
      document.getElementById('sc-kpi-back').textContent = active ? Number(active.back_in_stock_count || 0) : 0;
      document.getElementById('sc-kpi-price').textContent = active ? Number(active.price_changes_count || 0) : 0;

      const totalsPill = document.getElementById('scan-run-totals-pill');
      if (totalsPill) {
        totalsPill.textContent = active
          ? `Run #${active.id} · Raw: ${Number(active.raw_products_count || 0).toLocaleString()} → Merged: ${Number(active.duplicates_merged || 0).toLocaleString()} → Unified: ${Number(active.unified_products_count || 0).toLocaleString()} (In Stock: ${Number(active.in_stock_count || 0).toLocaleString()} · OOS: ${Number(active.out_of_stock_count || 0).toLocaleString()})`
          : 'No scan run recorded yet';
      }

      const tbody = document.getElementById('scan-events-tbody');
      if (!events.length) {
        const msg = active
          ? `Scan #${active.id} completed cleanly — 0 ${state.scanEvType === 'ALL' ? 'price/stock changes' : state.scanEvType} detected since previous scan (${Number(active.unified_products_count || 0).toLocaleString()} unified products & ${Number(active.in_stock_count || 0).toLocaleString()} in-stock items are up to date).`
          : 'No change events recorded yet.';
        tbody.innerHTML = `<tr><td colspan="5" class="px-3 py-8 text-center text-slate-500">${esc(msg)}</td></tr>`;
        return;
      }
      const badgeMap = {
        STOCK_OUT: 'bg-rose-100 text-rose-700',
        NEW_PRODUCT: 'bg-emerald-100 text-[#00684A]',
        BACK_IN_STOCK: 'bg-indigo-100 text-indigo-700',
        PRICE_CHANGE: 'bg-amber-100 text-amber-800',
      };
      tbody.innerHTML = events.map((ev) => `
        <tr class="hover:bg-slate-50/70">
          <td class="px-3 py-2.5"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${badgeMap[ev.event_type] || 'bg-slate-100 text-slate-700'}">${esc(ev.event_type)}</span></td>
          <td class="px-3 py-2.5">
            <div class="font-semibold text-slate-900">${esc(ev.product_name)}</div>
            <div class="text-[10px] text-slate-400">${esc(ev.category)} · ${esc(ev.unified_id)}</div>
          </td>
          <td class="px-3 py-2.5 text-slate-700 font-medium">${esc(ev.supplier_name)}</td>
          <td class="px-3 py-2.5 font-mono text-[11px]">${esc(ev.old_value || '—')} &rarr; <strong>${esc(ev.new_value || '—')}</strong></td>
          <td class="px-3 py-2.5 text-right">${ev.product_url ? `<a href="${esc(ev.product_url)}" target="_blank" class="text-[#00684A] font-bold hover:underline">Open &nearr;</a>` : '—'}</td>
        </tr>`).join('');
    } catch (err) {
      document.getElementById('scan-events-tbody').innerHTML = `<tr><td colspan="5" class="px-3 py-6 text-center text-rose-600">${esc(err.message)}</td></tr>`;
    }
  }

  // ---------- TAB 3: Order Management ----------
  async function loadOrders() {
    const wrap = document.getElementById('orders-list-container');
    try {
      const qs = new URLSearchParams({ action: 'orders', status: state.orderStatus });
      const d = await fetchJson(`api/admin_data.php?${qs}`);
      const orders = d.orders || [];
      if (!orders.length) {
        wrap.innerHTML = `<div class="bg-white border border-slate-200 rounded-2xl p-10 text-center text-xs text-slate-500">No orders found. Place a test COD order from <a href="index.php" class="text-[#00684A] font-bold underline">the storefront</a>!</div>`;
        return;
      }
      const statuses = ['Pending', 'Confirmed', 'Processing', 'Shipped', 'Delivered', 'Cancelled'];
      wrap.innerHTML = orders.map((o) => `
        <div class="bg-white border border-slate-200/90 rounded-2xl p-5 shadow-xs space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
            <div>
              <div class="flex items-center gap-2">
                <span class="font-mono font-bold text-[#00684A]">${esc(o.order_code)}</span>
                <span class="text-[11px] text-slate-400">${esc(o.created_at)}</span>
              </div>
              <div class="text-sm font-bold text-slate-900 mt-0.5">${esc(o.customer_name)} · <span class="text-slate-600 font-mono">${esc(o.customer_phone)}</span></div>
              <div class="text-xs text-slate-500">${esc(o.customer_address)} (${esc(o.delivery_area)})</div>
              ${o.notes ? `<div class="text-xs text-amber-700 mt-1">Note: ${esc(o.notes)}</div>` : ''}
            </div>
            <div class="flex flex-wrap items-center gap-3">
              <div class="text-right text-xs">
                <div>Total: <strong class="text-sm text-slate-900 font-mono">${fmtMoney(o.total_amount)}</strong></div>
                <div class="text-[#00684A] font-bold font-mono">Est. Profit: ${fmtMoney(o.estimated_profit)}</div>
              </div>
              <select onchange="updateOrderStatus(${Number(o.id)}, this.value)" class="border border-slate-300 rounded-xl px-3 py-1.5 text-xs font-bold bg-slate-50">
                ${statuses.map((st) => `<option value="${st}" ${o.status === st ? 'selected' : ''}>${st}</option>`).join('')}
              </select>
            </div>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
              <thead class="bg-slate-50 text-slate-500 uppercase text-[10px]">
                <tr>
                  <th class="px-2.5 py-2">Product</th>
                  <th class="px-2.5 py-2">Supplier</th>
                  <th class="px-2.5 py-2 text-right">Qty</th>
                  <th class="px-2.5 py-2 text-right">Wholesale</th>
                  <th class="px-2.5 py-2 text-right">Retail</th>
                  <th class="px-2.5 py-2 text-right">Fulfill</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                ${(o.items || []).map((it) => `
                  <tr>
                    <td class="px-2.5 py-2 font-semibold text-slate-800">${esc(it.product_name)}${it.variant_label ? ` <span class="text-[10px] text-slate-400">(${esc(it.variant_label)})</span>` : ''}</td>
                    <td class="px-2.5 py-2 text-slate-600">${esc(it.supplier_name)}</td>
                    <td class="px-2.5 py-2 text-right font-mono">${Number(it.qty)}</td>
                    <td class="px-2.5 py-2 text-right font-mono text-slate-500">${fmtMoney(it.wholesale_price)}</td>
                    <td class="px-2.5 py-2 text-right font-mono font-bold">${fmtMoney(it.line_total)}</td>
                    <td class="px-2.5 py-2 text-right">${it.supplier_url ? `<a href="${esc(it.supplier_url)}" target="_blank" class="text-[#00684A] font-bold hover:underline">Order &nearr;</a>` : '—'}</td>
                  </tr>`).join('')}
              </tbody>
            </table>
          </div>
        </div>`).join('');
    } catch (err) {
      wrap.innerHTML = `<div class="bg-white border border-rose-200 rounded-2xl p-6 text-xs text-rose-600">${esc(err.message)}</div>`;
    }
  }

  async function updateOrderStatus(orderId, status) {
    try {
      await fetchJson('api/order.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'update_status', order_id: orderId, status }),
      });
      showToast(`Order #${orderId} updated -> ${status}`);
      loadSummary();
    } catch (err) {
      showToast(err.message, true);
    }
  }
  window.updateOrderStatus = updateOrderStatus;

  // ---------- TAB 4: Products Inspector (Profit, Margin %, Stock Qty & Pagination) ----------
  function renderProdPagination(page, totalPages, matchedTotal, perPage) {
    const topEl = document.getElementById('prod-pagination-top');
    const botEl = document.getElementById('prod-pagination-bottom');
    if (totalPages <= 1) {
      topEl.innerHTML = '';
      botEl.innerHTML = '';
      return;
    }

    const startIdx = (page - 1) * perPage + 1;
    const endIdx = Math.min(matchedTotal, page * perPage);

    const btn = (p, label, active = false, disabled = false) =>
      `<button type="button" onclick="goProdPage(${p})" ${disabled ? 'disabled' : ''} class="px-2.5 py-1 rounded-lg text-xs font-bold border ${
        active
          ? 'bg-[#00684A] text-white border-[#00684A]'
          : disabled
          ? 'bg-slate-50 text-slate-300 border-slate-200 cursor-not-allowed'
          : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50 cursor-pointer'
      }">${label}</button>`;

    let nums = '';
    const winStart = Math.max(1, page - 2);
    const winEnd = Math.min(totalPages, page + 2);
    if (winStart > 1) nums += btn(1, '1') + (winStart > 2 ? '<span class="px-1 text-slate-400">...</span>' : '');
    for (let i = winStart; i <= winEnd; i++) {
      nums += btn(i, String(i), i === page);
    }
    if (winEnd < totalPages) nums += (winEnd < totalPages - 1 ? '<span class="px-1 text-slate-400">...</span>' : '') + btn(totalPages, String(totalPages));

    const navHtml = `
      <div class="flex flex-wrap items-center gap-1">
        ${btn(Math.max(1, page - 1), '&larr; Prev', false, page <= 1)}
        ${nums}
        ${btn(Math.min(totalPages, page + 1), 'Next &rarr;', false, page >= totalPages)}
      </div>`;

    topEl.innerHTML = `<span class="text-[11px] font-mono text-slate-500 mr-1">Page ${page}/${totalPages}</span>` +
      btn(Math.max(1, page - 1), '&larr;', false, page <= 1) +
      btn(Math.min(totalPages, page + 1), '&rarr;', false, page >= totalPages);

    botEl.innerHTML = `
      <div class="text-xs text-slate-500">Showing <strong>${startIdx.toLocaleString()}–${endIdx.toLocaleString()}</strong> of <strong>${matchedTotal.toLocaleString()}</strong> products (Page ${page} of ${totalPages})</div>
      ${navHtml}`;
  }

  function goProdPage(p) {
    state.prodPage = Math.max(1, Number(p) || 1);
    loadProducts();
  }
  window.goProdPage = goProdPage;

  async function loadProducts() {
    const tbody = document.getElementById('products-tbody');
    try {
      const qs = new URLSearchParams({
        action: 'products',
        filter: state.prodFilter,
        cat: state.prodCat,
        supplier: state.prodSupplier,
        sort: state.prodSort,
        q: state.prodSearch,
        page: String(state.prodPage),
        per_page: String(state.prodPerPage),
      });
      const d = await fetchJson(`api/admin_data.php?${qs}`);
      const rows = d.products || [];
      const matched = Number(d.matched_total || 0);
      const page = Number(d.page || 1);
      const totalPages = Number(d.total_pages || 1);
      const perPage = Number(d.per_page || state.prodPerPage);
      state.prodPage = page;

      const startIdx = matched > 0 ? (page - 1) * perPage + 1 : 0;
      const endIdx = (page - 1) * perPage + rows.length;
      document.getElementById('prod-matched-meta').textContent =
        `Showing ${startIdx.toLocaleString()}–${endIdx.toLocaleString()} of ${matched.toLocaleString()} matching products (Page ${page}/${totalPages})`;

      renderProdPagination(page, totalPages, matched, perPage);

      if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="8" class="px-3 py-8 text-center text-slate-400">No products match this filter.</td></tr>';
        return;
      }
      tbody.innerHTML = rows.map((p) => {
        const w = Number(p.wholesale_price || 0);
        const rt = Number(p.retail_price || 0);
        const profit = Number(p.profit_amount ?? (w > 0 && rt > 0 ? rt - w : 0));
        const marginPct = Number(p.margin_pct ?? (w > 0 && rt > 0 ? ((rt - w) / w) * 100 : 0));
        const isLive = Number(p.in_stock) === 1 && w > 0 && rt > 0;
        const qtyLabel = p.stock_qty !== null && p.stock_qty !== undefined ? ` (Qty: ${p.stock_qty})` : '';
        const statusBadge = isLive
          ? `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-[#00684A]">In Stock${esc(qtyLabel)}</span>`
          : rt === 0
          ? `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700">${Number(p.in_stock) === 1 ? 'In Stock · Hidden ৳0' : 'OOS · Hidden ৳0'}</span>`
          : '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700">Out of Stock</span>';
        const profitHtml = (w > 0 && rt > 0)
          ? `<div class="font-mono font-bold text-[#00684A]">+${fmtMoney(profit)}</div><div class="text-[10px] font-mono text-emerald-700">+${marginPct.toFixed(1)}% margin</div>`
          : '<span class="text-[10px] font-semibold text-amber-700">৳0 (Cookie needed)</span>';
        return `
          <tr class="hover:bg-slate-50/70">
            <td class="px-3 py-2.5">
              <div class="flex items-center gap-2.5">
                ${p.thumb ? `<img src="${esc(p.thumb)}" alt="" class="w-9 h-9 rounded-lg object-cover border border-slate-200 shrink-0" loading="lazy" />` : '<div class="w-9 h-9 rounded-lg bg-slate-100 shrink-0"></div>'}
                <div class="min-w-0">
                  <div class="font-semibold text-slate-900 line-clamp-1">${esc(p.name)}</div>
                  <div class="text-[10px] text-slate-400 font-mono">
                    ${esc(p.winner_sku || p.unified_id)}
                    ${Number(p.options_count) > 1 ? ` · <span class="text-indigo-700 font-bold">${Number(p.options_count)} options merged</span>` : ''}
                  </div>
                </div>
              </div>
            </td>
            <td class="px-3 py-2.5 text-slate-600">${esc(p.category)}</td>
            <td class="px-3 py-2.5">
              <div class="font-semibold text-slate-800">${esc(p.winner_supplier_name)}</div>
              ${Number(p.supplier_count) > 1 ? `<span class="text-[10px] font-bold text-indigo-700">${Number(p.supplier_count)} suppliers merged</span>` : ''}
            </td>
            <td class="px-3 py-2.5 text-right font-mono text-slate-600">${w > 0 ? fmtMoney(w) : '৳0'}</td>
            <td class="px-3 py-2.5 text-right font-mono font-bold text-slate-900">${rt > 0 ? fmtMoney(rt) : '৳0'}</td>
            <td class="px-3 py-2.5 text-right">${profitHtml}</td>
            <td class="px-3 py-2.5">${statusBadge}</td>
            <td class="px-3 py-2.5 text-right">${p.winner_product_url ? `<a href="${esc(p.winner_product_url)}" target="_blank" class="text-[#00684A] font-bold hover:underline">Supplier &nearr;</a>` : '—'}</td>
          </tr>`;
      }).join('');
    } catch (err) {
      tbody.innerHTML = `<tr><td colspan="8" class="px-3 py-6 text-center text-rose-600">${esc(err.message)}</td></tr>`;
    }
  }

  // ---------- TAB 5: Merged Categories ----------
  async function loadCategories() {
    const tbody = document.getElementById('categories-tbody');
    try {
      const d = await fetchJson('api/admin_data.php?action=categories');
      const cats = d.categories || [];
      if (!cats.length) {
        tbody.innerHTML = '<tr><td colspan="4" class="px-3 py-8 text-center text-slate-400">No unified categories synced yet. Run a scan first.</td></tr>';
        return;
      }
      tbody.innerHTML = cats.map((c) => {
        const raws = Array.isArray(c.raw_categories) ? c.raw_categories : [];
        const tags = raws.slice(0, 14).map((r) => {
          const label = typeof r === 'string'
            ? r
            : `${r.supplier_name || r.supplier_id || ''}: ${r.raw_name || r.name || ''}`.replace(/^:\s*/, '');
          return `<span class="inline-block px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[10px] font-medium mr-1 mb-1">${esc(label)}</span>`;
        }).join('');
        const extra = raws.length > 14 ? `<span class="text-[10px] text-slate-400 font-semibold">+${raws.length - 14} more</span>` : '';
        return `
          <tr class="hover:bg-slate-50/70">
            <td class="px-3 py-3 align-top">
              <div class="font-bold text-slate-900">${esc(c.name)}</div>
              <div class="text-[10px] text-slate-400 font-mono">${esc(c.slug)}</div>
            </td>
            <td class="px-3 py-3 align-top">${tags}${extra}</td>
            <td class="px-3 py-3 text-right align-top font-mono font-bold text-slate-900">${Number(c.products_count || 0).toLocaleString()}</td>
            <td class="px-3 py-3 text-right align-top font-mono font-bold text-[#00684A]">${Number(c.in_stock_count || 0).toLocaleString()}</td>
          </tr>`;
      }).join('');
    } catch (err) {
      tbody.innerHTML = `<tr><td colspan="4" class="px-3 py-6 text-center text-rose-600">${esc(err.message)}</td></tr>`;
    }
  }

  // ---------- Wire Events & Boot ----------
  function init() {
    if (window.lucide) window.lucide.createIcons();

    document.querySelectorAll('[data-tab]').forEach((btn) => {
      btn.addEventListener('click', () => switchTab(btn.dataset.tab));
    });

    document.getElementById('btn-global-refresh').addEventListener('click', () => {
      loadSummary();
      loadVpsStatus();
      if (state.tab === 'scan') { loadScanMonitor(); pollScanStatus(); }
      if (state.tab === 'orders') loadOrders();
      if (state.tab === 'products') loadProducts();
      if (state.tab === 'categories') loadCategories();
      showToast('Refreshed live data');
    });

    document.getElementById('orders-status-filter').addEventListener('change', (e) => {
      state.orderStatus = e.target.value;
      loadOrders();
    });

    document.querySelectorAll('[data-pfilter]').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.prodFilter = btn.dataset.pfilter;
        state.prodPage = 1;
        document.querySelectorAll('[data-pfilter]').forEach((b) => {
          b.className = b === btn
            ? 'pf-pill px-3 py-1.5 rounded-xl text-xs font-bold bg-[#00684A] text-white cursor-pointer'
            : 'pf-pill px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 text-slate-600 cursor-pointer';
        });
        loadProducts();
      });
    });

    document.getElementById('prod-supplier-select').addEventListener('change', (e) => {
      state.prodSupplier = e.target.value;
      state.prodPage = 1;
      loadProducts();
    });

    document.getElementById('prod-cat-select').addEventListener('change', (e) => {
      state.prodCat = e.target.value;
      state.prodPage = 1;
      loadProducts();
    });

    document.getElementById('prod-sort-select').addEventListener('change', (e) => {
      state.prodSort = e.target.value;
      state.prodPage = 1;
      loadProducts();
    });

    document.getElementById('prod-per-page').addEventListener('change', (e) => {
      state.prodPerPage = Number(e.target.value || 50);
      state.prodPage = 1;
      loadProducts();
    });

    document.getElementById('prod-search-input').addEventListener('input', (e) => {
      state.prodSearch = e.target.value || '';
      state.prodPage = 1;
      clearTimeout(state.searchDebounce);
      state.searchDebounce = setTimeout(loadProducts, 260);
    });

    document.getElementById('scan-run-select').addEventListener('change', (e) => {
      state.scanRunId = Number(e.target.value || 0);
      loadScanMonitor();
    });

    document.querySelectorAll('[data-ev-type]').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.scanEvType = btn.dataset.evType;
        document.querySelectorAll('[data-ev-type]').forEach((b) => {
          b.className = b === btn
            ? 'ev-pill px-2.5 py-1 rounded-lg text-xs font-bold bg-[#00684A] text-white cursor-pointer'
            : 'ev-pill px-2.5 py-1 rounded-lg text-xs font-bold bg-slate-100 text-slate-600 cursor-pointer';
        });
        loadScanMonitor();
      });
    });

    switchTab(state.tab);
    loadSummary();
    loadVpsStatus();
    pollScanStatus();
    state.vpsTimer = setInterval(() => {
      loadVpsStatus();
      loadSummary();
    }, 5000);
  }

  document.addEventListener('DOMContentLoaded', init);
})();
