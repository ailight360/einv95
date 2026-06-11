<?php
// modules/salary/advance.php — Phase 4: Advance & Due Management

require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';

// Pre-load employee list for the Add modal dropdown
$employees = db()->query(
    "SELECT id, emp_code, full_name, designation
     FROM employees
     WHERE is_active = 1
     ORDER BY full_name ASC"
)->fetchAll();

// Pre-select employee if arriving from ledger link
$preselect_emp_id = (int)($_GET['emp_id'] ?? 0);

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
$GLOBALS['breadcrumb_page']  = 'Salary Advances';
include_layout_header('Advances', 'salary_advance');
?>

<!-- ── Page header ───────────────────────────────────────────── -->
<div class="page-header">
  <div>
    <h2 class="page-title">Salary Advances</h2>
    <p class="page-subtitle">Record employee advances and track pending deductions</p>
  </div>
  <?php if (can('create')): ?>
  <button class="btn btn-primary" id="btnAddAdvance">+ Add Advance</button>
  <?php endif; ?>
</div>

<!-- ── Filter bar ────────────────────────────────────────────── -->
<div class="card mb-14">
  <div style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap">
    <div class="form-group" style="margin:0;flex:1;min-width:180px">
      <label class="form-label">Employee</label>
      <select id="fltEmployee" class="form-control">
        <option value="">All Employees</option>
        <?php foreach ($employees as $e): ?>
        <option value="<?= $e['id'] ?>" <?= $preselect_emp_id === (int)$e['id'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($e['full_name']) ?>
          <?= $e['emp_code'] ? ' (' . htmlspecialchars($e['emp_code']) . ')' : '' ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group" style="margin:0">
      <label class="form-label">Deduct Year</label>
      <select id="fltYear" class="form-control" style="width:110px">
        <option value="">Any Year</option>
        <?php
        $yr = (int)date('Y');
        for ($y = $yr + 1; $y >= $yr - 3; $y--) {
            echo "<option value=\"$y\"" . ($y == $yr ? ' selected' : '') . ">$y</option>";
        }
        ?>
      </select>
    </div>
    <div class="form-group" style="margin:0">
      <label class="form-label">Deduct Month</label>
      <select id="fltMonth" class="form-control" style="width:130px">
        <option value="">Any Month</option>
        <?php
        $months = ['','Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        $curMonth = (int)date('n');
        for ($m = 1; $m <= 12; $m++) {
            $sel = ($m == $curMonth) ? ' selected' : '';
            echo "<option value=\"$m\"$sel>{$months[$m]}</option>";
        }
        ?>
      </select>
    </div>
    <div class="form-group" style="margin:0">
      <label class="form-label">Status</label>
      <select id="fltStatus" class="form-control" style="width:120px">
        <option value="">All</option>
        <option value="pending" selected>Pending</option>
        <option value="deducted">Deducted</option>
      </select>
    </div>
    <button class="btn btn-ghost" id="btnRefreshAdv" style="margin-bottom:2px">Refresh</button>
  </div>
</div>

<!-- ── Summary strip ─────────────────────────────────────────── -->
<div id="advSummary" style="display:none" class="mb-14">
  <div style="display:flex;gap:12px;flex-wrap:wrap">
    <div class="card" style="flex:1;min-width:160px;padding:14px 18px">
      <div style="font-size:12px;color:var(--text-muted);margin-bottom:4px">Pending Advances</div>
      <div style="font-size:20px;font-weight:700;color:var(--warning)" id="sumPendingCount">—</div>
      <div style="font-size:13px;color:var(--text-muted)" id="sumPendingAmt">—</div>
    </div>
    <div class="card" style="flex:1;min-width:160px;padding:14px 18px">
      <div style="font-size:12px;color:var(--text-muted);margin-bottom:4px">Deducted</div>
      <div style="font-size:20px;font-weight:700;color:var(--success)" id="sumDeductedCount">—</div>
      <div style="font-size:13px;color:var(--text-muted)" id="sumDeductedAmt">—</div>
    </div>
    <div class="card" style="flex:1;min-width:160px;padding:14px 18px">
      <div style="font-size:12px;color:var(--text-muted);margin-bottom:4px">Total Shown</div>
      <div style="font-size:20px;font-weight:700" id="sumTotalCount">—</div>
      <div style="font-size:13px;color:var(--text-muted)" id="sumTotalAmt">—</div>
    </div>
  </div>
</div>

<!-- ── Advances table ────────────────────────────────────────── -->
<div class="table-shell">
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>#</th>
          <th>Date Given</th>
          <th>Employee</th>
          <th class="text-right">Amount</th>
          <th>Deduct Month</th>
          <th>Note</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="advTbody"></tbody>
    </table>
  </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════
     ADD ADVANCE MODAL
═══════════════════════════════════════════════════════════════ -->
<div class="modal-backdrop" id="advModal" style="display:none">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title">Add Advance</h3>
      <button class="modal-close" id="advModalClose" title="Close">
        <svg class="icon icon-x icon-18" viewBox="0 0 24 24">
          <use href="../../assets/icons/icons.svg#icon-x"></use>
        </svg>
      </button>
    </div>
    <div class="modal-body">

      <div class="form-group">
        <label class="form-label">Employee *</label>
        <select id="advEmployee" class="form-control">
          <option value="">— Select Employee —</option>
          <?php foreach ($employees as $e): ?>
          <option value="<?= $e['id'] ?>">
            <?= htmlspecialchars($e['full_name']) ?>
            <?= $e['designation'] ? ' · ' . htmlspecialchars($e['designation']) : '' ?>
            <?= $e['emp_code'] ? ' (' . htmlspecialchars($e['emp_code']) . ')' : '' ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="grid-2">
        <div class="form-group">
          <label class="form-label">Date Given *</label>
          <input type="date" id="advGivenDate" class="form-control">
        </div>
        <div class="form-group">
          <label class="form-label">Amount *</label>
          <input type="number" id="advAmount" class="form-control" min="0.01" step="0.01" placeholder="0.00">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Deduct in Month *</label>
        <div style="display:flex;gap:8px">
          <select id="advDeductMonth" class="form-control" style="flex:1">
            <?php
            for ($m = 1; $m <= 12; $m++) {
                $sel = ($m == $curMonth) ? ' selected' : '';
                echo "<option value=\"$m\"$sel>{$months[$m]}</option>";
            }
            ?>
          </select>
          <select id="advDeductYear" class="form-control" style="width:100px">
            <?php
            for ($y = $yr - 1; $y <= $yr + 2; $y++) {
                $sel = ($y == $yr) ? ' selected' : '';
                echo "<option value=\"$y\"$sel>$y</option>";
            }
            ?>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Note</label>
        <input type="text" id="advNote" class="form-control" maxlength="255" placeholder="e.g. Medical, Personal">
      </div>

    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-ghost"   id="advModalCancel">Cancel</button>
      <button type="button" class="btn btn-primary" id="btnSaveAdvance">Save Advance</button>
    </div>
  </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════
     CHANGE DEDUCT MONTH MODAL
═══════════════════════════════════════════════════════════════ -->
<div class="modal-backdrop" id="chgMonthModal" style="display:none">
  <div class="modal" style="max-width:380px">
    <div class="modal-header">
      <h3 class="modal-title">Change Deduction Month</h3>
      <button class="modal-close" id="chgModalClose" title="Close">
        <svg class="icon icon-x icon-18" viewBox="0 0 24 24">
          <use href="../../assets/icons/icons.svg#icon-x"></use>
        </svg>
      </button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="chgAdvId">
      <p id="chgAdvInfo" style="color:var(--text-muted);font-size:13px;margin-bottom:16px"></p>
      <div class="form-group">
        <label class="form-label">New Deduction Month *</label>
        <div style="display:flex;gap:8px">
          <select id="chgDeductMonth" class="form-control" style="flex:1">
            <?php
            for ($m = 1; $m <= 12; $m++) {
                echo "<option value=\"$m\">{$months[$m]}</option>";
            }
            ?>
          </select>
          <select id="chgDeductYear" class="form-control" style="width:100px">
            <?php
            for ($y = $yr - 1; $y <= $yr + 2; $y++) {
                echo "<option value=\"$y\">$y</option>";
            }
            ?>
          </select>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-ghost"   id="chgModalCancel">Cancel</button>
      <button type="button" class="btn btn-primary" id="btnSaveChgMonth">Update Month</button>
    </div>
  </div>
</div>

<?php require_once '../../includes/footer.php'; include_layout_footer_assets(); ?>
<script>
/* ═══════════════════════════════════════════════════════════════
   advance.php — Phase 4 JavaScript
═══════════════════════════════════════════════════════════════ */
const AJAX = `${window.APP_BASE}/modules/salary/ajax_salary.php`;
const PRESELECT_EMP_ID = <?= json_encode((string)$preselect_emp_id) ?>;

const MONTHS = ['','Jan','Feb','Mar','Apr','May','Jun',
                'Jul','Aug','Sep','Oct','Nov','Dec'];

/* ── Utilities ───────────────────────────────────────────────── */
const fmtMoney = n =>
  Number(n || 0).toLocaleString('en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

function esc(s) {
  return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function fmtDeductMonth(year, month) {
  return `${MONTHS[+month] || month} ${year}`;
}

/* ── Load advances ───────────────────────────────────────────── */
async function loadAdvances() {
  showTableLoading('advTbody', 8);
  document.getElementById('advSummary').style.display = 'none';

  const empId  = document.getElementById('fltEmployee').value;
  const year   = document.getElementById('fltYear').value;
  const month  = document.getElementById('fltMonth').value;
  const status = document.getElementById('fltStatus').value;

  const params = new URLSearchParams({ action: 'get_advances' });
  if (empId)  params.set('employee_id',  empId);
  if (year)   params.set('deduct_year',  year);
  if (month)  params.set('deduct_month', month);
  if (status) params.set('status',       status);

  const res   = await apiGet(`${AJAX}?${params}`);
  const tbody = document.getElementById('advTbody');

  if (!res.success) {
    tbody.innerHTML = `<tr><td colspan="8" class="text-center text-muted">Failed to load advances.</td></tr>`;
    return;
  }
  if (!res.data.length) {
    tbody.innerHTML = `<tr><td colspan="8" class="text-center text-muted">No advances found for the selected filters.</td></tr>`;
    return;
  }

  // Compute summary counts
  let pendingCount = 0, pendingAmt = 0, deductedCount = 0, deductedAmt = 0;
  res.data.forEach(a => {
    if (a.status === 'pending') { pendingCount++; pendingAmt  += parseFloat(a.amount); }
    else                        { deductedCount++; deductedAmt += parseFloat(a.amount); }
  });
  document.getElementById('sumPendingCount').textContent  = pendingCount;
  document.getElementById('sumPendingAmt').textContent    = fmtMoney(pendingAmt);
  document.getElementById('sumDeductedCount').textContent = deductedCount;
  document.getElementById('sumDeductedAmt').textContent   = fmtMoney(deductedAmt);
  document.getElementById('sumTotalCount').textContent    = res.data.length;
  document.getElementById('sumTotalAmt').textContent      = fmtMoney(pendingAmt + deductedAmt);
  document.getElementById('advSummary').style.display     = '';

  tbody.innerHTML = res.data.map((a, i) => {
    const isPending = a.status === 'pending';
    const badge = isPending
      ? `<span class="badge badge-yellow">Pending</span>`
      : `<span class="badge badge-gray">Deducted</span>`;

    const empName = esc(a.full_name) +
      (a.designation ? ` <span class="text-muted" style="font-size:12px">· ${esc(a.designation)}</span>` : '');

    let btns = '';
    // Ledger link — always visible
    btns += `<a class="btn-icon btn-sm" title="View Ledger"
                href="${window.APP_BASE}/modules/salary/ledger.php?emp_id=${a.employee_id}"
                target="_blank">
               <svg class="icon icon-book-open icon-15" viewBox="0 0 24 24">
                 <use href="../../assets/icons/icons.svg#icon-book-open"></use>
               </svg>
             </a>`;
    <?php if (can('edit')): ?>
    if (isPending) {
      btns += `<button class="btn-icon btn-sm" title="Change Deduction Month"
                       data-adv-id="${a.id}"
                       data-adv-year="${a.deduct_year}"
                       data-adv-month="${a.deduct_month}"
                       data-adv-label="${esc(a.full_name + ' — ' + fmtMoney(a.amount))}"
                       onclick="openChgModalFromBtn(this)">
                 <svg class="icon icon-calendar icon-15" viewBox="0 0 24 24">
                   <use href="../../assets/icons/icons.svg#icon-calendar"></use>
                 </svg>
               </button>`;
    }
    <?php endif; ?>
    <?php if (can('delete')): ?>
    if (isPending) {
      btns += `<button class="btn-icon btn-sm btn-danger-ghost" title="Delete Advance"
                       data-adv-id="${a.id}"
                       data-adv-name="${esc(a.full_name)}"
                       onclick="doDeleteAdvanceFromBtn(this)">
                 <svg class="icon icon-trash-2 icon-15" viewBox="0 0 24 24">
                   <use href="../../assets/icons/icons.svg#icon-trash-2"></use>
                 </svg>
               </button>`;
    }
    <?php endif; ?>

    return `<tr>
      <td>${i + 1}</td>
      <td style="white-space:nowrap">${esc(a.given_date)}</td>
      <td>${empName}</td>
      <td class="text-right"><strong>${fmtMoney(a.amount)}</strong></td>
      <td style="white-space:nowrap">${fmtDeductMonth(a.deduct_year, a.deduct_month)}</td>
      <td>${a.note ? esc(a.note) : '<span class="text-muted">—</span>'}</td>
      <td>${badge}</td>
      <td><div style="display:flex;gap:4px;align-items:center">${btns || '<span class="text-muted">—</span>'}</div></td>
    </tr>`;
  }).join('');
}

/* ── Add Advance Modal ───────────────────────────────────────── */
function openAddModal() {
  document.getElementById('advEmployee').value    = PRESELECT_EMP_ID || '';
  document.getElementById('advGivenDate').valueAsDate = new Date();
  document.getElementById('advAmount').value      = '';
  document.getElementById('advNote').value        = '';

  // Default deduct to current month/year
  const now = new Date();
  document.getElementById('advDeductMonth').value = String(now.getMonth() + 1);
  document.getElementById('advDeductYear').value  = String(now.getFullYear());

  document.getElementById('advModal').style.display = '';
  document.getElementById('advEmployee').focus();
}

function closeAdvModal() {
  document.getElementById('advModal').style.display = 'none';
}

async function saveAdvance() {
  const employee_id  = document.getElementById('advEmployee').value;
  const given_date   = document.getElementById('advGivenDate').value;
  const amount       = document.getElementById('advAmount').value;
  const deduct_month = document.getElementById('advDeductMonth').value;
  const deduct_year  = document.getElementById('advDeductYear').value;
  const note         = document.getElementById('advNote').value.trim();

  if (!employee_id) { showToast('Please select an employee', 'error'); return; }
  if (!given_date)  { showToast('Date given is required', 'error');     return; }
  if (!amount || parseFloat(amount) <= 0) {
    showToast('Amount must be greater than zero', 'error');
    return;
  }

  const res = await apiPost(AJAX, {
    action: 'add_advance',
    employee_id, given_date, amount, deduct_month, deduct_year, note
  });

  if (res.success) {
    showToast('Advance recorded successfully', 'success');
    closeAdvModal();
    loadAdvances();
  } else {
    showToast(res.error || 'Save failed', 'error');
  }
}

/* ── Delete Advance ──────────────────────────────────────────── */
function openChgModalFromBtn(btn) {
  openChgModal(
    btn.dataset.advId,
    btn.dataset.advYear,
    btn.dataset.advMonth,
    btn.dataset.advLabel
  );
}

async function doDeleteAdvanceFromBtn(btn) {
  doDeleteAdvance(btn.dataset.advId, btn.dataset.advName);
}

async function doDeleteAdvance(id, empName) {
  if (!confirm(`Delete this advance for ${empName}?\n\nThis action cannot be undone.`)) return;

  const res = await apiPost(AJAX, { action: 'delete_advance', id });
  if (res.success) {
    showToast('Advance deleted', 'success');
    loadAdvances();
  } else {
    showToast(res.error || 'Delete failed', 'error');
  }
}

/* ── Change Deduction Month Modal ────────────────────────────── */
function openChgModal(id, currentYear, currentMonth, label) {
  document.getElementById('chgAdvId').value        = id;
  document.getElementById('chgAdvInfo').textContent = label;
  document.getElementById('chgDeductMonth').value  = String(currentMonth);
  document.getElementById('chgDeductYear').value   = String(currentYear);
  document.getElementById('chgMonthModal').style.display = '';
}

function closeChgModal() {
  document.getElementById('chgMonthModal').style.display = 'none';
}

async function saveChgMonth() {
  const id           = document.getElementById('chgAdvId').value;
  const deduct_year  = document.getElementById('chgDeductYear').value;
  const deduct_month = document.getElementById('chgDeductMonth').value;

  const res = await apiPost(AJAX, {
    action: 'change_deduct_month', id, deduct_year, deduct_month
  });

  if (res.success) {
    showToast('Deduction month updated', 'success');
    closeChgModal();
    loadAdvances();
  } else {
    showToast(res.error || 'Update failed', 'error');
  }
}

/* ── Event wiring ────────────────────────────────────────────── */
document.addEventListener('DOMContentLoaded', () => {
  loadAdvances();

  // Add modal
  document.getElementById('btnAddAdvance')?.addEventListener('click', openAddModal);
  document.getElementById('advModalClose').addEventListener('click', closeAdvModal);
  document.getElementById('advModalCancel').addEventListener('click', closeAdvModal);
  document.getElementById('btnSaveAdvance').addEventListener('click', saveAdvance);
  document.getElementById('advModal').addEventListener('click', e => {
    if (e.target === e.currentTarget) closeAdvModal();
  });

  // Change-month modal
  document.getElementById('chgModalClose').addEventListener('click', closeChgModal);
  document.getElementById('chgModalCancel').addEventListener('click', closeChgModal);
  document.getElementById('btnSaveChgMonth').addEventListener('click', saveChgMonth);
  document.getElementById('chgMonthModal').addEventListener('click', e => {
    if (e.target === e.currentTarget) closeChgModal();
  });

  // Filters
  document.getElementById('btnRefreshAdv').addEventListener('click', loadAdvances);
  document.getElementById('fltEmployee').addEventListener('change', loadAdvances);
  document.getElementById('fltYear').addEventListener('change', loadAdvances);
  document.getElementById('fltMonth').addEventListener('change', loadAdvances);
  document.getElementById('fltStatus').addEventListener('change', loadAdvances);
});
</script>
<?php include_layout_footer_close(); ?>