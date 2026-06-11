# Phase 4B — Table Standard: Quotation Index
**~29k tokens total | Files: quotation/index.php, quotation/ajax_quotation.php**
**Prerequisite: Phase 4A complete (same table pattern)**

## Goal
Apply billing table standard to quotation/index.php. Dense rows, filter-strip, sort headers, URL state, bulk export CSV, status badges.

## Checklist

### 4B.1 — Page Toolbar
```
Breadcrumb: Dashboard / Sales / Quotations
Title: Quotations
Actions: [Export CSV] [+ New Quotation]
```

### 4B.2 — Filter Strip
```
[Search quote no / party…] [Status ▼: All|Draft|Sent|Accepted|Rejected|Expired] [Party ▼] [Date From] [–] [Date To] [Reset]
```

### 4B.3 — Table Columns
```
☐ | Quote No | Date | Expiry | Party | Amount | Status | Actions
```
- Amounts: mono, right-aligned
- Status badges: draft/sent/accepted/rejected/expired (use `.badge-draft`, `.badge-sent`, `.badge-paid` for accepted, `.badge-danger` for rejected, `.badge-muted` for expired)
- Actions: [Edit] [Print] [Convert to Invoice]

### 4B.4 — Bulk Action Bar
```
[N rows selected] [Export CSV] [Deselect]
```
No void/approve for quotations — export only.

### 4B.5 — ajax_quotation.php: Add `export_csv` action
Same pattern as billing — filtered rows, CSV headers: Quote No, Date, Expiry, Party, Amount, Status.

### 4B.6 — URL Filter State (pushState)
Same as Phase 4A — `q`, `status`, `company`, `from`, `to` params.

### 4B.7 — Sort Headers
All text/date/amount columns sortable. Sort state in `localStorage('quotation_sort')`.

## Test After 4B
- [ ] Filter strip flat, no card wrapper
- [ ] Sort headers toggle ▲/▼, stored in localStorage
- [ ] URL updates on filter change
- [ ] Bulk export downloads CSV matching filters
- [ ] "Convert to Invoice" action visible on accepted quotes

## Handoff
> Phase 4B done. quotation/index.php + ajax updated. Starting Phase 4C — Stock In + Stock Out tables.

---
---

# Phase 4C — Table Standard: Stock In + Stock Out
**~26k tokens total | Files: stock_in/index.php, stock_in/ajax_stock_in.php, stock_out/index.php, stock_out/ajax_stock_out.php**
**Prerequisite: Phase 4A complete**

## Goal
Apply table standard to both stock index pages. Simple tables (no bulk void) — filter, sort, export CSV.

## Checklist

### 4C.1 — Stock In (GRN) Page Toolbar
```
Breadcrumb: Dashboard / Stock Transactions / Goods Received
Title: Goods Received (GRN)
Actions: [Export CSV] [+ New GRN]
```

### 4C.2 — Stock In Filter Strip
```
[Search GRN no / supplier…] [Supplier ▼] [Date From] [–] [Date To] [Reset]
```

### 4C.3 — Stock In Table Columns
```
# | GRN No | Date | Supplier | Items | Total Qty | Total Value | Actions
```
- Date, Total Qty, Total Value: mono
- Actions: [View] [Print]

### 4C.4 — ajax_stock_in.php: Add `export_csv`
CSV columns: GRN No, Date, Supplier, Items Count, Total Qty, Total Value.

### 4C.5 — Stock Out (DC) Page Toolbar
```
Breadcrumb: Dashboard / Stock Transactions / Delivery Challans
Title: Delivery Challans (DC)
Actions: [Export CSV] [+ New DC]
```

### 4C.6 — Stock Out Filter Strip
```
[Search DC no / party…] [Party ▼] [Date From] [–] [Date To] [Reset]
```

### 4C.7 — Stock Out Table Columns
```
# | DC No | Date | Party | Items | Total Qty | Vehicle No | Actions
```
- Actions: [View] [Print]

### 4C.8 — ajax_stock_out.php: Add `export_csv`
CSV: DC No, Date, Party, Items Count, Total Qty, Vehicle No.

### 4C.9 — Sort headers + URL state
Both pages get sortable columns and URL filter state (same pattern as 4A).

## Test After 4C
- [ ] Both GRN and DC pages have flat filter strip + page toolbar
- [ ] Sort works on all columns for both pages
- [ ] Export CSV downloads correct filtered data for both

## Handoff
> Phase 4C done. stock_in + stock_out index pages updated. Starting Phase 4D — Inventory + Expense tables.

---
---

# Phase 4D — Table Standard: Inventory + Expense
**~34k tokens total | Files: inventory/index.php, expense/index.php, expense/ajax_expense.php**
**Prerequisite: Phase 4A complete**

## Goal
Apply table standard to inventory index + expense index. Expense also gets bulk approve/void and replaces the popup summary with an inline collapsible panel.

## Checklist

### 4D.1 — Inventory Page Toolbar
```
Breadcrumb: Dashboard / Inventory / Stock Overview
Title: Stock Overview
Actions: [Print Inventory] [Export CSV]
```

### 4D.2 — Inventory Filter Strip
```
[Search item / code…] [Group ▼] [Status ▼: All|In Stock|Low Stock|Out of Stock] [Reset]
```

### 4D.3 — Inventory Table Columns
```
# | Item Code | Item Name | Group | Unit | In Hand | Reserved | Available | Value | Actions
```
- Qty columns: mono, right-aligned
- Low stock row: add `class="row-warning"` → CSS: `tr.row-warning td { color: var(--warning); }`
- Out of stock row: `class="row-danger"`
- Actions: [Ledger] [Adjust]

### 4D.4 — Expense Page Toolbar
```
Breadcrumb: Dashboard / Finance / Expenses
Title: Expenses
Actions: [Summary] [Export CSV] [+ New Expense]
```

### 4D.5 — Expense Filter Strip
```
[Search description…] [Category ▼] [Date From] [–] [Date To] [Reset]
```

### 4D.6 — Expense Table Columns
```
☐ | Date | Category | Description | Amount | Payment Mode | Ref No | Actions
```
- Amount: mono right-aligned
- Actions: [Edit] [Print Voucher] [Delete]

### 4D.7 — Expense Bulk Bar
```
[N rows selected] [Export CSV] [Delete Selected] [Deselect]
```

### 4D.8 — Expense Summary Inline Panel
Replace `#btnExpSummary` modal with a collapsible panel above the table:
```html
<div class="summary-panel" id="expSummary" style="display:none">
  <div class="summary-panel-inner">
    <div class="stat-mini"><span class="stat-mini-val" id="smTotal">0.00</span><span class="stat-mini-label">Total Period</span></div>
    <div class="stat-mini"><span class="stat-mini-val" id="smCash">0.00</span><span class="stat-mini-label">Cash</span></div>
    <div class="stat-mini"><span class="stat-mini-val" id="smBank">0.00</span><span class="stat-mini-label">Bank</span></div>
    <div class="stat-mini"><span class="stat-mini-val" id="smOther">0.00</span><span class="stat-mini-label">Other</span></div>
  </div>
</div>
```
"Summary" button in page-actions toggles `display:none/block`.

### 4D.9 — ajax_expense.php: Add `bulk_delete`, `export_csv`

## Test After 4D
- [ ] Inventory table shows low-stock rows in warning color
- [ ] Expense summary panel toggles inline (no modal)
- [ ] Bulk delete on expenses works
- [ ] Both pages export CSV

## Handoff
> Phase 4D done. inventory + expense tables updated. Starting Phase 4E — Work Order + Activity Log tables.

---
---

# Phase 4E — Table Standard: Work Order + Activity Log
**~32k tokens total | Files: work_order/index.php, work_order/ajax_work_order.php, activity_log/index.php, activity_log/ajax_activity_log.php**
**Prerequisite: Phase 4A complete**

## Goal
Table standard for work orders (+ fix tab class bug) and activity log (+ export + expandable detail).

## Checklist

### 4E.1 — Work Order Tab Bug Fix
Find all `.wo-tab-active` → replace with `.tab-btn.active`:
```php
// Before:
<button class="wo-tab <?= $tab==='all' ? 'wo-tab-active' : '' ?>">
// After:
<button class="tab-btn <?= $tab==='all' ? 'active' : '' ?>" data-tab="all">
```

### 4E.2 — Work Order Page Toolbar
```
Breadcrumb: Dashboard / Stock Transactions / Work Orders
Title: Work Orders
Actions: [Export CSV] [+ New Work Order]
```

### 4E.3 — Work Order Filter Strip
```
[Search WO no / party…] [Status ▼: All|Pending|In Progress|Ready|Delivered|Cancelled] [Date From] [–] [Date To] [Reset]
```

### 4E.4 — Work Order Table Columns
```
☐ | WO No | Date | Party | Description | Qty | Status | Delivery | Actions
```
- Status: inline badge, clickable for quick status change (calls `action: update_status`)
- Actions: [View] [Edit] [Print]

### 4E.5 — ajax_work_order.php: Add `update_status`, `export_csv`
```php
case 'update_status':
  $pdo->prepare("UPDATE work_orders SET status=? WHERE id=? AND company_id=?")->execute([
    $_POST['status'], $_POST['id'], $_SESSION['company_id']
  ]);
  echo json_encode(['success'=>true]);
  break;
```

### 4E.6 — Activity Log Page Toolbar
```
Breadcrumb: Dashboard / System / Audit Log
Title: Audit Log
Actions: [Export CSV]
```

### 4E.7 — Activity Log Filter Strip
```
[Search action / user…] [User ▼] [Module ▼] [Date From] [–] [Date To] [Reset]
```

### 4E.8 — Activity Log Table Columns
```
# | Timestamp | User | Module | Action | IP | Details ▸
```
- Timestamp: mono
- Details: click row to expand an inline `<tr class="detail-row">` showing full JSON detail

### 4E.9 — ajax_activity_log.php: Add `export_csv`

## Test After 4E
- [ ] Work order tabs use `.tab-btn.active` (no more `.wo-tab-active` in markup)
- [ ] Clicking status badge on WO row opens inline status picker
- [ ] Activity log rows expand to show detail on click
- [ ] Both pages export CSV

## Handoff
> Phase 4E done. work_order + activity_log tables updated. Starting Phase 4F — HR tables.

---
---

# Phase 4F — Table Standard: HR (Employees + Advance)
**~25k tokens total | Files: salary/employees.php, salary/advance.php**
**Prerequisite: Phase 4A complete**

## Goal
Apply table standard to employees list and salary advance list.

## Checklist

### 4F.1 — Employees Page Toolbar
```
Breadcrumb: Dashboard / Human Resources / Employees
Title: Employees
Actions: [Export CSV] [+ New Employee]
```

### 4F.2 — Employees Filter Strip
```
[Search name / code…] [Department ▼] [Status ▼: All|Active|Inactive] [Reset]
```

### 4F.3 — Employees Table Columns
```
# | Code | Name | Department | Designation | Basic Salary | Join Date | Status | Actions
```
- Salary: mono right-aligned
- Status badge: active/inactive
- Actions: [Edit] [Salary Ledger] [Deactivate]

### 4F.4 — Expandable Employee Row
Click row → inline `<tr class="detail-row">` shows: Phone, Email, NID, Address.

### 4F.5 — Advance Page Toolbar
```
Breadcrumb: Dashboard / Human Resources / Salary Advance
Title: Salary Advance
Actions: [Export CSV] [+ New Advance]
```

### 4F.6 — Advance Filter Strip
```
[Search employee…] [Status ▼: All|Pending|Approved|Recovered] [Date From] [–] [Date To] [Reset]
```

### 4F.7 — Advance Table Columns + Summary Strip
```
# | Date | Employee | Amount | Reason | Status | Recovered | Balance | Actions
```
Summary strip above table (always visible):
```
Total Advances: [sum] | Total Recovered: [sum] | Outstanding: [sum]
```
These are computed from the current filtered set via PHP.

## Test After 4F
- [ ] Employee rows expand to show contact details
- [ ] Advance summary strip shows correct totals
- [ ] Both pages export CSV

## Handoff
> Phase 4F done. employees + advance tables updated. Starting Phase 4G — Users table.

---
---

# Phase 4G — Table Standard: Users
**~16k tokens total | Files: users/index.php, users/ajax_users.php**
**Prerequisite: Phase 4A complete**

## Goal
Smallest table phase — apply standard to users management page.

## Checklist

### 4G.1 — Users Page Toolbar
```
Breadcrumb: Dashboard / System / Users
Title: Users
Actions: [+ New User]  (admin only)
```

### 4G.2 — Users Filter Strip
```
[Search name / email…] [Role ▼: All|Admin|Editor|Viewer] [Status ▼: All|Active|Inactive] [Reset]
```

### 4G.3 — Users Table Columns
```
# | Avatar | Name | Email | Role | Last Login | Status | Actions
```
- Avatar: 28×28 circle (CSS: `.avatar-sm { width:28px; height:28px; border-radius:50%; object-fit:cover; }`)
- Last Login: relative time ("2 hours ago") via PHP `human_time_diff()`
- Role badge: admin=accent, editor=info, viewer=muted
- Actions: [Edit] [Reset Password] [Deactivate]  — hidden for own account

### 4G.4 — Admin-Only Actions
Wrap destructive actions in `<?php if ($_SESSION['role'] === 'admin'): ?>` guards.

## Test After 4G
- [ ] User avatars display as small circles
- [ ] Role badges show correct colors
- [ ] Admin-only actions hidden for non-admin users
- [ ] Own account row: no Deactivate button

## Handoff
> Phase 4G done. users table updated. All 4x table phases complete. Starting Phase 5A — Form CSS/JS foundation.
