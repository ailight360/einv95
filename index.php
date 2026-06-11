<?php
require_once 'includes/config.php';
require_once 'includes/header.php';
include_layout_header('Dashboard', 'dashboard');

$today     = date('Y-m-d');
$yesterday = date('Y-m-d', strtotime('-1 day'));
$monthStart= date('Y-m-01');
$monthEnd  = date('Y-m-t');

// ── Module states — used to gate both DB queries and UI buttons (B6 fix) ──
$_modMap = require 'includes/module_map.php';
$_mod    = [];
foreach (array_keys($_modMap) as $_mk) {
    $_mod[$_mk] = is_module_enabled($_mk);
}

// ── Monthly Sales stats ───────────────────────────────────────
$ms = ['total_billed'=>0,'total_paid'=>0,'total_due'=>0,'invoice_count'=>0,'overdue_count'=>0];
$mr = 0.0;
$monthDue = 0.0;
if ($_mod['billing']) {
$monthlySales = db()->prepare("
    SELECT
        COALESCE(SUM(i.total), 0)                                                         AS total_billed,
        COALESCE(SUM(CASE WHEN i.status='paid'    THEN i.total ELSE 0 END), 0)            AS total_paid,
        COALESCE(SUM(CASE WHEN i.status IN('sent','partial','draft','overdue') THEN i.total ELSE 0 END), 0) AS total_due,
        COUNT(*)                                                                           AS invoice_count,
        COUNT(CASE WHEN i.status IN('sent','partial') AND i.due_date < ? THEN 1 END)      AS overdue_count
    FROM invoices i
    WHERE i.status != 'void'
      AND i.invoice_date BETWEEN ? AND ?
");
$monthlySales->execute([$today, $monthStart, $monthEnd]);
$ms = $monthlySales->fetch(PDO::FETCH_ASSOC);

// Payments received this month
$monthlyReceived = db()->prepare("
    SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.payment_date BETWEEN ? AND ?
");
$monthlyReceived->execute([$monthStart, $monthEnd]);
$mr = (float)$monthlyReceived->fetchColumn();
$monthDue = max(0, (float)$ms['total_billed'] - $mr);
}

// ── Stock available (product count — inventory module) ───────
$productCount = 0;
$prevProdQty  = 0.0;
$prevDelivQty = 0.0;
$monthInQty   = 0.0;
$monthOutQty  = 0.0;
$recentIn     = [];
$recentOut    = [];
$mi = ['qty' => 0];
$mo = ['qty' => 0];

if ($_mod['inventory']) {
    $productCount = db()->query("SELECT COUNT(*) FROM dropdown_values WHERE type='product'")->fetchColumn();
}

// ── Previous day production (stock in qty) ───────────────────
if ($_mod['stock_in']) {
    $prevDayIn = db()->prepare("
        SELECT COALESCE(SUM(i.qty), 0)
        FROM stock_in_items i
        JOIN stock_in s ON s.id = i.stock_in_id
        WHERE s.date = ?
    ");
    $prevDayIn->execute([$yesterday]);
    $prevProdQty = (float)$prevDayIn->fetchColumn();

    $recentIn = db()->query('
        SELECT s.id, s.date, s.shift, d.value AS mfg
        FROM stock_in s JOIN dropdown_values d ON s.mfg_id = d.id
        ORDER BY s.id DESC LIMIT 5
    ')->fetchAll();

    $monthStockIn = db()->prepare("
        SELECT COALESCE(SUM(i.qty), 0) FROM stock_in_items i
        JOIN stock_in s ON s.id = i.stock_in_id
        WHERE s.date BETWEEN ? AND ?
    ");
    $monthStockIn->execute([$monthStart, $monthEnd]);
    $monthInQty = (float)$monthStockIn->fetchColumn();
}

// ── Previous day delivery (stock out qty) ────────────────────
if ($_mod['stock_out']) {
    $prevDayOut = db()->prepare("
        SELECT COALESCE(SUM(i.qty), 0)
        FROM stock_out_items i
        JOIN stock_out s ON s.id = i.stock_out_id
        WHERE s.date = ?
    ");
    $prevDayOut->execute([$yesterday]);
    $prevDelivQty = (float)$prevDayOut->fetchColumn();

    $recentOut = db()->query('
        SELECT s.id, s.date, s.invoice, c.name AS company
        FROM stock_out s JOIN companies c ON s.company_id = c.id
        ORDER BY s.id DESC LIMIT 5
    ')->fetchAll();

    $monthStockOut = db()->prepare("
        SELECT COALESCE(SUM(i.qty), 0) FROM stock_out_items i
        JOIN stock_out s ON s.id = i.stock_out_id
        WHERE s.date BETWEEN ? AND ?
    ");
    $monthStockOut->execute([$monthStart, $monthEnd]);
    $monthOutQty = (float)$monthStockOut->fetchColumn();
}

// ── Monthly material IN / OUT (total qty) ─────────────────────
if ($_mod['material']) {
    $matIn = db()->prepare("
        SELECT COALESCE(SUM(total_qty), 0) AS qty
        FROM material_records
        WHERE transaction = 'in' AND date BETWEEN ? AND ?
    ");
    $matIn->execute([$monthStart, $monthEnd]);
    $mi = $matIn->fetch(PDO::FETCH_ASSOC);

    $matOut = db()->prepare("
        SELECT COALESCE(SUM(total_qty), 0) AS qty
        FROM material_records
        WHERE transaction = 'out' AND date BETWEEN ? AND ?
    ");
    $matOut->execute([$monthStart, $monthEnd]);
    $mo = $matOut->fetch(PDO::FETCH_ASSOC);
}

// ── Recent activity log ───────────────────────────────────────
$recentLog = [];
if ($_mod['activity_log']) {
    $recentLog = db()->query("
        SELECT al.*, u.full_name
        FROM activity_log al
        LEFT JOIN users u ON al.user_id = u.id
        ORDER BY al.created_at DESC
        LIMIT 6
    ")->fetchAll(PDO::FETCH_ASSOC);
}

$monthName = date('F Y');

// ── Expenses this month ───────────────────────────────────────
$expThisMonth = 0.0;
if ($_mod['expense']) {
    $_expStmt = db()->prepare("SELECT COALESCE(SUM(total),0) FROM expenses WHERE status != 'void' AND expense_date BETWEEN ? AND ?");
    $_expStmt->execute([$monthStart, $monthEnd]);
    $expThisMonth = (float)$_expStmt->fetchColumn();
}

// ── Salary dashboard stats ───────────────────────────────────
$salActiveEmp    = 0;
$salPendingAdv   = 0;
$salPayroll      = ['total_net' => 0, 'processed_count' => 0];
$salNotProcessed = 0;
if ($_mod['salary']) {
    $salActiveEmp  = (int)db()->query("SELECT COUNT(*) FROM employees WHERE is_active=1")->fetchColumn();
    $salPendingAdv = (int)db()->query("SELECT COUNT(*) FROM salary_advances WHERE status='pending'")->fetchColumn();

    $_salPayroll = db()->prepare("
        SELECT COALESCE(SUM(net_pay),0) AS total_net,
               COUNT(*) AS processed_count
        FROM salary_months
        WHERE sal_year=? AND sal_month=? AND status IN('processed','paid')
    ");
    $_salPayroll->execute([(int)date('Y'), (int)date('n')]);
    $salPayroll = $_salPayroll->fetch(PDO::FETCH_ASSOC);
    $salNotProcessed = max(0, $salActiveEmp - (int)$salPayroll['processed_count']);
}

// ── Action badge colours for activity log ────────────────────
function action_badge_class(string $action): string {
    return match($action) {
        'create', 'add_dropdown', 'add_company', 'add_group' => 'badge-green',
        'edit', 'update', 'edit_group', 'edit_company'       => 'badge-orange',
        'delete', 'delete_group', 'delete_company'           => 'badge-red',
        'login'                                               => 'badge-blue',
        'logout'                                              => 'badge-gray',
        default                                               => 'badge-gray',
    };
}
function module_icon(string $module): string {
    return match($module) {
        'stock_in'     => '<svg class="icon icon-package icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-package"></use></svg>',
        'stock_out'    => '<svg class="icon icon-truck icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-truck"></use></svg>',
        'billing'      => '<svg class="icon icon-receipt icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-receipt"></use></svg>',
        'material'     => '<svg class="icon icon-grid icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-grid"></use></svg>',
        'settings'     => '<svg class="icon icon-settings icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-settings"></use></svg>',
        'users'        => '<svg class="icon icon-user icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-user"></use></svg>',
        'quotation'    => '<svg class="icon icon-clipboard icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-clipboard"></use></svg>',
        'work_order'   => '<svg class="icon icon-tool icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-tool"></use></svg>',
        'salary'       => '<svg class="icon icon-users icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-users"></use></svg>',
        'auth'         => '🔑',
        default        => '📝',
    };
}
?>

<!-- ══════════════════════════════════════════════════
     SECTION 1 — Financial Stats
═══════════════════════════════════════════════════ -->

<div class="stats-row" style="margin-bottom:30px">

  <!-- Monthly Total Sales -->
  <div class="stat-card stat-card--blue">
    <div class="stat-icon"><svg class="icon icon-receipt icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-receipt"></use></svg></div>
    <div class="stat-label">Monthly Sales</div>
    <div class="stat-value">&#2547;<?= number_format((float)$ms['total_billed'], 0) ?></div>
    <div class="stat-sub"><?= (int)$ms['invoice_count'] ?> invoice<?= $ms['invoice_count'] != 1 ? 's' : '' ?></div>
  </div>

  <!-- Monthly Received -->
  <div class="stat-card stat-card--green">
    <div class="stat-icon"><svg class="icon icon-check-circle icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-check-circle"></use></svg></div>
    <div class="stat-label">Received</div>
    <div class="stat-value">&#2547;<?= number_format($mr, 0) ?></div>
    <div class="stat-sub">Payments collected</div>
  </div>

  <!-- Monthly Due -->
  <div class="stat-card <?= $monthDue > 0 ? 'stat-card--red' : 'stat-card--green' ?>">
    <div class="stat-icon"><?= $monthDue > 0 ? '<svg class="icon icon-alert-triangle icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-alert-triangle"></use></svg>' : '<svg class="icon icon-check-circle icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-check-circle"></use></svg>' ?></div>
    <div class="stat-label">Due / Unpaid</div>
    <div class="stat-value">&#2547;<?= number_format($monthDue, 0) ?></div>
    <div class="stat-sub">
      <?php if ((int)$ms['overdue_count'] > 0): ?>
        <span class="c-danger"><?= (int)$ms['overdue_count'] ?> overdue</span>
      <?php else: ?>
        overdue invoices
      <?php endif; ?>
    </div>
  </div>
  
   <!-- Products in catalogue -->
  <div class="stat-card stat-card--indigo">
    <div class="stat-icon"><svg class="icon icon-clipboard icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-clipboard"></use></svg></div>
    <div class="stat-label">Products Available</div>
    <div class="stat-value"><?= number_format((int)$productCount) ?></div>
    <div class="stat-sub"><a href="modules/inventory/index.php" style="color:inherit;text-decoration:underline;text-underline-offset:2px">View inventory →</a></div>
  </div>

  <!-- Prev day production -->
  <div class="stat-card <?= $prevProdQty > 0 ? 'stat-card--teal' : 'stat-card--muted' ?>">
    <div class="stat-icon"><svg class="icon icon-building icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-building"></use></svg></div>
    <div class="stat-label">Yesterday Production</div>
    <div class="stat-value"><?= number_format($prevProdQty, 0) ?></div>
    <div class="stat-sub"><?= htmlspecialchars($yesterday) ?> · Stock In qty</div>
  </div>

  <!-- Prev day delivery -->
  <div class="stat-card <?= $prevDelivQty > 0 ? 'stat-card--orange' : 'stat-card--muted' ?>">
    <div class="stat-icon"><svg class="icon icon-truck icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-truck"></use></svg></div>
    <div class="stat-label">Yesterday Delivery</div>
    <div class="stat-value"><?= number_format($prevDelivQty, 0) ?></div>
    <div class="stat-sub"><?= htmlspecialchars($yesterday) ?> · Stock Out qty</div>
  </div>

  <!-- Monthly stock in -->
  <div class="stat-card stat-card--teal">
    <div class="stat-icon"><svg class="icon icon-arrow-up icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-arrow-up"></use></svg></div>
    <div class="stat-label">Monthly Stock In</div>
    <div class="stat-value"><?= number_format($monthInQty, 0) ?></div>
    <div class="stat-sub"><?= $monthName ?> total qty</div>
  </div>

  <!-- Monthly stock out -->
  <div class="stat-card stat-card--orange">
    <div class="stat-icon"><svg class="icon icon-arrow-down icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-arrow-down"></use></svg></div>
    <div class="stat-label">Monthly Stock Out</div>
    <div class="stat-value"><?= number_format($monthOutQty, 0) ?></div>
    <div class="stat-sub"><?= $monthName ?> total qty</div>
  </div>

  <!-- Material IN -->
  <div class="stat-card stat-card--purple">
    <div class="stat-icon"><svg class="icon icon-inbox icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-inbox"></use></svg></div>
    <div class="stat-label">Material In</div>
    <div class="stat-value"><?= number_format((float)$mi['qty'], 2) ?></div>
    <div class="stat-sub">qty received <?= $monthName ?></div>
  </div>

  <!-- Material OUT -->
  <div class="stat-card stat-card--pink">
    <div class="stat-icon"><svg class="icon icon-send icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-send"></use></svg></div>
    <div class="stat-label">Material Out</div>
    <div class="stat-value"><?= number_format((float)$mo['qty'], 2) ?></div>
    <div class="stat-sub">qty issued <?= $monthName ?></div>
  </div>

  <!-- Expenses this month -->
  <div class="stat-card stat-card--red">
    <div class="stat-icon"><svg class="icon icon-receipt icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-receipt"></use></svg></div>
    <div class="stat-label">Expenses</div>
    <div class="stat-value">&#2547;<?= number_format($expThisMonth, 0) ?></div>
    <div class="stat-sub"><?= $monthName ?> total</div>
  </div>
  <!-- Active Employees -->
  <div class="stat-card stat-card--teal">
    <div class="stat-icon"><svg class="icon icon-users icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-users"></use></svg></div>
    <div class="stat-label">Employees</div>
    <div class="stat-value"><?= $salActiveEmp ?></div>
    <div class="stat-sub">
      <?php if ($salPendingAdv > 0): ?>
        <span class="c-danger"><?= $salPendingAdv ?> pending advance<?= $salPendingAdv !== 1 ? 's' : '' ?></span>
      <?php else: ?>
        <a href="modules/salary/employees.php" style="color:inherit;text-decoration:underline;text-underline-offset:2px">View employees →</a>
      <?php endif; ?>
    </div>
  </div>

  <!-- This Month Payroll -->
  <div class="stat-card stat-card--purple">
    <div class="stat-icon"><svg class="icon icon-credit-card icon-20 icon-sw-175" viewBox="0 0 24 24"><use href="assets/icons/icons.svg#icon-credit-card"></use></svg></div>
    <div class="stat-label">Payroll · <?= date('M Y') ?></div>
    <div class="stat-value">&#2547;<?= number_format((float)$salPayroll['total_net'], 0) ?></div>
    <div class="stat-sub">
      <?php if ($salNotProcessed > 0): ?>
        <span class="c-danger"><?= $salNotProcessed ?> not yet processed</span>
      <?php else: ?>
        All employees processed
      <?php endif; ?>
    </div>
  </div>

</div>

<!-- ══════════════════════════════════════════════════
     QUICK ACTIONS
═══════════════════════════════════════════════════ -->
<div class="card" style="margin-bottom:20px">
  <div class="card-header"><span class="card-title">Quick Actions</span></div>
  <div style="display:flex;flex-wrap:wrap;gap:10px">
    <?php if ($_mod['stock_in']): ?>
    <a href="modules/stock_in/add.php"    class="btn btn-primary">+ New Stock In</a>
    <?php endif; ?>
    <?php if ($_mod['stock_out']): ?>
    <a href="modules/stock_out/add.php"   class="btn btn-primary">+ New Stock Out</a>
    <?php endif; ?>
    <?php if ($_mod['billing']): ?>
    <a href="modules/billing/index.php"   class="btn btn-primary">+ New Invoice</a>
    <?php endif; ?>
    <?php if ($_mod['expense']): ?>
    <a href="modules/expense/index.php"   class="btn btn-ghost">Expense Entry</a>
    <?php endif; ?>
    <?php if ($_mod['material']): ?>
    <a href="modules/material/index.php"  class="btn btn-ghost">Material Entry</a>
    <?php endif; ?>
    <?php if ($_mod['inventory']): ?>
    <a href="modules/inventory/index.php" class="btn btn-ghost">View Inventory</a>
    <?php endif; ?>
    <a href="modules/settings/index.php"  class="btn btn-ghost">Settings</a>
  </div>
</div>

<!-- ══════════════════════════════════════════════════
     MAIN GRID — recent tables + activity log
═══════════════════════════════════════════════════ -->
<div class="grid-2" style="margin-bottom:20px">

  <!-- Recent Stock In -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">Recent Stock In</span>
      <a href="modules/stock_in/index.php" class="btn btn-ghost btn-sm">View All</a>
    </div>
    <?php if ($recentIn): ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>#</th><th>Date</th><th>Shift</th><th>MFG</th></tr></thead>
        <tbody>
          <?php foreach ($recentIn as $r): ?>
          <tr>
            <td><span class="badge badge-gray"><?= (int)$r['id'] ?></span></td>
            <td><?= htmlspecialchars($r['date']) ?></td>
            <td><span class="badge <?= $r['shift']==='day'?'badge-orange':'badge-blue' ?>"><?= ucfirst($r['shift']) ?></span></td>
            <td><?= sanitize($r['mfg']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
      <div class="empty-state"><p>No stock in records yet.</p></div>
    <?php endif; ?>
  </div>

  <!-- Recent Stock Out -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">Recent Stock Out</span>
      <a href="modules/stock_out/index.php" class="btn btn-ghost btn-sm">View All</a>
    </div>
    <?php if ($recentOut): ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>#</th><th>Date</th><th>Invoice</th><th>Company</th></tr></thead>
        <tbody>
          <?php foreach ($recentOut as $r): ?>
          <tr>
            <td><span class="badge badge-gray"><?= (int)$r['id'] ?></span></td>
            <td><?= htmlspecialchars($r['date']) ?></td>
            <td><span class="badge badge-green"><?= sanitize($r['invoice'] ?? '—') ?></span></td>
            <td><?= sanitize($r['company']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
      <div class="empty-state"><p>No stock out records yet.</p></div>
    <?php endif; ?>
  </div>

</div>

<!-- ══════════════════════════════════════════════════
     ACTIVITY LOG (recent 6)
═══════════════════════════════════════════════════ -->
<div class="card">
  <div class="card-header">
    <span class="card-title">🕐 Recent Activity</span>
    <?php if (is_admin()): ?>
      <a href="modules/activity_log/index.php" class="btn btn-ghost btn-sm">Full Log</a>
    <?php endif; ?>
  </div>
  <?php if ($recentLog): ?>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>Time</th>
          <th>User</th>
          <th>Module</th>
          <th>Action</th>
          <th>Detail</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($recentLog as $log): ?>
        <tr>
          <td style="white-space:nowrap;color:var(--text-3);font-size:11px">
            <?= htmlspecialchars(date('d M H:i', strtotime($log['created_at']))) ?>
          </td>
          <td>
            <span style="font-size:12px;font-weight:500">
              <?= htmlspecialchars($log['full_name'] ?: $log['username']) ?>
            </span>
          </td>
          <td>
            <span class="fs-11">
              <?= module_icon($log['module']) ?>
              <?= htmlspecialchars(ucfirst(str_replace('_',' ',$log['module']))) ?>
            </span>
          </td>
          <td>
            <span class="badge <?= action_badge_class($log['action']) ?>" style="font-size:10px">
              <?= htmlspecialchars($log['action']) ?>
            </span>
          </td>
          <td style="font-size:12px;color:var(--text-2);max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
            <?= htmlspecialchars($log['detail']) ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
    <div class="empty-state"><p>No activity recorded yet.</p></div>
  <?php endif; ?>
</div>

<?php
require_once 'includes/footer.php';
include_layout_footer();
?>
