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
if (!is_module_enabled('work_order')) {
    json_response(['success' => false, 'error' => 'Module disabled.'], 403);
}



/* ── helpers ─────────────────────────────────────────────────── */
function next_wo_no(): string {
    $stmt = db()->query("SELECT AUTO_INCREMENT FROM information_schema.TABLES
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'work_orders'");
    $n = (int)$stmt->fetchColumn();
    if ($n < 1) {
        $fb = db()->query("SELECT COALESCE(MAX(id),0)+1 FROM work_orders");
        $n  = (int)$fb->fetchColumn();
    }
    return 'WO-' . str_pad($n, 5, '0', STR_PAD_LEFT);
}

// sync_wo_delivered() and sync_wo_status() live in includes/wo_helpers.php
// so stock_out/ajax_stock_out.php can share them without duplicating logic.
require_once '../../includes/wo_helpers.php';

try {
    switch ($action) {

        /* ── Next WO number ──────────────────────────────────── */
        case 'next_no':
            json_response(['success' => true, 'no' => next_wo_no()]);
            break;

        /* ── List ────────────────────────────────────────────── */
        case 'list': {
            $page    = max(1, (int)($_GET['page']    ?? 1));
            $perPage = 20;
            $search  = trim($_GET['search']           ?? '');
            $company = (int)($_GET['company_id']      ?? 0);
            $status  = trim($_GET['status']           ?? '');
            $offset  = ($page - 1) * $perPage;

            $where = ['1=1']; $params = [];
            if ($search) {
                $where[]  = '(wo.wo_no LIKE ? OR wo.title LIKE ? OR c.name LIKE ?)';
                $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
            }
            if ($company) { $where[] = 'wo.company_id=?'; $params[] = $company; }
            if ($status)  { $where[] = 'wo.status=?';     $params[] = $status;  }
            $w = implode(' AND ', $where);

            $cnt = db()->prepare("SELECT COUNT(*) FROM work_orders wo JOIN companies c ON wo.company_id=c.id WHERE $w");
            $cnt->execute($params);
            $total = (int)$cnt->fetchColumn();

            $stmt = db()->prepare("
                SELECT wo.id, wo.wo_no, wo.title, wo.order_date, wo.delivery_date,
                       wo.status, wo.priority, c.name AS company,
                       (SELECT COUNT(*) FROM work_order_items WHERE wo_id=wo.id) AS item_count,
                       (SELECT COALESCE(SUM(qty_ordered),0) FROM work_order_items WHERE wo_id=wo.id) AS total_ordered,
                       (SELECT COALESCE(SUM(qty_delivered),0) FROM work_order_items WHERE wo_id=wo.id) AS total_delivered
                FROM work_orders wo
                JOIN companies c ON wo.company_id = c.id
                WHERE $w ORDER BY wo.id DESC LIMIT " . (int)$perPage . " OFFSET " . (int)$offset . "");
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            json_response(['success'=>true,'rows'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$perPage]);
            break;
        }

        /* ── Save (create / update) ──────────────────────────── */
        case 'save': {
            $id            = (int)($_POST['id']            ?? 0);
            // P3-6 fix: creating needs 'create'; updating an existing record needs 'edit'
            if ($id) require_perm('edit'); else require_perm('create');
            $company_id    = (int)($_POST['company_id']    ?? 0);
            $wo_no         = trim($_POST['wo_no']          ?? '');
            $title         = trim($_POST['title']          ?? '');
            $order_date    = trim($_POST['order_date']     ?? '');
            $delivery_date = trim($_POST['delivery_date']  ?? '') ?: null;
            $priority      = trim($_POST['priority']       ?? 'normal');
            $note          = trim($_POST['note']           ?? '');
            $items         = json_decode($_POST['items']   ?? '[]', true) ?: [];

            $valid_priority = ['low','normal','high','urgent'];
            if (!$company_id)  json_response(['success'=>false,'error'=>'Party is required'], 422);
            if (!$title)       json_response(['success'=>false,'error'=>'Title is required'], 422);
            if (!$order_date || !\DateTime::createFromFormat('Y-m-d', $order_date))
                json_response(['success'=>false,'error'=>'Order date is required (YYYY-MM-DD)'], 422);
            if ($delivery_date && !\DateTime::createFromFormat('Y-m-d', $delivery_date))
                json_response(['success'=>false,'error'=>'Delivery date must be YYYY-MM-DD'], 422);
            if (!in_array($priority, $valid_priority)) $priority = 'normal';
            if (!$wo_no)       $wo_no = next_wo_no();

            $pdo = db();
            $pdo->beginTransaction();
            try {
                if ($id) {
                    $pdo->prepare('UPDATE work_orders SET company_id=?,wo_no=?,title=?,order_date=?,
                        delivery_date=?,priority=?,note=?,updated_at=NOW() WHERE id=?')
                        ->execute([$company_id,$wo_no,$title,$order_date,$delivery_date,$priority,$note,$id]);
                    $pdo->prepare('DELETE FROM work_order_items WHERE wo_id=?')->execute([$id]);
                } else {
                    $pdo->prepare('INSERT INTO work_orders (company_id,wo_no,title,order_date,delivery_date,priority,note,status)
                        VALUES (?,?,?,?,?,?,?,\'pending\')')
                        ->execute([$company_id,$wo_no,$title,$order_date,$delivery_date,$priority,$note]);
                    $id = (int)$pdo->lastInsertId();
                }

                $si = $pdo->prepare('INSERT INTO work_order_items (wo_id,description,qty_ordered,qty_delivered,unit,note,sort_order) VALUES (?,?,?,0,?,?,?)');
                $insertedItemCount = 0;
                foreach ($items as $ord => $it) {
                    $qty = max(0, (float)($it['qty_ordered'] ?? 0));
                    if ($qty <= 0) continue; // skip zero-qty ghost rows
                    $si->execute([$id, $it['description'] ?? '', $qty, $it['unit'] ?? '', $it['note'] ?? '', $ord]);
                    $insertedItemCount++;
                }
                if ($insertedItemCount === 0) {
                    $pdo->rollBack();
                    json_response(['success'=>false,'error'=>'At least one line item with quantity > 0 is required'], 422);
                }

                // Sync delivered quantities from linked SOs
                sync_wo_delivered($id, $pdo);
                sync_wo_status($id, $pdo);

                $pdo->commit();
                $verb = ($_POST['id'] ?? 0) ? 'updated' : 'created';
                log_activity('work_order', $verb === 'updated' ? 'update' : 'create',
                    "Work Order #$id ($wo_no) \"$title\" $verb for Company ID $company_id", $id);
                json_response(['success'=>true,'id'=>$id]);
            } catch (Exception $ex) { $pdo->rollBack(); throw $ex; }
            break;
        }

        /* ── Set status (manual override) ────────────────────── */
        case 'set_status': {
            require_perm('edit');
            $id     = (int)($_POST['id']    ?? 0);
            $status = trim($_POST['status'] ?? '');
            $valid  = ['pending','in_progress','ready','delivered','cancelled'];
            if (!$id || !in_array($status, $valid))
                json_response(['success'=>false,'error'=>'Invalid'],422);
            db()->prepare('UPDATE work_orders SET status=?,updated_at=NOW() WHERE id=?')->execute([$status,$id]);
            log_activity('work_order', 'set_status', "Work Order #$id status set to '$status'", $id);
            json_response(['success'=>true]);
            break;
        }

        /* ── Delete ──────────────────────────────────────────── */
        case 'delete': {
    require_perm('delete');
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'],422);
            // Verify the work order exists
            $chk = db()->prepare('SELECT id FROM work_orders WHERE id=?');
            $chk->execute([$id]); if (!$chk->fetch()) json_response(['success'=>false,'error'=>'Work order not found'],404);
            // Clean up related records (in case FK cascade is not set)
            db()->prepare('DELETE FROM work_order_stock_out WHERE wo_id=?')->execute([$id]);
            db()->prepare('DELETE FROM work_order_items WHERE wo_id=?')->execute([$id]);
            db()->prepare('DELETE FROM work_orders WHERE id=?')->execute([$id]);
            log_activity('work_order', 'delete', "Work Order #$id deleted", $id);
            json_response(['success'=>true]);
            break;
        }

        /* ── View (single WO detail) ─────────────────────────── */
        case 'view': {
            $id = (int)($_GET['id'] ?? 0);
            if (!$id) json_response(['success'=>false,'error'=>'ID required'],422);

            $wo = db()->prepare('
                SELECT wo.*, c.name AS company, c.address AS co_address, c.mobile AS co_mobile
                FROM work_orders wo
                JOIN companies c ON wo.company_id=c.id
                WHERE wo.id=?');
            $wo->execute([$id]); $wo = $wo->fetch();
            if (!$wo) json_response(['success'=>false,'error'=>'Not found'],404);

            $items = db()->prepare('SELECT * FROM work_order_items WHERE wo_id=? ORDER BY sort_order,id');
            $items->execute([$id]); $items_data = $items->fetchAll();

            // Linked deliveries
            $linked = db()->prepare('
                SELECT woso.stock_out_id, so.invoice, so.date, c.name AS company,
                       (SELECT COUNT(*) FROM stock_out_items WHERE stock_out_id=so.id) AS item_count
                FROM work_order_stock_out woso
                JOIN stock_out so ON so.id = woso.stock_out_id
                JOIN companies c  ON c.id  = so.company_id
                WHERE woso.wo_id=?
                ORDER BY woso.linked_at DESC');
            $linked->execute([$id]); $deliveries = $linked->fetchAll();

            json_response(['success'=>true,'wo'=>$wo,'items'=>$items_data,'deliveries'=>$deliveries]);
            break;
        }

        /* ── Link stock_out to WO ────────────────────────────── */
        case 'link_so': {
            require_perm('edit'); // P3-1 fix: linking a delivery to a WO is a write operation
            $wo_id       = (int)($_POST['wo_id']       ?? 0);
            $stock_out_id= (int)($_POST['stock_out_id']?? 0);
            if (!$wo_id || !$stock_out_id) json_response(['success'=>false,'error'=>'Both WO and Stock Out ID required'],422);

            // Verify same company
            $wo  = db()->prepare('SELECT company_id FROM work_orders WHERE id=?');
            $wo->execute([$wo_id]); $wo = $wo->fetch();
            $so  = db()->prepare('SELECT company_id FROM stock_out WHERE id=?');
            $so->execute([$stock_out_id]); $so = $so->fetch();
            if (!$wo || !$so) json_response(['success'=>false,'error'=>'Record not found'],404);
            if ((int)$wo['company_id'] !== (int)$so['company_id'])
                json_response(['success'=>false,'error'=>'Work order and delivery must be for the same customer'],422);

            $pdo = db();
            $pdo->beginTransaction();
            try {
                // Insert link (UNIQUE KEY prevents duplicates)
                $pdo->prepare('INSERT IGNORE INTO work_order_stock_out (wo_id,stock_out_id) VALUES (?,?)')
                    ->execute([$wo_id,$stock_out_id]);
                sync_wo_delivered($wo_id, $pdo);
                sync_wo_status($wo_id, $pdo);
                $pdo->commit();
                log_activity('work_order', 'link_so',
                    "Stock Out #$stock_out_id linked to Work Order #$wo_id", $wo_id);
                json_response(['success'=>true]);
            } catch (Exception $ex) { $pdo->rollBack(); throw $ex; }
            break;
        }

        /* ── Unlink stock_out from WO ────────────────────────── */
        case 'unlink_so': {
            require_perm('edit'); // P3-2 fix: unlinking deletes a row — must be edit-level minimum
            $wo_id       = (int)($_POST['wo_id']       ?? 0);
            $stock_out_id= (int)($_POST['stock_out_id']?? 0);
            if (!$wo_id || !$stock_out_id) json_response(['success'=>false,'error'=>'IDs required'],422);

            $pdo = db();
            $pdo->beginTransaction();
            try {
                $pdo->prepare('DELETE FROM work_order_stock_out WHERE wo_id=? AND stock_out_id=?')
                    ->execute([$wo_id,$stock_out_id]);
                sync_wo_delivered($wo_id, $pdo);
                sync_wo_status($wo_id, $pdo);
                $pdo->commit();
                log_activity('work_order', 'unlink_so',
                    "Stock Out #$stock_out_id unlinked from Work Order #$wo_id", $wo_id);
                json_response(['success'=>true]);
            } catch (Exception $ex) { $pdo->rollBack(); throw $ex; }
            break;
        }

        /* ── Search stock_outs for a given company (for link picker) */
        case 'search_so': {
            $company_id = (int)($_GET['company_id'] ?? 0);
            $q          = trim($_GET['q']           ?? '');
            if (!$company_id) json_response(['success'=>false,'error'=>'Company ID required'],422);

            $params = [$company_id];
            $extra  = '';
            if ($q) { $extra = ' AND (so.invoice LIKE ? OR so.id LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }

            $stmt = db()->prepare("
                SELECT so.id, so.invoice, so.date,
                       (SELECT COUNT(*) FROM stock_out_items WHERE stock_out_id=so.id) AS items
                FROM stock_out so
                WHERE so.company_id=? $extra
                ORDER BY so.id DESC LIMIT 30");
            $stmt->execute($params);
            json_response(['success'=>true,'rows'=>$stmt->fetchAll()]);
            break;
        }

        /* ── Update status (quick change from table) ───────────────────── */
        case 'update_status': {
            require_perm('edit');
            $id     = (int)($_POST['id']    ?? 0);
            $status = trim($_POST['status'] ?? '');
            $valid  = ['pending','in_progress','ready','delivered','cancelled'];
            if (!$id || !in_array($status, $valid))
                json_response(['success'=>false,'error'=>'Invalid'],422);
            db()->prepare('UPDATE work_orders SET status=?,updated_at=NOW() WHERE id=?')->execute([$status,$id]);
            log_activity('work_order', 'set_status', "Work Order #$id status set to '$status'", $id);
            json_response(['success'=>true]);
            break;
        }

        /* ── Export CSV ─────────────────────────────────────────────────── */
        case 'export_csv': {
            $search  = trim($_GET['search']  ?? '');
            $status  = trim($_GET['status']  ?? '');
            $date_from = trim($_GET['date_from'] ?? '');
            $date_to   = trim($_GET['date_to']   ?? '');
            $ids     = trim($_GET['ids']     ?? '');
            
            $where = ['1=1']; $params = [];
            if ($ids) {
                $id_list = array_map('intval', explode(',', $ids));
                $placeholders = implode(',', array_fill(0, count($id_list), '?'));
                $where[] = "wo.id IN ($placeholders)";
                $params = $id_list;
            } else {
                if ($search) {
                    $where[] = '(wo.wo_no LIKE ? OR wo.title LIKE ? OR c.name LIKE ?)';
                    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
                }
                if ($status)  { $where[] = 'wo.status=?';     $params[] = $status;  }
                if ($date_from) { $where[] = 'wo.order_date >= ?'; $params[] = $date_from; }
                if ($date_to)   { $where[] = 'wo.order_date <= ?'; $params[] = $date_to; }
            }
            $w = implode(' AND ', $where);
            
            $stmt = db()->prepare("
                SELECT wo.wo_no AS 'GRN No', wo.order_date AS 'Date', c.name AS 'Party',
                       (SELECT COUNT(*) FROM work_order_items WHERE wo_id=wo.id) AS 'Items Count',
                       (SELECT COALESCE(SUM(qty_ordered),0) FROM work_order_items WHERE wo_id=wo.id) AS 'Total Qty',
                       wo.status AS 'Status'
                FROM work_orders wo
                JOIN companies c ON wo.company_id = c.id
                WHERE $w ORDER BY wo.id DESC");
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="work_orders_' . date('Y-m-d') . '.csv"');
            $fp = fopen('php://output', 'w');
            fputcsv($fp, array_keys($rows[0] ?? []));
            foreach ($rows as $row) fputcsv($fp, $row);
            fclose($fp);
            exit;
        }

        default:
            json_response(['success'=>false,'error'=>'Unknown action'],400);
    }
} catch (\Throwable $e) {
    error_log('ajax_work_order error: ' . $e->getMessage());
    json_response(['success'=>false,'error'=>'Server error. Please try again.'],500);
}
