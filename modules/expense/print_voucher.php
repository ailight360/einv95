<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('expense')) {
    http_response_code(404);
    header('Location: ' . APP_BASE . '/index.php');
    exit;
}

require_once '../../includes/print_shared.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) print_error('Invalid ID');

$exp = db()->prepare("
    SELECT e.*, ec.name AS category, COALESCE(c.name,'') AS company_name,
           COALESCE(c.address,'') AS company_address, COALESCE(c.mobile,'') AS company_mobile
    FROM expenses e
    JOIN expense_categories ec ON e.category_id = ec.id
    LEFT JOIN companies c      ON e.company_id  = c.id
    WHERE e.id = ?");
$exp->execute([$id]);
$exp = $exp->fetch();
if (!$exp) print_error('Expense not found');

$items = db()->prepare('SELECT * FROM expense_items WHERE expense_id=? ORDER BY sort_order, id');
$items->execute([$id]);
$items = $items->fetchAll();

$profile    = db()->query('SELECT * FROM company_profile WHERE id=1')->fetch();
$themeColor = $profile['theme_color'] ?? '#0969da';
$taxLabel   = get_setting('tax_label', 'VAT');

$methodLabel = ['cash' => 'Cash', 'bank_transfer' => 'Bank Transfer',
                'cheque' => 'Cheque', 'other' => 'Other'];

$co1 = ['name'   => $profile['company_name']  ?? '',
        'slogan' => $profile['slogan']         ?? '',
        'logo'   => !empty($profile['logo'])   ? UPLOAD_URL.$profile['logo']   : '',
        'address'=> $profile['address']        ?? '',
        'mobile' => $profile['mobile']         ?? '',
        'color'  => $profile['theme_color']    ?? '#0969da'];
$co2 = ['name'   => $profile['company_name_2']?? '',
        'slogan' => $profile['slogan_2']       ?? '',
        'logo'   => !empty($profile['logo_2']) ? UPLOAD_URL.$profile['logo_2'] : '',
        'address'=> $profile['address']        ?? '',
        'mobile' => $profile['mobile']         ?? '',
        'color'  => $profile['theme_color_2']  ?? '#7c3aed'];

$footerAddr    = $profile['address']  ?? '';
$footerEmail   = $profile['email']    ?? '';
$footerMobile  = $profile['mobile']   ?? '';
$footerWebsite = $profile['website']  ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Expense Voucher <?= htmlspecialchars($exp['expense_no']) ?></title>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/print-shared.css">
<?= print_root_css($themeColor) ?>
<link rel="stylesheet" href="../../assets/css/print-voucher.css">
</head>
<body>

<!-- Toolbar -->
<div class="toolbar">
  <span class="tb-title">Expense Voucher</span>
  <span class="tb-doc"><?= htmlspecialchars($exp['expense_no']) ?></span>
  <div class="tb-divider"></div>
  <span class="tb-lbl">Print As:</span>
  <div class="co-switch">
    <button id="coBtnCo1" class="active" onclick="switchCo(1)"><?= htmlspecialchars($co1['name'] ?: 'Company 1') ?></button>
    <button id="coBtnCo2" onclick="switchCo(2)"><?= htmlspecialchars($co2['name'] ?: 'Company 2') ?></button>
  </div>
  <div class="tb-divider"></div>
  <span class="tb-lbl">Layout:</span>
  <div class="orient-switch">
    <button id="orientBtnPortrait"  class="active" onclick="setOrientation('portrait')">⬜ Portrait</button>
    <button id="orientBtnLandscape"              onclick="setOrientation('landscape')">⬛ Landscape</button>
  </div>
  <span class="tb-sep"></span>
  <button class="tb-btn tb-btn-ghost" onclick="goBack()"><svg class="icon icon-arrow-left icon-14" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-arrow-left"></use></svg> Back</button>
  <button class="tb-btn tb-btn-primary" onclick="window.print()"><svg class="icon icon-print icon-14" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg> Print</button>
</div>

<div class="page">
  <?php if ($exp['status'] === 'void'): ?><div class="stamp void">VOID</div><?php endif; ?>

  <!-- Header: company brand + document meta -->
  <div class="doc-header">
    <div class="brand-block">
      <img id="headerLogo" class="brand-logo" src="" alt="" style="display:none">
      <div>
        <div class="brand-name" id="headerName"></div>
        <div class="brand-slogan" id="headerSlogan" style="display:none"></div>
      </div>
    </div>
    <div class="doc-meta">
      <div class="doc-label">Expense Voucher</div>
      <div class="doc-number"><?= htmlspecialchars($exp['expense_no']) ?></div>
      <div class="doc-dates">
        Date:&ensp;<strong><?= htmlspecialchars($exp['expense_date']) ?></strong><br>
        Category:&ensp;<strong><?= htmlspecialchars($exp['category']) ?></strong>
      </div>
    </div>
  </div>

  <!-- Parties: vendor / from -->
  <div class="parties">
    <?php if ($exp['company_name']): ?>
    <div class="party-cell">
      <div class="party-lbl">Paid To</div>
      <div class="party-name"><?= htmlspecialchars($exp['company_name']) ?></div>
      <div class="party-info">
        <?= $exp['company_address'] ? nl2br(htmlspecialchars($exp['company_address'])) : '' ?>
        <?php if ($exp['company_mobile']): ?><br><?= htmlspecialchars($exp['company_mobile']) ?><?php endif; ?>
      </div>
    </div>
    <div class="party-div"></div>
    <?php endif; ?>
    <div class="party-cell">
      <div class="party-lbl">Payment Details</div>
      <div class="party-name"><?= htmlspecialchars($methodLabel[$exp['method']] ?? ucfirst($exp['method'])) ?></div>
      <?php if ($exp['reference']): ?>
        <div class="party-info">Ref: <?= htmlspecialchars($exp['reference']) ?></div>
      <?php endif; ?>
    </div>
    <div class="party-div"></div>
    <div class="party-cell">
      <div class="party-lbl">From</div>
      <div class="party-name" id="fromName"></div>
      <div class="party-info" id="fromInfo"></div>
    </div>
  </div>

  <!-- Line items table -->
  <table>
    <thead>
      <tr>
        <th style="width:20px">SL NO</th>
        <th>Description</th>
        <th class="r" style="width:50px">Qty</th>
        <th style="width:46px">Unit</th>
        <th class="r" style="width:56px">Rate</th>
        <th class="r" style="width:74px">Amount</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($items as $k => $it): ?>
      <tr>
        <td class="rn"><?= $k+1 ?></td>
        <td><?= htmlspecialchars($it['description']) ?></td>
        <td class="num"><?= format_qty($it['qty']) ?></td>
        <td><?= htmlspecialchars($it['unit'] ?? '') ?></td>
        <td class="num"><?= number_format((float)$it['unit_price'], 2) ?></td>
        <td class="num"><strong><?= number_format((float)$it['line_total'], 2) ?></strong></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <!-- Totals -->
  <div class="totals-wrap">
    <div class="totals-box">
      <div class="t-row">
        <span class="t-label">Subtotal</span>
        <span class="t-value"><?= number_format((float)$exp['amount'], 2) ?></span>
      </div>
      <?php if ((float)$exp['tax_pct'] > 0): ?>
        <div class="t-row">
          <span class="t-label"><?= htmlspecialchars($taxLabel) ?> (<?= $exp['tax_pct'] ?>%)</span>
          <span class="t-value"><?= number_format((float)$exp['tax_amount'], 2) ?></span>
        </div>
      <?php endif; ?>
      <div class="t-row grand">
        <span class="t-label">Total</span>
        <span class="t-value"><?= number_format((float)$exp['total'], 2) ?></span>
      </div>
    </div>
  </div>

  <?php if ($exp['note']): ?>
    <div class="note-block">
      <div class="note-lbl">Note</div>
      <?= nl2br(htmlspecialchars($exp['note'])) ?>
    </div>
  <?php endif; ?>

  <!-- Signature row -->
  <div class="sig-row cols-3">
    <div class="sig-box"><div class="sig-space"></div><div class="sig-line">Prepared By</div></div>
    <div class="sig-box"><div class="sig-space"></div><div class="sig-line">Approved By</div></div>
    <div class="sig-box"><div class="sig-space"></div><div class="sig-line">Received By</div></div>
  </div>

  <div class="doc-footer" id="docFooter"></div>
</div>

<?= print_shared_js($co1, $co2, $footerAddr, $footerEmail, $footerMobile, $footerWebsite) ?>
<script>(function(){
  var s = parseInt(localStorage.getItem('erp_print_co')) || 1;
  switchCo(s);
  initOrientation();
})();</script>
</body>
</html>
