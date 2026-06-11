<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('coa')) {
    http_response_code(404);
    header('Location: ' . APP_BASE . '/index.php');
    exit;
}

require_once '../../includes/print_shared.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) print_error('Invalid ID');

$coa = db()->prepare('SELECT * FROM coa_records WHERE id=?');
$coa->execute([$id]);
$coa = $coa->fetch();
if (!$coa) print_error('COA not found');

$params = db()->prepare('SELECT * FROM coa_parameters WHERE coa_id=? ORDER BY sl_no, id');
$params->execute([$id]);
$parameters = $params->fetchAll();

$profile    = db()->query('SELECT * FROM company_profile WHERE id=1')->fetch();
$themeColor = $profile['theme_color'] ?? '#0969da';

$co1 = ['name'=>$profile['company_name']??'','slogan'=>$profile['slogan']??'','logo'=>!empty($profile['logo'])?UPLOAD_URL.$profile['logo']:'','address'=>$profile['address']??'','mobile'=>$profile['mobile']??'','color'=>$profile['theme_color']??'#0969da'];
$co2 = ['name'=>$profile['company_name_2']??'','slogan'=>$profile['slogan_2']??'','logo'=>!empty($profile['logo_2'])?UPLOAD_URL.$profile['logo_2']:'','address'=>$profile['address']??'','mobile'=>$profile['mobile']??'','color'=>$profile['theme_color_2']??'#7c3aed'];

$footerAddr=$profile['address']??'';
$footerEmail=$profile['email']??'';
$footerMobile=$profile['mobile']??''; $footerWebsite=$profile['website']??'';

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Certificate of Analysis — <?= htmlspecialchars($coa['challan_no']) ?></title>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/print-shared.css">
<?= print_root_css($themeColor) ?>
<link rel="stylesheet" href="../../assets/css/print-coa.css">
</head>
<body>

<!-- Screen toolbar -->
<div class="toolbar">
  <span class="tb-title">Certificate of Analysis</span>
  <span class="tb-doc"><?= htmlspecialchars($coa['challan_no']) ?></span>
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
  <button class="tb-btn tb-btn-ghost" onclick="goBack()" title="Go back"><svg class="icon icon-arrow-left icon-14" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-arrow-left"></use></svg> Back</button>
  <button class="tb-btn tb-btn-primary" onclick="window.print()" title="Print"><svg class="icon icon-print icon-14" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg> Print</button>
</div>

<div class="page" style="position:relative">

  <?php if ($coa['status'] === 'approved'): ?>
    <div class="stamp-approved">APPROVED</div>
  <?php elseif ($coa['status'] === 'draft'): ?>
    <div class="stamp-draft">DRAFT</div>
  <?php endif; ?>

  <!-- Document Header -->
  <div class="doc-header">
    <div class="brand-block">
      <img id="headerLogo" class="brand-logo" src="" alt="" style="display:none">
      <div>
        <div class="brand-name" id="headerName"></div>
        <div class="brand-slogan" id="headerSlogan" style="display:none"></div>
      </div>
    </div>
    <div class="doc-meta">
      <div class="doc-label">Certificate of Analysis</div>
      <div class="doc-number">Challan #<?= htmlspecialchars($coa['challan_no']) ?></div>
      <div class="doc-dates">Date &ensp;<strong><?= htmlspecialchars(date('d-m-y', strtotime($coa['challan_date']))) ?></strong></div>
    </div>
  </div>

  <!-- Product Info -->
  <div class="section-title">Product Information</div>
  <div class="coa-info-grid">
    <div class="coa-info-row">
      <div class="coa-info-label">Product Name</div>
      <div class="coa-info-value"><?= htmlspecialchars($coa['product_name']) ?></div>
    </div>
    <div class="coa-info-row">
      <div class="coa-info-label">Delivery Quantity</div>
      <div class="coa-info-value"><?= number_format($coa['delivery_qty']) ?></div>
    </div>
    <div class="coa-info-row">
      <div class="coa-info-label">DI No</div>
      <div class="coa-info-value"><?= htmlspecialchars($coa['challan_no']) ?></div>
    </div>
    <div class="coa-info-row">
      <div class="coa-info-label">DI Date</div>
      <div class="coa-info-value"><?= htmlspecialchars(date('d-m-y', strtotime($coa['challan_date']))) ?></div>
    </div>
  </div>

  <!-- Parameters Table -->
  <div class="section-title">Analysis Parameters</div>
  <table class="coa-table">
    <thead>
      <tr>
        <th class="r" style="width:20px">Sl.No</th>
        <th style="width:130px">Parameter</th>
        <th>Standard</th>
        <th>Result</th>
        <th class="r" style="width:90px">Method</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($parameters as $k => $p): ?>
        <?php
          // Detect compliance: if result exactly equals 'Complied' or is_complied=1
          $isComplied = (int)$p['is_complied'];
          $resultText = htmlspecialchars($p['result']);
          $resultClass = $isComplied ? 'result-complied' : 'result-deviation';
        ?>
        <tr>
          <td class="sl"><?= $k + 1 ?></td>
          <td><?= htmlspecialchars($p['parameter']) ?></td>
          <td><?= nl2br(htmlspecialchars($p['standard'])) ?></td>
          <td class="<?= $resultClass ?>"><?= nl2br($resultText) ?></td>
          <td class="method-col"><?= htmlspecialchars($p['method']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <?php if ($coa['note']): ?>
    <div class="note-block"><div class="note-lbl">Note</div><?= nl2br(htmlspecialchars($coa['note'])) ?></div>
  <?php endif; ?>

  <!-- Signatures -->
  <div class="sig-row cols-2">
    <div class="sig-box">
      <div class="sig-space"></div>
      <div class="sig-line">Prepared By</div>
    </div>
    <div class="sig-box">
      <div class="sig-space"></div>
      <div class="sig-line">Checked By</div>
    </div>
  </div>

  <div class="doc-footer" id="docFooter"></div>
</div>

<?= print_shared_js($co1, $co2, $footerAddr, $footerEmail, $footerMobile, $footerWebsite) ?>
<script>
(function(){ var s=parseInt(localStorage.getItem('erp_print_co'))||1; switchCo(s); initOrientation(); })();
</script>
</body>
</html>
