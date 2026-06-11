<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';

$companies = db()->query("SELECT id, name FROM companies ORDER BY name")->fetchAll();
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('supplier_ledger')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Supplier Ledger');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Purchases';
$GLOBALS['breadcrumb_page']  = 'Supplier Ledger';
include_layout_header('Supplier Ledger', 'supplier_ledger');
?>

<div class="page-header">
  <div>
    <h2 class="page-title">Supplier Ledger</h2>
    <p class="page-subtitle">Purchase invoice &amp; payment history — per supplier</p>
  </div>
  <a href="index.php" class="btn btn-ghost inline-icon"><svg class="icon icon-arrow-left icon-14" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-arrow-left"></use></svg> Invoices</a>
</div>

<!-- Filter bar -->
<div class="card mb-14">
  <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end">
    <div class="form-group" style="margin:0;min-width:220px;flex:1">
      <label class="form-label">Supplier *</label>
      <select id="stmtSupplier" class="form-control">
        <option value="">— Select Supplier —</option>
        <?php foreach ($companies as $co): ?>
          <option value="<?= $co['id'] ?>"><?= htmlspecialchars($co['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group m-0">
      <label class="form-label">From</label>
      <input type="date" id="stmtFrom" class="form-control">
    </div>
    <div class="form-group m-0">
      <label class="form-label">To</label>
      <input type="date" id="stmtTo" class="form-control">
    </div>
    <button class="btn btn-primary" id="btnLoadStmt">Load Ledger</button>
    <button class="btn btn-act-print no-print" id="btnPrintLayout" style="display:none;align-items:center;gap:5px" onclick="openPrintLayout()" title="Print Statement"><svg class="icon icon-print icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg> Print</button>
  </div>
</div>

<!-- Summary cards -->
<div id="stmtOutput" style="display:none">
  <div style="display:grid;grid-template-columns:1fr auto;gap:16px;align-items:start;margin-bottom:16px">
    <div class="card" style="padding:14px 18px">
      <div style="font-size:11px;color:var(--text-3);text-transform:uppercase;letter-spacing:.06em;margin-bottom:4px">Supplier</div>
      <div id="stmtSupplierName" style="font-size:20px;font-weight:700"></div>
      <div id="stmtSupplierAddr" style="font-size:12px;color:var(--text-2);margin-top:3px"></div>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px">
      <div class="stat-card">
        <div class="stat-label">Total Invoiced</div>
        <div class="stat-value" id="stmtTotalInv">0.00</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Total Paid</div>
        <div class="stat-value c-success" id="stmtTotalPaid">0.00</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">Balance Payable</div>
        <div class="stat-value c-danger" id="stmtOutstanding">0.00</div>
      </div>
    </div>
  </div>

  <!-- Ledger table -->
  <div class="table-shell">
    <div class="table-wrap">
      <table class="data-table" id="ledgerTable">
        <thead>
          <tr>
            <th style="width:36px">#</th>
            <th style="width:92px">Date</th>
            <th style="width:76px">Type</th>
            <th style="width:108px">Purchase Invoice No</th>
            <th style="width:108px">Supplier Ref No</th>
            <th>Description</th>
            <th style="width:80px;text-align:right">Qty</th>
            <th style="width:100px;text-align:right">Rate</th>
            <th style="width:110px;text-align:right">Amount</th>
            <th style="width:110px;text-align:right">Debit</th>
            <th style="width:110px;text-align:right">Credit</th>
            <th style="width:120px;text-align:right">Balance</th>
          </tr>
        </thead>
        <tbody id="ledgerBody"></tbody>
        <tfoot id="ledgerFoot"></tfoot>
      </table>
    </div>
  </div>
</div>



<?php
require_once '../../includes/footer.php';
include_layout_footer_assets();
?>
<script>
const AJAX = `${window.APP_BASE || ''}/modules/supplier_ledger/ajax_supplier.php`;
function fmtQty(v) { return formatNum(v); }

async function loadStatement() {
  const supplierId = document.getElementById('stmtSupplier').value;
  const from       = document.getElementById('stmtFrom').value;
  const to         = document.getElementById('stmtTo').value;
  if (!supplierId) { showToast('Please select a supplier', 'error'); return; }

  const btn = document.getElementById('btnLoadStmt');
  btn.disabled = true; btn.textContent = 'Loading…';

  try {
    const r = await apiGet(`${AJAX}?action=statement&supplier_id=${supplierId}&from=${from}&to=${to}`);
    if (!r.success) { showToast(r.error, 'error'); return; }

    document.getElementById('stmtSupplierName').textContent  = r.company.name;
    document.getElementById('stmtSupplierAddr').textContent  = r.company.address || '';
    document.getElementById('stmtTotalInv').textContent      = fmt(r.total_invoiced);
    document.getElementById('stmtTotalPaid').textContent     = fmt(r.total_paid);
    const out = parseFloat(r.outstanding);
    document.getElementById('stmtOutstanding').textContent   = fmt(Math.abs(out));
    document.getElementById('stmtOutstanding').style.color   = out > 0 ? 'var(--danger)' : (out < 0 ? 'var(--success)' : '');

    const tbody = document.getElementById('ledgerBody');
    const COLS  = 12;

    if (!r.ledger.length) {
      tbody.innerHTML = `<tr><td colspan="${COLS}" style="text-align:center;padding:28px;color:var(--text-3)">No transactions in this range</td></tr>`;
      document.getElementById('ledgerFoot').innerHTML = '';
      const staleBox = document.getElementById('grandTotalBox');
      if (staleBox) staleBox.remove();
    } else {
      let rows = '';
      let sn   = 0;

      r.ledger.forEach(entry => {
        const isInv    = entry.type === 'Invoice';
        const balColor = entry.balance > 0.009
          ? 'var(--danger)'
          : entry.balance < -0.009
          ? 'var(--success)'
          : 'var(--text-3)';

        if (isInv && entry.items && entry.items.length) {
          // ── One row per item ──
          entry.items.forEach((it, idx) => {
            sn++;
            const isFirst = idx === 0;
            const isLast  = idx === entry.items.length - 1;
            const qty     = parseFloat(it.qty  || 0);
            const rate    = parseFloat(it.unit_price || 0);
            const amount  = qty * rate;
            const unit    = it.unit ? ` ${esc(it.unit)}` : '';

            rows += `<tr class="inv-item-row${isLast ? ' last-item' : ''}">
              <td style="color:var(--text-3);font-size:11px">${sn}</td>
              <td style="white-space:nowrap;font-size:12px">${isFirst ? esc(entry.date) : ''}</td>
              <td>${isFirst ? `<span class="badge badge-blue">Invoice</span>` : ''}</td>
              <td style="font-family:monospace;font-size:11px">${isFirst ? esc(entry.ref) : ''}</td>
              <td style="font-family:monospace;font-size:11px;color:var(--text-2)">${isFirst ? esc(entry.di_ref||'—') : ''}</td>
              <td>${esc(it.description)}</td>
              <td style="text-align:right;font-size:12px">${fmtQty(qty)}${unit}</td>
              <td style="text-align:right;font-family:monospace;font-size:12px">${fmt(rate)}</td>
              <td style="text-align:right;font-family:monospace;font-size:12px">${fmt(amount)}</td>
              <td style="text-align:right;font-family:monospace;color:var(--danger)">${isLast ? fmt(entry.debit) : ''}</td>
              <td style="text-align:right;font-family:monospace;color:var(--success)">—</td>
              <td style="text-align:right;font-family:monospace;font-weight:600;color:${balColor}">${isLast ? fmt(entry.balance) : ''}</td>
            </tr>`;
          });

        } else if (isInv) {
          // Invoice with no items
          sn++;
          rows += `<tr class="inv-item-row last-item">
            <td style="color:var(--text-3);font-size:11px">${sn}</td>
            <td style="white-space:nowrap;font-size:12px">${esc(entry.date)}</td>
            <td><span class="badge badge-blue">Invoice</span></td>
            <td style="font-family:monospace;font-size:11px">${esc(entry.ref)}</td>
            <td style="font-family:monospace;font-size:11px;color:var(--text-2)">${esc(entry.di_ref||'—')}</td>
            <td style="color:var(--text-3);font-style:italic">—</td>
            <td></td><td></td><td></td>
            <td style="text-align:right;font-family:monospace;color:var(--danger)">${fmt(entry.debit)}</td>
            <td style="text-align:right;font-family:monospace;color:var(--success)">—</td>
            <td style="text-align:right;font-family:monospace;font-weight:600;color:${balColor}">${fmt(entry.balance)}</td>
          </tr>`;

        } else {
          // ── Payment row ──
          sn++;
          rows += `<tr class="pmt-row">
            <td style="color:var(--text-3);font-size:11px">${sn}</td>
            <td style="white-space:nowrap;font-size:12px">${esc(entry.date)}</td>
            <td><span class="badge badge-green">Payment</span></td>
            <td style="font-family:monospace;font-size:11px">${esc(entry.ref)}</td>
            <td>—</td>
            <td style="color:var(--text-2);font-size:12px;font-style:italic">${esc(entry.note||'Payment made')}</td>
            <td></td><td></td><td></td>
            <td style="text-align:right;font-family:monospace;color:var(--danger)">—</td>
            <td style="text-align:right;font-family:monospace;color:var(--success)">${fmt(entry.credit)}</td>
            <td style="text-align:right;font-family:monospace;font-weight:600;color:${balColor}">${fmt(entry.balance)}</td>
          </tr>`;
        }
      });

      tbody.innerHTML = rows;

      const totDr = r.ledger.reduce((s, e) => s + e.debit,  0);
      const totCr = r.ledger.reduce((s, e) => s + e.credit, 0);
      document.getElementById('ledgerFoot').innerHTML = `
        <tr style="font-weight:700;background:var(--surface-2)">
          <td colspan="9" style="text-align:right;font-size:11px;padding:10px;color:var(--text-2);text-transform:uppercase;letter-spacing:.05em">Grand Total</td>
          <td style="text-align:right;font-family:monospace;font-size:14px;color:var(--danger)">${fmt(totDr)}</td>
          <td style="text-align:right;font-family:monospace;font-size:14px;color:var(--success)">${fmt(totCr)}</td>
          <td style="text-align:right;font-family:monospace;font-size:14px;color:${out>0?'var(--danger)':out<0?'var(--success)':'inherit'}">${fmt(Math.abs(out))}</td>
        </tr>`;

      // Grand total box
      const existing = document.getElementById('grandTotalBox');
      if (existing) existing.remove();
      const box = document.createElement('div');
      box.id = 'grandTotalBox';
      box.className = 'grand-total-box';
      const lbl = out > 0 ? 'Balance Payable' : out < 0 ? 'Overpayment' : 'Fully Settled';
      box.innerHTML = `<div class="gt-inner">
        <div class="gt-row"><span class="gt-lbl">Total Invoiced</span><span class="gt-val">${fmt(totDr)}</span></div>
        <div class="gt-row is-paid"><span class="gt-lbl">Total Paid</span><span class="gt-val">${fmt(totCr)}</span></div>
        <div class="gt-row ${out>0?'is-due':out<0?'is-adv':'is-nil'}">
          <span class="gt-lbl">${lbl}</span>
          <span class="gt-val">${fmt(Math.abs(out))}</span>
        </div>
      </div>`;
      document.getElementById('stmtOutput').appendChild(box);
    }

    document.getElementById('stmtOutput').style.display     = '';
    document.getElementById('btnPrintLayout').style.display  = '';
  } finally {
    btn.disabled = false; btn.textContent = 'Load Ledger';
  }
}

document.getElementById('btnLoadStmt').addEventListener('click', loadStatement);

function openPrintLayout() {
  const supId = document.getElementById('stmtSupplier').value;
  const from  = document.getElementById('stmtFrom').value || '';
  const to    = document.getElementById('stmtTo').value   || '';
  window.open(
    `${window.APP_BASE||''}/modules/supplier_ledger/print_supplier_statement.php`
    + `?supplier_id=${encodeURIComponent(supId)}&from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`,
    '_blank'
  );
}
</script>
<?php include_layout_footer_close(); ?>
