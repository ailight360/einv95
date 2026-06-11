<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';

// ── Module guard — must run before any DB queries (B5 fix) ───
if (!is_module_enabled('expense')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Expenses');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}

$companies  = db()->query("SELECT id, name FROM companies ORDER BY name")->fetchAll();
$categories = db()->query("SELECT id, name FROM expense_categories ORDER BY sort_order, name")->fetchAll();
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Finance';
$GLOBALS['breadcrumb_page']  = 'Expenses';
include_layout_header('Expenses', 'expense');
?>

<div class="page-header">
  <div>
    <h2 class="page-title">Expenses</h2>
    <p class="page-subtitle">Track outgoing costs and vendor payments</p>
  </div>
  <div style="display:flex;gap:8px">
    <button class="btn btn-ghost" id="btnExpSummary">
      <svg class="icon icon-bar-chart icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-bar-chart"></use></svg>
      Summary
    </button>
    <?php if (can('create')): ?>
    <button class="btn btn-primary" id="btnNewExp">+ New Expense</button>
    <?php endif; ?>
  </div>
</div>

<!-- Filters -->
<div class="card mb-14">
  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
    <div class="form-group" style="margin:0;flex:1;min-width:160px">
      <label class="form-label">Search</label>
      <input type="text" id="srchExp" class="form-control" placeholder="Expense no, note…">
    </div>
    <div class="form-group" style="margin:0;min-width:160px">
      <label class="form-label">Category</label>
      <select id="filterCat" class="form-control">
        <option value="">All Categories</option>
        <?php foreach ($categories as $cat): ?>
          <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group" style="margin:0;min-width:120px">
      <label class="form-label">Status</label>
      <select id="filterStatus" class="form-control">
        <option value="">All</option>
        <option value="draft">Draft</option>
        <option value="approved">Approved</option>
        <option value="void">Void</option>
      </select>
    </div>
    <div class="form-group" style="margin:0;min-width:130px">
      <label class="form-label">From</label>
      <input type="date" id="filterFrom" class="form-control">
    </div>
    <div class="form-group" style="margin:0;min-width:130px">
      <label class="form-label">To</label>
      <input type="date" id="filterTo" class="form-control">
    </div>
    <button class="btn btn-ghost" id="btnClearFilter" style="margin-bottom:1px">Clear</button>
  </div>
</div>

<!-- Expense table -->
<div class="table-shell">
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>#</th>
          <th>Exp No</th>
          <th>Date</th>
          <th>Category</th>
          <th>Party / Vendor</th>
          <th class="text-right">Total</th>
          <th>Method</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="expTbody"></tbody>
    </table>
  </div>
</div>
<div class="pagination" id="expPagination"></div>


<!-- ════════════════════════════════════════
     NEW / EDIT EXPENSE MODAL
════════════════════════════════════════════ -->
<div class="modal-backdrop" id="expModal" style="display:none">
  <div class="modal modal-xl">
    <div class="modal-header">
      <h3 class="modal-title" id="expModalTitle">New Expense</h3>
      <button class="modal-close" id="expModalClose" title="Close"><svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg></button>
    </div>
    <div class="modal-body">

      <input type="hidden" id="expId">

      <!-- Row 1: Exp No + Date + Category -->
      <div class="grid-3">
        <div class="form-group">
          <label class="form-label">Expense No</label>
          <input type="text" id="expNo" class="form-control" placeholder="Auto" readonly>
        </div>
        <div class="form-group">
          <label class="form-label">Date *</label>
          <input type="date" id="expDate" class="form-control">
        </div>
        <div class="form-group">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px">
            <label class="form-label m-0">Category *</label>
            <button type="button" class="btn btn-ghost btn-sm" id="btnAddExpCat" style="font-size:11px;padding:2px 8px;height:24px">+ New</button>
          </div>
          <select id="expCategoryId" class="form-control">
            <option value="">— Select category —</option>
            <?php foreach ($categories as $cat): ?>
              <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <!-- Inline new-category input (hidden by default) -->
          <div id="newCatRow" style="display:none;margin-top:6px">
            <div style="display:flex;gap:6px;align-items:center">
              <input type="text" id="newCatName" class="form-control form-control-sm"
                     placeholder="Category name…" style="flex:1;font-size:12px">
              <button type="button" class="btn btn-primary btn-sm" id="btnSaveCat" style="white-space:nowrap">Add</button>
              <button type="button" class="btn btn-ghost btn-sm" id="btnCancelCat">✕</button>
            </div>
          </div>
        </div>
      </div>

      <!-- Row 2: Vendor + Method + Reference -->
      <div class="grid-3">
        <div class="form-group">
          <label class="form-label">Party / Vendor</label>
          <select id="expCompanyId" class="form-control">
            <option value="">— None —</option>
            <?php foreach ($companies as $co): ?>
              <option value="<?= $co['id'] ?>"><?= htmlspecialchars($co['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Payment Method</label>
          <select id="expMethod" class="form-control">
            <option value="cash">Cash</option>
            <option value="bank_transfer">Bank Transfer</option>
            <option value="cheque">Cheque</option>
            <option value="other">Other</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Reference</label>
          <input type="text" id="expReference" class="form-control" placeholder="Cheque no, transfer ref…">
        </div>
      </div>

      <!-- Row 3: Status + Note -->
      <div style="display:grid;grid-template-columns:160px 1fr;gap:12px">
        <div class="form-group">
          <label class="form-label">Status</label>
          <select id="expStatus" class="form-control">
            <option value="draft">Draft</option>
            <?php if (is_admin()): ?>
            <option value="approved">Approved</option>
            <option value="void">Void</option>
            <?php endif; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Note</label>
          <input type="text" id="expNote" class="form-control" placeholder="Optional note">
        </div>
      </div>

      <!-- Line Items -->
      <div style="margin-top:8px">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
          <span style="font-size:12px;font-weight:600;text-transform:uppercase;color:var(--text-3);letter-spacing:.05em">Line Items</span>
          <button class="btn btn-ghost btn-sm" id="btnAddExpLine" type="button">+ Add Line</button>
        </div>
        <div class="overflow-x-auto">
          <table class="data-table" style="font-size:12px;min-width:560px" id="expLineTable">
            <thead>
              <tr>
                <th style="min-width:180px">Description</th>
                <th style="width:70px;text-align:right">Qty</th>
                <th style="width:70px">Unit</th>
                <th style="width:100px;text-align:right">Unit Price</th>
                <th style="width:100px;text-align:right">Total</th>
                <th style="width:36px"></th>
              </tr>
            </thead>
            <tbody id="expLineTbody"></tbody>
          </table>
        </div>
      </div>

      <!-- Totals -->
      <div style="display:flex;justify-content:flex-end;margin-top:14px">
        <div style="width:260px;font-size:13px">
          <div style="display:flex;justify-content:space-between;padding:4px 0">
            <span class="c-text2">Subtotal</span>
            <span id="expSubtotalDisplay">0.00</span>
          </div>
          <div style="display:flex;justify-content:space-between;padding:4px 0;align-items:center">
            <span style="color:var(--text-2);display:flex;align-items:center;gap:6px">
              Tax %
              <input type="number" id="expTaxPct" min="0" max="100" step="0.01" value="0"
                     style="width:52px;padding:2px 4px;font-size:12px;text-align:right;
                            border:1px solid var(--border);border-radius:4px;background:var(--surface);color:var(--text-1)">
            </span>
            <span id="expTaxAmtDisplay">0.00</span>
          </div>
          <div style="display:flex;justify-content:space-between;padding:7px 0;border-top:2px solid var(--border);margin-top:4px;font-weight:700;font-size:15px">
            <span>Total</span>
            <span class="c-accent" id="expTotalDisplay">0.00</span>
          </div>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" id="expCancelBtn">Cancel</button>
      <button class="btn btn-primary" id="expSaveBtn">Save Expense</button>
    </div>
  </div>
</div>


<!-- ════════════════════════════════════════
     VIEW EXPENSE MODAL
════════════════════════════════════════════ -->
<div class="modal-backdrop" id="expViewModal" style="display:none">
  <div class="modal modal-lg">
    <div class="modal-header">
      <h3 class="modal-title" id="expViewTitle">Expense Details</h3>
      <button class="modal-close" id="expViewClose" title="Close"><svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg></button>
    </div>
    <div class="modal-body" id="expViewBody"></div>
    <div class="modal-footer" id="expViewFooter" style="gap:6px"></div>
  </div>
</div>


<!-- ════════════════════════════════════════
     SUMMARY MODAL
════════════════════════════════════════════ -->
<div class="modal-backdrop" id="summaryModal" style="display:none">
  <div class="modal modal-md">
    <div class="modal-header">
      <h3 class="modal-title">Expense Summary</h3>
      <button class="modal-close" id="summaryClose"><svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg></button>
    </div>
    <div class="modal-body">
      <div style="display:flex;gap:10px;align-items:flex-end;margin-bottom:14px">
        <div class="form-group" style="margin:0;flex:1">
          <label class="form-label">From</label>
          <input type="date" id="sumFrom" class="form-control">
        </div>
        <div class="form-group" style="margin:0;flex:1">
          <label class="form-label">To</label>
          <input type="date" id="sumTo" class="form-control">
        </div>
        <button class="btn btn-primary btn-sm" id="btnRunSummary" style="margin-bottom:1px">Run</button>
      </div>
      <div id="summaryBody"></div>
    </div>
  </div>
</div>

<?php require_once '../../includes/footer.php'; include_layout_footer_assets(); ?>
<script>
const AJAX  = (window.APP_BASE || '') + '/modules/expense/ajax_expense.php';
let currentPage = 1;
let expLineItems = [];

/* ── Modal helpers and fmt() are defined globally in assets/js/app.js ── */

/* Backdrop click closes ─────────────────────────────────────── */
['expModal','expViewModal','summaryModal'].forEach(id => {
  document.getElementById(id)?.addEventListener('click', e => {
    if (e.target.id === id) closeModal(id);
  });
});

/* ── Helpers ─────────────────────────────────────────────── */
// esc(), fmt() are global from app.js (window.esc, window.fmt) — do NOT redeclare here

function statusBadge(s) {
  const map = {
    draft:    ['badge-outline','Draft'],
    approved: ['badge-green',  'Approved'],
    void:     ['badge-red',    'Void'],
  };
  const [cls, lbl] = map[s] || ['badge-outline', s];
  return `<span class="badge ${cls}">${lbl}</span>`;
}

function methodLabel(m) {
  return {cash:'Cash', bank_transfer:'Bank Transfer', cheque:'Cheque', other:'Other'}[m] || m;
}

/* ── Table ───────────────────────────────────────────────── */
async function loadTable(page = 1) {
  currentPage = page;
  const params = new URLSearchParams({
    action:      'list',
    page,
    search:      document.getElementById('srchExp').value,
    category_id: document.getElementById('filterCat').value,
    status:      document.getElementById('filterStatus').value,
    date_from:   document.getElementById('filterFrom').value,
    date_to:     document.getElementById('filterTo').value,
  });
  const r = await apiGet(`${AJAX}?${params}`);
  if (!r.success) { showToast(r.error, 'error'); return; }

  const tbody = document.getElementById('expTbody');
  if (!r.rows.length) {
    tbody.innerHTML = '<tr><td colspan="9" style="text-align:center;padding:24px;color:var(--text-3)">No expenses found</td></tr>';
  } else {
    tbody.innerHTML = r.rows.map((e, i) => `
      <tr>
        <td class="hint">${(page-1)*r.per_page+i+1}</td>
        <td style="font-family:monospace;font-size:12px;color:var(--accent)">${esc(e.expense_no)}</td>
        <td>${esc(e.expense_date)}</td>
        <td>${esc(e.category)}</td>
        <td class="c-text2">${e.company ? esc(e.company) : '<span class="c-text3">—</span>'}</td>
        <td style="text-align:right;font-weight:600">${fmt(e.total)}</td>
        <td class="fs-11">${methodLabel(e.method)}</td>
        <td>${statusBadge(e.status)}</td>
        <td>
          <div style="display:flex;gap:3px;align-items:center">
            <button class="btn btn-icon-xs btn-act-view"  title="View"  onclick="openView(${e.id})"><svg class="icon icon-eye" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-eye"></use></svg></button>
            ${e.status === 'draft' || e.status === 'approved' ? `<button class="btn btn-icon-xs btn-act-edit" title="Edit" onclick="openEdit(${e.id})"><svg class="icon icon-edit" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg></button>` : ''}
            <a href="${window.APP_BASE||''}/modules/expense/print_voucher.php?id=${e.id}" target="_blank" class="btn btn-icon-xs btn-act-print" title="Print"><svg class="icon icon-print" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg></a>
            ${e.status !== 'void' && window.APP_ROLE === 'admin' ? `<button class="btn btn-icon-xs btn-danger" title="Void" onclick="voidExpense(${e.id},'${esc(e.expense_no)}')"><svg class="icon icon-x-circle" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x-circle"></use></svg></button>` : ''}
            ${e.status === 'draft' && window.APP_ROLE === 'admin' ? `<button class="btn btn-icon-xs btn-danger" title="Delete" onclick="deleteExpense(${e.id},'${esc(e.expense_no)}')"><svg class="icon icon-trash" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button>` : ''}
          </div>
        </td>
      </tr>`).join('');
  }

  // Pagination
  const pages = Math.ceil(r.total / r.per_page);
  const pg = document.getElementById('expPagination');
  pg.innerHTML = '';
  if (pages > 1) {
    for (let p = 1; p <= pages; p++) {
      const b = document.createElement('button');
      b.className = 'btn btn-sm' + (p === page ? ' btn-primary' : ' btn-ghost');
      b.textContent = p;
      b.onclick = () => loadTable(p);
      pg.appendChild(b);
    }
  }
}

/* ── Line items ──────────────────────────────────────────── */
function addExpLine(item = {}) {
  expLineItems.push({
    description: item.description || '',
    qty:         parseFloat(item.qty)        || 1,
    unit:        item.unit        || '',
    unit_price:  parseFloat(item.unit_price) || 0,
    line_total:  parseFloat(item.line_total) || 0,
  });
  renderExpLines();
}

function renderExpLines() {
  const tbody = document.getElementById('expLineTbody');
  if (!expLineItems.length) {
    tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:12px;color:var(--text-3);font-size:12px">No items — click \'Add Line\'</td></tr>';
    return;
  }
  tbody.innerHTML = expLineItems.map((it, i) => `
    <tr id="expLine_${i}">
      <td><input class="form-control form-control-sm" style="min-width:140px" value="${esc(it.description)}"
          onchange="expLineItems[${i}].description=this.value"></td>
      <td><input class="form-control form-control-sm" type="number" min="0" step="any" style="text-align:right;width:65px"
          value="${it.qty}" onchange="expLineItems[${i}].qty=parseFloat(this.value)||0;calcLine(${i})"></td>
      <td><input class="form-control form-control-sm" style="width:62px" value="${esc(it.unit)}"
          onchange="expLineItems[${i}].unit=this.value"></td>
      <td><input class="form-control form-control-sm text-right" type="number" min="0" step="any"
          value="${it.unit_price}" onchange="expLineItems[${i}].unit_price=parseFloat(this.value)||0;calcLine(${i})"></td>
      <td style="text-align:right;font-weight:500;padding:0 8px;font-size:12px">${fmt(it.line_total)}</td>
      <td><button class="btn btn-icon-xs btn-danger" onclick="removeExpLine(${i})" title="Remove line"><svg class="icon icon-x icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg></button></td>
    </tr>`).join('');
  recalcExpTotals();
}

function calcLine(i) {
  expLineItems[i].line_total = Math.round(expLineItems[i].qty * expLineItems[i].unit_price * 100) / 100;
  renderExpLines();
}

function removeExpLine(i) {
  expLineItems.splice(i, 1);
  renderExpLines();
}

function recalcExpTotals() {
  const sub  = expLineItems.reduce((s, it) => s + (it.line_total || 0), 0);
  const tax  = parseFloat(document.getElementById('expTaxPct').value) || 0;
  const taxA = Math.round(sub * tax / 100 * 100) / 100;
  const tot  = Math.round((sub + taxA) * 100) / 100;
  document.getElementById('expSubtotalDisplay').textContent = fmt(sub);
  document.getElementById('expTaxAmtDisplay').textContent   = fmt(taxA);
  document.getElementById('expTotalDisplay').textContent    = fmt(tot);
}

/* ── Reset & Open new modal ──────────────────────────────── */
function resetExpModal() {
  document.getElementById('expId').value          = '';
  document.getElementById('expNo').value          = '';
  document.getElementById('expDate').value        = new Date().toISOString().split('T')[0];
  document.getElementById('expCategoryId').value  = '';
  document.getElementById('expCompanyId').value   = '';
  document.getElementById('expMethod').value      = 'cash';
  document.getElementById('expReference').value   = '';
  document.getElementById('expNote').value        = '';
  document.getElementById('expTaxPct').value      = '0';
  document.getElementById('expStatus').value      = 'draft';
  expLineItems = [];
  renderExpLines();
  recalcExpTotals();
}

/* ── New expense ─────────────────────────────────────────── */
document.getElementById('btnNewExp')?.addEventListener('click', async () => {
  resetExpModal();
  document.getElementById('expModalTitle').textContent = 'New Expense';
  const r = await apiGet(`${AJAX}?action=next_no`);
  if (r.success) document.getElementById('expNo').value = r.no;
  addExpLine(); // start with one blank line
  openModal('expModal');
});

/* ── Edit expense ────────────────────────────────────────── */
async function openEdit(id) {
  resetExpModal();
  const r = await apiGet(`${AJAX}?action=view&id=${id}`);
  if (!r.success) { showToast(r.error, 'error'); return; }
  const e = r.expense;

  document.getElementById('expModalTitle').textContent = `Edit Expense ${e.expense_no}`;
  document.getElementById('expId').value          = e.id;
  document.getElementById('expNo').value          = e.expense_no;
  document.getElementById('expDate').value        = e.expense_date;
  document.getElementById('expCategoryId').value  = e.category_id;
  document.getElementById('expCompanyId').value   = e.company_id || '';
  document.getElementById('expMethod').value      = e.method;
  document.getElementById('expReference').value   = e.reference || '';
  document.getElementById('expNote').value        = e.note || '';
  document.getElementById('expTaxPct').value      = e.tax_pct || '0';
  document.getElementById('expStatus').value      = e.status;

  expLineItems = (e.items || []).map(it => ({
    description: it.description || '',
    qty:         parseFloat(it.qty)        || 1,
    unit:        it.unit        || '',
    unit_price:  parseFloat(it.unit_price) || 0,
    line_total:  parseFloat(it.line_total) || 0,
  }));
  renderExpLines();
  recalcExpTotals();
  openModal('expModal');
}

/* ── Save ────────────────────────────────────────────────── */
document.getElementById('expSaveBtn').addEventListener('click', async () => {
  const date = document.getElementById('expDate').value;
  const cat  = document.getElementById('expCategoryId').value;
  if (!date || !cat) { showToast('Date and category are required', 'error'); return; }
  if (!expLineItems.length) { showToast('Add at least one line item', 'error'); return; }

  const fd = new FormData();
  fd.append('action',      'save');
  fd.append('id',          document.getElementById('expId').value);
  fd.append('expense_date', date);
  fd.append('category_id', cat);
  fd.append('company_id',  document.getElementById('expCompanyId').value);
  fd.append('method',      document.getElementById('expMethod').value);
  fd.append('reference',   document.getElementById('expReference').value);
  fd.append('note',        document.getElementById('expNote').value);
  fd.append('tax_pct',     document.getElementById('expTaxPct').value);
  fd.append('status',      document.getElementById('expStatus').value);
  fd.append('items',       JSON.stringify(expLineItems));

  const btn = document.getElementById('expSaveBtn');
  btn.disabled = true; btn.textContent = 'Saving…';
  const r = await csrfFetch(AJAX, fd);
  btn.disabled = false; btn.textContent = 'Save Expense';

  if (!r.success) { showToast(r.error || 'Save failed', 'error'); return; }
  showToast('Expense saved', 'success');
  closeModal('expModal');
  loadTable(currentPage);
});

/* ── View expense ────────────────────────────────────────── */
async function openView(id) {
  const r = await apiGet(`${AJAX}?action=view&id=${id}`);
  if (!r.success) { showToast(r.error, 'error'); return; }
  const e = r.expense;

  document.getElementById('expViewTitle').textContent = e.expense_no;
  const itemsHtml = (e.items || []).length
    ? e.items.map(it => `
        <tr>
          <td>${esc(it.description)}</td>
          <td class="text-right">${parseFloat(it.qty).toLocaleString()}</td>
          <td>${esc(it.unit || '')}</td>
          <td class="text-right">${fmt(it.unit_price)}</td>
          <td class="text-right-med">${fmt(it.line_total)}</td>
        </tr>`).join('')
    : `<tr><td colspan="5" style="text-align:center;color:var(--text-3);padding:12px">No items</td></tr>`;

  document.getElementById('expViewBody').innerHTML = `
    <div style="padding:16px 20px">
      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:16px;font-size:13px">
        <div><div class="hint-mb">Category</div><strong>${esc(e.category)}</strong></div>
        <div><div class="hint-mb">Status</div>${statusBadge(e.status)}</div>
        <div><div class="hint-mb">Date</div>${esc(e.expense_date)}</div>
        <div><div class="hint-mb">Party / Vendor</div>${e.company_name ? esc(e.company_name) : '<span class="c-text3">—</span>'}</div>
        <div><div class="hint-mb">Method</div>${methodLabel(e.method)}</div>
        <div><div class="hint-mb">Reference</div>${e.reference ? esc(e.reference) : '<span class="c-text3">—</span>'}</div>
      </div>

      <div style="font-size:11px;font-weight:600;text-transform:uppercase;color:var(--text-3);margin-bottom:6px;letter-spacing:.05em">Line Items</div>
      <div style="overflow-x:auto;-webkit-overflow-scrolling:touch;margin-bottom:14px">
        <table class="data-table fs-12">
          <thead><tr><th>Description</th><th class="text-right">Qty</th><th>Unit</th><th class="text-right">Unit Price</th><th class="text-right">Total</th></tr></thead>
          <tbody>${itemsHtml}</tbody>
        </table>
      </div>

      <div style="display:flex;justify-content:flex-end;margin-bottom:14px">
        <div style="width:240px;font-size:13px">
          <div class="row-kv"><span class="c-text2">Subtotal</span><span>${fmt(e.amount)}</span></div>
          ${parseFloat(e.tax_pct) > 0 ? `<div class="row-kv"><span class="c-text2">Tax (${e.tax_pct}%)</span><span>${fmt(e.tax_amount)}</span></div>` : ''}
          <div style="display:flex;justify-content:space-between;padding:6px 0;border-top:2px solid var(--border);margin-top:4px;font-weight:700;font-size:15px">
            <span>Total</span><span class="c-accent">${fmt(e.total)}</span>
          </div>
        </div>
      </div>
      ${e.note ? `<div style="padding:10px 14px;background:var(--surface-2);border-radius:6px;font-size:12px;color:var(--text-2)"><strong>Note:</strong> ${esc(e.note)}</div>` : ''}
    </div>`;

  // Footer buttons
  const footer = document.getElementById('expViewFooter');
  footer.innerHTML = '';
  const closeBtn = Object.assign(document.createElement('button'), {className:'btn btn-ghost', textContent:'Close'});
  closeBtn.onclick = () => closeModal('expViewModal');
  footer.appendChild(closeBtn);

  if (e.status !== 'void') {
    const printBtn = Object.assign(document.createElement('a'), {className:'btn btn-ghost', textContent:'Print'});
    printBtn.href   = `${window.APP_BASE||''}/modules/expense/print_voucher.php?id=${id}`;
    printBtn.target = '_blank';
    footer.appendChild(printBtn);
  }

  if ((e.status === 'draft' || e.status === 'approved') && (window.APP_ROLE === 'admin' || window.APP_ROLE === 'editor')) {
    const editBtn = Object.assign(document.createElement('button'), {className:'btn btn-primary', textContent:'Edit'});
    editBtn.onclick = () => { closeModal('expViewModal'); openEdit(id); };
    footer.appendChild(editBtn);
  }

  openModal('expViewModal');
}

/* ── Void / Delete ───────────────────────────────────────── */
async function voidExpense(id, no) {
  if (!confirm(`Void expense ${no}? This cannot be undone.`)) return;
  const fd = new FormData(); fd.append('action','void'); fd.append('id', id);
  const r  = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error || 'Error', 'error'); return; }
  showToast('Expense voided', 'success');
  loadTable(currentPage);
}

async function deleteExpense(id, no) {
  if (!confirm(`Permanently delete expense ${no}?`)) return;
  const fd = new FormData(); fd.append('action','delete'); fd.append('id', id);
  const r  = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error || 'Error', 'error'); return; }
  showToast('Expense deleted', 'success');
  loadTable(currentPage);
}

/* ── Summary ─────────────────────────────────────────────── */
document.getElementById('btnExpSummary').addEventListener('click', () => {
  const today = new Date().toISOString().split('T')[0];
  const m01   = today.slice(0,8) + '01';
  document.getElementById('sumFrom').value = m01;
  document.getElementById('sumTo').value   = today;
  document.getElementById('summaryBody').innerHTML = '';
  openModal('summaryModal');
  runSummary();
});

document.getElementById('btnRunSummary').addEventListener('click', runSummary);

async function runSummary() {
  const from = document.getElementById('sumFrom').value;
  const to   = document.getElementById('sumTo').value;
  const r    = await apiGet(`${AJAX}?action=summary&date_from=${from}&date_to=${to}`);
  if (!r.success) { showToast(r.error,'error'); return; }

  const rows = r.by_category.filter(c => parseFloat(c.total) > 0);
  const html = rows.length
    ? `<table class="data-table fs-13">
        <thead><tr><th>Category</th><th class="text-right">Count</th><th class="text-right">Total</th></tr></thead>
        <tbody>
          ${rows.map(c => `<tr>
            <td>${esc(c.category)}</td>
            <td style="text-align:right;color:var(--text-2)">${c.count}</td>
            <td class="text-right-med">${fmt(c.total)}</td>
          </tr>`).join('')}
        </tbody>
        <tfoot>
          <tr style="font-weight:700;border-top:2px solid var(--border)">
            <td>Grand Total</td><td></td>
            <td style="text-align:right;font-size:15px;color:var(--accent)">${fmt(r.grand_total)}</td>
          </tr>
        </tfoot>
      </table>`
    : `<div class="empty-cell">No expenses for this period</div>`;

  document.getElementById('summaryBody').innerHTML = html;
}

/* ── Modal close buttons ─────────────────────────────────── */
document.getElementById('expModalClose').onclick  = () => closeModal('expModal');
document.getElementById('expCancelBtn').onclick   = () => closeModal('expModal');
document.getElementById('expViewClose').onclick   = () => closeModal('expViewModal');
document.getElementById('summaryClose').onclick   = () => closeModal('summaryModal');

/* ── Filters ─────────────────────────────────────────────── */
document.getElementById('btnClearFilter').addEventListener('click', () => {
  document.getElementById('srchExp').value      = '';
  document.getElementById('filterCat').value    = '';
  document.getElementById('filterStatus').value = '';
  document.getElementById('filterFrom').value   = '';
  document.getElementById('filterTo').value     = '';
  loadTable(1);
});

let filterTimer;
['srchExp','filterCat','filterStatus','filterFrom','filterTo'].forEach(id => {
  document.getElementById(id).addEventListener('input', () => {
    clearTimeout(filterTimer);
    filterTimer = setTimeout(() => loadTable(1), 350);
  });
});

/* ── Add line button ─────────────────────────────────────── */
document.getElementById('btnAddExpLine').addEventListener('click', () => addExpLine());

/* ── Tax input ───────────────────────────────────────────── */
document.getElementById('expTaxPct').addEventListener('input', recalcExpTotals);


/* ── Inline new-category creation ───────────────────────── */
(function() {
  const btnAdd    = document.getElementById('btnAddExpCat');
  const row       = document.getElementById('newCatRow');
  const nameInput = document.getElementById('newCatName');
  const btnSave   = document.getElementById('btnSaveCat');
  const btnCancel = document.getElementById('btnCancelCat');

  function showCatRow() {
    row.style.display = '';
    nameInput.value   = '';
    nameInput.focus();
  }

  function hideCatRow() {
    row.style.display = 'none';
    nameInput.value   = '';
  }

  btnAdd.addEventListener('click', showCatRow);
  btnCancel.addEventListener('click', hideCatRow);

  nameInput.addEventListener('keydown', e => {
    if (e.key === 'Enter') { e.preventDefault(); btnSave.click(); }
    if (e.key === 'Escape') hideCatRow();
  });

  btnSave.addEventListener('click', async () => {
    const name = nameInput.value.trim();
    if (!name) { showToast('Enter a category name', 'error'); return; }

    btnSave.disabled = true; btnSave.textContent = '…';
    const fd = new FormData();
    fd.append('action', 'save_category');
    fd.append('name', name);
    const r = await csrfFetch(AJAX, fd);
    btnSave.disabled = false; btnSave.textContent = 'Add';

    if (!r.success) { showToast(r.error || 'Error', 'error'); return; }

    // Add new option to all category dropdowns on the page
    ['expCategoryId', 'filterCat'].forEach(selId => {
      const sel = document.getElementById(selId);
      if (!sel) return;
      const opt = document.createElement('option');
      opt.value       = r.id;
      opt.textContent = r.name;
      sel.appendChild(opt);
    });

    // Auto-select the new category in the modal
    document.getElementById('expCategoryId').value = r.id;
    hideCatRow();
    showToast(`Category "${r.name}" added`, 'success');
  });
})();

/* ── Init ────────────────────────────────────────────────── */
loadTable(1);
</script>
<?php include_layout_footer_close(); ?>
