<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';

$companies = db()->query("SELECT id, name FROM companies ORDER BY name")->fetchAll();
$wo_products = db()->query("SELECT id, value FROM dropdown_values WHERE type='product' ORDER BY value")->fetchAll();
$wo_groups   = db()->query("
    SELECT g.id, g.name, p1.value AS product1_name, p2.value AS product2_name
    FROM group_products g
    JOIN dropdown_values p1 ON g.product1_id = p1.id
    JOIN dropdown_values p2 ON g.product2_id = p2.id
    ORDER BY g.name
")->fetchAll();
$wo_units    = db()->query("SELECT DISTINCT value FROM dropdown_values WHERE type='qty_uom' ORDER BY value")->fetchAll(PDO::FETCH_COLUMN);
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('work_order')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Work Orders');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Stock Transactions';
$GLOBALS['breadcrumb_page']  = 'Work Orders';
include_layout_header('Work Orders', 'work_order');
?>

<div class="page-toolbar">
  <nav class="breadcrumb">
    <a href="<?= APP_BASE ?>/">Dashboard</a>
    <span class="bc-sep">/</span><span class="bc-group">Stock Transactions</span>
    <span class="bc-sep">/</span><span aria-current="page">Work Orders</span>
  </nav>
  <div class="page-actions">
    <button class="btn btn-ghost btn-sm" id="btnExportCsv">Export CSV</button>
    <button class="btn btn-primary btn-sm" id="btnNewWO">+ New Work Order</button>
  </div>
</div>

<div class="filter-strip" id="filterStrip">
  <input type="text" class="form-control" id="woSearch" placeholder="WO no / party…" style="flex:1;min-width:140px">
  <select class="form-control" id="filterStatus" style="min-width:130px">
    <option value="">All Status</option>
    <option value="pending">Pending</option>
    <option value="in_progress">In Progress</option>
    <option value="ready">Ready</option>
    <option value="delivered">Delivered</option>
    <option value="cancelled">Cancelled</option>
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
  <button class="btn btn-sm btn-ghost" onclick="_woBulk && _woBulk.clear()">Deselect</button>
</div>

<!-- Table -->
<div class="table-shell">
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th style="width:36px"><input type="checkbox" id="selectAll"></th>
          <th class="sortable" data-col="wo.id"># <span class="sort-icon"></span></th>
          <th class="sortable" data-col="wo.wo_no">WO No <span class="sort-icon"></span></th>
          <th class="sortable" data-col="wo.order_date">Date <span class="sort-icon"></span></th>
          <th class="sortable" data-col="c.name">Party <span class="sort-icon"></span></th>
          <th>Description</th>
          <th class="sortable text-right" data-col="total_qty">Qty <span class="sort-icon"></span></th>
          <th>Status</th>
          <th>Delivery</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="woTbody"></tbody>
    </table>
  </div>
</div>
<div class="pagination" id="woPagination"></div>


<!-- ══════════════════════════════════════
     CREATE / EDIT MODAL
══════════════════════════════════════════ -->
<div id="woModal" class="modal-scroll-wrap drawer-overlay">
  <div style="background:var(--surface);border-radius:12px;max-width:820px;width:100%;margin:0 auto;box-shadow:0 20px 60px rgba(0,0,0,.3)">

    <div style="display:flex;justify-content:space-between;align-items:center;padding:18px 22px;border-bottom:1px solid var(--border)">
      <h3 id="woModalTitle" style="font-size:16px;font-weight:600">New Work Order</h3>
      <button id="woModalClose" class="modal-close" title="Close"><svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg></button>
    </div>

    <div style="padding:20px 22px">
      <input type="hidden" id="woId">

      <!-- Row 1: Party / WO No / Dates / Priority -->
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin-bottom:14px">
        <div class="form-group m-0">
          <label class="form-label">Party *</label>
          <select id="woCompany" class="form-control">
            <option value="">— Select Party —</option>
            <?php foreach($companies as $co): ?>
              <option value="<?= $co['id'] ?>"><?= htmlspecialchars($co['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group m-0">
          <label class="form-label">WO No *</label>
          <div style="display:flex;gap:6px">
            <input type="text" id="woNo" class="form-control" placeholder="WO-00001">
            <button type="button" class="btn btn-ghost" id="btnWoAutoNo" style="font-size:12px;white-space:nowrap">Auto</button>
          </div>
        </div>
        <div class="form-group m-0">
          <label class="form-label">Order Date *</label>
          <input type="date" id="woOrderDate" class="form-control">
        </div>
        <div class="form-group m-0">
          <label class="form-label">Delivery Date</label>
          <input type="date" id="woDeliveryDate" class="form-control">
        </div>
        <div class="form-group m-0">
          <label class="form-label">Priority</label>
          <select id="woPriority" class="form-control">
            <option value="low">Low</option>
            <option value="normal" selected>Normal</option>
            <option value="high">High</option>
            <option value="urgent">Urgent</option>
          </select>
        </div>
      </div>

      <!-- Title -->
      <div class="form-group mb-14">
        <label class="form-label">Job Title / Description *</label>
        <input type="text" id="woTitle" class="form-control" placeholder="e.g. 500 bags — HDPE Natural — Customer ABC">
      </div>

      <!-- Line items -->
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
        <span style="font-size:13px;font-weight:600">Items Ordered</span>
        <button type="button" class="btn btn-xs btn-ghost" id="woAddFromProduct">+ From Product</button>
        <button type="button" class="btn btn-xs btn-ghost" id="woAddLine">+ Blank Line</button>
      </div>
      <div style="overflow-x:auto;border:1px solid var(--border);border-radius:8px;margin-bottom:14px">
        <table style="width:100%;border-collapse:collapse;font-size:12px">
          <thead>
            <tr class="bg-surface2">
              <th style="padding:8px 10px;text-align:left;font-weight:600;color:var(--text-2);min-width:220px">Description / Product</th>
              <th style="padding:8px 10px;text-align:right;width:90px;font-weight:600;color:var(--text-2)">Qty Ordered</th>
              <th style="padding:8px 10px;width:80px;font-weight:600;color:var(--text-2)">Unit</th>
              <th style="padding:8px 10px;min-width:140px;font-weight:600;color:var(--text-2)">Note</th>
              <th style="width:36px"></th>
            </tr>
          </thead>
          <tbody id="woLineBody"></tbody>
        </table>
      </div>

      <!-- Note -->
      <div class="form-group m-0">
        <label class="form-label">Internal Note</label>
        <textarea id="woNote" class="form-control" rows="2" placeholder="Internal remarks…"></textarea>
      </div>
    </div>

    <div style="display:flex;justify-content:flex-end;gap:10px;padding:14px 22px;border-top:1px solid var(--border)">
      <button class="btn btn-ghost" id="woCancelBtn">Cancel</button>
      <button class="btn btn-primary" id="woSaveBtn">Save Work Order</button>
    </div>
  </div>
</div>


<!-- ══════════════════════════════════════
     VIEW MODAL (inline, quick view)
══════════════════════════════════════════ -->
<div id="woViewModal" class="modal-scroll-wrap drawer-overlay">
  <div style="background:var(--surface);border-radius:12px;max-width:800px;width:100%;margin:0 auto;box-shadow:0 20px 60px rgba(0,0,0,.3)">
    <div style="display:flex;justify-content:space-between;align-items:center;padding:18px 22px;border-bottom:1px solid var(--border)">
      <h3 id="woViewTitle" style="font-size:16px;font-weight:600">Work Order</h3>
      <div style="display:flex;gap:6px;align-items:center">
        <button class="btn btn-xs btn-ghost" id="woViewFullBtn">Full View</button>
        <button class="btn btn-xs btn-act-edit" id="woViewEditBtn"><svg class="icon icon-edit icon-13 icon-mr3" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg>Edit</button>
        <button id="woViewClose" class="modal-close" title="Close"><svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg></button>
      </div>
    </div>
    <div id="woViewBody" style="padding:20px 22px;max-height:75vh;overflow-y:auto"></div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;padding:12px 22px;border-top:1px solid var(--border);align-items:center">
      <span class="hint">Set status:</span>
      <?php foreach(['pending'=>'Pending','in_progress'=>'In Progress','ready'=>'Ready','delivered'=>'Delivered','cancelled'=>'Cancelled'] as $sv=>$sl): ?>
        <button class="btn btn-xs btn-ghost wo-set-status" data-status="<?= $sv ?>"><?= $sl ?></button>
      <?php endforeach; ?>
      <div style="flex:1"></div>
      <button class="btn btn-xs btn-danger" id="woViewDelete"><svg class="icon icon-trash icon-13 icon-mr3" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg>Delete</button>
    </div>
  </div>
</div>


<!-- ══════════════════════════════════════
     PRODUCT / GROUP PICKER MODAL (Work Order)
══════════════════════════════════════════ -->
<div id="woProdPickerModal" style="display:none;position:fixed;inset:0;z-index:1100;background:rgba(0,0,0,.5);align-items:center;justify-content:center">
  <div style="background:var(--surface);border-radius:10px;padding:20px;min-width:280px;max-width:400px;width:calc(100vw - 32px);max-height:90vh;overflow-y:auto;box-shadow:0 10px 40px rgba(0,0,0,.3)">
    <h4 style="margin-bottom:12px;font-size:14px">Add Product / Group</h4>
    <div class="form-group">
      <label class="form-label">Product or Group</label>
      <select id="woPpProduct" class="form-control">
        <option value="">— Select —</option>
        <?php if ($wo_products): ?>
          <optgroup label="Single Products">
            <?php foreach ($wo_products as $p): ?>
              <option value="single:<?= htmlspecialchars($p['value']) ?>"><?= htmlspecialchars($p['value']) ?></option>
            <?php endforeach; ?>
          </optgroup>
        <?php endif; ?>
        <?php if ($wo_groups): ?>
          <optgroup label="Group Products">
            <?php foreach ($wo_groups as $g): ?>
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
        <input type="number" id="woPpQty" class="form-control" value="1" min="0.001" step="0.001">
      </div>
      <div class="form-group">
        <label class="form-label">Unit</label>
        <select id="woPpUnit" class="form-control">
          <option value="">—</option>
          <?php foreach ($wo_units as $u): ?>
            <option value="<?= htmlspecialchars($u) ?>"><?= htmlspecialchars($u) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <p id="woPpGroupNote" style="display:none;font-size:11px;color:var(--accent);margin-top:-6px;margin-bottom:8px">
      ℹ️ Group product — added as one combined line.
    </p>
    <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:4px">
      <button class="btn btn-ghost" id="woPpCancel">Cancel</button>
      <button class="btn btn-primary" id="woPpAdd">Add</button>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════
     LINK STOCK OUT MODAL
══════════════════════════════════════════ -->
<div id="woLinkModal" style="display:none;position:fixed;inset:0;z-index:1100;background:rgba(0,0,0,.5);align-items:center;justify-content:center">
  <div style="background:var(--surface);border-radius:10px;padding:20px;max-width:480px;width:calc(100vw - 32px);max-height:90vh;overflow-y:auto;box-shadow:0 10px 40px rgba(0,0,0,.3)">
    <h4 style="margin-bottom:12px;font-size:14px;font-weight:600">Link Delivery (Stock Out)</h4>
    <input type="hidden" id="linkWoId">
    <div class="form-group">
      <label class="form-label">Search by Invoice / ID</label>
      <input type="text" id="linkSoSearch" class="form-control" placeholder="Type to search…">
    </div>
    <div id="linkSoResults" style="border:1px solid var(--border);border-radius:6px;max-height:220px;overflow-y:auto;margin-bottom:14px">
      <div style="padding:14px;text-align:center;color:var(--text-3);font-size:12px">Type to search deliveries for this customer</div>
    </div>
    <div style="display:flex;justify-content:flex-end;gap:8px">
      <button class="btn btn-ghost" id="linkSoCancel">Cancel</button>
    </div>
  </div>
</div>



<?php
require_once '../../includes/footer.php';
include_layout_footer_assets();
?>
<script>
const AJAX = `${window.APP_BASE || ''}/modules/work_order/ajax_work_order.php`;

let woPage = 1, woSearch = '', woCompanyFilter = 0, woStatusFilter = '';
let woLines = [], woEditingId = null;

const fmt3 = n => formatNum(parseFloat(n||0));
// esc() is defined globally in app.js (window.esc)

const STATUS_MAP = {
  pending:     {label:'Pending',     cls:'badge-gray'},
  in_progress: {label:'In Progress', cls:'badge-blue'},
  ready:       {label:'Ready',       cls:'badge-yellow'},
  delivered:   {label:'Delivered',   cls:'badge-green'},
  cancelled:   {label:'Cancelled',   cls:'badge-red'},
};
const PRIORITY_MAP = {
  low:    {label:'Low',    cls:'badge-gray'},
  normal: {label:'Normal', cls:'badge-blue'},
  high:   {label:'High',   cls:'badge-yellow'},
  urgent: {label:'Urgent', cls:'badge-red'},
};
function statusBadge(s)   { const m=STATUS_MAP[s]  ||{label:s,cls:'badge-gray'}; return `<span class="badge ${m.cls}">${m.label}</span>`; }
function priorityBadge(p) { const m=PRIORITY_MAP[p]||{label:p,cls:'badge-gray'}; return `<span class="badge ${m.cls}">${m.label}</span>`; }

function progressBar(ordered, delivered) {
  const pct = ordered > 0 ? Math.min(100, Math.round(delivered / ordered * 100)) : 0;
  const color = pct >= 100 ? 'var(--success)' : pct > 0 ? 'var(--accent)' : 'var(--border)';
  return `<div style="display:flex;align-items:center;gap:6px">
    <div class="progress-bar-wrap"><div class="progress-bar-fill" style="width:${pct}%;background:${color}"></div></div>
    <span class="hint">${pct}%</span>
  </div>`;
}

/* ══ TABLE ══ */
async function loadTable(page=1) {
  woPage = page;
  showTableLoading('woTbody', 9);
  const r = await apiGet(`${AJAX}?action=list&page=${page}&search=${encodeURIComponent(woSearch)}&company_id=${woCompanyFilter}&status=${woStatusFilter}`);
  const tbody = document.getElementById('woTbody');
  if (!r.success || !r.rows.length) {
    tbody.innerHTML = `<tr><td colspan="9" class="empty-cell2">No work orders found.</td></tr>`;
    document.getElementById('woPagination').innerHTML = '';
    return;
  }
  const today = new Date().toISOString().split('T')[0];
  tbody.innerHTML = r.rows.map(wo => {
    const overdue = wo.delivery_date && wo.delivery_date < today && !['delivered','cancelled'].includes(wo.status);
    const dueTxt  = wo.delivery_date
      ? `<span style="${overdue?'color:var(--danger);font-weight:600':''}">${wo.delivery_date}</span>`
      : '—';
    return `<tr>
      <td><strong>${esc(wo.wo_no)}</strong></td>
      <td>${esc(wo.company)}</td>
      <td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(wo.title)}</td>
      <td>${wo.order_date}</td>
      <td>${dueTxt}</td>
      <td>${priorityBadge(wo.priority)}</td>
      <td>${progressBar(wo.total_ordered, wo.total_delivered)}</td>
      <td>${statusBadge(wo.status)}</td>
      <td>
        <div style="display:flex;gap:3px;flex-wrap:wrap;align-items:center">
          <button class="btn btn-icon-xs btn-act-view" onclick="openView(${wo.id})" title="View"><svg class="icon icon-eye" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-eye"></use></svg></button>
          <button class="btn btn-icon-xs btn-act-edit" onclick="openEdit(${wo.id})" title="Edit"><svg class="icon icon-edit" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg></button>
          <a href="view.php?id=${wo.id}" class="btn btn-icon-xs btn-act-fullview" title="Full View"><svg class="icon icon-external-link" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-external-link"></use></svg></a>
        </div>
      </td>
    </tr>`;
  }).join('');
  buildPagination('woPagination', r.total, r.per_page, r.page, loadTable);
}

/* ══ TABS ══ */
// DOM already ready — app.js loaded before this script
document.querySelectorAll('.wo-tab').forEach(btn => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.wo-tab').forEach(b => b.classList.remove('wo-tab-active'));
    btn.classList.add('wo-tab-active');
    woStatusFilter = btn.dataset.status;
    loadTable(1);
  });
});
document.getElementById('woSearch').addEventListener('input', debounce(() => { woSearch = document.getElementById('woSearch').value; loadTable(1); }));
document.getElementById('woFilterCompany').addEventListener('change', e => { woCompanyFilter = e.target.value; loadTable(1); });

/* ══ LINE ITEMS ══ */
function renderLines() {
  const tbody = document.getElementById('woLineBody');
  if (!woLines.length) {
    tbody.innerHTML = `<tr><td colspan="5" style="text-align:center;padding:16px;color:var(--text-3)">No items yet — click "+ Add Item"</td></tr>`;
    return;
  }
  tbody.innerHTML = woLines.map((it, i) => `
    <tr data-idx="${i}" class="divider-top">
      <td style="padding:6px 8px"><input class="form-control wl-desc fs-12" value="${esc(it.description)}"></td>
      <td style="padding:6px 8px"><input type="number" class="form-control wl-qty fs-12 text-right" value="${formatNum(parseFloat(it.qty_ordered||0))}" min="0" step="0.001"></td>
      <td style="padding:6px 8px"><input type="text" class="form-control wl-unit fs-12" value="${esc(it.unit||'')}"></td>
      <td style="padding:6px 8px"><input type="text" class="form-control wl-note fs-12" value="${esc(it.note||'')}" placeholder="optional…"></td>
      <td style="padding:4px"><button class="btn btn-icon-xs btn-danger btn-row-del wl-del" data-idx="${i}" title="Remove"><svg class="icon icon-trash icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button></td>
    </tr>`).join('');
}

// Wire line items directly
(function initWoLineItems() {
  document.getElementById('woLineBody').addEventListener('input', e => {
    const tr = e.target.closest('tr[data-idx]'); if (!tr) return;
    const i = parseInt(tr.dataset.idx);
    if (e.target.classList.contains('wl-desc')) woLines[i].description = e.target.value;
    if (e.target.classList.contains('wl-qty'))  woLines[i].qty_ordered = parseFloat(e.target.value)||0;
    if (e.target.classList.contains('wl-unit')) woLines[i].unit = e.target.value;
    if (e.target.classList.contains('wl-note')) woLines[i].note = e.target.value;
  });
  document.getElementById('woLineBody').addEventListener('click', e => {
    if (e.target.classList.contains('wl-del')) {
      woLines.splice(parseInt(e.target.dataset.idx), 1);
      renderLines();
    }
  });
  document.getElementById('woAddLine').addEventListener('click', () => {
    woLines.push({description:'', qty_ordered:1, unit:'', note:''});
    renderLines();
    document.getElementById('woLineBody').querySelector('tr:last-child .wl-desc')?.focus();
  });

  document.getElementById('woAddFromProduct').addEventListener('click', () => {
    document.getElementById('woPpProduct').value = '';
    document.getElementById('woPpQty').value = 1;
    document.getElementById('woPpUnit').value = '';
    document.getElementById('woPpGroupNote').style.display = 'none';
    document.getElementById('woProdPickerModal').style.display = 'flex';
  });
  document.getElementById('woPpProduct').addEventListener('change', function() {
    const isGroup = this.value.startsWith('group:');
    document.getElementById('woPpGroupNote').style.display = isGroup ? 'block' : 'none';
  });
  document.getElementById('woPpCancel').addEventListener('click', () => {
    document.getElementById('woProdPickerModal').style.display = 'none';
  });
  document.getElementById('woPpAdd').addEventListener('click', () => {
    const val  = document.getElementById('woPpProduct').value;
    const qty  = parseFloat(document.getElementById('woPpQty').value) || 1;
    const unit = document.getElementById('woPpUnit').value;
    if (!val) { showToast('Select a product or group', 'error'); return; }
    if (val.startsWith('group:')) {
      const parts     = val.split(':');
      const groupName = parts.slice(2).join(':');
      woLines.push({description: groupName, qty_ordered: qty, unit, note: ''});
    } else {
      const name = val.substring(7);
      woLines.push({description: name, qty_ordered: qty, unit, note: ''});
    }
    renderLines();
    document.getElementById('woProdPickerModal').style.display = 'none';
  });
  document.getElementById('woProdPickerModal').addEventListener('click', e => {
    if (e.target.id === 'woProdPickerModal') document.getElementById('woProdPickerModal').style.display = 'none';
  });
})();

/* ══ OPEN NEW ══ */
async function openNew() {
  woEditingId = null; woLines = [];
  renderLines();
  document.getElementById('woId').value            = '';
  document.getElementById('woCompany').value        = '';
  document.getElementById('woOrderDate').value      = new Date().toISOString().split('T')[0];
  document.getElementById('woDeliveryDate').value   = '';
  document.getElementById('woTitle').value          = '';
  document.getElementById('woPriority').value       = 'normal';
  document.getElementById('woNote').value           = '';
  const r = await apiGet(`${AJAX}?action=next_no`);
  document.getElementById('woNo').value = r.no || '';
  document.getElementById('woModalTitle').textContent = 'New Work Order';
  document.getElementById('woModal').style.display = 'flex';
}

/* ══ OPEN EDIT ══ */
async function openEdit(id) {
  const r = await apiGet(`${AJAX}?action=view&id=${id}`);
  if (!r.success) { showToast(r.error,'error'); return; }
  const wo = r.wo;
  woEditingId = id;
  document.getElementById('woId').value            = id;
  document.getElementById('woCompany').value        = wo.company_id;
  document.getElementById('woNo').value             = wo.wo_no;
  document.getElementById('woOrderDate').value      = wo.order_date;
  document.getElementById('woDeliveryDate').value   = wo.delivery_date || '';
  document.getElementById('woTitle').value          = wo.title;
  document.getElementById('woPriority').value       = wo.priority;
  document.getElementById('woNote').value           = wo.note || '';
  woLines = r.items.map(it => ({description:it.description, qty_ordered:parseFloat(it.qty_ordered), unit:it.unit||'', note:it.note||''}));
  renderLines();
  document.getElementById('woModalTitle').textContent = `Edit ${wo.wo_no}`;
  document.getElementById('woModal').style.display = 'flex';
}

/* ══ SAVE ══ */
// Wire save button directly
document.getElementById('woSaveBtn').addEventListener('click', async () => {
    const company = document.getElementById('woCompany').value;
    const title   = document.getElementById('woTitle').value.trim();
    const date    = document.getElementById('woOrderDate').value;
    if (!company) { showToast('Select a party','error'); return; }
    if (!title)   { showToast('Title is required','error'); return; }
    if (!date)    { showToast('Order date is required','error'); return; }

    const fd = new FormData();
    fd.append('action',       'save');
    fd.append('id',           document.getElementById('woId').value||'0');
    fd.append('company_id',   company);
    fd.append('wo_no',        document.getElementById('woNo').value);
    fd.append('title',        title);
    fd.append('order_date',   date);
    fd.append('delivery_date',document.getElementById('woDeliveryDate').value);
    fd.append('priority',     document.getElementById('woPriority').value);
    fd.append('note',         document.getElementById('woNote').value);
    fd.append('items',        JSON.stringify(woLines));

    const r = await csrfFetch(AJAX, fd);
    if (!r.success) { showToast(r.error||'Error','error'); return; }
    showToast('Work order saved!','success');
    document.getElementById('woModal').style.display = 'none';
    loadTable(woPage);
  });

document.getElementById('btnWoAutoNo').addEventListener('click', async () => {
    const r = await apiGet(`${AJAX}?action=next_no`);
    document.getElementById('woNo').value = r.no || '';
  });

/* ══ VIEW MODAL ══ */
async function openView(id) {
  const r = await apiGet(`${AJAX}?action=view&id=${id}`);
  if (!r.success) { showToast(r.error,'error'); return; }
  const wo = r.wo;

  document.getElementById('woViewTitle').textContent = `${wo.wo_no} — ${wo.company}`;
  document.getElementById('woViewFullBtn').onclick   = () => { window.location.href = `view.php?id=${id}`; };
  document.getElementById('woViewEditBtn').onclick   = () => { document.getElementById('woViewModal').style.display='none'; openEdit(id); };
  document.getElementById('woViewDelete').onclick    = () => deleteWO(id);

  document.querySelectorAll('.wo-set-status').forEach(btn => {
    btn.onclick = async () => {
      const fd=new FormData(); fd.append('action','set_status'); fd.append('id',id); fd.append('status',btn.dataset.status);
      const res=await csrfFetch(AJAX, fd);
      if (res.success) { showToast('Status updated','success'); openView(id); loadTable(woPage); }
      else showToast(res.error,'error');
    };
  });

  const itemRows = r.items.map((it,i) => {
    const pct   = parseFloat(it.qty_ordered)>0 ? Math.min(100,Math.round(parseFloat(it.qty_delivered)/parseFloat(it.qty_ordered)*100)) : 0;
    const color = pct>=100?'var(--success)':pct>0?'var(--accent)':'var(--border)';
    return `<tr class="divider-top">
      <td style="padding:8px 10px">${i+1}</td>
      <td style="padding:8px 10px">${esc(it.description)}</td>
      <td style="padding:8px 10px;text-align:right">${fmt3(it.qty_ordered)}</td>
      <td style="padding:8px 10px;text-align:right;color:var(--success);font-weight:500">${fmt3(it.qty_delivered)}</td>
      <td style="padding:8px 10px">${esc(it.unit||'')}</td>
      <td style="padding:8px 10px">
        <div style="display:flex;align-items:center;gap:6px">
          <div class="progress-bar-wrap"><div class="progress-bar-fill" style="width:${pct}%;background:${color}"></div></div>
          <span class="hint">${pct}%</span>
        </div>
      </td>
    </tr>`;
  }).join('');

  const deliveryRows = r.deliveries.length
    ? r.deliveries.map(d => `<tr class="divider-top">
        <td style="padding:7px 10px">${esc(d.invoice||'#'+d.stock_out_id)}</td>
        <td style="padding:7px 10px">${d.date}</td>
        <td style="padding:7px 10px">${d.item_count} item(s)</td>
        <td style="padding:7px 10px">
          <button class="btn btn-icon-xs btn-act-void" onclick="unlinkSO(${id},${d.stock_out_id})" title="Unlink Stock Out"><svg class="icon icon-unlink" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-unlink"></use></svg></button>
        </td>
      </tr>`).join('')
    : `<tr><td colspan="4" style="padding:12px;text-align:center;color:var(--text-3)">No linked deliveries</td></tr>`;

  document.getElementById('woViewBody').innerHTML = `
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:16px;font-size:12px">
      <div><span class="c-text3">Status</span><br>${statusBadge(wo.status)}</div>
      <div><span class="c-text3">Priority</span><br>${priorityBadge(wo.priority)}</div>
      <div><span class="c-text3">Order Date</span><br><strong>${wo.order_date}</strong></div>
      <div><span class="c-text3">Delivery Date</span><br><strong>${wo.delivery_date||'—'}</strong></div>
      <div style="grid-column:span 2"><span class="c-text3">Customer</span><br><strong>${esc(wo.company)}</strong></div>
    </div>
    ${wo.note ? `<div style="background:var(--surface-2);border-radius:6px;padding:10px 14px;font-size:12px;color:var(--text-2);margin-bottom:14px"><strong>Note:</strong> ${esc(wo.note)}</div>` : ''}

    <div style="font-size:13px;font-weight:600;margin-bottom:6px">Items &amp; Progress</div>
    <div style="overflow-x:auto;-webkit-overflow-scrolling:touch;margin-bottom:16px">
    <table style="width:100%;min-width:480px;border-collapse:collapse;font-size:12px">
      <thead><tr class="bg-surface2">
        <th style="padding:7px 10px;text-align:left">#</th>
        <th style="padding:7px 10px;text-align:left">Description</th>
        <th style="padding:7px 10px;text-align:right">Ordered</th>
        <th style="padding:7px 10px;text-align:right">Delivered</th>
        <th style="padding:7px 10px">Unit</th>
        <th style="padding:7px 10px">Progress</th>
      </tr></thead>
      <tbody>${itemRows}</tbody>
    </table>
    </div>

    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
      <span style="font-size:13px;font-weight:600">Linked Deliveries</span>
      <button class="btn btn-xs btn-ghost" onclick="openLinkModal(${id},${wo.company_id})" title="Link Stock Out"><svg class="icon icon-link icon-13 icon-mr4" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-link"></use></svg>Link Stock Out</button>
    </div>
    <div class="overflow-x-auto">
    <table style="width:100%;min-width:400px;border-collapse:collapse;font-size:12px">
      <thead><tr class="bg-surface2">
        <th style="padding:7px 10px;text-align:left">Invoice / Ref</th>
        <th style="padding:7px 10px;text-align:left">Date</th>
        <th style="padding:7px 10px;text-align:left">Items</th>
        <th style="padding:7px 10px"></th>
      </tr></thead>
      <tbody id="woViewDeliveries">${deliveryRows}</tbody>
    </table>
    </div>`;

  document.getElementById('woViewModal').style.display = 'flex';
}

/* ══ LINK / UNLINK STOCK OUT ══ */
function openLinkModal(woId, companyId) {
  document.getElementById('linkWoId').value = woId;
  document.getElementById('linkSoSearch').value = '';
  document.getElementById('linkSoResults').innerHTML = '<div style="padding:14px;text-align:center;color:var(--text-3);font-size:12px">Type to search…</div>';
  document.getElementById('woLinkModal').style.display = 'flex';
  // Store companyId on the modal for the search
  document.getElementById('woLinkModal').dataset.companyId = companyId;
  document.getElementById('linkSoSearch').focus();
}

async function searchSO(q) {
  const companyId = document.getElementById('woLinkModal').dataset.companyId;
  const r = await apiGet(`${AJAX}?action=search_so&company_id=${companyId}&q=${encodeURIComponent(q)}`);
  const box = document.getElementById('linkSoResults');
  if (!r.success || !r.rows.length) {
    box.innerHTML = '<div style="padding:14px;text-align:center;color:var(--text-3);font-size:12px">No deliveries found for this customer</div>';
    return;
  }
  box.innerHTML = r.rows.map(so => `
    <div style="padding:10px 14px;border-bottom:1px solid var(--border);cursor:pointer;display:flex;justify-content:space-between;align-items:center;font-size:12px"
         onclick="linkSO(${so.id})">
      <div>
        <strong>${esc(so.invoice||'#'+so.id)}</strong>
        <span style="color:var(--text-3);margin-left:8px">${so.date}</span>
      </div>
      <div style="display:flex;align-items:center;gap:8px">
        <span class="c-text3">${so.items} item(s)</span>
        <span class="btn btn-xs btn-ghost" style="pointer-events:none">Link</span>
      </div>
    </div>`).join('');
}

async function linkSO(soId) {
  const woId = document.getElementById('linkWoId').value;
  const fd = new FormData();
  fd.append('action','link_so'); fd.append('wo_id',woId); fd.append('stock_out_id',soId);
  const r = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error,'error'); return; }
  showToast('Delivery linked!','success');
  document.getElementById('woLinkModal').style.display = 'none';
  openView(parseInt(woId));
  loadTable(woPage);
}

async function unlinkSO(woId, soId) {
  if (!confirm('Unlink this delivery from the work order?')) return;
  const fd = new FormData();
  fd.append('action','unlink_so'); fd.append('wo_id',woId); fd.append('stock_out_id',soId);
  const r = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error,'error'); return; }
  showToast('Unlinked','success');
  openView(woId);
  loadTable(woPage);
}

async function deleteWO(id) {
  if (!confirm('Delete this work order? This cannot be undone.')) return;
  const fd = new FormData(); fd.append('action','delete'); fd.append('id',id);
  const r = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error,'error'); return; }
  showToast('Deleted','success');
  document.getElementById('woViewModal').style.display = 'none';
  loadTable(woPage);
}

/* ══ MODAL WIRING ══ */
// Wire modals and initial load directly
document.getElementById('btnNewWO').addEventListener('click', openNew);
document.getElementById('woModalClose').addEventListener('click', () => { document.getElementById('woModal').style.display='none'; });
document.getElementById('woCancelBtn').addEventListener('click',  () => { document.getElementById('woModal').style.display='none'; });
document.getElementById('woViewClose').addEventListener('click',  () => { document.getElementById('woViewModal').style.display='none'; });
document.getElementById('linkSoCancel').addEventListener('click', () => { document.getElementById('woLinkModal').style.display='none'; });

document.getElementById('linkSoSearch').addEventListener('input', debounce(e => searchSO(e.target.value), 300));

document.getElementById('woLinkModal').addEventListener('click', e => {
  if (e.target.id === 'woLinkModal') document.getElementById('woLinkModal').style.display = 'none';
});

['woModal','woViewModal'].forEach(mid => {
  document.getElementById(mid).addEventListener('click', e => {
    if (e.target.id === mid) document.getElementById(mid).style.display = 'none';
  });
});

loadTable(1);
</script>
<?php include_layout_footer_close(); ?>
