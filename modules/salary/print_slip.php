<?php
// modules/salary/print_slip.php — Phase 5: Individual Salary Slip

require_once '../../includes/config.php';
require_once '../../includes/auth.php';
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('salary')) {
    http_response_code(404);
    header('Location: ' . APP_BASE . '/index.php');
    exit;
}

require_once '../../includes/print_shared.php';

// FIX: Require at minimum view permission
require_perm('view');

// ── Params (all cast — never trust raw strings) ──────────────
$emp_id    = (int)($_GET['emp_id']    ?? 0);
$sal_year  = (int)($_GET['sal_year']  ?? 0);
$sal_month = (int)($_GET['sal_month'] ?? 0);

if (!$emp_id || !$sal_year || !$sal_month)
    print_error('Missing parameters');

// ── Fetch salary record ────────────────────────────────────
// FIX: Only allow printing processed or paid records (not drafts)
$stmt = db()->prepare("
    SELECT sm.*,
           e.full_name, e.emp_code, e.designation, e.mobile AS emp_mobile,
           sp.basic, sp.house_rent, sp.breakfast, sp.mobile AS mob_allow
    FROM salary_months sm
    JOIN employees      e  ON e.id  = sm.employee_id
    JOIN salary_packages sp ON sp.id = sm.package_id
    WHERE sm.employee_id = ? AND sm.sal_year = ? AND sm.sal_month = ?
      AND sm.status IN ('saved','approved')
");
$stmt->execute([$emp_id, $sal_year, $sal_month]);
$row = $stmt->fetch();
if (!$row) print_error('Salary record not found or not yet processed');

// ── Company profile ────────────────────────────────────────
$profile    = db()->query('SELECT * FROM company_profile WHERE id=1')->fetch();
$themeColor = $profile['theme_color'] ?? '#0969da';

$co1 = [
    'name'    => $profile['company_name']    ?? '',
    'slogan'  => $profile['slogan']          ?? '',
    'logo'    => !empty($profile['logo'])    ? UPLOAD_URL . $profile['logo']   : '',
    'address' => $profile['address']         ?? '',
    'mobile'  => $profile['mobile']          ?? '',
    'color'   => $profile['theme_color']     ?? '#0969da',
];
$co2 = [
    'name'    => $profile['company_name_2']  ?? '',
    'slogan'  => $profile['slogan_2']        ?? '',
    'logo'    => !empty($profile['logo_2'])  ? UPLOAD_URL . $profile['logo_2'] : '',
    'address' => $profile['address']         ?? '',
    'mobile'  => $profile['mobile']          ?? '',
    'color'   => $profile['theme_color_2']   ?? '#7c3aed',
];
$footerAddr    = $profile['address'] ?? '';
$footerEmail   = $profile['email']   ?? '';
$footerMobile  = $profile['mobile']  ?? '';
$footerWebsite = $profile['website'] ?? '';

// ── Helpers ────────────────────────────────────────────────
$monthNames = ['','January','February','March','April','May','June',
               'July','August','September','October','November','December'];
$monthLabel = ($monthNames[$sal_month] ?? $sal_month) . ' ' . $sal_year;

function fmt(float $n): string {
    return number_format($n, 2);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Salary Slip — <?= htmlspecialchars($row['full_name']) ?> · <?= htmlspecialchars($monthLabel) ?></title>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/print-shared.css">
<?= print_root_css($themeColor) ?>
<style>
/* ── Salary slip: A5 portrait override ─────────────────── */
@page { size: A5 portrait; margin: 10mm 12mm 12mm; }

.page { width: 148mm; font-size: 8.5pt; }

/* ── Two-column grid ─────────────────────────────────────── */
.slip-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0;
  border: 1pt solid var(--rule);
  border-radius: 3pt;
  overflow: hidden;
  margin-bottom: 3mm;
}
.slip-col { padding: 3mm 4mm; }
.slip-col + .slip-col { border-left: 1pt solid var(--rule); }
.slip-col-header {
  background: var(--ink);
  color: #fff;
  padding: 2mm 4mm;
  font-size: 6pt;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: .1em;
  grid-column: span 1;
}
.slip-col-header.full { grid-column: span 2; }

/* ── Slip line rows ──────────────────────────────────────── */
.sl-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 2pt 0;
  border-bottom: .4pt solid var(--rule-lt);
  font-size: 8pt;
  line-height: 1.4;
}
.sl-row:last-child { border-bottom: none; }
.sl-lbl { color: var(--ink-mid); }
.sl-val { font-family: 'IBM Plex Mono', monospace; font-weight: 500; text-align: right; }
.sl-row.total-row { border-top: 1pt solid var(--rule); margin-top: 2pt; padding-top: 3pt; }
.sl-row.total-row .sl-lbl { font-weight: 700; color: var(--ink); }
.sl-row.total-row .sl-val  { font-weight: 700; }

/* ── Net pay band ────────────────────────────────────────── */
.net-band {
  background: var(--ink);
  color: #fff;
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 3mm 5mm;
  border-radius: 3pt;
  margin-bottom: 3mm;
}
.net-band .net-lbl { font-size: 8pt; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; }
.net-band .net-val { font-family: 'IBM Plex Mono', monospace; font-size: 16pt; font-weight: 700; }

/* ── Due carry-forward note ─────────────────────────────── */
.due-note {
  display: flex;
  justify-content: space-between;
  align-items: center;
  border: 1pt solid var(--red);
  background: var(--red-bg);
  border-radius: 3pt;
  padding: 2mm 4mm;
  font-size: 8pt;
  margin-bottom: 3mm;
  color: var(--red);
}

/* ── Employee info strip ─────────────────────────────────── */
.emp-strip {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 2mm;
  margin-bottom: 3mm;
}
.emp-chip {
  border: .5pt solid var(--rule);
  border-radius: 3pt;
  padding: 2mm 3mm;
  background: var(--bg);
}
.ec-lbl { font-size: 5.5pt; font-weight: 700; text-transform: uppercase; letter-spacing: .1em; color: var(--ink-light); margin-bottom: 1px; }
.ec-val { font-size: 8.5pt; font-weight: 600; }

@media print { .toolbar { display: none !important; } body { background: #fff; } }
@media screen { body { background: #e2e8f0; } .page { box-shadow: 0 2px 16px rgba(0,0,0,.14); padding: 5mm; margin: 0 auto 40px; } }
</style>
</head>
<body>

<!-- ── Screen toolbar ──────────────────────────────────────── -->
<div class="toolbar">
  <span class="tb-title">Salary Slip</span>
  <span class="tb-doc"><?= htmlspecialchars($row['full_name']) ?> · <?= htmlspecialchars($monthLabel) ?></span>
  <div class="tb-divider"></div>
  <span class="tb-lbl">Print As:</span>
  <div class="co-switch">
    <button id="coBtnCo1" class="active" onclick="switchCo(1)"><?= htmlspecialchars($co1['name'] ?: 'Company 1') ?></button>
    <button id="coBtnCo2"               onclick="switchCo(2)"><?= htmlspecialchars($co2['name'] ?: 'Company 2') ?></button>
  </div>
  <span class="tb-sep"></span>
  <button class="tb-btn tb-btn-ghost" onclick="goBack()" title="Go back">
    <svg class="icon icon-arrow-left icon-14" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-arrow-left"></use></svg> Back
  </button>
  <button class="tb-btn tb-btn-primary" onclick="window.print()" title="Print">
    <svg class="icon icon-print icon-14" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg> Print
  </button>
</div>

<!-- ── A5 page ─────────────────────────────────────────────── -->
<div class="page">

  <!-- Document header -->
  <div class="doc-header">
    <div class="brand-block">
      <img id="headerLogo" class="brand-logo" src="" alt="" style="display:none">
      <div>
        <div class="brand-name"   id="headerName"></div>
        <div class="brand-slogan" id="headerSlogan" style="display:none"></div>
      </div>
    </div>
    <div class="doc-meta">
      <div class="doc-label">Salary Slip</div>
      <div class="doc-number"><?= htmlspecialchars($monthLabel) ?></div>
      <div class="doc-dates">Printed: <strong><?= date('d M Y') ?></strong></div>
    </div>
  </div>

  <!-- Employee info strip -->
  <div class="emp-strip">
    <div class="emp-chip">
      <div class="ec-lbl">Employee</div>
      <div class="ec-val"><?= htmlspecialchars($row['full_name']) ?></div>
    </div>
    <div class="emp-chip">
      <div class="ec-lbl">Code</div>
      <div class="ec-val"><?= htmlspecialchars($row['emp_code'] ?: '—') ?></div>
    </div>
    <div class="emp-chip">
      <div class="ec-lbl">Designation</div>
      <div class="ec-val"><?= htmlspecialchars($row['designation'] ?: '—') ?></div>
    </div>
    <div class="emp-chip">
      <div class="ec-lbl">Mobile</div>
      <div class="ec-val"><?= htmlspecialchars($row['emp_mobile'] ?: '—') ?></div>
    </div>
  </div>

  <!-- Earnings + Attendance grid -->
  <div class="slip-grid">

    <!-- EARNINGS header -->
    <div class="slip-col-header">Earnings</div>
    <!-- ATTENDANCE header -->
    <div class="slip-col-header">Attendance</div>

    <!-- Left: earnings -->
    <div class="slip-col">
      <div class="sl-row">
        <span class="sl-lbl">Basic</span>
        <span class="sl-val"><?= fmt((float)$row['basic']) ?></span>
      </div>
      <div class="sl-row">
        <span class="sl-lbl">House Rent</span>
        <span class="sl-val"><?= fmt((float)$row['house_rent']) ?></span>
      </div>
      <div class="sl-row">
        <span class="sl-lbl">Breakfast</span>
        <span class="sl-val"><?= fmt((float)$row['breakfast']) ?></span>
      </div>
      <div class="sl-row">
        <span class="sl-lbl">Mobile Allow.</span>
        <span class="sl-val"><?= fmt((float)$row['mob_allow']) ?></span>
      </div>
      <?php if ((float)$row['ot_pay'] > 0): ?>
      <div class="sl-row">
        <span class="sl-lbl">Overtime Pay</span>
        <span class="sl-val"><?= fmt((float)$row['ot_pay']) ?></span>
      </div>
      <?php endif; ?>
      <?php if ((float)$row['bonus'] > 0): ?>
      <div class="sl-row">
        <span class="sl-lbl">Bonus</span>
        <span class="sl-val"><?= fmt((float)$row['bonus']) ?></span>
      </div>
      <?php endif; ?>
      <div class="sl-row total-row">
        <span class="sl-lbl">Gross Pay</span>
        <span class="sl-val"><?= fmt((float)$row['gross_pay']) ?></span>
      </div>
    </div>

    <!-- Right: attendance -->
    <div class="slip-col">
      <div class="sl-row">
        <span class="sl-lbl">Month Days</span>
        <span class="sl-val"><?= (int)$row['month_days'] ?></span>
      </div>
      <div class="sl-row">
        <span class="sl-lbl">Fridays (paid)</span>
        <span class="sl-val"><?= (int)$row['friday_count'] ?></span>
      </div>
      <div class="sl-row">
        <span class="sl-lbl">Days Worked</span>
        <span class="sl-val"><?= (int)$row['days_worked'] ?></span>
      </div>
      <div class="sl-row">
        <span class="sl-lbl">Leave (paid)</span>
        <span class="sl-val"><?= (int)$row['leave_days'] ?></span>
      </div>
      <div class="sl-row">
        <span class="sl-lbl">Absent (unpaid)</span>
        <span class="sl-val"><?= (int)$row['absent_days'] ?></span>
      </div>
      <div class="sl-row">
        <span class="sl-lbl">OT Hours</span>
        <span class="sl-val"><?= rtrim(rtrim(number_format((float)$row['ot_hours'], 2), '0'), '.') ?></span>
      </div>
      <div class="sl-row total-row">
        <span class="sl-lbl">Daily Rate</span>
        <span class="sl-val"><?= fmt((float)$row['daily_rate']) ?></span>
      </div>
    </div>

  </div><!-- /slip-grid -->

  <!-- Deductions grid -->
  <?php
  $totalDed = (float)$row['advance_deducted'] + (float)$row['due_brought_fwd'];
  ?>
  <?php if ($totalDed > 0): ?>
  <div class="slip-grid" style="margin-bottom:3mm">
    <div class="slip-col-header full">Deductions</div>
    <div class="slip-col">
      <?php if ((float)$row['advance_deducted'] > 0): ?>
      <div class="sl-row">
        <span class="sl-lbl">Advance</span>
        <span class="sl-val"><?= fmt((float)$row['advance_deducted']) ?></span>
      </div>
      <?php endif; ?>
      <?php if ((float)$row['due_brought_fwd'] > 0): ?>
      <div class="sl-row">
        <span class="sl-lbl">Due Brought Fwd</span>
        <span class="sl-val"><?= fmt((float)$row['due_brought_fwd']) ?></span>
      </div>
      <?php endif; ?>
      <div class="sl-row total-row">
        <span class="sl-lbl">Total Deductions</span>
        <span class="sl-val"><?= fmt($totalDed) ?></span>
      </div>
    </div>
    <div class="slip-col" style="display:flex;align-items:center;justify-content:center;color:var(--ink-light);font-size:8pt">
      <!-- spacer -->
    </div>
  </div>
  <?php endif; ?>

  <!-- Net pay band -->
  <div class="net-band">
    <span class="net-lbl">Net Pay</span>
    <span class="net-val"><?= fmt((float)$row['net_pay']) ?></span>
  </div>

  <!-- Due carry-forward (only if > 0) -->
  <?php if ((float)$row['due_carried_fwd'] > 0): ?>
  <div class="due-note">
    <span>Due Carried Forward to Next Month</span>
    <span style="font-family:'IBM Plex Mono',monospace;font-weight:600"><?= fmt((float)$row['due_carried_fwd']) ?></span>
  </div>
  <?php endif; ?>

  <!-- Signature row -->
  <div class="sig-row cols-2" style="margin-top:8mm">
    <div class="sig-box">
      <div class="sig-space"></div>
      <div class="sig-line">Received By</div>
    </div>
    <div class="sig-box">
      <div class="sig-space"></div>
      <div class="sig-line">Authorized By</div>
    </div>
  </div>

  <div class="doc-footer" id="docFooter"></div>
</div>

<?= print_shared_js($co1, $co2, $footerAddr, $footerEmail, $footerMobile, $footerWebsite) ?>
<script>
(function () {
    var s = parseInt(localStorage.getItem('erp_print_co')) || 1;
    switchCo(s);
})();
</script>
</body>
</html>
