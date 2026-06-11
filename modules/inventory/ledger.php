<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';
require_perm('view');

$pid   = (int)($_GET['id']   ?? 0);
$pname = sanitize($_GET['name'] ?? 'Product');

// ── Filters ────────────────────────────────────────────────
$dateFrom = sanitize($_GET['date_from'] ?? '');
$dateTo   = sanitize($_GET['date_to']   ?? '');
$party    = sanitize($_GET['party']     ?? '');

if (!$pid) {
    http_response_code(400);
    // ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('inventory')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Inventory');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}
include_layout_header('Error', 'inventory');
    echo '<div style="padding:40px;text-align:center"><h2>Error</h2><p>Product ID missing.</p><a href="index.php" class="btn">← Back to Inventory</a></div>';
    include_layout_footer();
    exit;
}

// ── Verify product exists ──────────────────────────────────
$pStmt = db()->prepare("SELECT value FROM dropdown_values WHERE id=? AND type='product'");
$pStmt->execute([$pid]);
$prod = $pStmt->fetch();

if (!$prod) {
    http_response_code(404);
    include_layout_header('Product Not Found', 'inventory');
    echo '<div style="padding:40px;text-align:center"><h2>Product Not Found</h2><p>This product does not exist.</p><a href="index.php" class="btn">← Back to Inventory</a></div>';
    include_layout_footer();
    exit;
}

// ── Fetch ledger transactions ──────────────────────────────
$rows = [];

// 1. Stock IN — single product
$sql1 = "SELECT si.id AS ref_id, si.date, si.created_at, si.shift,
                d.value AS party, sii.qty,
                'in' AS txn_type, NULL AS invoice, NULL AS group_name
         FROM stock_in_items sii
         JOIN stock_in si ON sii.stock_in_id = si.id
         LEFT JOIN dropdown_values d ON si.mfg_id = d.id
         WHERE sii.row_type = 'single' AND sii.product_id = ?";
$p1 = [$pid];
if ($dateFrom) { $sql1 .= ' AND si.date >= ?'; $p1[] = $dateFrom; }
if ($dateTo)   { $sql1 .= ' AND si.date <= ?'; $p1[] = $dateTo;   }
$st = db()->prepare($sql1); $st->execute($p1);
$rows = array_merge($rows, $st->fetchAll());

// 2. Stock IN — group products
$sql2 = "SELECT si.id AS ref_id, si.date, si.created_at, si.shift,
                d.value AS party, sii.qty,
                'in' AS txn_type, NULL AS invoice, gp.name AS group_name
         FROM stock_in_items sii
         JOIN stock_in si ON sii.stock_in_id = si.id
         JOIN group_products gp ON sii.group_id = gp.id
         LEFT JOIN dropdown_values d ON si.mfg_id = d.id
         WHERE sii.row_type = 'group' AND (gp.product1_id = ? OR gp.product2_id = ?)";
$p2 = [$pid, $pid];
if ($dateFrom) { $sql2 .= ' AND si.date >= ?'; $p2[] = $dateFrom; }
if ($dateTo)   { $sql2 .= ' AND si.date <= ?'; $p2[] = $dateTo;   }
$st = db()->prepare($sql2); $st->execute($p2);
$rows = array_merge($rows, $st->fetchAll());

// 3. Stock OUT — single product
$sql3 = "SELECT so.id AS ref_id, so.date, so.created_at, NULL AS shift,
                c.name AS party, soi.qty,
                'out' AS txn_type, so.invoice, NULL AS group_name
         FROM stock_out_items soi
         JOIN stock_out so ON soi.stock_out_id = so.id
         LEFT JOIN companies c ON so.company_id = c.id
         WHERE soi.row_type = 'single' AND soi.product_id = ?";
$p3 = [$pid];
if ($dateFrom) { $sql3 .= ' AND so.date >= ?'; $p3[] = $dateFrom; }
if ($dateTo)   { $sql3 .= ' AND so.date <= ?'; $p3[] = $dateTo;   }
$st = db()->prepare($sql3); $st->execute($p3);
$rows = array_merge($rows, $st->fetchAll());

// 4. Stock OUT — group products
$sql4 = "SELECT so.id AS ref_id, so.date, so.created_at, NULL AS shift,
                c.name AS party, soi.qty,
                'out' AS txn_type, so.invoice, gp.name AS group_name
         FROM stock_out_items soi
         JOIN stock_out so ON soi.stock_out_id = so.id
         JOIN group_products gp ON soi.group_id = gp.id
         LEFT JOIN companies c ON so.company_id = c.id
         WHERE soi.row_type = 'group' AND (gp.product1_id = ? OR gp.product2_id = ?)";
$p4 = [$pid, $pid];
if ($dateFrom) { $sql4 .= ' AND so.date >= ?'; $p4[] = $dateFrom; }
if ($dateTo)   { $sql4 .= ' AND so.date <= ?'; $p4[] = $dateTo;   }
$st = db()->prepare($sql4); $st->execute($p4);
$rows = array_merge($rows, $st->fetchAll());

// ── Sort ───────────────────────────────────────────────────
usort($rows, function ($a, $b) {
    $d = strcmp($a['date'], $b['date']);
    if ($d !== 0) return $d;
    $c = strcmp($a['created_at'], $b['created_at']);
    if ($c !== 0) return $c;
    return (int)$a['ref_id'] - (int)$b['ref_id'];
});

// ── Collect unique parties BEFORE party filter ─────────────
$allParties = [];
foreach ($rows as $r) {
    $p = trim($r['party'] ?? '');
    if ($p && $p !== '—') $allParties[$p] = true;
}
ksort($allParties);

// ── Build ledger with running balance (BEFORE party filter) ─
$balance  = 0.0;
$ledger   = [];
$totalIn  = 0;
$totalOut = 0;

foreach ($rows as $r) {
    $qty  = (float)$r['qty'];
    $isIn = ($r['txn_type'] === 'in');

    if ($isIn) {
        $balance += $qty;
        $qty_in  = number_format($qty, 2);
        $qty_out = '';
    } else {
        $balance -= $qty;
        $qty_in  = '';
        $qty_out = number_format($qty, 2);
    }

    if ($isIn) {
        $shift  = $r['shift'] ?? 'day';
        $refDoc = ($shift === 'night') ? 'Night Shift' : 'Day Shift';
    } else {
        $inv    = trim($r['invoice'] ?? '');
        $refDoc = $inv ?: ('DC #' . $r['ref_id']);
    }

    $ledger[] = [
        'date'         => $r['date'],
        'ref_id'       => $r['ref_id'],
        'ref_doc'      => $refDoc,
        'txn_type'     => $r['txn_type'],
        'party'        => $r['party'] ?? '—',
        'group_name'   => $r['group_name'] ?? '',
        'qty_in'       => $qty_in,
        'qty_out'      => $qty_out,
        'balance'      => number_format($balance, 2),
        'balance_raw'  => $balance,
    ];
}

// ── Apply party filter AFTER balance is built ──────────────
if ($party) {
    $ledger = array_values(array_filter($ledger, function($row) use ($party) {
        return ($row['party'] ?? '') === $party;
    }));
}

// ── Totals from (filtered) visible rows ───────────────────
foreach ($ledger as $row) {
    if ($row['qty_in']  !== '') $totalIn  += (float)str_replace(',', '', $row['qty_in']);
    if ($row['qty_out'] !== '') $totalOut += (float)str_replace(',', '', $row['qty_out']);
}

// ── Live stock (always unfiltered) ────────────────────────
$liveStmt = db()->prepare("
    SELECT
        (SELECT COALESCE(SUM(i.qty),0) FROM stock_in_items i
          WHERE i.row_type='single' AND i.product_id=:pid) +
        (SELECT COALESCE(SUM(i.qty),0) FROM stock_in_items i
          JOIN group_products g ON i.group_id=g.id
          WHERE i.row_type='group' AND (g.product1_id=:pid2 OR g.product2_id=:pid3)) -
        (SELECT COALESCE(SUM(o.qty),0) FROM stock_out_items o
          WHERE o.row_type='single' AND o.product_id=:pid4) -
        (SELECT COALESCE(SUM(o.qty),0) FROM stock_out_items o
          JOIN group_products g ON o.group_id=g.id
          WHERE o.row_type='group' AND (g.product1_id=:pid5 OR g.product2_id=:pid6))
    AS live_bal
");
$liveStmt->execute([':pid'=>$pid,':pid2'=>$pid,':pid3'=>$pid,':pid4'=>$pid,':pid5'=>$pid,':pid6'=>$pid]);
$liveBalance  = (float)($liveStmt->fetchColumn() ?? 0);
$liveStockFmt = number_format($liveBalance, 2);
$isFiltered   = ($dateFrom || $dateTo || $party);

// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Inventory';
$GLOBALS['breadcrumb_page']  = 'Product Ledger';
include_layout_header('Product Ledger — ' . $pname, 'inventory');
?>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px">
    <h2 class="m-0"><?= htmlspecialchars($pname) ?> — Ledger History</h2>
    <a href="index.php" class="btn" style="display:flex;align-items:center;gap:6px">
        <svg class="icon icon-arrow-left icon-16" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-arrow-left"></use></svg>
        Back to Inventory
    </a>
</div>

<div style="display:flex;justify-content:space-between;align-items:center;gap:16px;margin-bottom:16px;padding:16px;background:var(--surface-2);border-radius:var(--radius);flex-wrap:wrap">
    <div>
        <p style="margin:0;font-size:13px;color:var(--text-3);margin-bottom:4px">
            Current Stock<?= $isFiltered ? ' <span style="font-size:11px;opacity:0.7">(live, unfiltered)</span>' : '' ?>
        </p>
        <div style="font-size:24px;font-weight:700;font-family:var(--font-mono);color:<?php
            if ($liveBalance < 0)  echo 'var(--danger)';
            elseif ($liveBalance == 0) echo 'var(--text-3)';
            elseif ($liveBalance < 10) echo '#856404';
            else echo 'var(--success)';
        ?>"><?= htmlspecialchars($liveStockFmt) ?> pcs</div>
    </div>
    <div style="display:flex;gap:20px;flex-wrap:wrap">
        <div class="text-right">
            <p style="margin:0;font-size:12px;color:var(--text-3);margin-bottom:4px">
                <svg class="icon icon-cloud-upload icon-12 icon-sw-25 icon-success" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-cloud-upload"></use></svg>
                Total Received<?= $isFiltered ? ' <span style="opacity:.6">(filtered)</span>' : '' ?>
            </p>
            <p style="margin:0;font-size:18px;font-weight:700;font-family:var(--font-mono);color:var(--success)"><?= number_format($totalIn, 2) ?> pcs</p>
        </div>
        <div style="text-align:right;border-left:1px solid var(--border);padding-left:20px">
            <p style="margin:0;font-size:12px;color:var(--text-3);margin-bottom:4px">
                <svg class="icon icon-cloud-download icon-12 icon-sw-25 icon-danger" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-cloud-download"></use></svg>
                Total Delivered<?= $isFiltered ? ' <span style="opacity:.6">(filtered)</span>' : '' ?>
            </p>
            <p style="margin:0;font-size:18px;font-weight:700;font-family:var(--font-mono);color:var(--danger)"><?= number_format($totalOut, 2) ?> pcs</p>
        </div>
    </div>
</div>

<div style="background:var(--surface-2);border:1px solid var(--border);border-radius:var(--radius);padding:14px 16px;margin-bottom:16px">
    <form method="GET" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap">
        <input type="hidden" name="id"   value="<?= $pid ?>">
        <input type="hidden" name="name" value="<?= htmlspecialchars($pname, ENT_QUOTES) ?>">

        <div style="display:flex;flex-direction:column;gap:4px;min-width:140px">
            <label style="font-size:12px;color:var(--text-3);font-weight:500">Date From</label>
            <input type="date" name="date_from" class="form-control form-control-sm"
                   value="<?= htmlspecialchars($dateFrom) ?>">
        </div>
        <div style="display:flex;flex-direction:column;gap:4px;min-width:140px">
            <label style="font-size:12px;color:var(--text-3);font-weight:500">Date To</label>
            <input type="date" name="date_to" class="form-control form-control-sm"
                   value="<?= htmlspecialchars($dateTo) ?>">
        </div>
        <div style="display:flex;flex-direction:column;gap:4px;min-width:180px">
            <label style="font-size:12px;color:var(--text-3);font-weight:500">Party / Customer</label>
            <select name="party" class="form-control form-control-sm">
                <option value="">— All Parties —</option>
                <?php foreach (array_keys($allParties) as $pt): ?>
                    <option value="<?= htmlspecialchars($pt, ENT_QUOTES) ?>"
                        <?= ($party === $pt) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($pt) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="display:flex;gap:8px;padding-top:20px">
            <button type="submit" class="btn btn-primary">
                <svg class="icon icon-search icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-search"></use></svg>
                Filter
            </button>
            <?php if ($isFiltered): ?>
            <a href="ledger.php?id=<?= $pid ?>&amp;name=<?= urlencode($pname) ?>" class="btn btn-ghost">✕ Clear</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if (empty($ledger)): ?>
    <div style="padding:60px 20px;text-align:center;color:var(--text-3)">
        <svg class="icon icon-file icon-48 icon-sw-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-file"></use></svg>
        <p style="margin:0;font-size:14px">
            <?= $isFiltered ? 'No transactions found for the selected filters.' : 'No stock movements recorded for this product yet.' ?>
        </p>
    </div>
<?php else: ?>
    <div style="overflow-x:auto;background:var(--surface-1);border-radius:var(--radius);border:1px solid var(--border)">
        <table style="width:100%;border-collapse:collapse;font-size:13px">
            <thead>
                <tr style="background:var(--surface-2);border-bottom:1px solid var(--border)">
                    <th style="padding:12px 16px;text-align:left;color:var(--text-3);font-weight:600;width:50px">SL</th>
                    <th style="padding:12px 16px;text-align:left;color:var(--text-3);font-weight:600;width:110px">Date</th>
                    <th style="padding:12px 16px;text-align:center;color:var(--text-3);font-weight:600;width:70px">Type</th>
                    <th style="padding:12px 16px;text-align:left;color:var(--text-3);font-weight:600">Product Name</th>
                    <th style="padding:12px 16px;text-align:left;color:var(--text-3);font-weight:600">Party / Details</th>
                    <th style="padding:12px 16px;text-align:right;color:var(--text-3);font-weight:600;width:100px">Received</th>
                    <th style="padding:12px 16px;text-align:right;color:var(--text-3);font-weight:600;width:100px">Delivered</th>
                    <th style="padding:12px 16px;text-align:right;color:var(--text-3);font-weight:600;width:120px">Balance<?= $isFiltered ? ' <span style="font-size:10px;font-weight:400;opacity:0.6">(at txn)</span>' : '' ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($ledger as $idx => $row):
                    $isIn     = ($row['txn_type'] === 'in');
                    $balRaw   = (float)($row['balance_raw'] ?? 0);
                    $balColor = $balRaw < 0 ? 'var(--danger)' : 'var(--text-1)';
                    $rowBg    = $isIn ? 'rgba(16,185,129,.04)' : 'rgba(239,68,68,.04)';

                    // Shift setup
                    $isNight    = ($isIn && $row['ref_doc'] === 'Night Shift');
                    $shiftColor = $isNight ? '#6366f1' : '#f59e0b';
                    $shiftIconD = '<svg class="icon icon-sun icon-11" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-sun"></use></svg>';
                    $shiftIconN = '<svg class="icon icon-moon icon-11" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-moon"></use></svg>';
                    $shiftIcon  = $isNight ? $shiftIconN : $shiftIconD;
                ?>
                <tr style="background:<?= $rowBg ?>;border-bottom:1px solid var(--border)">
                    <td style="padding:12px 16px;color:var(--text-3)"><?= $idx + 1 ?></td>
                    
                    <td style="padding:12px 16px;white-space:nowrap">
                        <div style="font-variant-numeric:tabular-nums;font-weight:500;margin-bottom:4px"><?= htmlspecialchars($row['date'] ?? '') ?></div>
                        <?php if ($isIn): ?>
                            <span style="display:inline-flex;align-items:center;gap:3px;padding:1px 5px;background:<?= $shiftColor ?>15;color:<?= $shiftColor ?>;border-radius:3px;font-size:10px;font-weight:600;border:1px solid <?= $shiftColor ?>30">
                                <?= $shiftIcon ?>
                                <?= $isNight ? 'Night' : 'Day' ?>
                            </span>
                        <?php endif; ?>
                    </td>

                    <td style="padding:12px 16px;text-align:center">
                        <?php if ($isIn): ?>
                            <span style="display:inline-block;padding:3px 8px;background:var(--success);color:#fff;border-radius:4px;font-size:10px;font-weight:600;letter-spacing:.5px">IN</span>
                        <?php else: ?>
                            <span style="display:inline-block;padding:3px 8px;background:var(--danger);color:#fff;border-radius:4px;font-size:10px;font-weight:600;letter-spacing:.5px">OUT</span>
                        <?php endif; ?>
                    </td>

                    <td style="padding:12px 16px;font-weight:500">
                        <?php if (!empty($row['group_name'])): ?>
                            <span style="color:var(--text-1)"><?= htmlspecialchars($row['group_name']) ?></span>
                            <div style="font-size:11px;color:var(--text-3);font-weight:400;margin-top:2px">Part of group transaction</div>
                        <?php else: ?>
                            <span class="c-text2"><?= htmlspecialchars($pname) ?></span>
                        <?php endif; ?>
                    </td>

                    <td style="padding:12px 16px">
                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                            <?php if ($isIn): ?>
                                <span style="display:inline-flex;align-items:center;gap:4px;padding:2px 6px;background:var(--surface-3);color:var(--text-2);border-radius:4px;font-size:11px;font-weight:600;border:1px solid var(--border)">
                                    <svg class="icon icon-file icon-11" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-file"></use></svg>
                                    GRN #<?= htmlspecialchars($row['ref_id']) ?>
                                </span>
                            <?php else: ?>
                                <span style="display:inline-flex;align-items:center;gap:4px;padding:2px 6px;background:var(--surface-3);color:var(--text-2);border-radius:4px;font-size:11px;font-weight:600;border:1px solid var(--border)">
                                    <svg class="icon icon-file icon-11" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-file"></use></svg>
                                    <?= htmlspecialchars($row['ref_doc']) ?>
                                </span>
                            <?php endif; ?>

                            <span style="font-weight:500;color:var(--text-1)"><?= htmlspecialchars($row['party'] ?? '—') ?></span>
                        </div>
                    </td>

                    <td style="padding:12px 16px;text-align:right;font-family:var(--font-mono);font-weight:700">
                        <?php if ($row['qty_in'] !== ''): ?>
                            <span class="c-success">+<?= htmlspecialchars($row['qty_in']) ?></span>
                        <?php else: ?>
                            <span style="color:var(--text-4)">—</span>
                        <?php endif; ?>
                    </td>

                    <td style="padding:12px 16px;text-align:right;font-family:var(--font-mono);font-weight:700">
                        <?php if ($row['qty_out'] !== ''): ?>
                            <span class="c-danger">−<?= htmlspecialchars($row['qty_out']) ?></span>
                        <?php else: ?>
                            <span style="color:var(--text-4)">—</span>
                        <?php endif; ?>
                    </td>

                    <td style="padding:12px 16px;text-align:right;font-family:var(--font-mono);font-weight:700;color:<?= $balColor ?>">
                        <?= htmlspecialchars($row['balance']) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr style="background:var(--surface-2);font-weight:700;border-top:2px solid var(--border)">
                    <td colspan="5" style="padding:12px 16px;text-align:right;font-size:12px;color:var(--text-2)">TOTALS</td>
                    <td style="padding:12px 16px;text-align:right;font-family:var(--font-mono);color:var(--success)"><?= number_format($totalIn, 2) ?></td>
                    <td style="padding:12px 16px;text-align:right;font-family:var(--font-mono);color:var(--danger)"><?= number_format($totalOut, 2) ?></td>
                    <td style="padding:12px 16px;text-align:right;font-family:var(--font-mono);color:<?php
                        $footerBal = !empty($ledger) ? (float)end($ledger)['balance_raw'] : $liveBalance;
                        echo $footerBal < 0 ? 'var(--danger)' : 'var(--text-1)';
                    ?>">
                        <?= number_format($footerBal, 2) ?>
                        <?php if ($isFiltered): ?>
                            <div style="font-size:10px;font-weight:400;color:var(--text-3);margin-top:2px">period end</div>
                        <?php endif; ?>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
<?php endif; ?>

<div style="margin-top:24px">
    <a href="index.php" class="btn" style="display:inline-flex;align-items:center;gap:6px">
        <svg class="icon icon-arrow-left icon-16" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-arrow-left"></use></svg>
        Back to Inventory
    </a>
</div>

<?php include_layout_footer(); ?>