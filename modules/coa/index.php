<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';

// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('coa')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('COA');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Finance';
$GLOBALS['breadcrumb_page']  = 'COA';
include_layout_header('Certificate of Analysis', 'coa');
?>

<div class="page-header">
  <div>
    <h2 class="page-title">Certificate of Analysis</h2>
    <p class="page-subtitle">Manage quality analysis certificates for product deliveries</p>
  </div>
  <button class="btn btn-primary" id="btnNew">+ New COA</button>
</div>

<!-- Filters -->
<div class="card mb-14">
  <div class="filter-bar">
    <div class="form-group filter-search m-0">
      <label class="form-label">Search</label>
      <input type="text" id="srchCoa" class="form-control" placeholder="Product name, challan no…">
    </div>
    <div class="form-group filter-select m-0">
      <label class="form-label">Status</label>
      <select id="filterStatus" class="form-control">
        <option value="">All</option>
        <option value="draft">Draft</option>
        <option value="issued">Issued</option>
        <option value="approved">Approved</option>
      </select>
    </div>
  </div>
</div>

<!-- Table -->
<div class="table-shell">
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>#</th>
          <th>Product Name</th>
          <th>Challan No</th>
          <th>Challan Date</th>
          <th class="text-right">Delivery Qty</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="coaTbody"></tbody>
    </table>
  </div>
</div>
<div class="pagination" id="coaPagination"></div>


<!-- ═══════════════════════════════════════════════════
     CREATE / EDIT MODAL
════════════════════════════════════════════════════ -->
<div id="coaModal" class="modal-scroll-wrap drawer-overlay">
  <div style="background:var(--surface);border-radius:12px;max-width:960px;width:100%;margin:0 auto;box-shadow:0 20px 60px rgba(0,0,0,.3)">

    <div style="display:flex;justify-content:space-between;align-items:center;padding:12px 14px;border-bottom:1px solid var(--border)">
      <h3 id="coaModalTitle" style="font-size:15px;font-weight:600">New Certificate of Analysis</h3>
      <button id="coaModalClose" class="modal-close" title="Close"><svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg></button>
    </div>

    <div style="padding:14px 10px">
      <input type="hidden" id="coaId">

      <!-- Header fields -->
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;margin-bottom:16px">
        <div class="form-group" style="margin:0;grid-column:1/-1">
          <label class="form-label">Product Name *</label>
          <input type="text" id="coaProduct" class="form-control" placeholder="e.g. 1 LITER CONTAINER WITH VANILLA LID">
        </div>
        <div class="form-group m-0">
          <label class="form-label">Challan No *</label>
          <input type="text" id="coaChallan" class="form-control" placeholder="e.g. 1519">
        </div>
        <div class="form-group m-0">
          <label class="form-label">Challan Date *</label>
          <input type="date" id="coaDate" class="form-control">
        </div>
        <div class="form-group m-0">
          <label class="form-label">Delivery Quantity</label>
          <input type="number" id="coaQty" class="form-control" min="0" value="0" placeholder="6600">
        </div>
        <div class="form-group m-0">
          <label class="form-label">Status</label>
          <select id="coaStatus" class="form-control">
            <option value="draft">Draft</option>
            <option value="issued">Issued</option>
            <option value="approved">Approved</option>
          </select>
        </div>
      </div>

      <!-- Parameters section -->
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
        <span style="font-size:13px;font-weight:600">Analysis Parameters</span>
        <div style="display:flex;gap:6px">
          <button type="button" class="btn btn-xs btn-ghost" id="btnAddParam">+ Add Row</button>
          <button type="button" class="btn btn-xs btn-ghost" id="btnAddDefaultParams" title="Load standard COA parameters">Load Defaults</button>
        </div>
      </div>

      <div style="overflow-x:auto;border:1px solid var(--border);border-radius:8px;margin-bottom:16px;margin-left:-10px;margin-right:-10px;border-left:none;border-right:none;border-radius:0">
        <table style="width:100%;min-width:700px;border-collapse:collapse;font-size:12px" id="paramTable">
          <thead>
            <tr class="bg-surface2">
              <th style="padding:8px 4px;text-align:center;width:30px;font-weight:600;color:var(--text-2)">#</th>
              <th style="padding:8px 6px;text-align:left;min-width:130px;font-weight:600;color:var(--text-2)">Parameter</th>
              <th style="padding:8px 6px;text-align:left;min-width:160px;font-weight:600;color:var(--text-2)">Standard</th>
              <th style="padding:8px 6px;text-align:left;min-width:160px;font-weight:600;color:var(--text-2)">Result</th>
              <th style="padding:8px 6px;text-align:left;min-width:110px;font-weight:600;color:var(--text-2)">Method</th>
              <th style="padding:8px 4px;text-align:center;width:52px;font-weight:600;color:var(--text-2)">Comply</th>
              <th style="width:30px"></th>
            </tr>
          </thead>
          <tbody id="paramBody"></tbody>
        </table>
      </div>

      <!-- Note -->
      <div class="form-group m-0">
        <label class="form-label">Note</label>
        <textarea id="coaNote" class="form-control" rows="2" placeholder="Additional remarks…"></textarea>
      </div>
    </div>

    <div style="display:flex;justify-content:flex-end;gap:8px;padding:10px 14px;border-top:1px solid var(--border)">
      <button class="btn btn-ghost" id="coaCancelBtn">Cancel</button>
      <button class="btn btn-ghost" id="coaSaveDraftBtn">Save as Draft</button>
      <button class="btn btn-primary" id="coaSaveIssueBtn">Save &amp; Issue</button>
    </div>
  </div>
</div>


<!-- ═══════════════════════════════════════════════════
     VIEW MODAL
════════════════════════════════════════════════════ -->
<div id="coaViewModal" class="modal-scroll-wrap drawer-overlay">
  <div style="background:var(--surface);border-radius:12px;max-width:760px;width:100%;margin:0 auto;box-shadow:0 20px 60px rgba(0,0,0,.3)">
    <div style="display:flex;justify-content:space-between;align-items:center;padding:18px 22px;border-bottom:1px solid var(--border)">
      <h3 id="coaViewTitle" style="font-size:16px;font-weight:600">Certificate of Analysis</h3>
      <div style="display:flex;gap:6px;align-items:center">
        <button class="btn btn-icon-xs btn-act-print" id="coaViewPrint" title="Print">
          <svg class="icon icon-print" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg>
        </button>
        <button class="btn btn-icon-xs btn-act-edit" id="coaViewEdit" title="Edit">
          <svg class="icon icon-edit" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg>
        </button>
        <button class="btn btn-icon-xs btn-act-dupe" id="coaViewDuplicate" title="Duplicate">
          <svg class="icon icon-copy" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-copy"></use></svg>
        </button>
        <button id="coaViewClose" class="modal-close" title="Close"><svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg></button>
      </div>
    </div>
    <div id="coaViewBody" style="padding:20px 22px;max-height:72vh;overflow-y:auto"></div>

    <div id="coaViewStatusBar" style="padding:12px 22px;border-top:1px solid var(--border);display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <span style="font-size:12px;color:var(--text-3);margin-right:4px">Set status:</span>
      <button class="btn btn-xs btn-ghost coa-setstatus" data-status="draft">Draft</button>
      <button class="btn btn-xs btn-ghost coa-setstatus c-accent" data-status="issued">Issued</button>
      <button class="btn btn-xs btn-ghost coa-setstatus c-success" data-status="approved">Approved</button>
      <div style="flex:1"></div>
      <button class="btn btn-icon-xs btn-danger" id="coaViewDelete" title="Delete">
        <svg class="icon icon-trash" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg>
      </button>
    </div>
  </div>
</div>


<?php
require_once '../../includes/footer.php';
include_layout_footer_assets();
?>
<script>
const AJAX = `${window.APP_BASE || ''}/modules/coa/ajax_coa.php`;

let currentPage = 1, currentSearch = '', currentStatus = '';
let coaParams   = [];   // array of parameter row objects
let editingId   = null;

// esc() is defined globally in app.js (window.esc) — CLEAN-03
const fmt  = n => parseInt(n||0).toLocaleString('en');

const STATUS_MAP = {
  draft:    { label:'Draft',    cls:'badge-gray'  },
  issued:   { label:'Issued',   cls:'badge-blue'  },
  approved: { label:'Approved', cls:'badge-green' },
};
function statusBadge(s) {
  const m = STATUS_MAP[s] || { label:s, cls:'badge-gray' };
  return `<span class="badge ${m.cls}">${m.label}</span>`;
}

/* Default COA parameter templates matching RS Accessories format */
const DEFAULT_PARAMS = [
  { parameter:'Appearance',              standard:'The surface to be smooth\nAnd the Edges to be clean.',      result:'Complied', method:'Physical',          is_complied:1 },
  { parameter:'Odor and Flavor',         standard:'Should be free from odd odor and odd smell',                 result:'Complied', method:'Physical',          is_complied:1 },
  { parameter:'Foreign Matter',          standard:'Free from foreign dusts, plastic hairs, black spots as well as unwanted things', result:'Complied', method:'Physical', is_complied:1 },
  { parameter:'Shade color',             standard:'Shall be satisfactory',                                      result:'Complied', method:'Physical',          is_complied:1 },
  { parameter:'Fitment',                 standard:'Satisfactory',                                               result:'Complied', method:'Physical',          is_complied:1 },
  { parameter:'Security locking',        standard:'To be user friendly',                                        result:'Complied', method:'Physical',          is_complied:1 },
  { parameter:'Total Height with Cover', standard:'89.5±0.5 mm',                                                result:'89.5±0.5 mm', method:'Digital micrometer', is_complied:1 },
  { parameter:'Volume',                  standard:'1000 (±5) ml',                                               result:'1004 (±2) ml', method:'Measuring cylinder', is_complied:1 },
  { parameter:'Weight of Box',           standard:'45 – 48 g',                                                  result:'46.50 gm',    method:'Digital balance',   is_complied:1 },
  { parameter:'Weight of Lid',           standard:'20 – 22 g',                                                  result:'21.50 gm',    method:'Digital balance',   is_complied:1 },
  { parameter:'Wall Thickness of Body',  standard:'0.75(±0.1) mm',                                              result:'Found uneven. The thickness was found average 0.85 mm', method:'Digital micrometer', is_complied:1 },
  { parameter:'Wall Thickness of Lid',   standard:'0.75(±0.1) mm',                                              result:'Found uneven. The thickness was found average 0.85 mm', method:'Digital micrometer', is_complied:1 },
  { parameter:'Finishing',               standard:'Should be smooth',                                           result:'The outer surface was found smooth', method:'Physical', is_complied:1 },
  { parameter:'Flashes',                 standard:'Shall be nil',                                               result:'Complied', method:'Physical',          is_complied:1 },
];

/* ═══ TABLE ═══ */
async function loadTable(page=1) {
  currentPage = page;
  showTableLoading('coaTbody', 7);
  const r = await apiGet(`${AJAX}?action=list&page=${page}&search=${encodeURIComponent(currentSearch)}&status=${currentStatus}`);
  const tbody = document.getElementById('coaTbody');
  if (!r.success || !r.rows.length) {
    tbody.innerHTML = `<tr><td colspan="7" class="empty-cell2">No COA records found.</td></tr>`;
    document.getElementById('coaPagination').innerHTML = '';
    return;
  }
  tbody.innerHTML = r.rows.map(c => `<tr>
    <td>${c.id}</td>
    <td><strong>${esc(c.product_name)}</strong></td>
    <td>${esc(c.challan_no)}</td>
    <td>${c.challan_date}</td>
    <td class="text-right-med">${fmt(c.delivery_qty)}</td>
    <td>${statusBadge(c.status)}</td>
    <td>
      <div style="display:flex;gap:3px;flex-wrap:wrap;align-items:center">
        <button class="btn btn-icon-xs btn-act-view" onclick="openView(${c.id})" title="View">
          <svg class="icon icon-eye" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-eye"></use></svg>
        </button>
        <button class="btn btn-icon-xs btn-act-edit" onclick="openEdit(${c.id})" title="Edit">
          <svg class="icon icon-edit" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg>
        </button>
        <a href="${window.APP_BASE||''}/modules/coa/print_coa.php?id=${c.id}" target="_blank" class="btn btn-icon-xs btn-ghost" title="Print">
          <svg class="icon icon-print" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg>
        </a>
        <button class="btn btn-icon-xs btn-act-dupe" onclick="duplicateCoa(${c.id})" title="Duplicate">
          <svg class="icon icon-copy" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-copy"></use></svg>
        </button>
        <button class="btn btn-icon-xs btn-danger" onclick="deleteCoa(${c.id})" title="Delete">
          <svg class="icon icon-trash" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg>
        </button>
      </div>
    </td>
  </tr>`).join('');
  buildPagination('coaPagination', r.total, r.per_page, r.page, loadTable);
}

document.getElementById('srchCoa').addEventListener('input', debounce(() => { currentSearch = document.getElementById('srchCoa').value; loadTable(1); }));
document.getElementById('filterStatus').addEventListener('change', e => { currentStatus = e.target.value; loadTable(1); });

/* ═══ PARAM ROWS ═══ */
function renderParams() {
  const tbody = document.getElementById('paramBody');
  if (!coaParams.length) {
    tbody.innerHTML = `<tr><td colspan="7" class="empty-cell">No parameters. Click "+ Add Row" or "Load Defaults".</td></tr>`;
    return;
  }

  tbody.innerHTML = coaParams.map((p, i) => `
    <tr data-idx="${i}" class="divider-top">
      <td style="padding:4px 3px;text-align:center;color:var(--text-3);font-size:11px;white-space:nowrap">
        <span style="display:inline-flex;flex-direction:column;gap:1px">
          <button class="btn btn-icon-xs btn-act-move move-up" data-idx="${i}" title="Move up" ${i===0?'disabled':''}><svg class="icon icon-arrow-up icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-arrow-up"></use></svg></button>
          <button class="btn btn-icon-xs btn-act-move move-dn" data-idx="${i}" title="Move down" ${i===coaParams.length-1?'disabled':''}><svg class="icon icon-arrow-down icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-arrow-down"></use></svg></button>
        </span>
      </td>
      <td style="padding:4px 5px;min-width:130px">
        <input class="form-control p-param" style="font-size:11px;width:100%;min-width:120px;box-sizing:border-box" value="${esc(p.parameter)}" placeholder="Parameter name">
      </td>
      <td style="padding:4px 5px;min-width:160px">
        <textarea class="form-control p-standard" style="font-size:11px;min-height:32px;resize:vertical;width:100%;min-width:150px;box-sizing:border-box" rows="2" placeholder="Standard spec">${esc(p.standard)}</textarea>
      </td>
      <td style="padding:4px 5px;min-width:160px">
        <textarea class="form-control p-result" style="font-size:11px;min-height:32px;resize:vertical;width:100%;min-width:150px;box-sizing:border-box" rows="2" placeholder="Measured result">${esc(p.result)}</textarea>
      </td>
      <td style="padding:4px 5px;min-width:110px">
        <input class="form-control p-method" style="font-size:11px;width:100%;min-width:100px;box-sizing:border-box" value="${esc(p.method)}" list="methodList" placeholder="Method">
      </td>
      <td style="padding:4px 3px;text-align:center">
        <label style="display:inline-flex;align-items:center;justify-content:center;cursor:pointer">
          <input type="checkbox" class="p-comply" ${p.is_complied ? 'checked' : ''} style="width:16px;height:16px">
        </label>
      </td>
      <td style="padding:3px">
        <button class="btn btn-icon-xs btn-danger btn-row-del p-del" data-idx="${i}" title="Remove"><svg class="icon icon-trash icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button>
      </td>
    </tr>`).join('');
}

// Wire param table interactions
document.getElementById('paramBody').addEventListener('input', e => {
  const tr = e.target.closest('tr[data-idx]');
  if (!tr) return;
  const i = parseInt(tr.dataset.idx);
  if (e.target.classList.contains('p-param'))    coaParams[i].parameter  = e.target.value;
  if (e.target.classList.contains('p-standard')) coaParams[i].standard   = e.target.value;
  if (e.target.classList.contains('p-result'))   coaParams[i].result     = e.target.value;
  if (e.target.classList.contains('p-method'))   coaParams[i].method     = e.target.value;
});
document.getElementById('paramBody').addEventListener('change', e => {
  const tr = e.target.closest('tr[data-idx]');
  if (!tr) return;
  const i = parseInt(tr.dataset.idx);
  if (e.target.classList.contains('p-comply')) coaParams[i].is_complied = e.target.checked ? 1 : 0;
});
document.getElementById('paramBody').addEventListener('click', e => {
  const del = e.target.closest('.p-del');
  if (del) { coaParams.splice(parseInt(del.dataset.idx), 1); renderParams(); return; }
  const up = e.target.closest('.move-up');
  if (up) {
    const i = parseInt(up.dataset.idx);
    if (i > 0) { [coaParams[i-1], coaParams[i]] = [coaParams[i], coaParams[i-1]]; renderParams(); }
    return;
  }
  const dn = e.target.closest('.move-dn');
  if (dn) {
    const i = parseInt(dn.dataset.idx);
    if (i < coaParams.length - 1) { [coaParams[i], coaParams[i+1]] = [coaParams[i+1], coaParams[i]]; renderParams(); }
    return;
  }
});

document.getElementById('btnAddParam').addEventListener('click', () => {
  coaParams.push({ parameter:'', standard:'', result:'Complied', method:'Physical', is_complied:1 });
  renderParams();
  // focus last row
  const rows = document.querySelectorAll('#paramBody tr[data-idx]');
  if (rows.length) rows[rows.length-1].querySelector('.p-param')?.focus();
});

document.getElementById('btnAddDefaultParams').addEventListener('click', () => {
  if (coaParams.length > 0 && !confirm('Replace existing parameters with defaults?')) return;
  coaParams = DEFAULT_PARAMS.map(p => ({...p}));
  renderParams();
});

// Build method datalist
(function() {
  const dl = document.createElement('datalist'); dl.id = 'methodList';
  ['Physical','Digital micrometer','Digital balance','Measuring cylinder','Chemical','Visual','Gravimetric'].forEach(m => {
    dl.innerHTML += `<option value="${m}">`;
  });
  document.body.appendChild(dl);
})();

/* ═══ OPEN NEW ═══ */
function openNew() {
  editingId = null;
  coaParams = [];
  renderParams();
  document.getElementById('coaId').value      = '';
  document.getElementById('coaProduct').value = '';
  document.getElementById('coaChallan').value = '';
  document.getElementById('coaDate').value    = new Date().toISOString().split('T')[0];
  document.getElementById('coaQty').value     = 0;
  document.getElementById('coaStatus').value  = 'draft';
  document.getElementById('coaNote').value    = '';
  document.getElementById('coaModalTitle').textContent = 'New Certificate of Analysis';
  document.getElementById('coaModal').style.display = 'flex';
}

/* ═══ OPEN EDIT ═══ */
async function openEdit(id) {
  const r = await apiGet(`${AJAX}?action=view&id=${id}`);
  if (!r.success) { showToast(r.error, 'error'); return; }
  const c = r.coa;
  editingId = id;
  document.getElementById('coaId').value      = id;
  document.getElementById('coaProduct').value = c.product_name;
  document.getElementById('coaChallan').value = c.challan_no;
  document.getElementById('coaDate').value    = c.challan_date;
  document.getElementById('coaQty').value     = c.delivery_qty;
  document.getElementById('coaStatus').value  = c.status;
  document.getElementById('coaNote').value    = c.note || '';
  coaParams = r.parameters.map(p => ({
    parameter:   p.parameter,
    standard:    p.standard   || '',
    result:      p.result     || '',
    method:      p.method     || 'Physical',
    is_complied: parseInt(p.is_complied),
  }));
  renderParams();
  document.getElementById('coaModalTitle').textContent = `Edit COA — Challan ${c.challan_no}`;
  document.getElementById('coaModal').style.display = 'flex';
}

/* ═══ SAVE ═══ */
async function saveCoa(status) {
  const product = document.getElementById('coaProduct').value.trim();
  const challan = document.getElementById('coaChallan').value.trim();
  const date    = document.getElementById('coaDate').value;
  if (!product) { showToast('Product name is required', 'error'); return; }
  if (!challan) { showToast('Challan No is required', 'error'); return; }
  if (!date)    { showToast('Date is required', 'error'); return; }
  if (!coaParams.length) { showToast('Add at least one parameter', 'error'); return; }

  const fd = new FormData();
  fd.append('action',       'save');
  fd.append('id',           document.getElementById('coaId').value || '0');
  fd.append('product_name', product);
  fd.append('challan_no',   challan);
  fd.append('challan_date', date);
  fd.append('delivery_qty', document.getElementById('coaQty').value || 0);
  fd.append('note',         document.getElementById('coaNote').value);
  fd.append('status',       status);
  fd.append('parameters',   JSON.stringify(coaParams));

  const r = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error || 'Error saving', 'error'); return; }

  showToast('COA saved!', 'success');
  document.getElementById('coaModal').style.display = 'none';
  loadTable(currentPage);
}

/* ═══ VIEW ═══ */
async function openView(id) {
  const r = await apiGet(`${AJAX}?action=view&id=${id}`);
  if (!r.success) { showToast(r.error, 'error'); return; }
  const c = r.coa;

  document.getElementById('coaViewTitle').textContent = `COA — Challan ${c.challan_no}`;

  // Build expandable parameter rows with toggle
  const paramRows = r.parameters.map((p, k) => {
    const isComplied = parseInt(p.is_complied);
    const resultClass = isComplied ? 'color:var(--success);font-weight:600' : 'color:#9a6700;font-style:italic';
    return `<tr class="divider-top">
      <td style="padding:7px 8px;color:var(--text-3);font-size:11px;width:28px">${k+1}</td>
      <td style="padding:7px 8px;font-weight:500">${esc(p.parameter)}</td>
      <td style="padding:7px 8px;color:var(--text-2);font-size:12px">${esc(p.standard).replace(/\n/g,'<br>')}</td>
      <td style="padding:7px 8px;font-size:12px;${resultClass}">${esc(p.result).replace(/\n/g,'<br>')}</td>
      <td style="padding:7px 8px;color:var(--text-3);font-size:11px">${esc(p.method)}</td>
    </tr>`;
  }).join('');

  document.getElementById('coaViewBody').innerHTML = `
    <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:10px;margin-bottom:16px;font-size:12px">
      <div><div class="lbl-meta">Product</div><strong>${esc(c.product_name)}</strong></div>
      <div><div class="lbl-meta">Status</div>${statusBadge(c.status)}</div>
      <div><div class="lbl-meta">Challan No</div><strong>${esc(c.challan_no)}</strong></div>
      <div><div class="lbl-meta">Challan Date</div>${c.challan_date}</div>
      <div><div class="lbl-meta">Delivery Qty</div>${fmt(c.delivery_qty)}</div>
    </div>

    <div style="font-size:12px;font-weight:600;margin-bottom:8px;color:var(--text-2)">Analysis Parameters (${r.parameters.length})</div>
    <div style="overflow-x:auto;border:1px solid var(--border);border-radius:6px;margin-bottom:14px">
      <table style="width:100%;border-collapse:collapse;font-size:12px">
        <thead><tr class="bg-surface2">
          <th style="padding:8px;text-align:left;font-weight:600;color:var(--text-2);width:24px">#</th>
          <th style="padding:8px;text-align:left;font-weight:600;color:var(--text-2)">Parameter</th>
          <th style="padding:8px;text-align:left;font-weight:600;color:var(--text-2)">Standard</th>
          <th style="padding:8px;text-align:left;font-weight:600;color:var(--text-2)">Result</th>
          <th style="padding:8px;text-align:left;font-weight:600;color:var(--text-2)">Method</th>
        </tr></thead>
        <tbody>${paramRows}</tbody>
      </table>
    </div>
    ${c.note ? `<div style="font-size:12px;color:var(--text-2);padding:10px;background:var(--surface-2);border-radius:6px"><strong>Note:</strong> ${esc(c.note)}</div>` : ''}`;

  document.getElementById('coaViewPrint').onclick     = () => window.open(`${window.APP_BASE||''}/modules/coa/print_coa.php?id=${id}`, '_blank');
  document.getElementById('coaViewEdit').onclick      = () => { document.getElementById('coaViewModal').style.display='none'; openEdit(id); };
  document.getElementById('coaViewDuplicate').onclick = () => duplicateCoa(id);
  document.getElementById('coaViewDelete').onclick    = () => deleteCoa(id);

  document.querySelectorAll('.coa-setstatus').forEach(btn => {
    btn.onclick = async () => {
      const fd = new FormData(); fd.append('action','set_status'); fd.append('id',id); fd.append('status',btn.dataset.status);
      const res = await csrfFetch(AJAX, fd);
      if (res.success) { showToast('Status updated', 'success'); openView(id); loadTable(currentPage); }
      else showToast(res.error, 'error');
    };
  });

  document.getElementById('coaViewModal').style.display = 'flex';
}

/* ═══ ACTIONS ═══ */
async function duplicateCoa(id) {
  const fd = new FormData(); fd.append('action','duplicate'); fd.append('id',id);
  const r = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error, 'error'); return; }
  showToast(`Duplicated as ${r.challan_no}!`, 'success');
  document.getElementById('coaViewModal').style.display = 'none';
  loadTable(1);
  openEdit(r.id);
}

async function deleteCoa(id) {
  if (!confirm('Delete this COA? This cannot be undone.')) return;
  const fd = new FormData(); fd.append('action','delete'); fd.append('id',id);
  const r = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error, 'error'); return; }
  showToast('Deleted', 'success');
  document.getElementById('coaViewModal').style.display = 'none';
  loadTable(currentPage);
}

/* ═══ MODAL WIRING ═══ */
document.getElementById('btnNew').addEventListener('click', openNew);
document.getElementById('coaModalClose').addEventListener('click',  () => document.getElementById('coaModal').style.display='none');
document.getElementById('coaCancelBtn').addEventListener('click',   () => document.getElementById('coaModal').style.display='none');
document.getElementById('coaViewClose').addEventListener('click',   () => document.getElementById('coaViewModal').style.display='none');
document.getElementById('coaSaveDraftBtn').addEventListener('click', () => saveCoa('draft'));
document.getElementById('coaSaveIssueBtn').addEventListener('click', () => saveCoa('issued'));

['coaModal','coaViewModal'].forEach(mid => {
  document.getElementById(mid).addEventListener('click', e => {
    if (e.target.id === mid) document.getElementById(mid).style.display='none';
  });
});

loadTable(1);
</script>
<?php include_layout_footer_close(); ?>
