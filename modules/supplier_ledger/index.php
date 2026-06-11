<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';

if (!is_module_enabled('supplier_ledger')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Supplier Ledger');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}

$companies = db()->query("SELECT id, name FROM companies ORDER BY name")->fetchAll();
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Purchases';
$GLOBALS['breadcrumb_page']  = 'Supplier Ledger';
include_layout_header('Supplier Ledger', 'supplier_ledger');
?>

<div class="page-header">
  <div>
    <h2 class="page-title">Supplier Ledger</h2>
    <p class="page-subtitle">Purchase invoices &amp; supplier payment tracking</p>
  </div>
  <div style="display:flex;gap:8px">
    <a href="statement.php" class="btn btn-ghost">Supplier Statement →</a>
    <?php if (can('create')): ?>
    <button class="btn btn-primary" id="btnNewInvoice">+ New Purchase Invoice</button>
    <?php endif; ?>
  </div>
</div>

<!-- Filters -->
<div class="card mb-14">
  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
    <div class="form-group" style="margin:0;flex:1;min-width:160px">
      <label class="form-label">Search</label>
      <input type="text" id="srchInv" class="form-control" placeholder="Invoice no, supplier, ref…">
    </div>
    <div class="form-group" style="margin:0;min-width:160px">
      <label class="form-label">Supplier</label>
      <select id="filterSupplier" class="form-control">
        <option value="">All Suppliers</option>
        <?php foreach ($companies as $co): ?>
          <option value="<?= $co['id'] ?>"><?= htmlspecialchars($co['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group" style="margin:0;min-width:130px">
      <label class="form-label">Status</label>
      <select id="filterStatus" class="form-control">
        <option value="">All</option>
        <option value="draft">Draft</option>
        <option value="received">Received</option>
        <option value="partial">Partial</option>
        <option value="paid">Paid</option>
        <option value="void">Void</option>
      </select>
    </div>
  </div>
</div>

<!-- Invoice table -->
<div class="table-shell">
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>#</th>
          <th>Invoice No</th>
          <th>Date</th>
          <th>Due Date</th>
          <th>Supplier</th>
          <th>Ref No</th>
          <th class="text-right">Total</th>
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
      <h3 class="modal-title" id="invModalTitle">New Purchase Invoice</h3>
      <button class="modal-close" id="invModalClose" title="Close">
        <svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg>
      </button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="invId">
      <input type="hidden" id="invSupplierId">

      <!-- Supplier picker (new invoice only) -->
      <div id="supplierPickerRow" class="form-group">
        <label class="form-label">Supplier *</label>
        <select id="invSupplierSelect" class="form-control">
          <option value="">— Select supplier —</option>
          <?php foreach ($companies as $co): ?>
            <option value="<?= $co['id'] ?>"><?= htmlspecialchars($co['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <!-- Supplier display (edit mode — read only) -->
      <div id="supplierDisplayRow" class="form-group" style="display:none">
        <label class="form-label">Supplier</label>
        <input type="text" id="invSupplierDisplay" class="form-control bg-surface2" readonly>
      </div>

      <!-- Invoice fields -->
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
        <label class="form-label">Supplier Ref No <span style="color:var(--text-3);font-weight:400;font-size:11px">(their invoice / PO number)</span></label>
        <input type="text" id="invRefNo" class="form-control" placeholder="Optional">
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
              <th style="min-width:160px">Product</th>
              <th style="min-width:180px">Description</th>
              <th style="width:90px">Qty</th>
              <th style="width:70px">Unit</th>
              <th style="width:110px">Unit Price</th>
              <th style="width:100px;text-align:right">Total</th>
              <th style="width:36px"></th>
            </tr>
          </thead>
          <tbody id="lineItemsBody"></tbody>
        </table>
      </div>

      <!-- Totals -->
      <div style="display:flex;justify-content:flex-end;flex-wrap:wrap">
        <div style="width:100%;max-width:290px">
          <div style="display:grid;grid-template-columns:1fr 130px;gap:6px;align-items:center;font-size:13px">
            <span class="c-text2">Subtotal</span>
            <span id="dispSubtotal" style="text-align:right">0.00</span>
            <label class="form-label m-0">Discount</label>
            <input type="number" id="invDiscount" class="form-control" min="0" step="0.01" value="0"
                   style="height:30px;font-size:12px;text-align:right">
            <label class="form-label m-0">Tax %</label>
            <input type="number" id="invTaxPct" class="form-control" min="0" max="100" step="0.01" value="0"
                   style="height:30px;font-size:12px;text-align:right">
            <span class="c-text2">Tax Amount</span>
            <span id="dispTax" style="text-align:right">0.00</span>
            <span style="font-weight:700;font-size:15px">Total</span>
            <span id="dispTotal" style="text-align:right;font-weight:700;font-size:15px;color:var(--accent)">0.00</span>
          </div>
        </div>
      </div>

      <div class="form-group" style="margin-top:12px">
        <label class="form-label">Note</label>
        <textarea id="invNote" class="form-control" rows="2" placeholder="Optional note…"></textarea>
      </div>

    </div><!-- /modal-body -->
    <div class="modal-footer">
      <button class="btn btn-ghost" id="invCancelBtn">Cancel</button>
      <button class="btn btn-primary" id="invSaveBtn">Save Invoice</button>
    </div>
  </div>
</div>


<!-- ════════════════════════════════════════
     VIEW INVOICE MODAL
════════════════════════════════════════════ -->
<div class="modal-backdrop" id="viewModal" style="display:none">
  <div class="modal modal-lg">
    <div class="modal-header">
      <div style="display:flex;align-items:center;gap:8px">
        <span id="vmInvoiceNo" style="font-family:monospace;font-weight:700;font-size:16px"></span>
        <span id="vmStatus" class="badge"></span>
      </div>
      <div style="display:flex;gap:6px;align-items:center">
        <button class="btn btn-icon-xs btn-act-print" id="vmPrintBtn" title="Print Invoice">
          <svg class="icon icon-print icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg>
        </button>
        <button class="modal-close" id="viewModalClose" title="Close">
          <svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg>
        </button>
      </div>
    </div>
    <div class="modal-body">
      <!-- Supplier / dates row -->
      <div style="display:grid;grid-template-columns:1fr 1fr 1fr 1fr;gap:12px;margin-bottom:16px;font-size:13px">
        <div><div class="hint-mb">Supplier</div><strong id="vmSupplier"></strong></div>
        <div><div class="hint-mb">Invoice Date</div><span id="vmDate"></span></div>
        <div><div class="hint-mb">Due Date</div><span id="vmDue"></span></div>
        <div><div class="hint-mb">Supplier Ref</div><span id="vmRef" style="font-family:monospace"></span></div>
      </div>

      <!-- Line items -->
      <div style="font-size:11px;font-weight:600;text-transform:uppercase;color:var(--text-3);margin-bottom:6px;letter-spacing:.05em">Line Items</div>
      <div style="overflow-x:auto;-webkit-overflow-scrolling:touch;margin-bottom:14px">
        <table class="data-table fs-12">
          <thead>
            <tr>
              <th>Description</th>
              <th class="text-right">Qty</th>
              <th>Unit</th>
              <th class="text-right">Unit Price</th>
              <th class="text-right">Line Total</th>
            </tr>
          </thead>
          <tbody id="vmItemsBody"></tbody>
        </table>
      </div>

      <!-- Totals -->
      <div style="display:flex;justify-content:flex-end;margin-bottom:16px">
        <div id="vmTotals" style="width:260px;font-size:13px"></div>
      </div>

      <!-- Payment history -->
      <div style="font-size:11px;font-weight:600;text-transform:uppercase;color:var(--text-3);margin-bottom:6px;letter-spacing:.05em">Payment History</div>
      <div style="overflow-x:auto;-webkit-overflow-scrolling:touch">
        <table class="data-table fs-12">
          <thead>
            <tr>
              <th>Voucher No</th>
              <th>Date</th>
              <th>Method</th>
              <th>Reference</th>
              <th class="text-right">Amount</th>
              <?php if (can('delete')): ?>
              <th style="width:40px"></th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody id="vmPmtBody"></tbody>
        </table>
      </div>

      <!-- Note -->
      <div id="vmNoteBlock" style="display:none;margin-top:12px">
        <div class="hint-mb">Note</div>
        <div id="vmNote" style="color:var(--text-2)"></div>
      </div>
    </div><!-- /modal-body -->

    <div class="modal-footer" id="vmFooter"></div>
  </div>
</div>


<!-- ════════════════════════════════════════
     PAYMENT MODAL
════════════════════════════════════════════ -->
<div class="modal-backdrop" id="payModal" style="display:none">
  <div class="modal modal-sm">
    <div class="modal-header">
      <h3 class="modal-title">Record Payment</h3>
      <button class="modal-close" id="payModalClose" title="Close">
        <svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg>
      </button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="payInvId">
      <div style="background:var(--surface-2);border-radius:8px;padding:12px 16px;margin-bottom:16px;font-size:13px">
        <div style="display:flex;justify-content:space-between;margin-bottom:4px">
          <span class="c-text2">Invoice</span>
          <strong id="payInvNo">—</strong>
        </div>
        <div style="display:flex;justify-content:space-between">
          <span class="c-text2">Balance Due</span>
          <strong id="payBalance" style="color:var(--danger);font-size:15px">0.00</strong>
        </div>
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
          <label class="form-label">Voucher No <span style="color:var(--text-3);font-weight:400;font-size:11px">(auto if blank)</span></label>
          <input type="text" id="payVoucherNo" class="form-control" placeholder="VN-00001">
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


<?php
require_once '../../includes/footer.php';
include_layout_footer_assets();
?>
<script>
const AJAX    = `${window.APP_BASE || ''}/modules/supplier_ledger/ajax_supplier.php`;
const CAN_DEL = <?= can('delete') ? 'true' : 'false' ?>;

/* ── state ── */
let currentPage = 1, currentSearch = '', currentSupplier = 0, currentStatus = '';
let lineItems   = [];
let suppProducts = [];
let viewingInvId = null;
let _invoiceCache = {};

/* ── utils ── */
function r2(n) { return Math.round(n * 100) / 100; }

function statusBadgeHtml(s) {
    const map = {
        draft:    'badge-gray',
        received: 'badge-blue',
        partial:  'badge-yellow',
        paid:     'badge-green',
        void:     'badge-red',
    };
    return `<span class="badge ${map[s] || 'badge-gray'}">${s}</span>`;
}


/* ════════════════════════════════════════
   INVOICE LIST
════════════════════════════════════════ */
async function loadTable(page = 1) {
    currentPage = page;
    showTableLoading('invTbody', 11);
    const r = await apiGet(
        `${AJAX}?action=list&page=${page}` +
        `&search=${encodeURIComponent(currentSearch)}` +
        `&supplier_id=${currentSupplier}` +
        `&status=${currentStatus}`
    );
    const tbody = document.getElementById('invTbody');
    if (!r.success || !r.rows.length) {
        tbody.innerHTML = `<tr><td colspan="11" class="empty-cell2">No purchase invoices found.</td></tr>`;
        document.getElementById('invPagination').innerHTML = '';
        return;
    }

    _invoiceCache = {};
    tbody.innerHTML = r.rows.map(row => {
        _invoiceCache[row.id] = row;
        const due     = parseFloat(row.balance_due) || 0;
        const dueHtml = due > 0
            ? `<span style="color:var(--danger);font-weight:600">${fmt(due)}</span>`
            : due < 0
                ? `<span class="badge badge-green" style="font-size:11px">Overpaid: ${fmt(Math.abs(due))}</span>`
                : `<span class="c-success">0.00</span>`;

        const isViewer  = window.APP_ROLE === 'viewer';
        const canEdit   = !isViewer && !['void', 'paid'].includes(row.status);
        const canRecv   = !isViewer && row.status === 'draft';
        const canPay    = !isViewer && !['void', 'draft'].includes(row.status);
        const canVoid   = window.APP_ROLE === 'admin' && row.status !== 'void';
        const canDelete = window.APP_ROLE === 'admin' && ['draft', 'void'].includes(row.status);

        return `<tr>
          <td>${row.id}</td>
          <td><strong>${esc(row.invoice_no)}</strong></td>
          <td>${row.invoice_date}</td>
          <td>${row.due_date || '—'}</td>
          <td>${esc(row.supplier_name)}</td>
          <td style="font-family:monospace;font-size:12px">${esc(row.ref_no || '—')}</td>
          <td class="text-right-med">${fmt(row.total)}</td>
          <td style="text-align:right;color:var(--success)">${fmt(row.amount_paid)}</td>
          <td class="text-right">${dueHtml}</td>
          <td>${statusBadgeHtml(row.status)}</td>
          <td>
            <div style="display:flex;gap:3px;flex-wrap:wrap;align-items:center">
              <button class="btn btn-icon-xs btn-act-view" onclick="openView(${row.id})" title="View">
                <svg class="icon icon-eye" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-eye"></use></svg>
              </button>
              ${canEdit ? `<button class="btn btn-icon-xs btn-act-edit" onclick="openEdit(${row.id})" title="Edit">
                <svg class="icon icon-edit" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg>
              </button>` : ''}
              ${canRecv ? `<button class="btn btn-xs btn-ghost" onclick="markReceived(${row.id})" title="Mark Received" style="font-size:11px">Receive</button>` : ''}
              ${canPay  ? `<button class="btn btn-icon-xs btn-act-payment" onclick="openPaymentModal(${row.id})" title="Record Payment">
                <svg class="icon icon-credit-card" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-credit-card"></use></svg>
              </button>` : ''}
              <a href="${window.APP_BASE || ''}/modules/supplier_ledger/print_supplier_statement.php?invoice_id=${row.id}" target="_blank"
                 class="btn btn-icon-xs btn-act-print" title="Print">
                <svg class="icon icon-print" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg>
              </a>
              ${canVoid ? `<button class="btn btn-icon-xs btn-act-void" onclick="voidInvoice(${row.id})" title="Void">
                <svg class="icon icon-ban" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-ban"></use></svg>
              </button>` : ''}
              ${canDelete ? `<button class="btn btn-icon-xs btn-danger" onclick="deleteInvoice(${row.id})" title="Delete">
                <svg class="icon icon-trash" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg>
              </button>` : ''}
            </div>
          </td>
        </tr>`;
    }).join('');
    buildPagination('invPagination', r.total, r.per_page, r.page, loadTable);
}

/* ── filters ── */
const srch = document.getElementById('srchInv');
srch.addEventListener('input', debounce(() => { currentSearch = srch.value; loadTable(1); }));
document.getElementById('filterSupplier').addEventListener('change', e => { currentSupplier = e.target.value; loadTable(1); });
document.getElementById('filterStatus').addEventListener('change',  e => { currentStatus   = e.target.value; loadTable(1); });


/* ════════════════════════════════════════
   NEW INVOICE
════════════════════════════════════════ */
async function openNewInvoice() {
    clearInvoiceForm();
    document.getElementById('invModalTitle').textContent  = 'New Purchase Invoice';
    document.getElementById('supplierPickerRow').style.display  = '';
    document.getElementById('supplierDisplayRow').style.display = 'none';
    document.getElementById('invId').value = '';

    // Fetch auto invoice number
    const nr = await apiGet(`${AJAX}?action=next_no`);
    if (nr.success) document.getElementById('invNo').value = nr.no;
    document.getElementById('invDate').value = new Date().toISOString().split('T')[0];

    // Fetch supplier products
    await loadSuppProducts();

    lineItems = [{ product_id: null, description: '', qty: 1, unit: '', unit_price: 0, line_total: 0 }];
    renderLineItems();
    recalcTotals();
    openModal('invModal');
    setTimeout(() => document.getElementById('invSupplierSelect')?.focus(), 50);
}

async function openEdit(id) {
    const r = await apiGet(`${AJAX}?action=view&id=${id}`);
    if (!r.success) { showToast(r.error, 'error'); return; }
    const inv = r.invoice;

    clearInvoiceForm();
    document.getElementById('invModalTitle').textContent         = `Edit Invoice ${inv.invoice_no}`;
    document.getElementById('supplierPickerRow').style.display   = 'none';
    document.getElementById('supplierDisplayRow').style.display  = '';
    document.getElementById('invId').value                       = inv.id;
    document.getElementById('invSupplierId').value               = inv.supplier_id;
    document.getElementById('invSupplierDisplay').value          = inv.supplier_name;
    document.getElementById('invNo').value                       = inv.invoice_no;
    document.getElementById('invDate').value                     = inv.invoice_date;
    document.getElementById('invDueDate').value                  = inv.due_date || '';
    document.getElementById('invRefNo').value                    = inv.ref_no   || '';
    document.getElementById('invDiscount').value                 = inv.discount || 0;
    document.getElementById('invTaxPct').value                   = inv.tax_pct  || 0;
    document.getElementById('invNote').value                     = inv.note     || '';

    await loadSuppProducts();

    lineItems = r.items.map(it => ({
        product_id:  parseInt(it.product_id) || null,
        description: it.description || '',
        qty:         parseFloat(it.qty)        || 0,
        unit:        it.unit        || '',
        unit_price:  parseFloat(it.unit_price) || 0,
        line_total:  parseFloat(it.line_total) || 0,
    }));
    renderLineItems();
    recalcTotals();
    openModal('invModal');
}

async function loadSuppProducts() {
    const pr = await apiGet(`${AJAX}?action=products`);
    suppProducts = pr.success ? pr.rows : [];
}


/* ════════════════════════════════════════
   LINE ITEMS
════════════════════════════════════════ */
function renderLineItems() {
    const tbody = document.getElementById('lineItemsBody');
    if (!lineItems.length) {
        tbody.innerHTML = `<tr><td colspan="7" style="text-align:center;padding:16px;color:var(--text-3);font-size:12px">No items. Click "+ Add Line".</td></tr>`;
        return;
    }
    const opts = suppProducts.map(p =>
        `<option value="${p.id}">${esc(p.value)}</option>`
    ).join('');

    tbody.innerHTML = lineItems.map((it, i) => `
        <tr data-idx="${i}">
          <td>
            <select class="form-control li-product fs-12" style="min-width:130px">
              <option value="">— Select —</option>
              ${opts}
              ${window.APP_ROLE !== 'viewer' ? '<option value="__add_new">+ Add new…</option>' : ''}
            </select>
          </td>
          <td><input type="text"   class="form-control li-desc fs-12"  value="${esc(it.description)}"></td>
          <td><input type="number" class="form-control li-qty fs-12 text-right"  value="${it.qty}"        min="0" step="0.001"></td>
          <td><input type="text"   class="form-control li-unit fs-12"  value="${esc(it.unit || '')}"></td>
          <td><input type="number" class="form-control li-price fs-12 text-right" value="${it.unit_price}" min="0" step="0.0001"></td>
          <td style="text-align:right;font-weight:500;padding-right:8px" class="li-total">${fmt(it.line_total)}</td>
          <td><button type="button" class="btn btn-icon-xs btn-danger li-del" data-idx="${i}" title="Remove">
            <svg class="icon icon-trash icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg>
          </button></td>
        </tr>`).join('');

    // Set selected product
    lineItems.forEach((it, i) => {
        const row = tbody.querySelector(`tr[data-idx="${i}"]`);
        if (!row) return;
        const sel = row.querySelector('.li-product');
        if (it.product_id) sel.value = it.product_id;
    });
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

function clearInvoiceForm() {
    ['invId','invSupplierId','invNo','invDate','invDueDate','invRefNo','invNote','invSupplierDisplay'].forEach(id => {
        const el = document.getElementById(id); if (el) el.value = '';
    });
    const supSel = document.getElementById('invSupplierSelect');
    if (supSel) supSel.selectedIndex = 0;
    document.getElementById('invDiscount').value = 0;
    document.getElementById('invTaxPct').value   = 0;
    lineItems = [];
    renderLineItems();
    recalcTotals();
}

/* ── Line item events ── */
(function wireLineItems() {
    const body = document.getElementById('lineItemsBody');

    body.addEventListener('change', e => {
        if (e.target.classList.contains('li-product')) {
            const tr  = e.target.closest('tr[data-idx]'); if (!tr) return;
            const idx = parseInt(tr.dataset.idx);
            const val = e.target.value;
            if (val === '__add_new') {
                const typed = e.target.dataset.typed || '';
                addSupplierProduct(typed, e.target, idx);
                return;
            }
            lineItems[idx].product_id = val ? parseInt(val) : null;
            if (val) {
                const opt = e.target.options[e.target.selectedIndex];
                const desc = tr.querySelector('.li-desc');
                if (desc && !desc.value) desc.value = opt.text;
                lineItems[idx].description = desc ? desc.value : opt.text;
            }
        }
    });

    body.addEventListener('input', e => {
        const tr = e.target.closest('tr[data-idx]'); if (!tr) return;
        const idx = parseInt(tr.dataset.idx);
        if (idx < 0 || idx >= lineItems.length) return;
        const it = lineItems[idx];
        if (e.target.classList.contains('li-desc'))  it.description = e.target.value;
        if (e.target.classList.contains('li-qty'))   it.qty         = parseFloat(e.target.value) || 0;
        if (e.target.classList.contains('li-unit'))  it.unit        = e.target.value;
        if (e.target.classList.contains('li-price')) it.unit_price  = parseFloat(e.target.value) || 0;
        it.line_total = r2(it.qty * it.unit_price);
        tr.querySelector('.li-total').textContent = fmt(it.line_total);
        recalcTotals();
    });

    body.addEventListener('click', e => {
        if (e.target.closest('.li-del')) {
            const idx = parseInt(e.target.closest('.li-del').dataset.idx);
            if (idx >= 0 && idx < lineItems.length) {
                lineItems.splice(idx, 1);
                renderLineItems(); recalcTotals();
            }
        }
    });

    document.getElementById('addLineBtn').addEventListener('click', () => {
        lineItems.push({ product_id: null, description: '', qty: 1, unit: '', unit_price: 0, line_total: 0 });
        renderLineItems();
        document.getElementById('lineItemsBody').lastElementChild?.querySelector('.li-desc')?.focus();
    });

    document.getElementById('invDiscount').addEventListener('input', recalcTotals);
    document.getElementById('invTaxPct').addEventListener('input',   recalcTotals);
})();

async function addSupplierProduct(typedText, selectEl, lineIdx) {
    const name = prompt('New supplier product name:', typedText);
    if (!name || !name.trim()) { selectEl.value = ''; return; }
    const fd = new FormData();
    fd.append('action', 'add_dropdown');
    fd.append('type',   'supplier_product');
    fd.append('value',  name.trim());
    const r = await csrfFetch(`${window.APP_BASE || ''}/modules/settings/ajax_settings.php`, fd);
    if (!r.success) { showToast(r.error || 'Error adding product', 'error'); selectEl.value = ''; return; }
    suppProducts.push({ id: r.id, value: name.trim() });
    lineItems[lineIdx] = lineItems[lineIdx] || { product_id: null, description: '', qty: 1, unit: '', unit_price: 0, line_total: 0 };
    lineItems[lineIdx].product_id  = r.id;
    lineItems[lineIdx].description = name.trim();
    renderLineItems();
    showToast('Product added!', 'success');
}

/* ── Save invoice ── */
function collectLineItemsFromDOM() {
    const rows = document.getElementById('lineItemsBody').querySelectorAll('tr[data-idx]');
    rows.forEach(tr => {
        const idx = parseInt(tr.dataset.idx);
        if (idx < 0 || idx >= lineItems.length) return;
        const it       = lineItems[idx];
        it.description = tr.querySelector('.li-desc')?.value  ?? it.description;
        it.qty         = parseFloat(tr.querySelector('.li-qty')?.value)   || it.qty;
        it.unit        = tr.querySelector('.li-unit')?.value  ?? it.unit;
        it.unit_price  = parseFloat(tr.querySelector('.li-price')?.value) || it.unit_price;
        it.line_total  = r2(it.qty * it.unit_price);
        const pSel     = tr.querySelector('.li-product');
        if (pSel) it.product_id = pSel.value && pSel.value !== '__add_new' ? parseInt(pSel.value) : null;
    });
}

document.getElementById('invSaveBtn').addEventListener('click', async () => {
    const btn = document.getElementById('invSaveBtn');
    btn.disabled = true; btn.textContent = 'Saving…';
    try {
        const invId = document.getElementById('invId').value;
        const suppId = invId
            ? document.getElementById('invSupplierId').value
            : document.getElementById('invSupplierSelect').value;

        if (!invId && !suppId) { showToast('Please select a supplier', 'error'); return; }
        if (!document.getElementById('invDate').value) { showToast('Invoice date required', 'error'); return; }

        collectLineItemsFromDOM();
        if (!lineItems.length) { showToast('At least one line item required', 'error'); return; }

        const fd = new FormData();
        fd.append('action',       'save');
        fd.append('id',           invId || '0');
        fd.append('supplier_id',  suppId);
        fd.append('invoice_no',   document.getElementById('invNo').value);
        fd.append('invoice_date', document.getElementById('invDate').value);
        fd.append('due_date',     document.getElementById('invDueDate').value);
        fd.append('ref_no',       document.getElementById('invRefNo').value);
        fd.append('discount',     document.getElementById('invDiscount').value);
        fd.append('tax_pct',      document.getElementById('invTaxPct').value);
        fd.append('note',         document.getElementById('invNote').value);
        fd.append('items',        JSON.stringify(lineItems.map(it => ({
            product_id:  it.product_id || null,
            description: it.description,
            qty:         it.qty,
            unit:        it.unit,
            unit_price:  it.unit_price,
            line_total:  it.line_total,
        }))));

        const r = await csrfFetch(AJAX, fd);
        if (!r.success) { showToast(r.error || 'Error saving invoice', 'error'); return; }
        showToast('Invoice saved!', 'success');
        closeModal('invModal');
        loadTable(currentPage);
    } finally {
        btn.disabled = false; btn.textContent = 'Save Invoice';
    }
});

document.getElementById('invModalClose').addEventListener('click', () => closeModal('invModal'));
document.getElementById('invCancelBtn').addEventListener('click',  () => closeModal('invModal'));
document.getElementById('invModal').addEventListener('click', e => { if (e.target.id === 'invModal') closeModal('invModal'); });

<?php if (can('create')): ?>
document.getElementById('btnNewInvoice').addEventListener('click', openNewInvoice);
<?php endif; ?>


/* ════════════════════════════════════════
   MARK RECEIVED
════════════════════════════════════════ */
async function markReceived(id) {
    if (!confirm('Mark this invoice as Received?')) return;
    const fd = new FormData(); fd.append('action', 'mark_received'); fd.append('id', id);
    const r = await csrfFetch(AJAX, fd);
    if (!r.success) { showToast(r.error || 'Error', 'error'); return; }
    showToast('Invoice marked as received!', 'success');
    loadTable(currentPage);
    if (viewingInvId === id) openView(id);
}


/* ════════════════════════════════════════
   VOID / DELETE INVOICE
════════════════════════════════════════ */
async function voidInvoice(id) {
    if (!confirm('Void this invoice? This cannot be undone.')) return;
    const fd = new FormData(); fd.append('action', 'void'); fd.append('id', id);
    const r = await csrfFetch(AJAX, fd);
    if (!r.success) { showToast(r.error || 'Error', 'error'); return; }
    showToast('Invoice voided.', 'success');
    closeModal('viewModal');
    loadTable(currentPage);
}

async function deleteInvoice(id) {
    if (!confirm('Delete this invoice permanently?')) return;
    const fd = new FormData(); fd.append('action', 'delete'); fd.append('id', id);
    const r = await csrfFetch(AJAX, fd);
    if (!r.success) { showToast(r.error || 'Error', 'error'); return; }
    showToast('Invoice deleted.', 'success');
    closeModal('viewModal');
    loadTable(currentPage);
}


/* ════════════════════════════════════════
   VIEW INVOICE MODAL
════════════════════════════════════════ */
async function openView(id) {
    viewingInvId = id;
    const r = await apiGet(`${AJAX}?action=view&id=${id}`);
    if (!r.success) { showToast(r.error, 'error'); return; }
    const inv = r.invoice;

    document.getElementById('vmInvoiceNo').textContent = inv.invoice_no;
    document.getElementById('vmStatus').className = 'badge ' + ({
        draft: 'badge-gray', received: 'badge-blue', partial: 'badge-yellow', paid: 'badge-green', void: 'badge-red'
    }[inv.status] || 'badge-gray');
    document.getElementById('vmStatus').textContent = inv.status;
    document.getElementById('vmSupplier').textContent = inv.supplier_name;
    document.getElementById('vmDate').textContent     = inv.invoice_date;
    document.getElementById('vmDue').textContent      = inv.due_date || '—';
    document.getElementById('vmRef').textContent      = inv.ref_no   || '—';

    // Print button
    document.getElementById('vmPrintBtn').onclick = () =>
        window.open(`${window.APP_BASE || ''}/modules/supplier_ledger/print_supplier_statement.php?invoice_id=${id}`, '_blank');

    // Line items
    const vmItems = document.getElementById('vmItemsBody');
    vmItems.innerHTML = r.items.length
        ? r.items.map(it => `
            <tr>
              <td>${esc(it.description)}</td>
              <td class="text-right">${parseFloat(it.qty).toLocaleString()}</td>
              <td>${esc(it.unit || '')}</td>
              <td class="text-right">${fmt(it.unit_price)}</td>
              <td class="text-right-med">${fmt(it.line_total)}</td>
            </tr>`).join('')
        : `<tr><td colspan="5" style="text-align:center;color:var(--text-3);padding:12px">No line items</td></tr>`;

    // Totals
    const paid   = parseFloat(inv.amount_paid) || 0;
    const due    = parseFloat(inv.balance_due) || 0;
    const dueHtml = due < 0
        ? `<span style="color:var(--success)">Overpayment</span><span style="color:var(--success)">${fmt(Math.abs(due))}</span>`
        : `<span class="c-danger">Balance Payable</span><span class="c-danger">${fmt(due)}</span>`;
    document.getElementById('vmTotals').innerHTML = `
        <div class="row-kv"><span class="c-text2">Subtotal</span><span>${fmt(inv.subtotal)}</span></div>
        ${parseFloat(inv.discount) > 0 ? `<div class="row-kv"><span class="c-text2">Discount</span><span>−${fmt(inv.discount)}</span></div>` : ''}
        ${parseFloat(inv.tax_pct) > 0  ? `<div class="row-kv"><span class="c-text2">Tax (${inv.tax_pct}%)</span><span>${fmt(inv.tax_amount)}</span></div>` : ''}
        <div style="display:flex;justify-content:space-between;padding:6px 0;border-top:2px solid var(--border);margin-top:4px;font-weight:700;font-size:15px">
          <span>Total</span><span class="c-accent">${fmt(inv.total)}</span>
        </div>
        <div class="row-kv"><span class="c-success">Paid</span><span class="c-success">${fmt(paid)}</span></div>
        <div style="display:flex;justify-content:space-between;padding:4px 0;font-weight:700;font-size:14px;border-top:1px dashed var(--border);margin-top:3px">
          ${dueHtml}
        </div>`;

    // Payments
    const vmPmt = document.getElementById('vmPmtBody');
    vmPmt.innerHTML = r.payments.length
        ? r.payments.map(p => `
            <tr>
              <td style="font-family:monospace;font-size:11px;color:var(--accent)">${esc(p.voucher_no || ('VN-' + String(p.id).padStart(5, '0')))}</td>
              <td>${p.payment_date}</td>
              <td>${esc(p.method.replace('_', ' '))}</td>
              <td class="hint">${esc(p.reference || '—')}</td>
              <td style="text-align:right;color:var(--success);font-weight:600">${fmt(p.amount)}</td>
              ${CAN_DEL ? `<td><button class="btn btn-icon-xs btn-danger" onclick="deletePayment(${p.id},${id})" title="Delete Payment">
                <svg class="icon icon-trash" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg>
              </button></td>` : ''}
            </tr>`).join('')
        : `<tr><td colspan="${CAN_DEL ? 6 : 5}" style="text-align:center;color:var(--text-3);padding:10px;font-size:12px">No payments yet.</td></tr>`;

    // Note
    const noteBlock = document.getElementById('vmNoteBlock');
    if (inv.note) {
        document.getElementById('vmNote').textContent = inv.note;
        noteBlock.style.display = '';
    } else {
        noteBlock.style.display = 'none';
    }

    // Footer buttons (role-guarded)
    buildVmFooter(inv);

    openModal('viewModal');
}

function buildVmFooter(inv) {
    let html = `<button class="btn btn-ghost" onclick="window.open('${window.APP_BASE || ''}/modules/supplier_ledger/print_supplier_statement.php?invoice_id=${inv.id}','_blank')">Print</button>`;
    if (window.APP_ROLE !== 'viewer') {
        if (inv.status === 'draft') {
            html += `<button class="btn btn-primary" onclick="markReceived(${inv.id})">Mark Received</button>`;
        }
        if (!['void', 'draft'].includes(inv.status)) {
            html += `<button class="btn btn-primary" onclick="closeModal('viewModal');openPaymentModal(${inv.id})">Add Payment</button>`;
        }
        if (!['void', 'paid'].includes(inv.status)) {
            html += `<button class="btn btn-ghost" onclick="closeModal('viewModal');openEdit(${inv.id})">Edit</button>`;
        }
    }
    if (window.APP_ROLE === 'admin') {
        if (inv.status !== 'void') {
            html += `<button class="btn btn-ghost c-danger" onclick="closeModal('viewModal');voidInvoice(${inv.id})">Void</button>`;
        }
        if (['draft', 'void'].includes(inv.status)) {
            html += `<button class="btn btn-ghost c-danger" onclick="closeModal('viewModal');deleteInvoice(${inv.id})">Delete</button>`;
        }
    }
    document.getElementById('vmFooter').innerHTML = html;
}

document.getElementById('viewModalClose').addEventListener('click', () => closeModal('viewModal'));
document.getElementById('viewModal').addEventListener('click', e => { if (e.target.id === 'viewModal') closeModal('viewModal'); });


/* ════════════════════════════════════════
   PAYMENT MODAL
════════════════════════════════════════ */
async function openPaymentModal(invoiceId) {
    let inv = _invoiceCache[invoiceId];
    if (!inv) {
        // Cache miss (e.g. opened from View modal without loading the list first)
        const r = await apiGet(`${AJAX}?action=view&id=${invoiceId}`);
        if (r.success) {
            inv = r.invoice;
            _invoiceCache[invoiceId] = inv;
        }
    }
    document.getElementById('payInvId').value = invoiceId;
    document.getElementById('payInvNo').textContent  = inv ? inv.invoice_no  : `#${invoiceId}`;
    const bal = inv ? parseFloat(inv.balance_due) : 0;
    document.getElementById('payBalance').textContent = fmt(bal);
    document.getElementById('payAmount').value  = bal > 0 ? bal.toFixed(2) : '';
    document.getElementById('payDate').value    = new Date().toISOString().slice(0, 10);
    document.getElementById('payVoucherNo').value = '';
    document.getElementById('payRef').value     = '';
    document.getElementById('payNote').value    = '';
    if (bal < 0) {
        showToast(`Supplier has an overpayment of ${fmt(Math.abs(bal))}. New payment will increase overpayment.`, 'warning');
    }
    openModal('payModal');
}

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
        fd.append('voucher_no',   document.getElementById('payVoucherNo').value);
        fd.append('reference',    document.getElementById('payRef').value);
        fd.append('note',         document.getElementById('payNote').value);
        const r = await csrfFetch(AJAX, fd);
        if (!r.success) { showToast(r.error || 'Error', 'error'); return; }
        showToast(`Payment recorded! Voucher: ${r.voucher_no}`, 'success');
        closeModal('payModal');
        loadTable(currentPage);
        if (viewingInvId !== null) openView(viewingInvId);
    } finally {
        btn.disabled = false; btn.textContent = 'Save Payment';
    }
});

document.getElementById('payModalClose').addEventListener('click', () => closeModal('payModal'));
document.getElementById('payCancelBtn').addEventListener('click',  () => closeModal('payModal'));
document.getElementById('payModal').addEventListener('click', e => { if (e.target.id === 'payModal') closeModal('payModal'); });


/* ════════════════════════════════════════
   DELETE PAYMENT
════════════════════════════════════════ */
async function deletePayment(pmtId, invId) {
    if (!confirm('Delete this payment? Invoice status will be recalculated.')) return;
    const fd = new FormData(); fd.append('action', 'delete_payment'); fd.append('id', pmtId);
    const r = await csrfFetch(AJAX, fd);
    if (!r.success) { showToast(r.error || 'Error', 'error'); return; }
    showToast('Payment deleted.', 'success');
    loadTable(currentPage);
    if (viewingInvId !== null) openView(viewingInvId);
}


/* ── initial load ── */
loadTable(1);
</script>
