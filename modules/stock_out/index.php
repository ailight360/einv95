<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';

// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('stock_out')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Delivery Challans');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}

$parties = db()->query("SELECT id, name FROM companies ORDER BY name")->fetchAll();

// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Stock Transactions';
$GLOBALS['breadcrumb_page']  = 'Delivery Challans';
include_layout_header('Delivery Challans (DC)', 'stock_out');
?>

<div class="page-toolbar">
  <nav class="breadcrumb">
    <a href="<?= APP_BASE ?>/">Dashboard</a>
    <span class="bc-sep">/</span><span class="bc-group">Stock Transactions</span>
    <span class="bc-sep">/</span><span aria-current="page">Delivery Challans</span>
  </nav>
  <div class="page-actions">
    <button class="btn btn-ghost btn-sm" id="btnExportCsv">Export CSV</button>
    <a href="add.php" class="btn btn-primary btn-sm">+ New DC</a>
  </div>
</div>

<div class="filter-strip" id="filterStrip">
  <input type="text" class="form-control" id="srchDc" placeholder="Search DC no / party…" style="flex:1;min-width:160px">
  <select class="form-control" id="filterParty" style="min-width:140px">
    <option value="">All Parties</option>
    <?php foreach ($parties as $p): ?>
      <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <input type="date" class="form-control" id="fFrom" style="width:130px">
  <span style="color:var(--text-3);align-self:center">–</span>
  <input type="date" class="form-control" id="fTo" style="width:130px">
  <a href="#" class="btn-link text-sm" id="fReset" style="display:none;align-self:center;white-space:nowrap">Reset</a>
</div>

<!-- Stock Out table -->
<div class="table-shell">
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th class="sortable" data-col="so.id"># <span class="sort-icon"></span></th>
          <th class="sortable" data-col="so.dc_no">DC No <span class="sort-icon"></span></th>
          <th class="sortable" data-col="so.date">Date <span class="sort-icon"></span></th>
          <th class="sortable" data-col="c.name">Party <span class="sort-icon"></span></th>
          <th>Items</th>
          <th class="sortable text-right" data-col="total_qty">Total Qty <span class="sort-icon"></span></th>
          <th>Vehicle No</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="dcTbody"></tbody>
    </table>
  </div>
</div>
<div class="pagination" id="dcPagination"></div>

<!-- View Modal -->
<div class="modal-backdrop" id="viewModal" style="display:none">
  <div class="modal modal-lg">
    <div class="modal-header">
      <h3 class="modal-title" id="viewModalTitle">DC</h3>
      <button class="modal-close" id="viewModalClose" title="Close"><svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg></button>
    </div>
    <div class="modal-body" id="viewModalBody" style="padding:0"></div>
    <div class="modal-footer">
      <button class="btn btn-ghost" id="viewPrintBtn">Print</button>
    </div>
  </div>
</div>

<?php
require_once '../../includes/footer.php';
include_layout_footer_assets();
?>
<script>
const AJAX = `${window.APP_BASE || ''}/modules/stock_out/ajax_stock_out.php`;

/* ── state ── */
let currentPage = 1, currentSearch = '', currentParty = '';
let currentFrom = '', currentTo = '';
let _dcSort;

/* ── utils ── */
function fmt(n) { return parseFloat(n).toLocaleString('en', {minimumFractionDigits:2, maximumFractionDigits:2}); }
function esc(s) { return (s||'').toString().replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

/* ════════════════════════════════════════
   DC LIST
════════════════════════════════════════ */
async function loadTable(page = 1) {
  currentPage = page;
  showTableLoading('dcTbody', 8);
  const {col, dir} = _dcSort ? _dcSort.get() : {col:'', dir:'desc'};
  const r = await apiGet(
    `${AJAX}?action=list&page=${page}` +
    `&search=${encodeURIComponent(currentSearch)}&party_id=${currentParty}` +
    `&from=${currentFrom}&to=${currentTo}` +
    `&sort_col=${col}&sort_dir=${dir}`
  );
  updateFilterUrl();
  const tbody = document.getElementById('dcTbody');
  if (!r.success || !r.rows.length) {
    tbody.innerHTML = `<tr><td colspan="8" class="empty-cell2">No delivery challans found.</td></tr>`;
    document.getElementById('dcPagination').innerHTML = '';
    return;
  }
  tbody.innerHTML = r.rows.map(row => {
    const itemsCount = row.items_count || 0;
    const totalQty = row.total_qty || 0;
    return `<tr data-id="${row.id}">
      <td class="mono" style="color:var(--text-3);font-size:11px">${row.id}</td>
      <td><strong>${esc(row.dc_no || 'DC-'+row.id)}</strong></td>
      <td class="mono">${row.date}</td>
      <td>${esc(row.party)}</td>
      <td><span class="badge badge-blue">${itemsCount}</span></td>
      <td class="mono text-right-med">${fmt(totalQty)}</td>
      <td>${esc(row.vehicle_no || '—')}</td>
      <td>
        <div style="display:flex;gap:3px;flex-wrap:wrap;align-items:center">
          <button class="btn btn-icon-xs btn-act-view" onclick="openView(${row.id})" title="View"><svg class="icon icon-eye" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-eye"></use></svg></button>
          <a href="${window.APP_BASE||''}/modules/stock_out/print.php?id=${row.id}" target="_blank" class="btn btn-icon-xs btn-act-print" title="Print"><svg class="icon icon-print" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg></a>
        </div>
      </td>
    </tr>`;
  }).join('');
  buildPagination('dcPagination', r.total, r.per_page, r.page, loadTable);
}

/* ── filters ── */
const srch = document.getElementById('srchDc');
srch.addEventListener('input', debounce(() => { currentSearch = srch.value; loadTable(1); }));
document.getElementById('filterParty').addEventListener('change', e => { currentParty = e.target.value; loadTable(1); });
document.getElementById('fFrom').addEventListener('change', e => { currentFrom = e.target.value; loadTable(1); });
document.getElementById('fTo').addEventListener('change',   e => { currentTo   = e.target.value; loadTable(1); });
document.getElementById('fReset').addEventListener('click', e => {
  e.preventDefault();
  currentSearch = ''; currentParty = '';
  currentFrom = ''; currentTo = '';
  srch.value = '';
  document.getElementById('filterParty').value = '';
  document.getElementById('fFrom').value = '';
  document.getElementById('fTo').value   = '';
  loadTable(1);
});

/* ════════════════════════════════════════
   VIEW DC
════════════════════════════════════════ */
async function openView(id) {
  const r = await apiGet(`${AJAX}?action=view&id=${id}`);
  if (!r.success) { showToast(r.error, 'error'); return; }
  const h = r.header;
  document.getElementById('viewModalTitle').textContent = `DC #${h.id}`;

  const itemRows = r.items.map(i => `
    <tr>
      <td>${i.row_type === 'group' ? '<span class="badge badge-green">Group</span>' : '<span class="badge badge-blue">Single</span>'}</td>
      <td>${i.row_type === 'group' ? (esc(i.group_name) || '—') : (esc(i.product_name) || '—')}</td>
      <td class="text-right">${fmt(parseFloat(i.qty||0))}</td>
      <td>${esc(i.qty_uom_name || '')}</td>
    </tr>`).join('');

  document.getElementById('viewModalBody').innerHTML = `
    <div style="padding:16px 20px">
      <div class="grid-4" style="margin-bottom:14px;font-size:13px">
        <div><span class="c-text2">DC No:</span> <strong>${esc(h.dc_no || 'DC-'+h.id)}</strong></div>
        <div><span class="c-text2">Date:</span> <strong>${h.date}</strong></div>
        <div><span class="c-text2">Party:</span> <strong>${esc(h.party)}</strong></div>
        <div><span class="c-text2">Vehicle:</span> <strong>${esc(h.vehicle_no || '—')}</strong></div>
      </div>
      <div class="table-wrap">
        <table class="data-table">
          <thead><tr><th>Type</th><th>Product</th><th class="text-right">Qty</th><th>Unit</th></tr></thead>
          <tbody>${itemRows}</tbody>
        </table>
      </div>
    </div>`;

  document.getElementById('viewPrintBtn').onclick = () =>
    window.open(`${window.APP_BASE||''}/modules/stock_out/print.php?id=${id}`, '_blank');
  openModal('viewModal');
}

/* ── Export CSV ── */
async function exportCsv() {
  const {col, dir} = _dcSort ? _dcSort.get() : {col:'', dir:'desc'};
  const q = new URLSearchParams({
    action: 'export_csv',
    search: currentSearch,
    party_id: currentParty,
    from: currentFrom,
    to: currentTo,
    sort_col: col,
    sort_dir: dir
  });
  window.location.href = `${AJAX}?${q.toString()}`;
}

/* ── init ── */
(function initStockOutPage() {
  document.getElementById('viewModalClose').addEventListener('click', () => closeModal('viewModal'));
  document.getElementById('viewModal').addEventListener('click', e => { if (e.target.id === 'viewModal') closeModal('viewModal'); });
  document.getElementById('btnExportCsv').addEventListener('click', exportCsv);
  _dcSort = initSort('stock_out', () => loadTable(1));

  /* Restore URL filter state */
  (function restoreUrlState() {
    const p = urlState.read();
    if (p.q)       { currentSearch = p.q; srch.value = p.q; }
    if (p.party)   { currentParty = p.party; document.getElementById('filterParty').value = p.party; }
    if (p.from)    { currentFrom = p.from; document.getElementById('fFrom').value = p.from; }
    if (p.to)      { currentTo   = p.to;   document.getElementById('fTo').value   = p.to; }
  })();

  loadTable(1);
})();
</script>
<?php include_layout_footer_close(); ?>
