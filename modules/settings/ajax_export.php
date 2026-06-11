<?php
ob_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
ob_clean();

// Auth guard
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthenticated']);
    exit;
}
// EXPORT-3 fix: validate CSRF on all requests, including GET-based exports.
// Exports are session-protected reads but should still require a valid token
// to prevent cross-site request forgery that leaks party/financial data.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
} else {
    // For GET exports the JS sends the token as a query-string parameter.
    $get_csrf = $_GET['csrf_token'] ?? '';
    if (empty($get_csrf) || !hash_equals($_SESSION['csrf_token'] ?? '', $get_csrf)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'CSRF validation failed.']);
        exit;
    }
}

require_perm('edit'); // export/import is edit-level

$action = $_POST['action'] ?? $_GET['action'] ?? '';

/* ─────────────────────────────────────────────────────────────
   HELPERS
───────────────────────────────────────────────────────────── */
/**
 * P7E-1: Neutralise CSV formula injection.
 * Values starting with =, +, -, @, tab, or CR are prefixed with a single quote
 * so spreadsheet apps treat them as plain text, not formulas.
 */
function csv_safe_row(array $row): array {
    return array_map(function($v) {
        $s = (string)$v;
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $s;
        }
        return $v;
    }, $row);
}

function send_csv(string $filename, array $rows): void {
    if (empty($rows)) {
        json_response(['success' => false, 'error' => 'No data to export.'], 404);
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-cache');
    $out = fopen('php://output', 'w');
    fputcsv($out, array_keys($rows[0]));
    foreach ($rows as $row) fputcsv($out, csv_safe_row($row));
    fclose($out);
    exit;
}

function send_json_file(string $filename, $data): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-cache');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

function parse_csv_upload(string $field): array {
    if (empty($_FILES[$field]['tmp_name'])) {
        json_response(['success' => false, 'error' => 'No file uploaded.'], 422);
    }
    if ($_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
        json_response(['success' => false, 'error' => 'Upload error.'], 422);
    }
    $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
    if ($ext !== 'csv') {
        json_response(['success' => false, 'error' => 'Only CSV files are accepted.'], 422);
    }
    $handle = fopen($_FILES[$field]['tmp_name'], 'r');
    $headers = fgetcsv($handle);
    if (!$headers) {
        fclose($handle);
        json_response(['success' => false, 'error' => 'Empty or invalid CSV.'], 422);
    }
    $rows = [];
    while (($row = fgetcsv($handle)) !== false) {
        if (count($row) === count($headers)) {
            $rows[] = array_combine($headers, $row);
        }
    }
    fclose($handle);
    return [$headers, $rows];
}

function parse_json_upload(string $field) {
    if (empty($_FILES[$field]['tmp_name'])) {
        json_response(['success' => false, 'error' => 'No file uploaded.'], 422);
    }
    $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
    if ($ext !== 'json') {
        json_response(['success' => false, 'error' => 'Only JSON files are accepted.'], 422);
    }
    $contents = file_get_contents($_FILES[$field]['tmp_name']);
    $data = json_decode($contents, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        json_response(['success' => false, 'error' => 'Invalid JSON file.'], 422);
    }
    return $data;
}

/**
 * Accept YYYY-MM-DD, DD-MM-YYYY, or DD/MM/YYYY — return YYYY-MM-DD or null.
 */
function parse_date_flexible(string $raw): ?string {
    $raw = trim($raw);
    if ($raw === '') return null;
    if (\DateTime::createFromFormat('Y-m-d', $raw) !== false) return $raw;
    $d = \DateTime::createFromFormat('d-m-Y', $raw);
    if ($d !== false) return $d->format('Y-m-d');
    $d = \DateTime::createFromFormat('d/m/Y', $raw);
    if ($d !== false) return $d->format('Y-m-d');
    return null;
}

/**
 * EXPORT-2 fix: Canonical recalc_invoice_status — mirrors ajax_billing.php exactly.
 * Previous version forced 'draft' on all unpaid invoices (wrong).
 * This version preserves 'sent' status and handles zero-total invoices correctly.
 */
function recalc_invoice_status(int $inv_id): void {
    $inv = db()->prepare('SELECT total, status FROM invoices WHERE id=?');
    $inv->execute([$inv_id]);
    $row = $inv->fetch();
    if (!$row) return;
    if ($row['status'] === 'void') return;

    $total = (float)$row['total'];

    $paid_stmt = db()->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id=?');
    $paid_stmt->execute([$inv_id]);
    $paid = (float)$paid_stmt->fetchColumn();

    if ($total <= 0) {
        $new_status = 'paid';
    } elseif ($paid <= 0) {
        if (in_array($row['status'], ['partial', 'paid'])) {
            $new_status = 'sent';
        } else {
            $new_status = $row['status']; // preserve 'draft' or 'sent'
        }
    } elseif ($paid >= $total) {
        $new_status = 'paid';
    } else {
        $new_status = 'partial';
    }

    db()->prepare('UPDATE invoices SET status=?, amount_paid=?, balance_due=? WHERE id=?')
        ->execute([$new_status, round($paid, 2), round($total - $paid, 2), $inv_id]);
}

/**
 * recalc_supplier_invoice_status — mirrors ajax_supplier.php exactly.
 * Used by import_supplier_ledger to sync status after inserting payments.
 */
function recalc_supplier_invoice_status(int $inv_id): void {
    $inv = db()->prepare('SELECT total, status FROM supplier_invoices WHERE id=?');
    $inv->execute([$inv_id]);
    $row = $inv->fetch();
    if (!$row) return;
    if ($row['status'] === 'void') return;

    $total = (float)$row['total'];

    $paid_stmt = db()->prepare('SELECT COALESCE(SUM(amount),0) FROM supplier_payments WHERE invoice_id=?');
    $paid_stmt->execute([$inv_id]);
    $paid = (float)$paid_stmt->fetchColumn();

    if ($total <= 0) {
        $new_status = 'paid';
    } elseif ($paid <= 0) {
        if (in_array($row['status'], ['partial', 'paid'])) {
            $new_status = 'received';
        } else {
            $new_status = $row['status'];
        }
    } elseif ($paid >= $total) {
        $new_status = 'paid';
    } else {
        $new_status = 'partial';
    }

    db()->prepare('UPDATE supplier_invoices SET status=?, amount_paid=?, balance_due=? WHERE id=?')
        ->execute([$new_status, round($paid, 2), round($total - $paid, 2), $inv_id]);
}

/* ─────────────────────────────────────────────────────────────
   ACTIONS
───────────────────────────────────────────────────────────── */
try {
    switch ($action) {

        /* ══════════════════════════════════════════════════════
           RESIN RECORDS — export / import
        ══════════════════════════════════════════════════════ */
        case 'export_resin':
            $rows = db()->query("
                SELECT r.id, r.date, r.shift, r.transaction,
                       COALESCE(d.value,'') AS source,
                       r.pp, r.lldpe, r.hdpe, r.fg_pp, r.tpt, r.cc,
                       r.bags, r.kgs, r.created_at
                FROM resin_records r
                LEFT JOIN dropdown_values d ON d.id = r.source_id
                ORDER BY r.date DESC, r.id DESC
            ")->fetchAll();
            log_activity('export', 'export_resin', 'Resin records exported (' . count($rows) . ' rows)');
            send_csv('resin_records_' . date('Ymd') . '.csv', $rows);
            break;

        case 'import_resin':
            require_perm('create');
            [$headers, $rows] = parse_csv_upload('file');
            $required = ['date', 'shift', 'transaction'];
            foreach ($required as $col) {
                if (!in_array($col, $headers)) {
                    json_response(['success' => false, 'error' => "CSV must have column: $col"], 422);
                }
            }
            $cols   = ['pp', 'lldpe', 'hdpe', 'fg_pp', 'tpt', 'cc'];
            $stmt   = db()->prepare("INSERT INTO resin_records
                        (`date`,shift,`transaction`,source_id,pp,lldpe,hdpe,fg_pp,tpt,cc,bags,kgs)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
            $srcStmt = db()->prepare("SELECT id FROM dropdown_values WHERE type='sources' AND value=? LIMIT 1");
            $imported = 0;
            foreach ($rows as $row) {
                $date = trim($row['date'] ?? '');
                $shift = in_array($row['shift'] ?? '', ['day', 'night']) ? $row['shift'] : 'day';
                $txn   = in_array($row['transaction'] ?? '', ['in', 'out']) ? $row['transaction'] : 'in';
                if (!$date) continue;
                // resolve source
                $srcId = null;
                if (!empty($row['source'])) {
                    $srcStmt->execute([trim($row['source'])]);
                    $s = $srcStmt->fetchColumn();
                    if ($s) $srcId = (int)$s;
                }
                $vals = []; $bags = 0;
                foreach ($cols as $c) {
                    $v = max(0, (float)($row[$c] ?? 0));
                    $vals[] = $v;
                    $bags += $v;
                }
                $kgs = $bags * 25;
                $stmt->execute([$date, $shift, $txn, $srcId, ...$vals, $bags, $kgs]);
                $imported++;
            }
            log_activity('import', 'import_resin', "Resin records imported: $imported rows");
            json_response(['success' => true, 'imported' => $imported]);
            break;

        /* ══════════════════════════════════════════════════════
           STOCK IN — export / import
        ══════════════════════════════════════════════════════ */
        case 'export_stock_in':
            $rows = db()->query("
                SELECT si.id AS stock_in_id, si.date, si.shift,
                       dm.value AS mfg,
                       sii.id AS item_id, sii.row_type,
                       COALESCE(dp.value,'') AS product,
                       COALESCE(dg.name,'')  AS product_group,
                       sii.qty,
                       COALESCE(du.value,'') AS qty_uom
                FROM stock_in si
                JOIN dropdown_values dm  ON dm.id = si.mfg_id
                JOIN stock_in_items sii  ON sii.stock_in_id = si.id
                LEFT JOIN dropdown_values dp ON dp.id = sii.product_id
                LEFT JOIN group_products  dg ON dg.id = sii.group_id
                LEFT JOIN dropdown_values du ON du.id = sii.qty_uom_id
                ORDER BY si.date DESC, si.id DESC, sii.sort_order
            ")->fetchAll();
            log_activity('export', 'export_stock_in', 'Stock In exported (' . count($rows) . ' rows)');
            send_csv('stock_in_' . date('Ymd') . '.csv', $rows);
            break;

        case 'import_stock_in':
            require_perm('create');
            [$headers, $rows] = parse_csv_upload('file');
            // Group rows by stock_in_id (if re-importing exported file) or create new headers
            // Required headers: date, mfg, product OR product_group, qty
            $required = ['date', 'mfg'];
            foreach ($required as $col) {
                if (!in_array($col, $headers)) {
                    json_response(['success' => false, 'error' => "CSV must have column: $col"], 422);
                }
            }
            $getMfg  = db()->prepare("SELECT id FROM dropdown_values WHERE type='mfg' AND value=? LIMIT 1");
            $getProd = db()->prepare("SELECT id FROM dropdown_values WHERE type='product' AND value=? LIMIT 1");
            $getUom  = db()->prepare("SELECT id FROM dropdown_values WHERE type='qty_uom' AND value=? LIMIT 1");
            $getGrp  = db()->prepare("SELECT id FROM group_products WHERE name=? LIMIT 1");
            $insSI   = db()->prepare("INSERT INTO stock_in (`date`,shift,mfg_id) VALUES (?,?,?)");
            $insItem = db()->prepare("INSERT INTO stock_in_items (stock_in_id,row_type,product_id,group_id,qty,qty_uom_id,sort_order) VALUES (?,?,?,?,?,?,?)");

            // Group by date+mfg+shift to create header rows
            $grouped = [];
            foreach ($rows as $row) {
                $key = ($row['date'] ?? '') . '|' . ($row['mfg'] ?? '') . '|' . ($row['shift'] ?? 'day');
                $grouped[$key][] = $row;
            }
            $imported = 0;
            foreach ($grouped as $key => $items) {
                $first = $items[0];
                $date  = trim($first['date'] ?? '');
                $shift = in_array($first['shift'] ?? '', ['day','night']) ? $first['shift'] : 'day';
                if (!$date) continue;
                $getMfg->execute([trim($first['mfg'] ?? '')]);
                $mfgId = $getMfg->fetchColumn();
                if (!$mfgId) continue;
                $insSI->execute([$date, $shift, $mfgId]);
                $siId = (int)db()->lastInsertId();
                $sort = 0;
                foreach ($items as $item) {
                    $rowType = 'single'; $prodId = null; $grpId = null;
                    if (!empty($item['product_group'])) {
                        $getGrp->execute([trim($item['product_group'])]);
                        $grpId = $getGrp->fetchColumn() ?: null;
                        if ($grpId) $rowType = 'group';
                    }
                    if (!$grpId && !empty($item['product'])) {
                        $getProd->execute([trim($item['product'])]);
                        $prodId = $getProd->fetchColumn() ?: null;
                    }
                    $qty = max(0, (float)($item['qty'] ?? 0));
                    $uomId = null;
                    if (!empty($item['qty_uom'])) {
                        $getUom->execute([trim($item['qty_uom'])]);
                        $uomId = $getUom->fetchColumn() ?: null;
                    }
                    $insItem->execute([$siId, $rowType, $prodId, $grpId, $qty, $uomId, $sort++]);
                }
                $imported++;
            }
            log_activity('import', 'import_stock_in', "Stock In imported: $imported records");
            json_response(['success' => true, 'imported' => $imported]);
            break;

        /* ══════════════════════════════════════════════════════
           STOCK OUT — export / import
        ══════════════════════════════════════════════════════ */
        case 'export_stock_out':
            $rows = db()->query("
                SELECT so.id AS stock_out_id, so.date, so.invoice, c.name AS company,
                       soi.id AS item_id, soi.row_type,
                       COALESCE(dp.value,'') AS product,
                       COALESCE(dg.name,'')  AS product_group,
                       soi.qty,
                       COALESCE(du.value,'') AS qty_uom,
                       so.note
                FROM stock_out so
                JOIN companies c              ON c.id  = so.company_id
                JOIN stock_out_items soi      ON soi.stock_out_id = so.id
                LEFT JOIN dropdown_values dp  ON dp.id = soi.product_id
                LEFT JOIN group_products  dg  ON dg.id = soi.group_id
                LEFT JOIN dropdown_values du  ON du.id = soi.qty_uom_id
                ORDER BY so.date DESC, so.id DESC, soi.sort_order
            ")->fetchAll();
            log_activity('export', 'export_stock_out', 'Stock Out exported (' . count($rows) . ' rows)');
            send_csv('stock_out_' . date('Ymd') . '.csv', $rows);
            break;

        /* ══════════════════════════════════════════════════════
           INVOICES — export only (financial data, no import)
        ══════════════════════════════════════════════════════ */
        case 'export_invoices':
            $rows = db()->query("
                SELECT i.id, i.invoice_no, i.invoice_type, i.invoice_date, i.due_date,
                       c.name AS company, i.subtotal, i.discount,
                       i.tax_pct, i.tax_amount, i.total,
                       i.amount_paid, i.balance_due, i.status, i.manual_di_no, i.note,
                       i.created_at
                FROM invoices i
                JOIN companies c ON c.id = i.company_id
                ORDER BY i.invoice_date DESC, i.id DESC
            ")->fetchAll();
            log_activity('export', 'export_invoices', 'Invoices exported (' . count($rows) . ' rows)');
            send_csv('invoices_' . date('Ymd') . '.csv', $rows);
            break;

        /* ══════════════════════════════════════════════════════
           PARTY LEDGER (payments + invoice summary) — export
        ══════════════════════════════════════════════════════ */
        case 'export_party_ledger':
            $rows = db()->query("
                SELECT c.name AS party, i.invoice_no, i.invoice_type, i.invoice_date,
                       i.total AS invoice_total, i.amount_paid, i.balance_due,
                       i.status AS invoice_status, i.manual_di_no,
                       p.payment_date, p.amount AS payment_amount,
                       p.method AS payment_method, p.mr_no,
                       p.reference, p.note AS payment_note
                FROM companies c
                JOIN invoices i  ON i.company_id  = c.id
                LEFT JOIN payments p ON p.invoice_id = i.id
                ORDER BY c.name, i.invoice_date DESC, p.payment_date
            ")->fetchAll();
            log_activity('export', 'export_party_ledger', 'Party ledger exported (' . count($rows) . ' rows)');
            send_csv('party_ledger_' . date('Ymd') . '.csv', $rows);
            break;

        case 'import_party_ledger': {
            require_perm('create');
            [$headers, $rows] = parse_csv_upload('file');
            $required = ['invoice_date', 'party', 'invoice_no'];
            foreach ($required as $col) {
                if (!in_array($col, $headers)) {
                    json_response(['success' => false, 'error' => "CSV must have column: $col"], 422);
                }
            }

            // ── Prepared statements ──────────────────────────────────────────
            $getCompany = db()->prepare("SELECT id FROM companies WHERE name=? LIMIT 1");
            $insCompany = db()->prepare("INSERT INTO companies (name) VALUES (?)");
            $chkInv     = db()->prepare("SELECT id FROM invoices WHERE invoice_no=? LIMIT 1");
            $insInv     = db()->prepare("
                INSERT INTO invoices
                    (invoice_type, company_id, invoice_no, invoice_date, manual_di_no,
                     subtotal, total, status, created_at, updated_at)
                VALUES ('ledger', ?, ?, ?, ?, 0, 0, 'draft', NOW(), NOW())
            ");
            // Bug fix: insItem now includes the `unit` column (was missing, causing silent data loss)
            $insItem    = db()->prepare("
                INSERT INTO invoice_items (invoice_id, description, qty, unit, unit_price, line_total, sort_order)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $updTotal   = db()->prepare("
                UPDATE invoices
                SET subtotal=?, total=?, updated_at=NOW()
                WHERE id=?
            ");
            $chkPmt     = db()->prepare("
                SELECT COUNT(*) FROM payments
                WHERE invoice_id=? AND payment_date=? AND amount=?
            ");
            // EXPORT-1 fix: include company_id in payment insert to satisfy NOT NULL FK constraint
            $insPmt     = db()->prepare("
                INSERT INTO payments (invoice_id, company_id, payment_date, amount, method, mr_no, reference, note)
                VALUES (?, ?, ?, ?, ?, '', '', '')
            ");
            $updMrNo    = db()->prepare("UPDATE payments SET mr_no=? WHERE id=?");

            // ── Group CSV rows by invoice_no ─────────────────────────────────
            $groups = [];
            foreach ($rows as $row) {
                $inv_no = trim($row['invoice_no'] ?? '');
                if ($inv_no === '') continue;
                $groups[$inv_no][] = $row;
            }

            $imported         = 0;
            $updated          = 0; // existing invoices that had new payments appended
            $skipped          = 0;
            $parties_created  = 0;
            $payments_imported = 0;
            $errors           = [];

            foreach ($groups as $inv_no => $group_rows) {
                $first = $group_rows[0];

                // ── 1. Validate invoice date ─────────────────────────────────
                $inv_date = parse_date_flexible($first['invoice_date'] ?? '');
                if ($inv_date === null) {
                    $errors[] = "Skipped $inv_no: invalid or missing invoice_date";
                    $skipped++;
                    continue;
                }

                // ── 2. Resolve / create company ──────────────────────────────
                $party_name = trim($first['party'] ?? '');
                if ($party_name === '') {
                    $errors[] = "Skipped $inv_no: missing party name";
                    $skipped++;
                    continue;
                }
                $getCompany->execute([$party_name]);
                $company_id = $getCompany->fetchColumn();
                if (!$company_id) {
                    $insCompany->execute([$party_name]);
                    $company_id = (int)db()->lastInsertId();
                    $parties_created++;
                    $errors[] = "Party auto-created: $party_name";
                }

                // ── 3. Check for existing invoice ────────────────────────────
                $chkInv->execute([$inv_no]);
                $inv_id = $chkInv->fetchColumn();
                $inv_is_new = ($inv_id === false);

                if ($inv_is_new) {
                    // ── 3a–3d. Insert invoice + items + payments in one transaction ──
                    // EXPORT-6 fix: payments and recalc are now inside the transaction so
                    // a payment insert failure rolls back the whole invoice, not just the payment.
                    try {
                        $pdo = db();
                        $pdo->beginTransaction();

                        $manual_di = trim($first['manual_di_no'] ?? '');
                        $insInv->execute([$company_id, $inv_no, $inv_date, $manual_di ?: null]);
                        $inv_id = (int)$pdo->lastInsertId();

                        // ── 3b. Build invoice total ───────────────────────────
                        // The party-ledger CSV is a payment summary, not an itemised export.
                        // It has `invoice_total` (the invoice grand total) but no per-line
                        // item columns. We read that value directly and insert one summary
                        // line item so billing views have something to display.
                        // If the CSV does carry item columns (item_description / item_qty /
                        // item_unit_price), those take priority and are itemised normally.
                        $sort   = 0;
                        $subtot = 0.0;
                        $has_items = false;
                        foreach ($group_rows as $r) {
                            $desc  = trim($r['item_description'] ?? '');
                            if ($desc === '') continue;
                            $has_items = true;
                            $qty   = ($r['item_qty']        ?? '') !== '' ? (float)$r['item_qty']        : 1.0;
                            $price = ($r['item_unit_price'] ?? '') !== '' ? (float)$r['item_unit_price']  : 0.0;
                            $line  = round($qty * $price, 2);
                            $insItem->execute([$inv_id, $desc, $qty, '', $price, $line, $sort++]);
                            $subtot += $line;
                        }

                        if (!$has_items) {
                            // Use invoice_total from the ledger CSV as a single summary line.
                            $inv_total_raw = ($first['invoice_total'] ?? '');
                            $subtot = $inv_total_raw !== '' ? max(0.0, (float)$inv_total_raw) : 0.0;
                            if ($subtot > 0) {
                                $insItem->execute([$inv_id, 'Invoice total (imported)', 1, '', $subtot, $subtot, 0]);
                            }
                        }

                        // ── 3c. Update invoice total ─────────────────────────
                        $total = round($subtot, 2);
                        $updTotal->execute([$total, $total, $inv_id]);

                        // ── 3d. Insert payments ───────────────────────────────
                        foreach ($group_rows as $r) {
                            $pmt_date = parse_date_flexible($r['payment_date'] ?? '');
                            $pmt_amt  = ($r['payment_amount'] ?? '') !== '' ? (float)$r['payment_amount'] : 0.0;
                            if ($pmt_date === null || $pmt_amt <= 0) continue;

                            $chkPmt->execute([$inv_id, $pmt_date, $pmt_amt]);
                            if ($chkPmt->fetchColumn() > 0) continue;

                            $method = in_array($r['payment_method'] ?? '', ['cash','bank_transfer','cheque','other'])
                                      ? $r['payment_method'] : 'cash';
                            $insPmt->execute([$inv_id, $company_id, $pmt_date, $pmt_amt, $method]);
                            $pmt_id = (int)$pdo->lastInsertId();

                            $mr_no = trim($r['mr_no'] ?? '');
                            if ($mr_no === '') $mr_no = 'MR-' . str_pad($pmt_id, 5, '0', STR_PAD_LEFT);
                            $updMrNo->execute([$mr_no, $pmt_id]);

                            $payments_imported++;
                        }

                        recalc_invoice_status($inv_id);

                        $pdo->commit();
                        $imported++;

                    } catch (\Throwable $e) {
                        $pdo->rollBack();
                        $errors[] = "DB error on $inv_no: " . $e->getMessage();
                        $skipped++;
                        continue;
                    }
                } else {
                    // Existing invoice: append any new payments and resync status.
                    // ── 4. Insert payments (duplicate-safe) ──────────────────────
                    $new_pmts = 0;
                    foreach ($group_rows as $r) {
                        $pmt_date = parse_date_flexible($r['payment_date'] ?? '');
                        $pmt_amt  = ($r['payment_amount'] ?? '') !== '' ? (float)$r['payment_amount'] : 0.0;
                        if ($pmt_date === null || $pmt_amt <= 0) continue;

                        $chkPmt->execute([$inv_id, $pmt_date, $pmt_amt]);
                        if ($chkPmt->fetchColumn() > 0) continue; // duplicate — skip

                        $method = in_array($r['payment_method'] ?? '', ['cash','bank_transfer','cheque','other'])
                                  ? $r['payment_method'] : 'cash';
                        $insPmt->execute([$inv_id, $company_id, $pmt_date, $pmt_amt, $method]);
                        $pmt_id = (int)db()->lastInsertId();

                        $mr_no = trim($r['mr_no'] ?? '');
                        if ($mr_no === '') $mr_no = 'MR-' . str_pad($pmt_id, 5, '0', STR_PAD_LEFT);
                        $updMrNo->execute([$mr_no, $pmt_id]);

                        $payments_imported++;
                        $new_pmts++;
                    }

                    // ── 5. Recalc invoice status ─────────────────────────────────
                    recalc_invoice_status((int)$inv_id);
                    if ($new_pmts > 0) $updated++;
                }
            }

            log_activity('import', 'import_party_ledger',
                "Party ledger imported: $imported new invoices, $updated updated, $payments_imported payments, $parties_created parties created");

            json_response([
                'success'           => true,
                'imported'          => $imported,
                'updated'           => $updated,
                'skipped'           => $skipped,
                'parties_created'   => $parties_created,
                'payments_imported' => $payments_imported,
                'errors'            => $errors,
            ]);
            break;
        }

        /* ══════════════════════════════════════════════════════
           SUPPLIER LEDGER — export / import
        ══════════════════════════════════════════════════════ */
        case 'export_supplier_ledger': {
            if (!is_module_enabled('supplier_ledger')) {
                json_response(['success' => false, 'error' => 'Supplier Ledger module is not enabled.'], 403);
            }
            $rows = db()->query("
                SELECT c.name AS supplier, si.invoice_no, si.invoice_date, si.due_date,
                       si.ref_no, si.subtotal, si.discount, si.tax_pct,
                       si.total AS invoice_total, si.amount_paid, si.balance_due,
                       si.status AS invoice_status,
                       sp.payment_date, sp.amount AS payment_amount,
                       sp.method AS payment_method, sp.voucher_no,
                       sp.reference, sp.note AS payment_note
                FROM companies c
                JOIN supplier_invoices si   ON si.supplier_id = c.id
                LEFT JOIN supplier_payments sp ON sp.invoice_id = si.id
                ORDER BY c.name, si.invoice_date DESC, sp.payment_date
            ")->fetchAll();
            log_activity('export', 'export_supplier_ledger', 'Supplier ledger exported (' . count($rows) . ' rows)');
            send_csv('supplier_ledger_' . date('Ymd') . '.csv', $rows);
            break;
        }

        case 'import_supplier_ledger': {
            require_perm('create');
            if (!is_module_enabled('supplier_ledger')) {
                json_response(['success' => false, 'error' => 'Supplier Ledger module is not enabled.'], 403);
            }
            [$headers, $rows] = parse_csv_upload('file');
            $required = ['invoice_date', 'supplier', 'invoice_no'];
            foreach ($required as $col) {
                if (!in_array($col, $headers)) {
                    json_response(['success' => false, 'error' => "CSV must have column: $col"], 422);
                }
            }

            // ── Prepared statements ──────────────────────────────────────────
            $getCompany = db()->prepare("SELECT id FROM companies WHERE name=? LIMIT 1");
            $insCompany = db()->prepare("INSERT INTO companies (name) VALUES (?)");
            $chkInv     = db()->prepare("SELECT id FROM supplier_invoices WHERE invoice_no=? LIMIT 1");
            $insInv     = db()->prepare("
                INSERT INTO supplier_invoices
                    (supplier_id, invoice_no, invoice_date, due_date, ref_no,
                     subtotal, discount, tax_pct, tax_amount, total, status, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, 0, 0, 0, 0, 0, 'draft', NOW(), NOW())
            ");
            $insItem = db()->prepare("
                INSERT INTO supplier_invoice_items (invoice_id, description, qty, unit, unit_price, line_total, sort_order)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $updTotal = db()->prepare("
                UPDATE supplier_invoices
                SET subtotal=?, total=?, balance_due=?, updated_at=NOW()
                WHERE id=?
            ");
            $chkPmt = db()->prepare("
                SELECT COUNT(*) FROM supplier_payments
                WHERE invoice_id=? AND payment_date=? AND amount=?
            ");
            $insPmt = db()->prepare("
                INSERT INTO supplier_payments (invoice_id, supplier_id, payment_date, amount, method, voucher_no, reference, note)
                VALUES (?, ?, ?, ?, ?, '', '', '')
            ");
            $updVoucher = db()->prepare("UPDATE supplier_payments SET voucher_no=? WHERE id=?");

            // ── Group CSV rows by invoice_no ─────────────────────────────────
            $groups = [];
            foreach ($rows as $row) {
                $inv_no = trim($row['invoice_no'] ?? '');
                if ($inv_no === '') continue;
                $groups[$inv_no][] = $row;
            }

            $imported          = 0;
            $updated           = 0;
            $skipped           = 0;
            $suppliers_created = 0;
            $payments_imported = 0;
            $errors            = [];

            foreach ($groups as $inv_no => $group_rows) {
                $first = $group_rows[0];

                // ── 1. Validate invoice date ─────────────────────────────────
                $inv_date = parse_date_flexible($first['invoice_date'] ?? '');
                if ($inv_date === null) {
                    $errors[] = "Skipped $inv_no: invalid or missing invoice_date";
                    $skipped++;
                    continue;
                }

                // ── 2. Resolve / create supplier ─────────────────────────────
                $supplier_name = trim($first['supplier'] ?? '');
                if ($supplier_name === '') {
                    $errors[] = "Skipped $inv_no: missing supplier name";
                    $skipped++;
                    continue;
                }
                $getCompany->execute([$supplier_name]);
                $sup_id = $getCompany->fetchColumn();
                if (!$sup_id) {
                    $insCompany->execute([$supplier_name]);
                    $sup_id = (int)db()->lastInsertId();
                    $suppliers_created++;
                    $errors[] = "Supplier auto-created: $supplier_name";
                }

                // ── 3. Check for existing invoice ────────────────────────────
                $chkInv->execute([$inv_no]);
                $inv_id     = $chkInv->fetchColumn();
                $inv_is_new = ($inv_id === false);

                if ($inv_is_new) {
                    try {
                        $pdo = db();
                        $pdo->beginTransaction();

                        $due_date = parse_date_flexible($first['due_date'] ?? '') ?? null;
                        $ref_no   = trim($first['ref_no'] ?? '');

                        $insInv->execute([$sup_id, $inv_no, $inv_date, $due_date, $ref_no]);
                        $inv_id = (int)$pdo->lastInsertId();

                        // Build invoice total from items or invoice_total column
                        $sort      = 0;
                        $subtot    = 0.0;
                        $has_items = false;
                        foreach ($group_rows as $r) {
                            $desc = trim($r['item_description'] ?? '');
                            if ($desc === '') continue;
                            $has_items = true;
                            $qty   = ($r['item_qty']        ?? '') !== '' ? (float)$r['item_qty']        : 1.0;
                            $price = ($r['item_unit_price'] ?? '') !== '' ? (float)$r['item_unit_price']  : 0.0;
                            $line  = round($qty * $price, 2);
                            $insItem->execute([$inv_id, $desc, $qty, '', $price, $line, $sort++]);
                            $subtot += $line;
                        }

                        if (!$has_items) {
                            $inv_total_raw = $first['invoice_total'] ?? '';
                            $subtot = $inv_total_raw !== '' ? max(0.0, (float)$inv_total_raw) : 0.0;
                            if ($subtot > 0) {
                                $insItem->execute([$inv_id, 'Invoice total (imported)', 1, '', $subtot, $subtot, 0]);
                            }
                        }

                        $total = round($subtot, 2);
                        $updTotal->execute([$total, $total, $total, $inv_id]);

                        // Insert payments
                        foreach ($group_rows as $r) {
                            $pmt_date = parse_date_flexible($r['payment_date'] ?? '');
                            $pmt_amt  = ($r['payment_amount'] ?? '') !== '' ? (float)$r['payment_amount'] : 0.0;
                            if ($pmt_date === null || $pmt_amt <= 0) continue;

                            $chkPmt->execute([$inv_id, $pmt_date, $pmt_amt]);
                            if ($chkPmt->fetchColumn() > 0) continue;

                            $method = in_array($r['payment_method'] ?? '', ['cash','bank_transfer','cheque','other'])
                                      ? $r['payment_method'] : 'cash';
                            $insPmt->execute([$inv_id, $sup_id, $pmt_date, $pmt_amt, $method]);
                            $pmt_id = (int)$pdo->lastInsertId();

                            $voucher = trim($r['voucher_no'] ?? '');
                            if ($voucher === '') $voucher = 'VN-' . str_pad($pmt_id, 5, '0', STR_PAD_LEFT);
                            $updVoucher->execute([$voucher, $pmt_id]);

                            $payments_imported++;
                        }

                        recalc_supplier_invoice_status($inv_id);
                        $pdo->commit();
                        $imported++;

                    } catch (\Throwable $e) {
                        $pdo->rollBack();
                        $errors[] = "DB error on $inv_no: " . $e->getMessage();
                        $skipped++;
                        continue;
                    }
                } else {
                    // Existing invoice: append new payments only
                    $new_pmts = 0;
                    foreach ($group_rows as $r) {
                        $pmt_date = parse_date_flexible($r['payment_date'] ?? '');
                        $pmt_amt  = ($r['payment_amount'] ?? '') !== '' ? (float)$r['payment_amount'] : 0.0;
                        if ($pmt_date === null || $pmt_amt <= 0) continue;

                        $chkPmt->execute([$inv_id, $pmt_date, $pmt_amt]);
                        if ($chkPmt->fetchColumn() > 0) continue;

                        $method = in_array($r['payment_method'] ?? '', ['cash','bank_transfer','cheque','other'])
                                  ? $r['payment_method'] : 'cash';
                        $insPmt->execute([$inv_id, $sup_id, $pmt_date, $pmt_amt, $method]);
                        $pmt_id = (int)db()->lastInsertId();

                        $voucher = trim($r['voucher_no'] ?? '');
                        if ($voucher === '') $voucher = 'VN-' . str_pad($pmt_id, 5, '0', STR_PAD_LEFT);
                        $updVoucher->execute([$voucher, $pmt_id]);

                        $payments_imported++;
                        $new_pmts++;
                    }

                    recalc_supplier_invoice_status((int)$inv_id);
                    if ($new_pmts > 0) $updated++;
                }
            }

            log_activity('import', 'import_supplier_ledger',
                "Supplier ledger imported: $imported new invoices, $updated updated, $payments_imported payments, $suppliers_created suppliers created");

            json_response([
                'success'            => true,
                'imported'           => $imported,
                'updated'            => $updated,
                'skipped'            => $skipped,
                'suppliers_created'  => $suppliers_created,
                'payments_imported'  => $payments_imported,
                'errors'             => $errors,
            ]);
            break;
        }

        /* ══════════════════════════════════════════════════════
           DROPDOWN VALUES — export / import
        ══════════════════════════════════════════════════════ */
        case 'export_dropdowns':
            $rows = db()->query("SELECT id, type, value FROM dropdown_values ORDER BY type, value")->fetchAll();
            log_activity('export', 'export_dropdowns', 'Dropdown values exported');
            send_csv('dropdown_values_' . date('Ymd') . '.csv', $rows);
            break;

        case 'import_dropdowns':
            require_perm('create');
            [$headers, $rows] = parse_csv_upload('file');
            if (!in_array('type', $headers) || !in_array('value', $headers)) {
                json_response(['success' => false, 'error' => 'CSV must have columns: type, value'], 422);
            }
            // EXPORT-4 fix: 'material' was missing — rows of that type were silently skipped on re-import
            $valid_types = ['product', 'mfg', 'qty_uom', 'sources', 'material', 'supplier_product'];
            $check = db()->prepare("SELECT COUNT(*) FROM dropdown_values WHERE type=? AND value=?");
            $ins   = db()->prepare("INSERT INTO dropdown_values (type, value) VALUES (?,?)");
            $imported = 0; $skipped = 0;
            foreach ($rows as $row) {
                $type  = trim($row['type']  ?? '');
                $value = trim($row['value'] ?? '');
                if (!in_array($type, $valid_types) || !$value) { $skipped++; continue; }
                $check->execute([$type, $value]);
                if ($check->fetchColumn() > 0) { $skipped++; continue; }
                $ins->execute([$type, $value]);
                $imported++;
            }
            log_activity('import', 'import_dropdowns', "Dropdown values imported: $imported, skipped: $skipped");
            json_response(['success' => true, 'imported' => $imported, 'skipped' => $skipped]);
            break;

        /* ══════════════════════════════════════════════════════
           GROUP PRODUCTS — export / import
        ══════════════════════════════════════════════════════ */
        case 'export_groups':
            $rows = db()->query("
                SELECT g.id, g.name,
                       p1.value AS product1, p2.value AS product2
                FROM group_products g
                JOIN dropdown_values p1 ON p1.id = g.product1_id
                JOIN dropdown_values p2 ON p2.id = g.product2_id
                ORDER BY g.name
            ")->fetchAll();
            log_activity('export', 'export_groups', 'Group products exported');
            send_csv('group_products_' . date('Ymd') . '.csv', $rows);
            break;

        case 'import_groups':
            require_perm('create');
            [$headers, $rows] = parse_csv_upload('file');
            if (!in_array('name', $headers) || !in_array('product1', $headers) || !in_array('product2', $headers)) {
                json_response(['success' => false, 'error' => 'CSV must have columns: name, product1, product2'], 422);
            }
            $getProd  = db()->prepare("SELECT id FROM dropdown_values WHERE type='product' AND value=? LIMIT 1");
            $chkGroup = db()->prepare("SELECT COUNT(*) FROM group_products WHERE name=?");
            $insGroup = db()->prepare("INSERT INTO group_products (name, product1_id, product2_id) VALUES (?,?,?)");
            $imported = 0; $skipped = 0;
            foreach ($rows as $row) {
                $name = trim($row['name'] ?? '');
                if (!$name) { $skipped++; continue; }
                $chkGroup->execute([$name]);
                if ($chkGroup->fetchColumn() > 0) { $skipped++; continue; }
                $getProd->execute([trim($row['product1'] ?? '')]);
                $p1 = $getProd->fetchColumn();
                $getProd->execute([trim($row['product2'] ?? '')]);
                $p2 = $getProd->fetchColumn();
                if (!$p1 || !$p2) { $skipped++; continue; }
                $insGroup->execute([$name, $p1, $p2]);
                $imported++;
            }
            log_activity('import', 'import_groups', "Group products imported: $imported, skipped: $skipped");
            json_response(['success' => true, 'imported' => $imported, 'skipped' => $skipped]);
            break;

        /* ══════════════════════════════════════════════════════
           COMPANIES — export / import
        ══════════════════════════════════════════════════════ */
        case 'export_companies':
            $rows = db()->query("SELECT id, name, mobile, address, remarks FROM companies ORDER BY name")->fetchAll();
            log_activity('export', 'export_companies', 'Companies exported');
            send_csv('companies_' . date('Ymd') . '.csv', $rows);
            break;

        case 'import_companies':
            require_perm('create');
            [$headers, $rows] = parse_csv_upload('file');
            if (!in_array('name', $headers)) {
                json_response(['success' => false, 'error' => 'CSV must have column: name'], 422);
            }
            $chk = db()->prepare("SELECT COUNT(*) FROM companies WHERE name=?");
            $ins = db()->prepare("INSERT INTO companies (name, mobile, address, remarks) VALUES (?,?,?,?)");
            $imported = 0; $skipped = 0;
            foreach ($rows as $row) {
                $name = trim($row['name'] ?? '');
                if (!$name) { $skipped++; continue; }
                $chk->execute([$name]);
                if ($chk->fetchColumn() > 0) { $skipped++; continue; }
                $ins->execute([$name, $row['mobile'] ?? '', $row['address'] ?? '', $row['remarks'] ?? '']);
                $imported++;
            }
            log_activity('import', 'import_companies', "Companies imported: $imported, skipped: $skipped");
            json_response(['success' => true, 'imported' => $imported, 'skipped' => $skipped]);
            break;

        /* ══════════════════════════════════════════════════════
           APP SETTINGS BACKUP — export / import (admin only)
        ══════════════════════════════════════════════════════ */
        case 'export_settings':
            if (!is_admin()) json_response(['success' => false, 'error' => 'Admin only'], 403);
            $rows = db()->query("SELECT key_name AS `key`, key_value AS value FROM app_settings ORDER BY key_name")->fetchAll();
            log_activity('export', 'export_settings', 'App settings exported');
            send_csv('app_settings_' . date('Ymd') . '.csv', $rows);
            break;

        case 'import_settings':
            if (!is_admin()) json_response(['success' => false, 'error' => 'Admin only'], 403);
            [$headers, $rows] = parse_csv_upload('file');
            if (!in_array('key', $headers) || !in_array('value', $headers)) {
                json_response(['success' => false, 'error' => 'CSV must have columns: key, value'], 422);
            }
            $ups = db()->prepare("INSERT INTO app_settings (key_name, key_value) VALUES (?,?) ON DUPLICATE KEY UPDATE key_value=VALUES(key_value)");
            $imported = 0;
            foreach ($rows as $row) {
                $k = preg_replace('/[^a-z_]/', '', trim($row['key'] ?? ''));
                $v = trim($row['value'] ?? '');
                if (!$k) continue;
                $ups->execute([$k, $v]);
                $imported++;
            }
            log_activity('import', 'import_settings', "App settings imported/updated: $imported");
            json_response(['success' => true, 'imported' => $imported]);
            break;

        /* ══════════════════════════════════════════════════════
           FULL BACKUP — JSON bundle of all exportable data
        ══════════════════════════════════════════════════════ */
        case 'export_full_backup':
            if (!is_admin()) json_response(['success' => false, 'error' => 'Admin only'], 403);
            $backup = [
                'exported_at'     => date('c'),
                'dropdown_values' => db()->query("SELECT id, type, value FROM dropdown_values ORDER BY type, value")->fetchAll(),
                'group_products'  => db()->query("
                    SELECT g.id, g.name, p1.value AS product1, p2.value AS product2
                    FROM group_products g
                    JOIN dropdown_values p1 ON p1.id = g.product1_id
                    JOIN dropdown_values p2 ON p2.id = g.product2_id
                ")->fetchAll(),
                'companies'       => db()->query("SELECT id, name, mobile, address, remarks FROM companies")->fetchAll(),
                'resin_records'   => db()->query("
                    SELECT r.*, COALESCE(d.value,'') AS source
                    FROM resin_records r
                    LEFT JOIN dropdown_values d ON d.id = r.source_id
                    ORDER BY r.date DESC
                ")->fetchAll(),
                'stock_in'        => db()->query("
                    SELECT si.id, si.date, si.shift, dm.value AS mfg
                    FROM stock_in si JOIN dropdown_values dm ON dm.id = si.mfg_id
                ")->fetchAll(),
                'stock_in_items'  => db()->query("
                    SELECT sii.*, COALESCE(dp.value,'') AS product, COALESCE(dg.name,'') AS product_group, COALESCE(du.value,'') AS qty_uom
                    FROM stock_in_items sii
                    LEFT JOIN dropdown_values dp ON dp.id = sii.product_id
                    LEFT JOIN group_products  dg ON dg.id = sii.group_id
                    LEFT JOIN dropdown_values du ON du.id = sii.qty_uom_id
                ")->fetchAll(),
                'invoices'        => db()->query("
                    SELECT i.*, c.name AS company
                    FROM invoices i JOIN companies c ON c.id = i.company_id
                    ORDER BY i.invoice_date DESC
                ")->fetchAll(),
                'payments'        => db()->query("SELECT * FROM payments ORDER BY payment_date DESC")->fetchAll(),
                // EXPORT-5 fix: stock_out_items were missing from the backup
                'stock_out'       => db()->query("
                    SELECT so.id, so.date, so.invoice, so.note, c.name AS company
                    FROM stock_out so JOIN companies c ON c.id = so.company_id
                    ORDER BY so.date DESC
                ")->fetchAll(),
                'stock_out_items' => db()->query("
                    SELECT soi.*,
                           COALESCE(dp.value,'') AS product,
                           COALESCE(dg.name,'')  AS product_group,
                           COALESCE(du.value,'') AS qty_uom
                    FROM stock_out_items soi
                    LEFT JOIN dropdown_values dp ON dp.id = soi.product_id
                    LEFT JOIN group_products  dg ON dg.id = soi.group_id
                    LEFT JOIN dropdown_values du ON du.id = soi.qty_uom_id
                ")->fetchAll(),
                // EXPORT-5 fix: salary module tables were entirely absent from the backup
                'employees'       => db()->query("SELECT * FROM employees ORDER BY id")->fetchAll(),
                'salary_packages' => db()->query("
                    SELECT sp.*, e.full_name AS employee
                    FROM salary_packages sp JOIN employees e ON e.id = sp.employee_id
                    ORDER BY sp.employee_id, sp.effective_from
                ")->fetchAll(),
                'salary_months'   => db()->query("
                    SELECT sm.*, e.full_name AS employee
                    FROM salary_months sm JOIN employees e ON e.id = sm.employee_id
                    ORDER BY sm.employee_id, sm.sal_year, sm.sal_month
                ")->fetchAll(),
                'salary_advances' => db()->query("
                    SELECT sa.*, e.full_name AS employee
                    FROM salary_advances sa JOIN employees e ON e.id = sa.employee_id
                    ORDER BY sa.given_date DESC
                ")->fetchAll(),
                'app_settings'    => db()->query("SELECT key_name AS `key`, key_value AS value FROM app_settings")->fetchAll(),
            ];
            log_activity('export', 'export_full_backup', 'Full JSON backup exported');
            send_json_file('einv_full_backup_' . date('Ymd_His') . '.json', $backup);
            break;

        default:
            json_response(['success' => false, 'error' => 'Unknown action'], 400);
    }
} catch (\Throwable $e) {
    error_log('ajax_export error: ' . $e->getMessage());
    json_response(['success' => false, 'error' => 'Server error. Please try again.'], 500);
}
