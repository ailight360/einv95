<?php
// modules/salary/employees.php — Phase 2: Employee List + Add/Edit

require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('salary')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('HR / Salary');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Human Resources';
$GLOBALS['breadcrumb_page']  = 'Employees';
include_layout_header('Employees', 'salary_employees');
?>

<!-- ── Page header ───────────────────────────────────────────── -->
<div class="page-header">
  <div>
    <h2 class="page-title">Employees</h2>
    <p class="page-subtitle">Manage employees and salary packages</p>
  </div>
  <?php if (can('create')): ?>
  <button class="btn btn-primary" id="btnAddEmp">+ Add Employee</button>
  <?php endif; ?>
</div>

<!-- ── Search / filter bar ───────────────────────────────────── -->
<div class="card mb-14">
  <div style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap">
    <div class="form-group" style="margin:0;flex:1;min-width:200px">
      <label class="form-label">Search</label>
      <input type="text" id="srchEmp" class="form-control" placeholder="Name, code, designation…">
    </div>
    <div class="form-group" style="margin:0;display:flex;align-items:center;gap:8px;padding-bottom:2px">
      <input type="checkbox" id="chkInactive" style="accent-color:var(--accent)">
      <label for="chkInactive" class="form-label m-0" style="cursor:pointer">Show inactive</label>
    </div>
    <button class="btn btn-ghost" id="btnRefreshEmp" style="margin-bottom:2px">Refresh</button>
  </div>
</div>

<!-- ── Employees table ───────────────────────────────────────── -->
<div class="table-shell">
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>#</th>
          <th>Name &amp; Designation</th>
          <th>Code</th>
          <th>Mobile</th>
          <th class="text-right">Monthly Salary</th>
          <th>Effective</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="empTbody"></tbody>
    </table>
  </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════
     ADD / EDIT EMPLOYEE MODAL
═══════════════════════════════════════════════════════════════ -->
<div class="modal-backdrop" id="empModal" style="display:none">
  <div class="modal modal-lg">
    <div class="modal-header">
      <h3 class="modal-title" id="empModalTitle">Add Employee</h3>
      <button class="modal-close" id="empModalClose" title="Close">
        <svg class="icon icon-x icon-18" viewBox="0 0 24 24">
          <use href="../../assets/icons/icons.svg#icon-x"></use>
        </svg>
      </button>
    </div>
    <div class="modal-body">

      <input type="hidden" id="empId">

      <!-- Tabs -->
      <div class="tabs" id="empTabs">
        <button type="button" class="tab-btn active" data-tab="tabPersonal">Personal Info</button>
        <button type="button" class="tab-btn"        data-tab="tabPackage" id="tabPackageBtn">Salary Package</button>
      </div>

      <!-- ── Tab: Personal Info ─────────────────────────────── -->
      <div id="tabPersonal">
        <div class="grid-2">
          <div class="form-group">
            <label class="form-label">Full Name *</label>
            <input type="text" id="empFullName" class="form-control" maxlength="150" placeholder="Ahmed Khan">
          </div>
          <div class="form-group">
            <label class="form-label">Employee Code</label>
            <input type="text" id="empCode" class="form-control" maxlength="30" placeholder="Auto-generated if blank">
          </div>
        </div>
        <div class="grid-2">
          <div class="form-group">
            <label class="form-label">Designation</label>
            <input type="text" id="empDesignation" class="form-control" maxlength="100" placeholder="Operator">
          </div>
          <div class="form-group">
            <label class="form-label">Mobile</label>
            <input type="tel" id="empMobile" class="form-control" maxlength="30" placeholder="01700000000">
          </div>
        </div>
        <div class="grid-2">
          <div class="form-group">
            <label class="form-label">Join Date</label>
            <input type="date" id="empJoinDate" class="form-control">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Address</label>
          <textarea id="empAddress" class="form-control" rows="2" placeholder="Dhaka, Bangladesh"></textarea>
        </div>
      </div>

      <!-- ── Tab: Salary Package ────────────────────────────── -->
      <div id="tabPackage" style="display:none">

        <!-- ADD mode: plain package entry form -->
        <div id="pkgAddForm">
          <div class="grid-2">
            <div class="form-group">
              <label class="form-label">Basic</label>
              <input type="number" id="pkgBasic"     class="form-control pkg-field" min="0" step="0.01" placeholder="0.00">
            </div>
            <div class="form-group">
              <label class="form-label">House Rent</label>
              <input type="number" id="pkgHouseRent" class="form-control pkg-field" min="0" step="0.01" placeholder="0.00">
            </div>
          </div>
          <div class="grid-2">
            <div class="form-group">
              <label class="form-label">Breakfast</label>
              <input type="number" id="pkgBreakfast" class="form-control pkg-field" min="0" step="0.01" placeholder="0.00">
            </div>
            <div class="form-group">
              <label class="form-label">Mobile Allowance</label>
              <input type="number" id="pkgMobAllow"  class="form-control pkg-field" min="0" step="0.01" placeholder="0.00">
            </div>
          </div>
          <div class="grid-2">
            <div class="form-group">
              <label class="form-label">Total Monthly</label>
              <input type="text" id="pkgTotal" class="form-control" readonly
                     style="font-weight:600;background:var(--surface-2);color:var(--text)">
            </div>
            <div class="form-group">
              <label class="form-label">Effective From *</label>
              <input type="date" id="pkgEffFrom" class="form-control">
            </div>
          </div>
        </div>

        <!-- EDIT mode: revision history + new revision panel -->
        <div id="pkgEditArea" style="display:none">
          <?php if (can('edit')): ?>
          <div style="display:flex;justify-content:flex-end;margin-bottom:12px">
            <button type="button" class="btn btn-secondary btn-sm" id="btnNewRevision">
              + New Revision
            </button>
          </div>
          <?php endif; ?>

          <!-- Package history table -->
          <div class="table-wrap">
            <table class="data-table" style="font-size:13px">
              <thead>
                <tr>
                  <th>Effective From</th>
                  <th class="text-right">Basic</th>
                  <th class="text-right">House Rent</th>
                  <th class="text-right">Breakfast</th>
                  <th class="text-right">Mobile</th>
                  <th class="text-right">Total</th>
                </tr>
              </thead>
              <tbody id="pkgHistoryBody">
                <tr><td colspan="6" class="text-center text-muted">Loading…</td></tr>
              </tbody>
            </table>
          </div>

          <!-- New revision inline form (hidden by default) -->
          <div id="revisionForm" style="display:none;border-top:1px solid var(--border);margin-top:16px;padding-top:16px">
            <p style="font-weight:600;margin-bottom:12px;font-size:13px">New Salary Revision</p>
            <div class="grid-2">
              <div class="form-group">
                <label class="form-label">Basic</label>
                <input type="number" id="revBasic"     class="form-control rev-field" min="0" step="0.01" placeholder="0.00">
              </div>
              <div class="form-group">
                <label class="form-label">House Rent</label>
                <input type="number" id="revHouseRent" class="form-control rev-field" min="0" step="0.01" placeholder="0.00">
              </div>
            </div>
            <div class="grid-2">
              <div class="form-group">
                <label class="form-label">Breakfast</label>
                <input type="number" id="revBreakfast" class="form-control rev-field" min="0" step="0.01" placeholder="0.00">
              </div>
              <div class="form-group">
                <label class="form-label">Mobile Allowance</label>
                <input type="number" id="revMobAllow"  class="form-control rev-field" min="0" step="0.01" placeholder="0.00">
              </div>
            </div>
            <div class="grid-2">
              <div class="form-group">
                <label class="form-label">Total</label>
                <input type="text" id="revTotal" class="form-control" readonly
                       style="font-weight:600;background:var(--surface-2);color:var(--text)">
              </div>
              <div class="form-group">
                <label class="form-label">Effective From *</label>
                <input type="date" id="revEffFrom" class="form-control">
              </div>
            </div>
            <div style="display:flex;gap:8px">
              <button type="button" class="btn btn-primary btn-sm" id="btnSaveRevision">Save Revision</button>
              <button type="button" class="btn btn-ghost btn-sm"   id="btnCancelRevision">Cancel</button>
            </div>
          </div>
        </div>

      </div><!-- #tabPackage -->
    </div><!-- .modal-body -->

    <div class="modal-footer">
      <button type="button" class="btn btn-ghost"   id="empModalCancel">Cancel</button>
      <button type="button" class="btn btn-primary" id="btnSaveEmp">Save Employee</button>
    </div>
  </div>
</div>

<?php require_once '../../includes/footer.php'; include_layout_footer_assets(); ?>
<script>
/* ═══════════════════════════════════════════════════════════════
   employees.php — Phase 2 JavaScript
═══════════════════════════════════════════════════════════════ */
const AJAX = `${window.APP_BASE}/modules/salary/ajax_salary.php`;
let empMode = 'add'; // 'add' | 'edit'

/* ── Utilities ───────────────────────────────────────────────── */
const fmtMoney = n =>
  Number(n || 0).toLocaleString('en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

function esc(s) {
  return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function switchTab(tabId) {
  ['tabPersonal','tabPackage'].forEach(id => {
    document.getElementById(id).style.display = id === tabId ? '' : 'none';
  });
  document.querySelectorAll('#empTabs .tab-btn').forEach(btn => {
    btn.classList.toggle('active', btn.dataset.tab === tabId);
  });
}

/* ── Live salary totals ──────────────────────────────────────── */
function calcPkgTotal() {
  const v = id => parseFloat(document.getElementById(id).value) || 0;
  document.getElementById('pkgTotal').value =
    fmtMoney(v('pkgBasic') + v('pkgHouseRent') + v('pkgBreakfast') + v('pkgMobAllow'));
}
function calcRevTotal() {
  const v = id => parseFloat(document.getElementById(id).value) || 0;
  document.getElementById('revTotal').value =
    fmtMoney(v('revBasic') + v('revHouseRent') + v('revBreakfast') + v('revMobAllow'));
}

/* ── Load employee list ──────────────────────────────────────── */
async function loadEmployees() {
  showTableLoading('empTbody', 8);
  const search  = encodeURIComponent(document.getElementById('srchEmp').value.trim());
  const inactive= document.getElementById('chkInactive').checked ? '1' : '0';
  const res     = await apiGet(`${AJAX}?action=list_employees&search=${search}&show_inactive=${inactive}`);
  const tbody   = document.getElementById('empTbody');

  if (!res.success) {
    tbody.innerHTML = `<tr><td colspan="8" class="text-center text-muted">Failed to load employees.</td></tr>`;
    return;
  }
  if (!res.data.length) {
    tbody.innerHTML = `<tr><td colspan="8" class="text-center text-muted">No employees found.</td></tr>`;
    return;
  }

  tbody.innerHTML = res.data.map((e, i) => {
    const active = parseInt(e.is_active);
    const badge  = active
      ? `<span class="badge badge-green">Active</span>`
      : `<span class="badge badge-gray">Inactive</span>`;
    const name   = esc(e.full_name) +
      (e.designation ? ` <span class="text-muted" style="font-size:12px">· ${esc(e.designation)}</span>` : '');
    const salary = e.total_monthly
      ? `<strong>${fmtMoney(e.total_monthly)}</strong>`
      : `<span class="text-muted">—</span>`;
    const effFrom = e.pkg_from
      ? `<span class="text-muted" style="font-size:12px">${esc(e.pkg_from)}</span>`
      : `<span class="text-muted">—</span>`;

    let btns = '';
    // Ledger link — visible to all with view permission
    btns += `<a class="btn-icon btn-sm" title="Salary Ledger"
                href="${window.APP_BASE}/modules/salary/ledger.php?emp_id=${e.id}">
               <svg class="icon icon-book-open icon-15" viewBox="0 0 24 24">
                 <use href="../../assets/icons/icons.svg#icon-book-open"></use>
               </svg>
             </a>`;
    <?php if (can('edit')): ?>
    btns += `<button class="btn-icon btn-sm" title="Edit" onclick="openEditModal(${e.id})">
               <svg class="icon icon-edit icon-15" viewBox="0 0 24 24">
                 <use href="../../assets/icons/icons.svg#icon-edit"></use>
               </svg>
             </button>`;
    btns += `<button class="btn-icon btn-sm" title="${active ? 'Deactivate' : 'Activate'}"
                     onclick="doToggle(${e.id})">
               <svg class="icon icon-15 ${active ? 'icon-x-circle' : 'icon-check-circle'}"
                    viewBox="0 0 24 24">
                 <use href="../../assets/icons/icons.svg#icon-${active ? 'x-circle' : 'check-circle'}"></use>
               </svg>
             </button>`;
    <?php endif; ?>

    return `<tr style="${active ? '' : 'opacity:.55'}">
      <td>${i + 1}</td>
      <td>${name}</td>
      <td><code style="font-size:12px">${esc(e.emp_code || '—')}</code></td>
      <td>${esc(e.mobile || '—')}</td>
      <td class="text-right">${salary}</td>
      <td>${effFrom}</td>
      <td>${badge}</td>
      <td><div style="display:flex;gap:4px;align-items:center">${btns || '—'}</div></td>
    </tr>`;
  }).join('');
}

/* ── Open ADD modal ──────────────────────────────────────────── */
function openAddModal() {
  empMode = 'add';
  document.getElementById('empModalTitle').textContent = 'Add Employee';
  document.getElementById('empId').value = '';

  // clear personal fields
  ['empFullName','empCode','empDesignation','empMobile','empJoinDate'].forEach(
    id => { document.getElementById(id).value = ''; }
  );
  document.getElementById('empAddress').value = '';

  // clear package fields
  ['pkgBasic','pkgHouseRent','pkgBreakfast','pkgMobAllow','pkgTotal','pkgEffFrom'].forEach(
    id => { document.getElementById(id).value = ''; }
  );
  // Set effective_from to today
  document.getElementById('pkgEffFrom').valueAsDate = new Date();
  calcPkgTotal();

  document.getElementById('pkgAddForm').style.display  = '';
  document.getElementById('pkgEditArea').style.display = 'none';
  document.getElementById('tabPackageBtn').textContent  = 'Salary Package';
  document.getElementById('btnSaveEmp').style.display   = '';

  switchTab('tabPersonal');
  document.getElementById('empModal').style.display = '';
}

/* ── Open EDIT modal ─────────────────────────────────────────── */
async function openEditModal(id) {
  empMode = 'edit';
  document.getElementById('empModalTitle').textContent = 'Edit Employee';
  document.getElementById('empId').value = id;
  document.getElementById('btnSaveEmp').style.display  = '';

  const res = await apiGet(`${AJAX}?action=get_employee&id=${id}`);
  if (!res.success) { showToast(res.error || 'Failed to load employee', 'error'); return; }

  const e = res.employee;
  document.getElementById('empFullName').value    = e.full_name    || '';
  document.getElementById('empCode').value        = e.emp_code     || '';
  document.getElementById('empDesignation').value = e.designation  || '';
  document.getElementById('empMobile').value      = e.mobile       || '';
  document.getElementById('empJoinDate').value    = e.join_date    || '';
  document.getElementById('empAddress').value     = e.address      || '';

  document.getElementById('pkgAddForm').style.display   = 'none';
  document.getElementById('pkgEditArea').style.display  = '';
  document.getElementById('revisionForm').style.display = 'none';
  document.getElementById('tabPackageBtn').textContent  = 'Package History';

  switchTab('tabPersonal');
  loadPackageHistory(id);
  document.getElementById('empModal').style.display = '';
}

/* ── Package revision history ────────────────────────────────── */
async function loadPackageHistory(empId) {
  document.getElementById('pkgHistoryBody').innerHTML =
    `<tr><td colspan="6" class="text-center text-muted">Loading…</td></tr>`;
  const res = await apiGet(`${AJAX}?action=get_packages&employee_id=${empId}`);
  const tbody = document.getElementById('pkgHistoryBody');

  if (!res.success || !res.data.length) {
    tbody.innerHTML = `<tr><td colspan="6" class="text-center text-muted">No packages on record.</td></tr>`;
    return;
  }
  tbody.innerHTML = res.data.map((p, i) => `
    <tr style="${i === 0 ? 'font-weight:600' : ''}">
      <td>${esc(p.effective_from)}
        ${i === 0 ? ' <span class="badge badge-green" style="font-size:10px">Current</span>' : ''}
      </td>
      <td class="text-right">${fmtMoney(p.basic)}</td>
      <td class="text-right">${fmtMoney(p.house_rent)}</td>
      <td class="text-right">${fmtMoney(p.breakfast)}</td>
      <td class="text-right">${fmtMoney(p.mobile)}</td>
      <td class="text-right">${fmtMoney(p.total_monthly)}</td>
    </tr>`).join('');
}

/* ── Toggle active ───────────────────────────────────────────── */
async function doToggle(id) {
  if (!confirm('Toggle employee active status?')) return;
  const res = await apiPost(AJAX, { action: 'toggle_employee', id });
  if (res.success) { showToast('Employee status updated', 'success'); loadEmployees(); }
  else             { showToast(res.error || 'Failed', 'error'); }
}

/* ── Save employee (add or update) ──────────────────────────── */
async function saveEmployee() {
  const id          = document.getElementById('empId').value;
  const full_name   = document.getElementById('empFullName').value.trim();
  const emp_code    = document.getElementById('empCode').value.trim();
  const designation = document.getElementById('empDesignation').value.trim();
  const mobile      = document.getElementById('empMobile').value.trim();
  const address     = document.getElementById('empAddress').value.trim();
  const join_date   = document.getElementById('empJoinDate').value;

  if (!full_name) { showToast('Full name is required', 'error'); return; }

  let res;
  if (empMode === 'add') {
    const basic          = document.getElementById('pkgBasic').value;
    const house_rent     = document.getElementById('pkgHouseRent').value;
    const breakfast      = document.getElementById('pkgBreakfast').value;
    const mob_allow      = document.getElementById('pkgMobAllow').value;
    const effective_from = document.getElementById('pkgEffFrom').value;
    if (!effective_from) {
      showToast('Effective date for salary package is required', 'error');
      switchTab('tabPackage');
      return;
    }
    res = await apiPost(AJAX, {
      action: 'add_employee',
      full_name, emp_code, designation, mobile, address, join_date,
      basic, house_rent, breakfast, mob_allow, effective_from
    });
  } else {
    res = await apiPost(AJAX, {
      action: 'update_employee',
      id, full_name, emp_code, designation, mobile, address, join_date
    });
  }

  if (res.success) {
    showToast(empMode === 'add' ? 'Employee added successfully' : 'Employee updated', 'success');
    closeEmpModal();
    loadEmployees();
  } else {
    showToast(res.error || 'Save failed', 'error');
  }
}

/* ── Save revision ───────────────────────────────────────────── */
async function saveRevision() {
  const employee_id    = document.getElementById('empId').value;
  const basic          = document.getElementById('revBasic').value;
  const house_rent     = document.getElementById('revHouseRent').value;
  const breakfast      = document.getElementById('revBreakfast').value;
  const mob_allow      = document.getElementById('revMobAllow').value;
  const effective_from = document.getElementById('revEffFrom').value;

  if (!effective_from) { showToast('Effective date is required', 'error'); return; }

  const res = await apiPost(AJAX, {
    action: 'save_package',
    employee_id, basic, house_rent, breakfast, mob_allow, effective_from
  });

  if (res.success) {
    showToast('Salary revision saved', 'success');
    document.getElementById('revisionForm').style.display = 'none';
    loadPackageHistory(employee_id);
    loadEmployees();
  } else {
    showToast(res.error || 'Save failed', 'error');
  }
}

function closeEmpModal() {
  document.getElementById('empModal').style.display = 'none';
}

/* ── Event wiring ────────────────────────────────────────────── */
document.addEventListener('DOMContentLoaded', () => {
  loadEmployees();

  // Buttons
  document.getElementById('btnAddEmp')?.addEventListener('click', openAddModal);
  document.getElementById('btnRefreshEmp').addEventListener('click', loadEmployees);
  document.getElementById('btnSaveEmp').addEventListener('click', saveEmployee);
  document.getElementById('empModalClose').addEventListener('click', closeEmpModal);
  document.getElementById('empModalCancel').addEventListener('click', closeEmpModal);
  document.getElementById('btnNewRevision')?.addEventListener('click', () => {
    const rf = document.getElementById('revisionForm');
    const showing = rf.style.display !== 'none';
    rf.style.display = showing ? 'none' : '';
    if (!showing) {
      ['revBasic','revHouseRent','revBreakfast','revMobAllow','revTotal'].forEach(
        id => { document.getElementById(id).value = ''; }
      );
      document.getElementById('revEffFrom').valueAsDate = new Date();
    }
  });
  document.getElementById('btnSaveRevision')?.addEventListener('click', saveRevision);
  document.getElementById('btnCancelRevision')?.addEventListener('click', () => {
    document.getElementById('revisionForm').style.display = 'none';
  });

  // Tab switching
  document.querySelectorAll('#empTabs .tab-btn').forEach(btn => {
    btn.addEventListener('click', () => switchTab(btn.dataset.tab));
  });

  // Live totals
  document.querySelectorAll('.pkg-field').forEach(el => el.addEventListener('input', calcPkgTotal));
  document.querySelectorAll('.rev-field').forEach(el => el.addEventListener('input', calcRevTotal));

  // Close modal on backdrop click
  document.getElementById('empModal').addEventListener('click', e => {
    if (e.target === e.currentTarget) closeEmpModal();
  });

  // Debounced search
  let srchTimer;
  document.getElementById('srchEmp').addEventListener('input', () => {
    clearTimeout(srchTimer);
    srchTimer = setTimeout(loadEmployees, 350);
  });
  document.getElementById('chkInactive').addEventListener('change', loadEmployees);
});
</script>
<?php include_layout_footer_close(); ?>
