<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('inventory')) {
    http_response_code(404);
    header('Location: ' . APP_BASE . '/index.php');
    exit;
}

require_once '../../includes/print_shared.php';

$profile = db()->query('SELECT * FROM company_profile WHERE id=1')->fetch();

$co1 = ['name'=>$profile['company_name']??'','slogan'=>$profile['slogan']??'','logo'=>!empty($profile['logo'])?UPLOAD_URL.$profile['logo']:'','address'=>$profile['address']??'','mobile'=>$profile['mobile']??'','color'=>$profile['theme_color']??'#0969da'];
$co2 = ['name'=>$profile['company_name_2']??'','slogan'=>$profile['slogan_2']??'','logo'=>!empty($profile['logo_2'])?UPLOAD_URL.$profile['logo_2']:'','address'=>$profile['address']??'','mobile'=>$profile['mobile']??'','color'=>$profile['theme_color_2']??'#7c3aed'];
$footerAddr=$profile['address']??''; $footerEmail=$profile['email']??''; $footerMobile=$profile['mobile']??''; $footerWebsite=$profile['website']??'';
$themeColor = $profile['theme_color'] ?? '#0969da';

// Compute net inventory
$allProducts = db()->query("SELECT * FROM dropdown_values WHERE type='product' ORDER BY value")->fetchAll();
// Also load group products for the dedicated group section
$allGroups = db()->query("
  SELECT g.id, g.name, p1.value AS p1_name, p2.value AS p2_name,
         g.product1_id, g.product2_id
  FROM group_products g
  JOIN dropdown_values p1 ON g.product1_id = p1.id
  JOIN dropdown_values p2 ON g.product2_id = p2.id
  ORDER BY g.name
")->fetchAll();

$siQty = db()->query("
    SELECT i.product_id, COALESCE(qu.value,'') AS uom, SUM(i.qty) AS total_qty
    FROM stock_in_items i LEFT JOIN dropdown_values qu ON i.qty_uom_id=qu.id
    WHERE i.row_type='single' AND i.product_id IS NOT NULL GROUP BY i.product_id, i.qty_uom_id
")->fetchAll();

$siGroupQty = db()->query("
    SELECT gp.product1_id, gp.product2_id, COALESCE(qu.value,'') AS uom, SUM(i.qty) AS total_qty
    FROM stock_in_items i JOIN group_products gp ON i.group_id=gp.id
    LEFT JOIN dropdown_values qu ON i.qty_uom_id=qu.id
    WHERE i.row_type='group' AND i.group_id IS NOT NULL GROUP BY gp.product1_id,gp.product2_id,qu.value
")->fetchAll();

$soQty = db()->query("
    SELECT i.product_id, COALESCE(qu.value,'') AS uom, SUM(i.qty) AS total_qty
    FROM stock_out_items i LEFT JOIN dropdown_values qu ON i.qty_uom_id=qu.id
    WHERE i.row_type='single' AND i.product_id IS NOT NULL GROUP BY i.product_id, i.qty_uom_id
")->fetchAll();

$soGroupQty = db()->query("
    SELECT gp.product1_id, gp.product2_id, COALESCE(qu.value,'') AS uom, SUM(i.qty) AS total_qty
    FROM stock_out_items i JOIN group_products gp ON i.group_id=gp.id
    LEFT JOIN dropdown_values qu ON i.qty_uom_id=qu.id
    WHERE i.row_type='group' AND i.group_id IS NOT NULL GROUP BY gp.product1_id,gp.product2_id,qu.value
")->fetchAll();

$netQty = [];
foreach ($siQty as $r)      { $netQty[$r['product_id']][$r['uom']] = ($netQty[$r['product_id']][$r['uom']]??0) + (float)$r['total_qty']; }
foreach ($siGroupQty as $r) { $q=(float)$r['total_qty'];$u=$r['uom']; $netQty[$r['product1_id']][$u]=($netQty[$r['product1_id']][$u]??0)+$q; $netQty[$r['product2_id']][$u]=($netQty[$r['product2_id']][$u]??0)+$q; }
foreach ($soQty as $r)      { $netQty[$r['product_id']][$r['uom']] = ($netQty[$r['product_id']][$r['uom']]??0) - (float)$r['total_qty']; }
foreach ($soGroupQty as $r) { $q=(float)$r['total_qty'];$u=$r['uom']; $netQty[$r['product1_id']][$u]=($netQty[$r['product1_id']][$u]??0)-$q; $netQty[$r['product2_id']][$u]=($netQty[$r['product2_id']][$u]??0)-$q; }

$rows = [];
foreach ($allProducts as $p) {
    $pid = $p['id'];
    $uoms = $netQty[$pid] ?? [];
    $hasStock = false;
    foreach ($uoms as $v) { if ($v != 0) { $hasStock = true; break; } }
    $rows[] = ['name'=>$p['value'],'pid'=>$pid,'uoms'=>$uoms,'hasStock'=>$hasStock];
}


// Build group product availability from actual product stock
$groupRows = [];

foreach ($allGroups as $g) {

    $p1Stock = 0;
    $p2Stock = 0;
    $uom = 'PCS';

    if (!empty($netQty[$g['product1_id']])) {
        foreach ($netQty[$g['product1_id']] as $u => $qty) {
            $p1Stock += max(0, $qty);
            if (!empty($u)) $uom = $u;
        }
    }

    if (!empty($netQty[$g['product2_id']])) {
        foreach ($netQty[$g['product2_id']] as $u => $qty) {
            $p2Stock += max(0, $qty);
            if (!empty($u)) $uom = $u;
        }
    }

    $availableSets = min($p1Stock, $p2Stock);

    $groupRows[] = [
        'id'       => $g['id'],
        'name'     => $g['name'],
        'p1'       => $g['p1_name'],
        'p2'       => $g['p2_name'],
        'uoms'     => [$uom => $availableSets],
        'hasStock' => ($availableSets > 0)
    ];
}



?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Inventory Report — <?= date('d M Y') ?></title>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/print-shared.css">
<?= print_root_css($themeColor) ?>
</head>
<body>

<div class="toolbar">
  <span class="tb-title">Inventory Report</span>
  <span class="tb-doc"><?= date('d M Y') ?></span>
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
  <div class="tb-divider"></div>
  <label class="tb-lbl" style="display:flex;align-items:center;gap:6px;cursor:pointer">
    <input type="checkbox" id="hideZeroChk" checked onchange="toggleZero()"> Hide Zero Stock
  </label>
  <div class="tb-divider"></div>
  <div class="co-switch">
    <button id="viewBtnSingle" class="active" onclick="switchView('single')">Single Products</button>
    <button id="viewBtnGroup"  onclick="switchView('group')">Group Products</button>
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
      <div class="doc-label">Inventory Available</div>
      <div class="doc-dates">Printed &ensp;<strong><?= date('d M Y, H:i') ?></strong></div>
    </div>
  </div>

  <table>
    <thead>
      <tr>
        <th style="width:18px">#</th>
        <th>Product Name</th>
        <th class="r" style="width:80px">Qty</th>
        <th style="width:50px">Unit</th>
        <th class="r" style="width:80px">Status</th>
      </tr>
    </thead>
    <tbody id="invBody">
      <?php $sl=0; foreach ($rows as $row):
              // Pre-filter: only render UOM rows that have non-zero qty.
              // Keeping zero-qty rows causes a rowspan+display:none layout break —
              // the first row holds the rowspan cells (#, Name, Status), so hiding
              // it via toggleZero() makes sibling rows render in the wrong columns.
              $displayUoms = array_filter($row['uoms'], fn($q) => $q != 0); ?>
        <?php if (empty($displayUoms)): ?>
          <tr class="zero-row" data-zero="1">
            <td class="rn"><?= ++$sl ?></td>
            <td><?= sanitize($row['name']) ?></td>
            <td class="num">—</td>
            <td>—</td>
            <td class="num"><span class="tag tag-r">Out</span></td>
          </tr>
        <?php else: ?>
          <?php $first=true; foreach ($displayUoms as $uom=>$qty): ?>
            <tr data-zero="0">
              <?php if ($first): ?>
                <td class="rn" rowspan="<?= count($displayUoms) ?>"><?= ++$sl ?></td>
                <td rowspan="<?= count($displayUoms) ?>"><?= sanitize($row['name']) ?></td>
              <?php endif; ?>
              <td class="num <?= $qty<0?'style="color:var(--red)"':'' ?>"><?= number_format(abs($qty),0) ?><?= $qty<0?' ▼':'' ?></td>
              <td><?= htmlspecialchars($uom) ?></td>
              <?php if ($first): ?>
                <td class="num" rowspan="<?= count($displayUoms) ?>">
                  <span class="tag tag-g">In Stock</span>
                </td>
              <?php endif; ?>
            </tr>
          <?php $first=false; endforeach; ?>
        <?php endif; ?>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div class="doc-footer" id="docFooter"></div>
</div>

<!-- ── GROUP PRODUCTS PAGE ───────────────────────────────── -->
<div class="page" id="pageGroup" style="display:none">
  <div class="doc-header">
    <div class="brand-block">
      <img id="headerLogoG" class="brand-logo" src="" alt="" style="display:none">
      <div>
        <div class="brand-name" id="headerNameG"></div>
        <div class="brand-slogan" id="headerSloganG" style="display:none"></div>
      </div>
    </div>
    <div class="doc-meta">
      <div class="doc-label">Group Products Available</div>
      <div class="doc-dates">Printed &ensp;<strong><?= date('d M Y, H:i') ?></strong></div>
    </div>
  </div>

  <table>
    <thead>
      <tr>
        <th style="width:18px">#</th>
        <th>Group Name</th>
        <th>Product 1</th>
        <th>Product 2</th>
        <th class="r" style="width:80px">Qty</th>
        <th style="width:50px">Unit</th>
        <th class="r" style="width:80px">Status</th>
      </tr>
    </thead>
    <tbody id="groupInvBody">
      <?php $sl=0; foreach ($groupRows as $gr):
              // Pre-filter: only render UOM rows with non-zero qty.
              // Root cause of the bug: when the first UOM row has qty=0 it gets
              // data-zero="1" and is hidden by toggleZero(). But that first row holds
              // all the rowspan cells (# / Group Name / P1 / P2 / Status). Hiding it
              // makes the sibling non-zero rows render their Qty+Unit cells in the wrong
              // columns — group name shows blank, qty column appears empty.
              $displayUoms = array_filter($gr['uoms'], fn($q) => $q != 0); ?>
        <?php if (empty($displayUoms)): ?>
          <tr class="zero-row" data-zero="1">
            <td class="rn"><?= ++$sl ?></td>
            <td><?= sanitize($gr['name']) ?></td>
            <td><?= sanitize($gr['p1']) ?></td>
            <td><?= sanitize($gr['p2']) ?></td>
            <td class="num">—</td>
            <td>—</td>
            <td class="num"><span class="tag tag-r">Out</span></td>
          </tr>
        <?php else: ?>
          <?php $first=true; foreach ($displayUoms as $uom=>$qty): ?>
            <tr data-zero="0">
              <?php if ($first): ?>
                <td class="rn" rowspan="<?= count($displayUoms) ?>"><?= ++$sl ?></td>
                <td rowspan="<?= count($displayUoms) ?>"><?= sanitize($gr['name']) ?></td>
                <td rowspan="<?= count($displayUoms) ?>"><?= sanitize($gr['p1']) ?></td>
                <td rowspan="<?= count($displayUoms) ?>"><?= sanitize($gr['p2']) ?></td>
              <?php endif; ?>
              <td class="num"><?= number_format(abs($qty),0) ?><?= $qty<0?' ▼':'' ?></td>
              <td><?= htmlspecialchars($uom) ?></td>
              <?php if ($first): ?>
                <td class="num" rowspan="<?= count($displayUoms) ?>">
                  <span class="tag tag-g">In Stock</span>
                </td>
              <?php endif; ?>
            </tr>
          <?php $first=false; endforeach; ?>
        <?php endif; ?>
      <?php endforeach; ?>
      <?php if (empty($groupRows)): ?>
        <tr><td colspan="7" style="text-align:center;color:#999;padding:20px">No group products defined</td></tr>
      <?php endif; ?>
    </tbody>
  </table>

  <div class="doc-footer" id="docFooterG"></div>
</div>

<?= print_shared_js($co1,$co2,$footerAddr,$footerEmail,$footerMobile,$footerWebsite) ?>
<script>
let currentView = 'single';

function switchView(v) {
  currentView = v;
  document.getElementById('pageGroup').style.display  = v === 'group'  ? '' : 'none';
  document.querySelector('.page:not(#pageGroup)').style.display = v === 'single' ? '' : 'none';
  document.getElementById('viewBtnSingle').classList.toggle('active', v === 'single');
  document.getElementById('viewBtnGroup').classList.toggle('active',  v === 'group');
  // Sync company header to group page too
  syncGroupHeader();
  toggleZero();
}

function syncGroupHeader() {
  // Mirror the main header into the group page header
  const srcName   = document.getElementById('headerName');
  const srcSlogan = document.getElementById('headerSlogan');
  const srcLogo   = document.getElementById('headerLogo');
  const srcFooter = document.getElementById('docFooter');
  if (srcName)   { document.getElementById('headerNameG').textContent   = srcName.textContent; }
  if (srcSlogan) { document.getElementById('headerSloganG').textContent = srcSlogan.textContent;
                   document.getElementById('headerSloganG').style.display = srcSlogan.style.display; }
  if (srcLogo && srcLogo.src) {
    const lg = document.getElementById('headerLogoG');
    lg.src = srcLogo.src; lg.style.display = srcLogo.style.display;
  }
  if (srcFooter) { document.getElementById('docFooterG').innerHTML = srcFooter.innerHTML; }
}

// Patch switchCo to also update group page
const _origSwitchCo = window.switchCo;
window.switchCo = function(n) {
  _origSwitchCo(n);
  setTimeout(syncGroupHeader, 50);
};

function toggleZero() {
  var hide = document.getElementById('hideZeroChk').checked;
  document.querySelectorAll('tr[data-zero="1"]').forEach(function(tr){
    tr.style.display = hide ? 'none' : '';
  });
}
(function(){
  var s = parseInt(localStorage.getItem('erp_print_co'))||1;
  switchCo(s);
  toggleZero();
  initOrientation();
})();
</script>
</body>
</html>