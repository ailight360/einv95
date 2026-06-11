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
if (!is_module_enabled('quotation')) {
    json_response(['success' => false, 'error' => 'Module disabled.'], 403);
}



/* ── helpers ─────────────────────────────────────────────────── */
function next_quote_no(): string {
    $stmt = db()->query("SELECT AUTO_INCREMENT FROM information_schema.TABLES
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quotations'");
    $n = (int)$stmt->fetchColumn();
    if ($n < 1) {
        $fb = db()->query("SELECT COALESCE(MAX(id),0)+1 FROM quotations");
        $n  = (int)$fb->fetchColumn();
    }
    return 'QT-' . str_pad($n, 5, '0', STR_PAD_LEFT);
}

function calc_totals(float $subtotal, float $discount, float $tax_pct): array {
    $after_disc = max(0, $subtotal - $discount);
    $tax_amount = round($after_disc * $tax_pct / 100, 2);
    $total      = round($after_disc + $tax_amount, 2);
    return compact('subtotal', 'discount', 'tax_pct', 'tax_amount', 'total');
}

try {
    switch ($action) {

        /* ── Next quote number ───────────────────────────────── */
        case 'next_no':
            json_response(['success' => true, 'no' => next_quote_no()]);
            break;

        /* ── List ────────────────────────────────────────────── */
        case 'list': {
            $page    = max(1, (int)($_GET['page']    ?? 1));
            $perPage = 20;
            $search  = trim($_GET['search']           ?? '');
            $company = (int)($_GET['company_id']      ?? 0);
            $status  = trim($_GET['status']           ?? '');
            $from    = trim($_GET['from']             ?? '');
            $to      = trim($_GET['to']               ?? '');
            $sortCol = trim($_GET['sort_col']         ?? '');
            $sortDir = strtolower(trim($_GET['sort_dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
            $offset  = ($page - 1) * $perPage;

            $allowed = ['q.id','q.quote_no','q.quote_date','q.total','c.name'];
            if (!in_array($sortCol, $allowed, true)) $sortCol = 'q.id';

            $where = ['1=1']; $params = [];
            if ($search) {
                $where[]  = '(q.quote_no LIKE ? OR c.name LIKE ?)';
                $params[] = "%$search%"; $params[] = "%$search%";
            }
            if ($company) { $where[] = 'q.company_id=?'; $params[] = $company; }
            if ($status)  { $where[] = 'q.status=?';     $params[] = $status;  }
            if ($from)    { $where[] = 'q.quote_date >= ?'; $params[] = $from; }
            if ($to)      { $where[] = 'q.quote_date <= ?'; $params[] = $to; }
            $w = implode(' AND ', $where);

            $cnt = db()->prepare("SELECT COUNT(*) FROM quotations q JOIN companies c ON q.company_id=c.id WHERE $w");
            $cnt->execute($params);
            $total = (int)$cnt->fetchColumn();

            $stmt = db()->prepare("
                SELECT q.id, q.quote_no, q.quote_date, q.valid_until, q.total, q.status,
                       c.name AS company
                FROM quotations q
                JOIN companies c ON q.company_id = c.id
                WHERE $w ORDER BY $sortCol $sortDir LIMIT " . (int)$perPage . " OFFSET " . (int)$offset);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            json_response(['success'=>true,'rows'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$perPage]);
            break;
        }

        /* ── Export CSV ──────────────────────────────────────────── */
        case 'export_csv': {
            if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_response(['success'=>false,'error'=>'Bad method'],405);
            require_perm('quotation','read');

            $search  = trim($_GET['search']    ?? '');
            $company = (int)($_GET['company_id'] ?? 0);
            $status  = trim($_GET['status']    ?? '');
            $from    = trim($_GET['from']      ?? '');
            $to      = trim($_GET['to']        ?? '');
            $sortCol = trim($_GET['sort_col']  ?? '');
            $sortDir = strtolower(trim($_GET['sort_dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
            $idsStr  = trim($_GET['ids']       ?? '');

            $allowed = ['q.id','q.quote_no','q.quote_date','q.total','c.name'];
            if (!in_array($sortCol, $allowed, true)) $sortCol = 'q.id';

            $where = ['1=1']; $params = [];
            if ($search)  { $where[] = '(q.quote_no LIKE ? OR c.name LIKE ?)'; $params[] = "%$search%"; $params[] = "%$search%"; }
            if ($company) { $where[] = 'q.company_id=?'; $params[] = $company; }
            if ($status)  { $where[] = 'q.status=?';     $params[] = $status; }
            if ($from)    { $where[] = 'q.quote_date >= ?'; $params[] = $from; }
            if ($to)      { $where[] = 'q.quote_date <= ?'; $params[] = $to; }
            if ($idsStr) {
                $ids = array_filter(array_map('intval', explode(',', $idsStr)));
                if ($ids) {
                    $ph = implode(',', array_fill(0, count($ids), '?'));
                    $where[] = "q.id IN ($ph)";
                    $params  = array_merge($params, $ids);
                }
            }
            $w = implode(' AND ', $where);

            $stmt = db()->prepare("
                SELECT q.quote_no, q.quote_date, q.valid_until, q.total, q.status, c.name AS company
                FROM quotations q JOIN companies c ON q.company_id=c.id
                WHERE $w ORDER BY $sortCol $sortDir");
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="quotations_' . date('Ymd_His') . '.csv"');
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($out, ['Quote No','Date','Valid Until','Party','Total','Status']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['quote_no'], $r['quote_date'], $r['valid_until'] ?: '',
                    $r['company'], number_format($r['total'],2,'.',''), $r['status'],
                ]);
            }
            fclose($out);
            exit;
        }

        /* ── Save (create / update) ──────────────────────────── */
        case 'save': {
            $id          = (int)($_POST['id']         ?? 0);
            // P7F-4: creating needs 'create'; updating an existing record needs 'edit'
            if ($id) require_perm('edit'); else require_perm('create');
            $company_id  = (int)($_POST['company_id'] ?? 0);
            $quote_no    = trim($_POST['quote_no']    ?? '');
            $quote_date  = trim($_POST['quote_date']  ?? '');
            $valid_until = trim($_POST['valid_until'] ?? '') ?: null;
            $discount    = max(0, (float)($_POST['discount'] ?? 0));
            $tax_pct     = max(0, (float)($_POST['tax_pct']  ?? 0));
            $note        = trim($_POST['note']        ?? '');
            $terms       = trim($_POST['terms']       ?? '');
            $items       = json_decode($_POST['items'] ?? '[]', true) ?: [];

            if (!$company_id) json_response(['success'=>false,'error'=>'Party is required'], 422);
            if (!$quote_date || !\DateTime::createFromFormat('Y-m-d', $quote_date))
                json_response(['success'=>false,'error'=>'Quote date is required (YYYY-MM-DD)'], 422);
            if ($valid_until && !\DateTime::createFromFormat('Y-m-d', $valid_until))
                json_response(['success'=>false,'error'=>'Valid until date must be YYYY-MM-DD'], 422);
            if (empty($items)) json_response(['success'=>false,'error'=>'At least one line item required'], 422);
            // RC-4: Do NOT pre-generate quote_no here — assigned post-insert to avoid race condition.
            // If user supplied one manually, it will be used as-is after a uniqueness check.

            $subtotal = 0;
            $validItems = [];
            foreach ($items as $it) {
                $it['qty']        = max(0, (float)($it['qty']        ?? 0));
                $it['unit_price'] = max(0, (float)($it['unit_price'] ?? 0));
                if ($it['qty'] <= 0 || $it['unit_price'] < 0) continue; // P7F-3: skip zero-qty ghost rows
                $it['line_total'] = round($it['qty'] * $it['unit_price'], 2);
                $subtotal        += $it['line_total'];
                $validItems[]     = $it;
            }
            $items = $validItems;
            if (empty($items)) json_response(['success'=>false,'error'=>'At least one item with qty > 0 is required'], 422);
            $t = calc_totals(round($subtotal, 2), $discount, $tax_pct);

            $pdo = db();
            $pdo->beginTransaction();
            try {
                if ($id) {
                    // RC-2 / DS-1: uniqueness check before updating quote_no
                    if ($quote_no) {
                        $dup = $pdo->prepare('SELECT id FROM quotations WHERE quote_no=? AND id!=?');
                        $dup->execute([$quote_no, $id]);
                        if ($dup->fetch()) {
                            $pdo->rollBack();
                            json_response(['success'=>false,'error'=>'Quote number already exists'],422);
                        }
                    }
                    $pdo->prepare('UPDATE quotations SET company_id=?,quote_no=?,quote_date=?,valid_until=?,
                        subtotal=?,discount=?,tax_pct=?,tax_amount=?,total=?,note=?,terms=?,updated_at=NOW()
                        WHERE id=?')
                        ->execute([$company_id,$quote_no,$quote_date,$valid_until,
                                   $t['subtotal'],$t['discount'],$t['tax_pct'],$t['tax_amount'],$t['total'],
                                   $note,$terms,$id]);
                    $pdo->prepare('DELETE FROM quotation_items WHERE quote_id=?')->execute([$id]);
                } else {
                    // RC-4 fix: insert with PENDING placeholder, assign real number post-insert
                    $pdo->prepare('INSERT INTO quotations
                        (company_id,quote_no,quote_date,valid_until,subtotal,discount,tax_pct,tax_amount,total,note,terms,status)
                        VALUES (?,\'PENDING\',?,?,?,?,?,?,?,?,?,\'draft\')')
                        ->execute([$company_id,$quote_date,$valid_until,
                                   $t['subtotal'],$t['discount'],$t['tax_pct'],$t['tax_amount'],$t['total'],
                                   $note,$terms]);
                    $id = (int)$pdo->lastInsertId();
                    // Assign from actual DB row ID — eliminates AUTO_INCREMENT race
                    if (!$quote_no) $quote_no = 'QT-' . str_pad($id, 5, '0', STR_PAD_LEFT);
                    $pdo->prepare('UPDATE quotations SET quote_no=? WHERE id=?')->execute([$quote_no, $id]);
                }

                $si = $pdo->prepare('INSERT INTO quotation_items
                    (quote_id,description,qty,unit,unit_price,line_total,note,sort_order)
                    VALUES (?,?,?,?,?,?,?,?)');
                foreach ($items as $ord => $it) {
                    $si->execute([$id, $it['description'] ?? '', $it['qty'],
                                  $it['unit'] ?? '', $it['unit_price'], $it['line_total'],
                                  $it['note'] ?? '', $ord]);
                }

                $pdo->commit();
                $verb = ($_POST['id'] ?? 0) ? 'updated' : 'created';
                log_activity('quotation', $verb === 'updated' ? 'update' : 'create',
                    "Quotation #$id ($quote_no) $verb for Company ID $company_id, Total: {$t['total']}", $id);
                json_response(['success'=>true,'id'=>$id]);
            } catch (Exception $ex) { $pdo->rollBack(); throw $ex; }
            break;
        }

        /* ── Set status ──────────────────────────────────────── */
        case 'set_status': {
            require_perm('edit');
            $id     = (int)($_POST['id']    ?? 0);
            $status = trim($_POST['status'] ?? '');
            $valid  = ['draft','sent','accepted','rejected','expired'];
            if (!$id || !in_array($status, $valid))
                json_response(['success'=>false,'error'=>'Invalid'],422);
            db()->prepare('UPDATE quotations SET status=?,updated_at=NOW() WHERE id=?')->execute([$status,$id]);
            log_activity('quotation', 'set_status', "Quotation #$id status set to '$status'", $id);
            json_response(['success'=>true]);
            break;
        }

        /* ── Delete ──────────────────────────────────────────── */
        case 'delete': {
            require_perm('delete');
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'],422);
            db()->prepare('DELETE FROM quotations WHERE id=?')->execute([$id]);
            log_activity('quotation', 'delete', "Quotation #$id deleted", $id);
            json_response(['success'=>true]);
            break;
        }

        /* ── View ────────────────────────────────────────────── */
        case 'view': {
            $id = (int)($_GET['id'] ?? 0);
            if (!$id) json_response(['success'=>false,'error'=>'ID required'],422);

            $q = db()->prepare('
                SELECT qt.*, c.name AS company, c.address AS co_address, c.mobile AS co_mobile
                FROM quotations qt
                JOIN companies c ON qt.company_id=c.id
                WHERE qt.id=?');
            $q->execute([$id]); $q = $q->fetch();
            if (!$q) json_response(['success'=>false,'error'=>'Not found'],404);

            $items = db()->prepare('SELECT * FROM quotation_items WHERE quote_id=? ORDER BY sort_order,id');
            $items->execute([$id]);

            json_response(['success'=>true,'quote'=>$q,'items'=>$items->fetchAll()]);
            break;
        }

        /* ── Duplicate ───────────────────────────────────────── */
        case 'duplicate': {
            require_perm('create'); // P3-3 fix: duplicate creates a new record — viewer must not be able to do this
            $src_id = (int)($_POST['id'] ?? 0);
            if (!$src_id) json_response(['success'=>false,'error'=>'ID required'],422);

            $q = db()->prepare('SELECT * FROM quotations WHERE id=?');
            $q->execute([$src_id]); $q = $q->fetch();
            if (!$q) json_response(['success'=>false,'error'=>'Not found'],404);

            $items = db()->prepare('SELECT * FROM quotation_items WHERE quote_id=? ORDER BY sort_order,id');
            $items->execute([$src_id]); $items = $items->fetchAll();

            // RC-4 fix: insert with PENDING, assign real quote_no post-insert
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $pdo->prepare('INSERT INTO quotations
                    (company_id,quote_no,quote_date,valid_until,subtotal,discount,tax_pct,tax_amount,total,note,terms,status)
                    VALUES (?,\'PENDING\',?,?,?,?,?,?,?,?,?,\'draft\')')
                    ->execute([$q['company_id'],date('Y-m-d'),null,
                               $q['subtotal'],$q['discount'],$q['tax_pct'],$q['tax_amount'],$q['total'],
                               $q['note'],$q['terms']]);
                $new_id = (int)$pdo->lastInsertId();
                // Assign number from actual DB row ID — eliminates AUTO_INCREMENT race
                $new_no = 'QT-' . str_pad($new_id, 5, '0', STR_PAD_LEFT);
                $pdo->prepare('UPDATE quotations SET quote_no=? WHERE id=?')->execute([$new_no, $new_id]);

                $si = $pdo->prepare('INSERT INTO quotation_items (quote_id,description,qty,unit,unit_price,line_total,note,sort_order) VALUES (?,?,?,?,?,?,?,?)');
                foreach ($items as $ord => $it) {
                    $si->execute([$new_id,$it['description'],$it['qty'],$it['unit'],$it['unit_price'],$it['line_total'],$it['note']??'',$ord]);
                }
                $pdo->commit();
                log_activity('quotation', 'duplicate',
                    "Quotation #$src_id duplicated as #$new_id ($new_no)", $new_id);
                json_response(['success'=>true,'id'=>$new_id,'quote_no'=>$new_no]);
            } catch (Exception $ex) { $pdo->rollBack(); throw $ex; }
            break;
        }

        default:
            json_response(['success'=>false,'error'=>'Unknown action'],400);
    }
} catch (\Throwable $e) {
    error_log('ajax_quotation error: ' . $e->getMessage());
    json_response(['success'=>false,'error'=>'Server error. Please try again.'],500);
}
