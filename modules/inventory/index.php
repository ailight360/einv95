<?php
require_once '../../includes/config.php';
require_once '../../includes/header.php';
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('inventory')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Inventory');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Inventory';
$GLOBALS['breadcrumb_page']  = 'Stock Overview';
include_layout_header('Inventory', 'inventory');

/* ── Fetch groups for dropdown ── */
$groups = db()->query("SELECT id, name FROM group_products ORDER BY name")->fetchAll();
?>

<!-- ═══════════════════════════════════════════════════════════════
     PAGE TOOLBAR
═══════════════════════════════════════════════════════════════ -->
<div class="page-header">
  <div>
    <h2 class="page-title">Stock Overview</h2>
    <p class="page-subtitle">Live stock position across all products</p>
  </div>
  <div style="display:flex;gap:8px">
    <button class="btn btn-ghost" id="btnPrintInventory">
      <svg class="icon icon-print icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg>
      Print Inventory
    </button>
    <button class="btn btn-ghost" id="btnExportCsv">
      <svg class="icon icon-download icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-download"></use></svg>
      Export CSV
    </button>
  </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════
     FILTER STRIP
═══════════════════════════════════════════════════════════════ -->
<div class="card mb-14">
  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
    <div class="search-bar" style="flex:1;min-width:200px">
      <svg class="icon icon-search" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-search"></use></svg>
      <input type="text" id="invSearch" placeholder="Search item / code…">
    </div>
    <div class="form-group" style="margin:0;min-width:160px">
      <label class="form-label">Group</label>
      <select id="filterGroup" class="form-control">
        <option value="">All Groups</option>
        <?php foreach ($groups as $g): ?>
          <option value="<?= $g['id'] ?>"><?= htmlspecialchars($g['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group" style="margin:0;min-width:160px">
      <label class="form-label">Status</label>
      <select id="filterStatus" class="form-control">
        <option value="">All</option>
        <option value="in_stock">In Stock</option>
        <option value="low_stock">Low Stock</option>
        <option value="out_of_stock">Out of Stock</option>
      </select>
    </div>
    <a href="#" id="btnResetFilters" class="btn btn-ghost" style="margin-bottom:2px;display:none">Reset</a>
  </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════
     DATA TABLE
═══════════════════════════════════════════════════════════════ -->
<div class="table-shell">
  <div class="table-wrap">
    <table class="data-table" id="invTable">
      <thead>
        <tr>
          <th class="sortable-th" data-col="item_code">#</th>
          <th class="sortable-th" data-col="item_code">Item Code</th>
          <th class="sortable-th" data-col="item_name">Item Name</th>
          <th class="sortable-th" data-col="group_name">Group</th>
          <th class="sortable-th" data-col="unit">Unit</th>
          <th class="sortable-th" data-col="in_hand">In Hand</th>
          <th class="sortable-th" data-col="reserved">Reserved</th>
          <th class="sortable-th" data-col="available">Available</th>
          <th class="sortable-th" data-col="value">Value</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="invTbody"></tbody>
    </table>
  </div>
</div>
<div class="pagination" id="invPagination"></div>

<?php require_once '../../includes/footer.php'; include_layout_footer_assets(); ?>
<script>
const AJAX = window.APP_BASE + '/modules/inventory/ajax_inventory.php';
let currentPage = 1;
const MODULE_KEY = 'erp_sort_inventory';

/* ── URL State Management ─────────────────────────────────────── */
const urlState = {
  read() {
    const params = new URLSearchParams(window.location.search);
    return {
      search: params.get('search') || '',
      group_id: params.get('group_id') || '',
      status: params.get('status') || '',
      sort_col: params.get('sort_col') || localStorage.getItem(MODULE_KEY) || 'item_name',
      sort_dir: params.get('sort_dir') || localStorage.getItem(MODULE_KEY + '_dir') || 'ASC'
    };
  },
  push(state) {
    const params = new URLSearchParams();
    if (state.search) params.set('search', state.search);
    if (state.group_id) params.set('group_id', state.group_id);
    if (state.status) params.set('status', state.status);
    if (state.sort_col && state.sort_col !== 'item_name') params.set('sort_col', state.sort_col);
    if (state.sort_dir && state.sort_dir !== 'ASC') params.set('sort_dir', state.sort_dir);
    const newUrl = params.toString() ? '?' + params.toString() : window.location.pathname;
    window.history.pushState({}, '', newUrl);
    localStorage.setItem(MODULE_KEY, state.sort_col || 'item_name');
    localStorage.setItem(MODULE_KEY + '_dir', state.sort_dir || 'ASC');
  }
};

/* ── Helpers ───────────────────────────────────────────────── */
function esc(s) { return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
function fmtMoney(n) { return Number(n||0).toLocaleString('en-BD', {minimumFractionDigits:2, maximumFractionDigits:2}); }

function getFilters() {
  return {
    search: document.getElementById('invSearch').value,
    group_id: document.getElementById('filterGroup').value,
    status: document.getElementById('filterStatus').value
  };
}

function hasActiveFilters() {
  const f = getFilters();
  const s = urlState.read();
  return !!(f.search || f.group_id || f.status || (s.sort_col && s.sort_col !== 'item_name'));
}

/* ── Load Table ─────────────────────────────────────────────── */
async function loadTable(page = 1) {
  currentPage = page;
  showTableLoading('invTbody', 10);
  
  const f = getFilters();
  const s = urlState.read();
  
  const params = new URLSearchParams({
    action: 'list',
    page,
    search: f.search,
    group_id: f.group_id,
    status: f.status,
    sort_col: s.sort_col,
    sort_dir: s.sort_dir
  });
  
  const r = await apiGet(AJAX + '?' + params.toString());
  const tbody = document.getElementById('invTbody');
  
  if (!r.success || !r.rows.length) {
    tbody.innerHTML = '<tr><td colspan="10"><div class="empty-state"><svg class="icon icon-info" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-info"></use></svg><p>No inventory items found.</p></div></td></tr>';
    document.getElementById('invPagination').innerHTML = '';
    document.getElementById('btnResetFilters').style.display = hasActiveFilters() ? '' : 'none';
    return;
  }
  
  tbody.innerHTML = r.rows.map((row, i) => {
    let rowClass = '';
    if (row.status === 'out_of_stock') rowClass = 'row-danger';
    else if (row.status === 'low_stock') rowClass = 'row-warning';
    
    return `<tr class="${rowClass}">
      <td class="hint">${(page-1)*r.per_page+i+1}</td>
      <td style="font-family:monospace;font-size:12px">${esc(row.item_code||'')}</td>
      <td><strong>${esc(row.item_name)}</strong></td>
      <td>${esc(row.group_name||'<span class="c-text3">—</span>')}</td>
      <td>${esc(row.unit||'')}</td>
      <td style="text-align:right;font-family:var(--font-mono)">${esc(row.in_hand||0)}</td>
      <td style="text-align:right;font-family:var(--font-mono)">${esc(row.reserved||0)}</td>
      <td style="text-align:right;font-family:var(--font-mono);font-weight:600">${esc(row.available||0)}</td>
      <td style="text-align:right;font-family:var(--font-mono)">${fmtMoney(row.value||0)}</td>
      <td>
        <div style="display:flex;gap:3px;align-items:center">
          <a href="ledger.php?id=${row.id}" class="btn btn-icon-xs btn-act-view" title="Ledger">
            <svg class="icon icon-book-open icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-book-open"></use></svg>
          </a>
          ${canEdit ? `<button class="btn btn-icon-xs btn-act-edit" title="Adjust" onclick="adjustStock(${row.id})">
            <svg class="icon icon-edit icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg>
          </button>` : ''}
        </div>
      </td>
    </tr>`;
  }).join('');
  
  buildPagination('invPagination', r.total, r.per_page, r.page, p => loadTable(p));
  document.getElementById('btnResetFilters').style.display = hasActiveFilters() ? '' : 'none';
}

/* ── Sortable Columns ───────────────────────────────────────── */
function initSortable() {
  document.querySelectorAll('.sortable-th').forEach(th => {
    th.style.cursor = 'pointer';
    th.addEventListener('click', () => {
      const col = th.dataset.col;
      const s = urlState.read();
      if (s.sort_col === col) {
        s.sort_dir = s.sort_dir === 'ASC' ? 'DESC' : 'ASC';
      } else {
        s.sort_col = col;
        s.sort_dir = 'ASC';
      }
      urlState.push(s);
      loadTable(1);
    });
  });
}

/* ── Reset Filters ──────────────────────────────────────────── */
document.getElementById('btnResetFilters').addEventListener('click', (e) => {
  e.preventDefault();
  document.getElementById('invSearch').value = '';
  document.getElementById('filterGroup').value = '';
  document.getElementById('filterStatus').value = '';
  const s = urlState.read();
  s.search = ''; s.group_id = ''; s.status = '';
  urlState.push(s);
  loadTable(1);
});

/* ── Filter Change Handlers ─────────────────────────────────── */
['invSearch', 'filterGroup', 'filterStatus'].forEach(id => {
  document.getElementById(id).addEventListener('change', () => {
    const f = getFilters();
    const s = urlState.read();
    s.search = f.search; s.group_id = f.group_id; s.status = f.status;
    urlState.push(s);
    loadTable(1);
  });
  if (id === 'invSearch') {
    document.getElementById(id).addEventListener('input', debounce(() => {
      const f = getFilters();
      const s = urlState.read();
      s.search = f.search; s.group_id = f.group_id; s.status = f.status;
      urlState.push(s);
      loadTable(1);
    }, 300));
  }
});

/* ── Export CSV ─────────────────────────────────────────────── */
document.getElementById('btnExportCsv').addEventListener('click', async () => {
  const f = getFilters();
  const s = urlState.read();
  const params = new URLSearchParams({
    action: 'export_csv',
    search: f.search,
    group_id: f.group_id,
    status: f.status,
    sort_col: s.sort_col,
    sort_dir: s.sort_dir
  });
  window.open(AJAX + '?' + params.toString(), '_blank');
});

/* ── Print Inventory ────────────────────────────────────────── */
document.getElementById('btnPrintInventory').addEventListener('click', () => {
  window.open('print_inventory.php', '_blank');
});

/* ── Init ───────────────────────────────────────────────────── */
const canEdit = <?= can('edit') ? 'true' : 'false' ?>;
(function() {
  const s = urlState.read();
  document.getElementById('invSearch').value = s.search || '';
  document.getElementById('filterGroup').value = s.group_id || '';
  document.getElementById('filterStatus').value = s.status || '';
  initSortable();
  loadTable(1);
})();
</script>
<?php include_layout_footer_close(); ?>
