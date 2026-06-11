<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('billing')) {
    http_response_code(404);
    header('Location: ' . APP_BASE . '/index.php');
    exit;
}

require_once '../../includes/print_shared.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) print_error('Invalid ID');

$inv = db()->prepare('
    SELECT inv.*, c.name AS company, c.address AS co_address, c.mobile AS co_mobile,
           COALESCE(so.invoice,\'\') AS so_invoice,
           inv.manual_di_no
    FROM invoices inv
    JOIN companies c       ON inv.company_id  = c.id
    LEFT JOIN stock_out so ON inv.stock_out_id = so.id
    WHERE inv.id=?');
$inv->execute([$id]);
$inv = $inv->fetch();
if (!$inv) print_error('Invoice not found');

$items = db()->prepare('SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY sort_order, id');
$items->execute([$id]);
$items = $items->fetchAll();

$payments = db()->prepare('SELECT * FROM payments WHERE invoice_id=? ORDER BY payment_date');
$payments->execute([$id]);
$payments = $payments->fetchAll();

$paid = array_sum(array_column($payments,'amount'));
$due  = $inv['total'] - $paid;

$profile = db()->query('SELECT * FROM company_profile WHERE id=1')->fetch();
$themeColor = $profile['theme_color'] ?? '#0969da';

// P7A-2 fix: tax label from settings — defaults to 'VAT' for backward compat
$taxLabel = get_setting('tax_label', 'VAT');

$deliveryRef = null;
if (($inv['invoice_type'] ?? 'delivery') === 'delivery') {
    $deliveryRef = !empty($inv['so_invoice'])
        ? $inv['so_invoice']
        : ($inv['stock_out_id'] ? '#'.$inv['stock_out_id'] : null);
} elseif (!empty($inv['manual_di_no'])) {
    // Standalone invoice with a manually entered DI reference
    $deliveryRef = $inv['manual_di_no'];
}

$co1 = ['name'=>$profile['company_name']??'','slogan'=>$profile['slogan']??'','logo'=>!empty($profile['logo'])?UPLOAD_URL.$profile['logo']:'','address'=>$profile['address']??'','mobile'=>$profile['mobile']??'','color'=>$profile['theme_color']??'#0969da'];
$co2 = ['name'=>$profile['company_name_2']??'','slogan'=>$profile['slogan_2']??'','logo'=>!empty($profile['logo_2'])?UPLOAD_URL.$profile['logo_2']:'','address'=>$profile['address']??'','mobile'=>$profile['mobile']??'','color'=>$profile['theme_color_2']??'#7c3aed'];
$footerAddr=$profile['address']??''; $footerEmail=$profile['email']??''; $footerMobile=$profile['mobile']??''; $footerWebsite=$profile['website']??'';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Billing Invoice <?= htmlspecialchars($inv['invoice_no']) ?></title>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/print-shared.css">
<?= print_root_css($themeColor) ?>
<link rel="stylesheet" href="../../assets/css/print-invoice.css">
</head>
<body>

<div class="toolbar">
  <span class="tb-title">Billing Invoice</span>
  <span class="tb-doc"><?= htmlspecialchars($inv['invoice_no']) ?></span>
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
  <?php if ($inv['status']==='paid'): ?><div class="stamp paid">PAID</div><?php endif; ?>
  <?php if ($inv['status']==='void'): ?><div class="stamp void">VOID</div><?php endif; ?>

  <div class="doc-header">
    <div class="brand-block">
      <img id="headerLogo" class="brand-logo" src="" alt="" style="display:none">
      <div>
        <div class="brand-name" id="headerName"></div>
        <div class="brand-slogan" id="headerSlogan" style="display:none"></div>
      </div>
    </div>
    <div class="doc-meta">
      <div class="doc-label">Billing Invoice</div>
      <div class="doc-number"><?= htmlspecialchars($inv['invoice_no']) ?></div>
      <div class="doc-dates">
        Date:&ensp;<strong><?= htmlspecialchars($inv['invoice_date']) ?></strong><br>
        <?php if ($inv['due_date']): ?>Due &ensp;<strong><?= htmlspecialchars($inv['due_date']) ?></strong><br><?php endif; ?>
        <?php if ($deliveryRef): ?>DI &ensp;<strong><?= htmlspecialchars($deliveryRef) ?></strong><?php endif; ?>
      </div>
    </div>
  </div>

  <div class="parties">
    <div class="party-cell">
      <div class="party-lbl">Bill To</div>
      <div class="party-name"><?= htmlspecialchars($inv['company']) ?></div>
      <div class="party-info">
        <?= $inv['co_address'] ? nl2br(htmlspecialchars($inv['co_address'])) : '' ?>
        <?php if ($inv['co_mobile']): ?><br><?= htmlspecialchars($inv['co_mobile']) ?><?php endif; ?>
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
        <th style="width:20px">SL NO</th>
        <th>Description</th>
        <th class="r" style="width:50px">Qty</th>
        <th style="width:46px">Unit</th>
        <th class="r" style="width:46px">Rate</th>
        <th class="r" style="width:74px">Amount</th>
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
      <?php endforeach; ?>
    </tbody>
  </table>

  <div class="totals-wrap">
    <div class="totals-box">
      <div class="t-row"><span class="t-label">Subtotal</span><span class="t-value"><?= number_format((float)$inv['subtotal'],2) ?></span></div>
      <?php if ((float)$inv['discount']>0): ?>
        <div class="t-row"><span class="t-label">Discount</span><span class="t-value">−<?= number_format((float)$inv['discount'],2) ?></span></div>
      <?php endif; ?>
      <?php if ((float)$inv['tax_pct']>0): ?>
        <div class="t-row"><span class="t-label"><?= htmlspecialchars($taxLabel) ?> (<?= $inv['tax_pct'] ?>%)</span><span class="t-value"><?= number_format((float)$inv['tax_amount'],2) ?></span></div>
      <?php endif; ?>
      <div class="t-row grand"><span class="t-label">Total</span><span class="t-value"><?= number_format((float)$inv['total'],2) ?></span></div>
      <div class="t-row paid-row"><span class="t-label">Paid</span><span class="t-value"><?= number_format($paid,2) ?></span></div>
      <?php if ($due < 0): ?>
      <div class="t-row" style="color:#16a34a;font-weight:700">
          <span class="t-label">Advance Balance</span>
          <span class="t-value"><?= number_format(abs($due),2) ?></span>
      </div>
      <?php else: ?>
      <div class="t-row due-row <?= $due<=0?'zero':'' ?>"><span class="t-label">Balance Due</span><span class="t-value"><?= number_format($due,2) ?></span></div>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($inv['note']): ?>
    <div class="note-block"><div class="note-lbl">Note</div><?= nl2br(htmlspecialchars($inv['note'])) ?></div>
  <?php endif; ?>

  <?php if ($payments): ?>
    <div class="note-lbl" style="margin-bottom:2mm">Payment History</div>
    <table>
      <thead><tr><th>Date</th><th>Method</th><th>Reference</th><th class="r">Amount</th></tr></thead>
      <tbody>
        <?php foreach ($payments as $p): ?>
          <tr>
            <td><?= htmlspecialchars($p['payment_date']) ?></td>
            <td><?= htmlspecialchars(ucfirst(str_replace('_',' ',$p['method']))) ?></td>
            <td><?= htmlspecialchars($p['reference']?:'—') ?></td>
            <td class="num"><?= number_format((float)$p['amount'],2) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>

  <div class="sig-row cols-3">
    <div class="sig-box"><div class="sig-space"></div><div class="sig-line">Received By</div></div>
    <div class="sig-box"><div class="sig-space"></div></div>
    <div class="sig-box"><div class="sig-space"></div><div class="sig-line">Authorized By</div></div>
  </div>

  <div class="doc-footer" id="docFooter"></div>
</div>

<?= print_shared_js($co1,$co2,$footerAddr,$footerEmail,$footerMobile,$footerWebsite) ?>
<script>(function(){ var s=parseInt(localStorage.getItem('erp_print_co'))||1; switchCo(s); initOrientation(); })();</script>
</body>
</html>
