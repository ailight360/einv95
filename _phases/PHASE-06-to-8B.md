# Phase 6 — Dashboard
**~50k tokens total | Files: index.php, app.css (append)**
**Prerequisite: Phase 2 complete + at least one 4x phase complete**

## Goal
Full redesign of the main dashboard: stat cards, mini charts, recent activity feed, quick-action buttons. New `ajax_dashboard.php` file handles all data. app.css gets dashboard component classes appended.

## Files to Change
| File | Strategy |
|------|----------|
| `index.php` | Full rewrite — stat cards + charts + feed layout |
| `ajax_dashboard.php` | NEW file — single endpoint for all dashboard data |
| `assets/css/app.css` | Append dashboard component CSS only |

---

## Checklist

### 6.1 — ajax_dashboard.php (NEW FILE)
```php
<?php
require 'includes/auth.php';
header('Content-Type: application/json');

$pdo = db();
$cid = $_SESSION['company_id'];
$action = $_POST['action'] ?? $_GET['action'] ?? '';

switch ($action) {

  case 'stats':
    // This month boundaries
    $m_start = date('Y-m-01');
    $m_end   = date('Y-m-t');

    // Revenue this month (paid + partial invoices)
    $rev = $pdo->prepare("SELECT COALESCE(SUM(total_amount),0) FROM invoices
      WHERE company_id=? AND inv_date BETWEEN ? AND ? AND status IN ('paid','partial')");
    $rev->execute([$cid, $m_start, $m_end]);
    $revenue = (float)$rev->fetchColumn();

    // Outstanding (sent invoices only)
    $out = $pdo->prepare("SELECT COALESCE(SUM(total_amount - paid_amount),0) FROM invoices
      WHERE company_id=? AND status IN ('sent','partial')");
    $out->execute([$cid]);
    $outstanding = (float)$out->fetchColumn();

    // Expenses this month
    $exp = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses
      WHERE company_id=? AND exp_date BETWEEN ? AND ?");
    $exp->execute([$cid, $m_start, $m_end]);
    $expenses = (float)$exp->fetchColumn();

    // Open work orders
    $wo = $pdo->prepare("SELECT COUNT(*) FROM work_orders
      WHERE company_id=? AND status IN ('pending','in_progress')");
    $wo->execute([$cid]);
    $open_wo = (int)$wo->fetchColumn();

    // Overdue invoices
    $od = $pdo->prepare("SELECT COUNT(*) FROM invoices
      WHERE company_id=? AND due_date < CURDATE() AND status IN ('sent','partial')");
    $od->execute([$cid]);
    $overdue = (int)$od->fetchColumn();

    // Stock items low/out
    $st = $pdo->prepare("SELECT COUNT(*) FROM inventory
      WHERE company_id=? AND qty_available <= reorder_level");
    $st->execute([$cid]);
    $low_stock = (int)$st->fetchColumn();

    echo json_encode(compact('revenue','outstanding','expenses','open_wo','overdue','low_stock'));
    break;

  case 'revenue_chart':
    // Last 6 months revenue
    $rows = $pdo->prepare("
      SELECT DATE_FORMAT(inv_date,'%b %Y') as month,
             DATE_FORMAT(inv_date,'%Y-%m') as sort_key,
             COALESCE(SUM(total_amount),0) as total
      FROM invoices
      WHERE company_id=? AND inv_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        AND status IN ('paid','partial','sent')
      GROUP BY sort_key, month
      ORDER BY sort_key ASC
    ");
    $rows->execute([$cid]);
    $chart = $rows->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($chart);
    break;

  case 'recent_activity':
    $rows = $pdo->prepare("
      SELECT action, module, description, created_at
      FROM activity_log
      WHERE company_id=?
      ORDER BY id DESC LIMIT 12
    ");
    $rows->execute([$cid]);
    echo json_encode($rows->fetchAll(PDO::FETCH_ASSOC));
    break;

  case 'recent_invoices':
    $rows = $pdo->prepare("
      SELECT id, inv_no, party_name, total_amount, status, inv_date
      FROM invoices
      WHERE company_id=?
      ORDER BY id DESC LIMIT 8
    ");
    $rows->execute([$cid]);
    echo json_encode($rows->fetchAll(PDO::FETCH_ASSOC));
    break;

  case 'pending_wo':
    $rows = $pdo->prepare("
      SELECT wo_no, party_name, description, qty_ordered, status, delivery_date
      FROM work_orders
      WHERE company_id=? AND status IN ('pending','in_progress')
      ORDER BY delivery_date ASC LIMIT 6
    ");
    $rows->execute([$cid]);
    echo json_encode($rows->fetchAll(PDO::FETCH_ASSOC));
    break;
}
```

### 6.2 — Dashboard CSS (append to app.css)
```css
/* ===================================================
   PHASE 6 — Dashboard Components
   =================================================== */

/* Stat cards grid */
.stat-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
  gap: 12px;
  padding: var(--content-pad);
}
.stat-card {
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  padding: 16px;
  display: flex; flex-direction: column; gap: 6px;
  transition: border-color var(--t);
}
.stat-card:hover { border-color: var(--border-2); }
.stat-card-label {
  font-size: var(--text-xs); font-weight: 600;
  text-transform: uppercase; letter-spacing: .06em;
  color: var(--text-3);
}
.stat-card-value {
  font-size: 22px; font-weight: 700;
  color: var(--text-1); line-height: 1.1;
  font-family: var(--font-mono);
}
.stat-card-sub {
  font-size: var(--text-xs); color: var(--text-3);
}
.stat-card-icon {
  width: 32px; height: 32px; border-radius: var(--radius);
  display: flex; align-items: center; justify-content: center;
  margin-bottom: 4px;
}
.stat-card.accent  .stat-card-icon { background: var(--accent-subtle); color: var(--accent); }
.stat-card.success .stat-card-icon { background: var(--success-subtle); color: var(--success); }
.stat-card.warning .stat-card-icon { background: var(--warning-subtle); color: var(--warning); }
.stat-card.danger  .stat-card-icon { background: var(--danger-subtle);  color: var(--danger); }

/* Dashboard two-col layout */
.dash-grid {
  display: grid;
  grid-template-columns: 1fr 320px;
  gap: 16px;
  padding: 0 var(--content-pad) var(--content-pad);
}
@media (max-width: 960px) { .dash-grid { grid-template-columns: 1fr; } }

/* Chart area */
.chart-card {
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  padding: 16px;
}
.chart-card-header {
  display: flex; align-items: center;
  margin-bottom: 12px;
}
.chart-card-title { font-size: 13px; font-weight: 600; }

/* Activity feed */
.activity-feed { display: flex; flex-direction: column; gap: 0; }
.activity-item {
  display: flex; gap: 10px; align-items: flex-start;
  padding: 8px 0;
  border-bottom: 1px solid var(--border);
}
.activity-item:last-child { border-bottom: none; }
.activity-dot {
  width: 7px; height: 7px; border-radius: 50%;
  background: var(--accent); flex-shrink: 0; margin-top: 5px;
}
.activity-text { font-size: var(--text-sm); color: var(--text-2); line-height: 1.4; }
.activity-time { font-size: var(--text-xs); color: var(--text-3); white-space: nowrap; margin-left: auto; }

/* Quick actions */
.quick-actions {
  display: flex; flex-wrap: wrap; gap: 8px;
  padding: 0 var(--content-pad) 12px;
}
.quick-action-btn {
  display: flex; align-items: center; gap: 6px;
  padding: 7px 12px;
  background: var(--surface-2);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  color: var(--text-2); font-size: var(--text-sm);
  cursor: pointer; transition: all var(--t-fast);
  text-decoration: none;
}
.quick-action-btn:hover {
  background: var(--surface-3); color: var(--text-1);
  border-color: var(--border-2);
}
```

### 6.3 — index.php Full Rewrite
```php
<?php
$active_module = 'dashboard';
require 'includes/header.php';
?>

<div class="page-toolbar">
  <div class="toolbar-row">
    <h2 class="page-title">Dashboard</h2>
    <div class="page-actions">
      <span id="dashDate" style="font-size:var(--text-sm);color:var(--text-3)"></span>
    </div>
  </div>
</div>

<!-- Stat Cards -->
<div class="stat-grid" id="statGrid">
  <?php foreach ([
    ['label'=>'Revenue (Month)',  'id'=>'statRevenue',     'icon'=>'icon-dollar',     'class'=>'accent'],
    ['label'=>'Outstanding',      'id'=>'statOutstanding', 'icon'=>'icon-clock',      'class'=>'warning'],
    ['label'=>'Expenses (Month)', 'id'=>'statExpenses',    'icon'=>'icon-credit-card','class'=>'danger'],
    ['label'=>'Open Work Orders', 'id'=>'statWO',          'icon'=>'icon-clipboard',  'class'=>'success'],
    ['label'=>'Overdue Invoices', 'id'=>'statOverdue',     'icon'=>'icon-alert',      'class'=>'danger'],
    ['label'=>'Low Stock Items',  'id'=>'statStock',       'icon'=>'icon-layers',     'class'=>'warning'],
  ] as $c): ?>
  <div class="stat-card <?= $c['class'] ?>">
    <div class="stat-card-icon">
      <svg class="nav-icon"><use href="#<?= $c['icon'] ?>"/></svg>
    </div>
    <div class="stat-card-label"><?= $c['label'] ?></div>
    <div class="stat-card-value" id="<?= $c['id'] ?>">—</div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Quick Actions -->
<div class="quick-actions">
  <?php foreach ([
    ['label'=>'New Invoice',    'url'=>'modules/billing/index.php',           'icon'=>'icon-receipt'],
    ['label'=>'New Quotation',  'url'=>'modules/quotation/index.php',         'icon'=>'icon-file-text'],
    ['label'=>'New Work Order', 'url'=>'modules/work_order/index.php',        'icon'=>'icon-clipboard'],
    ['label'=>'New GRN',        'url'=>'modules/stock_in/add.php',            'icon'=>'icon-arrow-down'],
    ['label'=>'Log Expense',    'url'=>'modules/expense/index.php',           'icon'=>'icon-credit-card'],
    ['label'=>'View Ledger',    'url'=>'modules/billing/statement.php',       'icon'=>'icon-book'],
  ] as $a): ?>
  <a href="<?= $a['url'] ?>" class="quick-action-btn">
    <svg class="nav-icon"><use href="#<?= $a['icon'] ?>"/></svg>
    <?= $a['label'] ?>
  </a>
  <?php endforeach; ?>
</div>

<!-- Main Grid -->
<div class="dash-grid">
  <!-- Revenue chart -->
  <div>
    <div class="chart-card" style="margin-bottom:16px">
      <div class="chart-card-header">
        <span class="chart-card-title">Revenue — Last 6 Months</span>
      </div>
      <canvas id="revenueChart" height="180"></canvas>
    </div>
    <!-- Recent Invoices table -->
    <div class="chart-card">
      <div class="chart-card-header">
        <span class="chart-card-title">Recent Invoices</span>
        <a href="modules/billing/index.php" class="btn btn-ghost btn-sm" style="margin-left:auto">View all</a>
      </div>
      <div class="table-shell">
        <table class="table table-dense" id="dashInvTable">
          <thead><tr>
            <th>Invoice</th><th>Party</th><th class="text-right">Amount</th><th>Status</th>
          </tr></thead>
          <tbody id="dashInvBody"></tbody>
        </table>
      </div>
    </div>
  </div>
  <!-- Right column: activity + pending WOs -->
  <div>
    <div class="chart-card" style="margin-bottom:16px">
      <div class="chart-card-header">
        <span class="chart-card-title">Recent Activity</span>
      </div>
      <div class="activity-feed" id="dashActivity"></div>
    </div>
    <div class="chart-card">
      <div class="chart-card-header">
        <span class="chart-card-title">Pending Work Orders</span>
        <a href="modules/work_order/index.php" class="btn btn-ghost btn-sm" style="margin-left:auto">View all</a>
      </div>
      <div id="dashWoList"></div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
document.getElementById('dashDate').textContent = new Date().toLocaleDateString('en-GB',{weekday:'long',year:'numeric',month:'long',day:'numeric'});

// Format number
const fmt = n => Number(n).toLocaleString('en-BD',{minimumFractionDigits:2,maximumFractionDigits:2});

// Load stats
fetch('ajax_dashboard.php?action=stats')
  .then(r=>r.json()).then(d=>{
    document.getElementById('statRevenue').textContent     = fmt(d.revenue);
    document.getElementById('statOutstanding').textContent = fmt(d.outstanding);
    document.getElementById('statExpenses').textContent    = fmt(d.expenses);
    document.getElementById('statWO').textContent          = d.open_wo;
    document.getElementById('statOverdue').textContent     = d.overdue;
    document.getElementById('statStock').textContent       = d.low_stock;
  });

// Revenue chart
fetch('ajax_dashboard.php?action=revenue_chart')
  .then(r=>r.json()).then(data=>{
    const ctx = document.getElementById('revenueChart').getContext('2d');
    new Chart(ctx, {
      type: 'bar',
      data: {
        labels: data.map(r=>r.month),
        datasets: [{
          label: 'Revenue',
          data: data.map(r=>r.total),
          backgroundColor: 'rgba(79,142,247,.25)',
          borderColor: '#4f8ef7',
          borderWidth: 1.5,
          borderRadius: 4,
        }]
      },
      options: {
        responsive: true,
        plugins: { legend: { display: false } },
        scales: {
          x: { grid: { color:'rgba(255,255,255,.04)' }, ticks: { color:'#9aa3b8', font:{size:11} } },
          y: { grid: { color:'rgba(255,255,255,.04)' }, ticks: { color:'#9aa3b8', font:{size:11}, callback: v=>'৳'+Number(v).toLocaleString() } }
        }
      }
    });
  });

// Recent invoices
fetch('ajax_dashboard.php?action=recent_invoices')
  .then(r=>r.json()).then(rows=>{
    const tbody = document.getElementById('dashInvBody');
    tbody.innerHTML = rows.map(r=>`
      <tr>
        <td><a href="modules/billing/index.php?highlight=${r.id}" class="text-accent">${r.inv_no}</a></td>
        <td>${r.party_name}</td>
        <td class="text-right mono">${fmt(r.total_amount)}</td>
        <td><span class="badge badge-${r.status}">${r.status}</span></td>
      </tr>`).join('');
  });

// Activity feed
fetch('ajax_dashboard.php?action=recent_activity')
  .then(r=>r.json()).then(rows=>{
    const feed = document.getElementById('dashActivity');
    feed.innerHTML = rows.map(r=>`
      <div class="activity-item">
        <div class="activity-dot"></div>
        <div class="activity-text">${r.description}</div>
        <div class="activity-time">${r.created_at.slice(5,16)}</div>
      </div>`).join('');
  });

// Pending WOs
fetch('ajax_dashboard.php?action=pending_wo')
  .then(r=>r.json()).then(rows=>{
    const list = document.getElementById('dashWoList');
    list.innerHTML = rows.length ? rows.map(r=>`
      <div style="padding:8px 0;border-bottom:1px solid var(--border)">
        <div style="display:flex;align-items:center;gap:6px">
          <span style="font-size:var(--text-sm);font-weight:600">${r.wo_no}</span>
          <span class="badge badge-${r.status==='in_progress'?'sent':'pending'}" style="font-size:10px">${r.status.replace('_',' ')}</span>
          <span style="margin-left:auto;font-size:var(--text-xs);color:var(--text-3)">${r.delivery_date||'—'}</span>
        </div>
        <div style="font-size:var(--text-xs);color:var(--text-3);margin-top:2px">${r.party_name} · ${r.description.slice(0,40)}</div>
      </div>`).join('')
    : '<div style="padding:16px;text-align:center;color:var(--text-3);font-size:var(--text-sm)">No pending work orders</div>';
  });
</script>

<?php require 'includes/footer.php'; ?>
```

## Test After Phase 6
- [ ] Stat cards load real data via AJAX (no page reload)
- [ ] Revenue bar chart renders with Chart.js
- [ ] Recent invoices table shows last 8 rows
- [ ] Activity feed shows last 12 log entries
- [ ] Pending WOs list shows delivery dates
- [ ] Quick action buttons link to correct module pages

## Handoff
> Phase 6 done. Dashboard with stat cards, Chart.js bar chart, activity feed, WO list, quick actions. Starting Phase 7A — Ledger pages.

---
---

# Phase 7A — Ledger Pages
**~21k tokens total | Files: billing/statement.php, supplier_ledger/statement.php**
**Prerequisite: Phase 2 complete**

## Goal
Redesign both ledger statement pages. Create a shared `includes/_ledger_table.php` partial to avoid code duplication. Both pages get page-toolbar, filter strip, balance summary cards, and a clean print button.

## Files to Change
| File | Strategy |
|------|----------|
| `billing/statement.php` | Full rewrite using shared partial |
| `supplier_ledger/statement.php` | Full rewrite using shared partial |
| `includes/_ledger_table.php` | NEW — shared transaction table partial |

---

## Checklist

### 7A.1 — includes/_ledger_table.php (NEW)
This partial renders a ledger transaction table. Caller passes `$ledger_rows`, `$opening_balance`, `$party_label`.

```php
<?php
// _ledger_table.php — shared ledger table partial
// Required vars: $ledger_rows (array), $opening_balance (float), $party_label (string)
$running = $opening_balance;
?>
<div class="table-shell">
  <table class="table table-dense" id="ledgerTable">
    <thead>
      <tr>
        <th style="width:100px">Date</th>
        <th>Particulars</th>
        <th style="width:90px">Ref No</th>
        <th style="width:110px" class="text-right">Debit</th>
        <th style="width:110px" class="text-right">Credit</th>
        <th style="width:120px" class="text-right">Balance</th>
      </tr>
    </thead>
    <tbody>
      <!-- Opening balance row -->
      <tr class="row-muted">
        <td class="mono">—</td>
        <td><em>Opening Balance</em></td>
        <td></td>
        <td></td>
        <td></td>
        <td class="mono text-right"><?= number_format($opening_balance,2) ?></td>
      </tr>
      <?php foreach ($ledger_rows as $row):
        $running += ($row['debit'] ?? 0) - ($row['credit'] ?? 0);
      ?>
      <tr>
        <td class="mono"><?= date('d M Y', strtotime($row['txn_date'])) ?></td>
        <td><?= esc($row['particulars']) ?></td>
        <td class="mono text-muted"><?= esc($row['ref_no'] ?? '') ?></td>
        <td class="mono text-right"><?= $row['debit']  ? number_format($row['debit'],2)  : '—' ?></td>
        <td class="mono text-right"><?= $row['credit'] ? number_format($row['credit'],2) : '—' ?></td>
        <td class="mono text-right <?= $running < 0 ? 'text-danger' : '' ?>"><?= number_format(abs($running),2) ?> <?= $running < 0 ? 'Cr' : 'Dr' ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr class="fw-600">
        <td colspan="3" class="text-right">Closing Balance</td>
        <td class="mono text-right"><?= number_format(array_sum(array_column($ledger_rows,'debit')),2) ?></td>
        <td class="mono text-right"><?= number_format(array_sum(array_column($ledger_rows,'credit')),2) ?></td>
        <td class="mono text-right <?= $running < 0 ? 'text-danger' : '' ?>"><?= number_format(abs($running),2) ?> <?= $running < 0 ? 'Cr' : 'Dr' ?></td>
      </tr>
    </tfoot>
  </table>
</div>
```

### 7A.2 — billing/statement.php Page Structure
```
page-toolbar:
  Breadcrumb: Dashboard / Sales / Party Ledger
  Title: Party Ledger
  Actions: [Print] [Export CSV]

filter-strip:
  [Party ▼  *required] [Date From] [–] [Date To] [Apply]

Balance summary cards (shown after party selected):
  [Total Invoiced]  [Total Paid]  [Balance Due]

Ledger table: include '_ledger_table.php'
```

### 7A.3 — supplier_ledger/statement.php Page Structure
Same as billing statement but:
- Title: Supplier Ledger
- Party dropdown shows suppliers, not sales parties
- Balance label: "Amount Payable" instead of "Balance Due"
- Debit/Credit orientation reversed (payments reduce liability)

### 7A.4 — Export CSV
Both pages: `?export=csv` param triggers CSV download of filtered rows.

### 7A.5 — Print Button
```javascript
function printLedger() {
  window.print(); // print-shared.css handles @media print layout
}
```

## Test After 7A
- [ ] Selecting a party loads the ledger table via PHP POST
- [ ] Running balance column updates correctly row by row
- [ ] Opening balance row appears at top
- [ ] Closing balance row appears in tfoot
- [ ] Print button triggers browser print dialog
- [ ] Export CSV downloads correct filtered data

## Handoff
> Phase 7A done. Both statement pages + shared _ledger_table.php partial complete. Starting Phase 7B — Monthly salary + print CSS.

---
---

# Phase 7B — Monthly Salary + Print CSS
**~22k tokens total | Files: salary/monthly.php, assets/css/print-shared.css, assets/css/print-statement.css**
**Prerequisite: Phase 2 complete**

## Goal
Compact salary/monthly.php toolbar + tab controls. Standardise print CSS so all print views (invoices, statements, salary slips) look consistent.

## Files to Change
| File | Strategy |
|------|----------|
| `salary/monthly.php` | Rewrite page-toolbar + tab section only |
| `assets/css/print-shared.css` | Full rewrite — standard print layout |
| `assets/css/print-statement.css` | Update to use print-shared variables |

---

## Checklist

### 7B.1 — salary/monthly.php Page Toolbar
Replace the top section with:
```php
<div class="page-toolbar">
  <nav class="breadcrumb">
    <a href="/">Dashboard</a> <span class="sep"></span>
    <a href="#">Human Resources</a> <span class="sep"></span>
    <span aria-current="page">Monthly Salary</span>
  </nav>
  <div class="toolbar-row">
    <h2 class="page-title">Monthly Salary</h2>
    <div class="page-actions">
      <select class="form-control" id="selMonth" name="month" style="width:120px">
        <?php for ($m=1;$m<=12;$m++): ?>
        <option value="<?=$m?>" <?=$m==date('n')?'selected':''?>>
          <?=date('F',mktime(0,0,0,$m,1))?>
        </option>
        <?php endfor; ?>
      </select>
      <select class="form-control" id="selYear" name="year" style="width:80px">
        <?php for($y=date('Y');$y>=date('Y')-3;$y--): ?>
        <option value="<?=$y?>" <?=$y==date('Y')?'selected':''?>><?=$y?></option>
        <?php endfor; ?>
      </select>
      <button class="btn btn-secondary" onclick="loadSalary()">Load</button>
      <button class="btn btn-ghost" onclick="window.print()">Print Sheet</button>
      <button class="btn btn-primary" onclick="openProcessModal()">Process Month</button>
    </div>
  </div>
</div>
```

### 7B.2 — Salary Tab Controls
Replace tab HTML with standard `.tab-btn`:
```html
<div class="tabs" style="padding:0 var(--content-pad);border-bottom:1px solid var(--border)">
  <button class="tab-btn active" data-tab="summary"  onclick="switchTab('summary')">Summary</button>
  <button class="tab-btn"        data-tab="details"  onclick="switchTab('details')">Details</button>
  <button class="tab-btn"        data-tab="slips"    onclick="switchTab('slips')">Print Slips</button>
</div>
```

```javascript
function switchTab(tab) {
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.toggle('active', b.dataset.tab===tab));
  document.querySelectorAll('.tab-pane').forEach(p => p.hidden = p.dataset.pane!==tab);
}
```

### 7B.3 — print-shared.css (full rewrite)
```css
/* ===================================================
   PRINT SHARED — used by all print views
   =================================================== */
@media print {
  /* Reset screen chrome */
  .topbar, .sidebar, .page-toolbar, .filter-strip,
  .btn, .tab-btn, .modal, .toast-container,
  .page-actions, .no-print { display: none !important; }

  /* Page setup */
  @page { margin: 15mm 12mm; size: A4 portrait; }

  body {
    background: #fff !important;
    color: #111 !important;
    font-family: 'Arial', sans-serif;
    font-size: 11pt;
    line-height: 1.4;
  }

  /* Company header */
  .print-header {
    display: flex !important;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 16pt;
    padding-bottom: 8pt;
    border-bottom: 2pt solid #111;
  }
  .print-company-name { font-size: 16pt; font-weight: 700; }
  .print-company-sub  { font-size: 9pt; color: #444; }
  .print-doc-title    { font-size: 14pt; font-weight: 700; text-align: right; }
  .print-doc-meta     { font-size: 9pt; color: #444; text-align: right; }

  /* Tables */
  table { width: 100%; border-collapse: collapse; page-break-inside: auto; }
  thead { display: table-header-group; }
  tr    { page-break-inside: avoid; }
  th, td { padding: 5pt 6pt; font-size: 10pt; border: 0.5pt solid #ccc; }
  th { background: #f0f0f0 !important; font-weight: 600; }

  /* Totals section */
  .print-totals {
    margin-top: 12pt;
    margin-left: auto;
    width: 260pt;
    border-top: 1pt solid #ccc;
  }
  .print-total-row { display: flex; justify-content: space-between; padding: 3pt 0; font-size: 10pt; }
  .print-total-row.grand { font-weight: 700; border-top: 1pt solid #111; padding-top: 5pt; font-size: 11pt; }

  /* Signature area */
  .print-signature {
    display: flex !important;
    justify-content: space-between;
    margin-top: 32pt;
  }
  .print-sig-box { text-align: center; }
  .print-sig-line { border-top: 1pt solid #111; width: 140pt; margin: 0 auto 4pt; }

  /* Badges in print — show as text */
  .badge { background: none !important; color: #111 !important; font-weight: 600; }
}
```

### 7B.4 — print-statement.css
```css
/* Extends print-shared for ledger/statement pages */
@media print {
  .ledger-party-info {
    display: flex !important;
    justify-content: space-between;
    margin-bottom: 12pt;
  }
  .ledger-balance-cards { display: none !important; }
  #ledgerTable tfoot td  { font-weight: 700; background: #f9f9f9 !important; }
}
```

## Test After 7B
- [ ] salary/monthly.php shows page-toolbar with month/year selectors
- [ ] Tab switching works (Summary / Details / Print Slips)
- [ ] Browser print preview hides sidebar, topbar, buttons
- [ ] Print preview shows `@page` A4 margins
- [ ] Ledger table tfoot row is bold in print

## Handoff
> Phase 7B done. Monthly salary toolbar + tabs + print CSS standardised. Starting Phase 8A — Column visibility + favorites bar.

---
---

# Phase 8A — Column Visibility + Favorites Bar
**~40k tokens total | Files: app.js (append), app.css (append)**
**Prerequisite: All 4x and 5x phases complete**

## Goal
Add two global UI features: (1) column visibility toggle per-table, (2) favorites quick-access bar pinned below the topbar. Output is **append-only** — no rewrites.

## Files to Change
| File | Strategy |
|------|----------|
| `assets/js/app.js` | Append column visibility + favorites JS |
| `assets/css/app.css` | Append column picker + favorites bar CSS |

---

## Checklist

### 8A.1 — Favorites Bar CSS (append to app.css)
```css
/* ===================================================
   PHASE 8A — Favorites Bar + Column Picker
   =================================================== */

/* Favorites bar */
.fav-bar {
  position: sticky;
  top: var(--topbar-h);
  z-index: 9;
  background: var(--surface);
  border-bottom: 1px solid var(--border);
  padding: 0 var(--content-pad);
  height: 32px;
  display: flex; align-items: center; gap: 2px;
  overflow-x: auto; scrollbar-width: none;
}
.fav-bar::-webkit-scrollbar { display: none; }
.fav-bar-item {
  display: flex; align-items: center; gap: 5px;
  padding: 3px 9px; border-radius: var(--radius-sm);
  font-size: var(--text-xs); color: var(--text-2);
  white-space: nowrap; cursor: pointer; text-decoration: none;
  transition: background var(--t-fast), color var(--t-fast);
  border: 1px solid transparent;
}
.fav-bar-item:hover { background: var(--surface-3); color: var(--text-1); }
.fav-bar-item.pinned { color: var(--accent); border-color: var(--accent-subtle); }
.fav-bar-separator { width: 1px; height: 14px; background: var(--border); margin: 0 4px; flex-shrink: 0; }
.fav-bar-add {
  width: 22px; height: 22px; border-radius: var(--radius-sm);
  display: flex; align-items: center; justify-content: center;
  color: var(--text-3); cursor: pointer; font-size: 16px; line-height: 1;
}
.fav-bar-add:hover { background: var(--surface-3); color: var(--text-1); }

/* Column picker dropdown */
.col-picker {
  position: relative; display: inline-block;
}
.col-picker-btn {
  display: flex; align-items: center; gap: 4px;
  padding: 4px 8px; border-radius: var(--radius-sm);
  font-size: var(--text-xs); color: var(--text-2);
  background: var(--surface-2); border: 1px solid var(--border);
  cursor: pointer;
}
.col-picker-btn:hover { border-color: var(--border-2); color: var(--text-1); }
.col-picker-dropdown {
  position: absolute; top: calc(100% + 4px); right: 0;
  background: var(--surface-2);
  border: 1px solid var(--border-2);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
  min-width: 160px;
  z-index: 100;
  padding: 6px 0;
}
.col-picker-dropdown[hidden] { display: none; }
.col-picker-item {
  display: flex; align-items: center; gap: 8px;
  padding: 5px 12px; cursor: pointer;
  font-size: var(--text-sm); color: var(--text-2);
}
.col-picker-item:hover { background: var(--surface-3); color: var(--text-1); }
.col-picker-item input[type=checkbox] { accent-color: var(--accent); }
```

### 8A.2 — Favorites Bar JS (append to app.js)
```javascript
/* ===================================================
   PHASE 8A — Favorites Bar
   =================================================== */

const FAV_KEY = 'einv_favorites';
const ALL_PAGES = [
  { label: 'Invoices',      url: 'modules/billing/index.php',           icon: 'icon-receipt' },
  { label: 'Quotations',    url: 'modules/quotation/index.php',         icon: 'icon-file-text' },
  { label: 'Work Orders',   url: 'modules/work_order/index.php',        icon: 'icon-clipboard' },
  { label: 'GRN',           url: 'modules/stock_in/index.php',          icon: 'icon-arrow-down' },
  { label: 'Delivery',      url: 'modules/stock_out/index.php',         icon: 'icon-arrow-up' },
  { label: 'Expenses',      url: 'modules/expense/index.php',           icon: 'icon-credit-card' },
  { label: 'Employees',     url: 'modules/salary/employees.php',        icon: 'icon-user' },
  { label: 'Salary',        url: 'modules/salary/monthly.php',          icon: 'icon-calendar' },
  { label: 'Party Ledger',  url: 'modules/billing/statement.php',       icon: 'icon-book' },
];

function getFavs() { return JSON.parse(localStorage.getItem(FAV_KEY) || '[]'); }
function saveFavs(favs) { localStorage.setItem(FAV_KEY, JSON.stringify(favs)); }

function renderFavBar() {
  const bar = document.getElementById('favBar');
  if (!bar) return;
  const favs = getFavs();
  const items = favs.length
    ? ALL_PAGES.filter(p => favs.includes(p.url))
    : ALL_PAGES.slice(0, 5); // default: first 5
  bar.innerHTML = items.map(p =>
    `<a href="${p.url}" class="fav-bar-item">${p.label}</a>`
  ).join('') +
  '<div class="fav-bar-separator"></div>' +
  '<div class="fav-bar-add" title="Edit favorites" onclick="openFavEditor()">⋯</div>';
}

function openFavEditor() {
  const favs = getFavs();
  const list = ALL_PAGES.map(p =>
    `<label class="col-picker-item">
      <input type="checkbox" value="${p.url}" ${favs.includes(p.url)||(!favs.length&&ALL_PAGES.indexOf(p)<5)?'checked':''}>
      ${p.label}
    </label>`).join('');
  // Simple inline picker — replace with modal if 5E is done
  const html = `<div id="favEditorModal" style="position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:10000;display:flex;align-items:center;justify-content:center">
    <div style="background:var(--surface-2);border:1px solid var(--border-2);border-radius:var(--radius-lg);padding:20px;min-width:260px">
      <div style="font-weight:600;margin-bottom:12px">Pin to favorites bar</div>
      ${list}
      <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:12px">
        <button class="btn btn-ghost" onclick="document.getElementById('favEditorModal').remove()">Cancel</button>
        <button class="btn btn-primary" onclick="saveFavEditor()">Save</button>
      </div>
    </div>
  </div>`;
  document.body.insertAdjacentHTML('beforeend', html);
}

function saveFavEditor() {
  const checked = [...document.querySelectorAll('#favEditorModal input:checked')].map(i=>i.value);
  saveFavs(checked);
  document.getElementById('favEditorModal').remove();
  renderFavBar();
}

document.addEventListener('DOMContentLoaded', renderFavBar);
```

### 8A.3 — Column Visibility JS (append to app.js)
```javascript
/* ===================================================
   PHASE 8A — Column Visibility Toggle
   =================================================== */

function initColPicker(tableId, storageKey) {
  const table = document.getElementById(tableId);
  if (!table) return;
  const headers = [...table.querySelectorAll('thead th')];
  const saved = JSON.parse(localStorage.getItem(storageKey) || 'null');

  // Apply saved visibility
  headers.forEach((th, i) => {
    const hidden = saved ? !saved.includes(i) : false;
    toggleCol(table, i, !hidden);
  });

  // Build picker
  const picker = document.querySelector(`[data-col-picker="${tableId}"]`);
  if (!picker) return;
  const btn = picker.querySelector('.col-picker-btn');
  const dropdown = picker.querySelector('.col-picker-dropdown');
  if (!btn || !dropdown) return;

  dropdown.innerHTML = headers.map((th, i) =>
    `<label class="col-picker-item">
      <input type="checkbox" data-col="${i}" ${saved ? (saved.includes(i)?'checked':'') : 'checked'}>
      ${th.textContent.trim() || 'Col '+(i+1)}
    </label>`).join('');

  dropdown.querySelectorAll('input').forEach(cb => {
    cb.addEventListener('change', () => {
      toggleCol(table, +cb.dataset.col, cb.checked);
      const visible = [...dropdown.querySelectorAll('input:checked')].map(c=>+c.dataset.col);
      localStorage.setItem(storageKey, JSON.stringify(visible));
    });
  });

  btn.addEventListener('click', e => { e.stopPropagation(); dropdown.toggleAttribute('hidden'); });
  document.addEventListener('click', () => dropdown.setAttribute('hidden',''));
}

function toggleCol(table, colIdx, visible) {
  const rows = [...table.querySelectorAll('tr')];
  rows.forEach(row => {
    const cell = row.children[colIdx];
    if (cell) cell.style.display = visible ? '' : 'none';
  });
}
```

### 8A.4 — Add `#favBar` to header.php (after topbar div)
```html
<div class="fav-bar" id="favBar"></div>
```

### 8A.5 — Add col-picker buttons to billing + quotation table toolbars
In `billing/index.php` filter-strip, add:
```html
<div class="col-picker" data-col-picker="invoiceTable">
  <button class="col-picker-btn">Columns ▾</button>
  <div class="col-picker-dropdown" hidden></div>
</div>
```
Then in page JS: `initColPicker('invoiceTable', 'billing_cols');`

Same for quotation: `initColPicker('quotationTable', 'quotation_cols');`

## Test After 8A
- [ ] Favorites bar appears below topbar on all pages
- [ ] Default 5 links visible before any customization
- [ ] ⋯ button opens favorites editor, checkboxes save to localStorage
- [ ] Billing page: "Columns ▾" button shows column checkboxes
- [ ] Hiding a column hides it in both thead and all tbody/tfoot rows
- [ ] Column visibility persists after page reload

## Handoff
> Phase 8A done. Favorites bar + column visibility system added. Starting Phase 8B — Keyboard shortcuts + ARIA + final polish.

---
---

# Phase 8B — Keyboard Shortcuts + ARIA + Final Polish
**~36k tokens total | Files: app.js (append), billing/index.php, work_order/index.php, salary/monthly.php**
**Prerequisite: All previous phases complete**

## Goal
Final polish pass: keyboard shortcuts (N=new, E=edit focused row, P=print, /=filter focus), ARIA roles on all tables and modals, and targeted visual fixes on the three heaviest pages.

## Files to Change
| File | Strategy |
|------|----------|
| `assets/js/app.js` | Append keyboard shortcut system |
| `billing/index.php` | ARIA + shortcut hooks only (no structural change) |
| `work_order/index.php` | ARIA + shortcut hooks only |
| `salary/monthly.php` | ARIA + final visual tweaks |

---

## Checklist

### 8B.1 — Keyboard Shortcuts (append to app.js)
```javascript
/* ===================================================
   PHASE 8B — Keyboard Shortcuts
   =================================================== */

const SHORTCUTS = {};

function registerShortcut(key, description, fn) {
  SHORTCUTS[key.toLowerCase()] = { description, fn };
}

document.addEventListener('keydown', e => {
  // Skip if typing in an input/textarea/select
  if (['INPUT','TEXTAREA','SELECT'].includes(e.target.tagName)) return;
  if (e.ctrlKey || e.metaKey || e.altKey) return;

  const handler = SHORTCUTS[e.key.toLowerCase()];
  if (handler) { e.preventDefault(); handler.fn(); }
});

// Show shortcut help with ?
registerShortcut('?', 'Show shortcuts', showShortcutHelp);

function showShortcutHelp() {
  const existing = document.getElementById('shortcutHelpModal');
  if (existing) { existing.remove(); return; }

  const rows = Object.entries(SHORTCUTS).map(([k,v]) =>
    `<tr><td style="padding:5px 12px"><kbd style="background:var(--surface-3);border:1px solid var(--border);border-radius:4px;padding:2px 7px;font-family:var(--font-mono);font-size:11px">${k==='?'?'?':k.toUpperCase()}</kbd></td>
     <td style="padding:5px 12px;color:var(--text-2);font-size:var(--text-sm)">${v.description}</td></tr>`
  ).join('');

  const html = `<div id="shortcutHelpModal" style="position:fixed;inset:0;background:rgba(0,0,0,.65);z-index:10001;display:flex;align-items:center;justify-content:center" onclick="if(event.target===this)this.remove()">
    <div style="background:var(--surface-2);border:1px solid var(--border-2);border-radius:var(--radius-lg);padding:20px 0;min-width:320px;max-height:80vh;overflow-y:auto;box-shadow:var(--shadow-lg)">
      <div style="padding:0 16px 12px;font-weight:600;font-size:14px;border-bottom:1px solid var(--border)">Keyboard Shortcuts</div>
      <table style="width:100%;border-collapse:collapse;margin-top:8px">${rows}</table>
      <div style="padding:12px 16px 0;font-size:var(--text-xs);color:var(--text-3)">Press <kbd>?</kbd> or Esc to close</div>
    </div>
  </div>`;
  document.body.insertAdjacentHTML('beforeend', html);
}
```

### 8B.2 — billing/index.php Shortcut Registration + ARIA
Add to the inline `<script>` block:
```javascript
// Shortcuts for billing page
registerShortcut('n', 'New invoice', openNewInvoice);
registerShortcut('/', 'Focus search', () => {
  const s = document.getElementById('searchInvoice');
  if (s) { s.focus(); s.select(); }
});
registerShortcut('p', 'Print selected', () => {
  const checked = document.querySelectorAll('.row-check:checked');
  if (checked.length === 1) window.open(`billing/print_statement.php?id=${checked[0].dataset.id}`,'_blank');
});
```

Add ARIA to the invoice table:
```html
<table class="table table-dense" id="invoiceTable"
       role="grid" aria-label="Invoice list" aria-rowcount="<?= $total_rows ?>">
```
Add to each `<tr>`: `role="row"`, to `<th>`: `role="columnheader" scope="col"`, to `<td>`: `role="gridcell"`.

### 8B.3 — work_order/index.php Shortcut Registration + ARIA
```javascript
registerShortcut('n', 'New work order', openNewWO);
registerShortcut('/', 'Focus filter', () => {
  const s = document.getElementById('searchWO');
  if (s) { s.focus(); s.select(); }
});
```
Add `role="grid"` to work order table.

### 8B.4 — salary/monthly.php Final Tweaks
- Ensure `.tab-pane` first pane is visible, rest are `hidden` by default
- Add `aria-label="Salary summary table"` to the summary table
- Fix: wrap the salary amount columns with `class="mono text-right"`
- Add shortcut: `registerShortcut('l', 'Load salary', loadSalary);`

### 8B.5 — ARIA on All Modals (billing + wo + employees)
Add to every `.modal`:
```html
role="dialog" aria-modal="true" aria-labelledby="[modal-title-id]"
```

### 8B.6 — Focus Trap in Modals (append to app.js)
```javascript
// Trap focus within open modal
document.addEventListener('keydown', e => {
  if (e.key !== 'Tab') return;
  const modal = document.querySelector('.modal.active');
  if (!modal) return;
  const focusable = [...modal.querySelectorAll('a,button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])')];
  if (!focusable.length) return;
  const first = focusable[0], last = focusable[focusable.length-1];
  if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
  else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
});
```

## Test After 8B
- [ ] Press `?` on billing page → shortcut help modal appears
- [ ] Press `N` on billing page → new invoice modal opens
- [ ] Press `/` on billing page → search input focuses
- [ ] Tab key cycles within open modal without escaping to page behind
- [ ] Screen reader: invoice table has `role="grid"` and `aria-label`
- [ ] All modals have `role="dialog"` and `aria-modal="true"`
- [ ] Monthly salary: correct tab is shown on load, others hidden

## Handoff
> Phase 8B done. All 21 phases complete. Full einv ERP redesign finished.
> Final deliverable: einv-complete.zip — full project, all modules updated.
