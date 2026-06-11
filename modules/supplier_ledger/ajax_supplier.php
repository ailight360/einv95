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

require_once '../../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if (!is_module_enabled('supplier_ledger')) {
    json_response(['success' => false, 'error' => 'Module disabled.'], 403);
}

/* ── helpers ──────────────────────────────────────────────── */
function next_supplier_inv_no(): string {
    $stmt = db()->query("SELECT AUTO_INCREMENT FROM information_schema.TABLES
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'supplier_invoices'");
    $n = (int)$stmt->fetchColumn();
    if ($n < 1) {
        $fb = db()->query("SELECT COALESCE(MAX(id),0)+1 FROM supplier_invoices");
        $n  = (int)$fb->fetchColumn();
    }
    return 'SI-' . str_pad($n, 5, '0', STR_PAD_LEFT);
}

function recalc_supplier_invoice_status(int $inv_id): void {
    $inv = db()->prepare('SELECT total, status FROM supplier_invoices WHERE id=?');
    $inv->execute([$inv_id]);
    $row = $inv->fetch();
    if (!$row) return;
    if ($row['status'] === 'void') return; // never overwrite a voided invoice

    $total = (float)$row['total'];

    $paid_stmt = db()->prepare('SELECT COALESCE(SUM(amount),0) FROM supplier_payments WHERE invoice_id=?');
    $paid_stmt->execute([$inv_id]);
    $paid = (float)$paid_stmt->fetchColumn();

    if ($total <= 0) {
        // Only auto-mark paid for non-draft invoices (draft with zero total stays draft)
        $new_status = ($row['status'] === 'draft') ? 'draft' : 'paid';
    } elseif ($paid <= 0) {
        // Regression: if payments removed, go back to 'received' (not 'draft')
        if (in_array($row['status'], ['partial', 'paid'])) {
            $new_status = 'received';
        } else {
            $new_status = $row['status']; // keep 'draft' or 'received'
        }
    } elseif ($paid >= $total) {
        $new_status = 'paid';
    } else {
        $new_status = 'partial';
    }

    db()->prepare('UPDATE supplier_invoices SET status=?, amount_paid=?, balance_due=? WHERE id=?')
        ->execute([$new_status, round($paid, 2), round($total - $paid, 2), $inv_id]);
}

try {
    switch ($action) {

        /* ── Auto invoice number ─────────────────────────── */
        case 'next_no':
            json_response(['success' => true, 'no' => next_supplier_inv_no()]);
            break;

        /* ── Supplier product dropdown values ────────────── */
        case 'products': {
            $rows = db()->query("SELECT id, value FROM dropdown_values WHERE type='supplier_product' ORDER BY value")->fetchAll();
            json_response(['success' => true, 'rows' => $rows]);
            break;
        }

        /* ── List invoices ───────────────────────────────── */
        case 'list': {
            $page    = max(1, (int)($_GET['page'] ?? 1));
            $per     = 25;
            $offset  = ($page - 1) * $per;
            $search  = trim($_GET['search'] ?? '');
            $sup_id  = (int)($_GET['supplier_id'] ?? 0);
            $status  = trim($_GET['status'] ?? '');

            $where  = ['1=1'];
            $params = [];
            if ($search) {
                $where[] = '(si.invoice_no LIKE ? OR c.name LIKE ? OR si.ref_no LIKE ?)';
                $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
            }
            if ($sup_id) { $where[] = 'si.supplier_id = ?';  $params[] = $sup_id; }
            if ($status) { $where[] = 'si.status = ?';        $params[] = $status; }

            $w = implode(' AND ', $where);

            $cnt = db()->prepare("SELECT COUNT(*) FROM supplier_invoices si JOIN companies c ON c.id = si.supplier_id WHERE $w");
            $cnt->execute($params);
            $total_count = (int)$cnt->fetchColumn();

            $stmt = db()->prepare("
                SELECT si.id, si.invoice_no, si.invoice_date, si.due_date,
                       si.ref_no, si.subtotal, si.discount, si.tax_pct, si.tax_amount,
                       si.total, si.amount_paid, si.balance_due, si.status,
                       c.name AS supplier_name
                FROM supplier_invoices si
                JOIN companies c ON c.id = si.supplier_id
                WHERE $w
                ORDER BY si.invoice_date DESC, si.id DESC
                LIMIT " . (int)$per . " OFFSET " . (int)$offset);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            foreach ($rows as &$r) {
                $r['total']       = round((float)$r['total'], 2);
                $r['amount_paid'] = round((float)$r['amount_paid'], 2);
                $r['balance_due'] = round((float)$r['balance_due'], 2);
            }
            unset($r);

            json_response([
                'success'  => true,
                'rows'     => $rows,
                'total'    => $total_count,
                'page'     => $page,
                'per_page' => $per,
            ]);
            break;
        }

        /* ── View invoice ────────────────────────────────── */
        case 'view': {
            $id = (int)($_GET['id'] ?? 0);
            if (!$id) json_response(['success' => false, 'error' => 'ID required'], 422);

            $hdr = db()->prepare("
                SELECT si.*, c.name AS supplier_name, c.address AS supplier_address, c.mobile AS supplier_mobile
                FROM supplier_invoices si
                JOIN companies c ON c.id = si.supplier_id
                WHERE si.id = ?");
            $hdr->execute([$id]);
            $hdr = $hdr->fetch();
            if (!$hdr) json_response(['success' => false, 'error' => 'Invoice not found'], 404);

            $items = db()->prepare("
                SELECT sii.*, dv.value AS product_name
                FROM supplier_invoice_items sii
                LEFT JOIN dropdown_values dv ON dv.id = sii.product_id
                WHERE sii.invoice_id = ?
                ORDER BY sii.sort_order, sii.id");
            $items->execute([$id]);

            $pmts = db()->prepare("
                SELECT * FROM supplier_payments WHERE invoice_id = ? ORDER BY payment_date, id");
            $pmts->execute([$id]);

            json_response([
                'success'  => true,
                'invoice'  => $hdr,
                'items'    => $items->fetchAll(),
                'payments' => $pmts->fetchAll(),
            ]);
            break;
        }

        /* ── Save invoice (create or edit) ──────────────── */
        case 'save': {
            $id = (int)($_POST['id'] ?? 0);
            if ($id) {
                require_perm('edit');
                // supplier_id is immutable — read from DB, ignore POST value
                $existing = db()->prepare('SELECT supplier_id, status FROM supplier_invoices WHERE id=?');
                $existing->execute([$id]);
                $existing = $existing->fetch();
                if (!$existing) json_response(['success' => false, 'error' => 'Invoice not found.'], 404);
                if ($existing['status'] === 'void') json_response(['success' => false, 'error' => 'Cannot edit a voided invoice.'], 422);
                $supplier_id = (int)$existing['supplier_id']; // from DB, not POST
            } else {
                require_perm('create');
                $supplier_id = (int)($_POST['supplier_id'] ?? 0);
                if (!$supplier_id) json_response(['success' => false, 'error' => 'Supplier required.'], 422);
            }

            $inv_no      = trim($_POST['invoice_no']    ?? '');
            $invoice_date = trim($_POST['invoice_date'] ?? '');
            $due_date    = trim($_POST['due_date']      ?? '') ?: null;
            $ref_no      = trim($_POST['ref_no']        ?? '');
            $note        = trim($_POST['note']          ?? '');
            $discount    = max(0, round((float)($_POST['discount'] ?? 0), 2));
            $tax_pct     = max(0, round((float)($_POST['tax_pct']  ?? 0), 2));
            $items_json  = $_POST['items'] ?? '[]';
            $items       = json_decode($items_json, true) ?: [];

            // Validate required fields
            if (!$invoice_date) json_response(['success' => false, 'error' => 'Invoice date required.'], 422);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $invoice_date)) {
                json_response(['success' => false, 'error' => 'Invalid invoice date format (YYYY-MM-DD).'], 422);
            }
            if ($due_date && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due_date)) {
                json_response(['success' => false, 'error' => 'Invalid due date format (YYYY-MM-DD).'], 422);
            }
            if (!count($items)) json_response(['success' => false, 'error' => 'At least one line item is required.'], 422);

            // Compute totals
            $subtotal = 0;
            foreach ($items as $idx => &$it) {
                $it['qty']        = max(0, (float)($it['qty']        ?? 0));
                $it['unit_price'] = max(0, (float)($it['unit_price'] ?? 0));
                $it['line_total'] = round($it['qty'] * $it['unit_price'], 2);
                $subtotal        += $it['line_total'];
                $it['description'] = trim($it['description'] ?? '');
                if ($it['description'] === '') {
                    json_response(['success' => false, 'error' => "Line item #" . ($idx + 1) . " has an empty description."], 422);
                }
                $it['product_id'] = (int)($it['product_id'] ?? 0) ?: null;
                $it['unit']       = trim($it['unit'] ?? '');
            }
            unset($it);

            $subtotal   = round($subtotal, 2);
            $after_disc = max(0, $subtotal - $discount);
            $tax_amount = round($after_disc * $tax_pct / 100, 2);
            $total      = round($after_disc + $tax_amount, 2);

            $pdo = db();
            try {
                $pdo->beginTransaction();

                if ($id) {
                    // Check for duplicate invoice_no on edit
                    if ($inv_no) {
                        $dup = $pdo->prepare('SELECT id FROM supplier_invoices WHERE invoice_no=? AND id!=?');
                        $dup->execute([$inv_no, $id]);
                        if ($dup->fetch()) {
                            $pdo->rollBack();
                            json_response(['success' => false, 'error' => 'Invoice number already exists.'], 422);
                        }
                    }
                    $pdo->prepare("UPDATE supplier_invoices SET invoice_no=?, invoice_date=?, due_date=?,
                        ref_no=?, subtotal=?, discount=?, tax_pct=?, tax_amount=?, total=?, note=?,
                        updated_at=NOW() WHERE id=?")
                        ->execute([$inv_no, $invoice_date, $due_date, $ref_no,
                                   $subtotal, $discount, $tax_pct, $tax_amount, $total, $note, $id]);
                    $pdo->prepare('DELETE FROM supplier_invoice_items WHERE invoice_id=?')->execute([$id]);
                } else {
                    $tmp_inv_no = 'SI-TEMP-' . uniqid();
                    $pdo->prepare("INSERT INTO supplier_invoices
                        (supplier_id, invoice_no, invoice_date, due_date, ref_no,
                         subtotal, discount, tax_pct, tax_amount, total, status, created_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', ?)")
                        ->execute([$supplier_id, $tmp_inv_no, $invoice_date, $due_date, $ref_no,
                                   $subtotal, $discount, $tax_pct, $tax_amount, $total,
                                   (int)$_SESSION['user_id']]);
                    $id = (int)$pdo->lastInsertId();
                    // Assign invoice_no from actual DB ID to avoid race conditions
                    if (!$inv_no) $inv_no = 'SI-' . str_pad($id, 5, '0', STR_PAD_LEFT);
                    $pdo->prepare('UPDATE supplier_invoices SET invoice_no=? WHERE id=?')->execute([$inv_no, $id]);
                }

                // Insert line items
                $si = $pdo->prepare("INSERT INTO supplier_invoice_items
                    (invoice_id, product_id, description, qty, unit, unit_price, line_total, sort_order)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                foreach ($items as $ord => $it) {
                    $si->execute([
                        $id, $it['product_id'], $it['description'],
                        $it['qty'], $it['unit'], $it['unit_price'], $it['line_total'], $ord
                    ]);
                }

                recalc_supplier_invoice_status($id);
                $pdo->commit();

                $verb = $_POST['id'] ?? 0 ? 'updated' : 'created';
                log_activity('supplier_ledger', $verb === 'updated' ? 'update' : 'create',
                    "Invoice #$id ($inv_no) $verb, Supplier ID $supplier_id, Total: $total", $id);

                json_response(['success' => true, 'id' => $id, 'invoice_no' => $inv_no]);
            } catch (\Throwable $e) {
                $pdo->rollBack();
                json_response(['success' => false, 'error' => 'Database error.'], 500);
            }
            break;
        }

        /* ── Mark invoice as Received ────────────────────── */
        case 'mark_received': {
            require_perm('edit');
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) json_response(['success' => false, 'error' => 'Invalid ID.'], 422);
            $inv = db()->prepare('SELECT status FROM supplier_invoices WHERE id=?');
            $inv->execute([$id]);
            $row = $inv->fetch();
            if (!$row)                      json_response(['success' => false, 'error' => 'Invoice not found.'], 404);
            if ($row['status'] !== 'draft') json_response(['success' => false, 'error' => 'Only draft invoices can be marked received.'], 422);
            db()->prepare("UPDATE supplier_invoices SET status='received', updated_at=NOW() WHERE id=?")->execute([$id]);
            log_activity('supplier_ledger', 'mark_received', "Invoice #$id marked received", $id);
            json_response(['success' => true]);
            break;
        }

        /* ── Add payment ─────────────────────────────────── */
        case 'add_payment': {
            require_perm('edit');
            $inv_id   = (int)($_POST['invoice_id']  ?? 0);
            $amount   = round((float)($_POST['amount']       ?? 0), 2);
            $pmt_date = trim($_POST['payment_date'] ?? '');
            $method   = trim($_POST['method']       ?? 'cash');
            $voucher  = trim($_POST['voucher_no']   ?? '');
            $ref      = trim($_POST['reference']    ?? '');
            $note     = trim($_POST['note']         ?? '');

            if (!$inv_id || $amount <= 0) json_response(['success' => false, 'error' => 'Invalid invoice or amount.'], 422);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $pmt_date)) json_response(['success' => false, 'error' => 'Invalid payment date.'], 422);
            if (!in_array($method, ['cash', 'bank_transfer', 'cheque', 'other'])) $method = 'cash';

            $inv = db()->prepare('SELECT supplier_id, status FROM supplier_invoices WHERE id=?');
            $inv->execute([$inv_id]);
            $inv_row = $inv->fetch();
            if (!$inv_row)                     json_response(['success' => false, 'error' => 'Invoice not found.'], 404);
            if ($inv_row['status'] === 'void') json_response(['success' => false, 'error' => 'Cannot add payment to a voided invoice.'], 422);
            if ($inv_row['status'] === 'draft') json_response(['success' => false, 'error' => 'Invoice must be marked as received before recording a payment.'], 422);

            $pdo = db();
            try {
                $pdo->beginTransaction();
                // Use a unique placeholder so UNIQUE-constrained columns don't clash under concurrency
                $tmp_voucher = 'VN-TEMP-' . uniqid();
                $pdo->prepare("INSERT INTO supplier_payments
                    (invoice_id, supplier_id, payment_date, amount, method, voucher_no, reference, note)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$inv_id, $inv_row['supplier_id'], $pmt_date, $amount, $method, $tmp_voucher, $ref, $note]);
                $pmt_id = (int)$pdo->lastInsertId();
                if (empty($voucher)) $voucher = 'VN-' . str_pad($pmt_id, 5, '0', STR_PAD_LEFT);
                $pdo->prepare('UPDATE supplier_payments SET voucher_no=? WHERE id=?')->execute([$voucher, $pmt_id]);
                recalc_supplier_invoice_status($inv_id);
                $pdo->commit();
            } catch (\Throwable $e) {
                $pdo->rollBack();
                json_response(['success' => false, 'error' => 'Database error.'], 500);
            }

            $upd = db()->prepare('SELECT amount_paid, balance_due, status FROM supplier_invoices WHERE id=?');
            $upd->execute([$inv_id]);
            $r = $upd->fetch();
            log_activity('supplier_ledger', 'add_payment', "Payment $voucher ৳$amount added to invoice #$inv_id", $pmt_id);
            json_response([
                'success'    => true,
                'paid'       => $r['amount_paid'],
                'due'        => $r['balance_due'],
                'status'     => $r['status'],
                'voucher_no' => $voucher,
                'payment_id' => $pmt_id,
            ]);
            break;
        }

        /* ── Delete payment ──────────────────────────────── */
        case 'delete_payment': {
            require_perm('delete');
            $pmt_id = (int)($_POST['id'] ?? 0);
            if (!$pmt_id) json_response(['success' => false, 'error' => 'Invalid ID.'], 422);
            $pmt = db()->prepare('SELECT invoice_id FROM supplier_payments WHERE id=?');
            $pmt->execute([$pmt_id]);
            $pmt_row = $pmt->fetch();
            if (!$pmt_row) json_response(['success' => false, 'error' => 'Payment not found.'], 404);
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $pdo->prepare('DELETE FROM supplier_payments WHERE id=?')->execute([$pmt_id]);
                recalc_supplier_invoice_status((int)$pmt_row['invoice_id']);
                $pdo->commit();
            } catch (\Throwable $e) {
                $pdo->rollBack();
                json_response(['success' => false, 'error' => 'Database error.'], 500);
            }
            log_activity('supplier_ledger', 'delete_payment', "Payment #$pmt_id deleted", $pmt_id);
            json_response(['success' => true]);
            break;
        }

        /* ── Void invoice ────────────────────────────────── */
        case 'void': {
            require_perm('delete'); // admin only via role matrix
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) json_response(['success' => false, 'error' => 'Invalid ID.'], 422);
            $inv = db()->prepare('SELECT status FROM supplier_invoices WHERE id=?');
            $inv->execute([$id]);
            $row = $inv->fetch();
            if (!$row)                     json_response(['success' => false, 'error' => 'Invoice not found.'], 404);
            if ($row['status'] === 'void') json_response(['success' => false, 'error' => 'Already voided.'], 422);
            db()->prepare("UPDATE supplier_invoices SET status='void', updated_at=NOW() WHERE id=?")->execute([$id]);
            log_activity('supplier_ledger', 'void', "Invoice #$id voided", $id);
            json_response(['success' => true]);
            break;
        }

        /* ── Delete invoice ──────────────────────────────── */
        case 'delete': {
            require_perm('delete');
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) json_response(['success' => false, 'error' => 'Invalid ID.'], 422);
            $inv = db()->prepare('SELECT status FROM supplier_invoices WHERE id=?');
            $inv->execute([$id]);
            $row = $inv->fetch();
            if (!$row) json_response(['success' => false, 'error' => 'Invoice not found.'], 404);
            if (!in_array($row['status'], ['draft', 'void'])) {
                json_response(['success' => false, 'error' => 'Only draft or voided invoices can be deleted.'], 422);
            }
            $pmt_count = db()->prepare('SELECT COUNT(*) FROM supplier_payments WHERE invoice_id=?');
            $pmt_count->execute([$id]);
            if ($pmt_count->fetchColumn() > 0) {
                json_response(['success' => false, 'error' => 'Cannot delete invoice with payments. Delete payments first.'], 422);
            }
            // CASCADE on supplier_invoice_items handles items automatically
            db()->prepare('DELETE FROM supplier_invoices WHERE id=?')->execute([$id]);
            log_activity('supplier_ledger', 'delete', "Invoice #$id deleted", $id);
            json_response(['success' => true]);
            break;
        }

        /* ── Summary: all suppliers outstanding ──────────── */
        case 'summary': {
            $rows = db()->query("
                SELECT c.id, c.name,
                    COALESCE((
                        SELECT SUM(si2.total)
                        FROM supplier_invoices si2
                        WHERE si2.supplier_id = c.id AND si2.status != 'void'
                    ), 0) AS total_invoiced,
                    COALESCE((
                        SELECT SUM(sp2.amount)
                        FROM supplier_payments sp2
                        JOIN supplier_invoices si3 ON si3.id = sp2.invoice_id AND si3.status != 'void'
                        WHERE sp2.supplier_id = c.id
                    ), 0) AS total_paid
                FROM companies c
                HAVING (total_invoiced > 0 OR total_paid > 0)
                ORDER BY c.name
            ")->fetchAll();

            $result = array_map(function ($r) {
                $r['outstanding'] = round((float)$r['total_invoiced'] - (float)$r['total_paid'], 2);
                return $r;
            }, $rows);

            json_response(['success' => true, 'rows' => $result]);
            break;
        }

        /* ── Statement: per-supplier ledger ──────────────── */
        case 'statement': {
            $supplier_id = (int)($_GET['supplier_id'] ?? 0);
            $from        = trim($_GET['from'] ?? '');
            $to          = trim($_GET['to']   ?? '');

            if (!$supplier_id) json_response(['success' => false, 'error' => 'supplier_id required.'], 422);

            $company = db()->prepare('SELECT id, name, address FROM companies WHERE id=?');
            $company->execute([$supplier_id]);
            $company = $company->fetch();
            if (!$company) json_response(['success' => false, 'error' => 'Supplier not found.'], 404);

            // ── DR entries: supplier_invoices ──
            $iWhere  = "si.supplier_id = ? AND si.status != 'void'";
            $iParams = [$supplier_id];
            if ($from) { $iWhere .= ' AND si.invoice_date >= ?'; $iParams[] = $from; }
            if ($to)   { $iWhere .= ' AND si.invoice_date <= ?'; $iParams[] = $to;   }

            $iStmt = db()->prepare("
                SELECT si.id, si.invoice_date AS date, si.invoice_no AS ref,
                       si.ref_no AS di_ref, si.total AS debit, si.status, si.note
                FROM supplier_invoices si
                WHERE $iWhere ORDER BY si.invoice_date, si.id
            ");
            $iStmt->execute($iParams);

            $ledger = [];
            foreach ($iStmt->fetchAll() as $r) {
                $ii = db()->prepare("SELECT description, qty, unit, unit_price FROM supplier_invoice_items WHERE invoice_id=? ORDER BY sort_order, id");
                $ii->execute([$r['id']]);
                $ledger[] = [
                    'date'   => $r['date'],  'type'   => 'Invoice',
                    'ref'    => $r['ref'],   'di_ref' => $r['di_ref'],
                    'debit'  => (float)$r['debit'], 'credit' => 0,
                    'note'   => $r['note'],  'items'  => $ii->fetchAll(),
                ];
            }

            // ── CR entries: supplier_payments ──
            $pWhere  = 'sp.supplier_id = ? AND si.supplier_id = ?';
            $pParams = [$supplier_id, $supplier_id];
            if ($from) { $pWhere .= ' AND sp.payment_date >= ?'; $pParams[] = $from; }
            if ($to)   { $pWhere .= ' AND sp.payment_date <= ?'; $pParams[] = $to;   }

            $pStmt = db()->prepare("
                SELECT sp.payment_date AS date, sp.voucher_no AS ref,
                       sp.amount AS credit, sp.method, sp.reference, sp.note
                FROM supplier_payments sp
                JOIN supplier_invoices si ON sp.invoice_id = si.id AND si.status != 'void'
                WHERE $pWhere ORDER BY sp.payment_date, sp.id
            ");
            $pStmt->execute($pParams);
            foreach ($pStmt->fetchAll() as $r) {
                $ledger[] = [
                    'date'   => $r['date'],  'type'   => 'Payment',
                    'ref'    => $r['ref'],   'di_ref' => '',
                    'debit'  => 0,           'credit' => (float)$r['credit'],
                    'note'   => $r['note'] ?: ($r['method'] . ($r['reference'] ? ' · ' . $r['reference'] : '')),
                    'items'  => [],
                ];
            }

            // Sort by date (invoices before payments on same date)
            usort($ledger, fn($a, $b) => $a['date'] <=> $b['date'] ?: ($a['type'] === 'Invoice' ? -1 : 1));

            // Running balance (positive = we owe supplier)
            $balance = 0;
            foreach ($ledger as &$entry) {
                $balance += $entry['debit'] - $entry['credit'];
                $entry['balance'] = round($balance, 2);
            }
            unset($entry);

            $total_invoiced = array_sum(array_column($ledger, 'debit'));
            $total_paid     = array_sum(array_column($ledger, 'credit'));

            json_response([
                'success'        => true,
                'company'        => ['name' => $company['name'], 'address' => $company['address'] ?? ''],
                'ledger'         => $ledger,
                'total_invoiced' => round($total_invoiced, 2),
                'total_paid'     => round($total_paid, 2),
                'outstanding'    => round($total_invoiced - $total_paid, 2),
            ]);
            break;
        }

        default:
            json_response(['success' => false, 'error' => 'Unknown action.'], 400);
    }
} catch (\Throwable $e) {
    error_log('ajax_supplier error: ' . $e->getMessage());
    json_response(['success' => false, 'error' => 'Server error. Please try again.'], 500);
}
