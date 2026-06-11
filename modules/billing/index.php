<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';

// ── Module guard — must run before any DB queries (B5 fix) ───
if (!is_module_enabled('billing')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Billing Invoices');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}

$companies = db()->query("SELECT id, name FROM companies ORDER BY name")->fetchAll();
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Sales';
$GLOBALS['breadcrumb_page']  = 'Sales Invoices';
include_layout_header('Sales Invoices', 'billing');
?>

<div class="page-toolbar">
  <nav class="breadcrumb">
    <a href="<?= APP_BASE ?>/">Dashboard</a>
    <span class="bc-sep">/</span><span class="bc-group">Sales</span>
    <span class="bc-sep">/</span><span aria-current="page">Sales Invoices</span>
  </nav>
  <div class="page-actions">
    <a href="statement.php" class="btn btn-ghost btn-sm">Party Ledger</a>
    <button class="btn btn-ghost btn-sm" id="btnExportCsv">Export CSV</button>
    <button class="btn btn-ghost btn-sm" id="btnToggleLedger" title="Show/hide historical ledger invoices">
      <span id="ledgerToggleLabel">Show Historical</span>
    </button>
    <button class="btn btn-primary btn-sm" id="btnNewInvoice">+ New Invoice</button>
  </div>
</div>

<div class="filter-strip" id="filterStrip">
  <input type="text" class="form-control" id="srchInv" placeholder="Invoice no, party…" style="flex:1;min-width:140px">
  <select class="form-control" id="filterStatus" style="min-width:115px">
    <option value="">All Status</option>
    <option value="draft">Draft</option>
    <option value="sent">Sent</option>
    <option value="partial">Partial</option>
    <option value="paid">Paid</option>
    <option value="void">Void</option>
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
  <button class="btn btn-sm btn-ghost" onclick="bulkExportCsv()">Export CSV</button>
  <button class="btn btn-sm btn-danger" onclick="bulkVoidInvoices()">Void</button>
  <button class="btn btn-sm btn-ghost" onclick="_invBulk && _invBulk.clear()">Deselect</button>
</div>

<!-- Invoice table -->
<div class="table-shell">
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th style="width:36px"><input type="checkbox" id="selectAll"></th>
          <th class="sortable" data-col="inv.id"># <span class="sort-icon"></span></th>
          <th class="sortable" data-col="inv.invoice_no">Invoice No <span class="sort-icon"></span></th>
          <th class="sortable" data-col="inv.invoice_date">Date <span class="sort-icon"></span></th>
          <th>Due Date</th>
          <th class="sortable" data-col="c.name">Party <span class="sort-icon"></span></th>
          <th>Type</th>
          <th class="sortable text-right" data-col="inv.total">Total <span class="sort-icon"></span></th>
          <th class="text-right">Paid</th>
          <th class="text-right">Balance</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="invTbody"></tbody>
    </table>
  </div>
</div>
<div class="pagination" id="invPagination"></div>


<!-- ════════════════════════════════════════
     NEW / EDIT INVOICE MODAL
════════════════════════════════════════════ -->
<div class="modal-backdrop" id="invModal" style="display:none">
  <div class="modal modal-xl">
    <div class="modal-header">
      <h3 class="modal-title" id="invModalTitle">New Billing Invoice</h3>
      <button class="modal-close" id="invModalClose" title="Close"><svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg></button>
    </div>
    <div class="modal-body">

      <input type="hidden" id="invId">
      <input type="hidden" id="invSoId">
      <input type="hidden" id="invCompanyId">
      <input type="hidden" id="invInvoiceType" value="delivery">

      <!-- Invoice type selector — new invoice only -->
      <div id="invTypePicker" class="mb-14">
        <label class="form-label" style="font-weight:600">Invoice Type</label>
        <div style="display:flex;gap:20px;margin-top:6px;flex-wrap:wrap">
          <label style="display:flex;align-items:center;gap:6px;cursor:pointer">
            <input type="radio" name="invType" id="invTypeDelivery" value="delivery" checked>
            <span>Delivery-Linked</span>
            <span class="hint">(requires delivery invoice)</span>
          </label>
          <label style="display:flex;align-items:center;gap:6px;cursor:pointer">
            <input type="radio" name="invType" id="invTypeStandalone" value="standalone">
            <span>Standalone</span>
            <span class="hint">(no delivery)</span>
          </label>
        </div>
      </div>

      <!-- SO Picker (only on new) -->
      <div id="soPicker">
        <div class="form-group">
          <label class="form-label">Select Delivery Invoice *</label>
          <select id="soSelect" class="form-control">
            <option value="">— Pick a delivery —</option>
          </select>
        </div>
        <div style="font-size:12px;color:var(--text-3);margin-top:-6px;margin-bottom:10px">
          Select a delivery invoice to auto-populate items. Each delivery can have only one billing invoice.
        </div>
      </div>

      <!-- Standalone company picker — shown when type = standalone (new invoice only) -->
      <div id="standalonePicker" style="display:none;margin-bottom:4px">
        <div class="form-group">
          <label class="form-label">Party / Customer *</label>
          <select id="saCompanySelect" class="form-control">
            <option value="">— Select customer —</option>
            <?php foreach ($companies as $co): ?>
              <option value="<?= $co['id'] ?>"><?= htmlspecialchars($co['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group" id="manualDiGroup">
          <label class="form-label">Delivery Invoice No <span style="color:var(--text-3);font-weight:400;font-size:11px">(optional reference)</span></label>
          <input type="text" id="invManualDiNo" class="form-control" placeholder="e.g. DI-000042">
        </div>
      </div>

      <!-- Invoice form body (shown after SO selected or on edit) -->
      <div id="invFormBody" style="display:none">
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-bottom:12px">
          <div class="form-group">
            <label class="form-label">Invoice No *</label>
            <input type="text" id="invNo" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">Invoice Date *</label>
            <input type="date" id="invDate" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">Due Date</label>
            <input type="date" id="invDueDate" class="form-control">
          </div>
        </div>
        <div class="form-group mb-12">
          <label class="form-label">Party</label>
          <input type="text" id="invPartyDisplay" class="form-control bg-surface2" readonly>
        </div>
        <div class="form-group mb-12" id="manualDiEditGroup" style="display:none">
          <label class="form-label">Delivery Invoice No <span style="color:var(--text-3);font-weight:400;font-size:11px">(optional reference)</span></label>
          <input type="text" id="invManualDiNoEdit" class="form-control" placeholder="e.g. DI-000042">
        </div>

        <!-- Line items -->
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
          <label class="form-label" style="margin:0;font-weight:600">Line Items</label>
          <button type="button" class="btn btn-xs btn-ghost" id="addLineBtn">+ Add Line</button>
        </div>
        <div style="overflow-x:auto;-webkit-overflow-scrolling:touch;margin-bottom:12px">
          <table class="data-table" style="font-size:12px;min-width:500px">
            <thead>
              <tr>
                <th style="min-width:200px">Description</th>
                <th style="width:110px">Qty</th>
                <th style="width:80px">Unit</th>
                <th style="width:110px">Unit Price</th>
                <th style="width:100px;text-align:right">Total</th>
                <th style="width:36px"></th>
              </tr>
            </thead>
            <tbody id="lineItemsBody"></tbody>
          </table>
        </div>

        <!-- Totals panel -->
        <div style="display:flex;justify-content:flex-end;flex-wrap:wrap">
          <div style="width:100%;max-width:290px">
            <div style="display:grid;grid-template-columns:1fr 130px;gap:6px;align-items:center;font-size:13px">
              <span class="c-text2">Subtotal</span>
              <span id="dispSubtotal" class="text-right-med">0.00</span>

              <label class="form-label m-0">Discount</label>
              <input type="number" id="invDiscount" class="form-control" min="0" step="0.01" value="0"
                     style="height:30px;font-size:12px;text-align:right">

              <label class="form-label m-0">Tax %</label>
              <input type="number" id="invTaxPct" class="form-control" min="0" max="100" step="0.01" value="0"
                     style="height:30px;font-size:12px;text-align:right">

              <span class="c-text2">Tax Amount</span>
              <span id="dispTax" class="text-right">0.00</span>

              <span style="font-weight:700;font-size:15px">Total</span>
              <span id="dispTotal" style="text-align:right;font-weight:700;font-size:15px;color:var(--accent)">0.00</span>
            </div>
          </div>
        </div>

        <div class="form-group" style="margin-top:12px">
          <label class="form-label">Note</label>
          <textarea id="invNote" class="form-control" rows="2" placeholder="Optional note…"></textarea>
        </div>
      </div><!-- /invFormBody -->

    </div><!-- /modal-body -->
    <div class="modal-footer">
      <button class="btn btn-ghost" id="invCancelBtn">Cancel</button>
      <button class="btn btn-primary" id="invSaveBtn" style="display:none">Save Invoice</button>
    </div>
  </div>
</div>


<!-- ════════════════════════════════════════
     PAYMENT MODAL
════════════════════════════════════════════ -->
<div class="modal-backdrop" id="payModal" style="display:none">
  <div class="modal modal-sm">
    <div class="modal-header">
      <h3 class="modal-title">Record Payment</h3>
      <button class="modal-close" id="payModalClose" title="Close"><svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg></button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="payInvId">
      <div style="background:var(--surface-2);border-radius:8px;padding:12px 16px;margin-bottom:16px;font-size:13px">
        <div style="display:flex;justify-content:space-between;margin-bottom:4px">
          <span class="c-text2">Invoice</span>
          <strong id="payInvNo">—</strong>
        </div>
        <div style="display:flex;justify-content:space-between">
          <span class="c-text2">Outstanding Due</span>
          <strong id="payDue" style="color:var(--danger);font-size:15px">0.00</strong>
        </div>
        <div id="payAdvanceNote" style="display:none;margin-top:6px;padding:6px 10px;background:var(--surface-2);border-radius:4px;font-size:12px;color:var(--text-2)"></div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
        <div class="form-group">
          <label class="form-label">Payment Date *</label>
          <input type="date" id="payDate" class="form-control">
        </div>
        <div class="form-group">
          <label class="form-label">Amount *</label>
          <input type="number" id="payAmount" class="form-control" min="0.01" step="0.01">
        </div>
        <div class="form-group">
          <label class="form-label">Method</label>
          <select id="payMethod" class="form-control">
            <option value="cash">Cash</option>
            <option value="bank_transfer">Bank Transfer</option>
            <option value="cheque">Cheque</option>
            <option value="other">Other</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">MR No <span style="color:var(--text-3);font-weight:400;font-size:11px">(auto if blank)</span></label>
          <input type="text" id="payMrNo" class="form-control" placeholder="e.g. MR-00001">
        </div>
        <div class="form-group">
          <label class="form-label">Reference / Cheque No</label>
          <input type="text" id="payRef" class="form-control" placeholder="Optional">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Note</label>
        <input type="text" id="payNote" class="form-control" placeholder="Optional">
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" id="payCancelBtn">Cancel</button>
      <button class="btn btn-primary" id="paySaveBtn">Save Payment</button>
    </div>
  </div>
</div>


<!-- ════════════════════════════════════════
     VIEW INVOICE MODAL
════════════════════════════════════════════ -->
<div class="modal-backdrop" id="viewModal" style="display:none">
  <div class="modal modal-lg">
    <div class="modal-header">
      <h3 class="modal-title" id="viewModalTitle">Invoice</h3>
      <div style="display:flex;gap:6px;align-items:center">
        <button class="btn btn-icon-xs btn-act-print" id="viewPrintBtn" title="Print Invoice"><svg class="icon icon-print icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg></button>
        <button class="btn btn-icon-xs btn-act-print" id="viewPrintReceiptBtn" style="display:none" title="Print Receipt"><svg class="icon icon-receipt icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-receipt"></use></svg></button>
        <button class="btn btn-icon-xs btn-act-payment" id="viewAddPayBtn" title="Record Payment"><svg class="icon icon-credit-card" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-credit-card"></use></svg></button>
        <button class="btn btn-icon-xs btn-act-edit" id="viewEditBtn" title="Edit Invoice"><svg class="icon icon-edit" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg></button>
        <button class="btn btn-icon-xs btn-act-void" id="viewVoidBtn" style="display:none" title="Void Invoice"><svg class="icon icon-ban" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-ban"></use></svg></button>
        <button class="btn btn-icon-xs btn-danger" id="viewDeleteBtn" style="display:none" title="Delete Invoice"><svg class="icon icon-trash" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button>
        <button class="modal-close" id="viewModalClose" title="Close"><svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg></button>
      </div>
    </div>
    <div class="modal-body" id="viewModalBody" style="padding:0"></div>
  </div>
</div>

<?php
require_once '../../includes/footer.php';
include_layout_footer_assets();
?>
<script>
const AJAX = `${window.APP_BASE || ''}/modules/billing/ajax_billing.php`;

/* ── state ── */
let currentPage = 1, currentSearch = '', currentCompany = 0, currentStatus = '';
let currentFrom = '', currentTo = '';
let showLedger  = false;
let lineItems   = [];
let viewingInvId = null;
let _invSort, _invBulk;

/* ── utils ── */
// fmt(), esc(), openModal(), closeModal() are defined globally in assets/js/app.js
function r2(n) { return Math.round(n * 100) / 100; }

function statusBadgeHtml(s) {
  const map = {draft:'badge-gray',sent:'badge-blue',partial:'badge-yellow',paid:'badge-green',void:'badge-red'};
  return `<span class="badge ${map[s]||'badge-gray'}">${s}</span>`;
}

/* ════════════════════════════════════════
   INVOICE LIST
════════════════════════════════════════ */
async function loadTable(page = 1) {
  currentPage = page;
  showTableLoading('invTbody', 12);
  const {col, dir} = _invSort ? _invSort.get() : {col:'', dir:'desc'};
  const r = await apiGet(
    `${AJAX}?action=list&page=${page}` +
    `&search=${encodeURIComponent(currentSearch)}&company_id=${currentCompany}` +
    `&status=${currentStatus}&from=${currentFrom}&to=${currentTo}` +
    `&sort_col=${col}&sort_dir=${dir}&show_ledger=${showLedger?1:0}`
  );
  updateFilterUrl();
  const tbody = document.getElementById('invTbody');
  if (!r.success || !r.rows.length) {
    tbody.innerHTML = `<tr><td colspan="12" class="empty-cell2">No invoices found.</td></tr>`;
    document.getElementById('invPagination').innerHTML = '';
    if (_invBulk) _invBulk.clear();
    return;
  }
  tbody.innerHTML = r.rows.map(row => {
    const dueVal  = parseFloat(row.due) || 0;
    const dueHtml = dueVal > 0
      ? `<span style="color:var(--danger);font-weight:600">${fmt(dueVal)}</span>`
      : dueVal < 0
        ? `<span class="badge badge-green" style="font-size:11px">Advance: ${fmt(Math.abs(dueVal))}</span>`
        : `<span class="c-success">0.00</span>`;
    const canEdit   = row.status !== 'void' && row.status !== 'paid';
    const canPay    = row.status !== 'void';
    const canVoid   = row.status !== 'void' && row.status !== 'paid';
    const canDelete = row.status === 'draft' || row.status === 'void';
    return `<tr data-id="${row.id}" data-status="${row.status}">
      <td><input type="checkbox" class="row-check" value="${row.id}"></td>
      <td class="mono" style="color:var(--text-3);font-size:11px">${row.id}</td>
      <td>
        <strong>${esc(row.invoice_no)}</strong>
        ${row.so_invoice   ? `<div class="hint">DI: ${esc(row.so_invoice)}</div>`   : ''}
        ${row.manual_di_no ? `<div class="hint">DI: ${esc(row.manual_di_no)}</div>` : ''}
      </td>
      <td class="mono">${row.invoice_date}</td>
      <td>${row.due_date || '—'}</td>
      <td>${esc(row.company)}</td>
      <td>${row.invoice_type === 'ledger'
          ? '<span class="badge badge-gray"   style="font-size:10px">Historical</span>'
          : row.invoice_type === 'standalone'
            ? '<span class="badge badge-purple" style="font-size:10px">Standalone</span>'
            : '<span class="badge badge-blue"   style="font-size:10px">Delivery</span>'}</td>
      <td class="mono text-right-med">${fmt(row.total)}</td>
      <td class="mono" style="text-align:right;color:var(--success)">${fmt(row.paid)}</td>
      <td class="text-right">${dueHtml}</td>
      <td>${statusBadgeHtml(row.status)}</td>
      <td>
        <div style="display:flex;gap:3px;flex-wrap:wrap;align-items:center">
          <button class="btn btn-icon-xs btn-act-view" onclick="openView(${row.id})" title="View"><svg class="icon icon-eye" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-eye"></use></svg></button>
          ${canEdit ? `<button class="btn btn-icon-xs btn-act-edit" onclick="openEdit(${row.id})" title="Edit"><svg class="icon icon-edit" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg></button>` : ''}
          ${canPay  ? `<button class="btn btn-icon-xs btn-act-payment" onclick="openPayModal(${row.id},'${esc(row.invoice_no)}',${dueVal})" title="Record Payment"><svg class="icon icon-credit-card" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-credit-card"></use></svg></button>` : ''}
          ${canVoid ? `<button class="btn btn-icon-xs btn-act-void" onclick="voidInvoice(${row.id})" title="Void Invoice"><svg class="icon icon-ban" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-ban"></use></svg></button>` : ''}
          ${canDelete ? `<button class="btn btn-icon-xs btn-danger" onclick="deleteInvoice(${row.id})" title="Delete Invoice"><svg class="icon icon-trash" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button>` : ''}
          <a href="${window.APP_BASE||''}/modules/billing/print_invoice.php?id=${row.id}" target="_blank" class="btn btn-icon-xs btn-act-print" title="Print Invoice"><svg class="icon icon-print" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg></a>
        </div>
      </td>
    </tr>`;
  }).join('');
  buildPagination('invPagination', r.total, r.per_page, r.page, loadTable);
  if (_invBulk) _invBulk.resync();
}

/* ── filters ── */
// Wire filter controls
const srch = document.getElementById('srchInv');
srch.addEventListener('input', debounce(() => { currentSearch = srch.value; loadTable(1); }));
document.getElementById('filterStatus').addEventListener('change',  e => { currentStatus  = e.target.value; loadTable(1); });
document.getElementById('filterCompany').addEventListener('change', e => { currentCompany = e.target.value; loadTable(1); });
document.getElementById('fFrom').addEventListener('change', e => { currentFrom = e.target.value; loadTable(1); });
document.getElementById('fTo').addEventListener('change',   e => { currentTo   = e.target.value; loadTable(1); });
document.getElementById('fReset').addEventListener('click', e => {
  e.preventDefault();
  currentSearch = ''; currentStatus = ''; currentCompany = 0;
  currentFrom = ''; currentTo = '';
  srch.value = ''; 
  document.getElementById('filterStatus').value  = '';
  document.getElementById('filterCompany').value = '';
  document.getElementById('fFrom').value = '';
  document.getElementById('fTo').value   = '';
  loadTable(1);
});

function toggleLedger() {
  showLedger = !showLedger;
  const btn   = document.getElementById('btnToggleLedger');
  const label = document.getElementById('ledgerToggleLabel');
  label.textContent = showLedger ? 'Hide Historical' : 'Show Historical';
  btn.classList.toggle('btn-active', showLedger);
  loadTable(1);
}


/* ════════════════════════════════════════
   NEW INVOICE FLOW
════════════════════════════════════════ */
async function openNewInvoice() {
  clearInvoiceForm();
  document.getElementById('invModalTitle').textContent = 'New Billing Invoice';
  document.getElementById('invTypePicker').style.display    = '';
  document.getElementById('invTypeDelivery').checked        = true;
  document.getElementById('invTypeStandalone').checked      = false;
  document.getElementById('invInvoiceType').value           = 'delivery';
  document.getElementById('soPicker').style.display         = '';
  document.getElementById('standalonePicker').style.display = 'none';
  document.getElementById('invFormBody').style.display = 'none';
  document.getElementById('invSaveBtn').style.display  = 'none';

  /* Load unbilled stock outs */
  const r   = await apiGet(`${window.APP_BASE||''}/modules/stock_out/ajax_stock_out.php?action=list&page=1&per_page=500&unbilled=1`);
  const sel = document.getElementById('soSelect');
  sel.innerHTML = '<option value="">— Pick a delivery —</option>';
  if (r.success && r.rows.length) {
    r.rows.forEach(so => {
      const opt = document.createElement('option');
      opt.value       = so.id;
      opt.textContent = `${so.invoice || '#'+so.id}  |  ${so.company}  |  ${so.date}`;
      sel.appendChild(opt);
    });
  } else {
    sel.innerHTML += '<option disabled>No unbilled deliveries found</option>';
  }
  openModal('invModal');
  return Promise.resolve(); // allow .then() chaining for ?so_id= flow
}

// Wire all event handlers immediately (app.js already parsed, DOM ready)
(function initBillingPage() {

  document.getElementById('soSelect').addEventListener('change', async function() {
    const soId = parseInt(this.value);
    if (!soId) {
      document.getElementById('invFormBody').style.display = 'none';
      document.getElementById('invSaveBtn').style.display  = 'none';
      return;
    }
    const r = await apiGet(`${AJAX}?action=prefill&stock_out_id=${soId}`);
    if (!r.success) { showToast(r.error, 'error'); return; }

    if (r.existing_invoice_id) {
      if (r.existing_invoice_status === 'void') {
        // Previous invoice was voided — allow creating a fresh one for this delivery
        if (!confirm(`Invoice #${r.existing_invoice_id} for this delivery was voided. Create a new invoice?`)) return;
        // fall through to populate the form below
      } else {
        // Active invoice exists — ask user to open it instead
        if (!confirm(`This delivery already has invoice #${r.existing_invoice_id}. Open it?`)) return;
        closeModal('invModal');
        openView(r.existing_invoice_id);
        return;
      }
    }

    document.getElementById('invId').value         = '';
    document.getElementById('invSoId').value       = soId;
    document.getElementById('invCompanyId').value  = r.header.company_id;
    document.getElementById('invNo').value         = r.next_no;
    document.getElementById('invDate').value       = r.header.date;
    document.getElementById('invPartyDisplay').value = r.header.company;

    lineItems = r.lines.map(l => ({
      so_item_id:  l.so_item_id  ?? null,
      description: l.description ?? '',
      qty:         parseFloat(l.qty)        || 0,
      unit:        l.unit        ?? '',
      unit_price:  parseFloat(l.unit_price) || 0,
      line_total:  parseFloat(l.line_total) || 0,
    }));
    renderLineItems();
    recalcTotals();
    document.getElementById('invFormBody').style.display = '';
    document.getElementById('invSaveBtn').style.display  = '';
  });

  // ── Invoice type radio toggle ─────────────────────────────────────────────
  document.querySelectorAll('input[name="invType"]').forEach(rb => {
    rb.addEventListener('change', async function () {
      const isDelivery = this.value === 'delivery';
      document.getElementById('invInvoiceType').value            = this.value;
      document.getElementById('soPicker').style.display          = isDelivery ? '' : 'none';
      document.getElementById('standalonePicker').style.display  = isDelivery ? 'none' : '';
      document.getElementById('manualDiGroup').style.display     = isDelivery ? 'none' : '';
      if (!isDelivery) {
        // Standalone — pre-fill invoice no and today's date, show form immediately
        document.getElementById('invSoId').value = '';
        if (!document.getElementById('invId').value) {
          const nr = await apiGet(`${AJAX}?action=next_no`);
          if (nr.success) document.getElementById('invNo').value = nr.no;
          document.getElementById('invDate').value = new Date().toISOString().split('T')[0];
        }
        lineItems = [{so_item_id:null, description:'', qty:1, unit:'', unit_price:0, line_total:0}];
        renderLineItems();
        recalcTotals();
        document.getElementById('invFormBody').style.display = '';
        document.getElementById('invSaveBtn').style.display  = '';
        // Focus first line description
        setTimeout(() => document.querySelector('#lineItemsBody .li-desc')?.focus(), 50);
      } else {
        // Delivery — hide form until a SO is selected
        document.getElementById('invSoId').value       = '';
        document.getElementById('invCompanyId').value  = '';
        document.getElementById('invPartyDisplay').value = '';
        document.getElementById('invNo').value  = '';
        document.getElementById('invDate').value = '';
        lineItems = [];
        renderLineItems();
        recalcTotals();
        document.getElementById('invFormBody').style.display = 'none';
        document.getElementById('invSaveBtn').style.display  = 'none';
      }
    });
  });

  // ── Standalone: sync customer select → hidden fields ─────────────────────
  document.getElementById('saCompanySelect').addEventListener('change', function () {
    document.getElementById('invCompanyId').value    = this.value;
    document.getElementById('invPartyDisplay').value = this.options[this.selectedIndex].text;
  });

  /* line items events — always sync from DOM so user edits are never lost */
  document.getElementById('lineItemsBody').addEventListener('input', e => {
    const tr = e.target.closest('tr[data-idx]'); if (!tr) return;
    const idx = parseInt(tr.dataset.idx);
    if (idx < 0 || idx >= lineItems.length) return;   // safety guard
    const it = lineItems[idx];
    if (e.target.classList.contains('li-desc'))  it.description = e.target.value;
    if (e.target.classList.contains('li-qty'))   it.qty        = parseFloat(e.target.value) || 0;
    if (e.target.classList.contains('li-unit'))  it.unit       = e.target.value;
    if (e.target.classList.contains('li-price')) it.unit_price = parseFloat(e.target.value) || 0;
    it.line_total = r2(it.qty * it.unit_price);
    tr.querySelector('.li-total').textContent = fmt(it.line_total);
    recalcTotals();
  });

  document.getElementById('lineItemsBody').addEventListener('click', e => {
    if (e.target.classList.contains('li-del')) {
      const idx = parseInt(e.target.dataset.idx);
      if (idx >= 0 && idx < lineItems.length) {
        lineItems.splice(idx, 1);
        renderLineItems(); recalcTotals();
      }
    }
  });

  document.getElementById('addLineBtn').addEventListener('click', () => {
    lineItems.push({so_item_id:null, description:'', qty:1, unit:'', unit_price:0, line_total:0});
    renderLineItems();
    document.getElementById('lineItemsBody').lastElementChild?.querySelector('.li-desc')?.focus();
  });

  document.getElementById('invDiscount').addEventListener('input', recalcTotals);
  document.getElementById('invTaxPct').addEventListener('input',   recalcTotals);

  /* ── Collect fresh line-item values directly from DOM before saving ── */
  function collectLineItemsFromDOM() {
    const rows = document.getElementById('lineItemsBody').querySelectorAll('tr[data-idx]');
    rows.forEach(tr => {
      const idx = parseInt(tr.dataset.idx);
      if (idx < 0 || idx >= lineItems.length) return;
      const it = lineItems[idx];
      it.description = tr.querySelector('.li-desc')?.value  ?? it.description;
      it.qty         = parseFloat(tr.querySelector('.li-qty')?.value)   || it.qty;
      it.unit        = tr.querySelector('.li-unit')?.value  ?? it.unit;
      it.unit_price  = parseFloat(tr.querySelector('.li-price')?.value) || it.unit_price;
      it.line_total  = r2(it.qty * it.unit_price);
    });
  }

  /* save invoice */
  document.getElementById('invSaveBtn').addEventListener('click', async () => {
    const btn = document.getElementById('invSaveBtn');
    btn.disabled = true; btn.textContent = 'Saving…';
    try {
      if (!document.getElementById('invDate').value)  { showToast('Invoice date required', 'error'); return; }

      // Standalone: must have a customer selected
      if (document.getElementById('invInvoiceType').value === 'standalone' &&
          !document.getElementById('invCompanyId').value) {
        showToast('Please select a customer', 'error'); return;
      }

      // Sync DOM → lineItems array before serialising (prevents stale-data saves)
      collectLineItemsFromDOM();

      if (!lineItems.length) { showToast('At least one line item required', 'error'); return; }

      // Build a clean payload — only the fields the server needs
      const itemsPayload = lineItems.map(it => ({
        so_item_id:  it.so_item_id ?? null,
        description: it.description,
        qty:         it.qty,
        unit:        it.unit,
        unit_price:  it.unit_price,
        line_total:  it.line_total,
      }));

      const fd = new FormData();
      fd.append('action',       'save');
      fd.append('id',           document.getElementById('invId').value || '0');
      fd.append('invoice_type', document.getElementById('invInvoiceType').value);
      fd.append('stock_out_id', document.getElementById('invSoId').value);
      fd.append('company_id',   document.getElementById('invCompanyId').value);
      fd.append('invoice_no',   document.getElementById('invNo').value);
      fd.append('invoice_date', document.getElementById('invDate').value);
      fd.append('due_date',     document.getElementById('invDueDate').value);
      fd.append('discount',     document.getElementById('invDiscount').value);
      fd.append('tax_pct',      document.getElementById('invTaxPct').value);
      fd.append('note',         document.getElementById('invNote').value);
      // Mod 3: manual DI reference — use edit field if visible, else new form field
      const manualDiEl = document.getElementById('manualDiEditGroup').style.display !== 'none'
          ? document.getElementById('invManualDiNoEdit')
          : document.getElementById('invManualDiNo');
      fd.append('manual_di_no', manualDiEl ? manualDiEl.value : '');
      fd.append('items',        JSON.stringify(itemsPayload));

      const r = await csrfFetch(AJAX, fd);
      if (!r.success) { showToast(r.error || 'Error saving invoice', 'error'); return; }
      showToast('Invoice saved!', 'success');
      closeModal('invModal');
      loadTable(currentPage);
    } finally {
      btn.disabled = false; btn.textContent = 'Save Invoice';
    }
  });

  /* modal close/cancel */
  document.getElementById('invModalClose').addEventListener('click', () => closeModal('invModal'));
  document.getElementById('invCancelBtn').addEventListener('click',  () => closeModal('invModal'));
  document.getElementById('invModal').addEventListener('click', e => { if (e.target.id === 'invModal') closeModal('invModal'); });

  /* payment modal */
  document.getElementById('paySaveBtn').addEventListener('click', async () => {
    const btn = document.getElementById('paySaveBtn');
    btn.disabled = true; btn.textContent = 'Saving…';
    try {
      const fd = new FormData();
      fd.append('action',       'add_payment');
      fd.append('invoice_id',   document.getElementById('payInvId').value);
      fd.append('payment_date', document.getElementById('payDate').value);
      fd.append('amount',       document.getElementById('payAmount').value);
      fd.append('method',       document.getElementById('payMethod').value);
      fd.append('reference',    document.getElementById('payRef').value);
      fd.append('mr_no',        document.getElementById('payMrNo').value);
      fd.append('note',         document.getElementById('payNote').value);
      const r = await csrfFetch(AJAX, fd);
      if (!r.success) { showToast(r.error || 'Error', 'error'); return; }
      showToast('Payment recorded!', 'success');
      closeModal('payModal');
      loadTable(currentPage);
      if (viewingInvId !== null) openView(viewingInvId); // refresh view modal
    } finally {
      btn.disabled = false; btn.textContent = 'Save Payment';
    }
  });
  document.getElementById('payModalClose').addEventListener('click', () => closeModal('payModal'));
  document.getElementById('payCancelBtn').addEventListener('click',  () => closeModal('payModal'));
  document.getElementById('payModal').addEventListener('click', e => { if (e.target.id === 'payModal') closeModal('payModal'); });

  /* view modal close */
  document.getElementById('viewModalClose').addEventListener('click', () => closeModal('viewModal'));
  document.getElementById('viewModal').addEventListener('click', e => { if (e.target.id === 'viewModal') closeModal('viewModal'); });

  /* new invoice button */
  document.getElementById('btnNewInvoice').addEventListener('click', openNewInvoice);

  /* Export CSV button */
  document.getElementById('btnExportCsv').addEventListener('click', exportCsv);

  /* Init sort */
  _invSort = initSort('billing', () => loadTable(1));

  /* Init bulk select */
  _invBulk = initBulkSelect('invTbody', 'bulkBar', 'bulkCount', 'filterStrip');

  /* Restore URL filter state */
  (function restoreUrlState() {
    const p = urlState.read();
    if (p.q)       { currentSearch = p.q;       srch.value = p.q; }
    if (p.status)  { currentStatus = p.status;  document.getElementById('filterStatus').value  = p.status; }
    if (p.company) { currentCompany = p.company; document.getElementById('filterCompany').value = p.company; }
    if (p.from)    { currentFrom = p.from;       document.getElementById('fFrom').value = p.from; }
    if (p.to)      { currentTo   = p.to;         document.getElementById('fTo').value   = p.to; }
  })();

  /* initial load */
  loadTable(1);

  /* Auto-open from Stock Out "🧾 Bill" button: ?so_id=N */
  const _urlSoId = new URLSearchParams(window.location.search).get('so_id');
  if (_urlSoId) {
    openNewInvoice().then(() => {
      const waitForOpts = setInterval(() => {
        const sel   = document.getElementById('soSelect');
        const found = Array.from(sel.options).find(o => o.value == _urlSoId);
        if (found) {
          sel.value = _urlSoId;
          sel.dispatchEvent(new Event('change'));
          clearInterval(waitForOpts);
        }
      }, 120);
      setTimeout(() => clearInterval(waitForOpts), 5000);
    });
  }

})(); /* end initBillingPage */


/* ════════════════════════════════════════
   FORM HELPERS
════════════════════════════════════════ */
function clearInvoiceForm() {
  ['invId','invSoId','invCompanyId','invNo','invDate','invDueDate','invPartyDisplay','invNote'].forEach(id => {
    const el = document.getElementById(id); if (el) el.value = '';
  });
  document.getElementById('invInvoiceType').value = 'delivery';
  const saSelect = document.getElementById('saCompanySelect');
  if (saSelect) saSelect.selectedIndex = 0;
  document.getElementById('invDiscount').value = 0;
  document.getElementById('invTaxPct').value   = 0;
  // Mod 3: clear manual DI fields
  const mdn = document.getElementById('invManualDiNo');       if (mdn) mdn.value = '';
  const mde = document.getElementById('invManualDiNoEdit');   if (mde) mde.value = '';
  const mdg = document.getElementById('manualDiEditGroup');   if (mdg) mdg.style.display = 'none';
  lineItems = [];
  renderLineItems();
  recalcTotals();
}

function renderLineItems() {
  const tbody = document.getElementById('lineItemsBody');
  if (!lineItems.length) {
    tbody.innerHTML = `<tr><td colspan="6" style="text-align:center;padding:16px;color:var(--text-3);font-size:12px">No items. Click "+ Add Line".</td></tr>`;
    return;
  }
  tbody.innerHTML = lineItems.map((it, i) => `
    <tr data-idx="${i}">
      <td><input type="text"   class="form-control li-desc fs-12"  value="${esc(it.description)}"></td>
      <td><input type="number" class="form-control li-qty fs-12 text-right"   value="${it.qty}"        min="0" step="0.001"></td>
      <td><input type="text"   class="form-control li-unit fs-12"  value="${esc(it.unit||'')}"     ></td>
      <td><input type="number" class="form-control li-price fs-12 text-right" value="${it.unit_price}" min="0" step="0.0001"></td>
      <td style="text-align:right;font-weight:500;padding-right:8px" class="li-total">${fmt(it.line_total)}</td>
      <td><button type="button" class="btn btn-icon-xs btn-danger btn-row-del li-del" data-idx="${i}" title="Remove"><svg class="icon icon-trash icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button></td>
    </tr>`).join('');
}

function recalcTotals() {
  const subtotal  = lineItems.reduce((s, it) => s + (it.line_total || 0), 0);
  const discount  = parseFloat(document.getElementById('invDiscount').value) || 0;
  const taxPct    = parseFloat(document.getElementById('invTaxPct').value)   || 0;
  const afterDisc = Math.max(0, subtotal - discount);
  const tax       = r2(afterDisc * taxPct / 100);
  const total     = r2(afterDisc + tax);
  document.getElementById('dispSubtotal').textContent = fmt(subtotal);
  document.getElementById('dispTax').textContent      = fmt(tax);
  document.getElementById('dispTotal').textContent    = fmt(total);
}


/* ════════════════════════════════════════
   VIEW INVOICE
════════════════════════════════════════ */
async function openView(id) {
  viewingInvId = id;
  const r = await apiGet(`${AJAX}?action=view&id=${id}`);
  if (!r.success) { showToast(r.error, 'error'); return; }
  const inv = r.invoice;

  document.getElementById('viewModalTitle').textContent = `Billing Invoice ${inv.invoice_no}`;

  /* header action buttons */
  document.getElementById('viewPrintBtn').onclick  = () => window.open(`${window.APP_BASE||''}/modules/billing/print_invoice.php?id=${id}`, '_blank');

  /* show Receipt button only when there are payments; link to latest */
  const receiptBtn = document.getElementById('viewPrintReceiptBtn');
  if (r.payments.length) {
    const lastPmt = r.payments[r.payments.length - 1];
    receiptBtn.style.display = '';
    receiptBtn.onclick = () => window.open(`${window.APP_BASE||''}/modules/billing/print_money_receipt.php?id=${lastPmt.id}`, '_blank');
  } else {
    receiptBtn.style.display = 'none';
  }
  document.getElementById('viewAddPayBtn').onclick = () => {
    if (inv.status === 'void') { showToast('Cannot add payment to a voided invoice', 'error'); return; }
    closeModal('viewModal');
    openPayModal(id, inv.invoice_no, inv.due);
  };
  document.getElementById('viewEditBtn').onclick = () => {
    closeModal('viewModal');
    openEdit(id);
  };

  const voidBtn = document.getElementById('viewVoidBtn');
  if (inv.status !== 'void' && inv.status !== 'paid') {
    voidBtn.style.display = '';
    voidBtn.onclick = () => { closeModal('viewModal'); voidInvoice(id); };
  } else {
    voidBtn.style.display = 'none';
  }

  /* hide Edit + Payment buttons for voided invoices */
  document.getElementById('viewEditBtn').style.display   = inv.status === 'void' ? 'none' : '';
  document.getElementById('viewAddPayBtn').style.display = inv.status === 'void' ? 'none' : '';

  const delBtn = document.getElementById('viewDeleteBtn');
  if (inv.status === 'draft' || inv.status === 'void') {
    delBtn.style.display = '';
    delBtn.onclick = () => { closeModal('viewModal'); deleteInvoice(id); };
  } else {
    delBtn.style.display = 'none';
  }

  /* line items */
  const itemsHtml = r.items.length
    ? r.items.map(it => `
        <tr>
          <td>${esc(it.description)}</td>
          <td class="text-right">${parseFloat(it.qty).toLocaleString()}</td>
          <td>${esc(it.unit || '')}</td>
          <td class="text-right">${fmt(it.unit_price)}</td>
          <td class="text-right-med">${fmt(it.line_total)}</td>
        </tr>`).join('')
    : `<tr><td colspan="5" style="text-align:center;color:var(--text-3);padding:12px">No line items</td></tr>`;

  /* payments */
  const pmtsHtml = r.payments.length
    ? r.payments.map(p => `
        <tr>
          <td style="font-family:monospace;font-size:11px;color:var(--accent)">${esc(p.mr_no || ('MR-' + String(p.id).padStart(5,'0')))}</td>
          <td>${p.payment_date}</td>
          <td>${esc(p.method.replace('_',' '))}</td>
          <td class="hint">${esc(p.reference || '—')}</td>
          <td style="text-align:right;color:var(--success);font-weight:600">${fmt(p.amount)}</td>
          <td>
            <div style="display:flex;gap:3px;align-items:center">
              <a href="${window.APP_BASE||''}/modules/billing/print_money_receipt.php?id=${p.id}" target="_blank" class="btn btn-icon-xs btn-act-print" title="Print Money Receipt"><svg class="icon icon-receipt icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-receipt"></use></svg></a>
              <button class="btn btn-icon-xs btn-danger" onclick="deletePayment(${p.id},${id})" title="Delete Payment"><svg class="icon icon-trash" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button>
            </div>
          </td>
        </tr>`).join('')
    : `<tr><td colspan="6" style="text-align:center;color:var(--text-3);padding:10px;font-size:12px">No payments yet</td></tr>`;

  document.getElementById('viewModalBody').innerHTML = `
    <div style="padding:16px 20px">
      <!-- Party / Status row -->
      <div style="display:grid;grid-template-columns:1fr 1fr 1fr 1fr;gap:12px;margin-bottom:16px;font-size:13px">
        <div><div class="hint-mb">Party</div><strong>${esc(inv.company)}</strong></div>
        <div><div class="hint-mb">Status</div>${statusBadgeHtml(inv.status)}</div>
        <div><div class="hint-mb">Invoice Date</div>${inv.invoice_date}</div>
        <div><div class="hint-mb">Due Date</div>${inv.due_date || '—'}</div>
        ${inv.manual_di_no ? `<div><div class="hint-mb">DI Ref</div><strong>${esc(inv.manual_di_no)}</strong></div>` : ''}
      </div>

      <!-- Line items -->
      <div style="font-size:11px;font-weight:600;text-transform:uppercase;color:var(--text-3);margin-bottom:6px;letter-spacing:.05em">Line Items</div>
      <div style="overflow-x:auto;-webkit-overflow-scrolling:touch;margin-bottom:14px">
        <table class="data-table fs-12">
          <thead><tr><th>Description</th><th class="text-right">Qty</th><th>Unit</th><th class="text-right">Price</th><th class="text-right">Total</th></tr></thead>
          <tbody>${itemsHtml}</tbody>
        </table>
      </div>

      <!-- Totals -->
      <div style="display:flex;justify-content:flex-end;margin-bottom:16px">
        <div style="width:260px;font-size:13px">
          <div class="row-kv"><span class="c-text2">Subtotal</span><span>${fmt(inv.subtotal)}</span></div>
          ${parseFloat(inv.discount) > 0 ? `<div class="row-kv"><span class="c-text2">Discount</span><span>−${fmt(inv.discount)}</span></div>` : ''}
          ${parseFloat(inv.tax_pct) > 0  ? `<div class="row-kv"><span class="c-text2">Tax (${inv.tax_pct}%)</span><span>${fmt(inv.tax_amount)}</span></div>` : ''}
          <div style="display:flex;justify-content:space-between;padding:6px 0;border-top:2px solid var(--border);margin-top:4px;font-weight:700;font-size:15px">
            <span>Total</span><span class="c-accent">${fmt(inv.total)}</span>
          </div>
          <div class="row-kv"><span class="c-success">Paid</span><span class="c-success">${fmt(inv.paid)}</span></div>
          <div style="display:flex;justify-content:space-between;padding:4px 0;font-weight:700;font-size:14px;border-top:1px dashed var(--border);margin-top:3px">
            ${parseFloat(inv.due) < 0
              ? `<span style="color:var(--success)">Advance Balance</span><span style="color:var(--success)">${fmt(Math.abs(parseFloat(inv.due)))}</span>`
              : `<span class="c-danger">Balance Due</span><span class="c-danger">${fmt(inv.due)}</span>`
            }
          </div>
        </div>
      </div>

      <!-- Payment history -->
      <div style="font-size:11px;font-weight:600;text-transform:uppercase;color:var(--text-3);margin-bottom:6px;letter-spacing:.05em">Payment History</div>
      <div class="overflow-x-auto">
        <table class="data-table fs-12">
          <thead>
            <tr>
              <th>MR No</th><th>Date</th><th>Method</th><th>Reference</th>
              <th class="text-right">Amount</th><th></th>
            </tr>
          </thead>
          <tbody>${pmtsHtml}</tbody>
        </table>
      </div>

      ${inv.note ? `<div style="margin-top:14px;padding:10px 14px;background:var(--surface-2);border-radius:6px;font-size:12px;color:var(--text-2)"><strong>Note:</strong> ${esc(inv.note)}</div>` : ''}
    </div>`;

  openModal('viewModal');
}

async function deletePayment(pid, invId) {
  if (!confirm('Delete this payment? This will recalculate the invoice status.')) return;
  const fd = new FormData(); fd.append('action','delete_payment'); fd.append('id', pid);
  const r  = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error, 'error'); return; }
  showToast('Payment deleted', 'success');
  loadTable(currentPage);
  openView(invId); // refresh view modal
}


/* ════════════════════════════════════════
   PAYMENT MODAL
════════════════════════════════════════ */
function openPayModal(invId, invNo, due) {
  document.getElementById('payInvId').value       = invId;
  document.getElementById('payInvNo').textContent = invNo;
  document.getElementById('payDue').textContent   = fmt(due);
  document.getElementById('payAmount').value = parseFloat(due) > 0 ? parseFloat(due).toFixed(2) : '';
  document.getElementById('payDate').value   = new Date().toISOString().split('T')[0];
  document.getElementById('payMethod').value = 'cash';
  document.getElementById('payRef').value    = '';
  document.getElementById('payMrNo').value   = '';
  document.getElementById('payNote').value   = '';
  const advanceNote = document.getElementById('payAdvanceNote');
  if (advanceNote) {
    const dueNum = parseFloat(due);
    if (dueNum < 0) {
      advanceNote.textContent = `Party has an existing advance of ${fmt(Math.abs(dueNum))}. New payment will increase advance further.`;
      advanceNote.style.display = '';
    } else if (dueNum === 0) {
      advanceNote.textContent = 'Invoice is fully paid. New payment will create an advance balance.';
      advanceNote.style.display = '';
    } else {
      advanceNote.style.display = 'none';
    }
  }
  openModal('payModal');
}


/* ════════════════════════════════════════
   EDIT INVOICE
════════════════════════════════════════ */
async function openEdit(id) {
  const r = await apiGet(`${AJAX}?action=view&id=${id}`);
  if (!r.success) { showToast(r.error, 'error'); return; }
  const inv = r.invoice;

  document.getElementById('invModalTitle').textContent = `Edit Billing Invoice ${inv.invoice_no}`;
  // On edit: hide type picker (type is immutable); hide both SO and standalone pickers
  document.getElementById('invTypePicker').style.display    = 'none';
  document.getElementById('soPicker').style.display         = 'none';
  document.getElementById('standalonePicker').style.display = 'none';
  document.getElementById('invInvoiceType').value = inv.invoice_type ?? 'delivery';
  document.getElementById('invId').value         = id;
  document.getElementById('invSoId').value       = inv.stock_out_id || '';
  document.getElementById('invCompanyId').value  = inv.company_id;
  document.getElementById('invNo').value         = inv.invoice_no;
  document.getElementById('invDate').value       = inv.invoice_date;
  document.getElementById('invDueDate').value    = inv.due_date || '';
  document.getElementById('invPartyDisplay').value = inv.company;
  document.getElementById('invDiscount').value   = inv.discount;
  document.getElementById('invTaxPct').value     = inv.tax_pct;
  document.getElementById('invNote').value       = inv.note || '';
  // Mod 3: show manual DI field for standalone invoices
  const isStandalone = (inv.invoice_type ?? 'delivery') === 'standalone';
  document.getElementById('manualDiEditGroup').style.display = isStandalone ? '' : 'none';
  document.getElementById('invManualDiNoEdit').value = inv.manual_di_no || '';

  lineItems = r.items.map(it => ({
    so_item_id:  it.stock_out_item_id || null,
    description: it.description       ?? '',
    qty:         parseFloat(it.qty)        || 0,
    unit:        it.unit               ?? '',
    unit_price:  parseFloat(it.unit_price) || 0,
    line_total:  parseFloat(it.line_total) || 0,
  }));
  renderLineItems();
  recalcTotals();
  document.getElementById('invFormBody').style.display = '';
  document.getElementById('invSaveBtn').style.display  = '';
  openModal('invModal');
}


/* ════════════════════════════════════════
   VOID INVOICE
════════════════════════════════════════ */
async function voidInvoice(id) {
  if (!confirm('Void this invoice? This action cannot be undone.')) return;
  const fd = new FormData(); fd.append('action','void'); fd.append('id', id);
  const r  = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error || 'Error', 'error'); return; }
  showToast('Invoice voided', 'success');
  loadTable(currentPage);
}

async function deleteInvoice(id) {
  if (!confirm('Permanently delete this invoice? This cannot be undone.')) return;
  const fd = new FormData(); fd.append('action','delete'); fd.append('id', id);
  const r  = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error || 'Error', 'error'); return; }
  showToast('Invoice deleted', 'success');
  loadTable(currentPage);
}
</script>
<?php include_layout_footer_close(); ?>
