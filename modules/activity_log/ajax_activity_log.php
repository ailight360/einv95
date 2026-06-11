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

// P3-10 fix: use shared verify_csrf() from auth.php instead of inline duplicate
require_once '../../includes/auth.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
}

// Only admins can view the full log
if (!is_admin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Admin access required']);
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? 'list';

// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('activity_log')) {
    json_response(['success' => false, 'error' => 'Module disabled.'], 403);
}



try {
    switch ($action) {

        /* ── List with filters ───────────────────────────────── */
        case 'list': {
            $page    = max(1, (int)($_GET['page']    ?? 1));
            $perPage = min(100, max(1, (int)($_GET['per_page'] ?? 50)));
            $offset  = ($page - 1) * $perPage;

            $search  = trim($_GET['search']  ?? '');
            $module  = trim($_GET['module']  ?? '');
            $user    = trim($_GET['user']    ?? '');
            $from    = trim($_GET['from']    ?? '');
            $to      = trim($_GET['to']      ?? '');
            $sortCol = trim($_GET['sort_col'] ?? 'id');
            $sortDir = strtoupper(trim($_GET['sort_dir'] ?? 'DESC'));

            // Whitelist sort columns
            $allowedSorts = ['id', 'created_at', 'username', 'module', 'action'];
            if (!in_array($sortCol, $allowedSorts)) $sortCol = 'id';
            if (!in_array($sortDir, ['ASC', 'DESC'])) $sortDir = 'DESC';

            $where  = ['1=1'];
            $params = [];

            if ($search) {
                $where[]  = '(al.detail LIKE ? OR al.username LIKE ? OR al.full_name LIKE ?)';
                $like      = "%$search%";
                $params[] = $like; $params[] = $like; $params[] = $like;
            }
            if ($module)  { $where[] = 'al.module=?';   $params[] = $module; }
            if ($user)    { $where[] = 'al.username=?'; $params[] = $user; }
            if ($from)    { $where[] = 'DATE(al.created_at) >= ?'; $params[] = $from; }
            if ($to)      { $where[] = 'DATE(al.created_at) <= ?'; $params[] = $to; }

            $w = implode(' AND ', $where);

            $cnt = db()->prepare("SELECT COUNT(*) FROM activity_log al WHERE $w");
            $cnt->execute($params);
            $total = (int)$cnt->fetchColumn();

            $stmt = db()->prepare("
                SELECT al.id, al.user_id, al.username, al.full_name,
                       al.module, al.action, al.detail, al.record_id,
                       al.ip_address, al.created_at
                FROM activity_log al
                WHERE $w
                ORDER BY al.$sortCol $sortDir
                LIMIT $perPage OFFSET $offset");
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            json_response(['success'=>true,'rows'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$perPage]);
            break;
        }

        /* ── Export CSV ───────────────────────────────────────── */
        case 'export_csv': {
            $search  = trim($_GET['search']  ?? '');
            $module  = trim($_GET['module']  ?? '');
            $user    = trim($_GET['user']    ?? '');
            $from    = trim($_GET['from']    ?? '');
            $to      = trim($_GET['to']      ?? '');
            $sortCol = trim($_GET['sort_col'] ?? 'id');
            $sortDir = strtoupper(trim($_GET['sort_dir'] ?? 'DESC'));

            // Whitelist sort columns
            $allowedSorts = ['id', 'created_at', 'username', 'module', 'action'];
            if (!in_array($sortCol, $allowedSorts)) $sortCol = 'id';
            if (!in_array($sortDir, ['ASC', 'DESC'])) $sortDir = 'DESC';

            $where  = ['1=1'];
            $params = [];

            if ($search) {
                $where[]  = '(al.detail LIKE ? OR al.username LIKE ? OR al.full_name LIKE ?)';
                $like      = "%$search%";
                $params[] = $like; $params[] = $like; $params[] = $like;
            }
            if ($module)  { $where[] = 'al.module=?';   $params[] = $module; }
            if ($user)    { $where[] = 'al.username=?'; $params[] = $user; }
            if ($from)    { $where[] = 'DATE(al.created_at) >= ?'; $params[] = $from; }
            if ($to)      { $where[] = 'DATE(al.created_at) <= ?'; $params[] = $to; }

            $w = implode(' AND ', $where);

            $stmt = db()->prepare("
                SELECT al.id, al.user_id, al.username, al.full_name,
                       al.module, al.action, al.detail, al.record_id,
                       al.ip_address, al.created_at
                FROM activity_log al
                WHERE $w
                ORDER BY al.$sortCol $sortDir");
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            json_response(['success'=>true,'rows'=>$rows]);
            break;
        }

        /* ── Distinct filter options ─────────────────────────── */
        case 'filter_options': {
            $modules = db()->query("SELECT DISTINCT module FROM activity_log ORDER BY module")->fetchAll(PDO::FETCH_COLUMN);
            $actions = db()->query("SELECT DISTINCT action FROM activity_log ORDER BY action")->fetchAll(PDO::FETCH_COLUMN);
            $users   = db()->query("SELECT DISTINCT username FROM activity_log ORDER BY username")->fetchAll(PDO::FETCH_COLUMN);
            json_response(['success'=>true,'modules'=>$modules,'actions'=>$actions,'users'=>$users]);
            break;
        }

        /* ── Purge old entries (admin only) ──────────────────── */
        case 'purge': {
            // POST-only — GET requests must not destroy log data
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                json_response(['success' => false, 'error' => 'Method Not Allowed'], 405);
                exit;
            }

            // Read days from POST body; fall back to query string or raw JSON body
            $rawInput  = file_get_contents('php://input');
            $decoded   = json_decode($rawInput, true);
            $daysInput = $_POST['days'] ?? $_GET['days'] ?? $decoded['days'] ?? null;

            // 0 means "purge everything"; null/empty defaults to 90 days
            if ($daysInput === null || $daysInput === '') {
                $days = 90;
            } else {
                $days = max(0, (int)$daysInput);
            }

            if ($days === 0) {
                // DELETE all rows — INTERVAL 0 DAY is unreliable in MySQL
                $stmt    = db()->query("DELETE FROM activity_log");
                $deleted = $stmt->rowCount();
            } else {
                $stmt = db()->prepare(
                    "DELETE FROM activity_log WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)"
                );
                $stmt->execute([$days]);
                $deleted = $stmt->rowCount();
            }

            $label = $days === 0 ? 'all entries' : "entries older than $days days";
            log_activity('activity_log', 'purge', "Purged $deleted log $label");
            json_response(['success' => true, 'deleted' => $deleted]);
            break;
        }

        default:
            json_response(['success'=>false,'error'=>'Unknown action'], 400);
    }
} catch (\Throwable $e) {
    error_log('ajax_activity_log error: ' . $e->getMessage());
    json_response(['success'=>false,'error'=>'Server error. Please try again.'], 500);
}
