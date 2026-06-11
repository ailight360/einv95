<?php
ob_start();
require_once '../../includes/config.php';
ob_clean();
header('Content-Type: application/json');

// BUG-05: Return JSON 401 instead of HTML redirect for unauthenticated AJAX calls
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthenticated']);
    exit;
}
if (isset($_SESSION['is_active']) && !$_SESSION['is_active']) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Account deactivated']);
    exit;
}

// CLEAN-01: Use shared verify_csrf() from auth.php instead of inline copy
// CLEAN-02: Use shared can()/require_perm() from auth.php instead of _rbac_can/_rbac_deny
require_once '../../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('coa')) {
    json_response(['success' => false, 'error' => 'Module disabled.'], 403);
}



try {
    switch ($action) {

        /* ─── LIST ─── */
        case 'list':
            $page    = max(1, (int)($_GET['page'] ?? 1));
            $perPage = 20;
            $offset  = ($page - 1) * $perPage;
            $search  = trim($_GET['search'] ?? '');
            $status  = $_GET['status'] ?? '';

            $where  = ['1=1'];
            $params = [];

            if ($search !== '') {
                $where[]  = '(product_name LIKE ? OR challan_no LIKE ?)';
                $params[] = "%$search%";
                $params[] = "%$search%";
            }
            if ($status !== '') {
                $where[]  = 'status = ?';
                $params[] = $status;
            }

            $sql = 'SELECT * FROM coa_records WHERE ' . implode(' AND ', $where)
                 . ' ORDER BY challan_date DESC, id DESC LIMIT ? OFFSET ?';
            $params[] = $perPage;
            $params[] = $offset;

            $stmt = db()->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            $countParams = array_slice($params, 0, -2);
            $countStmt   = db()->prepare('SELECT COUNT(*) FROM coa_records WHERE ' . implode(' AND ', $where));
            $countStmt->execute($countParams);
            $total = (int)$countStmt->fetchColumn();

            echo json_encode(['success' => true, 'rows' => $rows, 'total' => $total,
                              'per_page' => $perPage, 'page' => $page]);
            break;

        /* ─── VIEW ─── */
        case 'view':
            $id  = (int)($_GET['id'] ?? 0);
            $coa = db()->prepare('SELECT * FROM coa_records WHERE id=?');
            $coa->execute([$id]);
            $coa = $coa->fetch();
            if (!$coa) { echo json_encode(['success' => false, 'error' => 'Not found']); break; }

            $params = db()->prepare('SELECT * FROM coa_parameters WHERE coa_id=? ORDER BY sl_no, id');
            $params->execute([$id]);
            $parameters = $params->fetchAll();

            echo json_encode(['success' => true, 'coa' => $coa, 'parameters' => $parameters]);
            break;

        /* ─── SAVE ─── */
        case 'save':
            require_perm('create'); // editor/admin only for create; edit checked separately

            $id           = (int)($_POST['id'] ?? 0);
            $product_name = trim($_POST['product_name'] ?? '');
            $challan_no   = trim($_POST['challan_no']   ?? '');
            $challan_date = trim($_POST['challan_date'] ?? '');
            $delivery_qty = (int)($_POST['delivery_qty'] ?? 0);
            $note         = trim($_POST['note']         ?? '');
            $status       = in_array($_POST['status'] ?? '', ['draft','issued','approved'])
                            ? $_POST['status'] : 'draft';
            $parameters   = json_decode($_POST['parameters'] ?? '[]', true);

            if (!$product_name || !$challan_no || !$challan_date) {
                echo json_encode(['success' => false,
                    'error' => 'Product name, challan no and date are required']);
                break;
            }
            // P7H-1: date format validation
            if (!\DateTime::createFromFormat('Y-m-d', $challan_date)) {
                echo json_encode(['success' => false,
                    'error' => 'Invalid date format (expected YYYY-MM-DD)']);
                break;
            }

            $db = db();
            $db->beginTransaction();

            if ($id) {
                require_perm('edit');
                $stmt = $db->prepare('UPDATE coa_records SET product_name=?, challan_no=?,
                    challan_date=?, delivery_qty=?, note=?, status=? WHERE id=?');
                $stmt->execute([$product_name, $challan_no, $challan_date,
                                $delivery_qty, $note, $status, $id]);
                $logAction = 'update';
                $logDetail = "COA #$id (Challan: $challan_no) updated";
            } else {
                $stmt = $db->prepare('INSERT INTO coa_records
                    (product_name, challan_no, challan_date, delivery_qty, note, status)
                    VALUES (?,?,?,?,?,?)');
                $stmt->execute([$product_name, $challan_no, $challan_date,
                                $delivery_qty, $note, $status]);
                $id        = (int)$db->lastInsertId();
                $logAction = 'create';
                $logDetail = "COA #$id (Challan: $challan_no) created";
            }

            // Replace parameters
            $db->prepare('DELETE FROM coa_parameters WHERE coa_id=?')->execute([$id]);
            $ins = $db->prepare('INSERT INTO coa_parameters
                (coa_id, sl_no, parameter, standard, result, method, is_complied)
                VALUES (?,?,?,?,?,?,?)');
            foreach ($parameters as $k => $p) {
                $ins->execute([
                    $id, $k + 1,
                    trim($p['parameter'] ?? ''),
                    trim($p['standard']  ?? ''),
                    trim($p['result']    ?? ''),
                    trim($p['method']    ?? 'Physical'),
                    (int)($p['is_complied'] ?? 1),
                ]);
            }

            $db->commit();
            log_activity('coa', $logAction, $logDetail, $id);
            echo json_encode(['success' => true, 'id' => $id]);
            break;

        /* ─── DUPLICATE ─── */
        case 'duplicate':
            require_perm('create');

            $id  = (int)($_POST['id'] ?? 0);
            $coa = db()->prepare('SELECT * FROM coa_records WHERE id=?');
            $coa->execute([$id]);
            $coa = $coa->fetch();
            if (!$coa) { echo json_encode(['success' => false, 'error' => 'Not found']); break; }

            $params = db()->prepare('SELECT * FROM coa_parameters WHERE coa_id=? ORDER BY sl_no');
            $params->execute([$id]);
            $parameters = $params->fetchAll();

            $newChallan = $coa['challan_no'] . '-COPY';

            $db = db();
            $db->beginTransaction();
            $stmt = $db->prepare('INSERT INTO coa_records
                (product_name, challan_no, challan_date, delivery_qty, note, status)
                VALUES (?,?,?,?,?,?)');
            $stmt->execute([$coa['product_name'], $newChallan, date('Y-m-d'),
                            $coa['delivery_qty'], $coa['note'], 'draft']);
            $newId = (int)$db->lastInsertId();

            $ins = $db->prepare('INSERT INTO coa_parameters
                (coa_id, sl_no, parameter, standard, result, method, is_complied)
                VALUES (?,?,?,?,?,?,?)');
            foreach ($parameters as $p) {
                $ins->execute([$newId, $p['sl_no'], $p['parameter'],
                               $p['standard'], $p['result'], $p['method'], $p['is_complied']]);
            }
            $db->commit();
            log_activity('coa', 'create', "COA #$newId duplicated from #$id (Challan: $newChallan)", $newId);
            echo json_encode(['success' => true, 'id' => $newId, 'challan_no' => $newChallan]);
            break;

        /* ─── SET STATUS ─── */
        case 'set_status':
            require_perm('edit');

            $id     = (int)($_POST['id'] ?? 0);
            $status = $_POST['status'] ?? '';
            if (!in_array($status, ['draft','issued','approved'])) {
                echo json_encode(['success' => false, 'error' => 'Invalid status']); break;
            }
            db()->prepare('UPDATE coa_records SET status=? WHERE id=?')->execute([$status, $id]);
            log_activity('coa', 'update', "COA #$id status set to '$status'", $id);
            echo json_encode(['success' => true]);
            break;

        /* ─── DELETE ─── */
        case 'delete':
            require_perm('delete');

            $id = (int)($_POST['id'] ?? 0);
            // Fetch challan for log before deleting
            $row = db()->prepare('SELECT challan_no FROM coa_records WHERE id=?');
            $row->execute([$id]);
            $challan = $row->fetchColumn() ?: "unknown";
            db()->prepare('DELETE FROM coa_records WHERE id=?')->execute([$id]);
            log_activity('coa', 'delete', "COA #$id (Challan: $challan) deleted", $id);
            echo json_encode(['success' => true]);
            break;

        default:
            echo json_encode(['success' => false, 'error' => 'Unknown action']);
    }
} catch (\Throwable $e) {
    if (db()->inTransaction()) db()->rollBack();
    error_log('ajax_coa error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Server error. Please try again.']);
}
