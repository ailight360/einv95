# einv ERP Redesign — Phase 4A: Tables (Billing + Quotation)
**Status: ✅ COMPLETE**
**Estimated session time: 1 chat session**
**Prerequisite: Phase 3 complete (especially .table-shell and .filter-strip)**

---

## 🎯 Goal
Apply the full table standard to `billing/index.php` and `quotation/index.php`:
dense rows, sticky thead, sortable columns, URL filter state, checkbox bulk selection, Export CSV, filter-strip (no card wrapper).

## 📂 Files to Change
| File | Change |
|------|--------|
| `modules/billing/index.php` | Filter strip, table density, bulk select, sort headers, export, URL state |
| `modules/quotation/index.php` | Filter strip, table density, bulk select, sort headers, export, URL state |
| `modules/billing/ajax_billing.php` | Add `action: bulk_void`, `action: bulk_export_csv` endpoints |
| `modules/quotation/ajax_quotation.php` | Add `action: bulk_export_csv` endpoint |

## ✅ Checklist

### 4A.1 — Filter Strip (both files)
Replace any `.card` wrapper around filter controls with flat `.filter-strip`:
```html
<div class="filter-strip">
  <input type="text" class="form-control" placeholder="Search invoices…" id="fSearch">
  <select class="form-control" id="fStatus">
    <option value="">All Status</option>
    <option value="draft">Draft</option>
    <option value="sent">Sent</option>
    <option value="partial">Partial</option>
    <option value="paid">Paid</option>
    <option value="overdue">Overdue</option>
    <option value="void">Void</option>
  </select>
  <select class="form-control" id="fCompany"><!-- party select --></select>
  <input type="date" class="form-control" id="fFrom">
  <span style="color:var(--text-3)">–</span>
  <input type="date" class="form-control" id="fTo">
  <a href="#" class="btn-link text-sm" id="fReset" style="display:none">Reset</a>
</div>
```

### 4A.2 — Page Toolbar
Each page outputs its own `.page-toolbar`:
```html
<div class="page-toolbar">
  <nav class="breadcrumb"><a href="/">Dashboard</a> / <span>Sales</span> / <span aria-current="page">Sales Invoices</span></nav>
  <h2 class="page-title">Sales Invoices</h2>
  <div class="page-actions">
    <button class="btn btn-ghost btn-sm" id="btnExportCsv">Export CSV</button>
    <button class="btn btn-primary" id="btnNewInvoice">+ New Invoice</button>
  </div>
</div>
```

### 4A.3 — Table Head with Sort Indicators
```html
<thead>
  <tr>
    <th style="width:36px"><input type="checkbox" id="selectAll"></th>
    <th class="sortable" data-col="inv_no"># Invoice <span class="sort-icon">↕</span></th>
    <th class="sortable" data-col="inv_date">Date <span class="sort-icon">↕</span></th>
    <th class="sortable" data-col="party_name">Party <span class="sort-icon">↕</span></th>
    <th class="sortable" data-col="total_amount">Amount <span class="sort-icon">↕</span></th>
    <th class="sortable" data-col="paid_amount">Paid <span class="sort-icon">↕</span></th>
    <th>Due</th>
    <th>Status</th>
    <th>Actions</th>
  </tr>
</thead>
```

In `app.js` (or inline): handle `.sortable th` click → sort column, toggle `▲` / `▼`, store in `localStorage('billing_sort')`.

### 4A.4 — Table Row with Checkbox + Mono Amounts
```html
<tr data-id="<?= $row['id'] ?>">
  <td><input type="checkbox" class="row-check" value="<?= $row['id'] ?>"></td>
  <td><?= esc($row['inv_no']) ?></td>
  <td class="mono"><?= date('d M Y', strtotime($row['inv_date'])) ?></td>
  <td><?= esc($row['party_name']) ?></td>
  <td class="mono text-right"><?= number_format($row['total_amount'],2) ?></td>
  <td class="mono text-right"><?= number_format($row['paid_amount'],2) ?></td>
  <td class="mono text-right <?= $row['due']>0 ? 'text-danger' : '' ?>"><?= number_format($row['due'],2) ?></td>
  <td><span class="badge badge-<?= $row['status_color'] ?>"><?= $row['status'] ?></span></td>
  <td class="table-actions">
    <button class="btn btn-xs btn-ghost" data-tooltip="Edit" onclick="editInvoice(<?=$row['id']?>)">Edit</button>
    <a href="billing/print_invoice.php?id=<?=$row['id']?>" class="btn btn-xs btn-ghost" target="_blank" data-tooltip="Print">Print</a>
    <button class="btn btn-xs btn-danger" data-tooltip="Void" onclick="voidInvoice(<?=$row['id']?>)">Void</button>
  </td>
</tr>
```

### 4A.5 — Bulk Action Bar
Add a hidden bulk action bar above the table-shell:
```html
<div class="bulk-bar" id="bulkBar" style="display:none">
  <span id="bulkCount">0 rows selected</span>
  <button class="btn btn-sm btn-ghost" onclick="bulkExport()">Export CSV</button>
  <button class="btn btn-sm btn-ghost" onclick="bulkMarkSent()">Mark Sent</button>
  <button class="btn btn-sm btn-danger" onclick="bulkVoid()">Void</button>
  <button class="btn btn-sm btn-ghost" onclick="clearSelection()">Deselect</button>
</div>
```

In JS: `selectAll` checkbox selects/deselects all `.row-check`. When ≥1 selected, show bulk bar, hide filter strip. Update count label.

### 4A.6 — URL Filter State (pushState)
In JS, on any filter change:
```javascript
function updateURL() {
  const params = new URLSearchParams();
  if (fSearch.value) params.set('q', fSearch.value);
  if (fStatus.value) params.set('status', fStatus.value);
  if (fCompany.value) params.set('company', fCompany.value);
  if (fFrom.value) params.set('from', fFrom.value);
  if (fTo.value) params.set('to', fTo.value);
  history.pushState({}, '', '?' + params.toString());
}
```

On page load: read URL params and pre-populate filters, then load data.

### 4A.7 — Export CSV (PHP side)
In `ajax_billing.php`, add:
```php
case 'export_csv':
  requireRole(['admin','editor']);
  header('Content-Type: text/csv');
  header('Content-Disposition: attachment; filename="invoices_' . date('Ymd') . '.csv"');
  $out = fopen('php://output', 'w');
  fputcsv($out, ['Invoice No','Date','Party','Total','Paid','Due','Status']);
  // apply same filters from POST
  foreach ($rows as $r) {
    fputcsv($out, [$r['inv_no'], $r['inv_date'], $r['party_name'], $r['total_amount'], $r['paid_amount'], $r['due'], $r['status']]);
  }
  fclose($out);
  exit;
```

### 4A.8 — Void Row Dimming
In CSS (app.css): rows with `data-status="void"`:
```css
tr[data-status="void"] { opacity: 0.55; }
tr[data-status="void"] td:not(:last-child) { text-decoration: line-through; }
```

## Billing-Specific: Pay Button
Keep the existing "Mark Paid" / "Pay" button on billing rows. Ensure it uses `.btn-xs.btn-success`.

## Quotation-Specific
Same pattern but:
- Statuses: `draft → sent → accepted / rejected / expired`
- No void (use "rejected" / "expired" instead)
- Bulk action: Export CSV only (no approve/void)
- Print → `print_quote.php`

## 🧪 Test After Phase 4A
- [ ] Filter strip is flat (no card box)
- [ ] Table rows are ~34px tall
- [ ] Table header is sticky (stays when scrolling within table-shell)
- [ ] Sort indicators appear on click, toggle ▲/▼
- [ ] Sort preference saves in localStorage
- [ ] URL updates when any filter changes
- [ ] Page refresh restores filter state from URL
- [ ] Selecting rows shows bulk bar, hides filter strip
- [ ] Select-all works
- [ ] Export CSV downloads correct data matching current filters
- [ ] Void rows are dimmed with strikethrough

## 📝 Handoff for Phase 4B
Tell next chat:
> "Phase 4A complete. billing/index.php and quotation/index.php updated with dense tables, filter strip, sort headers, bulk selection, export CSV, URL state. Starting Phase 4B: Tables (Stock In, Stock Out, Inventory, Expense)."

---
*Part of erp_master-Plan.md → Sections 6, 7, 13, 14, 19*
