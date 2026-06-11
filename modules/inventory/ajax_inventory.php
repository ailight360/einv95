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

// Module guard
if (!is_module_enabled('inventory')) {
    json_response(['success' => false, 'error' => 'Module disabled.'], 403);
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'list': {
            $page     = max(1, (int)($_GET['page'] ?? 1));
            $perPage  = 20;
            $search   = trim($_GET['search'] ?? '');
            $group_id = (int)($_GET['group_id'] ?? 0);
            $status   = trim($_GET['status'] ?? '');
            $sort_col = trim($_GET['sort_col'] ?? 'item_name');
            $sort_dir = strtoupper(trim($_GET['sort_dir'] ?? 'ASC'));
            
            // Whitelist sort columns
            $validCols = ['item_code', 'item_name', 'group_name', 'unit', 'in_hand', 'reserved', 'available', 'value'];
            if (!in_array($sort_col, $validCols)) $sort_col = 'item_name';
            if (!in_array($sort_dir, ['ASC', 'DESC'])) $sort_dir = 'ASC';
            
            $offset = ($page - 1) * $perPage;
            
            $where = ['1=1'];
            $params = [];
            
            if ($search) {
                $where[] = '(i.item_code LIKE ? OR i.item_name LIKE ?)';
                $params[] = "%$search%";
                $params[] = "%$search%";
            }
            if ($group_id) {
                $where[] = 'i.group_id = ?';
                $params[] = $group_id;
            }
            if ($status) {
                if ($status === 'in_stock') {
                    $where[] = 'i.available > 0';
                } elseif ($status === 'low_stock') {
                    $where[] = 'i.available > 0 AND i.available <= 10';
                } elseif ($status === 'out_of_stock') {
                    $where[] = 'i.available <= 0';
                }
            }
            
            $w = implode(' AND ', $where);
            
            $cnt = db()->prepare("SELECT COUNT(*) FROM inventory_items i WHERE $w");
            $cnt->execute($params);
            $total = (int)$cnt->fetchColumn();
            
            $stmt = db()->prepare("
                SELECT i.id, i.item_code, i.item_name, 
                       COALESCE(g.name, '') AS group_name,
                       i.unit, i.in_hand, i.reserved, i.available, i.value,
                       CASE 
                           WHEN i.available <= 0 THEN 'out_of_stock'
                           WHEN i.available <= 10 THEN 'low_stock'
                           ELSE 'in_stock'
                       END AS status
                FROM inventory_items i
                LEFT JOIN group_products g ON i.group_id = g.id
                WHERE $w
                ORDER BY i.$sort_col $sort_dir
                LIMIT " . (int)$perPage . " OFFSET " . (int)$offset
            );
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            
            json_response([
                'success' => true,
                'rows' => $rows,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage
            ]);
            break;
        }
        
        case 'export_csv': {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="inventory_' . date('Y-m-d') . '.csv"');
            
            $search   = trim($_GET['search'] ?? '');
            $group_id = (int)$_GET['group_id'] ?? 0;
            $status   = trim($_GET['status'] ?? '');
            $sort_col = trim($_GET['sort_col'] ?? 'item_name');
            $sort_dir = strtoupper(trim($_GET['sort_dir'] ?? 'ASC'));
            
            $validCols = ['item_code', 'item_name', 'group_name', 'unit', 'in_hand', 'reserved', 'available', 'value'];
            if (!in_array($sort_col, $validCols)) $sort_col = 'item_name';
            if (!in_array($sort_dir, ['ASC', 'DESC'])) $sort_dir = 'ASC';
            
            $where = ['1=1'];
            $params = [];
            
            if ($search) {
                $where[] = '(i.item_code LIKE ? OR i.item_name LIKE ?)';
                $params[] = "%$search%";
                $params[] = "%$search%";
            }
            if ($group_id) {
                $where[] = 'i.group_id = ?';
                $params[] = $group_id;
            }
            if ($status) {
                if ($status === 'in_stock') {
                    $where[] = 'i.available > 0';
                } elseif ($status === 'low_stock') {
                    $where[] = 'i.available > 0 AND i.available <= 10';
                } elseif ($status === 'out_of_stock') {
                    $where[] = 'i.available <= 0';
                }
            }
            
            $w = implode(' AND ', $where);
            
            $stmt = db()->prepare("
                SELECT i.item_code, i.item_name, 
                       COALESCE(g.name, '') AS group_name,
                       i.unit, i.in_hand, i.reserved, i.available, i.value
                FROM inventory_items i
                LEFT JOIN group_products g ON i.group_id = g.id
                WHERE $w
                ORDER BY i.$sort_col $sort_dir
            ");
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Item Code', 'Item Name', 'Group', 'Unit', 'In Hand', 'Reserved', 'Available', 'Value']);
            foreach ($rows as $row) {
                fputcsv($output, [
                    $row['item_code'],
                    $row['item_name'],
                    $row['group_name'],
                    $row['unit'],
                    $row['in_hand'],
                    $row['reserved'],
                    $row['available'],
                    $row['value']
                ]);
            }
            fclose($output);
            exit;
        }
        
        default:
            json_response(['success' => false, 'error' => 'Unknown action'], 400);
    }
} catch (Throwable $e) {
    error_log('ajax_inventory error: ' . $e->getMessage());
    json_response(['success' => false, 'error' => 'Server error: ' . $e->getMessage()], 500);
}
