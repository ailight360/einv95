<?php
// modules/salary/monthly.php — Phase 3: Monthly Salary Processing
// HR Plan: Step 3 — status labels, Save All as Draft, bonus toggle, active key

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
$GLOBALS['breadcrumb_page']  = 'Monthly Salary';
include_layout_header('Monthly Salary', 'salary_monthly');
?>

<!-- ── Page header ───────────────────────────────────────────── -->
<div class="page-header">
  <div>
    <h2 class="page-title">Monthly Salary</h2>
    <p class="page-subtitle">Enter attendance and process payroll for a selected month</p>
  </div>
  <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
    <!-- Save All as Draft — editor/admin, any unsaved rows -->
    <button class="btn btn-ghost" id="btnSaveAllDraft" style="display:none">
      <svg class="icon icon-save icon-16" viewBox="0 0 24 24">
        <use href="../../assets/icons/icons.svg#icon-save"></use>
      </svg>
      Save All as Draft
    </button>
    <!-- Bonus toggle — always after month loaded -->
    <button class="btn btn-ghost" id="btnToggleBonus" style="display:none">
      + Bonus
    </button>
    <?php if (is_admin()): ?>
    <button class="btn btn-ghost" id="btnUnlockAll" style="display:none">
      <svg class="icon icon-lock icon-16" viewBox="0 0 24 24">
        <use href="../../assets/icons/icons.svg#icon-lock"></use>
      </svg>
      Unlock All
    </button>
    <button class="btn btn-secondary" id="btnApproveAll" style="display:none">
      <svg class="icon icon-check-circle icon-16" viewBox="0 0 24 24">
        <use href="../../assets/icons/icons.svg#icon-check-circle"></use>
      </svg>
      Approve All
    </button>
    <button class="btn btn-primary" id="btnSaveAll" style="display:none">
      <svg class="icon icon-play icon-16" viewBox="0 0 24 24">
        <use href="../../assets/icons/icons.svg#icon-play"></use>
      </svg>
      Save All
    </button>
    <?php endif; ?>
    <a class="btn btn-ghost" id="btnPrintSheet" style="display:none" target="_blank">
      <svg class="icon icon-printer icon-16" viewBox="0 0 24 24">
        <use href="../../assets/icons/icons.svg#icon-printer"></use>
      </svg>
      Print Sheet
    </a>
  </div>
</div>

<!-- ── Month / Year selector ─────────────────────────────────── -->
<div class="card mb-14">
  <div style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap">
    <div class="form-group" style="margin:0">
      <label class="form-label">Year</label>
      <select id="selYear" class="form-control" style="width:110px"></select>
    </div>
    <div class="form-group" style="margin:0">
      <label class="form-label">Month</label>
      <select id="selMonth" class="form-control" style="width:140px">
        <option value="1">January</option>
        <option value="2">February</option>
        <option value="3">March</option>
        <option value="4">April</option>
        <option value="5">May</option>
        <option value="6">June</option>
        <option value="7">July</option>
        <option value="8">August</option>
        <option value="9">September</option>
        <option value="10">October</option>
        <option value="11">November</option>
        <option value="12">December</option>
      </select>
    </div>
    <button class="btn btn-primary" id="btnLoadMonth">Load</button>
    <div id="monthSummary" style="margin-left:auto;font-size:13px;display:none">
      <!-- filled by JS -->
    </div>
  </div>
</div>

<!-- ── Monthly salary table ───────────────────────────────────── -->
<div id="monthTableWrap" style="display:none">
  <div class="table-shell">
    <div class="table-wrap">
      <table class="data-table" id="monthTable" style="font-size:13px">
        <thead>
          <tr>
            <th>#</th>
            <th>Employee</th>
            <th class="text-center" title="Total days in month">Days</th>
            <th class="text-center" title="Fridays (auto-counted)">Fri</th>
            <th class="text-center" title="Days worked">Work</th>
            <th class="text-center" title="Paid leave days">Leave</th>
            <th class="text-center" title="Unpaid absent days">Absent</th>
            <th class="text-center" title="Overtime hours">OT Hrs</th>
            <th class="bonus-col text-center" title="Bonus" style="display:none">Bonus</th>
            <th class="text-right"  title="Daily rate">Daily Rate</th>
            <th class="text-right"  title="Paid days × daily rate">Earned</th>
            <th class="text-right"  title="OT pay">OT Pay</th>
            <th class="text-right"  title="Gross pay">Gross</th>
            <th class="text-right"  title="Pending advances">Advance</th>
            <th class="text-right"  title="Due brought forward">Due B/F</th>
            <th class="text-right"  title="Net payable">Net Pay</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="monthTbody"></tbody>
        <tfoot id="monthTfoot"></tfoot>
      </table>
    </div>
  </div>
</div>

<div id="monthEmpty" class="card text-center text-muted" style="display:none;padding:40px 20px">
  No active employees found. Please add employees first.
</div>

<?php require_once '../../includes/footer.php'; include_layout_footer_assets(); ?>
<script>
/* ═══════════════════════════════════════════════════════════════
   monthly.php — HR Plan Phase 3
   Changes: status labels (saved/approved), Save All as Draft,
            bonus toggle + live recalc, active key = salary_monthly
═══════════════════════════════════════════════════════════════ */
const AJAX = `${window.APP_BASE}/modules/salary/ajax_salary.php`;

const MONTH_NAMES = ['','January','February','March','April','May','June',
                     'July','August','September','October','November','December'];

/* ── Utilities ───────────────────────────────────────────────── */
const fmtMoney = n =>
  Number(n || 0).toLocaleString('en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

function esc(s) {
  return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function statusBadge(status) {
  if (status === 'approved') return `<span class="badge badge-green">Approved</span>`;
  if (status === 'saved')    return `<span class="badge badge-blue">Saved</span>`;
  return `<span class="badge badge-gray">Draft</span>`;
}

/* ── Bonus column state ─────────────────────────────────────── */
let bonusVisible = false;

function setBonusVisible(v) {
  bonusVisible = v;
  const btnTxt = bonusVisible ? '− Bonus' : '+ Bonus';
  document.getElementById('btnToggleBonus').textContent = btnTxt;
  document.querySelectorAll('.bonus-col').forEach(el => {
    el.style.display = bonusVisible ? '' : 'none';
  });
  // Clear unsaved bonus inputs when hiding
  if (!bonusVisible) {
    monthRows.forEach((r, i) => {
      const locked = r.status === 'saved' || r.status === 'approved';
      if (!locked) {
        const el = document.getElementById(`bonus-${i}`);
        if (el) el.value = '';
      }
    });
  }
}

/* ── Populate year dropdown ──────────────────────────────────── */
(function initYearSelect() {
  const now  = new Date();
  const sel  = document.getElementById('selYear');
  const curY = now.getFullYear();
  for (let y = curY + 1; y >= curY - 3; y--) {
    const opt = document.createElement('option');
    opt.value = y;
    opt.textContent = y;
    if (y === curY) opt.selected = true;
    sel.appendChild(opt);
  }
  document.getElementById('selMonth').value = now.getMonth() + 1;
})();

/* ── State ───────────────────────────────────────────────────── */
let currentYear  = 0;
let currentMonth = 0;
let monthRows    = [];

/* ── Load month data ─────────────────────────────────────────── */
async function loadMonth() {
  const year  = parseInt(document.getElementById('selYear').value);
  const month = parseInt(document.getElementById('selMonth').value);
  currentYear  = year;
  currentMonth = month;

  document.getElementById('monthTableWrap').style.display = '';
  document.getElementById('monthEmpty').style.display     = 'none';
  showTableLoading('monthTbody', 18);
  document.getElementById('monthTfoot').innerHTML = '';
  document.getElementById('monthSummary').style.display    = 'none';
  document.getElementById('btnSaveAllDraft').style.display = 'none';
  document.getElementById('btnToggleBonus').style.display  = 'none';
  document.getElementById('btnSaveAll').style.display      = 'none';
  document.getElementById('btnApproveAll').style.display   = 'none';
  document.getElementById('btnUnlockAll').style.display    = 'none';
  document.getElementById('btnPrintSheet').style.display   = 'none';

  const res = await apiGet(`${AJAX}?action=get_month_data&sal_year=${year}&sal_month=${month}`);
  if (!res.success) {
    document.getElementById('monthTbody').innerHTML =
      `<tr><td colspan="18" class="text-center text-muted">Failed to load data.</td></tr>`;
    return;
  }

  monthRows = res.data || [];

  if (!monthRows.length) {
    document.getElementById('monthTableWrap').style.display = 'none';
    document.getElementById('monthEmpty').style.display     = '';
    return;
  }

  // Auto-show bonus column if any row already has bonus > 0
  const anyBonus = monthRows.some(r => parseFloat(r.bonus) > 0);
  setBonusVisible(anyBonus);

  renderMonthTable();
  updateHeaderButtons();
}

/* ── Render rows ─────────────────────────────────────────────── */
function renderMonthTable() {
  const tbody = document.getElementById('monthTbody');
  const tfoot = document.getElementById('monthTfoot');

  let totGross = 0, totAdv = 0, totDueBF = 0, totNet = 0;

  tbody.innerHTML = monthRows.map((r, i) => {
    const locked  = r.status === 'saved' || r.status === 'approved';
    const hasData = !!r.id;

    const daysWorked = hasData ? r.days_worked : '';
    const leaveDays  = hasData ? r.leave_days  : '';
    const absentDays = hasData ? r.absent_days : '';
    const otHours    = hasData ? r.ot_hours    : '';
    const bonusVal   = hasData ? (r.bonus ?? 0) : '';

    const fridayCount = r.friday_count;
    const monthDays   = r.month_days;
    const dailyRate   = parseFloat(r.daily_rate) || 0;

    const earned  = hasData ? fmtMoney(r.salary_earned)    : '—';
    const otPay   = hasData ? fmtMoney(r.ot_pay)           : '—';
    const gross   = hasData ? fmtMoney(r.gross_pay)        : '—';
    const advance = hasData ? fmtMoney(r.advance_deducted) : '—';
    const dueBF   = hasData ? fmtMoney(r.due_brought_fwd)  : '—';
    const net     = hasData ? fmtMoney(r.net_pay)          : '—';

    if (hasData) {
      totGross += parseFloat(r.gross_pay)        || 0;
      totAdv   += parseFloat(r.advance_deducted) || 0;
      totDueBF += parseFloat(r.due_brought_fwd)  || 0;
      totNet   += parseFloat(r.net_pay)          || 0;
    }

    const inputAttr = locked ? 'disabled' : '';
    const rowStyle  = !hasData ? '' : (r.status === 'approved' ? 'background:var(--surface-2)' : '');
    const isAdmin   = window.APP_ROLE === 'admin';
    const bonusDisp = bonusVisible ? '' : 'display:none';

    // Action buttons
    let btns = '';
    if (!locked) {
      // Save Draft button (editor/admin)
      btns = `<button class="btn btn-sm btn-ghost" onclick="saveRowDraft(${i})" title="Save Draft">
                <svg class="icon icon-edit icon-14" viewBox="0 0 24 24">
                  <use href="../../assets/icons/icons.svg#icon-edit"></use>
                </svg>
              </button>`;
      if (isAdmin && hasData && r.status === 'draft') {
        // Save (lock) button
        btns += ` <button class="btn btn-sm btn-primary" onclick="saveRow(${i})" title="Save (lock)">
                    <svg class="icon icon-save icon-14" viewBox="0 0 24 24">
                      <use href="../../assets/icons/icons.svg#icon-save"></use>
                    </svg>
                  </button>`;
      }
    } else if (isAdmin) {
      if (r.status === 'saved') {
        btns  = `<button class="btn btn-sm btn-ghost" onclick="unlockRow(${i})" title="Unlock">
                   <svg class="icon icon-lock icon-14" viewBox="0 0 24 24">
                     <use href="../../assets/icons/icons.svg#icon-lock"></use>
                   </svg>
                 </button>`;
        btns += ` <button class="btn btn-sm btn-secondary" onclick="approveRow(${i})" title="Approve">
                    <svg class="icon icon-check-circle icon-14" viewBox="0 0 24 24">
                      <use href="../../assets/icons/icons.svg#icon-check-circle"></use>
                    </svg>
                  </button>`;
      } else if (r.status === 'approved') {
        btns = `<button class="btn btn-sm btn-ghost" onclick="unlockRow(${i})" title="Unlock (admin)">
                  <svg class="icon icon-lock icon-14" viewBox="0 0 24 24">
                    <use href="../../assets/icons/icons.svg#icon-lock"></use>
                  </svg>
                </button>`;
      }
    }

    // Print slip (saved or approved)
    if (hasData && (r.status === 'saved' || r.status === 'approved')) {
      btns += ` <a class="btn btn-sm btn-ghost" title="Print slip"
                   href="${window.APP_BASE}/modules/salary/print_slip.php?emp_id=${r.employee_id}&sal_year=${currentYear}&sal_month=${currentMonth}"
                   target="_blank">
                  <svg class="icon icon-printer icon-14" viewBox="0 0 24 24">
                    <use href="../../assets/icons/icons.svg#icon-printer"></use>
                  </svg>
                </a>`;
    }

    return `<tr id="mrow-${i}" style="${rowStyle}">
      <td>${i + 1}</td>
      <td>
        <strong>${esc(r.full_name)}</strong>
        ${r.designation ? `<br><span class="text-muted" style="font-size:11px">${esc(r.designation)}</span>` : ''}
        <br><span class="text-muted" style="font-size:11px">${esc(r.emp_code)}</span>
      </td>
      <td class="text-center">${monthDays}</td>
      <td class="text-center">${fridayCount}</td>
      <td class="text-center">
        <input type="number" id="work-${i}" class="form-control form-control-sm text-center"
               min="0" max="${monthDays}" step="1"
               value="${daysWorked}" ${inputAttr} style="width:56px"
               oninput="liveCalc(${i})">
      </td>
      <td class="text-center">
        <input type="number" id="leave-${i}" class="form-control form-control-sm text-center"
               min="0" max="${monthDays}" step="1"
               value="${leaveDays}" ${inputAttr} style="width:56px"
               oninput="liveCalc(${i})">
      </td>
      <td class="text-center">
        <input type="number" id="absent-${i}" class="form-control form-control-sm text-center"
               min="0" max="${monthDays}" step="1"
               value="${absentDays}" ${inputAttr} style="width:56px"
               oninput="liveCalc(${i})">
      </td>
      <td class="text-center">
        <input type="number" id="ot-${i}" class="form-control form-control-sm text-center"
               min="0" step="0.5"
               value="${otHours}" ${inputAttr} style="width:60px"
               oninput="liveCalc(${i})">
      </td>
      <td class="bonus-col text-center" style="${bonusDisp}">
        <input type="number" id="bonus-${i}" class="form-control form-control-sm text-center"
               min="0" step="0.01"
               value="${bonusVal}" ${inputAttr} style="width:80px"
               oninput="liveCalc(${i})">
      </td>
      <td class="text-right" id="rate-${i}">${fmtMoney(dailyRate)}</td>
      <td class="text-right" id="earned-${i}">${earned}</td>
      <td class="text-right" id="otpay-${i}">${otPay}</td>
      <td class="text-right" id="gross-${i}" style="font-weight:600">${gross}</td>
      <td class="text-right" id="adv-${i}">${advance}</td>
      <td class="text-right" id="duebf-${i}">${dueBF}</td>
      <td class="text-right" id="net-${i}"
          style="font-weight:700;color:var(--accent)">${net}</td>
      <td id="status-${i}">${statusBadge(r.status || 'draft')}</td>
      <td id="btns-${i}"><div style="display:flex;gap:4px;align-items:center">${btns}</div></td>
    </tr>`;
  }).join('');

  // Footer totals
  const colSpan = bonusVisible ? 12 : 11;
  tfoot.innerHTML = `
    <tr style="font-weight:700;border-top:2px solid var(--border);background:var(--surface-2)">
      <td colspan="${colSpan}" class="text-right" style="padding-right:12px">TOTAL</td>
      <td class="text-right">${fmtMoney(totGross)}</td>
      <td class="text-right">${fmtMoney(totAdv)}</td>
      <td class="text-right">${fmtMoney(totDueBF)}</td>
      <td class="text-right" style="color:var(--accent)">${fmtMoney(totNet)}</td>
      <td colspan="2"></td>
    </tr>`;

  // Summary bar
  const total   = monthRows.length;
  const drafted = monthRows.filter(r => r.status === 'draft').length;
  const saved   = monthRows.filter(r => r.status === 'saved').length;
  const appr    = monthRows.filter(r => r.status === 'approved').length;
  const noData  = monthRows.filter(r => !r.id).length;

  document.getElementById('monthSummary').innerHTML =
    `<span class="badge badge-gray">${noData} not entered</span> &nbsp;
     <span class="badge badge-gray">${drafted} draft</span> &nbsp;
     <span class="badge badge-blue">${saved} saved</span> &nbsp;
     <span class="badge badge-green">${appr} approved</span>`;
  document.getElementById('monthSummary').style.display = '';

  document.getElementById('btnPrintSheet').href =
    `${window.APP_BASE}/modules/salary/print_sheet.php?sal_year=${currentYear}&sal_month=${currentMonth}`;
  document.getElementById('btnPrintSheet').style.display = '';
  document.getElementById('btnToggleBonus').style.display = '';
}

/* ── Live row calculation ────────────────────────────────────── */
function liveCalc(i) {
  const r         = monthRows[i];
  const monthDays = r.month_days;
  const fridays   = r.friday_count;
  const shiftHrs  = parseFloat(r.shift_hours) || 12;

  const work   = parseInt(document.getElementById(`work-${i}`).value)   || 0;
  const leave  = parseInt(document.getElementById(`leave-${i}`).value)  || 0;
  const absent = parseInt(document.getElementById(`absent-${i}`).value) || 0;
  const otHrs  = parseFloat(document.getElementById(`ot-${i}`).value)   || 0;
  const bonus  = parseFloat(document.getElementById(`bonus-${i}`)?.value) || 0;

  const rowEl = document.getElementById(`mrow-${i}`);
  const sum = work + fridays + leave + absent;
  if (sum !== monthDays && (work || leave || absent)) {
    rowEl.style.background = 'rgba(220,38,38,.08)';
    rowEl.title = `Day totals must equal ${monthDays} (currently ${sum})`;
  } else {
    rowEl.style.background = '';
    rowEl.title = '';
  }

  const dailyRate    = parseFloat(r.daily_rate) || 0;
  const paidDays     = work + fridays + leave;
  const salaryEarned = paidDays * dailyRate;
  const otPay        = (otHrs / shiftHrs) * dailyRate;
  const gross        = salaryEarned + otPay + bonus;
  const pendingAdv   = parseFloat(r.pending_advance) || 0;
  const dueBF        = parseFloat(r.due_brought_fwd) || 0;
  const net          = gross - pendingAdv - dueBF;

  document.getElementById(`earned-${i}`).textContent = fmtMoney(salaryEarned);
  document.getElementById(`otpay-${i}`).textContent  = fmtMoney(otPay);
  document.getElementById(`gross-${i}`).textContent  = fmtMoney(gross);
  document.getElementById(`adv-${i}`).textContent    = fmtMoney(pendingAdv);
  document.getElementById(`duebf-${i}`).textContent  = fmtMoney(dueBF);
  document.getElementById(`net-${i}`).textContent    = fmtMoney(net);
}

/* ── Collect row fields into FormData ────────────────────────── */
function rowFormData(action, i) {
  const r  = monthRows[i];
  const fd = new FormData();
  fd.append('action',      action);
  fd.append('employee_id', r.employee_id);
  fd.append('sal_year',    currentYear);
  fd.append('sal_month',   currentMonth);
  fd.append('days_worked', document.getElementById(`work-${i}`).value   || 0);
  fd.append('leave_days',  document.getElementById(`leave-${i}`).value  || 0);
  fd.append('absent_days', document.getElementById(`absent-${i}`).value || 0);
  fd.append('ot_hours',    document.getElementById(`ot-${i}`).value     || 0);
  fd.append('bonus',       document.getElementById(`bonus-${i}`)?.value || 0);
  return fd;
}

/* ── Save single row as Draft ────────────────────────────────── */
async function saveRowDraft(i) {
  const r = monthRows[i];
  if (!validateRow(i)) return;
  const res = await csrfFetch(AJAX, rowFormData('save_month', i));
  if (!res.success) { showToast(res.error || 'Save failed', 'error'); return; }
  showToast(`${r.full_name} — draft saved`, 'success');
  await loadMonth();
}

/* ── Save (lock) single row — admin only ─────────────────────── */
async function saveRow(i) {
  const r = monthRows[i];
  if (!confirm(`Save and lock ${r.full_name}'s salary? This cannot be undone without Unlock.`)) return;
  if (!validateRow(i)) return;
  const res = await csrfFetch(AJAX, rowFormData('process_month', i));
  if (!res.success) { showToast(res.error || 'Save failed', 'error'); return; }
  showToast(`${r.full_name} — saved & locked`, 'success');
  await loadMonth();
}

/* ── Approve single row — admin only ─────────────────────────── */
async function approveRow(i) {
  const r = monthRows[i];
  if (!confirm(`Approve salary for ${r.full_name}?`)) return;
  const fd = new FormData();
  fd.append('action',      'mark_paid');
  fd.append('employee_id', r.employee_id);
  fd.append('sal_year',    currentYear);
  fd.append('sal_month',   currentMonth);
  const res = await csrfFetch(AJAX, fd);
  if (!res.success) { showToast(res.error || 'Failed', 'error'); return; }
  showToast(`${r.full_name} — approved`, 'success');
  await loadMonth();
}

/* ── Unlock single row — admin only ──────────────────────────── */
async function unlockRow(i) {
  const r = monthRows[i];
  if (!confirm(`Unlock ${r.full_name}'s ${MONTH_NAMES[currentMonth]} ${currentYear} record?`)) return;
  const fd = new FormData();
  fd.append('action',      'unlock_month');
  fd.append('employee_id', r.employee_id);
  fd.append('sal_year',    currentYear);
  fd.append('sal_month',   currentMonth);
  const res = await csrfFetch(AJAX, fd);
  if (!res.success) { showToast(res.error || 'Unlock failed', 'error'); return; }
  showToast(`${r.full_name} — unlocked`, 'success');
  await loadMonth();
}

/* ── Save All as Draft ───────────────────────────────────────── */
async function saveAllDraft() {
  // Skip rows already saved or approved
  const targets = monthRows
    .map((r, i) => ({ r, i }))
    .filter(({ r }) => r.status !== 'saved' && r.status !== 'approved');

  if (!targets.length) { showToast('No editable rows to save', 'info'); return; }

  let ok = 0, failed = 0;
  for (const { r, i } of targets) {
    if (!validateRowSilent(i)) { failed++; continue; }
    const res = await csrfFetch(AJAX, rowFormData('save_month', i));
    res.success ? ok++ : failed++;
  }
  showToast(`${ok} row${ok !== 1 ? 's' : ''} saved as draft${failed ? ' | ' + failed + ' failed' : ''}`,
            ok ? 'success' : 'error');
  await loadMonth();
}

/* ── Bulk Save All (admin) ───────────────────────────────────── */
async function saveAllRows() {
  const targets = monthRows.filter(r => r.status === 'draft' && r.id);
  if (!targets.length) { showToast('No draft records to save', 'info'); return; }
  if (!confirm(`Save and lock all ${targets.length} draft record(s)?`)) return;

  let ok = 0, failed = 0;
  for (let i = 0; i < monthRows.length; i++) {
    if (monthRows[i].status !== 'draft' || !monthRows[i].id) continue;
    const fd = new FormData();
    fd.append('action',      'process_month');
    fd.append('employee_id', monthRows[i].employee_id);
    fd.append('sal_year',    currentYear);
    fd.append('sal_month',   currentMonth);
    const res = await csrfFetch(AJAX, fd);
    res.success ? ok++ : failed++;
  }
  showToast(`Saved: ${ok}${failed ? ' | Failed: ' + failed : ''}`, ok ? 'success' : 'error');
  await loadMonth();
}

/* ── Bulk Approve All (admin) ────────────────────────────────── */
async function approveAllRows() {
  const targets = monthRows.filter(r => r.status === 'saved');
  if (!targets.length) { showToast('No saved records to approve', 'info'); return; }
  if (!confirm(`Approve all ${targets.length} saved record(s)?`)) return;

  let ok = 0, failed = 0;
  for (let i = 0; i < monthRows.length; i++) {
    if (monthRows[i].status !== 'saved') continue;
    const fd = new FormData();
    fd.append('action',      'mark_paid');
    fd.append('employee_id', monthRows[i].employee_id);
    fd.append('sal_year',    currentYear);
    fd.append('sal_month',   currentMonth);
    const res = await csrfFetch(AJAX, fd);
    res.success ? ok++ : failed++;
  }
  showToast(`Approved: ${ok}${failed ? ' | Failed: ' + failed : ''}`, ok ? 'success' : 'error');
  await loadMonth();
}

/* ── Bulk Unlock All (admin) ─────────────────────────────────── */
async function unlockAllRows() {
  const targets = monthRows.filter(r => r.status === 'saved' || r.status === 'approved');
  if (!targets.length) { showToast('No locked records to unlock', 'info'); return; }
  if (!confirm(`Unlock all ${targets.length} record(s)?`)) return;

  let ok = 0, failed = 0;
  for (let i = 0; i < monthRows.length; i++) {
    const s = monthRows[i].status;
    if (s !== 'saved' && s !== 'approved') continue;
    const fd = new FormData();
    fd.append('action',      'unlock_month');
    fd.append('employee_id', monthRows[i].employee_id);
    fd.append('sal_year',    currentYear);
    fd.append('sal_month',   currentMonth);
    const res = await csrfFetch(AJAX, fd);
    res.success ? ok++ : failed++;
  }
  showToast(`Unlocked: ${ok}${failed ? ' | Failed: ' + failed : ''}`, ok ? 'success' : 'error');
  await loadMonth();
}

/* ── Header button visibility ────────────────────────────────── */
function updateHeaderButtons() {
  const isAdmin = window.APP_ROLE === 'admin';

  // Save All as Draft: any row not yet saved/approved (editor+admin)
  const hasEditable = monthRows.some(r => r.status !== 'saved' && r.status !== 'approved');
  document.getElementById('btnSaveAllDraft').style.display = hasEditable ? '' : 'none';

  if (!isAdmin) return;

  const hasDraft   = monthRows.some(r => r.status === 'draft' && r.id);
  const hasSaved   = monthRows.some(r => r.status === 'saved');
  const hasLocked  = monthRows.some(r => r.status === 'saved' || r.status === 'approved');

  document.getElementById('btnSaveAll').style.display    = hasDraft  ? '' : 'none';
  document.getElementById('btnApproveAll').style.display = hasSaved  ? '' : 'none';
  document.getElementById('btnUnlockAll').style.display  = hasLocked ? '' : 'none';
}

/* ── Validation ──────────────────────────────────────────────── */
function validateRow(i) {
  if (!validateRowSilent(i)) {
    const r         = monthRows[i];
    const monthDays = r.month_days;
    const fridays   = r.friday_count;
    const work      = parseInt(document.getElementById(`work-${i}`).value)   || 0;
    const leave     = parseInt(document.getElementById(`leave-${i}`).value)  || 0;
    const absent    = parseInt(document.getElementById(`absent-${i}`).value) || 0;
    const sum       = work + fridays + leave + absent;
    showToast(`Day totals must equal ${monthDays} (currently ${sum})`, 'error');
    return false;
  }
  return true;
}

function validateRowSilent(i) {
  const r         = monthRows[i];
  const monthDays = r.month_days;
  const fridays   = r.friday_count;
  const work      = parseInt(document.getElementById(`work-${i}`).value)   || 0;
  const leave     = parseInt(document.getElementById(`leave-${i}`).value)  || 0;
  const absent    = parseInt(document.getElementById(`absent-${i}`).value) || 0;
  return (work + fridays + leave + absent) === monthDays;
}

/* ── Event wiring ────────────────────────────────────────────── */
document.addEventListener('DOMContentLoaded', () => {
  document.getElementById('btnLoadMonth').addEventListener('click', loadMonth);

  document.getElementById('btnSaveAllDraft')?.addEventListener('click', saveAllDraft);
  document.getElementById('btnSaveAll')?.addEventListener('click',      saveAllRows);
  document.getElementById('btnApproveAll')?.addEventListener('click',   approveAllRows);
  document.getElementById('btnUnlockAll')?.addEventListener('click',    unlockAllRows);

  document.getElementById('btnToggleBonus')?.addEventListener('click', () => {
    setBonusVisible(!bonusVisible);
  });

  // Auto-load current month on page load
  loadMonth();
});
</script>
<?php include_layout_footer_close(); ?>
