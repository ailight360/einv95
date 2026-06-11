<?php
ob_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
ob_clean();
header('Content-Type: application/json');

if (isset($_SESSION['is_active']) && !$_SESSION['is_active']) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Account deactivated.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('material')) {
    json_response(['success' => false, 'error' => 'Module disabled.'], 403);
}



try {
    switch ($action) {

        /* ── Save new record ─────────────────────────────────── */
        case 'save':
            require_perm('create');

            $date        = trim($_POST['date'] ?? '');
            $shift       = in_array($_POST['shift'] ?? '', ['day','night']) ? $_POST['shift'] : 'day';
            $transaction = in_array($_POST['transaction'] ?? '', ['in','out']) ? $_POST['transaction'] : 'in';
            $source_id   = !empty($_POST['source_id']) ? (int)$_POST['source_id'] : null;

            if (!$date || !\DateTime::createFromFormat('Y-m-d', $date))
                json_response(['success' => false, 'error' => 'Date is required (YYYY-MM-DD).'], 422);

            // Decode line items: items[0][material_id], items[0][qty], items[0][uom_id]
            $items = $_POST['items'] ?? [];
            if (!is_array($items) || count($items) === 0)
                json_response(['success' => false, 'error' => 'At least one line item is required.'], 422);

            $totalQty = 0;
            $validItems = [];
            foreach ($items as $item) {
                $mat  = (int)($item['material_id'] ?? 0);
                $qty  = max(0, (float)($item['qty'] ?? 0));
                $uom  = !empty($item['uom_id']) ? (int)$item['uom_id'] : null;
                if (!$mat || $qty <= 0) continue;
                $validItems[] = ['material_id' => $mat, 'qty' => $qty, 'uom_id' => $uom];
                $totalQty += $qty;
            }
            if (count($validItems) === 0)
                json_response(['success' => false, 'error' => 'At least one item with qty > 0 is required.'], 422);

            // Insert header
            db()->prepare('INSERT INTO material_records (`date`,shift,`transaction`,source_id,total_qty)
                           VALUES (?,?,?,?,?)')->execute([$date, $shift, $transaction, $source_id, $totalQty]);
            $newId = (int)db()->lastInsertId();

            // Insert line items
            $iStmt = db()->prepare('INSERT INTO material_record_items (record_id,material_id,qty,uom_id)
                                    VALUES (?,?,?,?)');
            foreach ($validItems as $vi) {
                $iStmt->execute([$newId, $vi['material_id'], $vi['qty'], $vi['uom_id']]);
            }

            log_activity('material', 'create',
                "Material record #$newId ($transaction, Date: $date, Total Qty: $totalQty)", $newId);
            json_response(['success' => true, 'id' => $newId, 'total_qty' => $totalQty]);
            break;

        /* ── Update existing record ──────────────────────────── */
        case 'update':
            require_perm('edit');

            $id          = (int)($_POST['id'] ?? 0);
            $date        = trim($_POST['date'] ?? '');
            $shift       = in_array($_POST['shift'] ?? '', ['day','night']) ? $_POST['shift'] : 'day';
            $transaction = in_array($_POST['transaction'] ?? '', ['in','out']) ? $_POST['transaction'] : 'in';
            $source_id   = !empty($_POST['source_id']) ? (int)$_POST['source_id'] : null;

            if (!$id)   json_response(['success' => false, 'error' => 'Invalid record ID.'], 422);
            if (!$date || !\DateTime::createFromFormat('Y-m-d', $date))
                json_response(['success' => false, 'error' => 'Date is required (YYYY-MM-DD).'], 422);

            $items = $_POST['items'] ?? [];
            if (!is_array($items) || count($items) === 0)
                json_response(['success' => false, 'error' => 'At least one line item is required.'], 422);

            $totalQty = 0;
            $validItems = [];
            foreach ($items as $item) {
                $mat  = (int)($item['material_id'] ?? 0);
                $qty  = max(0, (float)($item['qty'] ?? 0));
                $uom  = !empty($item['uom_id']) ? (int)$item['uom_id'] : null;
                if (!$mat || $qty <= 0) continue;
                $validItems[] = ['material_id' => $mat, 'qty' => $qty, 'uom_id' => $uom];
                $totalQty += $qty;
            }
            if (count($validItems) === 0)
                json_response(['success' => false, 'error' => 'At least one item with qty > 0 is required.'], 422);

            // Update header
            db()->prepare('UPDATE material_records
                           SET `date`=?, shift=?, `transaction`=?, source_id=?, total_qty=?, updated_at=NOW()
                           WHERE id=?')->execute([$date, $shift, $transaction, $source_id, $totalQty, $id]);

            // Replace all items
            db()->prepare('DELETE FROM material_record_items WHERE record_id=?')->execute([$id]);
            $iStmt = db()->prepare('INSERT INTO material_record_items (record_id,material_id,qty,uom_id)
                                    VALUES (?,?,?,?)');
            foreach ($validItems as $vi) {
                $iStmt->execute([$id, $vi['material_id'], $vi['qty'], $vi['uom_id']]);
            }

            log_activity('material', 'update', "Material record #$id updated", $id);
            json_response(['success' => true, 'id' => $id, 'total_qty' => $totalQty]);
            break;

        /* ── Delete ──────────────────────────────────────────── */
        case 'delete':
            require_perm('delete');
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) json_response(['success' => false, 'error' => 'Invalid ID.'], 422);
            db()->prepare('DELETE FROM material_records WHERE id=?')->execute([$id]);
            log_activity('material', 'delete', "Material record #$id deleted", $id);
            json_response(['success' => true]);
            break;

        /* ── View single (header + line items) ──────────────── */
        case 'view':
            $id = (int)($_GET['id'] ?? 0);
            if (!$id) json_response(['success' => false, 'error' => 'ID required.'], 422);

            $hStmt = db()->prepare('
                SELECT mr.*, dv.value AS source_name
                FROM material_records mr
                LEFT JOIN dropdown_values dv ON mr.source_id = dv.id
                WHERE mr.id = ?');
            $hStmt->execute([$id]);
            $header = $hStmt->fetch();
            if (!$header) json_response(['success' => false, 'error' => 'Not found.'], 404);

            $iStmt = db()->prepare('
                SELECT mri.*,
                       mat.value AS material_name,
                       uom.value AS uom_name
                FROM material_record_items mri
                JOIN  dropdown_values mat ON mri.material_id = mat.id
                LEFT JOIN dropdown_values uom ON mri.uom_id  = uom.id
                WHERE mri.record_id = ?
                ORDER BY mri.id');
            $iStmt->execute([$id]);
            $items = $iStmt->fetchAll();

            json_response(['success' => true, 'record' => $header, 'items' => $items]);
            break;

        /* ── Paginated list ──────────────────────────────────── */
        case 'list':
            $page    = max(1, (int)($_GET['page'] ?? 1));
            $perPage = 20;
            $search  = trim($_GET['search'] ?? '');
            $txn     = trim($_GET['txn']    ?? '');
            $offset  = ($page - 1) * $perPage;

            $where  = '1=1';
            $params = [];

            if ($search) {
                $where   .= ' AND (mr.`date` LIKE ? OR src.value LIKE ?)';
                $like     = "%$search%";
                $params   = [$like, $like];
            }
            if (in_array($txn, ['in', 'out'])) {
                $where   .= ' AND mr.`transaction`=?';
                $params[] = $txn;
            }

            $cntStmt = db()->prepare(
                "SELECT COUNT(*) FROM material_records mr
                 LEFT JOIN dropdown_values src ON mr.source_id=src.id WHERE $where");
            $cntStmt->execute($params);
            $total = (int)$cntStmt->fetchColumn();

            $stmt = db()->prepare("
                SELECT mr.*, src.value AS source_name
                FROM material_records mr
                LEFT JOIN dropdown_values src ON mr.source_id = src.id
                WHERE $where
                ORDER BY mr.`date` DESC, mr.id DESC
                LIMIT " . (int)$perPage . " OFFSET " . (int)$offset);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            json_response(['success' => true, 'rows' => $rows,
                           'total' => $total, 'page' => $page, 'per_page' => $perPage]);
            break;

        /* ── Balance (per-material inventory) ───────────────── */
        case 'balance':
            $dateFrom   = trim($_GET['date_from']   ?? '');
            $dateTo     = trim($_GET['date_to']     ?? '');
            $materialId = (int)($_GET['material_id'] ?? 0);

            $where  = '1=1';
            $params = [];

            if ($dateFrom && \DateTime::createFromFormat('Y-m-d', $dateFrom)) {
                $where   .= ' AND mr.`date` >= ?';
                $params[] = $dateFrom;
            }
            if ($dateTo && \DateTime::createFromFormat('Y-m-d', $dateTo)) {
                $where   .= ' AND mr.`date` <= ?';
                $params[] = $dateTo;
            }
            if ($materialId) {
                $where   .= ' AND mri.material_id = ?';
                $params[] = $materialId;
            }

            $stmt = db()->prepare("
                SELECT
                    mri.material_id,
                    mat.value AS material_name,
                    uom.value AS uom_name,
                    SUM(CASE WHEN mr.`transaction`='in'  THEN mri.qty ELSE 0 END) AS qty_in,
                    SUM(CASE WHEN mr.`transaction`='out' THEN mri.qty ELSE 0 END) AS qty_out,
                    SUM(CASE WHEN mr.`transaction`='in'  THEN mri.qty ELSE 0 END)
                  - SUM(CASE WHEN mr.`transaction`='out' THEN mri.qty ELSE 0 END) AS balance
                FROM material_record_items mri
                JOIN  material_records    mr  ON mri.record_id   = mr.id
                JOIN  dropdown_values     mat ON mri.material_id = mat.id
                LEFT JOIN dropdown_values uom ON mri.uom_id      = uom.id
                WHERE $where
                GROUP BY mri.material_id, mat.value, uom.value
                ORDER BY mat.value");
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            json_response(['success' => true, 'rows' => $rows]);
            break;

        default:
            json_response(['success' => false, 'error' => 'Unknown action.'], 400);
    }
} catch (\Throwable $e) {
    error_log('ajax_material error: ' . $e->getMessage());
    json_response(['success' => false, 'error' => 'Server error. Please try again.'], 500);
}
