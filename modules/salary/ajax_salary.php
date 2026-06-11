<?php
// modules/salary/ajax_salary.php
// Single AJAX handler for all salary module actions.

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
if (!is_module_enabled('salary')) {
    json_response(['success' => false, 'error' => 'Module disabled.'], 403);
}



// ── Shared year-range guard ─────────────────────────────────────
function valid_salary_year(int $y): bool {
    return $y >= 2000 && $y <= 2100;
}

try {
    switch ($action) {

        // ════════════════════════════════════════════════════════
        // PHASE 2 — Employee Management
        // ════════════════════════════════════════════════════════

        /* ── List employees ──────────────────────────────────── */
        case 'list_employees': {
            require_perm('view');
            $search       = trim($_GET['search']       ?? '');
            $showInactive = ($_GET['show_inactive']    ?? '0') === '1';

            $cond   = $showInactive ? '1=1' : 'e.is_active = 1';
            $params = [];
            if ($search !== '') {
                $cond    .= ' AND (e.full_name LIKE ? OR e.emp_code LIKE ? OR e.designation LIKE ?)';
                $like     = "%$search%";
                $params   = [$like, $like, $like];
            }

            $stmt = db()->prepare("
                SELECT e.*,
                       sp.total_monthly,
                       sp.basic,
                       sp.house_rent,
                       sp.breakfast,
                       sp.mobile         AS mob_allow,
                       sp.effective_from AS pkg_from
                FROM employees e
                LEFT JOIN salary_packages sp ON sp.id = (
                    SELECT id FROM salary_packages
                    WHERE employee_id = e.id
                    ORDER BY effective_from DESC, id DESC
                    LIMIT 1
                )
                WHERE $cond
                ORDER BY e.is_active DESC, e.full_name ASC
            ");
            $stmt->execute($params);
            json_response(['success' => true, 'data' => $stmt->fetchAll()]);
            break;
        }

        /* ── Get single employee + latest package ─────────────── */
        case 'get_employee': {
            require_perm('view');
            $id = (int)($_GET['id'] ?? 0);
            if (!$id) json_response(['success' => false, 'error' => 'Missing id'], 422);

            $stmt = db()->prepare('SELECT * FROM employees WHERE id = ?');
            $stmt->execute([$id]);
            $emp = $stmt->fetch();
            if (!$emp) json_response(['success' => false, 'error' => 'Employee not found'], 404);

            $stmt2 = db()->prepare(
                'SELECT * FROM salary_packages WHERE employee_id = ?
                 ORDER BY effective_from DESC, id DESC LIMIT 1'
            );
            $stmt2->execute([$id]);
            $pkg = $stmt2->fetch() ?: null;

            json_response(['success' => true, 'employee' => $emp, 'package' => $pkg]);
            break;
        }

        /* ── Add employee (+ initial package, in transaction) ─── */
        case 'add_employee': {
            require_perm('create');

            $full_name    = trim($_POST['full_name']      ?? '');
            $emp_code     = trim($_POST['emp_code']       ?? '');
            $designation  = trim($_POST['designation']    ?? '');
            $mobile       = trim($_POST['mobile']         ?? '');
            $address      = trim($_POST['address']        ?? '');
            $join_date    = trim($_POST['join_date']      ?? '');
            $basic        = max(0, (float)($_POST['basic']         ?? 0));
            $house_rent   = max(0, (float)($_POST['house_rent']    ?? 0));
            $breakfast    = max(0, (float)($_POST['breakfast']     ?? 0));
            $mob_allow    = max(0, (float)($_POST['mob_allow']     ?? 0));
            $eff_from     = trim($_POST['effective_from'] ?? '');

            if (!$full_name)
                json_response(['success' => false, 'error' => 'Full name is required'], 422);
            if ($join_date && !DateTime::createFromFormat('Y-m-d', $join_date))
                json_response(['success' => false, 'error' => 'Invalid join date format'], 422);
            if (!$eff_from || !DateTime::createFromFormat('Y-m-d', $eff_from))
                json_response(['success' => false, 'error' => 'Effective date for salary package is required'], 422);

            // FIX: Check user-provided emp_code for uniqueness before transaction
            if ($emp_code !== '') {
                $codeChk = db()->prepare('SELECT id FROM employees WHERE emp_code = ?');
                $codeChk->execute([$emp_code]);
                if ($codeChk->fetch())
                    json_response(['success' => false, 'error' => 'Employee code is already in use.'], 422);
            }

            $autoCode = ($emp_code === ''); // will generate from lastInsertId

            $pdo = db();
            $pdo->beginTransaction();
            try {
                $pdo->prepare(
                    'INSERT INTO employees
                         (emp_code, full_name, designation, mobile, address, join_date, created_by)
                     VALUES (?,?,?,?,?,?,?)'
                )->execute([
                    $autoCode ? '' : $emp_code,
                    $full_name, $designation, $mobile, $address,
                    $join_date ?: null,
                    $_SESSION['user_id']
                ]);
                $emp_id = (int)$pdo->lastInsertId();

                // FIX: Generate emp_code from actual INSERT id (race-condition-safe)
                if ($autoCode) {
                    $emp_code = 'EMP-' . str_pad($emp_id, 4, '0', STR_PAD_LEFT);
                    $pdo->prepare('UPDATE employees SET emp_code = ? WHERE id = ?')
                        ->execute([$emp_code, $emp_id]);
                }

                $pdo->prepare(
                    'INSERT INTO salary_packages
                         (employee_id, effective_from, basic, house_rent, breakfast, mobile, created_by)
                     VALUES (?,?,?,?,?,?,?)'
                )->execute([
                    $emp_id, $eff_from, $basic, $house_rent, $breakfast, $mob_allow,
                    $_SESSION['user_id']
                ]);

                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }

            $total = $basic + $house_rent + $breakfast + $mob_allow;
            log_activity('salary', 'add_employee',
                "Employee '$full_name' created", $emp_id);
            log_activity('salary', 'save_package',
                "New salary package for Employee #$emp_id — Total: " . number_format($total, 2),
                $emp_id);

            json_response(['success' => true, 'id' => $emp_id]);
            break;
        }

        /* ── Update employee personal info ────────────────────── */
        case 'update_employee': {
            require_perm('edit');

            $id          = (int)($_POST['id']          ?? 0);
            $full_name   = trim($_POST['full_name']    ?? '');
            $emp_code    = trim($_POST['emp_code']     ?? '');
            $designation = trim($_POST['designation']  ?? '');
            $mobile      = trim($_POST['mobile']       ?? '');
            $address     = trim($_POST['address']      ?? '');
            $join_date   = trim($_POST['join_date']    ?? '');

            if (!$id)
                json_response(['success' => false, 'error' => 'Missing id'], 422);
            if (!$full_name)
                json_response(['success' => false, 'error' => 'Full name is required'], 422);
            if ($join_date && !DateTime::createFromFormat('Y-m-d', $join_date))
                json_response(['success' => false, 'error' => 'Invalid join date format'], 422);

            $chk = db()->prepare('SELECT id FROM employees WHERE id = ?');
            $chk->execute([$id]);
            if (!$chk->fetch())
                json_response(['success' => false, 'error' => 'Employee not found'], 404);

            // FIX: Enforce emp_code uniqueness on update
            if ($emp_code !== '') {
                $codeChk = db()->prepare('SELECT id FROM employees WHERE emp_code = ? AND id != ?');
                $codeChk->execute([$emp_code, $id]);
                if ($codeChk->fetch())
                    json_response(['success' => false, 'error' => 'Employee code is already in use.'], 422);
            }

            db()->prepare(
                'UPDATE employees
                 SET emp_code=?, full_name=?, designation=?, mobile=?, address=?, join_date=?
                 WHERE id=?'
            )->execute([$emp_code, $full_name, $designation, $mobile, $address,
                        $join_date ?: null, $id]);

            log_activity('salary', 'update_employee', "Employee #$id updated", $id);
            json_response(['success' => true]);
            break;
        }

        /* ── Toggle employee active/inactive ──────────────────── */
        case 'toggle_employee': {
            require_perm('edit');

            $id = (int)($_POST['id'] ?? 0);
            if (!$id)
                json_response(['success' => false, 'error' => 'Missing id'], 422);

            $stmt = db()->prepare('SELECT id, is_active, full_name FROM employees WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row)
                json_response(['success' => false, 'error' => 'Employee not found'], 404);

            $new    = $row['is_active'] ? 0 : 1;
            $label  = $new ? 'activated' : 'deactivated';

            db()->prepare('UPDATE employees SET is_active = ? WHERE id = ?')
                ->execute([$new, $id]);

            log_activity('salary', 'toggle_employee',
                "Employee #{$id} {$label}", $id);
            json_response(['success' => true, 'is_active' => $new]);
            break;
        }

        /* ── Save package revision ────────────────────────────── */
        case 'save_package': {
            require_perm('edit');

            $employee_id = (int)($_POST['employee_id']  ?? 0);
            $basic       = max(0, (float)($_POST['basic']       ?? 0));
            $house_rent  = max(0, (float)($_POST['house_rent']  ?? 0));
            $breakfast   = max(0, (float)($_POST['breakfast']   ?? 0));
            $mob_allow   = max(0, (float)($_POST['mob_allow']   ?? 0));
            $eff_from    = trim($_POST['effective_from'] ?? '');

            if (!$employee_id)
                json_response(['success' => false, 'error' => 'Missing employee'], 422);
            if (!$eff_from || !DateTime::createFromFormat('Y-m-d', $eff_from))
                json_response(['success' => false, 'error' => 'Invalid effective date'], 422);

            $chk = db()->prepare('SELECT id FROM employees WHERE id = ?');
            $chk->execute([$employee_id]);
            if (!$chk->fetch())
                json_response(['success' => false, 'error' => 'Employee not found'], 404);

            // FIX: Prevent duplicate package for same effective date
            $dupChk = db()->prepare(
                'SELECT id FROM salary_packages WHERE employee_id = ? AND effective_from = ?'
            );
            $dupChk->execute([$employee_id, $eff_from]);
            if ($dupChk->fetch())
                json_response(['success' => false,
                    'error' => 'A salary package with this effective date already exists for this employee.'], 422);

            db()->prepare(
                'INSERT INTO salary_packages
                     (employee_id, effective_from, basic, house_rent, breakfast, mobile, created_by)
                 VALUES (?,?,?,?,?,?,?)'
            )->execute([
                $employee_id, $eff_from, $basic, $house_rent, $breakfast, $mob_allow,
                $_SESSION['user_id']
            ]);

            $total = $basic + $house_rent + $breakfast + $mob_allow;
            log_activity('salary', 'save_package',
                "New salary package for Employee #$employee_id — Total: " . number_format($total, 2),
                $employee_id);

            json_response(['success' => true]);
            break;
        }

        /* ── Get all packages for an employee ─────────────────── */
        case 'get_packages': {
            require_perm('view');

            $employee_id = (int)($_GET['employee_id'] ?? 0);
            if (!$employee_id)
                json_response(['success' => false, 'error' => 'Missing employee'], 422);

            $stmt = db()->prepare(
                'SELECT * FROM salary_packages WHERE employee_id = ?
                 ORDER BY effective_from DESC, id DESC'
            );
            $stmt->execute([$employee_id]);
            json_response(['success' => true, 'data' => $stmt->fetchAll()]);
            break;
        }

        // ════════════════════════════════════════════════════════
        // PHASE 3 — Monthly Salary Processing
        // ════════════════════════════════════════════════════════

        /* ── Get month data (all active employees + any saved rows) ── */
        case 'get_month_data': {
            require_perm('view');

            $sal_year  = (int)($_GET['sal_year']  ?? 0);
            $sal_month = (int)($_GET['sal_month'] ?? 0);
            if (!$sal_year || $sal_month < 1 || $sal_month > 12)
                json_response(['success' => false, 'error' => 'Invalid year/month'], 422);
            // FIX: Year range guard
            if (!valid_salary_year($sal_year))
                json_response(['success' => false, 'error' => 'Year out of valid range (2000–2100)'], 422);

            $month_days = cal_days_in_month(CAL_GREGORIAN, $sal_month, $sal_year);

            $friday_count = 0;
            for ($d = 1; $d <= $month_days; $d++) {
                if (date('w', mktime(0,0,0,$sal_month,$d,$sal_year)) == 5) {
                    $friday_count++;
                }
            }

            $shStmt = db()->prepare("SELECT key_value FROM app_settings WHERE key_name='salary_shift_hours'");
            $shStmt->execute();
            $shift_hours = (float)($shStmt->fetchColumn() ?: 12);

            $empStmt = db()->prepare("
                SELECT e.id AS employee_id, e.emp_code, e.full_name, e.designation,
                       sp.id AS package_id, sp.total_monthly,
                       sp.basic, sp.house_rent, sp.breakfast, sp.mobile AS mob_allow
                FROM employees e
                JOIN salary_packages sp ON sp.id = (
                    SELECT id FROM salary_packages
                    WHERE employee_id = e.id
                      AND effective_from <= LAST_DAY(?)
                    ORDER BY effective_from DESC, id DESC
                    LIMIT 1
                )
                WHERE e.is_active = 1
                ORDER BY e.full_name ASC
            ");
            $refDate = sprintf('%04d-%02d-01', $sal_year, $sal_month);
            $empStmt->execute([$refDate]);
            $employees = $empStmt->fetchAll();

            $smStmt = db()->prepare(
                'SELECT * FROM salary_months WHERE sal_year = ? AND sal_month = ?'
            );
            $smStmt->execute([$sal_year, $sal_month]);
            $savedRows = [];
            foreach ($smStmt->fetchAll() as $sm) {
                $savedRows[$sm['employee_id']] = $sm;
            }

            $advStmt = db()->prepare(
                'SELECT employee_id, SUM(amount) AS total_pending
                 FROM salary_advances
                 WHERE deduct_year=? AND deduct_month=? AND status=?
                 GROUP BY employee_id'
            );
            $advStmt->execute([$sal_year, $sal_month, 'pending']);
            $pendingAdv = [];
            foreach ($advStmt->fetchAll() as $a) {
                $pendingAdv[$a['employee_id']] = (float)$a['total_pending'];
            }

            $result = [];
            foreach ($employees as $emp) {
                $eid       = (int)$emp['employee_id'];
                $total_m   = (float)$emp['total_monthly'];
                $daily_rate = $month_days > 0 ? $total_m / $month_days : 0;

                $row = [
                    'employee_id'    => $eid,
                    'emp_code'       => $emp['emp_code'],
                    'full_name'      => $emp['full_name'],
                    'designation'    => $emp['designation'],
                    'package_id'     => $emp['package_id'],
                    'total_monthly'  => $total_m,
                    'month_days'     => $month_days,
                    'friday_count'   => $friday_count,
                    'daily_rate'     => round($daily_rate, 4),
                    'shift_hours'    => $shift_hours,
                    'pending_advance'=> $pendingAdv[$eid] ?? 0,
                    'id'             => null,
                    'days_worked'    => null,
                    'leave_days'     => null,
                    'absent_days'    => null,
                    'ot_hours'       => null,
                    'bonus'          => null,
                    'salary_earned'  => null,
                    'ot_pay'         => null,
                    'gross_pay'      => null,
                    'advance_deducted'=> null,
                    'due_brought_fwd'=> null,
                    'net_pay'        => null,
                    'due_carried_fwd'=> null,
                    'status'         => null,
                ];

                if (isset($savedRows[$eid])) {
                    $sm = $savedRows[$eid];
                    $row['id']              = $sm['id'];
                    $row['days_worked']     = $sm['days_worked'];
                    $row['leave_days']      = $sm['leave_days'];
                    $row['absent_days']     = $sm['absent_days'];
                    $row['ot_hours']        = $sm['ot_hours'];
                    $row['bonus']           = $sm['bonus'];
                    $row['salary_earned']   = $sm['salary_earned'];
                    $row['ot_pay']          = $sm['ot_pay'];
                    $row['gross_pay']       = $sm['gross_pay'];
                    $row['advance_deducted']= $sm['advance_deducted'];
                    $row['due_brought_fwd'] = $sm['due_brought_fwd'];
                    $row['net_pay']         = $sm['net_pay'];
                    $row['due_carried_fwd'] = $sm['due_carried_fwd'];
                    $row['status']          = $sm['status'];
                }

                $result[] = $row;
            }

            json_response(['success' => true, 'data' => $result]);
            break;
        }

        /* ── Save month (draft) ───────────────────────────────────── */
        case 'save_month': {
            require_perm('create');

            $employee_id = (int)($_POST['employee_id'] ?? 0);
            $sal_year    = (int)($_POST['sal_year']    ?? 0);
            $sal_month   = (int)($_POST['sal_month']   ?? 0);
            $days_worked = (int)($_POST['days_worked'] ?? 0);
            $leave_days  = (int)($_POST['leave_days']  ?? 0);
            $absent_days = (int)($_POST['absent_days'] ?? 0);
            $ot_hours    = max(0, (float)($_POST['ot_hours'] ?? 0));
            $bonus       = max(0, (float)($_POST['bonus']    ?? 0));

            if (!$employee_id || !$sal_year || $sal_month < 1 || $sal_month > 12)
                json_response(['success' => false, 'error' => 'Missing required fields'], 422);
            // FIX: Year range guard
            if (!valid_salary_year($sal_year))
                json_response(['success' => false, 'error' => 'Year out of valid range (2000–2100)'], 422);
            if ($days_worked < 0 || $leave_days < 0 || $absent_days < 0)
                json_response(['success' => false, 'error' => 'Day values cannot be negative'], 422);

            $empStmt = db()->prepare("
                SELECT e.id, sp.id AS package_id, sp.total_monthly
                FROM employees e
                JOIN salary_packages sp ON sp.id = (
                    SELECT id FROM salary_packages
                    WHERE employee_id = e.id
                      AND effective_from <= LAST_DAY(?)
                    ORDER BY effective_from DESC, id DESC
                    LIMIT 1
                )
                WHERE e.id = ? AND e.is_active = 1
            ");
            $refDate = sprintf('%04d-%02d-01', $sal_year, $sal_month);
            $empStmt->execute([$refDate, $employee_id]);
            $emp = $empStmt->fetch();
            if (!$emp) json_response(['success' => false, 'error' => 'Active employee with package not found'], 404);

            $month_days = cal_days_in_month(CAL_GREGORIAN, $sal_month, $sal_year);
            $friday_count = 0;
            for ($d = 1; $d <= $month_days; $d++) {
                if (date('w', mktime(0,0,0,$sal_month,$d,$sal_year)) == 5) $friday_count++;
            }

            if ($days_worked + $friday_count + $leave_days + $absent_days !== $month_days) {
                json_response([
                    'success' => false,
                    'error'   => "Day totals must equal {$month_days}. " .
                                 "(Worked + Fridays({$friday_count}) + Leave + Absent)"
                ], 422);
            }

            $shStmt = db()->prepare("SELECT key_value FROM app_settings WHERE key_name='salary_shift_hours'");
            $shStmt->execute();
            $shift_hours = (float)($shStmt->fetchColumn() ?: 12);

            $total_monthly  = (float)$emp['total_monthly'];
            $daily_rate     = $month_days > 0 ? $total_monthly / $month_days : 0;
            $paid_days      = $days_worked + $friday_count + $leave_days;
            $salary_earned  = round($paid_days * $daily_rate, 2);
            $ot_pay         = $shift_hours > 0 ? round(($ot_hours / $shift_hours) * $daily_rate, 2) : 0;
            $gross_pay      = $salary_earned + $ot_pay + $bonus;

            $advStmt = db()->prepare(
                'SELECT COALESCE(SUM(amount),0) FROM salary_advances
                 WHERE employee_id=? AND deduct_year=? AND deduct_month=? AND status=?'
            );
            $advStmt->execute([$employee_id, $sal_year, $sal_month, 'pending']);
            $advance_deducted = (float)$advStmt->fetchColumn();

            $prevStmt = db()->prepare(
                'SELECT due_carried_fwd FROM salary_months
                 WHERE employee_id=?
                   AND (sal_year < ? OR (sal_year=? AND sal_month < ?))
                 ORDER BY sal_year DESC, sal_month DESC LIMIT 1'
            );
            $prevStmt->execute([$employee_id, $sal_year, $sal_year, $sal_month]);
            $due_brought_fwd = (float)($prevStmt->fetchColumn() ?: 0);

            $net_pay         = $gross_pay - $advance_deducted - $due_brought_fwd;
            $due_carried_fwd = max(0, -$net_pay);

            $existing = db()->prepare(
                'SELECT id, status FROM salary_months WHERE employee_id=? AND sal_year=? AND sal_month=?'
            );
            $existing->execute([$employee_id, $sal_year, $sal_month]);
            $existRow = $existing->fetch();

            if ($existRow && $existRow['status'] !== 'draft') {
                json_response([
                    'success' => false,
                    'error'   => 'Cannot edit a saved or approved record. Admin must unlock first.'
                ], 422);
            }

            $pkg_id = (int)$emp['package_id'];

            if ($existRow) {
                db()->prepare(
                    'UPDATE salary_months
                     SET package_id=?, month_days=?, friday_count=?,
                         days_worked=?, leave_days=?, absent_days=?, ot_hours=?,
                         daily_rate=?, paid_days=?, salary_earned=?, ot_pay=?, bonus=?,
                         gross_pay=?, advance_deducted=?, due_brought_fwd=?,
                         net_pay=?, due_carried_fwd=?, status=?
                     WHERE id=?'
                )->execute([
                    $pkg_id, $month_days, $friday_count,
                    $days_worked, $leave_days, $absent_days, $ot_hours,
                    round($daily_rate, 4), $paid_days, $salary_earned, $ot_pay, $bonus,
                    $gross_pay, $advance_deducted, $due_brought_fwd,
                    $net_pay, $due_carried_fwd, 'draft',
                    $existRow['id']
                ]);
            } else {
                db()->prepare(
                    'INSERT INTO salary_months
                         (employee_id, sal_year, sal_month, package_id, month_days, friday_count,
                          days_worked, leave_days, absent_days, ot_hours, daily_rate, paid_days,
                          salary_earned, ot_pay, bonus, gross_pay, advance_deducted, due_brought_fwd,
                          net_pay, due_carried_fwd, status)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
                )->execute([
                    $employee_id, $sal_year, $sal_month, $pkg_id, $month_days, $friday_count,
                    $days_worked, $leave_days, $absent_days, $ot_hours, round($daily_rate, 4),
                    $paid_days, $salary_earned, $ot_pay, $bonus, $gross_pay,
                    $advance_deducted, $due_brought_fwd, $net_pay, $due_carried_fwd, 'draft'
                ]);
            }

            log_activity('salary', 'save_month',
                "Month {$sal_month}/{$sal_year} draft saved — Employee #{$employee_id}",
                $employee_id);

            json_response(['success' => true]);
            break;
        }

        /* ── Process month (lock + mark advances deducted) ────────── */
        case 'process_month': {
            // FIX: Consistent admin-only guard (same pattern as unlock/mark_paid)
            if (!is_admin())
                json_response(['success' => false, 'error' => 'Permission denied.'], 403);

            $employee_id = (int)($_POST['employee_id'] ?? 0);
            $sal_year    = (int)($_POST['sal_year']    ?? 0);
            $sal_month   = (int)($_POST['sal_month']   ?? 0);

            if (!$employee_id || !$sal_year || $sal_month < 1 || $sal_month > 12)
                json_response(['success' => false, 'error' => 'Missing required fields'], 422);
            // FIX: Year range guard
            if (!valid_salary_year($sal_year))
                json_response(['success' => false, 'error' => 'Year out of valid range (2000–2100)'], 422);

            $stmt = db()->prepare(
                'SELECT * FROM salary_months WHERE employee_id=? AND sal_year=? AND sal_month=?'
            );
            $stmt->execute([$employee_id, $sal_year, $sal_month]);
            $sm = $stmt->fetch();
            if (!$sm) json_response(['success' => false, 'error' => 'No saved record found. Save a draft first.'], 404);
            if ($sm['status'] !== 'draft')
                json_response(['success' => false, 'error' => 'Only draft records can be saved.'], 422);

            $expected = (int)$sm['month_days'];
            $sum      = (int)$sm['days_worked'] + (int)$sm['friday_count']
                      + (int)$sm['leave_days']  + (int)$sm['absent_days'];
            if ($sum !== $expected) {
                json_response(['success' => false, 'error' => "Day totals mismatch ({$sum} ≠ {$expected}). Re-save the draft."], 422);
            }

            $pdo = db();
            $pdo->beginTransaction();
            try {
                $pdo->prepare(
                    'UPDATE salary_months
                     SET status=?, processed_by=?, processed_at=NOW()
                     WHERE id=?'
                )->execute(['saved', $_SESSION['user_id'], $sm['id']]);

                $pdo->prepare(
                    'UPDATE salary_advances
                     SET status=?
                     WHERE employee_id=? AND deduct_year=? AND deduct_month=? AND status=?'
                )->execute(['deducted', $employee_id, $sal_year, $sal_month, 'pending']);

                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }

            log_activity('salary', 'process_month',
                "Month {$sal_month}/{$sal_year} saved — Employee #{$employee_id}, " .
                "Net: " . number_format((float)$sm['net_pay'], 2),
                $employee_id);

            json_response(['success' => true]);
            break;
        }

        /* ── Unlock month (admin only) ────────────────────────────── */
        case 'unlock_month': {
            if (!is_admin())
                json_response(['success' => false, 'error' => 'Permission denied.'], 403);

            $employee_id = (int)($_POST['employee_id'] ?? 0);
            $sal_year    = (int)($_POST['sal_year']    ?? 0);
            $sal_month   = (int)($_POST['sal_month']   ?? 0);

            if (!$employee_id || !$sal_year || $sal_month < 1 || $sal_month > 12)
                json_response(['success' => false, 'error' => 'Missing required fields'], 422);
            // FIX: Year range guard
            if (!valid_salary_year($sal_year))
                json_response(['success' => false, 'error' => 'Year out of valid range (2000–2100)'], 422);

            $stmt = db()->prepare(
                'SELECT id, status FROM salary_months WHERE employee_id=? AND sal_year=? AND sal_month=?'
            );
            $stmt->execute([$employee_id, $sal_year, $sal_month]);
            $sm = $stmt->fetch();
            if (!$sm) json_response(['success' => false, 'error' => 'Record not found'], 404);
            if ($sm['status'] === 'draft')
                json_response(['success' => false, 'error' => 'Record is already a draft.'], 422);

            $pdo = db();
            $pdo->beginTransaction();
            try {
                $pdo->prepare(
                    'UPDATE salary_months SET status=?, processed_by=NULL, processed_at=NULL WHERE id=?'
                )->execute(['draft', $sm['id']]);

                $pdo->prepare(
                    'UPDATE salary_advances
                     SET status=?
                     WHERE employee_id=? AND deduct_year=? AND deduct_month=? AND status=?'
                )->execute(['pending', $employee_id, $sal_year, $sal_month, 'deducted']);

                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }

            log_activity('salary', 'unlock_month',
                "Month {$sal_month}/{$sal_year} unlocked by admin — Employee #{$employee_id}",
                $employee_id);

            json_response(['success' => true]);
            break;
        }

        /* ── Mark paid (admin only) ───────────────────────────────── */
        case 'mark_paid': {
            if (!is_admin())
                json_response(['success' => false, 'error' => 'Permission denied.'], 403);

            $employee_id = (int)($_POST['employee_id'] ?? 0);
            $sal_year    = (int)($_POST['sal_year']    ?? 0);
            $sal_month   = (int)($_POST['sal_month']   ?? 0);

            if (!$employee_id || !$sal_year || $sal_month < 1 || $sal_month > 12)
                json_response(['success' => false, 'error' => 'Missing required fields'], 422);
            // FIX: Year range guard
            if (!valid_salary_year($sal_year))
                json_response(['success' => false, 'error' => 'Year out of valid range (2000–2100)'], 422);

            $stmt = db()->prepare(
                'SELECT id, status FROM salary_months WHERE employee_id=? AND sal_year=? AND sal_month=?'
            );
            $stmt->execute([$employee_id, $sal_year, $sal_month]);
            $sm = $stmt->fetch();
            if (!$sm) json_response(['success' => false, 'error' => 'Record not found'], 404);
            if ($sm['status'] !== 'saved')
                json_response(['success' => false, 'error' => 'Only saved records can be approved.'], 422);

            db()->prepare(
                'UPDATE salary_months SET status=? WHERE id=?'
            )->execute(['approved', $sm['id']]);

            log_activity('salary', 'mark_paid',
                "Month {$sal_month}/{$sal_year} marked paid — Employee #{$employee_id}",
                $employee_id);

            json_response(['success' => true]);
            break;
        }

        // ════════════════════════════════════════════════════════
        // PHASE 4 — Advance & Due Management
        // ════════════════════════════════════════════════════════

        // ════════════════════════════════════════════════════════
        // PHASE 4F — Advance List + Export (Phase 4G standard)
        // ════════════════════════════════════════════════════════

        /* ── List advances (Phase 4F standard with sort/summary) ── */
        case 'list': {
            require_perm('view');

            $search      = trim($_GET['search'] ?? '');
            $employee_id = (int)($_GET['employee_id'] ?? 0);
            $status      = trim($_GET['status'] ?? '');
            $from        = trim($_GET['from'] ?? '');
            $to          = trim($_GET['to'] ?? '');
            $sort_col    = $_GET['sort_col'] ?? 'given_date';
            $sort_dir    = strtoupper($_GET['sort_dir'] ?? 'DESC');
            $page        = max(1, (int)($_GET['page'] ?? 1));
            $per_page    = 20;

            // Whitelist sort columns
            $allowed_sorts = ['id', 'given_date', 'amount', 'status', 'reason'];
            if (!in_array($sort_col, $allowed_sorts)) $sort_col = 'given_date';
            if (!in_array($sort_dir, ['ASC', 'DESC'])) $sort_dir = 'DESC';

            $cond   = '1=1';
            $params = [];

            if ($search !== '') {
                $cond .= ' AND (e.full_name LIKE ? OR e.emp_code LIKE ? OR sa.reason LIKE ?)';
                $like = "%$search%";
                $params = [$like, $like, $like];
            }
            if ($employee_id) {
                $cond .= ' AND sa.employee_id = ?';
                $params[] = $employee_id;
            }
            if ($status !== '' && in_array($status, ['Pending', 'Approved', 'Recovered'])) {
                $cond .= ' AND sa.status = ?';
                $params[] = $status;
            }
            if ($from) {
                $cond .= ' AND sa.given_date >= ?';
                $params[] = $from;
            }
            if ($to) {
                $cond .= ' AND sa.given_date <= ?';
                $params[] = $to;
            }

            // Summary stats
            $sumStmt = db()->prepare("
                SELECT 
                    COALESCE(SUM(sa.amount), 0) AS total_advances,
                    COALESCE(SUM(CASE WHEN sa.status = 'Recovered' THEN sa.amount ELSE 0 END), 0) AS total_recovered
                FROM salary_advances sa
                JOIN employees e ON e.id = sa.employee_id
                WHERE $cond
            ");
            $sumStmt->execute($params);
            $summary = $sumStmt->fetch();
            $outstanding = (float)$summary['total_advances'] - (float)$summary['total_recovered'];

            // Count total
            $countStmt = db()->prepare("
                SELECT COUNT(*) FROM salary_advances sa
                JOIN employees e ON e.id = sa.employee_id
                WHERE $cond
            ");
            $countStmt->execute($params);
            $total = (int)$countStmt->fetchColumn();
            $total_pages = max(1, ceil($total / $per_page));
            $offset = ($page - 1) * $per_page;

            $stmt = db()->prepare("
                SELECT sa.id, sa.given_date AS date, sa.amount, sa.reason, sa.status,
                       sa.recovered_amount AS recovered,
                       (sa.amount - COALESCE(sa.recovered_amount, 0)) AS balance,
                       e.full_name AS employee_name, e.emp_code
                FROM salary_advances sa
                JOIN employees e ON e.id = sa.employee_id
                WHERE $cond
                ORDER BY sa.$sort_col $sort_dir
                LIMIT $per_page OFFSET $offset
            ");
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            json_response([
                'success' => true,
                'rows' => $rows,
                'summary' => [
                    'total_advances' => (float)$summary['total_advances'],
                    'total_recovered' => (float)$summary['total_recovered'],
                    'outstanding' => $outstanding
                ],
                'pagination' => ['page' => $page, 'per_page' => $per_page, 'total' => $total, 'total_pages' => $total_pages]
            ]);
            break;
        }

        /* ── Get single advance ─────────────────────────────────── */
        case 'get': {
            require_perm('view');
            $id = (int)($_GET['id'] ?? 0);
            if (!$id) json_response(['success' => false, 'error' => 'Missing id'], 422);

            $stmt = db()->prepare('SELECT sa.*, e.full_name, e.emp_code
                                   FROM salary_advances sa
                                   JOIN employees e ON e.id = sa.employee_id
                                   WHERE sa.id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) json_response(['success' => false, 'error' => 'Advance not found'], 404);

            json_response(['success' => true, 'row' => $row]);
            break;
        }

        /* ── Save advance (insert/update) ───────────────────────── */
        case 'save': {
            require_perm('create');

            $employee_id = (int)($_POST['employee_id'] ?? 0);
            $date        = trim($_POST['date'] ?? '');
            $amount      = max(0, (float)($_POST['amount'] ?? 0));
            $reason      = trim($_POST['reason'] ?? '');
            $recovery_month = (int)($_POST['recovery_month'] ?? 0);
            $recovery_year = (int)($_POST['recovery_year'] ?? 0);

            if (!$employee_id) json_response(['success' => false, 'error' => 'Employee required'], 422);
            if (!$date || !DateTime::createFromFormat('Y-m-d', $date)) json_response(['success' => false, 'error' => 'Invalid date'], 422);
            if ($amount <= 0) json_response(['success' => false, 'error' => 'Amount must be > 0'], 422);
            if (!$reason) json_response(['success' => false, 'error' => 'Reason required'], 422);

            db()->prepare(
                'INSERT INTO salary_advances (employee_id, given_date, amount, reason, recovery_month, recovery_year, status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$employee_id, $date, $amount, $reason, $recovery_month ?: null, $recovery_year ?: null, 'Pending', $_SESSION['user_id']]);

            log_activity('salary', 'add_advance', "Advance added for employee #$employee_id");
            json_response(['success' => true]);
            break;
        }

        /* ── Update advance ─────────────────────────────────────── */
        case 'update': {
            require_perm('edit');

            $id            = (int)($_POST['id'] ?? 0);
            $employee_id   = (int)($_POST['employee_id'] ?? 0);
            $date          = trim($_POST['date'] ?? '');
            $amount        = max(0, (float)($_POST['amount'] ?? 0));
            $reason        = trim($_POST['reason'] ?? '');
            $recovery_month = (int)($_POST['recovery_month'] ?? 0);
            $recovery_year = (int)($_POST['recovery_year'] ?? 0);

            if (!$id) json_response(['success' => false, 'error' => 'Missing id'], 422);
            if (!$employee_id) json_response(['success' => false, 'error' => 'Employee required'], 422);
            if (!$date) json_response(['success' => false, 'error' => 'Date required'], 422);
            if ($amount <= 0) json_response(['success' => false, 'error' => 'Amount must be > 0'], 422);

            db()->prepare(
                'UPDATE salary_advances SET employee_id=?, given_date=?, amount=?, reason=?, recovery_month=?, recovery_year=?
                 WHERE id=?'
            )->execute([$employee_id, $date, $amount, $reason, $recovery_month ?: null, $recovery_year ?: null, $id]);

            log_activity('salary', 'update_advance', "Advance #$id updated");
            json_response(['success' => true]);
            break;
        }

        /* ── Delete advance ─────────────────────────────────────── */
        case 'delete': {
            require_perm('delete');
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) json_response(['success' => false, 'error' => 'Missing id'], 422);

            db()->prepare('DELETE FROM salary_advances WHERE id=?')->execute([$id]);
            log_activity('salary', 'delete_advance', "Advance #$id deleted");
            json_response(['success' => true]);
            break;
        }

        /* ── Export CSV (advances) ──────────────────────────────── */
        case 'export_csv': {
            require_perm('view');

            $search      = trim($_GET['search'] ?? '');
            $employee_id = (int)($_GET['employee_id'] ?? 0);
            $status      = trim($_GET['status'] ?? '');
            $from        = trim($_GET['from'] ?? '');
            $to          = trim($_GET['to'] ?? '');
            $sort_col    = $_GET['sort_col'] ?? 'given_date';
            $sort_dir    = strtoupper($_GET['sort_dir'] ?? 'DESC');

            $allowed_sorts = ['id', 'given_date', 'amount', 'status', 'reason'];
            if (!in_array($sort_col, $allowed_sorts)) $sort_col = 'given_date';
            if (!in_array($sort_dir, ['ASC', 'DESC'])) $sort_dir = 'DESC';

            $cond   = '1=1';
            $params = [];

            if ($search !== '') {
                $cond .= ' AND (e.full_name LIKE ? OR e.emp_code LIKE ? OR sa.reason LIKE ?)';
                $like = "%$search%";
                $params = [$like, $like, $like];
            }
            if ($employee_id) {
                $cond .= ' AND sa.employee_id = ?';
                $params[] = $employee_id;
            }
            if ($status !== '' && in_array($status, ['Pending', 'Approved', 'Recovered'])) {
                $cond .= ' AND sa.status = ?';
                $params[] = $status;
            }
            if ($from) {
                $cond .= ' AND sa.given_date >= ?';
                $params[] = $from;
            }
            if ($to) {
                $cond .= ' AND sa.given_date <= ?';
                $params[] = $to;
            }

            $stmt = db()->prepare("
                SELECT sa.given_date AS date, sa.amount, sa.reason, sa.status,
                       (sa.amount - COALESCE(sa.recovered_amount, 0)) AS balance,
                       e.full_name AS employee_name, e.emp_code
                FROM salary_advances sa
                JOIN employees e ON e.id = sa.employee_id
                WHERE $cond
                ORDER BY sa.$sort_col $sort_dir
            ");
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="advances_' . date('Y-m-d') . '.csv"');
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Employee', 'Amount', 'Reason', 'Status', 'Balance']);
            foreach ($rows as $r) {
                fputcsv($out, [$r['date'], $r['employee_name'], $r['amount'], $r['reason'], $r['status'], $r['balance']]);
            }
            fclose($out);
            exit;
        }

        /* ── List advances (filterable by employee / month) ─────── */
        case 'get_advances': {
            require_perm('view');

            $employee_id  = (int)($_GET['employee_id']  ?? 0);
            $deduct_year  = (int)($_GET['deduct_year']  ?? 0);
            $deduct_month = (int)($_GET['deduct_month'] ?? 0);
            $status_filter = trim($_GET['status'] ?? '');

            $cond   = '1=1';
            $params = [];

            if ($employee_id) {
                $cond .= ' AND sa.employee_id = ?';
                $params[] = $employee_id;
            }
            if ($deduct_year) {
                $cond .= ' AND sa.deduct_year = ?';
                $params[] = $deduct_year;
            }
            if ($deduct_month >= 1 && $deduct_month <= 12) {
                $cond .= ' AND sa.deduct_month = ?';
                $params[] = $deduct_month;
            }
            if (in_array($status_filter, ['pending', 'deducted'], true)) {
                $cond .= ' AND sa.status = ?';
                $params[] = $status_filter;
            }

            $stmt = db()->prepare("
                SELECT sa.*,
                       e.full_name, e.emp_code, e.designation
                FROM salary_advances sa
                JOIN employees e ON e.id = sa.employee_id
                WHERE $cond
                ORDER BY sa.given_date DESC, sa.id DESC
            ");
            $stmt->execute($params);
            json_response(['success' => true, 'data' => $stmt->fetchAll()]);
            break;
        }

        /* ── Add advance ─────────────────────────────────────────── */
        case 'add_advance': {
            require_perm('create');

            $employee_id  = (int)($_POST['employee_id']  ?? 0);
            $given_date   = trim($_POST['given_date']    ?? '');
            $amount       = max(0, (float)($_POST['amount']       ?? 0));
            $deduct_year  = (int)($_POST['deduct_year']  ?? 0);
            $deduct_month = (int)($_POST['deduct_month'] ?? 0);
            $note         = trim($_POST['note']          ?? '');

            if (!$employee_id)
                json_response(['success' => false, 'error' => 'Employee is required'], 422);
            if (!$given_date || !DateTime::createFromFormat('Y-m-d', $given_date))
                json_response(['success' => false, 'error' => 'Invalid given date format'], 422);
            if ($amount <= 0)
                json_response(['success' => false, 'error' => 'Amount must be greater than zero'], 422);
            if (!$deduct_year || $deduct_month < 1 || $deduct_month > 12)
                json_response(['success' => false, 'error' => 'Invalid deduction year/month'], 422);
            // FIX: Year range guard
            if (!valid_salary_year($deduct_year))
                json_response(['success' => false, 'error' => 'Year out of valid range (2000–2100)'], 422);

            $chk = db()->prepare('SELECT id, full_name FROM employees WHERE id = ?');
            $chk->execute([$employee_id]);
            $emp = $chk->fetch();
            if (!$emp)
                json_response(['success' => false, 'error' => 'Employee not found'], 404);

            // FIX: Prevent adding advance to an already-saved/approved month
            $monthChk = db()->prepare(
                'SELECT status FROM salary_months
                 WHERE employee_id = ? AND sal_year = ? AND sal_month = ?'
            );
            $monthChk->execute([$employee_id, $deduct_year, $deduct_month]);
            $mStatus = $monthChk->fetchColumn();
            if ($mStatus && $mStatus !== 'draft') {
                json_response(['success' => false, 'error' =>
                    'The selected deduction month is already ' . $mStatus .
                    '. Unlock the month first before adding an advance.'], 422);
            }

            db()->prepare(
                'INSERT INTO salary_advances
                     (employee_id, given_date, amount, deduct_year, deduct_month, note, status, created_by)
                 VALUES (?,?,?,?,?,?,?,?)'
            )->execute([
                $employee_id, $given_date, $amount,
                $deduct_year, $deduct_month, $note ?: null,
                'pending', $_SESSION['user_id']
            ]);

            $new_id = (int)db()->lastInsertId();

            log_activity('salary', 'add_advance',
                "Advance " . number_format($amount, 2) .
                " added — Employee #{$employee_id}, deduct {$deduct_month}/{$deduct_year}",
                $employee_id);

            json_response(['success' => true, 'id' => $new_id]);
            break;
        }

        /* ── Delete advance (pending only) ──────────────────────── */
        case 'delete_advance': {
            require_perm('delete');

            $id = (int)($_POST['id'] ?? 0);
            if (!$id)
                json_response(['success' => false, 'error' => 'Missing advance id'], 422);

            $stmt = db()->prepare('SELECT * FROM salary_advances WHERE id = ?');
            $stmt->execute([$id]);
            $adv = $stmt->fetch();
            if (!$adv)
                json_response(['success' => false, 'error' => 'Advance not found'], 404);
            if ($adv['status'] === 'deducted')
                json_response(['success' => false, 'error' => 'Deducted advances cannot be deleted.'], 422);

            db()->prepare('DELETE FROM salary_advances WHERE id = ?')->execute([$id]);

            log_activity('salary', 'delete_advance',
                "Advance #{$id} deleted — Employee #{$adv['employee_id']}",
                $adv['employee_id']);

            json_response(['success' => true]);
            break;
        }

        /* ── Change deduction month (pending only) ───────────────── */
        case 'change_deduct_month': {
            require_perm('edit');

            $id           = (int)($_POST['id']           ?? 0);
            $deduct_year  = (int)($_POST['deduct_year']  ?? 0);
            $deduct_month = (int)($_POST['deduct_month'] ?? 0);

            if (!$id)
                json_response(['success' => false, 'error' => 'Missing advance id'], 422);
            if (!$deduct_year || $deduct_month < 1 || $deduct_month > 12)
                json_response(['success' => false, 'error' => 'Invalid deduction year/month'], 422);
            // FIX: Year range guard
            if (!valid_salary_year($deduct_year))
                json_response(['success' => false, 'error' => 'Year out of valid range (2000–2100)'], 422);

            $stmt = db()->prepare('SELECT * FROM salary_advances WHERE id = ?');
            $stmt->execute([$id]);
            $adv = $stmt->fetch();
            if (!$adv)
                json_response(['success' => false, 'error' => 'Advance not found'], 404);
            if ($adv['status'] === 'deducted')
                json_response(['success' => false, 'error' => 'Deducted advances cannot be changed.'], 422);

            // FIX: Prevent reassigning to an already-saved/approved month
            $monthChk = db()->prepare(
                'SELECT status FROM salary_months
                 WHERE employee_id = ? AND sal_year = ? AND sal_month = ?'
            );
            $monthChk->execute([$adv['employee_id'], $deduct_year, $deduct_month]);
            $mStatus = $monthChk->fetchColumn();
            if ($mStatus && $mStatus !== 'draft') {
                json_response(['success' => false, 'error' =>
                    'Cannot move advance to a month that is already ' . $mStatus . '.'], 422);
            }

            db()->prepare(
                'UPDATE salary_advances SET deduct_year = ?, deduct_month = ? WHERE id = ?'
            )->execute([$deduct_year, $deduct_month, $id]);

            log_activity('salary', 'change_deduct_month',
                "Advance #{$id} deduction month changed to {$deduct_month}/{$deduct_year}",
                $adv['employee_id']);

            json_response(['success' => true]);
            break;
        }

        default:
            json_response(['success' => false, 'error' => 'Unknown action'], 400);
    }
} catch (Throwable $e) {
    error_log('ajax_salary error: ' . $e->getMessage());
    json_response(['success' => false, 'error' => 'Server error.'], 500);
}
