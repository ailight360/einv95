<?php
ob_start();
require_once '../../includes/config.php';
ob_clean();
header('Content-Type: application/json');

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
if (!is_module_enabled('billing')) {
    json_response(['success' => false, 'error' => 'Module disabled.'], 403);
}



/* ── helpers ─────────────────────────────────────────────── */
function next_invoice_no(): string {
    // Use AUTO_INCREMENT value to avoid race conditions under concurrent requests
    $stmt = db()->query("SELECT AUTO_INCREMENT FROM information_schema.TABLES
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invoices'");
    $n = (int)$stmt->fetchColumn();
    if ($n < 1) {
        // Fallback if AUTO_INCREMENT is unavailable (e.g. insufficient privileges)
        $fb = db()->query("SELECT COALESCE(MAX(id),0)+1 FROM invoices");
        $n  = (int)$fb->fetchColumn();
    }
    return 'BI-' . str_pad($n, 5, '0', STR_PAD_LEFT);
}

function recalc_invoice_status(int $inv_id): void {
    $inv = db()->prepare('SELECT total, status FROM invoices WHERE id=?');
    $inv->execute([$inv_id]);
    $row = $inv->fetch();
    if (!$row) return;
    if ($row['status'] === 'void') return; // Never overwrite a voided invoice

    $total = (float)$row['total'];

    $paid_stmt = db()->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id=?');
    $paid_stmt->execute([$inv_id]);
    $paid = (float)$paid_stmt->fetchColumn();

    // P4-3 fix: zero-total invoice is effectively paid — treat as such immediately.
    // P4-2 fix: determine new status without early-returning, so we ALWAYS update the
    //           denormalized columns (amount_paid, balance_due) below, even when the
    //           logical status does not change.  The old early return left balance_due=0
    //           on newly created draft invoices because the UPDATE was never reached.
    if ($total <= 0) {
        // Zero-value invoice: fully settled by definition.
        $new_status = 'paid';
    } elseif ($paid <= 0) {
        // No payments yet on a real invoice.
        if (in_array($row['status'], ['partial', 'paid'])) {
            // A payment was removed; regress to 'sent' (invoice has been seen by the party).
            $new_status = 'sent';
        } else {
            // Keep current status (draft or sent) — invoice not yet paid at all.
            $new_status = $row['status'];
        }
    } elseif ($paid >= $total) {
        $new_status = 'paid';
    } else {
        $new_status = 'partial';
    }

    // Always sync denormalized columns regardless of whether status changed.
    // This ensures balance_due is correct on the very first save of a new invoice.
    db()->prepare('UPDATE invoices SET status=?, amount_paid=?, balance_due=? WHERE id=?')
        ->execute([$new_status, round($paid, 2), round($total - $paid, 2), $inv_id]);
}

function invoice_paid_amount(int $inv_id): float {
    $s = db()->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id=?');
    $s->execute([$inv_id]);
    return (float)$s->fetchColumn();
}

try {
    switch ($action) {

        /* ── Auto invoice number ─────────────────────────────── */
        case 'next_no':
            json_response(['success' => true, 'no' => next_invoice_no()]);
            break;

        /* ── List invoices ───────────────────────────────────── */
        case 'list': {
            $page       = max(1,(int)($_GET['page']       ?? 1));
            $perPage    = 20;
            $search     = trim($_GET['search']            ?? '');
            $company    = (int)($_GET['company_id']       ?? 0);
            $status     = trim($_GET['status']            ?? '');
            $from       = trim($_GET['from']              ?? '');
            $to         = trim($_GET['to']                ?? '');
            $showLedger = (int)($_GET['show_ledger']      ?? 0);
            $sortCol    = trim($_GET['sort_col']          ?? '');
            $sortDir    = strtolower(trim($_GET['sort_dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
            $offset     = ($page-1)*$perPage;

            // Allowlist sort columns
            $allowed = ['inv.id','inv.invoice_no','inv.invoice_date','inv.total','c.name'];
            if (!in_array($sortCol, $allowed, true)) $sortCol = 'inv.id';

            $where = ['1=1']; $params = [];
            if ($search) {
                $where[]  = '(inv.invoice_no LIKE ? OR c.name LIKE ?)';
                $params[] = "%$search%"; $params[] = "%$search%";
            }
            if ($company) { $where[] = 'inv.company_id=?'; $params[] = $company; }
            if ($status)  { $where[] = 'inv.status=?';     $params[] = $status; }
            if ($from)    { $where[] = 'inv.invoice_date >= ?'; $params[] = $from; }
            if ($to)      { $where[] = 'inv.invoice_date <= ?'; $params[] = $to; }
            // Hide historical ledger invoices unless the toggle is on
            if (!$showLedger) { $where[] = "inv.invoice_type != 'ledger'"; }
            $w = implode(' AND ', $where);

            $cnt = db()->prepare("SELECT COUNT(*) FROM invoices inv JOIN companies c ON inv.company_id=c.id WHERE $w");
            $cnt->execute($params); $total = (int)$cnt->fetchColumn();

            $stmt = db()->prepare("
                SELECT inv.id, inv.invoice_no, inv.invoice_date, inv.due_date,
                       inv.total, inv.status, inv.stock_out_id, inv.invoice_type,
                       inv.manual_di_no,
                       c.name AS company,
                       COALESCE(so.invoice, '') AS so_invoice,
                       COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id=inv.id),0) AS paid
                FROM invoices inv
                JOIN companies c       ON inv.company_id  = c.id
                LEFT JOIN stock_out so ON inv.stock_out_id = so.id
                WHERE $w ORDER BY $sortCol $sortDir LIMIT " . (int)$perPage . " OFFSET " . (int)$offset);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            foreach ($rows as &$r) {
                $r['due']  = round($r['total'] - $r['paid'], 2);
                $r['paid'] = round($r['paid'], 2);
            }
            json_response(['success'=>true,'rows'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$perPage]);
            break;
        }

        /* ── Load stock_out items to prefill invoice ─────────── */
        case 'prefill': {
            $so_id = (int)($_GET['stock_out_id'] ?? 0);
            if (!$so_id) json_response(['success'=>false,'error'=>'stock_out_id required'],422);

            $hdr = db()->prepare('SELECT so.*, c.name AS company FROM stock_out so JOIN companies c ON so.company_id=c.id WHERE so.id=?');
            $hdr->execute([$so_id]); $hdr = $hdr->fetch();
            if (!$hdr) json_response(['success'=>false,'error'=>'Stock Out not found'],404);

            // Check if invoice already exists
            $exists = db()->prepare('SELECT id, status FROM invoices WHERE stock_out_id=?');
            $exists->execute([$so_id]);
            $existing = $exists->fetch();

            $items = db()->prepare("
                SELECT i.id, i.row_type, i.qty,
                       COALESCE(p.value,'')  AS product_name,
                       COALESCE(qu.value,'') AS qty_uom,
                       COALESCE(g.name,'')   AS group_name,
                       COALESCE(gp1.value,'') AS p1_name,
                       COALESCE(gp2.value,'') AS p2_name
                FROM stock_out_items i
                LEFT JOIN dropdown_values p   ON i.product_id     = p.id
                LEFT JOIN dropdown_values qu  ON i.qty_uom_id     = qu.id
                LEFT JOIN group_products  g   ON i.group_id       = g.id
                LEFT JOIN dropdown_values gp1 ON g.product1_id    = gp1.id
                LEFT JOIN dropdown_values gp2 ON g.product2_id    = gp2.id
                WHERE i.stock_out_id=? ORDER BY i.sort_order, i.id");
            $items->execute([$so_id]);
            $raw = $items->fetchAll();

            // Build invoice line suggestions — deduplicate by so_item_id
            $lines          = [];
            $seen_so_ids    = [];
            foreach ($raw as $it) {
                // Skip duplicate stock_out_item rows
                if (isset($seen_so_ids[$it['id']])) continue;
                $seen_so_ids[$it['id']] = true;

                $qty  = (float)$it['qty'];
                $unit = $it['qty_uom'];
                if ($it['row_type'] === 'single') {
                    $desc = $it['product_name'] ?: ('Product #' . $it['id']);
                } else {
                    // Group: prefer the explicit group name; fall back to "P1 + P2"
                    if (!empty($it['group_name'])) {
                        $desc = $it['group_name'];
                    } elseif (!empty($it['p1_name']) || !empty($it['p2_name'])) {
                        $desc = trim($it['p1_name'] . ' + ' . $it['p2_name'], ' +');
                    } else {
                        $desc = 'Group #' . $it['id'];
                    }
                }
                $lines[] = [
                    'so_item_id'  => $it['id'],
                    'description' => $desc,
                    'qty'         => $qty,
                    'unit'        => $unit,
                    'unit_price'  => 0,
                    'line_total'  => 0,
                ];
            }

            // Carry over the most recent unit_price for each description from
            // previous invoices of the same company (first match wins per description)
            if (!empty($lines) && !empty($hdr['company_id'])) {
                $price_lookup = db()->prepare("
                    SELECT ii.description, ii.unit_price
                    FROM invoice_items ii
                    JOIN invoices inv ON ii.invoice_id = inv.id
                    WHERE inv.company_id = ? AND inv.status != 'void'
                      AND ii.unit_price > 0
                    ORDER BY inv.id DESC");
                $price_lookup->execute([$hdr['company_id']]);
                $past_prices = [];
                foreach ($price_lookup->fetchAll() as $pr) {
                    $key = strtolower(trim($pr['description']));
                    if (!isset($past_prices[$key])) {
                        $past_prices[$key] = (float)$pr['unit_price'];
                    }
                }
                foreach ($lines as &$ln) {
                    $key = strtolower(trim($ln['description']));
                    if (isset($past_prices[$key])) {
                        $ln['unit_price'] = $past_prices[$key];
                        $ln['line_total'] = round($ln['qty'] * $ln['unit_price'], 2);
                    }
                }
                unset($ln);
            }

            json_response(['success'=>true,'header'=>$hdr,'lines'=>$lines,
                'existing_invoice_id'     => $existing ? (int)$existing['id']     : null,
                'existing_invoice_status' => $existing ? $existing['status']      : null,
                'next_no'=>next_invoice_no()]);
            break;
        }

        /* ── Save invoice ────────────────────────────────────── */
        case 'save': {
            $id          = (int)($_POST['id']           ?? 0);
            // BILLING-1 fix: use 'edit' perm for updates, 'create' for new invoices
            require_perm($id ? 'edit' : 'create');
            // BILLING-1 fix: server-side guard — void invoices cannot be overwritten
            if ($id) {
                $guardRow = db()->prepare('SELECT status FROM invoices WHERE id=?');
                $guardRow->execute([$id]);
                $guardStatus = $guardRow->fetchColumn();
                if ($guardStatus === 'void') {
                    json_response(['success'=>false,'error'=>'Voided invoices cannot be edited. Create a new invoice.'], 422);
                }
            }
            $so_id       = (int)($_POST['stock_out_id'] ?? 0);
            $company_id  = (int)($_POST['company_id']   ?? 0);
            $inv_no      = trim($_POST['invoice_no']    ?? '');
            $inv_date    = trim($_POST['invoice_date']  ?? '');
            $due_date    = trim($_POST['due_date']      ?? '') ?: null;
            $discount    = max(0,(float)($_POST['discount']  ?? 0));
            $tax_pct     = max(0,(float)($_POST['tax_pct']   ?? 0));
            $note        = trim($_POST['note']          ?? '');
            $items_json  = $_POST['items']              ?? '[]';
            $items       = json_decode($items_json, true) ?: [];

            // Determine invoice type (immutable after first save — read from DB on edit)
            $invoice_type = in_array($_POST['invoice_type'] ?? '', ['delivery','standalone'])
                ? $_POST['invoice_type'] : 'delivery';
            if ($id) {
                $cur = db()->prepare('SELECT invoice_type, company_id FROM invoices WHERE id=?');
                $cur->execute([$id]);
                $cur_row = $cur->fetch();
                $invoice_type = $cur_row['invoice_type'] ?? 'delivery';
                // BILLING-3 fix: company_id is immutable after creation — changing it after
                // payments exist would corrupt both the old and new company's ledger.
                $company_id = (int)($cur_row['company_id'] ?? $company_id);
            }

            if ($invoice_type === 'delivery') {
                if (!$so_id) json_response(['success'=>false,'error'=>'Stock Out required for delivery-linked invoice'],422);
            } else {
                $so_id = null; // standalone — no delivery challan
            }

            // Mod 3: manual DI reference — only for standalone invoices
            $manual_di_no = trim($_POST['manual_di_no'] ?? '');
            if ($invoice_type === 'delivery') $manual_di_no = '';
            if (!$company_id) json_response(['success'=>false,'error'=>'Company required'],422);
            if (!$inv_date) json_response(['success'=>false,'error'=>'Invoice date required'],422);
            // P7A-5 fix: validate date formats — malformed dates silently become 0000-00-00 in MySQL
            if (!\DateTime::createFromFormat('Y-m-d', $inv_date))
                json_response(['success'=>false,'error'=>'Invoice date is not a valid date (YYYY-MM-DD)'],422);
            if ($due_date && !\DateTime::createFromFormat('Y-m-d', $due_date))
                json_response(['success'=>false,'error'=>'Due date is not a valid date (YYYY-MM-DD)'],422);

            // Compute totals
            $subtotal = 0;
            $seen_so_item_ids = [];
            
            foreach ($items as $idx => &$it) {
                $it['qty']        = max(0,(float)($it['qty']        ?? 0));
                $it['unit_price'] = max(0,(float)($it['unit_price'] ?? 0));
                $it['line_total'] = round($it['qty'] * $it['unit_price'], 2);
                $subtotal        += $it['line_total'];
                $it['description'] = trim($it['description'] ?? '');
                if ($it['description'] === '') {
                    json_response(['success'=>false,'error'=>"Line item #".($idx+1)." has an empty description."],422);
                }
                // Guard: each stock_out_item should appear at most once per invoice
                $soid = $it['so_item_id'] ?? null;
                if ($soid !== null) {
                    if (isset($seen_so_item_ids[$soid])) {
                        json_response(['success'=>false,'error'=>"Duplicate stock-out item detected on line ".($idx+1).". Each delivery item should appear only once."],422);
                    }
                    $seen_so_item_ids[$soid] = true;
                }
            }
            unset($it);
            
            $subtotal   = round($subtotal, 2);
            $after_disc = max(0, $subtotal - $discount);
            $tax_amount = round($after_disc * $tax_pct / 100, 2);
            $total      = round($after_disc + $tax_amount, 2);

            $pdo = db();
            $pdo->beginTransaction();
            try {
                if ($id) {
                    // RC-2 fix: prevent duplicate invoice_no when editor manually edits the number
                    if ($inv_no) {
                        $dup = $pdo->prepare('SELECT id FROM invoices WHERE invoice_no=? AND id!=?');
                        $dup->execute([$inv_no, $id]);
                        if ($dup->fetch()) {
                            $pdo->rollBack();
                            json_response(['success'=>false,'error'=>'Invoice number already exists'],422);
                        }
                    }
                    $pdo->prepare('UPDATE invoices SET stock_out_id=?,invoice_type=?,company_id=?,invoice_no=?,invoice_date=?,due_date=?,
                        subtotal=?,discount=?,tax_pct=?,tax_amount=?,total=?,note=?,manual_di_no=?,updated_at=NOW() WHERE id=?')
                        ->execute([$so_id,$invoice_type,$company_id,$inv_no,$inv_date,$due_date,$subtotal,$discount,$tax_pct,$tax_amount,$total,$note,$manual_di_no,$id]);
                    $pdo->prepare('DELETE FROM invoice_items WHERE invoice_id=?')->execute([$id]);
                } else {
                    $pdo->prepare('INSERT INTO invoices (stock_out_id,invoice_type,company_id,invoice_no,invoice_date,due_date,subtotal,discount,tax_pct,tax_amount,total,note,manual_di_no,status)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,\'draft\')')
                        ->execute([$so_id,$invoice_type,$company_id,'PENDING',$inv_date,$due_date,$subtotal,$discount,$tax_pct,$tax_amount,$total,$note,$manual_di_no]);
                    $id = (int)$pdo->lastInsertId();
                    // BUG-M1 fix: assign number from actual DB ID — eliminates AUTO_INCREMENT race
                    if (!$inv_no) $inv_no = 'BI-' . str_pad($id, 5, '0', STR_PAD_LEFT);
                    $pdo->prepare('UPDATE invoices SET invoice_no=? WHERE id=?')->execute([$inv_no, $id]);
                }

                $si = $pdo->prepare('INSERT INTO invoice_items (invoice_id,stock_out_item_id,description,qty,unit,unit_price,line_total,sort_order) VALUES (?,?,?,?,?,?,?,?)');
                foreach ($items as $ord => $it) {
                    $si->execute([$id, $it['so_item_id'] ?: null, $it['description'] ?? '', $it['qty'], $it['unit'] ?? '', $it['unit_price'], $it['line_total'], $ord]);
                }

                // Recalc status inside transaction so no concurrent payment can race
                recalc_invoice_status($id);
                $pdo->commit();
                $verb = $_POST['id'] ?? 0 ? 'updated' : 'created';
                log_activity('billing', $verb === 'updated' ? 'update' : 'create',
                    "Invoice #$id ($inv_no) $verb for Company ID $company_id, Total: $total", $id);
                json_response(['success'=>true,'id'=>$id]);
            } catch (Exception $ex) { $pdo->rollBack(); throw $ex; }
            break;
        }

        /* ── Delete invoice ──────────────────────────────────── */
        case 'delete': {
                require_perm('delete');
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'],422);
            // Verify exists and fetch status
            $chk = db()->prepare('SELECT id, status, invoice_type FROM invoices WHERE id=?');
            $chk->execute([$id]);
            $inv_row = $chk->fetch();
            if (!$inv_row) json_response(['success'=>false,'error'=>'Invoice not found'],404);

            if ($inv_row['status'] === 'draft') {
                // Draft: block if payments exist (safety guard)
                $cnt = db()->prepare('SELECT COUNT(*) FROM payments WHERE invoice_id=?');
                $cnt->execute([$id]);
                if ((int)$cnt->fetchColumn() > 0)
                    json_response(['success'=>false,'error'=>'Cannot delete – payments exist. Void instead.'],422);
            } elseif ($inv_row['status'] === 'void') {
                // Void: allowed — payments will be cascade-deleted in the transaction below
            } else {
                // sent / partial / paid — must void first
                json_response(['success'=>false,'error'=>'Only draft or void invoices can be deleted. Void the invoice first.'],422);
            }

            // Wrap in transaction: payments must be deleted first (FK ON DELETE RESTRICT),
            // then invoice (invoice_items cascade automatically).
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $pdo->prepare('DELETE FROM payments WHERE invoice_id=?')->execute([$id]);
                $pdo->prepare('DELETE FROM invoices WHERE id=?')->execute([$id]);
                $pdo->commit();
            } catch (Exception $ex) { $pdo->rollBack(); throw $ex; }

            log_activity('billing', 'delete',
                "Invoice #$id deleted (was {$inv_row['status']}, type: {$inv_row['invoice_type']})", $id);
            json_response(['success'=>true]);
            break;
        }

        /* ── Mark invoice as Sent ────────────────────────────── */
        /* BILLING-2 fix: Allows draft invoices to be manually progressed to 'sent' */
        case 'mark_sent': {
            require_perm('edit');
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'],422);
            $chk = db()->prepare('SELECT id, status FROM invoices WHERE id=?');
            $chk->execute([$id]);
            $inv_row = $chk->fetch();
            if (!$inv_row) json_response(['success'=>false,'error'=>'Invoice not found'],404);
            if ($inv_row['status'] === 'void')
                json_response(['success'=>false,'error'=>'Voided invoices cannot be updated'],422);
            if ($inv_row['status'] !== 'draft')
                json_response(['success'=>false,'error'=>'Only draft invoices can be marked as sent'],422);
            db()->prepare('UPDATE invoices SET status=\'sent\', updated_at=NOW() WHERE id=?')->execute([$id]);
            log_activity('billing', 'mark_sent', "Invoice #$id marked as sent", $id);
            json_response(['success'=>true]);
            break;
        }

        /* ── Void invoice ────────────────────────────────────── */
        case 'void': {
            require_perm('delete'); // P3-7 fix: voiding is permanent/irreversible — same level as delete
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'],422);
            // Verify invoice exists and fetch current status
            $chk = db()->prepare('SELECT id, status FROM invoices WHERE id=?');
            $chk->execute([$id]);
            $inv_row = $chk->fetch();
            if (!$inv_row) json_response(['success'=>false,'error'=>'Invoice not found'],404);
            if ($inv_row['status'] === 'void')
                json_response(['success'=>false,'error'=>'Invoice is already voided'],409);
            // P7A-1 fix: zero out denormalized columns — a voided invoice has no outstanding balance
            db()->prepare('UPDATE invoices SET status=\'void\', amount_paid=0, balance_due=0 WHERE id=?')->execute([$id]);
            log_activity('billing', 'void', "Invoice #$id voided", $id);
            json_response(['success'=>true]);
            break;
        }

        /* ── View invoice ────────────────────────────────────── */
        case 'view': {
            $id = (int)($_GET['id'] ?? 0);
            if (!$id) json_response(['success'=>false,'error'=>'ID required'],422);

            $hdr = db()->prepare('
                SELECT inv.*, c.name AS company, c.address AS co_address, c.mobile AS co_mobile,
                       COALESCE(so.invoice, \'\') AS so_invoice
                FROM invoices inv
                JOIN companies c       ON inv.company_id  = c.id
                LEFT JOIN stock_out so ON inv.stock_out_id = so.id
                WHERE inv.id=?');
            $hdr->execute([$id]); $hdr = $hdr->fetch();
            if (!$hdr) json_response(['success'=>false,'error'=>'Not found'],404);

            $items = db()->prepare('SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY sort_order,id');
            $items->execute([$id]);

            $paid = invoice_paid_amount($id);
            $hdr['paid'] = round($paid,2);
            $hdr['due']  = round($hdr['total'] - $paid, 2);

            $pmts = db()->prepare('SELECT * FROM payments WHERE invoice_id=? ORDER BY payment_date,id');
            $pmts->execute([$id]);

            json_response(['success'=>true,'invoice'=>$hdr,'items'=>$items->fetchAll(),'payments'=>$pmts->fetchAll()]);
            break;
        }

        /* ── Add payment ─────────────────────────────────────── */
        case 'add_payment': {
                require_perm('edit');
            $inv_id  = (int)($_POST['invoice_id']    ?? 0);
            $date    = trim($_POST['payment_date']   ?? '');
            $amount  = (float)($_POST['amount']      ?? 0);
            $method  = trim($_POST['method']         ?? 'cash');
            $ref     = trim($_POST['reference']      ?? '');
            $mr_no   = trim($_POST['mr_no']          ?? '');
            $note    = trim($_POST['note']           ?? '');

            if (!$inv_id) json_response(['success'=>false,'error'=>'Invoice required'],422);
            if (!$date)   json_response(['success'=>false,'error'=>'Date required'],422);
            // P7A-5 fix: validate date format
            if (!\DateTime::createFromFormat('Y-m-d', $date))
                json_response(['success'=>false,'error'=>'Payment date is not a valid date (YYYY-MM-DD)'],422);
            if ($amount <= 0) json_response(['success'=>false,'error'=>'Amount must be > 0'],422);

            // Get company_id and total from invoice
            $c = db()->prepare('SELECT company_id, total, status FROM invoices WHERE id=?');
            $c->execute([$inv_id]); $row = $c->fetch();
            if (!$row) json_response(['success'=>false,'error'=>'Invoice not found'],404);
            if ($row['status'] === 'void') json_response(['success'=>false,'error'=>'Cannot add payment to a voided invoice'],422);

            // Mod 1: Overpayments are allowed — surplus becomes Advance Balance
            $alreadyPaid = invoice_paid_amount($inv_id);

            // TX-1 fix: wrap INSERT + MR update + recalc_status in a transaction so they never desync
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $pdo->prepare('INSERT INTO payments (invoice_id,company_id,payment_date,amount,method,reference,mr_no,note) VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([$inv_id,$row['company_id'],$date,$amount,$method,$ref,$mr_no,$note]);

                $newPmtId = (int)$pdo->lastInsertId();

                // Auto-generate MR number if not provided
                if ($mr_no === '') {
                    $mr_no = 'MR-' . str_pad($newPmtId, 5, '0', STR_PAD_LEFT);
                    $pdo->prepare('UPDATE payments SET mr_no=? WHERE id=?')->execute([$mr_no, $newPmtId]);
                }

                recalc_invoice_status($inv_id);
                $pdo->commit();
            } catch (Exception $ex) { $pdo->rollBack(); throw $ex; }

            $paid = invoice_paid_amount($inv_id);
            log_activity('billing', 'add_payment',
                "Payment of $amount added to Invoice #$inv_id (MR: $mr_no, Method: $method)", $inv_id);

            $inv  = db()->prepare('SELECT total,status FROM invoices WHERE id=?');
            $inv->execute([$inv_id]); $inv = $inv->fetch();

            json_response(['success'=>true,'paid'=>round($paid,2),'due'=>round($inv['total']-$paid,2),'status'=>$inv['status'],'mr_no'=>$mr_no,'payment_id'=>$newPmtId]);
            break;
        }

        /* ── Delete payment ──────────────────────────────────── */
        case 'delete_payment': {
                require_perm('delete');
            $pid = (int)($_POST['id'] ?? 0);
            if (!$pid) json_response(['success'=>false,'error'=>'Invalid ID'],422);

            $p = db()->prepare('SELECT invoice_id FROM payments WHERE id=?');
            $p->execute([$pid]); $row = $p->fetch();
            if (!$row) json_response(['success'=>false,'error'=>'Not found'],404);

            // TX-1 fix: DELETE + recalc_status must be atomic — status must never reflect deleted payment
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $pdo->prepare('DELETE FROM payments WHERE id=?')->execute([$pid]);
                recalc_invoice_status((int)$row['invoice_id']);
                $pdo->commit();
            } catch (Exception $ex) { $pdo->rollBack(); throw $ex; }

            log_activity('billing', 'delete_payment',
                "Payment #$pid deleted from Invoice #{$row['invoice_id']}", (int)$row['invoice_id']);
            json_response(['success'=>true]);
            break;
        }

        /* ── Statement: party-wise ledger ────────────────────── */
        case 'statement': {
            $company_id = (int)($_GET['company_id'] ?? 0);
            $from       = trim($_GET['from']        ?? '');
            $to         = trim($_GET['to']          ?? '');

            if (!$company_id) json_response(['success'=>false,'error'=>'company_id required'],422);

            $c = db()->prepare('SELECT * FROM companies WHERE id=?');
            $c->execute([$company_id]); $company = $c->fetch();
            if (!$company) json_response(['success'=>false,'error'=>'Company not found'],404);

            // Build unified ledger: invoices as DR, payments as CR
            $ledger = [];

            $iWhere = 'inv.company_id=? AND inv.status != \'void\'';
            $iParams = [$company_id];
            if ($from) { $iWhere .= ' AND inv.invoice_date >= ?'; $iParams[] = $from; }
            if ($to)   { $iWhere .= ' AND inv.invoice_date <= ?'; $iParams[] = $to;   }

            $iStmt = db()->prepare("SELECT inv.id, inv.invoice_date AS date, inv.invoice_no AS ref, 'Invoice' AS type, inv.total AS debit, 0 AS credit, inv.status, inv.invoice_type, inv.manual_di_no, COALESCE(so.invoice,'') AS so_invoice_no FROM invoices inv LEFT JOIN stock_out so ON inv.stock_out_id=so.id WHERE $iWhere ORDER BY inv.invoice_date, inv.id");
            $iStmt->execute($iParams);
            foreach ($iStmt->fetchAll() as $r) {
                // Compute unified DI reference: delivery-linked uses stock_out invoice, standalone uses manual_di_no
                $di_ref = ($r['invoice_type'] ?? 'delivery') === 'delivery'
                    ? $r['so_invoice_no']
                    : ($r['manual_di_no'] ?? '');
                // Fetch line items for this invoice
                $itemsStmt = db()->prepare("SELECT description, qty, unit, unit_price FROM invoice_items WHERE invoice_id=? ORDER BY sort_order, id");
                $itemsStmt->execute([$r['id']]);
                $items = $itemsStmt->fetchAll();
                $ledger[] = ['date'=>$r['date'],'type'=>'Invoice','ref'=>$r['ref'],'debit'=>(float)$r['debit'],'credit'=>0,'note'=>$r['status'],'inv_id'=>$r['id'],'di_ref'=>$di_ref,'items'=>$items];
            }

            $pWhere = 'p.company_id=?';
            $pParams = [$company_id];
            if ($from) { $pWhere .= ' AND p.payment_date >= ?'; $pParams[] = $from; }
            if ($to)   { $pWhere .= ' AND p.payment_date <= ?'; $pParams[] = $to;   }

            // Exclude payments linked to voided invoices to avoid negative balances (BUG-H3)
            $pStmt = db()->prepare("SELECT p.id, p.payment_date AS date, COALESCE(NULLIF(p.mr_no,''), CONCAT('MR-',LPAD(p.id,5,'0'))) AS ref, p.amount, p.method, p.reference, p.invoice_id FROM payments p JOIN invoices inv ON p.invoice_id = inv.id WHERE $pWhere AND inv.status != 'void' ORDER BY p.payment_date, p.id");
            $pStmt->execute($pParams);
            foreach ($pStmt->fetchAll() as $r) {
                $note = ucfirst($r['method']); if ($r['reference']) $note .= ' '.$r['reference'];
                $ledger[] = ['date'=>$r['date'],'type'=>'Payment','ref'=>$r['ref'],'debit'=>0,'credit'=>(float)$r['amount'],'note'=>$note,'inv_id'=>$r['invoice_id']];
            }

            // Sort by date then type (Invoice before Payment on same day)
            usort($ledger, fn($a,$b) => $a['date'] <=> $b['date'] ?: ($a['type'] === 'Invoice' ? -1 : 1));

            // Running balance
            $balance = 0;
            foreach ($ledger as &$row) {
                $balance += $row['debit'] - $row['credit'];
                $row['balance'] = round($balance, 2);
            }

            // Summary — apply the same date filters so cards match the ledger
            $iWhere2  = "company_id=? AND status!='void'";
            $iParams2 = [$company_id];
            if ($from) { $iWhere2 .= ' AND invoice_date >= ?'; $iParams2[] = $from; }
            if ($to)   { $iWhere2 .= ' AND invoice_date <= ?'; $iParams2[] = $to;   }

            $pWhere2  = 'p.company_id=?';
            $pParams2 = [$company_id];
            if ($from) { $pWhere2 .= ' AND p.payment_date >= ?'; $pParams2[] = $from; }
            if ($to)   { $pWhere2 .= ' AND p.payment_date <= ?'; $pParams2[] = $to;   }

            // Exclude voided invoices from totals to match ledger rows above
            $totInv  = db()->prepare("SELECT COALESCE(SUM(total),0) FROM invoices WHERE $iWhere2 AND status != 'void'");
            $totInv->execute($iParams2); $total_invoiced = (float)$totInv->fetchColumn();

            $totPaid = db()->prepare("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN invoices inv ON p.invoice_id=inv.id WHERE $pWhere2 AND inv.status != 'void'");
            $totPaid->execute($pParams2); $total_paid = (float)$totPaid->fetchColumn();

            json_response([
                'success'         => true,
                'company'         => $company,
                'ledger'          => $ledger,
                'total_invoiced'  => round($total_invoiced,2),
                'total_paid'      => round($total_paid,2),
                'outstanding'     => round($total_invoiced - $total_paid,2),
            ]);
            break;
        }

        /* ── Summary: all parties outstanding ───────────────── */
        /* ── Export CSV (filtered or id-specific) ─────────────── */
        case 'export_csv': {
            if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_response(['success'=>false,'error'=>'Bad method'],405);
            require_perm('billing','read');

            $search     = trim($_GET['search']    ?? '');
            $company    = (int)($_GET['company_id']  ?? 0);
            $status     = trim($_GET['status']    ?? '');
            $from       = trim($_GET['from']      ?? '');
            $to         = trim($_GET['to']        ?? '');
            $showLedger = (int)($_GET['show_ledger'] ?? 0);
            $sortCol    = trim($_GET['sort_col']  ?? '');
            $sortDir    = strtolower(trim($_GET['sort_dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
            $idsStr     = trim($_GET['ids'] ?? '');

            // Allowlist sort columns
            $allowed = ['inv.id','inv.invoice_no','inv.invoice_date','inv.total','c.name'];
            if (!in_array($sortCol, $allowed, true)) $sortCol = 'inv.id';

            $where = ['1=1']; $params = [];
            if ($search)  { $where[] = '(inv.invoice_no LIKE ? OR c.name LIKE ?)'; $params[] = "%$search%"; $params[] = "%$search%"; }
            if ($company) { $where[] = 'inv.company_id=?'; $params[] = $company; }
            if ($status)  { $where[] = 'inv.status=?';     $params[] = $status; }
            if ($from)    { $where[] = 'inv.invoice_date >= ?'; $params[] = $from; }
            if ($to)      { $where[] = 'inv.invoice_date <= ?'; $params[] = $to; }
            if (!$showLedger) { $where[] = "inv.invoice_type != 'ledger'"; }
            if ($idsStr) {
                $ids = array_filter(array_map('intval', explode(',', $idsStr)));
                if ($ids) {
                    $ph = implode(',', array_fill(0, count($ids), '?'));
                    $where[] = "inv.id IN ($ph)";
                    $params = array_merge($params, $ids);
                }
            }
            $w = implode(' AND ', $where);

            $stmt = db()->prepare("
                SELECT inv.invoice_no, inv.invoice_date, inv.due_date,
                       c.name AS company, inv.invoice_type,
                       inv.total, inv.status,
                       COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id=inv.id),0) AS paid
                FROM invoices inv
                JOIN companies c ON inv.company_id=c.id
                WHERE $w ORDER BY $sortCol $sortDir");
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="invoices_' . date('Ymd_His') . '.csv"');
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
            fputcsv($out, ['Invoice No','Date','Due Date','Party','Type','Total','Paid','Due','Status']);
            foreach ($rows as $r) {
                $due = round($r['total'] - $r['paid'], 2);
                fputcsv($out, [
                    $r['invoice_no'], $r['invoice_date'], $r['due_date'] ?: '',
                    $r['company'], $r['invoice_type'],
                    number_format($r['total'],2,'.',''),
                    number_format($r['paid'],2,'.',''),
                    number_format($due,2,'.',''),
                    $r['status'],
                ]);
            }
            fclose($out);
            exit;
        }

        /* ── Bulk void invoices ─────────────────────────────────── */
        case 'bulk_void': {
            require_perm('billing','write');
            $raw = $_POST['ids'] ?? '[]';
            $ids = json_decode($raw, true);
            if (!is_array($ids) || !$ids) json_response(['success'=>false,'error'=>'No IDs provided']);
            $ids = array_filter(array_map('intval', $ids));
            if (!$ids) json_response(['success'=>false,'error'=>'Invalid IDs']);

            $voided = 0;
            $ph = implode(',', array_fill(0, count($ids), '?'));
            // Only void invoices that can be voided (not already void or paid)
            $stmt = db()->prepare("UPDATE invoices SET status='void' WHERE id IN ($ph) AND status NOT IN ('void','paid')");
            $stmt->execute(array_values($ids));
            $voided = $stmt->rowCount();
            log_activity('bulk_void_invoice', 'billing', null, ['ids'=>$ids,'voided'=>$voided]);
            json_response(['success'=>true,'voided'=>$voided]);
            break;
        }

        case 'summary': {
            $rows = db()->query("
                SELECT c.id, c.name,
                    COALESCE(SUM(CASE WHEN inv.status!='void' THEN inv.total ELSE 0 END),0) AS total_invoiced,
                    COALESCE((SELECT SUM(p.amount) FROM payments p JOIN invoices inv ON p.invoice_id=inv.id WHERE p.company_id=c.id AND inv.status != 'void'),0) AS total_paid
                FROM companies c
                LEFT JOIN invoices inv ON inv.company_id=c.id
                GROUP BY c.id, c.name
                HAVING (total_invoiced > 0 OR total_paid > 0)
                ORDER BY c.name")->fetchAll();
            foreach ($rows as &$r) {
                $r['outstanding'] = round($r['total_invoiced'] - $r['total_paid'], 2);
            }
            json_response(['success'=>true,'rows'=>$rows]);
            break;
        }

        default:
            json_response(['success'=>false,'error'=>'Unknown action'],400);
    }
} catch (\Throwable $e) {
    error_log('ajax_billing error: ' . $e->getMessage());
    json_response(['success'=>false,'error'=>'Server error. Please try again.'],500);
}
