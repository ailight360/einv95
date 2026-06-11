<?php
// modules/salary/ledger.php — HR Plan Step 6
// Changes: active key → salary_employees; status labels Saved/Approved;
//          bonus column (conditional); pending advances panel; add-advance btn

require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';
require_perm('view');

$emp_id = (int)($_GET['emp_id'] ?? 0);

if (!$emp_id) {
    http_response_code(400);
    // ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('salary')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('HR / Salary');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}
include_layout_header('Error', 'salary_employees');
    echo '<div style="padding:40px;text-align:center"><h2>Error</h2><p>Employee ID missing.</p>'
       . '<a href="employees.php" class="btn">← Back to Employees</a></div>';
    include_layout_footer();
    exit;
}

// ── Fetch employee ─────────────────────────────────────────
$empStmt = db()->prepare("
    SELECT e.*,
           sp.basic, sp.house_rent, sp.breakfast, sp.mobile AS mob_allow,
           sp.total_monthly, sp.effective_from
    FROM employees e
    LEFT JOIN salary_packages sp ON sp.id = (
        SELECT id FROM salary_packages
        WHERE employee_id = e.id
        ORDER BY effective_from DESC, id DESC
        LIMIT 1
    )
    WHERE e.id = ?
");
$empStmt->execute([$emp_id]);
$emp = $empStmt->fetch();

if (!$emp) {
    http_response_code(404);
    include_layout_header('Not Found', 'salary_employees');
    echo '<div style="padding:40px;text-align:center"><h2>Employee Not Found</h2>'
       . '<a href="employees.php" class="btn">← Back to Employees</a></div>';
    include_layout_footer();
    exit;
}

// ── Fetch all saved/approved salary months ─────────────────
$salStmt = db()->prepare("
    SELECT sm.*,
           sp.basic, sp.house_rent, sp.breakfast, sp.mobile AS mob_allow, sp.total_monthly
    FROM salary_months sm
    JOIN salary_packages sp ON sp.id = sm.package_id
    WHERE sm.employee_id = ?
      AND sm.status IN ('saved','approved')
    ORDER BY sm.sal_year ASC, sm.sal_month ASC
");
$salStmt->execute([$emp_id]);
$salRows = $salStmt->fetchAll();

// ── Check if any month has bonus > 0 ──────────────────────
$showBonusCol = false;
foreach ($salRows as $r) {
    if ((float)$r['bonus'] > 0) { $showBonusCol = true; break; }
}

// ── Fetch all advances ─────────────────────────────────────
$advStmt = db()->prepare("
    SELECT * FROM salary_advances
    WHERE employee_id = ?
    ORDER BY given_date ASC, id ASC
");
$advStmt->execute([$emp_id]);
$advRows = $advStmt->fetchAll();

// ── Pending advances (grouped by deduction month) ─────────
$pendingAdv = [];
foreach ($advRows as $a) {
    if ($a['status'] === 'pending') {
        $key = $a['deduct_year'] . '-' . str_pad($a['deduct_month'], 2, '0', STR_PAD_LEFT);
        $pendingAdv[$key]['year']   = $a['deduct_year'];
        $pendingAdv[$key]['month']  = $a['deduct_month'];
        $pendingAdv[$key]['total']  = ($pendingAdv[$key]['total'] ?? 0) + (float)$a['amount'];
        $pendingAdv[$key]['count']  = ($pendingAdv[$key]['count'] ?? 0) + 1;
    }
}
ksort($pendingAdv);
$pendingTotal = array_sum(array_column($pendingAdv, 'total'));

// ── Career totals ──────────────────────────────────────────
$careerGross   = 0;
$careerAdvance = 0;
$careerNet     = 0;
foreach ($salRows as $r) {
    $careerGross   += (float)$r['gross_pay'];
    $careerAdvance += (float)$r['advance_deducted'];
    $careerNet     += (float)$r['net_pay'];
}

$monthNames = ['','Jan','Feb','Mar','Apr','May','Jun',
               'Jul','Aug','Sep','Oct','Nov','Dec'];

// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Human Resources';
$GLOBALS['breadcrumb_page']  = 'Salary Ledger';
include_layout_header('Salary Ledger', 'salary_employees');
?>

<!-- ── Page header ─────────────────────────────────────────── -->
<div class="page-header">
  <div>
    <h2 class="page-title">Salary Ledger</h2>
    <p class="page-subtitle">Complete payment history for <?= htmlspecialchars($emp['full_name']) ?></p>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <?php if (can('create')): ?>
    <a href="advance.php?emp_id=<?= $emp_id ?>" class="btn btn-secondary">+ Add Advance</a>
    <?php endif; ?>
    <a href="monthly.php"   class="btn btn-ghost">← Monthly</a>
    <a href="employees.php" class="btn btn-ghost">← Employees</a>
  </div>
</div>

<!-- ── Employee info card ───────────────────────────────────── -->
<div class="card mb-14">
  <div style="display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap">
    <div style="width:52px;height:52px;border-radius:50%;background:var(--primary);
                display:flex;align-items:center;justify-content:center;
                color:#fff;font-size:20px;font-weight:700;flex-shrink:0">
      <?= mb_strtoupper(mb_substr($emp['full_name'], 0, 1, 'UTF-8'), 'UTF-8') ?>
    </div>
    <div style="flex:1;min-width:180px">
      <div style="font-size:18px;font-weight:700;margin-bottom:2px">
        <?= htmlspecialchars($emp['full_name']) ?>
        <?php if (!$emp['is_active']): ?>
          <span class="badge badge-gray" style="margin-left:8px;font-size:11px">Inactive</span>
        <?php endif; ?>
      </div>
      <div style="color:var(--text-muted);font-size:13px">
        <?= $emp['designation'] ? htmlspecialchars($emp['designation']) : '' ?>
        <?= $emp['emp_code'] ? ' &nbsp;·&nbsp; <span style="font-family:monospace">' . htmlspecialchars($emp['emp_code']) . '</span>' : '' ?>
        <?= $emp['mobile']   ? ' &nbsp;·&nbsp; ' . htmlspecialchars($emp['mobile'])   : '' ?>
        <?= $emp['join_date']? ' &nbsp;·&nbsp; Joined ' . htmlspecialchars($emp['join_date']) : '' ?>
      </div>
    </div>
    <?php if ($emp['total_monthly']): ?>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <div style="text-align:right">
        <div style="font-size:11px;color:var(--text-muted)">Current Package / Month</div>
        <div style="font-size:22px;font-weight:700;font-family:monospace;color:var(--primary)">
          <?= number_format((float)$emp['total_monthly'], 2) ?>
        </div>
        <div style="font-size:11px;color:var(--text-muted)">
          Effective <?= htmlspecialchars($emp['effective_from'] ?? '—') ?>
        </div>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- ── Career summary strip ─────────────────────────────────── -->
<?php if ($salRows): ?>
<div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:14px">
  <div class="card" style="flex:1;min-width:140px;padding:14px 18px">
    <div style="font-size:12px;color:var(--text-muted);margin-bottom:4px">Months Saved</div>
    <div style="font-size:22px;font-weight:700"><?= count($salRows) ?></div>
  </div>
  <div class="card" style="flex:1;min-width:140px;padding:14px 18px">
    <div style="font-size:12px;color:var(--text-muted);margin-bottom:4px">Total Gross</div>
    <div style="font-size:22px;font-weight:700;font-family:monospace"><?= number_format($careerGross, 2) ?></div>
  </div>
  <div class="card" style="flex:1;min-width:140px;padding:14px 18px">
    <div style="font-size:12px;color:var(--text-muted);margin-bottom:4px">Total Advances Deducted</div>
    <div style="font-size:22px;font-weight:700;font-family:monospace;color:var(--warning)"><?= number_format($careerAdvance, 2) ?></div>
  </div>
  <div class="card" style="flex:1;min-width:140px;padding:14px 18px">
    <div style="font-size:12px;color:var(--text-muted);margin-bottom:4px">Total Net Paid</div>
    <div style="font-size:22px;font-weight:700;font-family:monospace;color:var(--success)"><?= number_format($careerNet, 2) ?></div>
  </div>
</div>
<?php endif; ?>

<!-- ── Pending advances panel ───────────────────────────────── -->
<?php if ($pendingAdv): ?>
<div class="card mb-14" style="border-left:3px solid var(--warning)">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
    <h3 style="margin:0;font-size:14px;font-weight:600;color:var(--warning)">Pending Advances</h3>
    <span style="font-size:13px;font-family:monospace;font-weight:700;color:var(--warning)">
      Total: <?= number_format($pendingTotal, 2) ?>
    </span>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <?php foreach ($pendingAdv as $p): ?>
    <div style="border:.5px solid var(--border);border-radius:6px;padding:8px 12px;background:var(--surface-2)">
      <div style="font-size:11px;color:var(--text-muted)"><?= $monthNames[$p['month']] ?> <?= $p['year'] ?></div>
      <div style="font-weight:700;font-family:monospace"><?= number_format($p['total'], 2) ?></div>
      <div style="font-size:11px;color:var(--text-muted)"><?= $p['count'] ?> advance<?= $p['count'] > 1 ? 's' : '' ?></div>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<!-- ── Salary ledger table ──────────────────────────────────── -->
<div class="table-shell mb-14">
  <div style="padding:14px 18px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center">
    <h3 style="margin:0;font-size:15px;font-weight:600">Salary History</h3>
  </div>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>Month</th>
          <th class="text-right">Package</th>
          <th class="text-center">Days</th>
          <th class="text-center">Fri</th>
          <th class="text-center">Work</th>
          <th class="text-center">Leave</th>
          <th class="text-center">Absent</th>
          <th class="text-right">OT Hrs</th>
          <?php if ($showBonusCol): ?><th class="text-right">Bonus</th><?php endif; ?>
          <th class="text-right">Gross</th>
          <th class="text-right">Advance</th>
          <th class="text-right">Due B/F</th>
          <th class="text-right">Net Pay</th>
          <th class="text-right">Due C/F</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$salRows): ?>
        <tr>
          <td colspan="<?= $showBonusCol ? 16 : 15 ?>" class="text-center text-muted" style="padding:32px">
            No saved salary records found for this employee.
          </td>
        </tr>
        <?php else: ?>
        <?php foreach ($salRows as $r):
            $mLabel   = ($monthNames[$r['sal_month']] ?? $r['sal_month']) . ' ' . $r['sal_year'];
            $isApproved = $r['status'] === 'approved';
        ?>
        <tr>
          <td style="white-space:nowrap;font-weight:600"><?= htmlspecialchars($mLabel) ?></td>
          <td class="text-right" style="font-family:monospace"><?= number_format((float)$r['total_monthly'], 2) ?></td>
          <td class="text-center"><?= (int)$r['month_days'] ?></td>
          <td class="text-center"><?= (int)$r['friday_count'] ?></td>
          <td class="text-center"><?= (int)$r['days_worked'] ?></td>
          <td class="text-center"><?= (int)$r['leave_days'] ?></td>
          <td class="text-center"><?= (int)$r['absent_days'] ?></td>
          <td class="text-right" style="font-family:monospace">
            <?= (float)$r['ot_hours'] > 0
                ? rtrim(rtrim(number_format((float)$r['ot_hours'], 2), '0'), '.')
                : '<span class="text-muted">—</span>' ?>
          </td>
          <?php if ($showBonusCol): ?>
          <td class="text-right" style="font-family:monospace">
            <?= (float)$r['bonus'] > 0
                ? number_format((float)$r['bonus'], 2)
                : '<span class="text-muted">—</span>' ?>
          </td>
          <?php endif; ?>
          <td class="text-right" style="font-family:monospace;font-weight:600">
            <?= number_format((float)$r['gross_pay'], 2) ?>
          </td>
          <td class="text-right" style="font-family:monospace">
            <?= (float)$r['advance_deducted'] > 0
                ? '<span style="color:var(--warning)">' . number_format((float)$r['advance_deducted'], 2) . '</span>'
                : '<span class="text-muted">—</span>' ?>
          </td>
          <td class="text-right" style="font-family:monospace">
            <?= (float)$r['due_brought_fwd'] > 0
                ? '<span style="color:var(--warning)">' . number_format((float)$r['due_brought_fwd'], 2) . '</span>'
                : '<span class="text-muted">—</span>' ?>
          </td>
          <td class="text-right" style="font-family:monospace;font-weight:700;color:var(--success)">
            <?= number_format((float)$r['net_pay'], 2) ?>
          </td>
          <td class="text-right" style="font-family:monospace">
            <?= (float)$r['due_carried_fwd'] > 0
                ? '<span style="color:var(--danger)">' . number_format((float)$r['due_carried_fwd'], 2) . '</span>'
                : '<span class="text-muted">—</span>' ?>
          </td>
          <td>
            <?php if ($isApproved): ?>
              <span class="badge badge-green">Approved</span>
            <?php else: ?>
              <span class="badge badge-blue">Saved</span>
            <?php endif; ?>
          </td>
          <td style="white-space:nowrap">
            <a class="btn-icon btn-sm"
               title="Print Salary Slip"
               href="print_slip.php?emp_id=<?= $emp_id ?>&sal_year=<?= $r['sal_year'] ?>&sal_month=<?= $r['sal_month'] ?>"
               target="_blank">
              <svg class="icon icon-printer icon-15" viewBox="0 0 24 24">
                <use href="../../assets/icons/icons.svg#icon-printer"></use>
              </svg>
            </a>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ── Advance history table ────────────────────────────────── -->
<div class="table-shell">
  <div style="padding:14px 18px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center">
    <h3 style="margin:0;font-size:15px;font-weight:600">Advance History</h3>
    <span style="font-size:13px;color:var(--text-muted)"><?= count($advRows) ?> record<?= count($advRows) != 1 ? 's' : '' ?></span>
  </div>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>#</th>
          <th>Date Given</th>
          <th class="text-right">Amount</th>
          <th>Deduct Month</th>
          <th>Note</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$advRows): ?>
        <tr>
          <td colspan="6" class="text-center text-muted" style="padding:24px">No advances recorded for this employee.</td>
        </tr>
        <?php else: ?>
        <?php
        $advPendingTotal  = 0;
        $advDeductedTotal = 0;
        foreach ($advRows as $i => $a):
            if ($a['status'] === 'pending')  $advPendingTotal  += (float)$a['amount'];
            else                             $advDeductedTotal += (float)$a['amount'];
            $dLabel = ($monthNames[$a['deduct_month']] ?? $a['deduct_month']) . ' ' . $a['deduct_year'];
        ?>
        <tr>
          <td><?= $i + 1 ?></td>
          <td style="white-space:nowrap"><?= htmlspecialchars($a['given_date']) ?></td>
          <td class="text-right" style="font-family:monospace;font-weight:600">
            <?= number_format((float)$a['amount'], 2) ?>
          </td>
          <td style="white-space:nowrap"><?= htmlspecialchars($dLabel) ?></td>
          <td><?= $a['note'] ? htmlspecialchars($a['note']) : '<span class="text-muted">—</span>' ?></td>
          <td>
            <?php if ($a['status'] === 'pending'): ?>
              <span class="badge badge-yellow">Pending</span>
            <?php else: ?>
              <span class="badge badge-gray">Deducted</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <tr style="background:var(--table-stripe, #f9fafb)">
          <td colspan="2" style="text-align:right;color:var(--text-muted);font-size:12px;font-weight:600">TOTALS</td>
          <td class="text-right" style="font-family:monospace;font-weight:700">
            <?= number_format($advPendingTotal + $advDeductedTotal, 2) ?>
          </td>
          <td colspan="2"></td>
          <td style="font-size:12px;color:var(--text-muted)">
            Pending: <?= number_format($advPendingTotal, 2) ?> &nbsp;·&nbsp;
            Deducted: <?= number_format($advDeductedTotal, 2) ?>
          </td>
        </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once '../../includes/footer.php'; include_layout_footer_assets(); ?>
<script>/* ledger.php — no interactive JS needed; page is read-only */</script>
<?php include_layout_footer_close(); ?>
