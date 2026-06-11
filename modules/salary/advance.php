<?php
// modules/salary/advance.php — Phase 4F: Salary Advance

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
$GLOBALS['breadcrumb_page']  = 'Salary Advance';
include_layout_header('Salary Advance', 'salary_advance');

// Pre-load employee list for filters
$employees = db()->query(
    "SELECT id, emp_code, full_name FROM employees WHERE is_active = 1 ORDER BY full_name ASC"
)->fetchAll();
?>

<!-- ═══════════════════════════════════════════════════════════════
     PAGE TOOLBAR
═══════════════════════════════════════════════════════════════ -->
<div class="page-toolbar">
  <div class="breadcrumb-bar">
    <nav class="breadcrumb">
      <a href="<?= BASE ?>/dashboard.php" class="breadcrumb-link">Dashboard</a>
      <span class="breadcrumb-sep">/</span>
      <span class="breadcrumb-link">Human Resources</span>
      <span class="breadcrumb-sep">/</span>
      <span class="breadcrumb-current">Salary Advance</span>
    </nav>
  </div>
  <div class="page-actions">
    <button type="button" id="btnExport" class="btn btn-primary btn-sm">
      <svg class="icon icon-download icon-16" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-download"></use></svg>
      Export CSV
    </button>
    <?php if (can('create')): ?>
    <button type="button" id="btnAddAdvance" class="btn btn-primary btn-sm">
      <svg class="icon icon-plus icon-16" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-plus"></use></svg>
      New Advance
    </button>
    <?php endif; ?>
  </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════
     FILTER STRIP
═══════════════════════════════════════════════════════════════ -->
<div class="filter-strip">
  <div class="search-bar" style="flex:1;max-width:280px">
    <svg class="icon icon-search" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-search"></use></svg>
    <input type="text" id="searchInput" placeholder="Search employee…">
  </div>
  <select id="filterEmployee" class="form-control" style="width:180px">
    <option value="">All Employees</option>
    <?php foreach ($employees as $e): ?>
    <option value="<?= $e['id'] ?>"><?= htmlspecialchars($e['full_name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select id="filterStatus" class="form-control" style="width:140px">
    <option value="">All Status</option>
    <option value="Pending">Pending</option>
    <option value="Approved">Approved</option>
    <option value="Recovered">Recovered</option>
  </select>
  <input type="date" id="filterFrom" class="form-control" style="width:140px" title="Date From">
  <span class="hint" style="padding:0 4px">–</span>
  <input type="date" id="filterTo" class="form-control" style="width:140px" title="Date To">
  <a href="#" id="btnClearFilters" class="reset-link" style="display:none">Reset</a>
</div>

<!-- ═══════════════════════════════════════════════════════════════
     SUMMARY STRIP
═══════════════════════════════════════════════════════════════ -->
<div class="summary-strip" id="summaryStrip" style="display:none">
  <div class="stat-mini">
    <span class="stat-mini-val" id="smTotalAdvances">0.00</span>
    <span class="stat-mini-label">Total Advances</span>
  </div>
  <div class="stat-mini">
    <span class="stat-mini-val" id="smTotalRecovered">0.00</span>
    <span class="stat-mini-label">Total Recovered</span>
  </div>
  <div class="stat-mini">
    <span class="stat-mini-val" id="smOutstanding">0.00</span>
    <span class="stat-mini-label">Outstanding</span>
  </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════
     TABLE SHELL
═══════════════════════════════════════════════════════════════ -->
<div class="table-shell">
  <div class="table-wrap">
    <table class="data-table" id="advanceTable">
      <thead>
        <tr>
          <th class="sortable-th" data-col="id">#<span class="sort-indicator"></span></th>
          <th class="sortable-th" data-col="date">Date<span class="sort-indicator"></span></th>
          <th class="sortable-th" data-col="employee_name">Employee<span class="sort-indicator"></span></th>
          <th class="sortable-th" data-col="amount">Amount<span class="sort-indicator"></span></th>
          <th class="sortable-th" data-col="reason">Reason<span class="sort-indicator"></span></th>
          <th class="sortable-th" data-col="status">Status<span class="sort-indicator"></span></th>
          <th class="sortable-th" data-col="recovered">Recovered<span class="sort-indicator"></span></th>
          <th class="sortable-th" data-col="balance">Balance<span class="sort-indicator"></span></th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="advanceTableBody">
        <tr><td colspan="9" class="empty-cell2">Loading advances…</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Add/Edit Modal (preserved from original) -->
<div class="modal-backdrop" id="advanceModal" style="display:none">
  <div class="modal-lg">
    <div class="modal-header">
      <h3 id="modalTitle">New Advance</h3>
      <button class="btn-icon" onclick="closeAdvanceModal()">&times;</button>
    </div>
    <div class="modal-body">
      <form id="advanceForm">
        <input type="hidden" id="advId" name="id">
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Employee <span class="req">*</span></label>
            <select id="advEmployee" name="employee_id" class="form-control" required>
              <option value="">Select Employee</option>
              <?php foreach ($employees as $e): ?>
              <option value="<?= $e['id'] ?>"><?= htmlspecialchars($e['full_name']) ?> (<?= htmlspecialchars($e['emp_code']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Date <span class="req">*</span></label>
            <input type="date" id="advDate" name="date" class="form-control" required>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Amount <span class="req">*</span></label>
            <input type="number" step="0.01" id="advAmount" name="amount" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">Reason <span class="req">*</span></label>
            <input type="text" id="advReason" name="reason" class="form-control" required>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Recovery Month</label>
            <select id="advRecoveryMonth" name="recovery_month" class="form-control">
              <option value="">Same month</option>
              <?php for($m=1;$m<=12;$m++): ?>
              <option value="<?= $m ?>"><?= date('F', mktime(0,0,0,$m,1)) ?></option>
              <?php endfor; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Recovery Year</label>
            <select id="advRecoveryYear" name="recovery_year" class="form-control">
              <option value="">Same year</option>
              <?php $yr=date('Y'); for($y=$yr-1;$y<=$yr+2;$y++): ?>
              <option value="<?= $y ?>"><?= $y ?></option>
              <?php endfor; ?>
            </select>
          </div>
        </div>
      </form>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-ghost" onclick="closeAdvanceModal()">Cancel</button>
      <button type="button" class="btn btn-primary" id="btnSaveAdvance">Save Advance</button>
    </div>
  </div>
</div>

<script>
// URL State Management
const urlState = {
  read() {
    const p = new URLSearchParams(window.location.search);
    return {
      search: p.get('q') || '',
      employee_id: p.get('employee') || '',
      status: p.get('status') || '',
      from: p.get('from') || '',
      to: p.get('to') || '',
      sort_col: p.get('sort') || 'date',
      sort_dir: p.get('dir') || 'DESC'
    };
  },
  push(state) {
    const p = new URLSearchParams();
    if (state.search) p.set('q', state.search);
    if (state.employee_id) p.set('employee', state.employee_id);
    if (state.status) p.set('status', state.status);
    if (state.from) p.set('from', state.from);
    if (state.to) p.set('to', state.to);
    if (state.sort_col && state.sort_col !== 'date') p.set('sort', state.sort_col);
    if (state.sort_dir && state.sort_dir !== 'DESC') p.set('dir', state.sort_dir);
    const url = p.toString() ? '?' + p.toString() : window.location.pathname;
    history.pushState({}, '', url);
  }
};

let currentState = {};
const MODULE_KEY = 'erp_sort_advance';

function loadTable(page=1) {
  const state = urlState.read();
  currentState = state;
  
  const tbody = document.getElementById('advanceTableBody');
  const colCount = 9;
  showTableLoading(tbody.id, colCount);
  
  const params = new URLSearchParams({
    action: 'list',
    page: page,
    search: state.search,
    employee_id: state.employee_id,
    status: state.status,
    from: state.from,
    to: state.to,
    sort_col: state.sort_col,
    sort_dir: state.sort_dir
  });
  
  fetch('ajax_salary.php?' + params)
    .then(r => r.json())
    .then(data => {
      if (!data.success) {
        tbody.innerHTML = `<tr><td colspan="${colCount}" class="empty-cell2">Error loading advances</td></tr>`;
        return;
      }
      
      // Update summary strip
      if (data.summary) {
        document.getElementById('smTotalAdvances').textContent = formatMoney(data.summary.total_advances);
        document.getElementById('smTotalRecovered').textContent = formatMoney(data.summary.total_recovered);
        document.getElementById('smOutstanding').textContent = formatMoney(data.summary.outstanding);
        document.getElementById('summaryStrip').style.display = 'flex';
      }
      
      if (!data.rows || data.rows.length === 0) {
        tbody.innerHTML = `<tr><td colspan="${colCount}" class="empty-cell2">No advances found</td></tr>`;
        return;
      }
      
      let html = '';
      data.rows.forEach((row, idx) => {
        const statusClass = row.status === 'Pending' ? 'badge-muted' : 
                           row.status === 'Approved' ? 'badge-info' : 'badge-success';
        html += `<tr>
          <td>${(page-1)*20 + idx + 1}</td>
          <td class="mono">${formatDate(row.date)}</td>
          <td>${escapeHtml(row.employee_name)}</td>
          <td class="mono" style="text-align:right">${formatMoney(row.amount)}</td>
          <td>${escapeHtml(row.reason)}</td>
          <td><span class="badge ${statusClass}">${row.status}</span></td>
          <td class="mono" style="text-align:right">${formatMoney(row.recovered)}</td>
          <td class="mono" style="text-align:right">${formatMoney(row.balance)}</td>
          <td>
            <button class="btn-icon btn-sm" onclick="editAdvance(${row.id})" title="Edit">
              <svg class="icon icon-edit icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg>
            </button>
            ${row.status === 'Pending' ? `
            <button class="btn-icon btn-sm c-danger" onclick="deleteAdvance(${row.id})" title="Delete">
              <svg class="icon icon-trash-2 icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash-2"></use></svg>
            </button>` : ''}
          </td>
        </tr>`;
      });
      tbody.innerHTML = html;
    })
    .catch(err => {
      console.error(err);
      tbody.innerHTML = `<tr><td colspan="${colCount}" class="empty-cell2">Error loading advances</td></tr>`;
    });
}

function showTableLoading(tbodyId, colCount) {
  document.getElementById(tbodyId).innerHTML = `<tr><td colspan="${colCount}" class="empty-cell2">Loading…</td></tr>`;
}

function formatDate(d) {
  if (!d) return '';
  const dt = new Date(d);
  return dt.toLocaleDateString('en-GB', {day:'2-digit', month:'short', year:'numeric'});
}

function formatMoney(n) {
  return parseFloat(n||0).toFixed(2);
}

function escapeHtml(s) {
  return (s||'').toString().replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}

function openAdvanceModal(id=null) {
  document.getElementById('advanceForm').reset();
  document.getElementById('advId').value = '';
  document.getElementById('modalTitle').textContent = id ? 'Edit Advance' : 'New Advance';
  if (id) {
    // Load advance data
    fetch(`ajax_salary.php?action=get&id=${id}`)
      .then(r => r.json())
      .then(data => {
        if (data.row) {
          const row = data.row;
          document.getElementById('advEmployee').value = row.employee_id;
          document.getElementById('advDate').value = row.date;
          document.getElementById('advAmount').value = row.amount;
          document.getElementById('advReason').value = row.reason;
        }
      });
  }
  document.getElementById('advanceModal').style.display = 'flex';
}

function closeAdvanceModal() {
  document.getElementById('advanceModal').style.display = 'none';
}

function editAdvance(id) {
  openAdvanceModal(id);
}

function deleteAdvance(id) {
  if (!confirm('Delete this advance?')) return;
  const fd = new FormData();
  fd.append('action', 'delete');
  fd.append('id', id);
  fetch('ajax_salary.php', {method:'POST', body:fd})
    .then(r => r.json())
    .then(data => {
      if (data.success) loadTable(1);
      else alert(data.message || 'Delete failed');
    });
}

document.getElementById('btnAddAdvance')?.addEventListener('click', () => openAdvanceModal());
document.getElementById('btnSaveAdvance')?.addEventListener('click', () => {
  const fd = new FormData(document.getElementById('advanceForm'));
  const id = document.getElementById('advId').value;
  fd.append('action', id ? 'update' : 'save');
  fetch('ajax_salary.php', {method:'POST', body:fd})
    .then(r => r.json())
    .then(data => {
      if (data.success) {
        closeAdvanceModal();
        loadTable(1);
      } else {
        alert(data.message || 'Save failed');
      }
    });
});

document.getElementById('btnExport')?.addEventListener('click', () => {
  const state = urlState.read();
  const params = new URLSearchParams({
    action: 'export_csv',
    search: state.search,
    employee_id: state.employee_id,
    status: state.status,
    from: state.from,
    to: state.to,
    sort_col: state.sort_col,
    sort_dir: state.sort_dir
  });
  window.location.href = 'ajax_salary.php?' + params;
});

// Filter event handlers
['searchInput', 'filterEmployee', 'filterStatus', 'filterFrom', 'filterTo'].forEach(id => {
  document.getElementById(id)?.addEventListener('change', () => {
    const state = {
      search: document.getElementById('searchInput').value,
      employee_id: document.getElementById('filterEmployee').value,
      status: document.getElementById('filterStatus').value,
      from: document.getElementById('filterFrom').value,
      to: document.getElementById('filterTo').value,
      sort_col: currentState.sort_col || 'date',
      sort_dir: currentState.sort_dir || 'DESC'
    };
    urlState.push(state);
    checkResetVisibility();
    loadTable(1);
  });
});

document.getElementById('btnClearFilters')?.addEventListener('click', (e) => {
  e.preventDefault();
  ['searchInput', 'filterEmployee', 'filterStatus', 'filterFrom', 'filterTo'].forEach(id => {
    const el = document.getElementById(id);
    if (el) el.value = '';
  });
  const state = {search:'', employee_id:'', status:'', from:'', to:'', sort_col:'date', sort_dir:'DESC'};
  urlState.push(state);
  checkResetVisibility();
  loadTable(1);
});

function checkResetVisibility() {
  const state = urlState.read();
  const hasFilter = state.search || state.employee_id || state.status || state.from || state.to;
  document.getElementById('btnClearFilters').style.display = hasFilter ? 'inline-block' : 'none';
}

// Sortable headers
document.querySelectorAll('.sortable-th').forEach(th => {
  th.addEventListener('click', () => {
    const col = th.dataset.col;
    let dir = 'ASC';
    if (currentState.sort_col === col && currentState.sort_dir === 'ASC') dir = 'DESC';
    const state = {
      ...urlState.read(),
      sort_col: col,
      sort_dir: dir
    };
    urlState.push(state);
    localStorage.setItem(MODULE_KEY, JSON.stringify({col, dir}));
    loadTable(1);
  });
});

// Restore sort from localStorage
const savedSort = localStorage.getItem(MODULE_KEY);
if (savedSort) {
  try {
    const s = JSON.parse(savedSort);
    if (s.col && s.dir) {
      currentState.sort_col = s.col;
      currentState.sort_dir = s.dir;
    }
  } catch(e){}
}

// Initialize
checkResetVisibility();
loadTable(1);
</script>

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