<?php
ob_start();
require_once '../../includes/config.php';
ob_clean();
header('Content-Type: application/json');

// Auth guard for AJAX endpoints
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthenticated']);
    exit;
}



// CLEAN-01: Use shared verify_csrf() from auth.php instead of inline CSRF copy
// CLEAN-02: Use shared can()/require_perm() instead of local _rbac_can/_rbac_deny
require_once '../../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('stock_out')) {
    json_response(['success' => false, 'error' => 'Module disabled.'], 403);
}



// Shared WO sync helpers (sync_wo_delivered + sync_wo_status).
// Previously this file had a private duplicate of the same logic (_sync_wo_after_so_delete).
// Now both work_order/ajax_work_order.php and this file share one canonical implementation.
require_once '../../includes/wo_helpers.php';

/**
 * After a stock_out is deleted, recalculate qty_delivered and auto-status
 * on any work orders that were previously linked to it.
 * Delegates to the shared helpers in includes/wo_helpers.php.
 */
function _sync_wo_after_so_delete(int $wo_id, \PDO $pdo): void {
    sync_wo_delivered($wo_id, $pdo);
    sync_wo_status($wo_id, $pdo);
}


try {
    switch ($action) {

        /* ── Auto Invoice number ─────────────────────────────── */
        case 'auto_invoice':
            json_response(['success' => true, 'invoice' => auto_invoice()]);
            break;

        /* ── Save / Update ───────────────────────────────────── */
        case 'save':
            $id           = (int)($_POST['id']           ?? 0);
            // P3-5 fix: creating needs 'create'; updating an existing record needs 'edit'
            if ($id) require_perm('edit'); else require_perm('create');
            $date         = trim($_POST['date']          ?? '');
            $invoice      = trim($_POST['invoice']       ?? '');
            $invoice_auto = (int)($_POST['invoice_auto'] ?? 0);
            $company_id   = (int)($_POST['company_id']   ?? 0);
            $note         = trim($_POST['note']          ?? '');
            $total_pkg    = array_key_exists('total_pkg', $_POST) && $_POST['total_pkg'] !== '' ? (float)$_POST['total_pkg'] : null;
            $pkg_unit     = trim($_POST['pkg_unit']      ?? '') ?: null;
            $rows         = json_decode($_POST['rows']   ?? '[]', true);

            if (!$date || !\DateTime::createFromFormat('Y-m-d', $date))
                              json_response(['success'=>false,'error'=>'Invalid date format (expected YYYY-MM-DD)'], 422);
            if (!$company_id) json_response(['success'=>false,'error'=>'Company is required'],       422);
            if (empty($rows)) json_response(['success'=>false,'error'=>'At least one product row required'], 422);

            /* Validate company exists */
            $chk = db()->prepare('SELECT id FROM companies WHERE id=?');
            $chk->execute([$company_id]);
            if (!$chk->fetch()) json_response(['success'=>false,'error'=>'Company not found'], 422);

            $original_post_id = (int)($_POST['id'] ?? 0);
            $pdo = db();
            $pdo->beginTransaction();
            try {
                if ($id) {
                    $pdo->prepare('UPDATE stock_out
                        SET date=?, invoice=?, invoice_auto=?, company_id=?, note=?, total_pkg=?, pkg_unit=?, updated_at=NOW()
                        WHERE id=?')->execute([$date, $invoice, $invoice_auto, $company_id, $note, $total_pkg, $pkg_unit, $id]);
                    $pdo->prepare('DELETE FROM stock_out_items WHERE stock_out_id=?')->execute([$id]);
                } else {
                    $pdo->prepare('INSERT INTO stock_out (date, invoice, invoice_auto, company_id, note, total_pkg, pkg_unit)
                        VALUES (?,?,?,?,?,?,?)')->execute([$date, $invoice, $invoice_auto, $company_id, $note, $total_pkg, $pkg_unit]);
                    $id = (int)$pdo->lastInsertId();
                }

                // ── P5-1: Negative stock guard ─────────────────────────────────────────
                // Existing items for this record are already DELETEd above (edit path),
                // so current DB reflects the "restored" available pool.
                // We aggregate the new rows by (product_id, qty_uom_id) and verify
                // net stock ≥ requested before committing.

                /** Net stock for one product + UoM (NULL UoM included separately). */
                $getNet = function (int $pid, ?int $uomId) use ($pdo): float {
                    $uomSql  = $uomId !== null ? '= ?' : 'IS NULL';
                    $uomBind = $uomId !== null ? [$uomId] : [];
                    $net     = 0.0;
                    foreach ([
                        ["SELECT COALESCE(SUM(qty),0) FROM stock_in_items  WHERE row_type='single' AND product_id=? AND qty_uom_id $uomSql", [$pid]],
                        ["SELECT COALESCE(SUM(i.qty),0) FROM stock_in_items i JOIN group_products gp ON i.group_id=gp.id WHERE i.row_type='group' AND (gp.product1_id=? OR gp.product2_id=?) AND i.qty_uom_id $uomSql", [$pid,$pid]],
                    ] as [$sql, $bind]) {
                        $s = $pdo->prepare($sql); $s->execute(array_merge($bind, $uomBind));
                        $net += (float)$s->fetchColumn();
                    }
                    foreach ([
                        ["SELECT COALESCE(SUM(qty),0) FROM stock_out_items WHERE row_type='single' AND product_id=? AND qty_uom_id $uomSql", [$pid]],
                        ["SELECT COALESCE(SUM(i.qty),0) FROM stock_out_items i JOIN group_products gp ON i.group_id=gp.id WHERE i.row_type='group' AND (gp.product1_id=? OR gp.product2_id=?) AND i.qty_uom_id $uomSql", [$pid,$pid]],
                    ] as [$sql, $bind]) {
                        $s = $pdo->prepare($sql); $s->execute(array_merge($bind, $uomBind));
                        $net -= (float)$s->fetchColumn();
                    }
                    return $net;
                };

                // Normalize rows and accumulate totals by (product_id, qty_uom_id)
                $normalised = [];
                foreach ($rows as $row) {
                    $rType   = in_array($row['row_type'] ?? '', ['single','group']) ? $row['row_type'] : 'single';
                    $rPid    = ($rType === 'single' && !empty($row['product_id'])) ? (int)$row['product_id'] : null;
                    $rGid    = ($rType === 'group'  && !empty($row['group_id']))   ? (int)$row['group_id']   : null;
                    $rQty    = (float)($row['qty'] ?? 0);
                    $rUom    = !empty($row['qty_uom_id']) ? (int)$row['qty_uom_id'] : null;
                    if ($rQty <= 0) continue; // P5-4: skip zero-qty rows
                    if ($rType === 'single' && !$rPid) continue; // P7B-1: skip rows with no product selected
                    if ($rType === 'group'  && !$rGid) continue; // P7B-1: skip rows with no group selected
                    $normalised[] = compact('rType','rPid','rGid','rQty','rUom');
                }

                // Check each product+UoM against available net stock
                if (empty($normalised)) {
                    $pdo->rollBack();
                    json_response(['success'=>false,'error'=>'At least one product row with a valid product and quantity > 0 is required'], 422);
                }

                // Check each product+UoM against available net stock
                $demanded = []; // [pid][uom_key] => cumulative demanded qty
                foreach ($normalised as $nr) {
                    if ($nr['rType'] === 'single' && $nr['rPid']) {
                        $pids = [$nr['rPid']];
                    } elseif ($nr['rType'] === 'group' && $nr['rGid']) {
                        $gRec = $pdo->prepare('SELECT product1_id, product2_id FROM group_products WHERE id=?');
                        $gRec->execute([$nr['rGid']]); $gRec = $gRec->fetch();
                        if (!$gRec) { $pdo->rollBack(); json_response(['success'=>false,'error'=>"Group #{$nr['rGid']} not found"], 422); }
                        $pids = [(int)$gRec['product1_id'], (int)$gRec['product2_id']];
                    } else { continue; }

                    $uomKey = $nr['rUom'] ?? 'null';
                    foreach ($pids as $pid) {
                        $demanded[$pid][$uomKey] = ($demanded[$pid][$uomKey] ?? 0) + $nr['rQty'];
                    }
                }
                foreach ($demanded as $pid => $uomMap) {
                    foreach ($uomMap as $uomKey => $totalNeeded) {
                        $uomId = ($uomKey === 'null') ? null : (int)$uomKey;
                        $avail = $getNet($pid, $uomId);
                        if ($avail - $totalNeeded < -0.001) {
                            $pdo->rollBack();
                            json_response(['success'=>false,
                                'error' => "Insufficient stock for product #$pid (available: " . round($avail,3) . ", requested: " . round($totalNeeded,3) . ")"], 422);
                        }
                    }
                }
                // ── End P5-1 guard ─────────────────────────────────────────────────────

                $stmt = $pdo->prepare('INSERT INTO stock_out_items
                    (stock_out_id, row_type, product_id, group_id, qty, qty_uom_id, sort_order)
                    VALUES (?,?,?,?,?,?,?)');

                $sortIdx = 0;
                foreach ($normalised as $nr) {
                    // P5-4: zero-qty rows already skipped in normalised array
                    $stmt->execute([$id, $nr['rType'], $nr['rPid'], $nr['rGid'], $nr['rQty'], $nr['rUom'], $sortIdx++]);
                }

                $pdo->commit();
                $verb = ($original_post_id > 0) ? 'updated' : 'created';
                // re-read $id to get the actual saved id (already set above correctly)
                log_activity('stock_out', $verb === 'updated' ? 'update' : 'create',
                    "Stock Out #$id $verb (Invoice: " . trim($_POST['invoice'] ?? '—') . ", Company ID: $company_id)", $id);
                json_response(['success'=>true, 'id'=>$id]);
            } catch (Exception $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            break;

        /* ── Delete ──────────────────────────────────────────── */
        case 'delete':
                require_perm('delete');
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'], 422);
            $linked = db()->prepare('SELECT COUNT(*) FROM invoices WHERE stock_out_id=?');
            $linked->execute([$id]);
            if ($linked->fetchColumn() > 0)
                json_response(['success'=>false,'error'=>'Cannot delete: this stock-out has linked invoices. Remove the invoices first.'], 422);
            // P7D-4: capture linked WO IDs BEFORE delete (FK CASCADE will remove the link rows)
            $linked_wos = db()->prepare('SELECT DISTINCT wo_id FROM work_order_stock_out WHERE stock_out_id=?');
            $linked_wos->execute([$id]);
            $wo_ids = array_column($linked_wos->fetchAll(\PDO::FETCH_ASSOC), 'wo_id');
            db()->prepare('DELETE FROM stock_out WHERE id=?')->execute([$id]);
            // Resync qty_delivered + status on any previously-linked work orders
            foreach ($wo_ids as $wo_id) {
                _sync_wo_after_so_delete((int)$wo_id, db());
            }
            log_activity('stock_out', 'delete', "Stock Out #$id deleted", $id);
            json_response(['success'=>true]);
            break;

        /* ── List (Manager table) ────────────────────────────── */
        case 'list':
            $page       = max(1, (int)($_GET['page'] ?? 1));
            $perPage    = 20;
            $search     = trim($_GET['search'] ?? '');
            $partyId    = isset($_GET['party_id']) && $_GET['party_id'] !== '' ? (int)$_GET['party_id'] : null;
            $from       = trim($_GET['from'] ?? '');
            $to         = trim($_GET['to'] ?? '');
            $sortCol    = $_GET['sort_col'] ?? '';
            $sortDir    = in_array(strtoupper($_GET['sort_dir'] ?? ''), ['ASC','DESC']) ? strtoupper($_GET['sort_dir']) : 'DESC';
            $offset     = ($page - 1) * $perPage;

            // Whitelist sortable columns
            $allowedSorts = ['so.id' => 'so.id', 'so.dc_no' => 'so.dc_no', 'so.date' => 'so.date',
                             'c.name' => 'c.name', 'total_qty' => 'total_qty'];
            $orderBy = isset($allowedSorts[$sortCol]) ? $allowedSorts[$sortCol] . ' ' . $sortDir : 'so.id DESC';

            $where  = '1=1';
            $params = [];
            if ($search) {
                $where  .= ' AND (so.date LIKE ? OR c.name LIKE ? OR so.id=?)';
                $like   = "%$search%";
                $params = [$like, $like, is_numeric($search) ? (int)$search : 0];
            }
            if ($partyId) {
                $where  .= ' AND so.company_id = ?';
                $params[] = $partyId;
            }
            if ($from) {
                $where  .= ' AND so.date >= ?';
                $params[] = $from;
            }
            if ($to) {
                $where  .= ' AND so.date <= ?';
                $params[] = $to;
            }

            $total = db()->prepare("SELECT COUNT(*) FROM stock_out so LEFT JOIN companies c ON so.company_id=c.id WHERE $where");
            $total->execute($params);
            $total = (int)$total->fetchColumn();

            $stmt = db()->prepare("
                SELECT so.id, so.dc_no, so.date, so.company_id, c.name AS party, so.vehicle_no,
                       (SELECT COUNT(*) FROM stock_out_items WHERE stock_out_id=so.id) AS items_count,
                       COALESCE((SELECT SUM(qty) FROM stock_out_items WHERE stock_out_id=so.id AND qty>0),0) AS total_qty
                FROM stock_out so LEFT JOIN companies c ON so.company_id=c.id
                WHERE $where ORDER BY $orderBy LIMIT " . (int)$perPage . " OFFSET " . (int)$offset);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            json_response(['success'=>true,'rows'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$perPage]);
            break;

        /* ── Export CSV ─────────────────────────────────────── */
        case 'export_csv':
            require_perm('view');
            $search     = trim($_GET['search'] ?? '');
            $partyId    = isset($_GET['party_id']) && $_GET['party_id'] !== '' ? (int)$_GET['party_id'] : null;
            $from       = trim($_GET['from'] ?? '');
            $to         = trim($_GET['to'] ?? '');
            $sortCol    = $_GET['sort_col'] ?? '';
            $sortDir    = in_array(strtoupper($_GET['sort_dir'] ?? ''), ['ASC','DESC']) ? strtoupper($_GET['sort_dir']) : 'DESC';

            $allowedSorts = ['so.id' => 'so.id', 'so.dc_no' => 'so.dc_no', 'so.date' => 'so.date',
                             'c.name' => 'c.name', 'total_qty' => 'total_qty'];
            $orderBy = isset($allowedSorts[$sortCol]) ? $allowedSorts[$sortCol] . ' ' . $sortDir : 'so.id DESC';

            $where  = '1=1';
            $params = [];
            if ($search) {
                $where  .= ' AND (so.date LIKE ? OR c.name LIKE ? OR so.id=?)';
                $like   = "%$search%";
                $params = [$like, $like, is_numeric($search) ? (int)$search : 0];
            }
            if ($partyId) {
                $where  .= ' AND so.company_id = ?';
                $params[] = $partyId;
            }
            if ($from) {
                $where  .= ' AND so.date >= ?';
                $params[] = $from;
            }
            if ($to) {
                $where  .= ' AND so.date <= ?';
                $params[] = $to;
            }

            $stmt = db()->prepare("
                SELECT so.id, so.dc_no, so.date, c.name AS party, so.vehicle_no,
                       (SELECT COUNT(*) FROM stock_out_items WHERE stock_out_id=so.id) AS items_count,
                       COALESCE((SELECT SUM(qty) FROM stock_out_items WHERE stock_out_id=so.id AND qty>0),0) AS total_qty
                FROM stock_out so LEFT JOIN companies c ON so.company_id=c.id
                WHERE $where ORDER BY $orderBy");
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="delivery_challans_' . date('Y-m-d') . '.csv"');
            $out = fopen('php://output', 'w');
            fputcsv($out, ['DC No', 'Date', 'Party', 'Items Count', 'Total Qty', 'Vehicle No']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['dc_no'] ?? 'DC-'.$r['id'],
                    $r['date'],
                    $r['party'] ?? '',
                    (int)$r['items_count'],
                    (float)$r['total_qty'],
                    $r['vehicle_no'] ?? ''
                ]);
            }
            fclose($out);
            exit;

        /* ── View single record ──────────────────────────────── */
        case 'view':
            $id = (int)($_GET['id'] ?? 0);
            if (!$id) json_response(['success'=>false,'error'=>'ID required'], 422);

            $header = db()->prepare('
                SELECT so.*, c.name AS company, c.address AS company_address, c.mobile AS company_mobile
                FROM stock_out so JOIN companies c ON so.company_id=c.id WHERE so.id=?');
            $header->execute([$id]);
            $header = $header->fetch();
            if (!$header) json_response(['success'=>false,'error'=>'Not found'], 404);

            $items = db()->prepare('
                SELECT i.*,
                    p.value   AS product_name,
                    qu.value  AS qty_uom_name,
                    g.name    AS group_name,
                    gp1.value AS group_p1_name,
                    gp2.value AS group_p2_name
                FROM stock_out_items i
                LEFT JOIN dropdown_values p   ON i.product_id  = p.id
                LEFT JOIN dropdown_values qu  ON i.qty_uom_id  = qu.id
                LEFT JOIN group_products  g   ON i.group_id    = g.id
                LEFT JOIN dropdown_values gp1 ON g.product1_id = gp1.id
                LEFT JOIN dropdown_values gp2 ON g.product2_id = gp2.id
                WHERE i.stock_out_id=? ORDER BY i.sort_order, i.id');
            $items->execute([$id]);

            json_response(['success'=>true, 'header'=>$header, 'items'=>$items->fetchAll()]);
            break;

        /* ── Get current stock for a product or group ───────── */
        case 'get_stock':
            $product_id = !empty($_GET['product_id']) ? (int)$_GET['product_id'] : null;
            $group_id   = !empty($_GET['group_id'])   ? (int)$_GET['group_id']   : null;

            if (!$product_id && !$group_id)
                json_response(['success'=>false,'error'=>'product_id or group_id required'], 422);

            /* Helper: build net qty map [uom => net_qty] for a single product */
            $getProductNet = function(int $pid) {
                // Stock In: single rows
                $siS = db()->prepare("
                    SELECT COALESCE(qu.value,'') AS uom, SUM(i.qty) AS qty
                    FROM stock_in_items i
                    LEFT JOIN dropdown_values qu ON i.qty_uom_id = qu.id
                    WHERE i.row_type='single' AND i.product_id=?
                    GROUP BY i.qty_uom_id");
                $siS->execute([$pid]);

                // Stock In: group rows
                $siG = db()->prepare("
                    SELECT COALESCE(qu.value,'') AS uom, SUM(i.qty) AS qty
                    FROM stock_in_items i
                    JOIN group_products gp ON i.group_id = gp.id
                    LEFT JOIN dropdown_values qu ON i.qty_uom_id = qu.id
                    WHERE i.row_type='group' AND (gp.product1_id=? OR gp.product2_id=?)
                    GROUP BY i.qty_uom_id");
                $siG->execute([$pid, $pid]);

                // Stock Out: single rows
                $soS = db()->prepare("
                    SELECT COALESCE(qu.value,'') AS uom, SUM(i.qty) AS qty
                    FROM stock_out_items i
                    LEFT JOIN dropdown_values qu ON i.qty_uom_id = qu.id
                    WHERE i.row_type='single' AND i.product_id=?
                    GROUP BY i.qty_uom_id");
                $soS->execute([$pid]);

                // Stock Out: group rows
                $soG = db()->prepare("
                    SELECT COALESCE(qu.value,'') AS uom, SUM(i.qty) AS qty
                    FROM stock_out_items i
                    JOIN group_products gp ON i.group_id = gp.id
                    LEFT JOIN dropdown_values qu ON i.qty_uom_id = qu.id
                    WHERE i.row_type='group' AND (gp.product1_id=? OR gp.product2_id=?)
                    GROUP BY i.qty_uom_id");
                $soG->execute([$pid, $pid]);

                $net = [];
                foreach ($siS->fetchAll() as $r) $net[$r['uom']] = ($net[$r['uom']] ?? 0) + (float)$r['qty'];
                foreach ($siG->fetchAll() as $r) $net[$r['uom']] = ($net[$r['uom']] ?? 0) + (float)$r['qty'];
                foreach ($soS->fetchAll() as $r) $net[$r['uom']] = ($net[$r['uom']] ?? 0) - (float)$r['qty'];
                foreach ($soG->fetchAll() as $r) $net[$r['uom']] = ($net[$r['uom']] ?? 0) - (float)$r['qty'];
                return $net;
            };

            if ($product_id) {
                $net = $getProductNet($product_id);
                // in_stock = true if any UOM has qty > 0
                $in_stock = !empty(array_filter($net, fn($q) => $q > 0));
                json_response(['success'=>true, 'type'=>'single', 'stock'=>$net, 'in_stock'=>$in_stock]);

            } else {
                // Group: look up both products
                $gRow = db()->prepare('SELECT product1_id, product2_id FROM group_products WHERE id=?');
                $gRow->execute([$group_id]);
                $gRow = $gRow->fetch();
                if (!$gRow) json_response(['success'=>false,'error'=>'Group not found'], 404);

                $net1 = $getProductNet((int)$gRow['product1_id']);
                $net2 = $getProductNet((int)$gRow['product2_id']);

                // Get product names
                $pNames = db()->prepare('SELECT id, value FROM dropdown_values WHERE id IN (?,?)');
                $pNames->execute([$gRow['product1_id'], $gRow['product2_id']]);
                $names = [];
                foreach ($pNames->fetchAll() as $r) $names[$r['id']] = $r['value'];

                // Limiting stock = the minimum across matching UOMs for both products
                // in_stock = true if both products have at least some stock in a common UOM
                $allUoms = array_unique(array_merge(array_keys($net1), array_keys($net2)));
                $limitingStock = [];
                $in_stock = false;
                foreach ($allUoms as $uom) {
                    $q1 = $net1[$uom] ?? 0;
                    $q2 = $net2[$uom] ?? 0;
                    $limiting = min($q1, $q2);
                    $limitingStock[$uom] = $limiting;
                    if ($limiting > 0) $in_stock = true;
                }

                json_response(['success'=>true, 'type'=>'group',
                    'stock' => [
                        'p1' => ['name'=>$names[$gRow['product1_id']]??'', 'net'=>$net1],
                        'p2' => ['name'=>$names[$gRow['product2_id']]??'', 'net'=>$net2],
                        'limiting' => $limitingStock,
                    ],
                    'in_stock' => $in_stock
                ]);
            }
            break;

        default:
            json_response(['success'=>false,'error'=>'Unknown action'], 400);
    }
} catch (\Throwable $e) {
    error_log('ajax error in ajax_stock_out.php: ' . $e->getMessage());
    json_response(['success'=>false,'error'=>'Server error. Please try again.'], 500);
}
