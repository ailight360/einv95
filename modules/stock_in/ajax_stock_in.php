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
if (!is_module_enabled('stock_in')) {
    json_response(['success' => false, 'error' => 'Module disabled.'], 403);
}



try {
  switch ($action) {

    // ── Save / Update Stock In ───────────────────────────────
    case 'save':
      $id = (int)($_POST['id'] ?? 0);
      // P3-4 fix: creating a new record needs 'create'; editing an existing one needs 'edit'
      if ($id) require_perm('edit'); else require_perm('create');
      $date   = $_POST['date']   ?? '';
      $shift  = in_array($_POST['shift'] ?? '', ['day','night','day_night']) ? $_POST['shift'] : 'day';
      $mfg_id = (int)($_POST['mfg_id'] ?? 0);
      $rows   = json_decode($_POST['rows'] ?? '[]', true);

      if (!$date || !\DateTime::createFromFormat('Y-m-d', $date)) json_response(['success'=>false,'error'=>'Invalid date format (expected YYYY-MM-DD)'], 422);
      if (!$mfg_id) json_response(['success'=>false,'error'=>'MFG is required'], 422);
      if (empty($rows)) json_response(['success'=>false,'error'=>'At least one product row required'], 422);

      $original_post_id = (int)($_POST['id'] ?? 0);
      $pdo = db();
      $pdo->beginTransaction();

      try {
        if ($id) {
          $pdo->prepare('UPDATE stock_in SET date=?,shift=?,mfg_id=?,updated_at=NOW() WHERE id=?')
              ->execute([$date, $shift, $mfg_id, $id]);
          $pdo->prepare('DELETE FROM stock_in_items WHERE stock_in_id=?')->execute([$id]);
        } else {
          $pdo->prepare('INSERT INTO stock_in (date, shift, mfg_id) VALUES (?,?,?)')
              ->execute([$date, $shift, $mfg_id]);
          $id = (int)$pdo->lastInsertId();
        }

        $stmt = $pdo->prepare('INSERT INTO stock_in_items
          (stock_in_id, row_type, product_id, group_id, qty, qty_uom_id, sort_order)
          VALUES (?,?,?,?,?,?,?)');

        $insertedCount = 0;
        foreach ($rows as $i => $row) {
          $type          = in_array($row['row_type'] ?? '', ['single','group']) ? $row['row_type'] : 'single';
          $product_id    = ($type === 'single' && !empty($row['product_id'])) ? (int)$row['product_id'] : null;
          $group_id      = ($type === 'group'  && !empty($row['group_id']))   ? (int)$row['group_id']   : null;
          $qty           = (float)($row['qty'] ?? 0);
          $qty_uom_id    = !empty($row['qty_uom_id']) ? (int)$row['qty_uom_id'] : null;
          if ($qty <= 0) continue; // P5-4: skip zero-qty rows (no-op entries)
          if ($type === 'single' && !$product_id) continue; // P7C-2: skip null-entity single rows
          if ($type === 'group'  && !$group_id)   continue; // P7C-2: skip null-entity group rows
          $stmt->execute([$id, $type, $product_id, $group_id, $qty, $qty_uom_id, $i]);
          $insertedCount++;
        }
        // P7C-3: if all rows were filtered out, rollback and reject
        if ($insertedCount === 0) {
          $pdo->rollBack();
          json_response(['success'=>false,'error'=>'At least one valid product row with qty > 0 is required'], 422);
        }

        $pdo->commit();
        $verb = ($original_post_id > 0) ? 'updated' : 'created';
        log_activity('stock_in', $verb === 'updated' ? 'update' : 'create',
            "Stock In #$id $verb (Date: $date, MFG ID: $mfg_id)", $id);
        json_response(['success' => true, 'id' => $id]);

      } catch (Exception $ex) {
        $pdo->rollBack();
        throw $ex;
      }
      break;

    // ── Delete ───────────────────────────────────────────────
    case 'delete':
          require_perm('delete');
      $id = (int)($_POST['id'] ?? 0);
      if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'], 422);
      db()->prepare('DELETE FROM stock_in WHERE id=?')->execute([$id]);
      log_activity('stock_in', 'delete', "Stock In #$id deleted", $id);
      json_response(['success' => true]);
      break;

    // ── List (Manager) ───────────────────────────────────────
    case 'list':
      $page       = max(1, (int)($_GET['page'] ?? 1));
      $perPage    = 20;
      $search     = trim($_GET['search'] ?? '');
      $supplierId = isset($_GET['supplier_id']) && $_GET['supplier_id'] !== '' ? (int)$_GET['supplier_id'] : null;
      $from       = trim($_GET['from'] ?? '');
      $to         = trim($_GET['to'] ?? '');
      $sortCol    = $_GET['sort_col'] ?? '';
      $sortDir    = in_array(strtoupper($_GET['sort_dir'] ?? ''), ['ASC','DESC']) ? strtoupper($_GET['sort_dir']) : 'DESC';
      $offset     = ($page - 1) * $perPage;

      // Whitelist sortable columns
      $allowedSorts = ['si.id' => 'si.id', 'si.grn_no' => 'si.grn_no', 'si.date' => 'si.date', 
                       'c.name' => 'c.name', 'total_qty' => 'total_qty', 'total_value' => 'total_value'];
      $orderBy = isset($allowedSorts[$sortCol]) ? $allowedSorts[$sortCol] . ' ' . $sortDir : 'si.id DESC';

      $where  = '1=1';
      $params = [];
      if ($search) {
        $where .= ' AND (s.date LIKE ? OR c.name LIKE ? OR s.id=?)';
        $like   = "%$search%";
        $params = [$like, $like, is_numeric($search) ? (int)$search : 0];
      }
      if ($supplierId) {
        $where  .= ' AND s.supplier_id = ?';
        $params[] = $supplierId;
      }
      if ($from) {
        $where  .= ' AND s.date >= ?';
        $params[] = $from;
      }
      if ($to) {
        $where  .= ' AND s.date <= ?';
        $params[] = $to;
      }

      $total = db()->prepare("SELECT COUNT(*) FROM stock_in s LEFT JOIN companies c ON s.supplier_id=c.id WHERE $where");
      $total->execute($params);
      $total = (int)$total->fetchColumn();

      $stmt = db()->prepare("
        SELECT s.id, s.grn_no, s.date, s.shift, s.supplier_id, c.name AS supplier,
               (SELECT COUNT(*) FROM stock_in_items WHERE stock_in_id=s.id) AS items_count,
               COALESCE((SELECT SUM(qty) FROM stock_in_items WHERE stock_in_id=s.id AND qty>0),0) AS total_qty,
               COALESCE((SELECT SUM(qty*cost_price) FROM stock_in_items WHERE stock_in_id=s.id),0) AS total_value
        FROM stock_in s LEFT JOIN companies c ON s.supplier_id=c.id
        WHERE $where ORDER BY $orderBy LIMIT " . (int)$perPage . " OFFSET " . (int)$offset);
      $stmt->execute($params);
      $rows = $stmt->fetchAll();

      json_response(['success'=>true,'rows'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$perPage]);
      break;

    // ── Export CSV ───────────────────────────────────────────
    case 'export_csv':
      require_perm('view');
      $search     = trim($_GET['search'] ?? '');
      $supplierId = isset($_GET['supplier_id']) && $_GET['supplier_id'] !== '' ? (int)$_GET['supplier_id'] : null;
      $from       = trim($_GET['from'] ?? '');
      $to         = trim($_GET['to'] ?? '');
      $sortCol    = $_GET['sort_col'] ?? '';
      $sortDir    = in_array(strtoupper($_GET['sort_dir'] ?? ''), ['ASC','DESC']) ? strtoupper($_GET['sort_dir']) : 'DESC';

      $allowedSorts = ['si.id' => 'si.id', 'si.grn_no' => 'si.grn_no', 'si.date' => 'si.date', 
                       'c.name' => 'c.name', 'total_qty' => 'total_qty', 'total_value' => 'total_value'];
      $orderBy = isset($allowedSorts[$sortCol]) ? $allowedSorts[$sortCol] . ' ' . $sortDir : 'si.id DESC';

      $where  = '1=1';
      $params = [];
      if ($search) {
        $where .= ' AND (s.date LIKE ? OR c.name LIKE ? OR s.id=?)';
        $like   = "%$search%";
        $params = [$like, $like, is_numeric($search) ? (int)$search : 0];
      }
      if ($supplierId) {
        $where  .= ' AND s.supplier_id = ?';
        $params[] = $supplierId;
      }
      if ($from) {
        $where  .= ' AND s.date >= ?';
        $params[] = $from;
      }
      if ($to) {
        $where  .= ' AND s.date <= ?';
        $params[] = $to;
      }

      $stmt = db()->prepare("
        SELECT s.id, s.grn_no, s.date, c.name AS supplier,
               (SELECT COUNT(*) FROM stock_in_items WHERE stock_in_id=s.id) AS items_count,
               COALESCE((SELECT SUM(qty) FROM stock_in_items WHERE stock_in_id=s.id AND qty>0),0) AS total_qty,
               COALESCE((SELECT SUM(qty*cost_price) FROM stock_in_items WHERE stock_in_id=s.id),0) AS total_value
        FROM stock_in s LEFT JOIN companies c ON s.supplier_id=c.id
        WHERE $where ORDER BY $orderBy");
      $stmt->execute($params);
      $rows = $stmt->fetchAll();

      header('Content-Type: text/csv; charset=utf-8');
      header('Content-Disposition: attachment; filename="goods_received_' . date('Y-m-d') . '.csv"');
      $out = fopen('php://output', 'w');
      fputcsv($out, ['GRN No', 'Date', 'Supplier', 'Items Count', 'Total Qty', 'Total Value']);
      foreach ($rows as $r) {
        fputcsv($out, [
          $r['grn_no'] ?? 'GRN-'.$r['id'],
          $r['date'],
          $r['supplier'] ?? '',
          (int)$r['items_count'],
          (float)$r['total_qty'],
          (float)$r['total_value']
        ]);
      }
      fclose($out);
      exit;

    // ── View single ──────────────────────────────────────────
    case 'view':
      $id = (int)($_GET['id'] ?? 0);
      if (!$id) json_response(['success'=>false,'error'=>'ID required'], 422);
      $header = db()->prepare('SELECT s.*,d.value AS mfg FROM stock_in s JOIN dropdown_values d ON s.mfg_id=d.id WHERE s.id=?');
      $header->execute([$id]);
      $header = $header->fetch();
      if (!$header) json_response(['success'=>false,'error'=>'Not found'], 404);
      $items = db()->prepare('
        SELECT i.*,
          p.value  AS product_name,
          qu.value AS qty_uom_name,
          g.name   AS group_name,
          gp1.value AS group_p1_name,
          gp2.value AS group_p2_name
        FROM stock_in_items i
        LEFT JOIN dropdown_values p   ON i.product_id=p.id
        LEFT JOIN dropdown_values qu  ON i.qty_uom_id=qu.id
        LEFT JOIN group_products g    ON i.group_id=g.id
        LEFT JOIN dropdown_values gp1 ON g.product1_id=gp1.id
        LEFT JOIN dropdown_values gp2 ON g.product2_id=gp2.id
        WHERE i.stock_in_id=? ORDER BY i.sort_order,i.id');
      $items->execute([$id]);
      json_response(['success'=>true,'header'=>$header,'items'=>$items->fetchAll()]);
      break;

    default:
      json_response(['success'=>false,'error'=>'Unknown action'], 400);
  }
} catch (\Throwable $e) {
  error_log('ajax_stock_in error: ' . $e->getMessage());
  json_response(['success'=>false,'error'=>'Server error. Please try again.'], 500);
}
