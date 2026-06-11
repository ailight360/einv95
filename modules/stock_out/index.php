<?php
require_once '../../includes/config.php';
require_once '../../includes/header.php';
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('stock_out')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Delivery Invoice');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Stock Transactions';
$GLOBALS['breadcrumb_page']  = 'Delivery Challans';
include_layout_header('Delivery Challans', 'stock_out');
?>

<div class="page-header">
  <div>
    <h2 class="page-title">Delivery Challans</h2>
    <p class="page-subtitle">Record outgoing deliveries and dispatch</p>
  </div>
  <a href="add.php" class="btn btn-primary">+ New Delivery Invoice</a>
</div>

<div class="card">
    <div class="card-header">
        <span class="card-title">Delivery Challans</span>
    </div>

    <div style="display:flex;align-items:center;gap:10px;margin-bottom:16px;flex-wrap:wrap">
        <div class="search-bar" style="max-width:340px;flex:1">
            <svg class="icon icon-search" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-search"></use></svg>
            <input type="text" id="searchInput" placeholder="Search by ID, invoice, company, date…">
        </div>
    </div>

    <div class="table-wrap">
        <table class="data-table" id="soTable">
            <thead><tr>
                <th>#</th>
                <th>Date</th>
                <th>DI No</th>
                <th>Company</th>
                <th>Total Qty</th>
                <th>Action</th>
            </tr></thead>
            <tbody id="soTbody">
                <tr><td colspan="6"><div class="empty-state"><p>Loading…</p></div></td></tr>
            </tbody>
        </table>
    </div>
    <div class="pagination" id="soPagination"></div>
</div>

<!-- ── View Modal ────────────────────────────────────────────── -->
<div id="viewModal" class="modal-backdrop" style="display:none">
    <div class="modal-box" style="max-width:720px;width:95%;text-align:left">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
            <h3 id="viewModalTitle">Delivery Invoice #</h3>
            <button onclick="document.getElementById('viewModal').style.display='none'"
                class="btn-close-inline" title="Close"><svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg></button>
        </div>
        <div id="viewModalBody"></div>
        <div style="margin-top:16px;display:flex;gap:8px">
            <button id="viewPrintBtn" class="btn btn-icon-xs btn-act-print" title="Print"><svg class="icon icon-print icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg></button>
            <button id="viewEditBtn" class="btn btn-icon-xs btn-act-edit" title="Edit"><svg class="icon icon-edit icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg></button>
        </div>
    </div>
</div>
<?php
require_once '../../includes/footer.php';
include_layout_footer_assets();
?>
<script>
// Inline fallback — app.js may not be parsed yet when loadTable() first runs
if (typeof showTableLoading === 'undefined') {
  function showTableLoading(tbodyId, colspan = 7) {
    const el = document.getElementById(tbodyId);
    if (el) el.innerHTML = `<tr><td colspan="${colspan}"><div class="table-loading"><div class="spinner"></div><span>Loading…</span></div></td></tr>`;
  }
  window.showTableLoading = showTableLoading;
}
// BASE is defined globally in app.js
let currentPage   = 1;
let currentSearch = '';

async function loadTable(page = 1, search = '') {
    currentPage   = page;
    currentSearch = search;
    showTableLoading('soTbody', 6);
    const r = await apiGet(
        `${BASE}/modules/stock_out/ajax_stock_out.php?action=list&page=${page}&search=${encodeURIComponent(search)}`);
    const tbody = document.getElementById('soTbody');

    if (!r.success || !r.rows.length) {
        tbody.innerHTML = `<tr><td colspan="6"><div class="empty-state">
            <svg class="icon icon-download" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-download"></use></svg>
            <p>No records found.</p></div></td></tr>`;
        document.getElementById('soPagination').innerHTML = '';
        return;
    }

    tbody.innerHTML = r.rows.map(row => {
        const qtyStr = Object.entries(row.total_qty || {})
            .map(([u,v]) => `<span class="badge badge-blue">${fmtNum(v)} ${esc(u)}</span>`)
            .join(' ') || '—';
        const inv = row.invoice
            ? `<span class="badge badge-green">${esc(row.invoice)}</span>`
            : '<span class="badge badge-gray">—</span>';
        return `<tr>
            <td><span class="badge badge-gray">${esc(String(row.id))}</span></td>
            <td>${esc(row.date)}</td>
            <td>${inv}</td>
            <td>${esc(row.company)}</td>
            <td>${qtyStr}</td>
            <td class="table-actions">
                <button class="btn btn-icon-xs btn-act-view btn-view"   data-id="${row.id}" title="View"><svg class="icon icon-eye" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-eye"></use></svg></button>
                <a href="add.php?edit=${row.id}"                class="btn btn-icon-xs btn-act-edit" title="Edit"><svg class="icon icon-edit" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg></a>
                <a href="${BASE}/modules/billing/index.php?so_id=${row.id}" class="btn btn-icon-xs btn-act-invoice" title="Create/View Invoice"><svg class="icon icon-file-text" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-file-text"></use></svg></a>
                <a href="print.php?id=${row.id}" target="_blank" class="btn btn-icon-xs btn-act-print" title="Print"><svg class="icon icon-print" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg></a>
                <button class="btn btn-icon-xs btn-danger btn-delete" data-id="${row.id}" title="Delete"><svg class="icon icon-trash" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button>
            </td>
        </tr>`;
    }).join('');

    buildPagination('soPagination', r.total, r.per_page, r.page,
        p => loadTable(p, currentSearch));
}

function fmtNum(n) {
    const v = parseFloat(n);
    if (v % 1 === 0) return v.toLocaleString('en');
    return parseFloat(v.toFixed(3)).toLocaleString('en', { maximumFractionDigits: 3 });
}

/* Search */
document.getElementById('searchInput').addEventListener('input',
    debounce(e => loadTable(1, e.target.value)));

/* Actions */
document.getElementById('soTbody').addEventListener('click', async e => {

    /* Delete */
    if (e.target.classList.contains('btn-delete')) {
        const id = e.target.dataset.id;
        confirmAction('Delete Delivery Invoice', `Delete record #${id}? This cannot be undone.`, async () => {
            const r = await apiPost(`${BASE}/modules/stock_out/ajax_stock_out.php`, { action:'delete', id });
            if (r.success) { showToast('Deleted.', 'success'); loadTable(currentPage, currentSearch); }
            else showToast(r.error || 'Error', 'error');
        });
    }

    /* View */
    if (e.target.classList.contains('btn-view')) {
        const id = e.target.dataset.id;
        await openViewModal(id);
    }
});

async function openViewModal(id) {
    const r = await apiGet(`${BASE}/modules/stock_out/ajax_stock_out.php?action=view&id=${id}`);
    if (!r.success) { showToast('Error loading record', 'error'); return; }

    const h = r.header;
    document.getElementById('viewModalTitle').textContent = `Delivery Invoice #${h.id}`;

    /* totals */
    const qtyMap = {};
    r.items.forEach(i => {
        if (i.qty > 0 && i.qty_uom_name) qtyMap[i.qty_uom_name] = (qtyMap[i.qty_uom_name] || 0) + parseFloat(i.qty);
    });
    const qtyStr = Object.entries(qtyMap).map(([u,v]) =>
        `<span class="badge badge-blue">${fmtNum(v)} ${u}</span>`).join(' ') || '—';

    const itemRows = r.items.map((i,idx) => `
        <tr>
            <td>${idx+1}</td>
            <td>${i.row_type==='group'
                ? '<span class="badge badge-green">Group</span>'
                : '<span class="badge badge-blue">Single</span>'}</td>
            <td>${i.row_type==='group' ? (i.group_name||'—') : (i.product_name||'—')}</td>
            <td>${fmtNum(parseFloat(i.qty||0))} ${i.qty_uom_name||''}</td>
        </tr>`).join('');

    const noteHtml = h.note
        ? `<div style="background:var(--surface-2);border:1px solid var(--border);border-radius:var(--radius);padding:10px 14px;font-size:13px;color:var(--text-2);margin-bottom:12px">
               <strong style="font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:var(--text-3)">Note</strong><br>
               ${h.note.replace(/\n/g,'<br>')}
           </div>` : '';

    document.getElementById('viewModalBody').innerHTML = `
        <div class="grid-4" style="margin-bottom:14px;font-size:13px">
            <div><span class="c-text2">Date:</span> <strong>${esc(h.date)}</strong></div>
            <div><span class="c-text2">Invoice:</span> <strong>${esc(h.invoice)||'—'}</strong></div>
            <div><span class="c-text2">Company:</span> <strong>${esc(h.company)}</strong></div>
            <div><span class="c-text2">Address:</span> <span class="fs-12">${esc(h.company_address)||'—'}</span></div>
        </div>
        <div class="table-wrap mb-12">
            <table class="data-table">
    <thead><tr><th>#</th><th>Type</th><th>Product</th><th>Qty</th></tr></thead>
                <tbody>${itemRows}</tbody>
            </table>
        </div>
        ${noteHtml}
        <div class="totals-bar">
            <span class="total-label">Total Qty:</span> ${qtyStr}
        </div>`;

    document.getElementById('viewPrintBtn').onclick = () =>
        window.open(`${BASE}/modules/stock_out/print.php?id=${id}`, '_blank');
    document.getElementById('viewEditBtn').onclick = () =>
        window.location.href = `add.php?edit=${id}`;
    document.getElementById('viewModal').style.display = 'flex';
}

// Initialise after DOM + app.js are both ready
loadTable(); // DOM already ready — app.js loaded before this script
</script>
<?php include_layout_footer_close(); ?>
