<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';

$companies = db()->query("SELECT id, name FROM companies ORDER BY name")->fetchAll();
$products  = db()->query("SELECT id, value FROM dropdown_values WHERE type='product' ORDER BY value")->fetchAll();
$groups    = db()->query("
    SELECT g.id, g.name, p1.value AS product1_name, p2.value AS product2_name
    FROM group_products g
    JOIN dropdown_values p1 ON g.product1_id = p1.id
    JOIN dropdown_values p2 ON g.product2_id = p2.id
    ORDER BY g.name
")->fetchAll();
$qty_uoms  = db()->query("SELECT id, value FROM dropdown_values WHERE type='qty_uom' ORDER BY value")->fetchAll();
$allUnits  = array_unique(array_column($qty_uoms, 'value'));
sort($allUnits);

// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('quotation')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Quotations');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Sales';
$GLOBALS['breadcrumb_page']  = 'Quotations';
include_layout_header('Quotations', 'quotation');
?>

<div class="page-toolbar">
  <nav class="breadcrumb">
    <a href="<?= APP_BASE ?>/">Dashboard</a>
    <span class="bc-sep">/</span><span class="bc-group">Sales</span>
    <span class="bc-sep">/</span><span aria-current="page">Quotations</span>
  </nav>
  <div class="page-actions">
    <button class="btn btn-ghost btn-sm" id="btnExportCsv">Export CSV</button>
    <button class="btn btn-primary btn-sm" id="btnNew">+ New Quotation</button>
  </div>
</div>

<div class="filter-strip" id="filterStrip">
  <input type="text" class="form-control" id="srchQ" placeholder="Quote no, party…" style="flex:1;min-width:140px">
  <select class="form-control" id="filterStatus" style="min-width:120px">
    <option value="">All Status</option>
    <option value="draft">Draft</option>
    <option value="sent">Sent</option>
    <option value="accepted">Accepted</option>
    <option value="rejected">Rejected</option>
    <option value="expired">Expired</option>
  </select>
  <select class="form-control" id="filterCompany" style="min-width:130px">
    <option value="">All Parties</option>
    <?php foreach ($companies as $co): ?>
      <option value="<?= $co['id'] ?>"><?= htmlspecialchars($co['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <input type="date" class="form-control" id="fFrom" style="width:130px">
  <span style="color:var(--text-3);align-self:center">–</span>
  <input type="date" class="form-control" id="fTo" style="width:130px">
  <a href="#" class="btn-link text-sm" id="fReset" style="display:none;align-self:center;white-space:nowrap">Reset</a>
</div>

<!-- Bulk action bar -->
<div class="bulk-bar" id="bulkBar" style="display:none">
  <span class="bulk-count" id="bulkCount">0 rows selected</span>
  <button class="btn btn-sm btn-ghost" onclick="_qtBulk && exportQuoteCsv(_qtBulk.getSelected())">Export CSV</button>
  <button class="btn btn-sm btn-ghost" onclick="_qtBulk && _qtBulk.clear()">Deselect</button>
</div>

<!-- Table -->
<div class="table-shell">
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th style="width:36px"><input type="checkbox" id="selectAll"></th>
          <th class="sortable" data-col="q.id"># <span class="sort-icon"></span></th>
          <th class="sortable" data-col="q.quote_no">Quote No <span class="sort-icon"></span></th>
          <th class="sortable" data-col="q.quote_date">Date <span class="sort-icon"></span></th>
          <th>Valid Until</th>
          <th class="sortable" data-col="c.name">Party <span class="sort-icon"></span></th>
          <th class="sortable text-right" data-col="q.total">Total <span class="sort-icon"></span></th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="qTbody"></tbody>
    </table>
  </div>
</div>
<div class="pagination" id="qPagination"></div>


<!-- ═══════════════════════════════════════════════════
     CREATE / EDIT MODAL
════════════════════════════════════════════════════ -->
<div id="qModal" class="modal-scroll-wrap drawer-overlay">
  <div style="background:var(--surface);border-radius:12px;max-width:900px;width:100%;margin:0 auto;box-shadow:0 20px 60px rgba(0,0,0,.3)">

    <div style="display:flex;justify-content:space-between;align-items:center;padding:18px 22px;border-bottom:1px solid var(--border)">
      <h3 id="qModalTitle" style="font-size:16px;font-weight:600">New Quotation</h3>
      <button id="qModalClose" class="modal-close" title="Close"><svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg></button>
    </div>

    <div style="padding:20px 22px">
      <input type="hidden" id="qId">

      <!-- Row 1: Party / Quote No / Dates -->
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:16px">
        <div class="form-group m-0">
          <label class="form-label">Party *</label>
          <select id="qCompany" class="form-control">
            <option value="">— Select Party —</option>
            <?php foreach ($companies as $co): ?>
              <option value="<?= $co['id'] ?>"><?= htmlspecialchars($co['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group m-0">
          <label class="form-label">Quote No *</label>
          <div style="display:flex;gap:6px">
            <input type="text" id="qNo" class="form-control" placeholder="QT-00001">
            <button type="button" class="btn btn-ghost" id="btnAutoNo" style="white-space:nowrap;font-size:12px">Auto</button>
          </div>
        </div>
        <div class="form-group m-0">
          <label class="form-label">Date *</label>
          <input type="date" id="qDate" class="form-control">
        </div>
        <div class="form-group m-0">
          <label class="form-label">Valid Until</label>
          <input type="date" id="qValidUntil" class="form-control">
        </div>
      </div>

      <!-- Line items -->
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
        <span style="font-size:13px;font-weight:600">Line Items</span>
        <div style="display:flex;gap:6px">
          <button type="button" class="btn btn-xs btn-ghost" id="addFromProduct">+ From Product</button>
          <button type="button" class="btn btn-xs btn-ghost" id="addBlankLine">+ Blank Line</button>
        </div>
      </div>

      <div style="overflow-x:auto;margin-bottom:14px;border:1px solid var(--border);border-radius:8px">
        <table style="width:100%;border-collapse:collapse;font-size:12px">
          <thead>
            <tr class="bg-surface2">
              <th style="padding:8px 10px;text-align:left;font-weight:600;color:var(--text-2);min-width:200px">Description</th>
              <th style="padding:8px 10px;text-align:right;width:80px;font-weight:600;color:var(--text-2)">Qty</th>
              <th style="padding:8px 10px;width:80px;font-weight:600;color:var(--text-2)">Unit</th>
              <th style="padding:8px 10px;text-align:right;width:110px;font-weight:600;color:var(--text-2)">Unit Price</th>
              <th style="padding:8px 10px;text-align:right;width:100px;font-weight:600;color:var(--text-2)">Total</th>
              <th style="width:36px"></th>
            </tr>
          </thead>
          <tbody id="qLineBody"></tbody>
        </table>
      </div>

      <!-- Totals + Note/Terms -->
      <div style="display:grid;grid-template-columns:1fr auto;gap:20px">
        <div>
          <div class="form-group mb-10">
            <label class="form-label">Note</label>
            <textarea id="qNote" class="form-control" rows="2" placeholder="Additional notes shown on quote…"></textarea>
          </div>
          <div class="form-group m-0">
            <label class="form-label">Terms &amp; Conditions</label>
            <textarea id="qTerms" class="form-control" rows="2" placeholder="Payment terms, delivery, warranty…"></textarea>
          </div>
        </div>
        <div style="min-width:240px">
          <div style="display:grid;grid-template-columns:1fr 120px;gap:6px;align-items:center;font-size:13px">
            <span class="c-text2">Subtotal</span>
            <span id="qDispSubtotal" class="text-right-med">0.00</span>
            <label class="form-label m-0">Discount</label>
            <input type="number" id="qDiscount" class="form-control" min="0" step="0.01" value="0" style="height:30px;font-size:12px;text-align:right">
            <label class="form-label m-0">Tax %</label>
            <input type="number" id="qTaxPct" class="form-control" min="0" max="100" step="0.01" value="0" style="height:30px;font-size:12px;text-align:right">
            <span class="c-text2">Tax Amount</span>
            <span id="qDispTax" class="text-right">0.00</span>
            <span style="font-weight:700;font-size:15px">Total</span>
            <span id="qDispTotal" style="text-align:right;font-weight:700;font-size:15px;color:var(--accent)">0.00</span>
          </div>
        </div>
      </div>
    </div>

    <div style="display:flex;justify-content:flex-end;gap:10px;padding:14px 22px;border-top:1px solid var(--border)">
      <button class="btn btn-ghost" id="qCancelBtn">Cancel</button>
      <button class="btn btn-ghost" id="qSaveDraftBtn">Save Draft</button>
      <button class="btn btn-primary" id="qSaveSendBtn">Save &amp; Mark Sent</button>
    </div>
  </div>
</div>


<!-- ═══════════════════════════════════════════════════
     VIEW MODAL
════════════════════════════════════════════════════ -->
<div id="qViewModal" class="modal-scroll-wrap drawer-overlay">
  <div style="background:var(--surface);border-radius:12px;max-width:720px;width:100%;margin:0 auto;box-shadow:0 20px 60px rgba(0,0,0,.3)">
    <div style="display:flex;justify-content:space-between;align-items:center;padding:18px 22px;border-bottom:1px solid var(--border)">
      <h3 id="qViewTitle" style="font-size:16px;font-weight:600">Quotation</h3>
      <div style="display:flex;gap:6px;align-items:center">
        <button class="btn btn-icon-xs btn-act-print" id="qViewPrint" title="Print"><svg class="icon icon-print" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg></button>
        <button class="btn btn-icon-xs btn-act-edit" id="qViewEdit" title="Edit"><svg class="icon icon-edit" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg></button>
        <button class="btn btn-icon-xs btn-act-dupe" id="qViewDuplicate" title="Duplicate"><svg class="icon icon-copy" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-copy"></use></svg></button>
        <button id="qViewClose" class="modal-close" title="Close"><svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg></button>
      </div>
    </div>
    <div id="qViewBody" style="padding:20px 22px;max-height:75vh;overflow-y:auto"></div>

    <div id="qViewStatusBar" style="padding:12px 22px;border-top:1px solid var(--border);display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <span style="font-size:12px;color:var(--text-3);margin-right:4px">Set status:</span>
      <button class="btn btn-xs btn-ghost q-setstatus" data-status="draft">Draft</button>
      <button class="btn btn-xs btn-ghost q-setstatus" data-status="sent">Sent</button>
      <button class="btn btn-xs btn-ghost q-setstatus c-success" data-status="accepted">Accepted</button>
      <button class="btn btn-xs btn-ghost q-setstatus c-danger" data-status="rejected">Rejected</button>
      <button class="btn btn-xs btn-ghost q-setstatus c-text3" data-status="expired">Expired</button>
      <div style="flex:1"></div>
      <button class="btn btn-icon-xs btn-danger" id="qViewDelete" title="Delete"><svg class="icon icon-trash" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button>
    </div>
  </div>
</div>

<!-- Product picker -->
<div id="prodPickerModal" style="display:none;position:fixed;inset:0;z-index:1100;background:rgba(0,0,0,.5);align-items:center;justify-content:center">
  <div style="background:var(--surface);border-radius:10px;padding:20px;min-width:280px;max-width:400px;width:calc(100vw - 32px);max-height:90vh;overflow-y:auto;box-shadow:0 10px 40px rgba(0,0,0,.3)">
    <h4 style="margin-bottom:12px;font-size:14px">Add from Product / Group</h4>
    <div class="form-group">
      <label class="form-label">Product or Group</label>
      <select id="ppProduct" class="form-control">
        <option value="">— Select —</option>
        <?php if ($products): ?>
          <optgroup label="Single Products">
            <?php foreach ($products as $p): ?>
              <option value="single:<?= htmlspecialchars($p['value']) ?>"><?= htmlspecialchars($p['value']) ?></option>
            <?php endforeach; ?>
          </optgroup>
        <?php endif; ?>
        <?php if ($groups): ?>
          <optgroup label="Group Products">
            <?php foreach ($groups as $g): ?>
              <option value="group:<?= $g['id'] ?>:<?= htmlspecialchars($g['name'], ENT_QUOTES) ?>">
                <?= htmlspecialchars($g['name']) ?> (<?= htmlspecialchars($g['product1_name']) ?> + <?= htmlspecialchars($g['product2_name']) ?>)
              </option>
            <?php endforeach; ?>
          </optgroup>
        <?php endif; ?>
      </select>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
      <div class="form-group">
        <label class="form-label">Qty</label>
        <input type="number" id="ppQty" class="form-control" value="1" min="0.001" step="0.001">
      </div>
      <div class="form-group">
        <label class="form-label">Unit</label>
        <select id="ppUnit" class="form-control">
          <option value="">—</option>
          <?php foreach ($allUnits as $u): ?>
            <option value="<?= htmlspecialchars($u) ?>"><?= htmlspecialchars($u) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Unit Price</label>
      <input type="number" id="ppPrice" class="form-control" value="0" min="0" step="0.0001">
    </div>
    <p id="ppGroupNote" style="display:none;font-size:11px;color:var(--accent);margin-top:-6px;margin-bottom:8px">
      ℹ️ Group product — added as one combined line.
    </p>
    <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:4px">
      <button class="btn btn-ghost" id="ppCancel">Cancel</button>
      <button class="btn btn-primary" id="ppAdd">Add Line</button>
    </div>
  </div>
</div>

<?php
require_once '../../includes/footer.php';
include_layout_footer_assets();
?>
<script>
const AJAX = `${window.APP_BASE || ''}/modules/quotation/ajax_quotation.php`;

let currentPage = 1, currentSearch = '', currentCompany = 0, currentStatus = '';
let currentFrom = '', currentTo = '';
let lineItems = [];
let editingId  = null;
let viewingId  = null;
let _qtSort, _qtBulk;

const fmt  = n => parseFloat(n||0).toLocaleString('en',{minimumFractionDigits:2,maximumFractionDigits:2});
// esc() is defined globally in app.js (window.esc) — CLEAN-03
const r2   = n => Math.round(n*100)/100;

const STATUS_MAP = {
  draft:    {label:'Draft',    cls:'badge-gray'},
  sent:     {label:'Sent',     cls:'badge-blue'},
  accepted: {label:'Accepted', cls:'badge-green'},
  rejected: {label:'Rejected', cls:'badge-red'},
  expired:  {label:'Expired',  cls:'badge-orange'},
};
function statusBadge(s) {
  const m = STATUS_MAP[s] || {label:s, cls:'badge-gray'};
  return `<span class="badge ${m.cls}">${m.label}</span>`;
}

/* ═══ TABLE ═══ */
async function loadTable(page = 1) {
  currentPage = page;
  showTableLoading('qTbody', 9);
  const {col, dir} = _qtSort ? _qtSort.get() : {col:'', dir:'desc'};
  const r = await apiGet(
    `${AJAX}?action=list&page=${page}` +
    `&search=${encodeURIComponent(currentSearch)}&company_id=${currentCompany}` +
    `&status=${currentStatus}&from=${currentFrom}&to=${currentTo}` +
    `&sort_col=${col}&sort_dir=${dir}`
  );
  updateQuoteFilterUrl();
  const tbody = document.getElementById('qTbody');
  if (!r.success || !r.rows.length) {
    tbody.innerHTML = `<tr><td colspan="9" class="empty-cell2">No quotations found.</td></tr>`;
    document.getElementById('qPagination').innerHTML = '';
    if (_qtBulk) _qtBulk.clear();
    return;
  }
  tbody.innerHTML = r.rows.map(q => {
    const today = new Date().toISOString().split('T')[0];
    const expired = q.valid_until && q.valid_until < today && q.status === 'sent';
    return `<tr data-id="${q.id}" data-status="${q.status}">
      <td><input type="checkbox" class="row-check" value="${q.id}"></td>
      <td class="mono" style="color:var(--text-3);font-size:11px">${q.id}</td>
      <td><strong>${esc(q.quote_no)}</strong></td>
      <td class="mono">${q.quote_date}</td>
      <td class="mono" style="${expired?'color:var(--danger)':''}">${q.valid_until||'—'}</td>
      <td>${esc(q.company)}</td>
      <td class="mono text-right-med">${fmt(q.total)}</td>
      <td>${statusBadge(q.status)}</td>
      <td>
        <div style="display:flex;gap:3px;flex-wrap:wrap;align-items:center">
          <button class="btn btn-icon-xs btn-act-view" onclick="openView(${q.id})" title="View"><svg class="icon icon-eye" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-eye"></use></svg></button>
          <button class="btn btn-icon-xs btn-act-edit" onclick="openEdit(${q.id})" title="Edit"><svg class="icon icon-edit" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg></button>
          <a href="${window.APP_BASE||''}/modules/quotation/print_quote.php?id=${q.id}" target="_blank" class="btn btn-icon-xs btn-ghost" title="Print"><svg class="icon icon-print" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg></a>
        </div>
      </td>
    </tr>`;
  }).join('');
  buildPagination('qPagination', r.total, r.per_page, r.page, loadTable);
  if (_qtBulk) _qtBulk.resync();
}

// Wire filter controls
const _srchQ = document.getElementById('srchQ');
_srchQ.addEventListener('input', debounce(() => { currentSearch = _srchQ.value; loadTable(1); }));
document.getElementById('filterStatus').addEventListener('change',  e => { currentStatus  = e.target.value; loadTable(1); });
document.getElementById('filterCompany').addEventListener('change', e => { currentCompany = e.target.value; loadTable(1); });
document.getElementById('fFrom').addEventListener('change', e => { currentFrom = e.target.value; loadTable(1); });
document.getElementById('fTo').addEventListener('change',   e => { currentTo   = e.target.value; loadTable(1); });
document.getElementById('fReset').addEventListener('click', e => {
  e.preventDefault();
  currentSearch = ''; currentStatus = ''; currentCompany = 0; currentFrom = ''; currentTo = '';
  _srchQ.value = ''; 
  document.getElementById('filterStatus').value  = '';
  document.getElementById('filterCompany').value = '';
  document.getElementById('fFrom').value = ''; document.getElementById('fTo').value = '';
  loadTable(1);
});
document.getElementById('btnExportCsv').addEventListener('click', () => exportQuoteCsv());

// Init sort + bulk
_qtSort = initSort('quotation', () => loadTable(1));
_qtBulk = initBulkSelect('qTbody', 'bulkBar', 'bulkCount', 'filterStrip');

// Restore URL state
(function() {
  const p = urlState.read();
  if (p.q)       { currentSearch = p.q;       _srchQ.value = p.q; }
  if (p.status)  { currentStatus = p.status;  document.getElementById('filterStatus').value  = p.status; }
  if (p.company) { currentCompany = p.company; document.getElementById('filterCompany').value = p.company; }
  if (p.from)    { currentFrom = p.from;       document.getElementById('fFrom').value = p.from; }
  if (p.to)      { currentTo   = p.to;         document.getElementById('fTo').value   = p.to; }
})();

/* ═══ LINE ITEMS ═══ */
function renderLines() {
  const tbody = document.getElementById('qLineBody');
  if (!lineItems.length) {
    tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;padding:16px;color:var(--text-3)">No items. Click "+ From Product" or "+ Blank Line".</td></tr>`;
    return;
  }
  tbody.innerHTML = lineItems.map((it,i) => `
    <tr data-idx="${i}" class="divider-top">
      <td style="padding:6px 8px"><input class="form-control li-desc fs-12" value="${esc(it.description)}"></td>
      <td style="padding:6px 8px"><input type="number" class="form-control li-qty fs-12 text-right"   value="${it.qty}"        min="0" step="0.001"></td>
      <td style="padding:6px 8px">
        <input type="text" class="form-control li-unit fs-12" value="${esc(it.unit||'')}" list="unitList" placeholder="unit">
      </td>
      <td style="padding:6px 8px"><input type="number" class="form-control li-price fs-12 text-right" value="${it.unit_price}" min="0" step="0.0001"></td>
      <td style="padding:6px 10px;text-align:right;font-weight:600;white-space:nowrap" class="li-total">${fmt(it.line_total)}</td>
      <td style="padding:4px">
        <button class="btn btn-icon-xs btn-danger btn-row-del li-del" data-idx="${i}" title="Remove"><svg class="icon icon-trash icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button>
      </td>
    </tr>
    <tr data-note-idx="${i}" class="bg-surface2">
      <td colspan="6" style="padding:2px 8px 6px">
        <input class="form-control li-note" style="font-size:11px;color:var(--text-2)" value="${esc(it.note||'')}" placeholder="Note for this item (optional)…">
      </td>
    </tr>`).join('');
}

// Build unit datalist immediately
(function() {
  const dl = document.createElement('datalist'); dl.id = 'unitList';
  <?php foreach ($allUnits as $u): ?>
  dl.innerHTML += `<option value="<?= htmlspecialchars($u) ?>">`;
  <?php endforeach; ?>
  document.body.appendChild(dl);
})();

/* ═══ recalcTotals — global so openNew / openEdit can call it ═══ */
function recalcTotals() {
  const sub  = lineItems.reduce((s,it)=>s+(it.line_total||0),0);
  const disc = parseFloat(document.getElementById('qDiscount').value)||0;
  const taxP = parseFloat(document.getElementById('qTaxPct').value)||0;
  const after= Math.max(0,sub-disc);
  const tax  = r2(after*taxP/100);
  const tot  = r2(after+tax);
  document.getElementById('qDispSubtotal').textContent = fmt(sub);
  document.getElementById('qDispTax').textContent      = fmt(tax);
  document.getElementById('qDispTotal').textContent    = fmt(tot);
}

// Wire line items and totals directly
(function initQuotationForm() {
  document.getElementById('qLineBody').addEventListener('input', e => {
    const tr = e.target.closest('tr[data-idx]') || e.target.closest('tr[data-note-idx]');
    if (!tr) return;
    const i  = parseInt(tr.dataset.idx ?? tr.dataset.noteIdx);
    const it = lineItems[i];
    if (e.target.classList.contains('li-desc'))  it.description = e.target.value;
    if (e.target.classList.contains('li-qty'))   it.qty         = parseFloat(e.target.value)||0;
    if (e.target.classList.contains('li-unit'))  it.unit        = e.target.value;
    if (e.target.classList.contains('li-price')) it.unit_price  = parseFloat(e.target.value)||0;
    if (e.target.classList.contains('li-note'))  it.note        = e.target.value;
    if (!e.target.classList.contains('li-note')) {
      it.line_total = r2(it.qty * it.unit_price);
      const mainTr = document.querySelector(`tr[data-idx="${i}"]`);
      if (mainTr) mainTr.querySelector('.li-total').textContent = fmt(it.line_total);
      recalcTotals();
    }
  });

  document.getElementById('qLineBody').addEventListener('click', e => {
    if (e.target.classList.contains('li-del')) {
      lineItems.splice(parseInt(e.target.dataset.idx),1);
      renderLines(); recalcTotals();
    }
  });

  document.getElementById('addBlankLine').addEventListener('click', () => {
    lineItems.push({description:'',qty:1,unit:'',unit_price:0,line_total:0,note:''});
    renderLines();
    document.getElementById('qLineBody').querySelector('tr:last-child .li-desc')?.focus();
  });

  document.getElementById('addFromProduct').addEventListener('click', () => {
    document.getElementById('ppProduct').value = '';
    document.getElementById('ppQty').value = 1;
    document.getElementById('ppPrice').value = 0;
    document.getElementById('ppUnit').value = '';
    document.getElementById('ppGroupNote').style.display = 'none';
    document.getElementById('prodPickerModal').style.display = 'flex';
  });
  document.getElementById('ppProduct').addEventListener('change', function() {
    const isGroup = this.value.startsWith('group:');
    document.getElementById('ppGroupNote').style.display = isGroup ? 'block' : 'none';
  });
  document.getElementById('ppCancel').addEventListener('click', () => { document.getElementById('prodPickerModal').style.display='none'; });
  document.getElementById('ppAdd').addEventListener('click', () => {
    const val   = document.getElementById('ppProduct').value;
    const qty   = parseFloat(document.getElementById('ppQty').value)||1;
    const unit  = document.getElementById('ppUnit').value;
    const price = parseFloat(document.getElementById('ppPrice').value)||0;
    if (!val) { showToast('Select a product or group','error'); return; }
    if (val.startsWith('group:')) {
      const parts     = val.split(':');
      const groupName = parts.slice(2).join(':');
      lineItems.push({description: groupName, qty, unit, unit_price: price, line_total: r2(qty * price), note: ''});
    } else {
      const name = val.substring(7);
      lineItems.push({description: name, qty, unit, unit_price: price, line_total: r2(qty * price), note: ''});
    }
    renderLines(); recalcTotals();
    document.getElementById('prodPickerModal').style.display='none';
  });

  document.getElementById('qDiscount').addEventListener('input', recalcTotals);
  document.getElementById('qTaxPct').addEventListener('input',   recalcTotals);

  document.getElementById('qSaveDraftBtn').addEventListener('click', () => saveQuote('draft'));
  document.getElementById('qSaveSendBtn').addEventListener('click',  () => saveQuote('sent'));

  document.getElementById('prodPickerModal').addEventListener('click', e => {
    if (e.target.id === 'prodPickerModal') document.getElementById('prodPickerModal').style.display = 'none';
  });
})(); // end initQuotationForm

/* ═══ OPEN / CLEAR FORM (global scope — needed by onclick) ═══ */
async function openNew() {
  editingId = null;
  lineItems = [];
  renderLines(); recalcTotals();
  document.getElementById('qId').value         = '';
  document.getElementById('qCompany').value    = '';
  document.getElementById('qDate').value       = new Date().toISOString().split('T')[0];
  document.getElementById('qValidUntil').value = '';
  document.getElementById('qDiscount').value   = 0;
  document.getElementById('qTaxPct').value     = 0;
  document.getElementById('qNote').value       = '';
  document.getElementById('qTerms').value      = '';
  const r = await apiGet(`${AJAX}?action=next_no`);
  document.getElementById('qNo').value = r.no || '';
  document.getElementById('qModalTitle').textContent = 'New Quotation';
  document.getElementById('qModal').style.display = 'flex';
}

async function openEdit(id) {
  const r = await apiGet(`${AJAX}?action=view&id=${id}`);
  if (!r.success) { showToast(r.error,'error'); return; }
  const q = r.quote;
  editingId = id;
  document.getElementById('qId').value          = id;
  document.getElementById('qCompany').value      = q.company_id;
  document.getElementById('qNo').value           = q.quote_no;
  document.getElementById('qDate').value         = q.quote_date;
  document.getElementById('qValidUntil').value   = q.valid_until || '';
  document.getElementById('qDiscount').value     = q.discount;
  document.getElementById('qTaxPct').value       = q.tax_pct;
  document.getElementById('qNote').value         = q.note || '';
  document.getElementById('qTerms').value        = q.terms || '';
  lineItems = r.items.map(it=>({description:it.description,qty:parseFloat(it.qty),unit:it.unit||'',unit_price:parseFloat(it.unit_price),line_total:parseFloat(it.line_total),note:it.note||''}));
  renderLines(); recalcTotals();
  document.getElementById('qModalTitle').textContent = `Edit Quotation ${q.quote_no}`;
  document.getElementById('qModal').style.display = 'flex';
}

/* ═══ SAVE ═══ */
async function saveQuote(sendStatus) {
  const company = document.getElementById('qCompany').value;
  const date    = document.getElementById('qDate').value;
  if (!company) { showToast('Please select a party','error'); return; }
  if (!date)    { showToast('Date is required','error'); return; }
  if (!lineItems.length) { showToast('Add at least one line item','error'); return; }

  const fd = new FormData();
  fd.append('action','save');
  fd.append('id',           document.getElementById('qId').value||'0');
  fd.append('company_id',   company);
  fd.append('quote_no',     document.getElementById('qNo').value);
  fd.append('quote_date',   date);
  fd.append('valid_until',  document.getElementById('qValidUntil').value);
  fd.append('discount',     document.getElementById('qDiscount').value);
  fd.append('tax_pct',      document.getElementById('qTaxPct').value);
  fd.append('note',         document.getElementById('qNote').value);
  fd.append('terms',        document.getElementById('qTerms').value);
  fd.append('items',        JSON.stringify(lineItems));

  const r = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error||'Error','error'); return; }

  if (sendStatus === 'sent') {
    const fd2 = new FormData();
    fd2.append('action','set_status'); fd2.append('id',r.id); fd2.append('status','sent');
    await csrfFetch(AJAX, fd2);
  }

  showToast('Quotation saved!','success');
  document.getElementById('qModal').style.display = 'none';
  loadTable(currentPage);
}

/* ═══ VIEW ═══ */
async function openView(id) {
  viewingId = id;
  const r = await apiGet(`${AJAX}?action=view&id=${id}`);
  if (!r.success) { showToast(r.error,'error'); return; }
  const q  = r.quote;

  document.getElementById('qViewTitle').textContent = `${q.quote_no} — ${q.company}`;

  const rows = r.items.map((it,i)=>`<tr class="divider-top">
    <td style="padding:7px 10px">${i+1}</td>
    <td style="padding:7px 10px">${esc(it.description)}${it.note?`<div style="font-size:11px;color:var(--text-3);font-style:italic">${esc(it.note)}</div>`:''}</td>
    <td style="padding:7px 10px;text-align:right">${parseFloat(it.qty).toLocaleString('en',{maximumFractionDigits:3})}</td>
    <td style="padding:7px 10px">${esc(it.unit||'')}</td>
    <td style="padding:7px 10px;text-align:right">${fmt(it.unit_price)}</td>
    <td style="padding:7px 10px;text-align:right;font-weight:600">${fmt(it.line_total)}</td>
  </tr>`).join('');

  document.getElementById('qViewBody').innerHTML = `
    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:16px;font-size:12px">
      <div><div class="lbl-meta">Party</div><strong>${esc(q.company)}</strong></div>
      <div><div class="lbl-meta">Status</div>${statusBadge(q.status)}</div>
      <div><div class="lbl-meta">Quote Date</div>${q.quote_date}</div>
      <div><div class="lbl-meta">Valid Until</div>${q.valid_until||'—'}</div>
    </div>
    <table style="width:100%;border-collapse:collapse;font-size:12px;margin:12px 0">
      <thead><tr class="bg-surface2">
        <th style="padding:8px 10px;text-align:left">#</th>
        <th style="padding:8px 10px;text-align:left">Description</th>
        <th style="padding:8px 10px;text-align:right">Qty</th>
        <th style="padding:8px 10px">Unit</th>
        <th style="padding:8px 10px;text-align:right">Price</th>
        <th style="padding:8px 10px;text-align:right">Total</th>
      </tr></thead>
      <tbody>${rows}</tbody>
    </table>
    <div style="display:flex;justify-content:flex-end;margin-bottom:12px">
      <div style="width:220px;font-size:13px">
        <div class="row-kv"><span class="c-text2">Subtotal</span><span>${fmt(q.subtotal)}</span></div>
        ${parseFloat(q.discount)>0?`<div class="row-kv"><span class="c-text2">Discount</span><span>-${fmt(q.discount)}</span></div>`:''}
        ${parseFloat(q.tax_pct)>0?`<div class="row-kv"><span class="c-text2">Tax (${q.tax_pct}%)</span><span>${fmt(q.tax_amount)}</span></div>`:''}
        <div style="display:flex;justify-content:space-between;padding:6px 0;border-top:2px solid var(--border);margin-top:4px;font-weight:700;font-size:15px"><span>Total</span><span class="c-accent">${fmt(q.total)}</span></div>
      </div>
    </div>
    ${q.note?`<div style="font-size:12px;color:var(--text-2);margin-bottom:6px"><strong>Note:</strong> ${esc(q.note)}</div>`:''}
    ${q.terms?`<div style="font-size:12px;color:var(--text-2);padding:10px;background:var(--surface-2);border-radius:6px"><strong>Terms:</strong><br>${esc(q.terms)}</div>`:''}`;

  document.getElementById('qViewPrint').onclick     = () => window.open(`${window.APP_BASE || ''}/modules/quotation/print_quote.php?id=${id}`,'_blank');
  document.getElementById('qViewEdit').onclick      = () => { document.getElementById('qViewModal').style.display='none'; openEdit(id); };
  document.getElementById('qViewDuplicate').onclick = () => duplicateQuote(id);
  document.getElementById('qViewDelete').onclick    = () => deleteQuote(id);

  document.querySelectorAll('.q-setstatus').forEach(btn => {
    btn.onclick = async () => {
      const fd = new FormData(); fd.append('action','set_status'); fd.append('id',id); fd.append('status',btn.dataset.status);
      const res = await csrfFetch(AJAX, fd);
      if (res.success) { showToast('Status updated','success'); openView(id); loadTable(currentPage); }
      else showToast(res.error,'error');
    };
  });

  document.getElementById('qViewModal').style.display = 'flex';
}

/* ═══ ACTIONS ═══ */
async function duplicateQuote(id) {
  const fd = new FormData(); fd.append('action','duplicate'); fd.append('id',id);
  const r = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error,'error'); return; }
  showToast(`Duplicated as ${r.quote_no}!`,'success');
  document.getElementById('qViewModal').style.display='none';
  loadTable(1); openEdit(r.id);
}

async function deleteQuote(id) {
  if (!confirm('Delete this quotation? This cannot be undone.')) return;
  const fd = new FormData(); fd.append('action','delete'); fd.append('id',id);
  const r = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error,'error'); return; }
  showToast('Deleted','success');
  document.getElementById('qViewModal').style.display='none';
  loadTable(currentPage);
}

/* ═══ MODAL WIRING ═══ */
// Wire modals and initial load directly — DOM already ready
document.getElementById('btnNew').addEventListener('click', openNew);
document.getElementById('qModalClose').addEventListener('click',  () => { document.getElementById('qModal').style.display='none'; });
document.getElementById('qCancelBtn').addEventListener('click',   () => { document.getElementById('qModal').style.display='none'; });
document.getElementById('qViewClose').addEventListener('click',   () => { document.getElementById('qViewModal').style.display='none'; });
document.getElementById('btnAutoNo').addEventListener('click', async () => {
  const r = await apiGet(`${AJAX}?action=next_no`);
  document.getElementById('qNo').value = r.no || '';
});

['qModal','qViewModal'].forEach(mid => {
  document.getElementById(mid).addEventListener('click', e => {
    if (e.target.id === mid) document.getElementById(mid).style.display='none';
  });
});

/* ── URL filter sync ────────────────────────────────────────── */
function updateQuoteFilterUrl() {
  urlState.push({
    q: currentSearch, status: currentStatus,
    company: currentCompany || '', from: currentFrom, to: currentTo,
  });
  const hasFilters = currentSearch || currentStatus || (currentCompany && currentCompany !== '0') || currentFrom || currentTo;
  document.getElementById('fReset').style.display = hasFilters ? '' : 'none';
}

/* ── Export CSV ─────────────────────────────────────────────── */
function exportQuoteCsv(ids) {
  const {col, dir} = _qtSort ? _qtSort.get() : {col:'', dir:'desc'};
  let url = `${AJAX}?action=export_csv` +
    `&search=${encodeURIComponent(currentSearch)}&company_id=${currentCompany}` +
    `&status=${currentStatus}&from=${currentFrom}&to=${currentTo}` +
    `&sort_col=${col}&sort_dir=${dir}`;
  if (ids && ids.length) url += '&ids=' + ids.map(Number).join(',');
  window.open(url, '_blank');
}

loadTable(1);
</script>
<?php include_layout_footer_close(); ?>
