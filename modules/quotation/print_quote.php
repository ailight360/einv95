<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('quotation')) {
    http_response_code(404);
    header('Location: ' . APP_BASE . '/index.php');
    exit;
}

require_once '../../includes/print_shared.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) print_error('Invalid ID');

$q = db()->prepare('
    SELECT qt.*, c.name AS company, c.address AS co_address, c.mobile AS co_mobile
    FROM quotations qt
    JOIN companies c ON qt.company_id = c.id
    WHERE qt.id = ?');
$q->execute([$id]);
$q = $q->fetch();
if (!$q) print_error('Quotation not found');

$items = db()->prepare('SELECT * FROM quotation_items WHERE quote_id=? ORDER BY sort_order, id');
$items->execute([$id]);
$items = $items->fetchAll();

$profile = db()->query('SELECT * FROM company_profile WHERE id=1')->fetch();
$themeColor = $profile['theme_color'] ?? '#0969da';

$co1 = ['name'=>$profile['company_name']??'','slogan'=>$profile['slogan']??'','logo'=>!empty($profile['logo'])?UPLOAD_URL.$profile['logo']:'','address'=>$profile['address']??'','mobile'=>$profile['mobile']??'','color'=>$profile['theme_color']??'#0969da'];
$co2 = ['name'=>$profile['company_name_2']??'','slogan'=>$profile['slogan_2']??'','logo'=>!empty($profile['logo_2'])?UPLOAD_URL.$profile['logo_2']:'','address'=>$profile['address']??'','mobile'=>$profile['mobile']??'','color'=>$profile['theme_color_2']??'#7c3aed'];
$footerAddr=$profile['address']??''; $footerEmail=$profile['email']??''; $footerMobile=$profile['mobile']??''; $footerWebsite=$profile['website']??'';

$stamp_map = ['draft'=>['DRAFT','#8c959f'],'accepted'=>['ACCEPTED','#1a7f37'],'rejected'=>['REJECTED','#cf222e'],'expired'=>['EXPIRED','#9a6700']];
[$stamp_text,$stamp_color] = $stamp_map[$q['status']] ?? ['',''];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Quotation <?= htmlspecialchars($q['quote_no']) ?></title>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/print-shared.css">
<?= print_root_css($themeColor) ?>
<link rel="stylesheet" href="../../assets/css/print-quotation.css">
</head>
<body>

<div class="toolbar">
  <span class="tb-title">Quotation</span>
  <span class="tb-doc"><?= htmlspecialchars($q['quote_no']) ?></span>
  <div class="tb-divider"></div>
  <span class="tb-lbl">Print As:</span>
  <div class="co-switch">
    <button id="coBtnCo1" class="active" onclick="switchCo(1)"><?= htmlspecialchars($co1['name']?:'Company 1') ?></button>
    <button id="coBtnCo2" onclick="switchCo(2)"><?= htmlspecialchars($co2['name']?:'Company 2') ?></button>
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

<div class="page">
  <?php if ($stamp_text): ?><div class="stamp <?= $q['status'] ?>" style="color:<?= $stamp_color ?>"><?= $stamp_text ?></div><?php endif; ?>

  <div class="doc-header">
    <div class="brand-block">
      <img id="headerLogo" class="brand-logo" src="" alt="" style="display:none">
      <div>
        <div class="brand-name" id="headerName"></div>
        <div class="brand-slogan" id="headerSlogan" style="display:none"></div>
      </div>
    </div>
    <div class="doc-meta">
      <div class="doc-label">Quotation</div>
      <div class="doc-number"><?= htmlspecialchars($q['quote_no']) ?></div>
      <div class="doc-dates">
        Date &ensp;<strong><?= htmlspecialchars($q['quote_date']) ?></strong><br>
        <?php if ($q['valid_until']): ?>Valid Until &ensp;<strong><?= htmlspecialchars($q['valid_until']) ?></strong><?php endif; ?>
      </div>
    </div>
  </div>

  <div class="parties">
    <div class="party-cell">
      <div class="party-lbl">Prepared For</div>
      <div class="party-name"><?= htmlspecialchars($q['company']) ?></div>
      <div class="party-info">
        <?= $q['co_address'] ? nl2br(htmlspecialchars($q['co_address'])) : '' ?>
        <?php if ($q['co_mobile']): ?><br><?= htmlspecialchars($q['co_mobile']) ?><?php endif; ?>
      </div>
    </div>
    <div class="party-div"></div>
    <div class="party-cell">
      <div class="party-lbl">Prepared By</div>
      <div class="party-name" id="fromName"></div>
      <div class="party-info" id="fromInfo"></div>
    </div>
  </div>

  <?php /* Validity alert note removed — date shown in doc-meta above */ ?>

  <table>
    <thead>
      <tr>
        <th style="width:18px">#</th>
        <th>Description</th>
        <th class="r" style="width:52px">Qty</th>
        <th style="width:46px">Unit</th>
        <th class="r" style="width:78px">Unit Price</th>
        <th class="r" style="width:78px">Amount</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($items as $k => $it): ?>
        <tr>
          <td class="rn"><?= $k+1 ?></td>
          <td><?= htmlspecialchars($it['description']) ?></td>
          <td class="num"><?= format_qty($it['qty']) ?></td>
          <td><?= htmlspecialchars($it['unit']??'') ?></td>
          <td class="num"><?= number_format((float)$it['unit_price'],2) ?></td>
          <td class="num"><strong><?= number_format((float)$it['line_total'],2) ?></strong></td>
        </tr>
        <?php if (!empty($it['note'])): ?>
        <tr class="item-note-row"><td></td><td colspan="5"><?= nl2br(htmlspecialchars($it['note'])) ?></td></tr>
        <?php endif; ?>
      <?php endforeach; ?>
    </tbody>
  </table>



  <div class="totals-block">
    <table class="totals-table">
      <?php if ($q['discount'] > 0): ?>
      <tr><td>Sub Total</td><td class="num"><?= number_format((float)$q['subtotal'],2) ?></td></tr>
      <tr><td>Discount</td><td class="num"><?= number_format((float)$q['discount'],2) ?></td></tr>
      <?php endif; ?>
      <?php if ($q['tax_pct'] > 0): ?>
      <tr><td><?= htmlspecialchars(get_setting('tax_label','VAT')) ?> (<?= (float)$q['tax_pct'] ?>%)</td>
          <td class="num"><?= number_format((float)$q['tax_amount'],2) ?></td></tr>
      <?php endif; ?>
      <tr class="grand-total">
        <td><strong>Total</strong></td>
        <td class="num"><strong><?= number_format((float)$q['total'],2) ?></strong></td>
      </tr>
    </table>
  </div>

  <?php if ($q['note']): ?>
    <div class="note-block"><div class="note-lbl">Note</div><?= nl2br(htmlspecialchars($q['note'])) ?></div>
  <?php endif; ?>

  <?php if ($q['terms']): ?>
    <div class="info-block terms-style"><div class="block-label">Terms &amp; Conditions</div><?= nl2br(htmlspecialchars($q['terms'])) ?></div>
  <?php endif; ?>

  <div class="sig-row cols-2">
    <div class="sig-box"><div class="sig-space"></div><div class="sig-line" id="sigLeft">Authorized Signature</div></div>
    <div class="sig-box"><div class="sig-space"></div><div class="sig-line">Accepted By — <?= htmlspecialchars($q['company']) ?></div></div>
  </div>

  <div class="doc-footer" id="docFooter"></div>
</div>

<?= print_shared_js($co1,$co2,$footerAddr,$footerEmail,$footerMobile,$footerWebsite) ?>
<script>
var _origSwitchCo = switchCo;
switchCo = function(n) {
  _origSwitchCo(n);
  var co = CO[n];
  var sigLeft = document.getElementById('sigLeft');
  if (sigLeft) sigLeft.textContent = 'Authorized Signature' + (co.name ? ' — ' + co.name : '');
};
(function(){ var s=parseInt(localStorage.getItem('erp_print_co'))||1; switchCo(s); initOrientation(); })();
</script>
</body>
</html>
