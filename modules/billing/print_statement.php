<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('billing_stmt')) {
    http_response_code(404);
    header('Location: ' . APP_BASE . '/index.php');
    exit;
}

require_once '../../includes/print_shared.php';

$company_id = (int)($_GET['company_id'] ?? 0);
$from       = trim($_GET['from'] ?? '');
$to         = trim($_GET['to']   ?? '');

if (!$company_id) print_error('Missing company_id');

$company = db()->prepare('SELECT * FROM companies WHERE id=?');
$company->execute([$company_id]);
$company = $company->fetch();
if (!$company) print_error('Company not found');

$profile    = db()->query('SELECT * FROM company_profile WHERE id=1')->fetch();
$themeColor = $profile['theme_color'] ?? '#0969da';

$co1 = ['name'=>$profile['company_name']??'','slogan'=>$profile['slogan']??'','logo'=>!empty($profile['logo'])?UPLOAD_URL.$profile['logo']:'','address'=>$profile['address']??'','mobile'=>$profile['mobile']??'','color'=>$profile['theme_color']??'#0969da'];
$co2 = ['name'=>$profile['company_name_2']??'','slogan'=>$profile['slogan_2']??'','logo'=>!empty($profile['logo_2'])?UPLOAD_URL.$profile['logo_2']:'','address'=>$profile['address']??'','mobile'=>$profile['mobile']??'','color'=>$profile['theme_color_2']??'#7c3aed'];
$footerAddr=$profile['address']??''; $footerEmail=$profile['email']??''; $footerMobile=$profile['mobile']??''; $footerWebsite=$profile['website']??'';

// ── Build ledger ──
$ledger  = [];
$iWhere  = "inv.company_id=? AND inv.status != 'void'";
$iParams = [$company_id];
if ($from) { $iWhere .= ' AND inv.invoice_date >= ?'; $iParams[] = $from; }
if ($to)   { $iWhere .= ' AND inv.invoice_date <= ?'; $iParams[] = $to;   }

$iStmt = db()->prepare("
    SELECT inv.id, inv.invoice_date AS date, inv.invoice_no AS ref,
           inv.total AS debit, inv.status, inv.invoice_type, inv.manual_di_no,
           COALESCE(so.invoice,'') AS so_invoice_no
    FROM invoices inv
    LEFT JOIN stock_out so ON inv.stock_out_id = so.id
    WHERE $iWhere ORDER BY inv.invoice_date, inv.id");
$iStmt->execute($iParams);
foreach ($iStmt->fetchAll() as $r) {
    $di_ref = ($r['invoice_type'] ?? 'delivery') === 'delivery'
        ? $r['so_invoice_no']
        : ($r['manual_di_no'] ?? '');
    $ii = db()->prepare("SELECT description, qty, unit, unit_price FROM invoice_items WHERE invoice_id=? ORDER BY sort_order, id");
    $ii->execute([$r['id']]);
    $ledger[] = ['date'=>$r['date'],'type'=>'Invoice','ref'=>$r['ref'],'debit'=>(float)$r['debit'],'credit'=>0,'note'=>$r['status'],'inv_id'=>$r['id'],'di_ref'=>$di_ref,'items'=>$ii->fetchAll()];
}

$pWhere  = 'p.company_id=?';
$pParams = [$company_id];
if ($from) { $pWhere .= ' AND p.payment_date >= ?'; $pParams[] = $from; }
if ($to)   { $pWhere .= ' AND p.payment_date <= ?'; $pParams[] = $to;   }

$pStmt = db()->prepare("
    SELECT p.id, p.payment_date AS date,
           COALESCE(NULLIF(p.mr_no,''), CONCAT('MR-',LPAD(p.id,5,'0'))) AS ref,
           p.amount, p.method, p.reference, p.invoice_id
    FROM payments p JOIN invoices inv ON p.invoice_id = inv.id
    WHERE $pWhere AND inv.status != 'void' ORDER BY p.payment_date, p.id");
$pStmt->execute($pParams);
foreach ($pStmt->fetchAll() as $r) {
    $note = ucfirst($r['method']); if ($r['reference']) $note .= ' '.$r['reference'];
    $ledger[] = ['date'=>$r['date'],'type'=>'Payment','ref'=>$r['ref'],'debit'=>0,'credit'=>(float)$r['amount'],'note'=>$note,'inv_id'=>$r['invoice_id'],'items'=>[],'di_ref'=>''];
}

usort($ledger, fn($a,$b) => $a['date'] <=> $b['date'] ?: ($a['type']==='Invoice' ? -1 : 1));

$balance = 0;
foreach ($ledger as &$row) {
    $balance += $row['debit'] - $row['credit'];
    $row['balance'] = round($balance, 2);
}
unset($row);

$total_invoiced = array_sum(array_column($ledger, 'debit'));
$total_paid     = array_sum(array_column($ledger, 'credit'));
$outstanding    = round($total_invoiced - $total_paid, 2);
$dateRange      = ($from || $to) ? (($from?:'—').' to '.($to?:'—')) : 'All Time';

// fmtQty() removed — use format_qty() from includes/config.php (already required above)
function fmtQty($v): string { return format_qty($v); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Party Ledger — <?= htmlspecialchars($company['name']) ?></title>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/print-shared.css">
<?= print_root_css($themeColor) ?>
<link rel="stylesheet" href="../../assets/css/print-statement.css">
</head>
<body>

<!-- Screen toolbar -->
<div class="toolbar">
  <span class="tb-title">Party Ledger</span>
  <span class="tb-doc"><?= htmlspecialchars($company['name']) ?></span>
  <div class="tb-divider"></div>
  <span class="tb-lbl">Print As:</span>
  <div class="co-switch">
    <button id="coBtnCo1" class="active" onclick="switchCo(1)"><?= htmlspecialchars($co1['name']?:'Company 1') ?></button>
    <button id="coBtnCo2" onclick="switchCo(2)"><?= htmlspecialchars($co2['name']?:'Company 2') ?></button>
  </div>
  <div class="tb-divider"></div>
  <span class="tb-lbl">Layout:</span>
  <div class="orient-switch">
    <button id="orientBtnPortrait"  class="active btn-icon-xs" onclick="setOrientation('portrait')">
        <svg class="icon icon-smartphone icon-12" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-smartphone"></use></svg>
        Portrait
    </button>
    <button id="orientBtnLandscape" onclick="setOrientation('landscape')" class="btn-icon-xs">
        <svg class="icon icon-tablet icon-12" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-tablet"></use></svg>
            Landscape
        </button>
    </div>
  <span class="tb-sep"></span>
  <button class="tb-btn tb-btn-ghost" onclick="goBack()" title="Go back"><svg class="icon icon-arrow-left icon-14" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-arrow-left"></use></svg> Back</button>
  <button class="tb-btn tb-btn-primary" onclick="window.print()" title="Print"><svg class="icon icon-print icon-14" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg> Print</button>
</div>

<div class="page">

  <!-- Header -->
  <div class="doc-header">
    <div class="brand-block">
      <img id="headerLogo" class="brand-logo" src="" alt="" style="display:none">
      <div>
        <div class="brand-name"   id="headerName"></div>
        <div class="brand-slogan" id="headerSlogan" style="display:none"></div>
      </div>
    </div>
    <div class="doc-meta">
      <div class="doc-label">Party Ledger</div>
      <div class="doc-number" style="font-size:13pt"><?= htmlspecialchars($company['name']) ?></div>
      <div class="doc-dates">Period &ensp;<strong><?= htmlspecialchars($dateRange) ?></strong></div>
    </div>
  </div>

  <!-- Party strip -->
  <div class="parties">
    <div class="party-cell">
      <div class="party-lbl">Party / Customer</div>
      <div class="party-name"><?= sanitize($company['name']) ?></div>
      <div class="party-info">
        <?= $company['address'] ? nl2br(sanitize($company['address'])) : '' ?>
        <?php if ($company['mobile']): ?><br><?= sanitize($company['mobile']) ?><?php endif; ?>
      </div>
    </div>
    <div class="party-div"></div>
    <div class="party-cell">
      <div class="party-lbl">Prepared By</div>
      <div class="party-name" id="fromName"></div>
      <div class="party-info" id="fromInfo"></div>
    </div>
  </div>

  

  <!-- ── Ledger table ── -->
  <table>
    <thead>
      <tr>
        <th class="c-sn">#</th>
        <th class="c-date">Date</th>
        <th class="c-type">Type</th>
        <th class="c-bill">Bill No</th>
        <th class="c-so">DI No</th>
        <th class="c-desc">Description</th>
        <th class="c-qty r">Qty</th>
        <th class="c-rate r">Rate</th>
        <th class="c-amt r">Amount</th>
        <th class="c-dr r">Debit</th>
        <th class="c-cr r">Credit</th>
        <th class="c-bal r">Balance</th>
      </tr>
    </thead>
    <tbody>
    <?php if (empty($ledger)): ?>
      <tr><td colspan="12" style="text-align:center;padding:10pt;color:var(--ink-mid)">No records found.</td></tr>
    <?php else:
      $sn = 0;
      foreach ($ledger as $entry):
        $isInv   = $entry['type'] === 'Invoice';
        $balPos  = $entry['balance'] >  0.005;
        $balNeg  = $entry['balance'] < -0.005;
        $balClr  = $balPos ? 'var(--red)' : ($balNeg ? 'var(--green)' : 'var(--ink-light)');

        if ($isInv && !empty($entry['items'])):
          $total = count($entry['items']);
          foreach ($entry['items'] as $idx => $it):
            $sn++;
            $isFirst = $idx === 0;
            $isLast  = $idx === $total - 1;
            $qty     = (float)$it['qty'];
            $rate    = (float)$it['unit_price'];
            $amount  = $qty * $rate;
            $unit    = $it['unit'] ? ' '.htmlspecialchars($it['unit']) : '';
    ?>
      <tr class="inv-row<?= $isLast ? ' last-item' : '' ?>">
        <td class="c-sn rn"><?= $sn ?></td>
        <td class="c-date sm"><?= $isFirst ? htmlspecialchars($entry['date']) : '' ?></td>
        <td class="c-type"><?= $isFirst ? '<span class="tag tag-a">Invoice</span>' : '' ?></td>
        <td class="c-bill mono sm"><?= $isFirst ? htmlspecialchars($entry['ref']) : '' ?></td>
        <td class="c-so mono sm mid"><?= $isFirst ? htmlspecialchars($entry['di_ref']?:'—') : '' ?></td>
        <td class="c-desc"><?= htmlspecialchars($it['description']) ?></td>
        <td class="c-qty mono sm"><?= fmtQty($qty) ?><?= $unit ?></td>
        <td class="c-rate mono sm"><?= number_format($rate, 2) ?></td>
        <td class="c-amt mono sm"><?= number_format($amount, 2) ?></td>
        <td class="c-dr num"><?= $isLast ? '<strong>'.number_format($entry['debit'],2).'</strong>' : '' ?></td>
        <td class="c-cr num" style="color:var(--green)">—</td>
        <td class="c-bal num" style="color:<?= $balClr ?>"><?= $isLast ? number_format($entry['balance'],2) : '' ?></td>
      </tr>
    <?php
          endforeach;

        elseif ($isInv):
          // invoice with no items
          $sn++;
    ?>
      <tr class="inv-row last-item">
        <td class="c-sn rn"><?= $sn ?></td>
        <td class="c-date sm"><?= htmlspecialchars($entry['date']) ?></td>
        <td class="c-type"><span class="tag tag-a">Invoice</span></td>
        <td class="c-bill mono sm"><?= htmlspecialchars($entry['ref']) ?></td>
        <td class="c-so mono sm mid"><?= htmlspecialchars($entry['di_ref']?:'—') ?></td>
        <td class="c-desc mid" style="font-style:italic">—</td>
        <td></td><td></td><td></td>
        <td class="c-dr num"><?= number_format($entry['debit'],2) ?></td>
        <td class="c-cr num" style="color:var(--green)">—</td>
        <td class="c-bal num" style="color:<?= $balClr ?>"><?= number_format($entry['balance'],2) ?></td>
      </tr>
    <?php
        else:
          // Payment row
          $sn++;
    ?>
      <tr class="pmt-row">
        <td class="c-sn rn"><?= $sn ?></td>
        <td class="c-date sm"><?= htmlspecialchars($entry['date']) ?></td>
        <td class="c-type"><span class="tag tag-g">Payment</span></td>
        <td class="c-bill mono sm"><?= htmlspecialchars($entry['ref']) ?></td>
        <td class="c-so mid sm">—</td>
        <td class="c-desc mid" style="font-style:italic"><?= htmlspecialchars($entry['note']?:'Payment received') ?></td>
        <td></td><td></td><td></td>
        <td class="c-dr num">—</td>
        <td class="c-cr num" style="color:var(--green)"><?= number_format($entry['credit'],2) ?></td>
        <td class="c-bal num" style="color:<?= $balClr ?>"><?= number_format($entry['balance'],2) ?></td>
      </tr>
    <?php
        endif;
      endforeach;
    ?>
    <!-- Grand total row -->
    <tr style="background:var(--ink);color:#fff">
      <td colspan="9" style="text-align:right;font-size:7pt;font-weight:700;text-transform:uppercase;letter-spacing:.1em;padding:5pt 6pt">Grand Total</td>
      <td class="num" style="color:#fca5a5;font-weight:700;font-size:9.5pt"><?= number_format($total_invoiced,2) ?></td>
      <td class="num" style="color:#86efac;font-weight:700;font-size:9.5pt"><?= number_format($total_paid,2) ?></td>
      <td class="num" style="color:<?= $outstanding>0?'#fca5a5':($outstanding<0?'#86efac':'#fff') ?>;font-weight:700;font-size:9.5pt"><?= ($outstanding<0?'Adv: ':'').number_format(abs($outstanding),2) ?></td>
    </tr>
    <?php endif; ?>
    </tbody>
  </table>

  

  <!-- Signatures -->
  <div class="sig-row cols-2">
    <div class="sig-box"><div class="sig-space"></div><div class="sig-line">Prepared By</div></div>
    <div class="sig-box"><div class="sig-space"></div><div class="sig-line">Acknowledged By — <?= sanitize($company['name']) ?></div></div>
  </div>

  <div class="doc-footer" id="docFooter"></div>
  
</div>

<?= print_shared_js($co1,$co2,$footerAddr,$footerEmail,$footerMobile,$footerWebsite) ?>
<script>(function(){ var s=parseInt(localStorage.getItem('erp_print_co'))||1; switchCo(s); initOrientation(); })();</script>
</body>
</html>
