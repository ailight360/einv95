<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';

header('Content-Type: application/json');

$action = $_GET['action'] ?? '';

// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('inventory')) {
    json_response(['success' => false, 'error' => 'Module disabled.'], 403);
}



/* ── Product Ledger ──────────────────────────────────────── */
if ($action === 'ledger') {
    $pid      = (int)($_GET['product_id'] ?? 0);
    $dateFrom = isset($_GET['date_from']) ? sanitize($_GET['date_from']) : '';
    $dateTo   = isset($_GET['date_to'])   ? sanitize($_GET['date_to'])   : '';
    $party    = isset($_GET['party'])     ? sanitize($_GET['party'])     : '';

    if (!$pid) { echo json_encode(['success'=>false,'error'=>'No product ID']); exit; }

    /* Verify product exists */
    $pStmt = db()->prepare("SELECT value FROM dropdown_values WHERE id=? AND type='product'");
    $pStmt->execute([$pid]);
    $prod = $pStmt->fetch();
    if (!$prod) { echo json_encode(['success'=>false,'error'=>'Product not found']); exit; }

    $rows = [];

    /* ── 1. Stock IN — single product rows ─────────────── */
    $sql = "SELECT  si.id        AS ref_id,
                si.date,
                si.created_at,
                si.shift,
                d.value      AS party,
                sii.qty,
                'in'         AS txn_type,
                'GRN'        AS ref_prefix,
                NULL         AS invoice,
                NULL         AS group_name
        FROM    stock_in_items sii
        JOIN    stock_in si ON sii.stock_in_id = si.id
        LEFT JOIN dropdown_values d ON si.mfg_id = d.id
        WHERE   sii.row_type = 'single'
          AND   sii.product_id = ?";
    $p = [$pid];
    if ($dateFrom) { $sql .= ' AND si.date >= ?'; $p[] = $dateFrom; }
    if ($dateTo)   { $sql .= ' AND si.date <= ?'; $p[] = $dateTo;   }
    $st = db()->prepare($sql); $st->execute($p);
    foreach ($st->fetchAll() as $r) { $rows[] = $r; }

    /* ── 2. Stock IN — group rows (product is p1 or p2) ── */
    $sql = "SELECT  si.id        AS ref_id,
                si.date,
                si.created_at,
                si.shift,
                d.value      AS party,
                sii.qty,
                'in'         AS txn_type,
                'GRN'        AS ref_prefix,
                NULL         AS invoice,
                gp.name      AS group_name
        FROM    stock_in_items sii
        JOIN    stock_in si        ON sii.stock_in_id = si.id
        JOIN    group_products gp  ON sii.group_id    = gp.id
        LEFT JOIN dropdown_values d ON si.mfg_id = d.id
        WHERE   sii.row_type = 'group'
          AND   (gp.product1_id = ? OR gp.product2_id = ?)";
    $p = [$pid, $pid];
    if ($dateFrom) { $sql .= ' AND si.date >= ?'; $p[] = $dateFrom; }
    if ($dateTo)   { $sql .= ' AND si.date <= ?'; $p[] = $dateTo;   }
    $st = db()->prepare($sql); $st->execute($p);
    foreach ($st->fetchAll() as $r) { $rows[] = $r; }

    /* ── 3. Stock OUT — single product rows ─────────────── */
    $sql = "SELECT  so.id        AS ref_id,
                so.date,
                so.created_at,
                NULL         AS shift,
                c.name       AS party,
                soi.qty,
                'out'        AS txn_type,
                'DC'         AS ref_prefix,
                so.invoice,
                NULL         AS group_name
        FROM    stock_out_items soi
        JOIN    stock_out so    ON soi.stock_out_id = so.id
        LEFT JOIN companies c  ON so.company_id     = c.id
        WHERE   soi.row_type = 'single'
          AND   soi.product_id = ?";
    $p = [$pid];
    if ($dateFrom) { $sql .= ' AND so.date >= ?'; $p[] = $dateFrom; }
    if ($dateTo)   { $sql .= ' AND so.date <= ?'; $p[] = $dateTo;   }
    $st = db()->prepare($sql); $st->execute($p);
    foreach ($st->fetchAll() as $r) { $rows[] = $r; }

    /* ── 4. Stock OUT — group rows (product is p1 or p2) ── */
    $sql = "SELECT  so.id        AS ref_id,
                so.date,
                so.created_at,
                NULL         AS shift,
                c.name       AS party,
                soi.qty,
                'out'        AS txn_type,
                'DC'         AS ref_prefix,
                so.invoice,
                gp.name      AS group_name
        FROM    stock_out_items soi
        JOIN    stock_out so        ON soi.stock_out_id = so.id
        JOIN    group_products gp   ON soi.group_id     = gp.id
        LEFT JOIN companies c       ON so.company_id    = c.id
        WHERE   soi.row_type = 'group'
          AND   (gp.product1_id = ? OR gp.product2_id = ?)";
    $p = [$pid, $pid];
    if ($dateFrom) { $sql .= ' AND so.date >= ?'; $p[] = $dateFrom; }
    if ($dateTo)   { $sql .= ' AND so.date <= ?'; $p[] = $dateTo;   }
    $st = db()->prepare($sql); $st->execute($p);
    foreach ($st->fetchAll() as $r) { $rows[] = $r; }

    /* ── Sort: date → created_at → ref_id ───────────────── */
    usort($rows, function ($a, $b) {
        $d = strcmp($a['date'], $b['date']);
        if ($d !== 0) return $d;
        $c = strcmp($a['created_at'], $b['created_at']);
        if ($c !== 0) return $c;
        return (int)$a['ref_id'] - (int)$b['ref_id'];
    });

    /* ── Running balance + formatting (BEFORE party filter) ─
       Balance must be computed over all date-filtered rows first
       so each row reflects the true stock level at that moment. */
    $balance = 0.0;
    $out = [];
    foreach ($rows as $i => $r) {
        $qty = (float)$r['qty'];
        if ($r['txn_type'] === 'in') {
            $balance += $qty;
            $qty_in  = format_qty($qty);
            $qty_out = '';
        } else {
            $balance -= $qty;
            $qty_in  = '';
            $qty_out = format_qty($qty);
        }

        /* Build note: shift info for IN, invoice for OUT, group tag */
        $note = '';
        if ($r['group_name'])  $note .= 'Group: ' . $r['group_name'];
        if ($r['shift'])       $note .= ($note ? ' · ' : '') . ucfirst($r['shift']) . ' shift';
        if ($r['invoice'])     $note .= ($note ? ' · ' : '') . $r['invoice'];

        $out[] = [
            'sl'          => $i + 1,
            'date'        => $r['date'],
            'ref'         => $r['ref_prefix'] . ' #' . $r['ref_id'],
            'ref_id'      => (int)$r['ref_id'],
            'ref_prefix'  => $r['ref_prefix'],
            'txn_type'    => $r['txn_type'],
            'party'       => $r['party'] ?? '—',
            'qty_in'      => $qty_in,
            'qty_out'     => $qty_out,
            'balance'     => format_qty($balance),
            'balance_raw' => $balance,
            'note'        => $note,
        ];
    }

    /* ── Apply party filter AFTER balance is built ────────
       Exact match — consistent with the ledger.php page filter. */
    if ($party) {
        $out = array_values(array_filter($out, function($row) use ($party) {
            return ($row['party'] ?? '') === $party;
        }));
        // Re-number sl after filtering
        foreach ($out as $i => &$row) { $row['sl'] = $i + 1; }
        unset($row);
    }

    /* ── Live/unfiltered stock (for the summary header) ── */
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
    $liveBalance = (float)($liveStmt->fetchColumn() ?? 0);

    echo json_encode([
        'success'       => true,
        'product'       => $prod['value'],
        'current_stock' => format_qty($liveBalance),
        'stock_raw'     => $liveBalance,
        'filtered'      => ($dateFrom || $dateTo || $party) ? true : false,
        'rows'          => $out,
    ]);
    exit;
}

echo json_encode(['success'=>false,'error'=>'Unknown action']);
