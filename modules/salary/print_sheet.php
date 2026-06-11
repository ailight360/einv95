<?php
// modules/salary/print_sheet.php — Phase 5: Monthly Salary Sheet (A4 landscape)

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

// ── Params ────────────────────────────────────────────────
$sal_year  = (int)($_GET['sal_year']  ?? 0);
$sal_month = (int)($_GET['sal_month'] ?? 0);

if (!$sal_year || $sal_month < 1 || $sal_month > 12)
    print_error('Missing or invalid year/month parameters');

// ── Fetch all processed/paid salary rows for the month ────
$stmt = db()->prepare("
    SELECT sm.*,
           e.full_name, e.emp_code, e.designation,
           sp.basic, sp.house_rent, sp.breakfast, sp.mobile AS mob_allow
    FROM salary_months sm
    JOIN employees       e  ON e.id  = sm.employee_id
    JOIN salary_packages sp ON sp.id = sm.package_id
    WHERE sm.sal_year = ? AND sm.sal_month = ?
      AND sm.status IN ('saved','approved')
    ORDER BY e.full_name ASC
");
$stmt->execute([$sal_year, $sal_month]);
$rows = $stmt->fetchAll();

if (!$rows) print_error('No processed salary records found for this month');

// ── Compute column totals ─────────────────────────────────
$totals = [
    'days_worked'      => 0, 'friday_count'    => 0,
    'leave_days'       => 0, 'absent_days'     => 0,
    'ot_hours'         => 0, 'salary_earned'   => 0,
    'ot_pay'           => 0, 'bonus'           => 0,
    'gross_pay'        => 0, 'advance_deducted' => 0,
    'due_brought_fwd'  => 0, 'net_pay'          => 0,
    'due_carried_fwd'  => 0,
];
foreach ($rows as $r) {
    foreach (array_keys($totals) as $k) {
        $totals[$k] += (float)$r[$k];
    }
}

// Show bonus column only if any employee has bonus > 0 this month
$showBonus = false;
foreach ($rows as $r) {
    if ((float)($r['bonus'] ?? 0) > 0) { $showBonus = true; break; }
}
$totals['bonus'] = $showBonus ? array_sum(array_map(fn($r) => (float)($r['bonus'] ?? 0), $rows)) : 0;

// ── Company profile ───────────────────────────────────────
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

// ── Helpers ───────────────────────────────────────────────
$monthNames = ['','January','February','March','April','May','June',
               'July','August','September','October','November','December'];
$monthLabel = ($monthNames[$sal_month] ?? $sal_month) . ' ' . $sal_year;

function fmtN(float $n): string {
    return number_format($n, 2);
}
function fmtOt(float $n): string {
    if ($n == 0) return '—';
    return rtrim(rtrim(number_format($n, 2), '0'), '.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Salary Sheet — <?= htmlspecialchars($monthLabel) ?></title>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/print-shared.css">
<?= print_root_css($themeColor) ?>
<style>
/* ── Sheet: A4 landscape ──────────────────────────────── */
@page { size: A4 landscape; margin: 10mm 12mm 12mm; }

body.landscape @page { size: A4 landscape; }
.page { width: 277mm; font-size: 7.5pt; }

/* ── Table sizing ─────────────────────────────────────── */
table { font-size: 7pt; }
thead th { font-size: 5.5pt; padding: 2pt 3pt; }
tbody td  { padding: 2.5pt 3pt; }

/* ── Column widths ────────────────────────────────────── */
.c-sn    { width: 13pt; text-align: center; }
.c-name  { min-width: 32mm; }
.c-desig { min-width: 22mm; }
.c-num   { width: 14mm; text-align: right; }
.c-rate  { width: 18mm; text-align: right; }
.c-amt   { width: 20mm; text-align: right; }
.c-net   { width: 22mm; text-align: right; background: var(--blue-bg) !important; }
.c-sign  { width: 20mm; }

/* ── Grand total footer row ───────────────────────────── */
tfoot td {
  background: var(--ink) !important;
  color: #fff;
  font-weight: 700;
  padding: 3pt 3pt;
  font-size: 7pt;
  border: none;
}
tfoot .mono { font-family: 'IBM Plex Mono', monospace; }
tfoot .c-net { background: #1a4270 !important; }

/* ── Status badges ────────────────────────────────────── */
.badge-paid      { display:inline-block; padding: 0 3pt; border-radius: 2pt; font-size: 5.5pt; font-weight: 700; text-transform: uppercase; background: var(--green-bg); color: var(--green); line-height: 11pt; }
.badge-saved { display:inline-block; padding: 0 3pt; border-radius: 2pt; font-size: 5.5pt; font-weight: 700; text-transform: uppercase; background: var(--blue-bg); color: var(--blue); line-height: 11pt; }

/* ── Signature section ────────────────────────────────── */
.sheet-sig {
  display: grid;
  grid-template-columns: 1fr 1fr 1fr;
  gap: 10mm;
  margin-top: 10mm;
  padding-top: 4mm;
  border-top: .5pt solid var(--rule);
}
.sheet-sig-box { text-align: center; }
.sheet-sig-space { height: 14mm; }
.sheet-sig-line { border-top: .5pt solid var(--ink-light); padding-top: 2pt; font-size: 6.5pt; color: var(--ink-light); font-weight: 500; }

/* ── Summary chips ────────────────────────────────────── */
.summary-chips {
  display: flex;
  gap: 4mm;
  margin-bottom: 4mm;
}
.s-chip {
  border: .5pt solid var(--rule);
  border-radius: 3pt;
  padding: 2mm 4mm;
  background: var(--bg);
  flex: 1;
}
.s-chip-lbl { font-size: 5.5pt; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--ink-light); margin-bottom: 1px; }
.s-chip-val { font-size: 10pt; font-weight: 700; font-family: 'IBM Plex Mono', monospace; }

@media print { .toolbar { display: none !important; } body { background: #fff; } }
@media screen { body { background: #e2e8f0; } .page { box-shadow: 0 2px 16px rgba(0,0,0,.14); padding: 5mm; margin: 0 auto 40px; } }
</style>
</head>
<body>

<!-- ── Screen toolbar ──────────────────────────────────────── -->
<div class="toolbar">
  <span class="tb-title">Salary Sheet</span>
  <span class="tb-doc"><?= htmlspecialchars($monthLabel) ?></span>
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

<!-- ── A4 landscape page ────────────────────────────────────── -->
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
      <div class="doc-label">Salary Sheet</div>
      <div class="doc-number"><?= htmlspecialchars($monthLabel) ?></div>
      <div class="doc-dates">Printed: <strong><?= date('d M Y') ?></strong> · <?= count($rows) ?> employees</div>
    </div>
  </div>

  <!-- Summary chips -->
  <div class="summary-chips">
    <div class="s-chip">
      <div class="s-chip-lbl">Total Gross</div>
      <div class="s-chip-val"><?= fmtN($totals['gross_pay']) ?></div>
    </div>
    <div class="s-chip">
      <div class="s-chip-lbl">Total Advances</div>
      <div class="s-chip-val"><?= fmtN($totals['advance_deducted']) ?></div>
    </div>
    <div class="s-chip">
      <div class="s-chip-lbl">Due Brought Fwd</div>
      <div class="s-chip-val"><?= fmtN($totals['due_brought_fwd']) ?></div>
    </div>
    <div class="s-chip" style="border-color:var(--blue);background:var(--blue-bg)">
      <div class="s-chip-lbl" style="color:var(--blue)">Total Net Pay</div>
      <div class="s-chip-val" style="color:var(--blue)"><?= fmtN($totals['net_pay']) ?></div>
    </div>
  </div>

  <!-- Main salary table -->
  <table>
    <thead>
      <tr>
        <th class="c-sn">#</th>
        <th class="c-name">Employee</th>
        <th class="c-desig">Designation</th>
        <th class="c-num">Days</th>
        <th class="c-num">Fri</th>
        <th class="c-num">Work</th>
        <th class="c-num">Leave</th>
        <th class="c-num">Absent</th>
        <th class="c-num">OT Hrs</th>
        <th class="c-rate">Daily Rate</th>
        <th class="c-amt">Earned</th>
        <th class="c-amt">OT Pay</th>
        <?php if ($showBonus): ?><th class="c-amt">Bonus</th><?php endif; ?>
        <th class="c-amt">Gross</th>
        <th class="c-amt">Advance</th>
        <th class="c-amt">Due B/F</th>
        <th class="c-net">Net Pay</th>
        <th class="c-sn" style="text-align:left">Status</th>
        <th class="c-sign">Signature</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $i => $r): ?>
      <tr>
        <td class="c-sn rn"><?= $i + 1 ?></td>
        <td class="c-name">
          <strong><?= htmlspecialchars($r['full_name']) ?></strong>
          <?php if ($r['emp_code']): ?>
            <span class="text-muted" style="font-size:6pt;color:var(--ink-light)"> · <?= htmlspecialchars($r['emp_code']) ?></span>
          <?php endif; ?>
        </td>
        <td class="c-desig"><?= htmlspecialchars($r['designation'] ?: '—') ?></td>
        <td class="c-num mono"><?= (int)$r['month_days'] ?></td>
        <td class="c-num mono"><?= (int)$r['friday_count'] ?></td>
        <td class="c-num mono"><?= (int)$r['days_worked'] ?></td>
        <td class="c-num mono"><?= (int)$r['leave_days'] ?></td>
        <td class="c-num mono"><?= (int)$r['absent_days'] ?></td>
        <td class="c-num mono"><?= fmtOt((float)$r['ot_hours']) ?></td>
        <td class="c-rate mono"><?= fmtN((float)$r['daily_rate']) ?></td>
        <td class="c-amt mono"><?= fmtN((float)$r['salary_earned']) ?></td>
        <td class="c-amt mono"><?= (float)$r['ot_pay'] > 0 ? fmtN((float)$r['ot_pay']) : '—' ?></td>
        <?php if ($showBonus): ?>
        <td class="c-amt mono"><?= (float)($r['bonus'] ?? 0) > 0 ? fmtN((float)$r['bonus']) : '—' ?></td>
        <?php endif; ?>
        <td class="c-amt mono"><strong><?= fmtN((float)$r['gross_pay']) ?></strong></td>
        <td class="c-amt mono"><?= (float)$r['advance_deducted'] > 0 ? fmtN((float)$r['advance_deducted']) : '—' ?></td>
        <td class="c-amt mono"><?= (float)$r['due_brought_fwd'] > 0 ? fmtN((float)$r['due_brought_fwd']) : '—' ?></td>
        <td class="c-net mono"><strong><?= fmtN((float)$r['net_pay']) ?></strong></td>
        <td>
          <?php if ($r['status'] === 'approved'): ?>
            <span class="badge-paid">Approved</span>
          <?php else: ?>
            <span class="badge-saved">Saved</span>
          <?php endif; ?>
        </td>
        <td class="c-sign"></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr>
        <td colspan="3" style="text-align:right;color:#cdd9e5;font-size:6pt">TOTAL</td>
        <td class="c-num"></td>
        <td class="c-num"></td>
        <td class="c-num"></td>
        <td class="c-num"></td>
        <td class="c-num"></td>
        <td class="c-num"></td>
        <td class="c-rate"></td>
        <td class="c-amt mono"><?= fmtN($totals['salary_earned']) ?></td>
        <td class="c-amt mono"><?= $totals['ot_pay'] > 0 ? fmtN($totals['ot_pay']) : '—' ?></td>
        <?php if ($showBonus): ?><td class="c-amt mono"><?= fmtN($totals['bonus']) ?></td><?php endif; ?>
        <td class="c-amt mono"><?= fmtN($totals['gross_pay']) ?></td>
        <td class="c-amt mono"><?= $totals['advance_deducted'] > 0 ? fmtN($totals['advance_deducted']) : '—' ?></td>
        <td class="c-amt mono"><?= $totals['due_brought_fwd'] > 0 ? fmtN($totals['due_brought_fwd']) : '—' ?></td>
        <td class="c-net mono"><?= fmtN($totals['net_pay']) ?></td>
        <td></td>
        <td></td>
      </tr>
    </tfoot>
  </table>

  <!-- Signature section -->
  <div class="sheet-sig">
    <div class="sheet-sig-box">
      <div class="sheet-sig-space"></div>
      <div class="sheet-sig-line">Prepared by</div>
    </div>
    <div class="sheet-sig-box">
      <div class="sheet-sig-space"></div>
      <div class="sheet-sig-line">Approved by</div>
    </div>
    <div class="sheet-sig-box">
      <div class="sheet-sig-space"></div>
      <div class="sheet-sig-line">Date</div>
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
