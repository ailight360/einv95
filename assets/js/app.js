/* ============================================================
   Inventory ERP  –  Main JavaScript
   All AJAX calls use window.APP_BASE for subdirectory support.
   ============================================================ */

const BASE = window.APP_BASE || '';

// ── Theme Toggle ──────────────────────────────────────────────
const html = document.documentElement;

function applyTheme(t) {
  html.setAttribute('data-theme', t);
  localStorage.setItem('erp_theme', t);
}

document.getElementById('themeToggle')?.addEventListener('click', () => {
  const cur  = html.getAttribute('data-theme');
  const next = cur === 'dark' ? 'light' : 'dark';
  applyTheme(next);
  // FIX: send CSRF token with theme toggle request
  apiPost(`${BASE}/modules/settings/ajax_settings.php`, { action: 'set', key: 'theme', value: next });
});

// Sync localStorage to the server-rendered value (DB is the source of truth).
const storedTheme = localStorage.getItem('erp_theme');
const serverTheme = html.getAttribute('data-theme');
if (storedTheme && storedTheme !== serverTheme) {
  localStorage.removeItem('erp_theme');
}

const storedLayout = localStorage.getItem('erp_layout');
if (storedLayout) {
  html.setAttribute('data-layout', storedLayout);
}

// ── Global HTML-escape helper (CLEAN-03: single definition shared by all modules) ──
function esc(s) {
  const d = document.createElement('div');
  d.textContent = s ?? '';
  return d.innerHTML;
}
window.esc = esc;

// ── Sidebar Toggle ────────────────────────────────────────────
const sidebar    = document.getElementById('sidebar');
const menuBtn    = document.getElementById('menuBtn');
const sideToggle = document.getElementById('sidebarToggle');

// ── Layout ────────────────────────────────────────────────────
function getEffectiveLayout() {
  const pref = html.getAttribute('data-layout') || 'auto';
  if (pref !== 'auto') return pref;
  const w = window.innerWidth;
  if (w >= 1024) return 'desktop';
  if (w >= 600)  return 'tablet';
  return 'mobile';
}

function applyLayout() {
  const layout = getEffectiveLayout();
  html.setAttribute('data-layout', layout);
  const isMob = layout === 'mobile' || layout === 'tablet';
  if (!isMob) {
    sidebar?.classList.remove('open');
    const collapsed = localStorage.getItem('erp_sidebar') === '1';
    if (collapsed) sidebar?.classList.add('collapsed');
  } else {
    sidebar?.classList.remove('collapsed');
  }
}

function isMobile() {
  const layout = getEffectiveLayout();
  return layout === 'mobile' || layout === 'tablet';
}

applyLayout();

window.addEventListener('resize', () => {
  const savedPref = localStorage.getItem('erp_layout') || 'auto';
  if (savedPref === 'auto') applyLayout();
});

window.applyLayout = applyLayout;

sideToggle?.addEventListener('click', () => {
  if (isMobile()) {
    sidebar.classList.toggle('open');
    document.body.classList.toggle('sidebar-open', sidebar.classList.contains('open'));
  } else {
    sidebar.classList.toggle('collapsed');
    localStorage.setItem('erp_sidebar', sidebar.classList.contains('collapsed') ? '1' : '0');
  }
});

menuBtn?.addEventListener('click', () => {
  sidebar.classList.toggle('open');
  document.body.classList.toggle('sidebar-open', sidebar.classList.contains('open'));
});

document.addEventListener('click', e => {
  if (isMobile() && sidebar?.classList.contains('open') &&
      !sidebar.contains(e.target) && !menuBtn?.contains(e.target)) {
    sidebar.classList.remove('open');
    document.body.classList.remove('sidebar-open');
  }
});

sidebar?.querySelectorAll('.nav-item a').forEach(link => {
  link.addEventListener('click', () => {
    if (isMobile() || sidebar.classList.contains('open')) {
      sidebar.classList.remove('open');
      document.body.classList.remove('sidebar-open');
    }
  });
});

if (!isMobile() && localStorage.getItem('erp_sidebar') === '1') {
  sidebar?.classList.add('collapsed');
}

// ── Nav Group Collapse ────────────────────────────────────────
function toggleNavGroup(el) {
  const group = el.closest('.nav-group');
  if (!group) return;
  const label = el.querySelector('.group-label');
  const key   = 'nav_group_' + (label ? label.textContent.trim() : '');
  const nowCollapsed = group.classList.toggle('collapsed');
  if (key !== 'nav_group_') {
    localStorage.setItem(key, nowCollapsed ? '1' : '0');
  }
}

// Restore nav group collapsed states on page load
document.querySelectorAll('.nav-group-toggle .group-label').forEach(label => {
  const key = 'nav_group_' + label.textContent.trim();
  if (localStorage.getItem(key) === '1') {
    label.closest('.nav-group')?.classList.add('collapsed');
  }
});

// ── Global Search ─────────────────────────────────────────────
(function () {
  const overlay  = document.getElementById('searchOverlay');
  const input    = document.getElementById('searchInput');
  const results  = document.getElementById('searchResults');
  const backdrop = document.getElementById('searchBackdrop');
  const toggle   = document.getElementById('searchToggle');

  if (!overlay) return;

  let searchIndex = null;
  let indexLoading = false;
  let activeIdx = -1;

  // ── Open / Close ──────────────────────────────────────────
  function openSearch() {
    overlay.hidden = false;
    document.body.style.overflow = 'hidden';
    input.focus();
    input.select();
    if (!searchIndex && !indexLoading) loadIndex();
    if (input.value.trim().length >= 2) renderResults(input.value.trim().toLowerCase());
    else showHint();
  }

  function closeSearch() {
    overlay.hidden = true;
    document.body.style.overflow = '';
    activeIdx = -1;
  }

  toggle?.addEventListener('click', openSearch);
  backdrop?.addEventListener('click', closeSearch);

  // ── Keyboard shortcuts ────────────────────────────────────
  document.addEventListener('keydown', e => {
    const tag = document.activeElement?.tagName;
    const inInput = ['INPUT','TEXTAREA','SELECT'].includes(tag);

    // Ctrl+K / Cmd+K → open search
    if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
      e.preventDefault();
      overlay.hidden ? openSearch() : closeSearch();
      return;
    }

    // Escape → close search (or close quick-add)
    if (e.key === 'Escape') {
      if (!overlay.hidden) { closeSearch(); return; }
      const menu = document.getElementById('quickAddMenu');
      if (menu && !menu.hidden) { closeQuickAdd(); return; }
    }

    // N → trigger primary action button (when not in an input)
    if (e.key === 'n' && !inInput && overlay.hidden) {
      const btn = document.querySelector('.btn-primary');
      if (btn) { e.preventDefault(); btn.click(); }
    }

    // Arrow navigation inside open overlay
    if (!overlay.hidden) {
      const items = results.querySelectorAll('.search-result-item');
      if (!items.length) return;

      if (e.key === 'ArrowDown') {
        e.preventDefault();
        activeIdx = Math.min(activeIdx + 1, items.length - 1);
        highlightItem(items);
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        activeIdx = Math.max(activeIdx - 1, 0);
        highlightItem(items);
      } else if (e.key === 'Enter' && activeIdx >= 0) {
        e.preventDefault();
        items[activeIdx]?.click();
      }
    }
  });

  function highlightItem(items) {
    items.forEach((el, i) => el.classList.toggle('active', i === activeIdx));
    items[activeIdx]?.scrollIntoView({ block: 'nearest' });
  }

  // ── Index loading ─────────────────────────────────────────
  async function loadIndex() {
    indexLoading = true;
    try {
      const res = await fetch((window.APP_BASE || '') + '/ajax_search_index.php');
      if (res.ok) searchIndex = await res.json();
    } catch (_) {}
    indexLoading = false;
    // Re-render if the input already has a query
    if (input.value.trim().length >= 2) renderResults(input.value.trim().toLowerCase());
  }

  // ── Input handler ─────────────────────────────────────────
  input.addEventListener('input', debounce ? debounce(() => {
    const q = input.value.trim().toLowerCase();
    activeIdx = -1;
    q.length >= 2 ? renderResults(q) : showHint();
  }, 180) : function () {
    const q = input.value.trim().toLowerCase();
    q.length >= 2 ? renderResults(q) : showHint();
  });

  function showHint() {
    results.innerHTML = '<div class="search-hint">Type at least 2 characters to search…</div>';
  }

  // ── Render ────────────────────────────────────────────────
  function renderResults(q) {
    if (!searchIndex) {
      results.innerHTML = '<div class="search-empty">Loading index…</div>';
      return;
    }

    // Flatten all records and score by match position
    const flat = [];
    const groupOrder = ['invoices','quotations','work_orders','stock_in','stock_out','parties','employees'];
    for (const key of groupOrder) {
      const arr = searchIndex[key];
      if (!arr) continue;
      for (const r of arr) {
        const haystack = ((r.label || '') + ' ' + (r.ref || '') + ' ' + (r.meta || '')).toLowerCase();
        const pos = haystack.indexOf(q);
        if (pos !== -1) flat.push({ ...r, _key: key, _pos: pos });
      }
    }

    if (!flat.length) {
      results.innerHTML = `<div class="search-empty">No results for "<strong>${escHtml(q)}</strong>"</div>`;
      return;
    }

    // Sort: starts-with first, then by position
    flat.sort((a, b) => {
      if (a._pos === 0 && b._pos !== 0) return -1;
      if (b._pos === 0 && a._pos !== 0) return 1;
      return a._pos - b._pos;
    });

    // Group results
    const grouped = {};
    for (const r of flat.slice(0, 60)) {
      grouped[r.type] = grouped[r.type] || [];
      grouped[r.type].push(r);
    }

    let html = '';
    for (const [type, items] of Object.entries(grouped)) {
      html += `<div class="search-group-label">${escHtml(type)}</div>`;
      for (const r of items.slice(0, 10)) {
        const label = highlight(r.label || r.ref || '', q);
        const meta  = r.meta && r.meta !== r.ref ? escHtml(r.meta) : '';
        html += `<a class="search-result-item" href="${escHtml(r.url || '#')}">` +
          `<span class="sri-type">${escHtml(type)}</span>` +
          `<span class="sri-label">${label}</span>` +
          (meta ? `<span class="sri-meta">${meta}</span>` : '') +
          `</a>`;
      }
    }
    results.innerHTML = html;
    activeIdx = -1;
  }

  function highlight(text, q) {
    if (!text) return '';
    const s = escHtml(text);
    const idx = s.toLowerCase().indexOf(q);
    if (idx === -1) return s;
    return s.slice(0, idx) + '<mark>' + s.slice(idx, idx + q.length) + '</mark>' + s.slice(idx + q.length);
  }

  function escHtml(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }

  // Close on nav link click
  results.addEventListener('click', e => {
    if (e.target.closest('.search-result-item')) closeSearch();
  });
})();

// ── Quick Add Dropdown ────────────────────────────────────────
(function () {
  const btn  = document.getElementById('quickAddBtn');
  const menu = document.getElementById('quickAddMenu');
  const wrap = document.getElementById('quickAddWrap');
  if (!btn || !menu) return;

  function openQuickAdd() {
    menu.hidden = false;
    btn.setAttribute('aria-expanded', 'true');
  }
  function closeQuickAdd() {
    menu.hidden = true;
    btn.setAttribute('aria-expanded', 'false');
  }
  window.closeQuickAdd = closeQuickAdd;

  btn.addEventListener('click', e => {
    e.stopPropagation();
    menu.hidden ? openQuickAdd() : closeQuickAdd();
  });

  document.addEventListener('click', e => {
    if (wrap && !wrap.contains(e.target)) closeQuickAdd();
  });

  menu.querySelectorAll('.qa-item').forEach(a => {
    a.addEventListener('click', () => setTimeout(closeQuickAdd, 80));
  });
})();

// ── Toast ─────────────────────────────────────────────────────
function showToast(msg, type = 'info', duration = 3500) {
  const c = document.getElementById('toastContainer');
  if (!c) return;
  const t = document.createElement('div');
  t.className = `toast toast-${type}`;
  t.innerHTML = `<span style="flex:1">${msg}</span>
    <button onclick="this.parentElement.remove()"
      style="background:none;border:none;color:var(--text-3);cursor:pointer;font-size:18px;line-height:1;padding:0 0 0 8px">×</button>`;
  c.appendChild(t);
  setTimeout(() => { if (t.parentNode) t.remove(); }, duration);
}
window.showToast = showToast;

// ── Confirm Modal ─────────────────────────────────────────────
let confirmCallback = null;

function confirmAction(title, message, callback, btnLabel = 'Delete') {
  document.getElementById('confirmTitle').textContent   = title;
  document.getElementById('confirmMessage').textContent = message;
  document.getElementById('confirmOk').textContent      = btnLabel;
  confirmCallback = callback;
  document.getElementById('confirmModal').style.display = 'flex';
}
window.confirmAction = confirmAction;

document.getElementById('confirmCancel')?.addEventListener('click', () => {
  document.getElementById('confirmModal').style.display = 'none';
  confirmCallback = null;
});
document.getElementById('confirmOk')?.addEventListener('click', () => {
  document.getElementById('confirmModal').style.display = 'none';
  if (typeof confirmCallback === 'function') confirmCallback();
  confirmCallback = null;
});
document.getElementById('confirmModal')?.addEventListener('click', e => {
  if (e.target === document.getElementById('confirmModal')) {
    document.getElementById('confirmModal').style.display = 'none';
    confirmCallback = null;
  }
});

// ── Settings Sidebar Nav ──────────────────────────────────────
if (document.querySelector('.settings-nav')) {
  document.querySelectorAll('.settings-nav-item').forEach(item => {
    item.addEventListener('click', () => {
      const target = item.dataset.target;
      document.querySelectorAll('.settings-nav-item').forEach(i => i.classList.remove('active'));
      document.querySelectorAll('.settings-section').forEach(s => {
        s.style.display = 'none';
        s.classList.add('hidden');
      });
      item.classList.add('active');
      const el = document.getElementById(target);
      if (el) { el.style.display = 'block'; el.classList.remove('hidden'); }
    });
  });

  // Init: show first settings section, hide others
  document.querySelectorAll('.settings-section').forEach((s, i) => {
    if (i === 0) { s.style.display = 'block'; s.classList.remove('hidden'); }
    else         { s.style.display = 'none';  s.classList.add('hidden'); }
  });
}

// ── AJAX helpers ──────────────────────────────────────────────
/**
 * POST with CSRF token included in both body and header.
 * data: plain object { key: value }
 */
async function apiPost(url, data) {
  try {
    const params = new URLSearchParams(data);
    params.set('csrf_token', window.CSRF_TOKEN || '');
    const res = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
        'X-CSRF-Token': window.CSRF_TOKEN || ''
      },
      body: params.toString()
    });
    return await res.json();
  } catch (err) {
    console.error('apiPost error:', err);
    return { success: false, error: 'Network error' };
  }
}
window.apiPost = apiPost;

/**
 * Append CSRF token to a FormData before posting.
 */
function csrfFd(fd) {
  fd.append('csrf_token', window.CSRF_TOKEN || '');
}
window.csrfFd = csrfFd;

/**
 * POST a FormData with CSRF token in both field and header.
 */
async function csrfFetch(url, fd) {
  csrfFd(fd);
  try {
    const res = await fetch(url, {
      method: 'POST',
      headers: { 'X-CSRF-Token': window.CSRF_TOKEN || '' },
      body: fd
    });
    return await res.json();
  } catch (err) {
    console.error('csrfFetch error:', err);
    return { success: false, error: 'Network error' };
  }
}
window.csrfFetch = csrfFetch;

async function apiGet(url) {
  try {
    const res = await fetch(url);
    return await res.json();
  } catch (err) {
    console.error('apiGet error:', err);
    return { success: false, error: 'Network error' };
  }
}
window.apiGet = apiGet;

// ── Table loading helper ──────────────────────────────────────
function showTableLoading(tbodyId, colspan = 7) {
  const el = document.getElementById(tbodyId);
  if (el) el.innerHTML = `<tr><td colspan="${colspan}">
    <div class="table-loading"><div class="spinner"></div><span>Loading…</span></div>
  </td></tr>`;
}
window.showTableLoading = showTableLoading;

// ── Pagination ────────────────────────────────────────────────
function buildPagination(containerId, total, perPage, currentPage, onPageChange) {
  const c = document.getElementById(containerId);
  if (!c) return;
  const pages = Math.ceil(total / perPage);
  if (pages <= 1) { c.innerHTML = ''; return; }

  let h = '';
  h += `<button ${currentPage === 1 ? 'disabled' : ''} data-p="${currentPage - 1}">‹</button>`;

  let start = Math.max(1, currentPage - 2);
  let end   = Math.min(pages, start + 4);
  if (end - start < 4) start = Math.max(1, end - 4);

  if (start > 1) {
    h += `<button data-p="1">1</button>`;
    if (start > 2) h += `<span style="padding:0 4px;color:var(--text-3)">…</span>`;
  }
  for (let i = start; i <= end; i++) {
    h += `<button data-p="${i}" class="${i === currentPage ? 'active' : ''}">${i}</button>`;
  }
  if (end < pages) {
    if (end < pages - 1) h += `<span style="padding:0 4px;color:var(--text-3)">…</span>`;
    h += `<button data-p="${pages}">${pages}</button>`;
  }
  h += `<button ${currentPage === pages ? 'disabled' : ''} data-p="${currentPage + 1}">›</button>`;
  h += `<span class="pagination-info">Page ${currentPage} of ${pages} · ${total} records</span>`;

  c.innerHTML = h;
  c.querySelectorAll('button[data-p]').forEach(btn => {
    btn.addEventListener('click', () => onPageChange(parseInt(btn.dataset.p)));
  });
}
window.buildPagination = buildPagination;

// ── Product Row: Clone ────────────────────────────────────────
document.addEventListener('click', e => {
  const btn = e.target.closest('.btn-clone-row');
  if (!btn) return;
  const row   = btn.closest('.product-row');
  const clone = row.cloneNode(true);
  clone.querySelectorAll('input[type="number"], input[type="text"]').forEach(i => i.value = '');
  clone.querySelectorAll('select').forEach(s => { s.selectedIndex = 0; s.value = ''; });
  row.after(clone);
  initSearchableSelects(clone);   // reinit SS on cloned row
  updateTotals();
});

// ── Product Row: Delete ───────────────────────────────────────
document.addEventListener('click', e => {
  const btn = e.target.closest('.btn-delete-row');
  if (!btn) return;
  const allRows = document.querySelectorAll('.product-row');
  if (allRows.length <= 1) { showToast('At least one product row is required.', 'error'); return; }
  btn.closest('.product-row').remove();
  updateTotals();
});

// ── Totals auto-calc ──────────────────────────────────────────
document.addEventListener('input',  e => { if (e.target.matches('.qty-input'))       updateTotals(); });
document.addEventListener('change', e => { if (e.target.matches('.qty-uom-select')) updateTotals(); });

function updateTotals() {
  const qtyMap = {};
  document.querySelectorAll('.product-row').forEach(row => {
    const qty    = parseFloat(row.querySelector('.qty-input')?.value) || 0;
    const qtyUom = row.querySelector('.qty-uom-select')?.selectedOptions[0]?.text?.trim() || '';
    if (qty > 0 && qtyUom && qtyUom !== '—') qtyMap[qtyUom] = (qtyMap[qtyUom] || 0) + qty;
  });

  const qtyEl = document.getElementById('totalQty');
  if (qtyEl) qtyEl.innerHTML = Object.keys(qtyMap).length
    ? Object.entries(qtyMap).map(([u, v]) =>
        `<span class="total-item"><span class="total-value">${formatNum(v)}</span><span class="total-label">&nbsp;${u}</span></span>`
      ).join('')
    : '<span class="total-label">—</span>';
}
function formatNum(n) {
  const f = parseFloat(n);
  if (f % 1 === 0) return f.toLocaleString('en');
  // Up to 3 decimal places, trailing zeros stripped
  return parseFloat(f.toFixed(3)).toLocaleString('en', { maximumFractionDigits: 3 });
}
window.updateTotals = updateTotals;
window.formatNum    = formatNum;

// ── Currency formatter (always 2 decimal places) ──────────────
function fmt(n) {
  return parseFloat(n || 0).toLocaleString('en', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
window.fmt = fmt;

// ── Modal helpers ─────────────────────────────────────────────
function openModal(id)  { const el = document.getElementById(id); if (el) el.style.display = 'flex'; }
function closeModal(id) { const el = document.getElementById(id); if (el) el.style.display = 'none'; }
window.openModal  = openModal;
window.closeModal = closeModal;

// ── Group select: update per-product section titles dynamically ──
document.addEventListener('change', e => {
  const sel = e.target.closest('.group-select');
  if (!sel) return;
  const row = sel.closest('.product-row');
  if (!row) return;
  const opt = sel.options[sel.selectedIndex];
  const p1  = opt?.dataset?.p1 || 'Product 1';
  const p2  = opt?.dataset?.p2 || 'Product 2';
  const t1  = row.querySelector('.group-p1-title');
  const t2  = row.querySelector('.group-p2-title');
  if (t1) t1.textContent = p1;
  if (t2) t2.textContent = p2;
});

// ── Debounce ──────────────────────────────────────────────────
function debounce(fn, ms = 300) {
  let t;
  return (...args) => { clearTimeout(t); t = setTimeout(() => fn(...args), ms); };
}
window.debounce = debounce;

// ── PWA: Service Worker Registration ─────────────────────────
if ('serviceWorker' in navigator) {
  window.addEventListener('load', async () => {
    const swPath  = (window.APP_BASE || '') + '/sw.js';
    const swScope = (window.APP_BASE || '') + '/';
    try {
      // Clean up stale registrations (no active worker or wrong scope)
      // These cause "Unknown script: Not found" update errors in Chrome
      const regs = await navigator.serviceWorker.getRegistrations();
      for (const reg of regs) {
        if (!reg.active && !reg.installing && !reg.waiting) {
          await reg.unregister();
        }
      }
      const reg = await navigator.serviceWorker.register(swPath, { scope: swScope });
      reg.update().catch(() => {}); // silently ignore update failures (e.g. offline)
    } catch (err) {
      console.warn('[SW] Registration failed:', err);
    }
  });
}

// ── PWA: Install Prompt ───────────────────────────────────────
let _deferredInstallPrompt = null;

window.addEventListener('beforeinstallprompt', e => {
  e.preventDefault();
  _deferredInstallPrompt = e;
  if (!window.matchMedia('(display-mode: standalone)').matches) showInstallBanner();
});

function showInstallBanner() {
  if (sessionStorage.getItem('erp_install_dismissed')) return;
  const banner = document.createElement('div');
  banner.id = 'pwaInstallBanner';
  banner.innerHTML = `
    <div style="display:flex;align-items:center;gap:10px;flex:1;min-width:0">
      <img src="${(window.APP_BASE||'')}/assets/icons/icon-72.png"
           style="width:36px;height:36px;border-radius:8px;flex-shrink:0" alt="">
      <div style="min-width:0">
        <div style="font-weight:600;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">Install Inventory ERP</div>
        <div style="font-size:11px;color:var(--text-2)">Add to home screen for quick access</div>
      </div>
    </div>
    <button id="pwaInstallBtn" style="flex-shrink:0;background:var(--accent);color:#fff;border:none;border-radius:6px;padding:7px 14px;font-size:12px;font-weight:500;cursor:pointer">Install</button>
    <button id="pwaInstallClose" style="flex-shrink:0;background:none;border:none;color:var(--text-3);cursor:pointer;font-size:18px;line-height:1;padding:0 0 0 4px">×</button>`;
  banner.style.cssText = `
    position:fixed;bottom:16px;left:50%;transform:translateX(-50%);
    display:flex;align-items:center;gap:12px;
    background:var(--surface);border:1px solid var(--border);
    border-radius:12px;padding:12px 16px;
    box-shadow:0 8px 32px rgba(0,0,0,0.18);
    z-index:9999;max-width:400px;width:calc(100% - 32px);
    animation:slideUp .25s ease;`;

  if (!document.getElementById('pwaKf')) {
    const s = document.createElement('style');
    s.id = 'pwaKf';
    s.textContent = '@keyframes slideUp{from{opacity:0;transform:translateX(-50%) translateY(16px)}to{opacity:1;transform:translateX(-50%) translateY(0)}}';
    document.head.appendChild(s);
  }
  document.body.appendChild(banner);

  document.getElementById('pwaInstallBtn').addEventListener('click', async () => {
    if (!_deferredInstallPrompt) return;
    _deferredInstallPrompt.prompt();
    const { outcome } = await _deferredInstallPrompt.userChoice;
    _deferredInstallPrompt = null;
    banner.remove();
    if (outcome === 'accepted') showToast('App installed!', 'success');
  });

  document.getElementById('pwaInstallClose').addEventListener('click', () => {
    sessionStorage.setItem('erp_install_dismissed', '1');
    banner.remove();
  });
}

window.addEventListener('appinstalled', () => {
  const b = document.getElementById('pwaInstallBanner');
  if (b) b.remove();
  showToast('Inventory ERP installed!', 'success');
});

/* ═══════════════════════════════════════════════════════════════
   SEARCHABLE SELECT WIDGET
   Converts plain <select> elements into a searchable dropdown.
   Usage: initSearchableSelects(containerElement?)
   ═══════════════════════════════════════════════════════════════ */
(function () {
  'use strict';

  /* Selectors that should become searchable */
  const SS_SEL = [
    'select[name*="product_id"]',
    'select.product-select',
    'select.group-select',
    '#qaGroupP1',
    '#qaGroupP2',
    '#fieldCompany',
    'select[name="mfg_id"]',
    'select[name="company_id"]',
  ].join(',');

  /* ── SearchableSelect class ─────────────────────────────────── */
  function SearchableSelect(sel) {
    if (sel._ss) return;
    sel._ss = this;
    this.sel = sel;
    this._items = [];
    this._open  = false;

    this._build();
    this._populate();
    this._syncDisplay();
    this._events();
  }

  SearchableSelect.prototype._build = function () {
    const sel = this.sel;

    /* Hide the native select — keep in DOM flow as 0×0 so it doesn't create a stacking context */
    sel.style.cssText = 'width:0;height:0;border:0;padding:0;margin:0;opacity:0;pointer-events:none;overflow:hidden;display:block;';

    /* Wrapper (position:relative so dropdown can be absolute inside it) */
    const wrap = document.createElement('div');
    wrap.className = 'ss-wrap';
    sel.parentNode.insertBefore(wrap, sel);
    wrap.appendChild(sel);             // move select inside wrapper
    this.wrap = wrap;

    /* Display button */
    const disp = document.createElement('div');
    disp.className = 'ss-display';
    disp.tabIndex  = 0;
    disp.setAttribute('role', 'combobox');
    disp.setAttribute('aria-haspopup', 'listbox');
    disp.setAttribute('aria-expanded', 'false');
    disp.innerHTML =
      '<span class="ss-display-text ss-placeholder"></span>' +
      '<svg class="icon icon-chevron-down" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-chevron-down"></use></svg>';
    wrap.insertBefore(disp, sel);
    this.disp      = disp;
    this.dispText  = disp.querySelector('.ss-display-text');

    /* Dropdown panel */
    const drop = document.createElement('div');
    drop.className = 'ss-dropdown';
    drop.setAttribute('hidden', '');
    drop.innerHTML =
      '<div class="ss-search-row"><input class="ss-search" type="text" placeholder="🔍  Type to search…" autocomplete="off" autocorrect="off" spellcheck="false"></div>' +
      '<div class="ss-list" role="listbox"></div>';
    wrap.appendChild(drop);
    this.drop   = drop;
    this.search = drop.querySelector('.ss-search');
    this.list   = drop.querySelector('.ss-list');
  };

  SearchableSelect.prototype._populate = function () {
    const sel = this.sel;
    this.list.innerHTML = '';
    this._items = [];
    this._placeholder = '';

    for (let i = 0; i < sel.options.length; i++) {
      const opt = sel.options[i];
      if (opt.value === '') {
        this._placeholder = opt.text;
        continue;
      }
      const div = document.createElement('div');
      div.className     = 'ss-item';
      div.dataset.val   = opt.value;
      div.dataset.label = opt.text;
      div.textContent   = opt.text;
      // Copy data-* from option (needed for group p1/p2 labels)
      for (const a of opt.attributes) {
        if (a.name.startsWith('data-')) div.setAttribute(a.name, a.value);
      }
      this.list.appendChild(div);
      this._items.push(div);
    }
  };

  SearchableSelect.prototype._syncDisplay = function () {
    const sel = this.sel;
    const val = sel.value;
    if (val) {
      const label = sel.options[sel.selectedIndex]?.text || val;
      this.dispText.textContent = label;
      this.dispText.classList.remove('ss-placeholder');
      this._items.forEach(d => d.classList.toggle('ss-sel', d.dataset.val === val));
    } else {
      this.dispText.textContent = this._placeholder || '— Select —';
      this.dispText.classList.add('ss-placeholder');
      this._items.forEach(d => d.classList.remove('ss-sel'));
    }
  };

  SearchableSelect.prototype._openDrop = function () {
    /* Close all other open dropdowns first */
    document.querySelectorAll('.ss-dropdown:not([hidden])').forEach(d => {
      if (d !== this.drop) {
        const other = d.closest('.ss-wrap')?._ssInst;
        if (other) other._closeDrop();
      }
    });
    this.drop.removeAttribute('hidden');
    this.disp.classList.add('ss-open');
    this.disp.setAttribute('aria-expanded', 'true');
    this._open = true;
    /* Reset search */
    this.search.value = '';
    this._filter('');
    /* Scroll selected into view */
    const sel = this.list.querySelector('.ss-sel');
    if (sel) sel.scrollIntoView({ block: 'nearest' });
    setTimeout(() => this.search.focus(), 20);
  };

  SearchableSelect.prototype._closeDrop = function () {
    this.drop.setAttribute('hidden', '');
    this.disp.classList.remove('ss-open');
    this.disp.setAttribute('aria-expanded', 'false');
    this._open = false;
  };

  SearchableSelect.prototype._pick = function (val, label) {
    this.sel.value = val;
    this.dispText.textContent = label;
    this.dispText.classList.remove('ss-placeholder');
    this._items.forEach(d => d.classList.toggle('ss-sel', d.dataset.val === val));
    this._closeDrop();
    /* Dispatch change so existing listeners (stock badge, totals, etc.) fire */
    this.sel.dispatchEvent(new Event('change', { bubbles: true }));
  };

  SearchableSelect.prototype._filter = function (q) {
    const lq = q.toLowerCase().trim();
    /* Remove previous no-match notice */
    this.list.querySelector('.ss-no-match')?.remove();
    let visible = 0;

    this._items.forEach(d => {
      const label = d.dataset.label.toLowerCase();
      if (!lq || label.includes(lq)) {
        d.classList.remove('ss-hide');
        /* Highlight matched portion */
        if (lq) {
          const idx = label.indexOf(lq);
          const orig = d.dataset.label;
          d.innerHTML = esc(orig.slice(0, idx)) +
            '<mark>' + esc(orig.slice(idx, idx + lq.length)) + '</mark>' +
            esc(orig.slice(idx + lq.length));
        } else {
          d.textContent = d.dataset.label;
        }
        visible++;
      } else {
        d.classList.add('ss-hide');
        d.textContent = d.dataset.label;
      }
    });

    if (visible === 0) {
      const nm = document.createElement('div');
      nm.className = 'ss-no-match';
      nm.textContent = lq ? `No match for "${q}"` : 'No options available';
      this.list.appendChild(nm);
    }
  };

  SearchableSelect.prototype._events = function () {
    const self = this;

    /* Store instance ref on wrap for cross-instance close */
    this.wrap._ssInst = this;

    /* Toggle on display click */
    this.disp.addEventListener('click', () => {
      self._open ? self._closeDrop() : self._openDrop();
    });

    /* Keyboard: open on Enter/Space/ArrowDown */
    this.disp.addEventListener('keydown', e => {
      if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') {
        e.preventDefault();
        self._openDrop();
      } else if (e.key === 'Escape') {
        self._closeDrop();
      }
    });

    /* Search input */
    this.search.addEventListener('input', () => self._filter(self.search.value));

    /* Enter in search: pick sole visible match */
    this.search.addEventListener('keydown', e => {
      if (e.key === 'Escape') { self._closeDrop(); self.disp.focus(); }
      if (e.key === 'Enter') {
        const vis = [...self._items].filter(d => !d.classList.contains('ss-hide'));
        if (vis.length === 1) { self._pick(vis[0].dataset.val, vis[0].dataset.label); self.disp.focus(); }
      }
    });

    /* Prevent dropdown from closing on mousedown inside */
    this.drop.addEventListener('mousedown', e => e.preventDefault());

    /* Item click */
    this.list.addEventListener('click', e => {
      const item = e.target.closest('.ss-item');
      if (!item || item.classList.contains('ss-hide')) return;
      self._pick(item.dataset.val, item.dataset.label);
    });

    /* Close on outside click — guard against deleted rows (listener stays on document) */
    const outsideClose = e => {
      if (!document.contains(self.wrap)) return; // row was deleted, ignore
      if (self._open && !self.wrap.contains(e.target)) self._closeDrop();
    };
    document.addEventListener('click', outsideClose, true);

    /* MutationObserver: rebuild option list when options change (Quick-Add injects new options).
       Only repopulate — do NOT syncDisplay here because the caller (QA handler) sets
       sel.value AFTER add(), then calls refresh() which does both. Syncing here would
       race and momentarily show the wrong selected label. */
    const mo = new MutationObserver(() => {
      self._populate();
      /* Re-sync only if dropdown is currently open so the live list updates */
      if (self._open) self._filter(self.search.value);
    });
    mo.observe(this.sel, { childList: true });
  };

  /* Public: force sync display (called by QA handler after setting .value) */
  SearchableSelect.prototype.refresh = function () {
    this._populate();
    this._syncDisplay();
  };

  /* ── Public helper ──────────────────────────────────────────── */

  /**
   * initSearchableSelects(scope?)
   * Initialise (or re-initialise after clone) all eligible selects
   * within `scope` (defaults to document).
   */
  function initSearchableSelects(scope) {
    const root = scope instanceof Element ? scope : document;

    /* Remove orphaned SS UI injected by cloneNode (no _ssInst backing) */
    root.querySelectorAll('.ss-wrap').forEach(w => {
      if (!w._ssInst) {
        /* Only rescue the real <select>; delete ss-display, ss-dropdown, etc. */
        const orphanSel = w.querySelector('select');
        if (orphanSel) w.parentNode.insertBefore(orphanSel, w);
        w.remove(); // removes wrapper along with dead ss-display / ss-dropdown
      }
    });

    /* Also cover the case where scope IS a .ss-wrap child */
    if (root.matches && root.matches(SS_SEL) && !root._ss) {
      new SearchableSelect(root);
      return;
    }

    root.querySelectorAll(SS_SEL).forEach(sel => {
      if (!sel._ss) new SearchableSelect(sel);
    });
  }

  window.initSearchableSelects = initSearchableSelects;
  window.SearchableSelect       = SearchableSelect;

  /* Auto-init on page load */
  document.addEventListener('DOMContentLoaded', () => initSearchableSelects());
})();

/* ═══════════════════════════════════════════════════════════════
   Phase 4: Shared table utilities — sort, bulk, URL state
════════════════════════════════════════════════════════════════ */

/**
 * initSort(storageKey, onChangeFn)
 * Wires up .sortable th clicks, persists to localStorage.
 * Returns { get() → {col,dir}, apply(root) }
 */
window.initSort = function(storageKey, onChangeFn) {
  const STORE = 'erp_sort_' + storageKey;
  let saved = {};
  try { saved = JSON.parse(localStorage.getItem(STORE)) || {}; } catch(e) {}
  let col = saved.col || '', dir = saved.dir || 'desc';

  function apply(root) {
    (root || document).querySelectorAll('th.sortable').forEach(th => {
      th.classList.remove('sort-asc', 'sort-desc');
      if (col && th.dataset.col === col)
        th.classList.add(dir === 'asc' ? 'sort-asc' : 'sort-desc');
      th.onclick = () => {
        if (col === th.dataset.col) dir = dir === 'asc' ? 'desc' : 'asc';
        else { col = th.dataset.col; dir = 'desc'; }
        localStorage.setItem(STORE, JSON.stringify({col, dir}));
        (root || document).querySelectorAll('th.sortable').forEach(t => t.classList.remove('sort-asc','sort-desc'));
        th.classList.add(dir === 'asc' ? 'sort-asc' : 'sort-desc');
        onChangeFn();
      };
    });
  }
  apply();
  return { get: () => ({col, dir}), apply };
};

/**
 * initBulkSelect(tbodyId, bulkBarId, countId, filterStripId?)
 * Returns { getSelected(), clear(), resync() }
 */
window.initBulkSelect = function(tbodyId, bulkBarId, countId, filterStripId) {
  const tbody = document.getElementById(tbodyId);
  const bar   = document.getElementById(bulkBarId);
  const cnt   = document.getElementById(countId);
  const strip = filterStripId ? document.getElementById(filterStripId) : null;
  let sel = new Set();

  function update() {
    cnt.textContent = sel.size + (sel.size === 1 ? ' row selected' : ' rows selected');
    const show = sel.size > 0;
    bar.style.display  = show ? '' : 'none';
    if (strip) strip.style.display = show ? 'none' : '';
  }

  function resync() {
    tbody.querySelectorAll('.row-check').forEach(cb => { cb.checked = sel.has(cb.value); });
    const all = document.getElementById('selectAll');
    if (!all) return;
    const vals = [...tbody.querySelectorAll('.row-check')].map(c => c.value);
    all.checked       = vals.length > 0 && vals.every(v => sel.has(v));
    all.indeterminate = sel.size > 0 && !all.checked && vals.some(v => sel.has(v));
  }

  const allCb = document.getElementById('selectAll');
  if (allCb) {
    allCb.addEventListener('change', () => {
      tbody.querySelectorAll('.row-check').forEach(cb => {
        allCb.checked ? sel.add(cb.value) : sel.delete(cb.value);
      });
      resync(); update();
    });
  }

  tbody.addEventListener('change', e => {
    if (!e.target.classList.contains('row-check')) return;
    e.target.checked ? sel.add(e.target.value) : sel.delete(e.target.value);
    resync(); update();
  });

  return {
    getSelected: () => [...sel],
    clear: ()    => { sel.clear(); resync(); update(); },
    resync,
  };
};

/**
 * urlState.push(params) / urlState.read()
 * Persist filter state to URL query string (replaceState, no history entry).
 */
window.urlState = {
  push(params) {
    const sp = new URLSearchParams();
    Object.entries(params).forEach(([k,v]) => {
      if (v !== '' && v !== null && v !== undefined && v !== 0 && v !== '0') sp.set(k, v);
    });
    const qs = sp.toString();
    history.replaceState({}, '', qs ? '?' + qs : location.pathname);
  },
  read() {
    const out = {};
    for (const [k,v] of new URLSearchParams(location.search)) out[k] = v;
    return out;
  }
};
