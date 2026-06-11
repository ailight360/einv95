<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';
require_perm('view');

$gid      = (int)($_GET['id']        ?? 0);
$gname    = sanitize($_GET['name']   ?? 'Group');
$dateFrom = sanitize($_GET['date_from'] ?? '');
$dateTo   = sanitize($_GET['date_to']   ?? '');
$party    = sanitize($_GET['party']     ?? '');

if (!$gid) {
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
    echo '<div style="padding:40px;text-align:center"><h2>Error</h2><p>Group ID missing.</p>'
       . '<a href="index.php" class="btn">← Back to Inventory</a></div>';
    include_layout_footer();
    exit;
}

// ── Group meta ─────────────────────────────────────────────
$gStmt = db()->prepare("
    SELECT g.*, p1.value AS p1_name, p2.value AS p2_name
    FROM group_products g
    JOIN dropdown_values p1 ON g.product1_id = p1.id
    JOIN dropdown_values p2 ON g.product2_id = p2.id
    WHERE g.id = ?
");
$gStmt->execute([$gid]);
$group = $gStmt->fetch();

if (!$group) {
    http_response_code(404);
    include_layout_header('Group Not Found', 'inventory');
    echo '<div style="padding:40px;text-align:center"><h2>Group Not Found</h2>'
       . '<p>This group does not exist.</p><a href="index.php" class="btn">← Back to Inventory</a></div>';
    include_layout_footer();
    exit;
}

$p1id   = (int)$group['product1_id'];
$p2id   = (int)$group['product2_id'];
$p1Name = $group['p1_name'];
$p2Name = $group['p2_name'];

// ── Fetch all 4 transaction types ─────────────────────────
$rows = [];

// 1. Group direct IN
$sql = "SELECT si.id AS ref_id, si.date, si.created_at, si.shift,
               d.value AS party, sii.qty, 'in_group' AS txn_type, NULL AS invoice
        FROM stock_in_items sii
        JOIN stock_in si ON sii.stock_in_id = si.id
        LEFT JOIN dropdown_values d ON si.mfg_id = d.id
        WHERE sii.row_type = 'group' AND sii.group_id = ?";
$p = [$gid];
if ($dateFrom) { $sql .= ' AND si.date >= ?'; $p[] = $dateFrom; }
if ($dateTo)   { $sql .= ' AND si.date <= ?'; $p[] = $dateTo; }
$st = db()->prepare($sql); $st->execute($p);
$rows = array_merge($rows, $st->fetchAll());

// 2. P1 individual IN
$sql = "SELECT si.id AS ref_id, si.date, si.created_at, si.shift,
               d.value AS party, sii.qty, 'in_p1' AS txn_type, NULL AS invoice
        FROM stock_in_items sii
        JOIN stock_in si ON sii.stock_in_id = si.id
        LEFT JOIN dropdown_values d ON si.mfg_id = d.id
        WHERE sii.row_type = 'single' AND sii.product_id = ?";
$p = [$p1id];
if ($dateFrom) { $sql .= ' AND si.date >= ?'; $p[] = $dateFrom; }
if ($dateTo)   { $sql .= ' AND si.date <= ?'; $p[] = $dateTo; }
$st = db()->prepare($sql); $st->execute($p);
$rows = array_merge($rows, $st->fetchAll());

// 3. P2 individual IN
$sql = "SELECT si.id AS ref_id, si.date, si.created_at, si.shift,
               d.value AS party, sii.qty, 'in_p2' AS txn_type, NULL AS invoice
        FROM stock_in_items sii
        JOIN stock_in si ON sii.stock_in_id = si.id
        LEFT JOIN dropdown_values d ON si.mfg_id = d.id
        WHERE sii.row_type = 'single' AND sii.product_id = ?";
$p = [$p2id];
if ($dateFrom) { $sql .= ' AND si.date >= ?'; $p[] = $dateFrom; }
if ($dateTo)   { $sql .= ' AND si.date <= ?'; $p[] = $dateTo; }
$st = db()->prepare($sql); $st->execute($p);
$rows = array_merge($rows, $st->fetchAll());

// 4. Group OUT
$sql = "SELECT so.id AS ref_id, so.date, so.created_at, NULL AS shift,
               c.name AS party, soi.qty, 'out' AS txn_type, so.invoice
        FROM stock_out_items soi
        JOIN stock_out so ON soi.stock_out_id = so.id
        LEFT JOIN companies c ON so.company_id = c.id
        WHERE soi.row_type = 'group' AND soi.group_id = ?";
$p = [$gid];
if ($dateFrom) { $sql .= ' AND so.date >= ?'; $p[] = $dateFrom; }
if ($dateTo)   { $sql .= ' AND so.date <= ?'; $p[] = $dateTo; }
$st = db()->prepare($sql); $st->execute($p);
$rows = array_merge($rows, $st->fetchAll());

// Sort: date → created_at → type order → ref_id
usort($rows, function ($a, $b) {
    $d = strcmp($a['date'], $b['date']);
    if ($d) return $d;
    $c = strcmp($a['created_at'], $b['created_at']);
    if ($c) return $c;
    $o = ['in_group' => 0, 'in_p1' => 1, 'in_p2' => 2, 'out' => 3];
    $ta = $o[$a['txn_type']] ?? 9;
    $tb = $o[$b['txn_type']] ?? 9;
    if ($ta !== $tb) return $ta - $tb;
    return (int)$a['ref_id'] - (int)$b['ref_id'];
});

// Collect all parties BEFORE filter
$allParties = [];
foreach ($rows as $r) {
    $pt = trim($r['party'] ?? '');
    if ($pt && $pt !== '—') $allParties[$pt] = true;
}
ksort($allParties);

// ── Build ledger ───────────────────────────────────────────
$netP1     = 0.0;
$netP2     = 0.0;
$delivered = 0.0;
$ledger    = [];

foreach ($rows as $r) {
    $qty   = (float)$r['qty'];
    $txn   = $r['txn_type'];
    $isOut = ($txn === 'out');

    $prevAvail = min($netP1, $netP2) - $delivered;

    if      ($txn === 'in_group') { $netP1 += $qty; $netP2 += $qty; }
    elseif  ($txn === 'in_p1')    { $netP1 += $qty; }
    elseif  ($txn === 'in_p2')    { $netP2 += $qty; }
    else                          { $delivered += $qty; }

    $newAvail   = min($netP1, $netP2) - $delivered;
    $setsImpact = $newAvail - $prevAvail;

    $refDoc  = $isOut
        ? (trim($r['invoice'] ?? '') ?: 'DC #' . $r['ref_id'])
        : 'GRN #' . $r['ref_id'];
    $isNight = !$isOut && ($r['shift'] ?? '') === 'night';

    if ($txn === 'in_group') {
        $typeLabel = 'Set IN';
        $typeFg = '#7c3aed'; $typeBg = 'rgba(139,92,246,.15)'; $rowBg = 'rgba(139,92,246,.03)';
    } elseif ($txn === 'in_p1') {
        $typeLabel = 'P1 IN';
        $typeFg = '#059669'; $typeBg = 'rgba(16,185,129,.15)';  $rowBg = 'rgba(16,185,129,.03)';
    } elseif ($txn === 'in_p2') {
        $typeLabel = 'P2 IN';
        $typeFg = '#2563eb'; $typeBg = 'rgba(59,130,246,.15)';   $rowBg = 'rgba(59,130,246,.03)';
    } else {
        $typeLabel = 'OUT';
        $typeFg = '#dc2626'; $typeBg = 'rgba(239,68,68,.15)';   $rowBg = 'rgba(239,68,68,.04)';
    }

    $p1IsLimiting = ($netP1 <= $netP2);

    $ledger[] = [
        'date'         => $r['date'],
        'ref_id'       => $r['ref_id'],
        'ref_doc'      => $refDoc,
        'txn_type'     => $txn,
        'is_out'       => $isOut,
        'is_night'     => $isNight,
        'type_label'   => $typeLabel,
        'type_fg'      => $typeFg,
        'type_bg'      => $typeBg,
        'row_bg'       => $rowBg,
        'party'        => $r['party'] ?? '—',
        'raw_qty'      => $qty,
        'qty_fmt'      => number_format($qty, 2),
        'sets_impact'  => $setsImpact,
        'net_p1'       => $netP1,
        'net_p2'       => $netP2,
        'p1_limiting'  => $p1IsLimiting,
        'balance'      => number_format($newAvail, 2),
        'balance_raw'  => $newAvail,
    ];
}

if ($party) {
    $ledger = array_values(array_filter($ledger, fn($r) => ($r['party'] ?? '') === $party));
}

$totalCompIn  = 0.0;
$totalSetsOut = 0.0;
foreach ($ledger as $row) {
    if ($row['is_out']) $totalSetsOut += $row['raw_qty'];
    else                $totalCompIn  += $row['raw_qty'];
}

// ── Live balance ───────────────────────────────────────────
$liveStmt = db()->prepare("
    SELECT
      ( (SELECT COALESCE(SUM(i.qty),0) FROM stock_in_items i
           WHERE i.row_type='single' AND i.product_id=:p1id)
      + (SELECT COALESCE(SUM(i.qty),0) FROM stock_in_items i
           WHERE i.row_type='group'  AND i.group_id=:ga)
      - (SELECT COALESCE(SUM(o.qty),0) FROM stock_out_items o
           WHERE o.row_type='group'  AND o.group_id=:gb) ) AS net_p1,
      ( (SELECT COALESCE(SUM(i.qty),0) FROM stock_in_items i
           WHERE i.row_type='single' AND i.product_id=:p2id)
      + (SELECT COALESCE(SUM(i.qty),0) FROM stock_in_items i
           WHERE i.row_type='group'  AND i.group_id=:gc)
      - (SELECT COALESCE(SUM(o.qty),0) FROM stock_out_items o
           WHERE o.row_type='group'  AND o.group_id=:gd) ) AS net_p2
");
$liveStmt->execute([
    ':p1id' => $p1id, ':p2id' => $p2id,
    ':ga'   => $gid,  ':gb'   => $gid,
    ':gc'   => $gid,  ':gd'   => $gid,
]);
$lr           = $liveStmt->fetch();
$liveNetP1    = (float)$lr['net_p1'];
$liveNetP2    = (float)$lr['net_p2'];
$liveBalance  = min($liveNetP1, $liveNetP2);
$liveStockFmt = number_format($liveBalance, 2);
$liveP1IsMin  = ($liveNetP1 <= $liveNetP2);
$isFiltered   = ($dateFrom || $dateTo || $party);

// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Inventory';
$GLOBALS['breadcrumb_page']  = 'Group Ledger';
include_layout_header('Group Ledger — ' . $gname, 'inventory');
?>

<div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:16px;gap:12px;flex-wrap:wrap">
    <div>
        <h2 class="m-0"><?= htmlspecialchars($gname) ?></h2>
        <div style="font-size:12px;margin-top:6px;display:flex;gap:10px;flex-wrap:wrap">
            <span>
                <span style="display:inline-block;padding:2px 8px;background:rgba(16,185,129,.15);color:#059669;border-radius:4px;font-size:11px;font-weight:700;margin-right:4px">P1</span>
                <span class="c-text2"><?= htmlspecialchars($p1Name) ?></span>
            </span>
            <span style="color:var(--text-4)">+</span>
            <span>
                <span style="display:inline-block;padding:2px 8px;background:rgba(59,130,246,.15);color:#2563eb;border-radius:4px;font-size:11px;font-weight:700;margin-right:4px">P2</span>
                <span class="c-text2"><?= htmlspecialchars($p2Name) ?></span>
            </span>
            <span style="color:var(--text-4)">=</span>
            <span class="c-text3">1 set</span>
        </div>
    </div>
    <a href="index.php" class="btn" style="display:inline-flex;align-items:center;gap:6px;flex-shrink:0">
        <svg class="icon icon-arrow-left icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-arrow-left"></use></svg>
        Back to Inventory
    </a>
</div>

<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:20px;margin-bottom:16px;padding:16px 20px;background:var(--surface-2);border-radius:var(--radius);flex-wrap:wrap">

    <div>
        <p style="margin:0 0 4px;font-size:12px;color:var(--text-3)">
            Sets Available<?= $isFiltered ? ' <span style="font-size:10px;opacity:.7">(live, unfiltered)</span>' : '' ?>
        </p>
        <div style="font-size:26px;font-weight:700;font-family:var(--font-mono);color:<?php
            if     ($liveBalance <  0) echo 'var(--danger)';
            elseif ($liveBalance == 0) echo 'var(--text-3)';
            elseif ($liveBalance <  5) echo '#b45309';
            else                       echo 'var(--success)';
        ?>"><?= $liveStockFmt ?></div>

        <div style="display:flex;gap:8px;margin-top:8px">
            <?php
            $p1BottleStyle = $liveP1IsMin
                ? 'background:rgba(220,38,38,.12);color:#dc2626;border-color:rgba(220,38,38,.3)'
                : 'background:rgba(16,185,129,.12);color:#059669;border-color:rgba(16,185,129,.25)';
            $p2BottleStyle = !$liveP1IsMin
                ? 'background:rgba(220,38,38,.12);color:#dc2626;border-color:rgba(220,38,38,.3)'
                : 'background:rgba(59,130,246,.12);color:#2563eb;border-color:rgba(59,130,246,.25)';
            ?>
            <span style="display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:5px;border:1px solid;font-size:11px;font-weight:600;font-family:var(--font-mono);<?= $p1BottleStyle ?>">
                P1: <?= number_format($liveNetP1, 2) ?>
                <?php if ($liveP1IsMin): ?><span style="font-size:9px;opacity:.8">← min</span><?php endif; ?>
            </span>
            <span style="display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:5px;border:1px solid;font-size:11px;font-weight:600;font-family:var(--font-mono);<?= $p2BottleStyle ?>">
                P2: <?= number_format($liveNetP2, 2) ?>
                <?php if (!$liveP1IsMin): ?><span style="font-size:9px;opacity:.8">← min</span><?php endif; ?>
            </span>
        </div>
    </div>

    <div style="display:flex;gap:20px;flex-wrap:wrap;align-items:flex-start">
        <div class="text-right">
            <p style="margin:0 0 3px;font-size:12px;color:var(--text-3)">
                Component Qty In<?= $isFiltered ? ' <span style="font-size:10px;opacity:.6">(filtered)</span>' : '' ?>
            </p>
            <p style="margin:0;font-size:18px;font-weight:700;font-family:var(--font-mono);color:var(--success)">+<?= number_format($totalCompIn, 2) ?></p>
        </div>
        <div style="text-align:right;border-left:1px solid var(--border);padding-left:20px">
            <p style="margin:0 0 3px;font-size:12px;color:var(--text-3)">
                Sets Delivered<?= $isFiltered ? ' <span style="font-size:10px;opacity:.6">(filtered)</span>' : '' ?>
            </p>
            <p style="margin:0;font-size:18px;font-weight:700;font-family:var(--font-mono);color:var(--danger)">−<?= number_format($totalSetsOut, 2) ?></p>
        </div>
    </div>
</div>

<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;font-size:11px">
    <span style="display:inline-flex;align-items:center;gap:5px;padding:3px 10px;background:rgba(139,92,246,.12);color:#7c3aed;border-radius:4px;border:1px solid rgba(139,92,246,.2)">
        <span class="fw-700">Set IN</span> — both components received together
    </span>
    <span style="display:inline-flex;align-items:center;gap:5px;padding:3px 10px;background:rgba(16,185,129,.12);color:#059669;border-radius:4px;border:1px solid rgba(16,185,129,.2)">
        <span class="fw-700">P1 IN</span> — <?= htmlspecialchars($p1Name) ?> only
    </span>
    <span style="display:inline-flex;align-items:center;gap:5px;padding:3px 10px;background:rgba(59,130,246,.12);color:#2563eb;border-radius:4px;border:1px solid rgba(59,130,246,.2)">
        <span class="fw-700">P2 IN</span> — <?= htmlspecialchars($p2Name) ?> only
    </span>
    <span style="display:inline-flex;align-items:center;gap:5px;padding:3px 10px;background:rgba(239,68,68,.12);color:#dc2626;border-radius:4px;border:1px solid rgba(239,68,68,.2)">
        <span class="fw-700">OUT</span> — sets delivered (deducts 1 of each)
    </span>
</div>

<div style="background:var(--surface-2);border:1px solid var(--border);border-radius:var(--radius);padding:14px 16px;margin-bottom:16px">
    <form method="GET" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap">
        <input type="hidden" name="id"   value="<?= $gid ?>">
        <input type="hidden" name="name" value="<?= htmlspecialchars($gname, ENT_QUOTES) ?>">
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
            <label style="font-size:12px;color:var(--text-3);font-weight:500">Party / Supplier / Customer</label>
            <select name="party" class="form-control form-control-sm">
                <option value="">— All —</option>
                <?php foreach (array_keys($allParties) as $pt): ?>
                    <option value="<?= htmlspecialchars($pt, ENT_QUOTES) ?>" <?= ($party === $pt) ? 'selected' : '' ?>>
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
                <a href="group_ledger.php?id=<?= $gid ?>&amp;name=<?= urlencode($gname) ?>" class="btn btn-ghost">✕ Clear</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if (empty($ledger)): ?>
    <div style="padding:60px 20px;text-align:center;color:var(--text-3)">
        <svg class="icon icon-file icon-48 icon-sw-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-file"></use></svg>
        <p style="margin:0;font-size:14px">
            <?= $isFiltered ? 'No transactions match the selected filters.' : 'No stock movements recorded for this group yet.' ?>
        </p>
    </div>
<?php else: ?>
<div style="overflow-x:auto;background:var(--surface-1);border-radius:var(--radius);border:1px solid var(--border)">
<table style="width:100%;border-collapse:collapse;font-size:13px">
    <thead>
        <tr style="background:var(--surface-2);border-bottom:2px solid var(--border)">
            <th style="padding:11px 14px;text-align:left;color:var(--text-3);font-weight:600;white-space:nowrap">SL</th>
            <th style="padding:11px 14px;text-align:left;color:var(--text-3);font-weight:600;white-space:nowrap">Date</th>
            <th style="padding:11px 14px;text-align:center;color:var(--text-3);font-weight:600">Type</th>
            <th style="padding:11px 14px;text-align:left;color:var(--text-3);font-weight:600">Product Name</th>
            <th style="padding:11px 14px;text-align:left;color:var(--text-3);font-weight:600">Party / Reference</th>
            <th style="padding:11px 14px;text-align:right;color:var(--text-3);font-weight:600">Qty</th>
            <th style="padding:11px 14px;text-align:right;color:var(--text-3);font-weight:600">Set Available</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($ledger as $idx => $row):
            $balRaw  = (float)$row['balance_raw'];
            $balCol  = $balRaw < 0 ? 'var(--danger)' : 'var(--text-1)';
            
            // Dynamic item product evaluation depending on context
            if ($row['txn_type'] === 'in_group') { 
                $prodName = $gname; 
            } elseif ($row['txn_type'] === 'in_p1') { 
                $prodName = $p1Name; 
            } elseif ($row['txn_type'] === 'in_p2') { 
                $prodName = $p2Name; 
            } else { 
                $prodName = $gname; 
            }

            $rP1     = number_format($row['net_p1'], 2);
            $rP2     = number_format($row['net_p2'], 2);
            $p1Color = $row['p1_limiting'] ? '#d97706' : 'var(--text-4)';
            $p2Color = !$row['p1_limiting'] ? '#d97706' : 'var(--text-4)';

            $isNight  = $row['is_night'];
            $shiftCol = $isNight ? '#6366f1' : '#f59e0b';
            $shiftLbl = $isNight ? 'Night Shift' : 'Day Shift';
        ?>
        <tr style="background:<?= $row['row_bg'] ?>;border-bottom:1px solid var(--border)">

            <td style="padding:11px 14px;color:var(--text-4);font-size:12px"><?= $idx + 1 ?></td>

            <td style="padding:11px 14px;white-space:nowrap;font-variant-numeric:tabular-nums">
                <div style="font-weight:500;"><?= htmlspecialchars($row['date'] ?? '') ?></div>
                <?php if (!$row['is_out']): ?>
                    <div style="font-size:10px;font-weight:600;color:<?= $shiftCol ?>;margin-top:2px;display:flex;align-items:center;gap:3px">
                        <?= $shiftLbl ?>
                    </div>
                <?php else: ?>
                    <div style="font-size:10px;color:var(--text-4);margin-top:2px">—</div>
                <?php endif; ?>
            </td>

            <td style="padding:11px 14px;text-align:center">
                <span style="display:inline-block;padding:3px 9px;background:<?= $row['type_bg'] ?>;color:<?= $row['type_fg'] ?>;border-radius:4px;font-size:10px;font-weight:700;letter-spacing:.4px;border:1px solid <?= $row['type_fg'] ?>33;white-space:nowrap">
                    <?= htmlspecialchars($row['type_label']) ?>
                </span>
            </td>

            <td style="padding:11px 14px;font-weight:500;color:var(--text-1)">
                <?= htmlspecialchars($prodName) ?>
            </td>

            <td style="padding:11px 14px;max-width:260px">
                <div style="font-size:11px;font-family:var(--font-mono);color:var(--text-3);margin-bottom:2px">
                    Invoice NO:<?= htmlspecialchars($row['ref_doc']) ?>
                </div>
                <div style="font-weight:500;color:var(--text-1)">
                    <?= htmlspecialchars($row['party'] ?? '—') ?>
                </div>
            </td>

            <td style="padding:11px 14px;text-align:right;font-family:var(--font-mono);font-weight:600">
                <?php if ($row['is_out']): ?>
                    <span class="c-danger">−<?= htmlspecialchars($row['qty_fmt']) ?></span>
                <?php else: ?>
                    <span class="c-text2">+<?= htmlspecialchars($row['qty_fmt']) ?></span>
                <?php endif; ?>
            </td>

            <td style="padding:11px 14px;text-align:right">
                <div style="font-family:var(--font-mono);font-weight:700;color:<?= $balCol ?>;font-size:14px">
                    <?= htmlspecialchars($row['balance']) ?>
                </div>
                <div style="display:flex;justify-content:flex-end;gap:6px;margin-top:3px;font-size:10px;font-family:var(--font-mono)">
                    <span style="color:<?= $p1Color ?>" title="Running P1 stock">P1:<?= $rP1 ?></span>
                    <span style="color:var(--text-4)">·</span>
                    <span style="color:<?= $p2Color ?>" title="Running P2 stock">P2:<?= $rP2 ?></span>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
    <tfoot>
        <tr style="background:var(--surface-2);border-top:2px solid var(--border);font-weight:700">
            <td colspan="5" style="padding:11px 14px;text-align:right;font-size:12px;color:var(--text-3)">TOTALS</td>
            <td style="padding:11px 14px;text-align:right;font-family:var(--font-mono);color:var(--text-2)">
                <?= number_format($totalCompIn, 2) ?>
            </td>
            <td style="padding:11px 14px;text-align:right;font-family:var(--font-mono);color:<?php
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

<?php
include_layout_footer();
?>