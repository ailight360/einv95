<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('stock_in')) {
    http_response_code(404);
    header('Location: ' . APP_BASE . '/index.php');
    exit;
}

require_once '../../includes/print_shared.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) print_error('Invalid ID');

$header = db()->prepare('SELECT s.*,d.value AS mfg FROM stock_in s JOIN dropdown_values d ON s.mfg_id=d.id WHERE s.id=?');
$header->execute([$id]);
$header = $header->fetch();
if (!$header) print_error('Record not found');

$items = db()->prepare('
  SELECT i.*, p.value AS product_name, qu.value AS qty_uom, g.name AS group_name
  FROM stock_in_items i
  LEFT JOIN dropdown_values p  ON i.product_id=p.id
  LEFT JOIN dropdown_values qu ON i.qty_uom_id=qu.id
  LEFT JOIN group_products  g  ON i.group_id=g.id
  WHERE i.stock_in_id=? ORDER BY i.sort_order, i.id');
$items->execute([$id]);
$items = $items->fetchAll();

$profile = db()->query('SELECT * FROM company_profile WHERE id=1')->fetch();
$themeColor = $profile['theme_color'] ?? '#0969da';

$qtyMap = [];
foreach ($items as $item) {
    if ($item['qty'] > 0 && $item['qty_uom'])
        $qtyMap[$item['qty_uom']] = ($qtyMap[$item['qty_uom']] ?? 0) + $item['qty'];
}

$docNum = str_pad($id, 6, '0', STR_PAD_LEFT);

$co1 = ['name'=>$profile['company_name']??'','slogan'=>$profile['slogan']??'','logo'=>!empty($profile['logo'])?UPLOAD_URL.$profile['logo']:'','address'=>$profile['address']??'','mobile'=>$profile['mobile']??'','color'=>$profile['theme_color']??'#0969da'];
$co2 = ['name'=>$profile['company_name_2']??'','slogan'=>$profile['slogan_2']??'','logo'=>!empty($profile['logo_2'])?UPLOAD_URL.$profile['logo_2']:'','address'=>$profile['address']??'','mobile'=>$profile['mobile']??'','color'=>$profile['theme_color_2']??'#7c3aed'];
$footerAddr=$profile['address']??''; $footerEmail=$profile['email']??''; $footerMobile=$profile['mobile']??''; $footerWebsite=$profile['website']??'';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Goods Received Note #<?= $docNum ?></title>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/print-shared.css">
<?= print_root_css($themeColor) ?>
</head>
<body>

<div class="toolbar">
  <span class="tb-title">Goods Received Note</span>
  <span class="tb-doc"><?= $docNum ?></span>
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
  <div class="doc-header">
    <div class="brand-block">
      <img id="headerLogo" class="brand-logo" src="" alt="" style="display:none">
      <div>
        <div class="brand-name" id="headerName"></div>
        <div class="brand-slogan" id="headerSlogan" style="display:none"></div>
      </div>
    </div>
    <div class="doc-meta">
      <div class="doc-label">Goods Received Note</div>
      <div class="doc-number"><?= $docNum ?></div>
      <div class="doc-dates">
        Date &ensp;<strong><?= htmlspecialchars($header['date']) ?></strong><br>
        Printed &ensp;<strong><?= date('d M Y') ?></strong>
      </div>
    </div>
  </div>

  <div class="meta-strip cols-3">
    <div class="meta-chip"><div class="mc-lbl">Date</div><div class="mc-val"><?= htmlspecialchars($header['date']) ?></div></div>
    <div class="meta-chip"><div class="mc-lbl">Shift</div><div class="mc-val"><?= htmlspecialchars(ucfirst($header['shift'])) ?></div></div>
    <div class="meta-chip"><div class="mc-lbl">MFG</div><div class="mc-val"><?= sanitize($header['mfg']) ?></div></div>
  </div>

  <div class="parties">
    <div class="party-cell">
      <div class="party-lbl">Received By</div>
      <div class="party-name" id="fromName"></div>
      <div class="party-info" id="fromInfo"></div>
    </div>
    <div class="party-div"></div>
    <div class="party-cell">
      <div class="party-lbl">Document</div>
      <div class="party-name">GRN #<?= $docNum ?></div>
      <div class="party-info">
        Date: <?= htmlspecialchars($header['date']) ?><br>
        Shift: <?= htmlspecialchars(ucfirst($header['shift'])) ?>
      </div>
    </div>
  </div>

  <table>
    <thead>
      <tr>
        <th style="width:18px">#</th>
        <th style="width:48px">Type</th>
        <th>Product / Group</th>
        <th style="width:68px" class="r">Qty</th>
        <th style="width:44px">Unit</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($items as $i => $item): ?>
      <tr>
        <td class="rn"><?= $i+1 ?></td>
        <td><?= $item['row_type']==='group' ? '<span class="tag tag-g">Group</span>' : '<span class="tag tag-s">Single</span>' ?></td>
        <td><?= sanitize($item['row_type']==='group'?($item['group_name']??''):($item['product_name']??'')) ?></td>
        <td class="num"><?= $item['qty'] ? format_qty($item['qty']) : '—' ?></td>
        <td><?= sanitize($item['qty_uom']??'—') ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <?php if ($qtyMap): ?>
  <div class="qty-row">
    <span class="qty-lbl">Total</span>
    <?php foreach ($qtyMap as $unit => $val): ?>
      <div class="qty-chip"><span class="qty-v"><?= format_qty($val) ?></span><span class="qty-u"><?= htmlspecialchars($unit) ?></span></div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="sig-row cols-3">
    <div class="sig-box"><div class="sig-space"></div><div class="sig-line">Prepared By</div></div>
    <div class="sig-box"><div class="sig-space"></div><div class="sig-line">Checked By</div></div>
    <div class="sig-box"><div class="sig-space"></div><div class="sig-line">Authorized By</div></div>
  </div>

  <div class="doc-footer" id="docFooter"></div>
</div>

<?= print_shared_js($co1,$co2,$footerAddr,$footerEmail,$footerMobile,$footerWebsite) ?>
<script>(function(){ var s=parseInt(localStorage.getItem('erp_print_co'))||1; switchCo(s); initOrientation(); })();</script>
</body>
</html>
