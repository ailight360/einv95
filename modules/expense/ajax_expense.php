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

// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('expense')) {
    json_response(['success' => false, 'error' => 'Module disabled.'], 403);
}



/* ── helpers ──────────────────────────────────────────────── */
function next_expense_no(): string {
    $stmt = db()->query("SELECT AUTO_INCREMENT FROM information_schema.TABLES
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses'");
    $n = (int)$stmt->fetchColumn();
    if ($n < 1) {
        $fb = db()->query("SELECT COALESCE(MAX(id),0)+1 FROM expenses");
        $n  = (int)$fb->fetchColumn();
    }
    return 'EXP-' . str_pad($n, 5, '0', STR_PAD_LEFT);
}

try {
    switch ($action) {

        /* ── Auto expense number ──────────────────────────────── */
        case 'next_no':
            json_response(['success' => true, 'no' => next_expense_no()]);
            break;

        /* ── List expenses ────────────────────────────────────── */
        case 'list': {
            $page       = max(1, (int)($_GET['page']       ?? 1));
            $perPage    = 20;
            $search     = trim($_GET['search']             ?? '');
            $cat_id     = (int)($_GET['category_id']       ?? 0);
            $status     = trim($_GET['status']             ?? '');
            $date_from  = trim($_GET['date_from']          ?? '');
            $date_to    = trim($_GET['date_to']            ?? '');
            $offset     = ($page - 1) * $perPage;

            $where = ['1=1']; $params = [];
            if ($search) {
                $where[]  = '(e.expense_no LIKE ? OR e.note LIKE ?)';
                $params[] = "%$search%"; $params[] = "%$search%";
            }
            if ($cat_id) { $where[] = 'e.category_id=?'; $params[] = $cat_id; }
            if ($status)  { $where[] = 'e.status=?';      $params[] = $status; }
            if ($date_from) { $where[] = 'e.expense_date >= ?'; $params[] = $date_from; }
            if ($date_to)   { $where[] = 'e.expense_date <= ?'; $params[] = $date_to; }
            $w = implode(' AND ', $where);

            $cnt = db()->prepare("SELECT COUNT(*) FROM expenses e WHERE $w");
            $cnt->execute($params);
            $total = (int)$cnt->fetchColumn();

            $stmt = db()->prepare("
                SELECT e.id, e.expense_no, e.expense_date, e.amount, e.tax_pct,
                       e.tax_amount, e.total, e.method, e.reference, e.status,
                       ec.name AS category,
                       COALESCE(c.name, '') AS company
                FROM expenses e
                JOIN expense_categories ec ON e.category_id = ec.id
                LEFT JOIN companies c      ON e.company_id  = c.id
                WHERE $w ORDER BY e.id DESC
                LIMIT " . (int)$perPage . " OFFSET " . (int)$offset);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            json_response(['success' => true, 'rows' => $rows, 'total' => $total,
                           'page' => $page, 'per_page' => $perPage]);
            break;
        }

        /* ── View single expense ──────────────────────────────── */
        case 'view': {
            $id = (int)($_GET['id'] ?? 0);
            if (!$id) json_response(['success' => false, 'error' => 'ID required'], 422);

            $exp = db()->prepare("
                SELECT e.*, ec.name AS category, COALESCE(c.name,'') AS company_name
                FROM expenses e
                JOIN expense_categories ec ON e.category_id = ec.id
                LEFT JOIN companies c      ON e.company_id  = c.id
                WHERE e.id = ?");
            $exp->execute([$id]);
            $exp = $exp->fetch();
            if (!$exp) json_response(['success' => false, 'error' => 'Not found'], 404);

            $items = db()->prepare('SELECT * FROM expense_items WHERE expense_id=? ORDER BY sort_order, id');
            $items->execute([$id]);
            $exp['items'] = $items->fetchAll();

            json_response(['success' => true, 'expense' => $exp]);
            break;
        }

        /* ── Save (insert or update) ──────────────────────────── */
        case 'save': {
            require_perm('create');

            $id          = (int)($_POST['id']          ?? 0);
            $expense_date = trim($_POST['expense_date'] ?? '');
            $category_id  = (int)($_POST['category_id'] ?? 0);
            $company_id   = (int)($_POST['company_id']  ?? 0) ?: null;
            $method       = trim($_POST['method']        ?? 'cash');
            $reference    = trim($_POST['reference']     ?? '');
            $note         = trim($_POST['note']          ?? '');
            $tax_pct      = max(0, (float)($_POST['tax_pct']    ?? 0));
            $status       = trim($_POST['status']        ?? 'draft');

            $valid_methods  = ['cash','bank_transfer','cheque','other'];
            $valid_statuses = ['draft','approved','void'];
            if (!in_array($method, $valid_methods))   $method  = 'cash';
            if (!in_array($status, $valid_statuses))  $status  = 'draft';
            // Only admin can set approved/void
            if ($status !== 'draft' && !is_admin()) $status = 'draft';

            if (!$expense_date || !$category_id)
                json_response(['success' => false, 'error' => 'Date and category are required'], 422);
            if (!\DateTime::createFromFormat('Y-m-d', $expense_date))
                json_response(['success' => false, 'error' => 'Expense date is not a valid date (YYYY-MM-DD)'], 422);

            // Void guard on edit
            if ($id) {
                $cur = db()->prepare('SELECT status FROM expenses WHERE id=?');
                $cur->execute([$id]);
                $cur_status = $cur->fetchColumn();
                if ($cur_status === 'void')
                    json_response(['success' => false, 'error' => 'Voided expenses cannot be edited'], 403);
            }

            // Parse line items
            $raw_items = json_decode($_POST['items'] ?? '[]', true);
            if (!is_array($raw_items)) $raw_items = [];
            $line_items = [];
            foreach ($raw_items as $it) {
                $desc       = trim($it['description'] ?? '');
                $qty        = max(0, (float)($it['qty']        ?? 1));
                $unit       = trim($it['unit']                  ?? '');
                $unit_price = max(0, (float)($it['unit_price']  ?? 0));
                $line_total = round($qty * $unit_price, 2);
                if ($desc === '' && $unit_price == 0) continue;
                $line_items[] = [
                    'description' => $desc,
                    'qty'         => $qty,
                    'unit'        => $unit,
                    'unit_price'  => $unit_price,
                    'line_total'  => $line_total,
                    'sort_order'  => (int)($it['sort_order'] ?? 0),
                ];
            }

            $subtotal   = array_sum(array_column($line_items, 'line_total'));
            if ($subtotal <= 0)
                json_response(['success' => false, 'error' => 'Total must be greater than zero'], 422);

            $tax_amount = round($subtotal * $tax_pct / 100, 2);
            $total      = round($subtotal + $tax_amount, 2);

            $pdo = db();
            $pdo->beginTransaction();
            try {
                if ($id) {
                    // UPDATE
                    $pdo->prepare('UPDATE expenses SET
                        expense_date=?, category_id=?, company_id=?,
                        amount=?, tax_pct=?, tax_amount=?, total=?,
                        method=?, reference=?, note=?, status=?,
                        updated_at=NOW()
                        WHERE id=?')
                    ->execute([
                        $expense_date, $category_id, $company_id,
                        $subtotal, $tax_pct, $tax_amount, $total,
                        $method, $reference, $note, $status, $id
                    ]);
                    $pdo->prepare('DELETE FROM expense_items WHERE expense_id=?')->execute([$id]);

                    // Fetch expense_no for log
                    $exp_no = $pdo->prepare('SELECT expense_no FROM expenses WHERE id=?');
                    $exp_no->execute([$id]);
                    $exp_no = $exp_no->fetchColumn();
                } else {
                    // INSERT
                    $exp_no = next_expense_no();
                    $pdo->prepare('INSERT INTO expenses
                        (expense_no, expense_date, category_id, company_id,
                         amount, tax_pct, tax_amount, total, method, reference,
                         note, status, created_by)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([
                        $exp_no, $expense_date, $category_id, $company_id,
                        $subtotal, $tax_pct, $tax_amount, $total, $method, $reference,
                        $note, $status, $_SESSION['user_id']
                    ]);
                    $id = (int)$pdo->lastInsertId();
                }

                // Insert line items
                $ins = $pdo->prepare('INSERT INTO expense_items
                    (expense_id, description, qty, unit, unit_price, line_total, sort_order)
                    VALUES (?,?,?,?,?,?,?)');
                foreach ($line_items as $k => $it) {
                    $ins->execute([
                        $id, $it['description'], $it['qty'], $it['unit'],
                        $it['unit_price'], $it['line_total'], $k
                    ]);
                }

                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }

            $cat_name = $pdo->prepare('SELECT name FROM expense_categories WHERE id=?');
            $cat_name->execute([$category_id]);
            $cat_name = $cat_name->fetchColumn() ?: '';

            log_activity('expense', $id ? 'update' : 'create',
                "Expense {$exp_no} — {$cat_name}", $id);

            json_response(['success' => true, 'id' => $id, 'expense_no' => $exp_no]);
            break;
        }

        /* ── Void expense ─────────────────────────────────────── */
        case 'void': {
            if (!is_admin()) require_perm('admin');
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) json_response(['success' => false, 'error' => 'ID required'], 422);

            $row = db()->prepare('SELECT expense_no, status FROM expenses WHERE id=?');
            $row->execute([$id]);
            $row = $row->fetch();
            if (!$row) json_response(['success' => false, 'error' => 'Not found'], 404);
            if ($row['status'] === 'void')
                json_response(['success' => false, 'error' => 'Already voided'], 409);

            db()->prepare('UPDATE expenses SET status=? WHERE id=?')->execute(['void', $id]);
            log_activity('expense', 'void', "Expense {$row['expense_no']} voided", $id);
            json_response(['success' => true]);
            break;
        }

        /* ── Delete expense (draft only, admin only) ──────────── */
        case 'delete': {
            if (!is_admin()) require_perm('admin');
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) json_response(['success' => false, 'error' => 'ID required'], 422);

            $row = db()->prepare('SELECT expense_no, status FROM expenses WHERE id=?');
            $row->execute([$id]);
            $row = $row->fetch();
            if (!$row) json_response(['success' => false, 'error' => 'Not found'], 404);
            if ($row['status'] !== 'draft')
                json_response(['success' => false,
                    'error' => 'Only draft expenses can be deleted'], 403);

            db()->prepare('DELETE FROM expenses WHERE id=?')->execute([$id]);
            log_activity('expense', 'delete', "Expense {$row['expense_no']} deleted", $id);
            json_response(['success' => true]);
            break;
        }

        /* ── Save new expense category (inline from modal) ───── */
        case 'save_category': {
            require_perm('create');
            $name = trim($_POST['name'] ?? '');
            if ($name === '')
                json_response(['success' => false, 'error' => 'Category name is required'], 422);
            if (strlen($name) > 120)
                json_response(['success' => false, 'error' => 'Category name too long (max 120 chars)'], 422);

            // Check duplicate
            $dup = db()->prepare('SELECT id FROM expense_categories WHERE name = ?');
            $dup->execute([$name]);
            if ($dup->fetch())
                json_response(['success' => false, 'error' => 'Category already exists'], 409);

            $ins = db()->prepare('INSERT INTO expense_categories (name, sort_order) VALUES (?, 0)');
            $ins->execute([$name]);
            $newId = (int)db()->lastInsertId();

            log_activity('expense', 'create_category', "Expense category '{$name}' created", $newId);
            json_response(['success' => true, 'id' => $newId, 'name' => $name]);
            break;
        }

        /* ── Summary by category for date range ──────────────── */
        case 'summary': {
            $date_from = trim($_GET['date_from'] ?? date('Y-m-01'));
            $date_to   = trim($_GET['date_to']   ?? date('Y-m-d'));

            $rows = db()->prepare("
                SELECT ec.name AS category,
                       COALESCE(SUM(e.total),0) AS total,
                       COUNT(e.id) AS count
                FROM expense_categories ec
                LEFT JOIN expenses e ON ec.id = e.category_id
                    AND e.status != 'void'
                    AND e.expense_date BETWEEN ? AND ?
                GROUP BY ec.id, ec.name
                ORDER BY ec.sort_order, ec.name");
            $rows->execute([$date_from, $date_to]);
            $by_cat = $rows->fetchAll();

            $grand = db()->prepare("SELECT COALESCE(SUM(total),0) FROM expenses
                WHERE status != 'void' AND expense_date BETWEEN ? AND ?");
            $grand->execute([$date_from, $date_to]);
            $grand = (float)$grand->fetchColumn();

            json_response([
                'success'     => true,
                'period'      => ['from' => $date_from, 'to' => $date_to],
                'by_category' => $by_cat,
                'grand_total' => $grand,
            ]);
            break;
        }

        /* ── Bulk delete expenses (admin only) ───────────────── */
        case 'bulk_delete': {
            if (!is_admin()) require_perm('admin');
            $ids = json_decode($_POST['ids'] ?? '[]', true);
            if (empty($ids)) json_response(['success' => false, 'error' => 'No IDs provided'], 422);

            $pdo = db();
            $pdo->beginTransaction();
            try {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                // Only delete draft expenses
                $stmt = $pdo->prepare("SELECT expense_no, status FROM expenses WHERE id IN ($placeholders) AND status = 'draft'");
                $stmt->execute($ids);
                $deletable = $stmt->fetchAll(PDO::FETCH_COLUMN);

                if (empty($deletable)) {
                    $pdo->rollBack();
                    json_response(['success' => false, 'error' => 'No deletable (draft) expenses found'], 403);
                }

                $delStmt = $pdo->prepare("DELETE FROM expenses WHERE id IN ($placeholders) AND status = 'draft'");
                $delStmt->execute($ids);
                $deleted = $delStmt->rowCount();

                foreach ($ids as $id) {
                    log_activity('expense', 'bulk_delete', "Expense #$id deleted via bulk action", $id);
                }

                $pdo->commit();
                json_response(['success' => true, 'deleted' => $deleted]);
            } catch (Exception $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            break;
        }

        /* ── Export CSV ───────────────────────────────────────── */
        case 'export_csv': {
            require_perm('view');
            $search     = trim($_GET['search'] ?? '');
            $cat_id     = (int)($_GET['category_id'] ?? 0);
            $status     = trim($_GET['status'] ?? '');
            $date_from  = trim($_GET['date_from'] ?? '');
            $date_to    = trim($_GET['date_to'] ?? '');

            $where = ['1=1']; $params = [];
            if ($search) {
                $where[]  = '(e.expense_no LIKE ? OR e.note LIKE ?)';
                $params[] = "%$search%"; $params[] = "%$search%";
            }
            if ($cat_id) { $where[] = 'e.category_id=?'; $params[] = $cat_id; }
            if ($status)  { $where[] = 'e.status=?';      $params[] = $status; }
            if ($date_from) { $where[] = 'e.expense_date >= ?'; $params[] = $date_from; }
            if ($date_to)   { $where[] = 'e.expense_date <= ?'; $params[] = $date_to; }
            $w = implode(' AND ', $where);

            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="expenses_' . date('Y-m-d') . '.csv"');
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Expense No', 'Date', 'Category', 'Description', 'Amount', 'Payment Mode', 'Ref No', 'Status']);

            $stmt = db()->prepare("
                SELECT e.expense_no, e.expense_date, ec.name AS category, e.note,
                       e.amount, e.method, e.reference, e.status
                FROM expenses e
                JOIN expense_categories ec ON e.category_id = ec.id
                WHERE $w ORDER BY e.id DESC");
            $stmt->execute($params);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                fputcsv($out, [
                    $row['expense_no'],
                    $row['expense_date'],
                    $row['category'],
                    $row['note'] ?? '',
                    $row['amount'],
                    $row['method'],
                    $row['reference'] ?? '',
                    $row['status']
                ]);
            }
            fclose($out);
            exit;
        }

        default:
            json_response(['success' => false, 'error' => 'Unknown action'], 400);
    }
} catch (Throwable $e) {
    error_log('ajax_expense error: ' . $e->getMessage());
    json_response(['success' => false, 'error' => 'Server error: ' . $e->getMessage()], 500);
}
