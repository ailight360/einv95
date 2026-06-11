<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';

// Admin-only page
if (!is_admin()) {
    header('Location: ../../index.php');
    exit;
}

// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('activity_log')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Audit Log');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}

// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'System';
$GLOBALS['breadcrumb_page']  = 'Audit Log';
include_layout_header('Audit Log', 'activity_log');
?>

<!-- ═══════════════════════════════════════════════════════════════
     PAGE TOOLBAR
═══════════════════════════════════════════════════════════════ -->
<div class="page-toolbar">
  <div class="breadcrumb-bar">
    <nav class="breadcrumb">
      <a href="<?= BASE ?>/dashboard.php" class="breadcrumb-link">Dashboard</a>
      <span class="breadcrumb-sep">/</span>
      <span class="breadcrumb-link">System</span>
      <span class="breadcrumb-sep">/</span>
      <span class="breadcrumb-current">Audit Log</span>
    </nav>
  </div>
  <div class="page-actions">
    <button type="button" id="btnExport" class="btn btn-primary btn-sm">
      <svg class="icon icon-download icon-16" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-download"></use></svg>
      Export CSV
    </button>
    <button type="button" id="btnPurge" class="btn btn-ghost btn-sm c-danger">
      <svg class="icon icon-trash-2 icon-16" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash-2"></use></svg>
      Delete Logs
    </button>
  </div>
</div>

<div class="filter-strip">
  <div class="search-bar" style="flex:1;max-width:320px">
    <svg class="icon icon-search" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-search"></use></svg>
    <input type="text" id="searchInput" placeholder="Search action / user…">
  </div>
  <select id="filterUser" class="form-control" style="width:150px">
    <option value="">All Users</option>
  </select>
  <select id="filterModule" class="form-control" style="width:140px">
    <option value="">All Modules</option>
  </select>
  <input type="date" id="filterFrom" class="form-control" style="width:140px" title="Date From">
  <span class="hint" style="padding:0 4px">–</span>
  <input type="date" id="filterTo" class="form-control" style="width:140px" title="Date To">
  <a href="#" id="btnClearFilters" class="reset-link" style="display:none">Reset</a>
</div>

<!-- ═══════════════════════════════════════════════════════════════
     TABLE SHELL
═══════════════════════════════════════════════════════════════ -->
<div class="table-shell">
  <div class="table-wrap">
    <table class="data-table" id="logTable">
      <thead>
        <tr>
          <th class="sortable-th" data-col="id">#<span class="sort-indicator"></span></th>
          <th class="sortable-th" data-col="created_at">Timestamp<span class="sort-indicator"></span></th>
          <th class="sortable-th" data-col="username">User<span class="sort-indicator"></span></th>
          <th class="sortable-th" data-col="module">Module<span class="sort-indicator"></span></th>
          <th class="sortable-th" data-col="action">Action<span class="sort-indicator"></span></th>
          <th>IP</th>
          <th>Details ▸</th>
        </tr>
      </thead>
      <tbody id="logTbody">
        <tr><td colspan="7"><div class="empty-state"><p>Loading…</p></div></td></tr>
      </tbody>
    </table>
  </div>
</div>
<div class="pagination" id="logPagination"></div>

<!-- Purge modal -->
<div id="purgeModal" class="modal-backdrop" style="display:none">
    <div class="modal-box" style="max-width:380px">
        <h3 class="mb-14">Purge Old Log Entries</h3>
        <p style="font-size:13px;color:var(--text-2);margin-bottom:16px">
            Permanently delete log entries older than the specified number of days. Enter <strong>0</strong> to delete all entries.<br>
            <strong>This cannot be undone.</strong>
        </p>
        <div class="form-group mb-18">
            <label class="form-label">Delete entries older than</label>
            <div style="display:flex;align-items:center;gap:8px">
                <input type="number" id="purgedays" class="form-control" style="width:100px" value="90" min="0" title="Enter 0 to delete all log entries">
                <span style="color:var(--text-2);font-size:13px">days</span>
            </div>
        </div>
        <div style="display:flex;gap:10px">
            <button type="button" id="confirmPurge" class="btn btn-danger">Delete</button>
            <button type="button" onclick="document.getElementById('purgeModal').style.display='none'" class="btn btn-ghost">Cancel</button>
        </div>
    </div>
</div>

<?php
require_once '../../includes/footer.php';
include_layout_footer_assets();
?>
<script>
// Module badge colours
const MODULE_COLORS = {
    auth:          'var(--text-3)',
    stock_in:      '#0ea5e9',
    stock_out:     '#8b5cf6',
    billing:       '#f59e0b',
    quotation:     '#10b981',
    work_order:    '#ef4444',
    resin:         '#ec4899',
    settings:      '#6b7280',
    activity_log:  '#374151',
};

const ACTION_COLORS = {
    create:         '#16a34a',
    update:         '#2563eb',
    delete:         '#dc2626',
    login:          '#0ea5e9',
    logout:         '#6b7280',
    void:           '#dc2626',
    add_payment:    '#16a34a',
    delete_payment: '#dc2626',
    set_status:     '#f59e0b',
    duplicate:      '#8b5cf6',
    link_so:        '#10b981',
    unlink_so:      '#ef4444',
    save_profile:   '#2563eb',
    add_dropdown:   '#16a34a',
    edit_dropdown:  '#2563eb',
    delete_dropdown:'#dc2626',
    add_group:      '#16a34a',
    edit_group:     '#2563eb',
    delete_group:   '#dc2626',
    add_company:    '#16a34a',
    edit_company:   '#2563eb',
    delete_company: '#dc2626',
    purge:          '#dc2626',
};

let currentPage = 1;

function getFilters() {
    return {
        search:        document.getElementById('searchInput').value,
        module:        document.getElementById('filterModule').value,
        action_filter: document.getElementById('filterAction').value,
        user:          document.getElementById('filterUser').value,
        from:          document.getElementById('filterFrom').value,
        to:            document.getElementById('filterTo').value,
    };
}

async function loadFilterOptions() {
    const r = await apiGet(`${BASE}/modules/activity_log/ajax_activity_log.php?action=filter_options`);
    if (!r.success) return;

    const modSel = document.getElementById('filterModule');
    r.modules.forEach(m => {
        const o = document.createElement('option');
        o.value = m; o.textContent = m.replace(/_/g,' ').replace(/\b\w/g,c=>c.toUpperCase());
        modSel.appendChild(o);
    });

    const actSel = document.getElementById('filterAction');
    r.actions.forEach(a => {
        const o = document.createElement('option');
        o.value = a; o.textContent = a.replace(/_/g,' ').replace(/\b\w/g,c=>c.toUpperCase());
        actSel.appendChild(o);
    });

    const uSel = document.getElementById('filterUser');
    r.users.forEach(u => {
        const o = document.createElement('option');
        o.value = u; o.textContent = u;
        uSel.appendChild(o);
    });
}

async function loadTable(page = 1) {
    currentPage = page;
    showTableLoading('logTbody', 7);

    const f = getFilters();
    const qs = new URLSearchParams({
        action: 'list', page,
        ...Object.fromEntries(Object.entries(f).filter(([,v]) => v !== ''))
    }).toString();

    const r = await apiGet(`${BASE}/modules/activity_log/ajax_activity_log.php?${qs}`);
    const tbody = document.getElementById('logTbody');

    if (!r.success || !r.rows.length) {
        tbody.innerHTML = `<tr><td colspan="7"><div class="empty-state">
            <svg class="icon icon-info" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-info"></use></svg>
            <p>No log entries found.</p></div></td></tr>`;
        document.getElementById('logPagination').innerHTML = '';
        return;
    }

    tbody.innerHTML = r.rows.map(row => {
        const dt    = row.created_at.replace('T',' ');
        const mCol  = MODULE_COLORS[row.module] || '#6b7280';
        const aCol  = ACTION_COLORS[row.action] || '#374151';
        const recId = row.record_id ? `<span style="color:var(--text-3);font-size:11px"> #${row.record_id}</span>` : '';
        return `<tr>
            <td><span class="badge badge-gray">${row.id}</span></td>
            <td style="white-space:nowrap;font-size:12px">${dt}</td>
            <td>
                <span class="fw-500">${esc(row.username)}</span>
                ${row.full_name !== row.username ? `<br><span class="hint">${esc(row.full_name)}</span>` : ''}
            </td>
            <td>
                <span class="badge" style="background:color-mix(in srgb,${mCol} 12%,transparent);color:${mCol};border:1px solid color-mix(in srgb,${mCol} 25%,transparent)">
                    ${esc(row.module)}
                </span>
            </td>
            <td>
                <span class="badge" style="background:color-mix(in srgb,${aCol} 12%,transparent);color:${aCol};border:1px solid color-mix(in srgb,${aCol} 25%,transparent)">
                    ${esc(row.action)}
                </span>
                ${recId}
            </td>
            <td style="font-size:13px;max-width:320px;word-break:break-word">${esc(row.detail)}</td>
            <td class="hint">${esc(row.ip_address)}</td>
        </tr>`;
    }).join('');

    buildPagination('logPagination', r.total, r.per_page, r.page, p => loadTable(p));
}

// esc() replaced by global esc() from app.js — CLEAN-03

//    Filters            
const debouncedLoad = debounce(() => loadTable(1), 300);
document.getElementById('searchInput').addEventListener('input', debouncedLoad);
document.getElementById('filterModule').addEventListener('change', () => loadTable(1));
document.getElementById('filterAction').addEventListener('change', () => loadTable(1));
document.getElementById('filterUser').addEventListener('change', () => loadTable(1));
document.getElementById('filterFrom').addEventListener('change', () => loadTable(1));
document.getElementById('filterTo').addEventListener('change', () => loadTable(1));

document.getElementById('btnClearFilters').addEventListener('click', () => {
    document.getElementById('searchInput').value = '';
    document.getElementById('filterModule').value = '';
    document.getElementById('filterAction').value = '';
    document.getElementById('filterUser').value = '';
    document.getElementById('filterFrom').value = '';
    document.getElementById('filterTo').value = '';
    loadTable(1);
});

//    Export CSV         
document.getElementById('btnExport').addEventListener('click', async () => {
    const f = getFilters();
    const qs = new URLSearchParams({
        action: 'list', page: 1, per_page: 5000,
        ...Object.fromEntries(Object.entries(f).filter(([,v]) => v !== ''))
    }).toString();

    const r = await apiGet(`${BASE}/modules/activity_log/ajax_activity_log.php?${qs}`);
    if (!r.success || !r.rows.length) { showToast('No data to export.', 'error'); return; }

    const headers = ['ID','Date','Username','Full Name','Module','Action','Detail','Record ID','IP'];
    const rows = r.rows.map(row => [
        row.id, row.created_at, row.username, row.full_name,
        row.module, row.action, row.detail, row.record_id ?? '', row.ip_address
    ]);

    const csvContent = [headers, ...rows]
        .map(r => r.map(v => `"${String(v ?? '').replace(/"/g,'""')}"`).join(','))
        .join('\n');

    const blob = new Blob([csvContent], { type: 'text/csv' });
    const url  = URL.createObjectURL(blob);
    const a    = document.createElement('a');
    a.href = url;
    a.download = `activity_log_${new Date().toISOString().slice(0,10)}.csv`;
    a.click();
    URL.revokeObjectURL(url);
});

// ── Purge ──────────────────────────────────────────────────
document.getElementById('btnPurge').addEventListener('click', () => {
    document.getElementById('purgeModal').style.display = 'flex';
});
document.getElementById('confirmPurge').addEventListener('click', async () => {
    const days = parseInt(document.getElementById('purgedays').value, 10);
    if (isNaN(days) || days < 0) {
        showToast('Enter a valid number of days (0 = delete all).', 'error');
        return;
    }
    const label = days === 0 ? 'ALL log entries' : `entries older than ${days} days`;
    if (confirm(`Delete ${label}? This cannot be undone.`)) {
        const r = await apiPost(
            `${BASE}/modules/activity_log/ajax_activity_log.php`,
            { action: 'purge', days }
        );
        document.getElementById('purgeModal').style.display = 'none';
        if (r.success) {
            showToast(`Purged ${r.deleted} entries.`, 'success');
            loadFilterOptions();
            loadTable(1);
        } else {
            showToast(r.error || 'Error', 'error');
        }
    }
});



// app.js is loaded in the footer BEFORE this inline script, so DOMContentLoaded
// has already fired by the time this code runs â€” call directly instead.
(async () => {
    await loadFilterOptions();
    loadTable(1);
})();
</script>
<?php include_layout_footer_close(); ?>
