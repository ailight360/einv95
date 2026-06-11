<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('stock_out')) {
    http_response_code(404);
    header('Location: ' . APP_BASE . '/index.php');
    exit;
}

require_once '../../includes/print_shared.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) print_error('Invalid ID');

$header = db()->prepare('
    SELECT so.*, c.name AS company, c.address AS co_address, c.mobile AS co_mobile
    FROM stock_out so JOIN companies c ON so.company_id = c.id WHERE so.id=?');
$header->execute([$id]);
$header = $header->fetch();
if (!$header) print_error('Record not found');

$items = db()->prepare('
    SELECT i.*, p.value AS product_name, qu.value AS qty_uom, g.name AS group_name
    FROM stock_out_items i
    LEFT JOIN dropdown_values p  ON i.product_id  = p.id
    LEFT JOIN dropdown_values qu ON i.qty_uom_id  = qu.id
    LEFT JOIN group_products  g  ON i.group_id    = g.id
    WHERE i.stock_out_id=? ORDER BY i.sort_order, i.id');
$items->execute([$id]);
$items = $items->fetchAll();

$profile   = db()->query('SELECT * FROM company_profile WHERE id=1')->fetch();
$themeColor = $profile['theme_color'] ?? '#0969da';

$qtyMap = [];
foreach ($items as $item) {
    if ($item['qty'] > 0 && $item['qty_uom'])
        $qtyMap[$item['qty_uom']] = ($qtyMap[$item['qty_uom']] ?? 0) + $item['qty'];
}

$docNum    = str_pad($id, 6, '0', STR_PAD_LEFT);
$invoiceNo = $header['invoice'] ?: 'DN-' . $docNum;

$co1 = ['name'=>$profile['company_name']??'','slogan'=>$profile['slogan']??'','logo'=>!empty($profile['logo'])?UPLOAD_URL.$profile['logo']:'','address'=>$profile['address']??'','mobile'=>$profile['mobile']??'','color'=>$profile['theme_color']??'#0969da'];
$co2 = ['name'=>$profile['company_name_2']??'','slogan'=>$profile['slogan_2']??'','logo'=>!empty($profile['logo_2'])?UPLOAD_URL.$profile['logo_2']:'','address'=>$profile['address']??'','mobile'=>$profile['mobile']??'','color'=>$profile['theme_color_2']??'#7c3aed'];
$footerAddr=$profile['address']??''; $footerEmail=$profile['email']??''; $footerMobile=$profile['mobile']??''; $footerWebsite=$profile['website']??'';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Delivery Invoice <?= htmlspecialchars($invoiceNo) ?></title>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/print-shared.css">
<?= print_root_css($themeColor) ?>
</head>
<body>

<div class="toolbar">
  <span class="tb-title">Delivery Invoice No: </span>
  <span class="tb-doc"><?= htmlspecialchars($invoiceNo) ?></span>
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
      <div class="doc-label">Delivery Invoice</div>
      <div class="doc-number">NO:<?= htmlspecialchars($invoiceNo) ?></div>
      <div class="doc-dates">
        Date: &ensp;<strong><?= htmlspecialchars($header['date']) ?></strong><br>
        <!-- Doc &ensp;<strong><?= $docNum ?></strong><br>
        Printed &ensp;<strong><?= date('d M Y') ?></strong> -->
      </div>
    </div>
  </div>

  <div class="parties">
      
    <div class="party-cell">
      <div class="party-lbl">DELIVERY To</div>
      <div class="party-name" id="billName"><?= sanitize($header['company']) ?></div>
      <div class="party-info" id="billInfo">
        <?= $header['co_address'] ? nl2br(sanitize($header['co_address'])) : '' ?>
        <?php if ($header['co_mobile']): ?><br><?= sanitize($header['co_mobile']) ?><?php endif; ?>
      </div>
    </div>
    
    <div class="party-div"></div>
    
    <div class="party-cell">
      <div class="party-lbl">From</div>
      <div class="party-name" id="fromName"></div>
      <div class="party-info" id="fromInfo"></div>
    </div>
    
  </div>

  <table>
    <thead>
      <tr>
        <th style="width:18px">SL NO</th>
        <!--<th style="width:48px">Type</th> -->
        <th>Product Name</th>
        <th style="width:68px" class="r">Qty</th>
        <th style="width:44px">Unit</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($items as $i => $item): ?>
      <tr>
        <td class="rn"><?= $i+1 ?></td>
        <!--<td><?= $item['row_type']==='group' ? '<span class="tag tag-g">Group</span>' : '<span class="tag tag-s">Single</span>' ?></td>-->
        <td><?= sanitize($item['row_type']==='group'?($item['group_name']??''):($item['product_name']??'')) ?></td>
        <td class="num"><?= $item['qty'] ? number_format($item['qty'],0) : '—' ?></td>
        <td><?= sanitize($item['qty_uom']??'—') ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <?php if ($qtyMap): ?>
  <div class="qty-row">
      
    <span class="qty-lbl">Total Units</span>
    
    <?php foreach ($qtyMap as $unit => $val): ?>
      <div class="qty-chip"><span class="qty-v"><?= number_format($val,0) ?></span><span class="qty-u"><?= htmlspecialchars($unit) ?></span></div>
    <?php endforeach; ?>
    
    <?php if (!empty($header['total_pkg'])): ?>
    <span class="qty-lbl">Total Packages</span>
    <div class="qty-chip">
      <span class="qty-v"><?= number_format((float)$header['total_pkg'], 0) ?></span>
      <?php if (!empty($header['pkg_unit'])): ?>
        <span class="qty-u"><?= htmlspecialchars($header['pkg_unit']) ?></span>
      <?php endif; ?>
    </div>
  <?php endif; ?>
    
  </div>
  <?php endif; ?>

  

  <?php if ($header['note']): ?>
  <div class="note-block"><div class="note-lbl">Notes</div><?= nl2br(sanitize($header['note'])) ?></div>
  <?php endif; ?>

  <div class="sig-row cols-3">
    <div class="sig-box"><div class="sig-space"></div><div class="sig-line">Received By</div></div>
    <div class="sig-box"></div>
    <div class="sig-box"><div class="sig-space"></div><div class="sig-line">Authorized By</div></div>
  </div>

  <div class="doc-footer" id="docFooter"></div>
</div>

<?= print_shared_js($co1,$co2,$footerAddr,$footerEmail,$footerMobile,$footerWebsite) ?>
<script>
(function(){ var s=parseInt(localStorage.getItem('erp_print_co'))||1; switchCo(s); initOrientation(); })();
</script>
</body>
</html>
