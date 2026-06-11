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

$pmt = db()->prepare('
    SELECT p.*,
           i.invoice_no, i.invoice_date, i.total AS inv_total,
           c.name AS company, c.address AS co_address, c.mobile AS co_mobile
    FROM payments p
    JOIN invoices i ON p.invoice_id = i.id
    JOIN companies c ON p.company_id = c.id
    WHERE p.id = ?');
$pmt->execute([$id]);
$pmt = $pmt->fetch();
if (!$pmt) print_error('Payment not found');

/* Auto-generate MR no if blank (legacy rows) */
$mr_no = $pmt['mr_no'] ?: ('MR-' . str_pad($id, 5, '0', STR_PAD_LEFT));

/* Method label */
$methodLabel = [
    'cash'          => 'Cash',
    'bank_transfer' => 'Bank Transfer',
    'cheque'        => 'Cheque',
    'other'         => 'Other',
][$pmt['method']] ?? ucfirst($pmt['method']);

/* Amount in words — BD numbering (Crore → Lakh → Thousand → Hundred) */
function amountInWords(float $amount): string {
    $ones = ['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine',
             'Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen',
             'Seventeen','Eighteen','Nineteen'];
    $tens = ['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];

    function convertHundreds(int $n, array $ones, array $tens): string {
        $out = '';
        if ($n >= 100) { $out .= $ones[(int)($n/100)] . ' Hundred '; $n %= 100; }
        if ($n >= 20)  { $out .= $tens[(int)($n/10)]; if ($n%10) $out .= '-' . $ones[$n%10]; }
        elseif ($n > 0){ $out .= $ones[$n]; }
        return trim($out);
    }

    $intPart  = (int)floor($amount);
    $fracPart = (int)round(($amount - $intPart) * 100);

    if ($intPart === 0) {
        $words = 'Zero';
    } else {
        $parts = [];
        // P7A-3 fix: BD numbering — Crore (10,000,000), Lakh (100,000), Thousand, remainder
        if ($intPart >= 10000000) {
            $crore = (int)($intPart / 10000000);
            $parts[] = convertHundreds($crore, $ones, $tens) . ' Crore';
            $intPart %= 10000000;
        }
        if ($intPart >= 100000) {
            $lakh = (int)($intPart / 100000);
            $parts[] = convertHundreds($lakh, $ones, $tens) . ' Lakh';
            $intPart %= 100000;
        }
        if ($intPart >= 1000) {
            $thou = (int)($intPart / 1000);
            $parts[] = convertHundreds($thou, $ones, $tens) . ' Thousand';
            $intPart %= 1000;
        }
        if ($intPart > 0) {
            $parts[] = convertHundreds($intPart, $ones, $tens);
        }
        $words = implode(' ', array_filter($parts));
    }

    if ($fracPart > 0) $words .= ' and ' . $fracPart . '/100';
    return $words . ' Only';
}
$amountWords = amountInWords((float)$pmt['amount']);

$profile    = db()->query('SELECT * FROM company_profile WHERE id=1')->fetch();
$themeColor = $profile['theme_color'] ?? '#0969da';

$co1 = ['name'=>$profile['company_name']??'','slogan'=>$profile['slogan']??'','logo'=>!empty($profile['logo'])?UPLOAD_URL.$profile['logo']:'','address'=>$profile['address']??'','mobile'=>$profile['mobile']??'','color'=>$profile['theme_color']??'#0969da'];
$co2 = ['name'=>$profile['company_name_2']??'','slogan'=>$profile['slogan_2']??'','logo'=>!empty($profile['logo_2'])?UPLOAD_URL.$profile['logo_2']:'','address'=>$profile['address']??'','mobile'=>$profile['mobile']??'','color'=>$profile['theme_color_2']??'#7c3aed'];
$footerAddr=$profile['address']??''; $footerEmail=$profile['email']??''; $footerMobile=$profile['mobile']??''; $footerWebsite=$profile['website']??'';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Money Receipt <?= htmlspecialchars($mr_no) ?></title>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/print-shared.css">
<?= print_root_css($themeColor) ?>
<link rel="stylesheet" href="../../assets/css/print-money-receipt.css">
</head>
<body>

<div class="toolbar">
  <span class="tb-title">Money Receipt</span>
  <span class="tb-doc"><?= htmlspecialchars($mr_no) ?></span>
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

<div class="page" style="position:relative">

  <div class="mr-stamp">RECEIVED</div>

  <!-- Document header -->
  <div class="doc-header">
    <div class="brand-block">
      <img id="headerLogo" class="brand-logo" src="" alt="" style="display:none">
      <div>
        <div class="brand-name" id="headerName"></div>
        <div class="brand-slogan" id="headerSlogan" style="display:none"></div>
      </div>
    </div>
    <div class="doc-meta">
      <div class="doc-label">Money Receipt</div>
      <div class="doc-number"><?= htmlspecialchars($mr_no) ?></div>
      <div class="doc-dates">
        Date:&ensp;<strong><?= htmlspecialchars($pmt['payment_date']) ?></strong>
      </div>
    </div>
  </div>

  <!-- Receipt box -->
  <div class="mr-box">

    <!-- Received From -->
    <div class="mr-received-from">
      <span class="rf-lbl">Received From</span>
      <span class="rf-val"><?= htmlspecialchars($pmt['company']) ?></span>
    </div>

    <!-- Amount -->
    <div class="mr-amount-row">
      <div class="mr-amount-box">
        <div class="mr-amount-lbl">Amount</div>
        <div class="mr-amount-val"><?= number_format((float)$pmt['amount'], 2) ?></div>
      </div>
      <div class="mr-amount-words">
        <strong>In Words</strong>
        <?= htmlspecialchars($amountWords) ?>
      </div>
    </div>

    <!-- Details grid -->
    <div class="mr-detail-grid">
      <div class="mr-detail-chip">
        <div class="mr-detail-lbl">Payment Method</div>
        <div class="mr-detail-val"><?= htmlspecialchars($methodLabel) ?></div>
      </div>
      <div class="mr-detail-chip">
        <div class="mr-detail-lbl">Against Invoice</div>
        <div class="mr-detail-val" style="font-family:'IBM Plex Mono',monospace"><?= htmlspecialchars($pmt['invoice_no']) ?></div>
      </div>
      <div class="mr-detail-chip">
        <div class="mr-detail-lbl">Invoice Date</div>
        <div class="mr-detail-val"><?= htmlspecialchars($pmt['invoice_date']) ?></div>
      </div>
    </div>

    <!-- Reference row -->
    <?php if ($pmt['reference']): ?>
    <div class="mr-ref-row">
      <div class="mr-ref-item">
        <span class="mr-ref-lbl">Cheque / Ref</span>
        <span class="mr-ref-val"><?= htmlspecialchars($pmt['reference']) ?></span>
      </div>
    </div>
    <?php endif; ?>

    <!-- Note -->
    <?php if ($pmt['note']): ?>
    <div class="mr-note"><?= nl2br(htmlspecialchars($pmt['note'])) ?></div>
    <?php endif; ?>

  </div><!-- /mr-box -->

  <!-- Signatures -->
  <div class="sig-row cols-2" style="margin-top:8mm">
    <div class="sig-box"><div class="sig-space"></div><div class="sig-line">Received By</div></div>
    <div class="sig-box"><div class="sig-space"></div><div class="sig-line">Authorized By</div></div>
  </div>

  <div class="doc-footer" id="docFooter"></div>

</div>

<?= print_shared_js($co1,$co2,$footerAddr,$footerEmail,$footerMobile,$footerWebsite) ?>
<script>(function(){ var s=parseInt(localStorage.getItem('erp_print_co'))||1; switchCo(s); initOrientation(); })();</script>
</body>
</html>
