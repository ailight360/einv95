# einv ERP Redesign — Phase 6: Dashboard
**Status: ⬜ NOT STARTED**
**Estimated session time: 1 chat session**
**Prerequisite: Phase 2 (page-toolbar), Phase 4 (table standards)**

---

## 🎯 Goal
Full redesign of `index.php` (dashboard). 8-card KPI row + 2-column panel layout with 6 mini-panels. All data visible at 1080p with zero scrolling. Module-aware panels (hide if module disabled). Single `ajax_dashboard.php` endpoint for all data.

## 📂 Files to Change
| File | Change |
|------|--------|
| `index.php` | Complete redesign — 2-column layout, 8 KPI cards, 6 panels |
| `ajax_dashboard.php` (NEW) | Single endpoint returning all dashboard data as JSON |
| `assets/css/app.css` | `.kpi-row`, `.dashboard-grid`, `.mini-table`, `.db-panel` components |

---

## ✅ Checklist

### 6.1 — `ajax_dashboard.php` (NEW)
Single endpoint, returns all dashboard data:
```php
<?php
require 'includes/auth.php';
header('Content-Type: application/json');

$period = $_POST['period'] ?? 'month'; // today | week | month

$data = [];

// KPI — Billing
$data['billed']    = $pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM invoices WHERE ...")->fetchColumn();
$data['collected'] = $pdo->query("SELECT COALESCE(SUM(paid_amount),0) FROM invoices WHERE ...")->fetchColumn();
$data['outstanding']= $data['billed'] - $data['collected'];
$data['inv_count'] = ...;
$data['overdue_count'] = ...;

// KPI — Stock
$data['grn_qty']   = ...;
$data['dc_qty']    = ...;
$data['open_wo']   = ...;

// Panels
$data['outstanding_invoices'] = $pdo->query("SELECT party_name, inv_no, total_amount, due_date, status FROM invoices WHERE status NOT IN ('paid','void') ORDER BY due_date ASC LIMIT 8")->fetchAll();
$data['active_work_orders']   = $pdo->query("SELECT wo_no, customer, due_date, status, progress FROM work_orders WHERE status NOT IN ('delivered','cancelled') LIMIT 6")->fetchAll();
$data['inventory_alerts']     = $pdo->query("SELECT name, net_qty, unit FROM vw_inventory WHERE net_qty < 0 LIMIT 5")->fetchAll();
$data['expense_summary']      = $pdo->query("SELECT category, SUM(amount) as total FROM expenses WHERE MONTH(date)=MONTH(NOW()) GROUP BY category ORDER BY total DESC LIMIT 5")->fetchAll();
$data['hr_snapshot']          = ['active_employees'=>..., 'pending_advances'=>..., 'salary_month_status'=>...];
$data['recent_activity']      = $pdo->query("SELECT user, action, module, created_at FROM activity_log ORDER BY id DESC LIMIT 6")->fetchAll();

echo json_encode($data);
```

### 6.2 — Dashboard HTML Structure (`index.php`)

```php
<?php
$page_title = 'Dashboard';
$breadcrumb_group = '';
$breadcrumb_page = 'Dashboard';
require 'includes/header.php';
?>

<div class="page-toolbar">
  <nav class="breadcrumb"><span aria-current="page">Dashboard</span></nav>
  <h2 class="page-title">Dashboard</h2>
  <div class="page-actions">
    <div class="btn-group period-picker">
      <button class="btn btn-sm btn-ghost active" data-period="today">Today</button>
      <button class="btn btn-sm btn-ghost" data-period="week">This Week</button>
      <button class="btn btn-sm btn-ghost" data-period="month">This Month</button>
    </div>
  </div>
</div>

<div class="page-content">
  <!-- KPI Row -->
  <div class="kpi-row" id="kpiRow">
    <!-- 8 cards injected by JS -->
  </div>

  <!-- 2-column dashboard grid -->
  <div class="dashboard-grid">
    <!-- Column A (55%) -->
    <div class="db-col-a">
      <div class="db-panel" id="panelOutstandingInv">
        <div class="db-panel-header">Outstanding Invoices <a href="modules/billing/index.php?status=overdue" class="db-panel-link">View all →</a></div>
        <div class="db-panel-body"><!-- mini table --></div>
      </div>
      <div class="db-panel" id="panelWorkOrders">
        <div class="db-panel-header">Active Work Orders <a href="modules/work_order/index.php" class="db-panel-link">View all →</a></div>
        <div class="db-panel-body"><!-- mini table with progress bar --></div>
      </div>
      <div class="db-panel" id="panelRecentStock">
        <div class="db-panel-header">
          <div class="tab-group">
            <button class="tab-btn active" data-tab="grn">GRN</button>
            <button class="tab-btn" data-tab="dc">Delivery</button>
          </div>
        </div>
        <div class="db-panel-body"><!-- tabbed mini table --></div>
      </div>
    </div>

    <!-- Column B (45%) -->
    <div class="db-col-b">
      <div class="db-panel" id="panelActivity">
        <div class="db-panel-header">Recent Activity</div>
        <div class="db-panel-body"><!-- activity list --></div>
      </div>
      <div class="db-panel" id="panelInventoryAlerts">
        <div class="db-panel-header">Inventory Alerts</div>
        <div class="db-panel-body"><!-- negative stock list --></div>
      </div>
      <div class="db-panel" id="panelExpenses">
        <div class="db-panel-header">Expense Summary</div>
        <div class="db-panel-body"><!-- top 5 categories --></div>
      </div>
      <div class="db-panel" id="panelHR">
        <div class="db-panel-header">HR Snapshot</div>
        <div class="db-panel-body"><!-- employee counts, advances, salary status --></div>
      </div>
    </div>
  </div>
</div>

<?php require 'includes/footer.php'; ?>
```

### 6.3 — KPI Row CSS + JS

In `app.css`:
```css
.kpi-row { display: grid; grid-template-columns: repeat(8, 1fr); gap: 10px; margin-bottom: 12px; }
.kpi-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 10px 14px; border-left: 3px solid var(--accent); }
.kpi-card .kpi-label { font-size: 10px; font-weight: 600; color: var(--text-3); text-transform: uppercase; letter-spacing: 0.04em; }
.kpi-card .kpi-value { font-size: 20px; font-weight: 700; font-family: 'IBM Plex Mono', monospace; margin-top: 2px; }
.kpi-card .kpi-sub   { font-size: 11px; color: var(--text-3); margin-top: 1px; }
/* Per-card accent colors */
.kpi-card.kpi-blue   { border-left-color: var(--accent); }
.kpi-card.kpi-green  { border-left-color: var(--success); }
.kpi-card.kpi-red    { border-left-color: var(--danger); }
.kpi-card.kpi-teal   { border-left-color: var(--info); }
.kpi-card.kpi-orange { border-left-color: var(--warning); }
.kpi-card.kpi-indigo { border-left-color: #6366f1; }
.kpi-card.kpi-purple { border-left-color: #8b5cf6; }
.kpi-card.kpi-gray   { border-left-color: var(--text-3); }
```

JS renders 8 KPI cards from dashboard data:
```javascript
const KPI_CONFIG = [
  { key: 'billed',      label: 'Month Billed',  color: 'blue',   format: 'currency' },
  { key: 'collected',   label: 'Collected',     color: 'green',  format: 'currency' },
  { key: 'outstanding', label: 'Outstanding',   color: 'red',    format: 'currency' },
  { key: 'inv_count',   label: 'Invoices',      color: 'teal',   format: 'number'   },
  { key: 'overdue_count',label:'Overdue',        color: 'orange', format: 'number'   },
  { key: 'grn_qty',     label: 'GRN Qty (KG)',  color: 'indigo', format: 'number'   },
  { key: 'dc_qty',      label: 'DC Qty (KG)',   color: 'purple', format: 'number'   },
  { key: 'open_wo',     label: 'Open WOs',      color: 'gray',   format: 'number'   },
];
```

### 6.4 — Dashboard Grid CSS

```css
.dashboard-grid { display: grid; grid-template-columns: 55fr 45fr; gap: 10px; }
.db-col-a, .db-col-b { display: flex; flex-direction: column; gap: 10px; }
.db-panel { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; }
.db-panel-header { padding: 8px 14px; font-size: 12.5px; font-weight: 600; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
.db-panel-link { font-size: 11px; font-weight: 400; color: var(--accent); text-decoration: none; }
.db-panel-body { overflow: hidden; }
.db-panel .data-table th { background: var(--surface-2); }
```

### 6.5 — Module-Aware Panels
Dashboard panels check `$_mod` (existing module enable/disable system):
```php
// In ajax_dashboard.php
if (!empty($_mod['billing'])) { $data['outstanding_invoices'] = ...; }
if (!empty($_mod['work_order'])) { $data['active_work_orders'] = ...; }
```
JS hides panels where data key is absent.

### 6.6 — Period Picker
Period buttons (`Today` / `This Week` / `This Month`) POST `period` to `ajax_dashboard.php` and re-render all panels. Active button gets `.active` class.

### 6.7 — Progress Bar in Work Orders Panel
```css
.progress-bar-wrap { width: 80px; height: 4px; background: var(--surface-3); border-radius: 2px; overflow: hidden; }
.progress-bar-fill { height: 100%; background: var(--accent); border-radius: 2px; }
```

---

## 🧪 Test After Phase 6
- [ ] Dashboard loads all 8 KPI cards with correct data
- [ ] 2-column grid renders at correct 55/45 ratio
- [ ] All 6 panels visible without scrolling at 1080p
- [ ] Period picker (Today/Week/Month) reloads all panels correctly
- [ ] Outstanding invoices sorted by due date ascending
- [ ] Work orders show compact progress bar
- [ ] Inventory alerts: shows negative stock items or "✓ All stock positive" message
- [ ] HR snapshot shows active employee count and pending advances
- [ ] Disabled modules: their panels are hidden gracefully
- [ ] Dashboard uses single `ajax_dashboard.php` (not multiple AJAX calls)

## 📝 Handoff for Phase 7
Tell next chat:
> "Phase 6 complete. Dashboard fully redesigned: 8 KPI cards, 2-column panel layout, period picker, module-aware panels, all visible at 1080p without scrolling. Starting Phase 7: Reports/Ledgers (shared ledger partial, monthly salary, running balance, print CSS)."

---
*Part of erp_master-Plan.md → Sections 5, 19*
