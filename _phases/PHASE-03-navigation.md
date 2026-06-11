# einv ERP Redesign — Phase 3: Navigation
**Status: ✅ COMPLETE**
**Estimated session time: 1 chat session**
**Prerequisite: Phase 2 complete**

---

## 🎯 Goal
Restructure `header.php` sidebar into 7 semantic groups with correct module placement (COA → Finance). Implement global search overlay (`Ctrl+K`). Add breadcrumb component. Implement Quick Actions `+` button.

## 📂 Files to Change
| File | Change |
|------|--------|
| `includes/header.php` | Full sidebar restructure into 7 groups + topbar quick-add + global search overlay |
| `includes/module_map.php` | Add `group` key to each module entry |
| `assets/js/app.js` | Global search logic + keyboard shortcuts |
| `assets/css/app.css` | Global search modal styles + breadcrumb styles + quick-actions styles |
| `ajax_search_index.php` (NEW) | Search index endpoint |

## ✅ Checklist

### 3.1 — Sidebar Group Restructure
In `header.php` (and `module_map.php`), reorganize into these 7 groups:

```
DASHBOARD
  └─ Home (index.php)

INVENTORY
  ├─ Stock Overview    → modules/inventory/index.php
  ├─ Materials         → modules/material/index.php
  └─ Resin             → modules/resin/index.php

STOCK TRANSACTIONS
  ├─ Goods Received (GRN)    → modules/stock_in/index.php
  ├─ Delivery Challans (DC)  → modules/stock_out/index.php
  └─ Work Orders             → modules/work_order/index.php

SALES
  ├─ Quotations        → modules/quotation/index.php
  ├─ Sales Invoices    → modules/billing/index.php
  └─ Party Ledger      → modules/billing/statement.php

PURCHASES
  └─ Supplier Ledger   → modules/supplier_ledger/statement.php

FINANCE                          ← COA MOVED HERE (was under Stock Transactions)
  ├─ Expenses          → modules/expense/index.php
  └─ COA               → modules/coa/index.php

HUMAN RESOURCES
  ├─ Employees         → modules/salary/employees.php
  ├─ Monthly Salary    → modules/salary/monthly.php
  └─ Salary Advances   → modules/salary/advance.php

SYSTEM
  ├─ Users             → modules/users/index.php
  ├─ Settings          → modules/settings/index.php
  └─ Audit Log         → modules/activity_log/index.php
```

In `module_map.php`, add a `group` key to each entry:
```php
'billing' => ['label'=>'Sales Invoices', 'icon'=>'invoice', 'group'=>'SALES'],
'coa'     => ['label'=>'COA',            'icon'=>'coa',     'group'=>'FINANCE'],
// etc.
```

In `header.php`, loop through modules grouped by `group` key to auto-generate the sidebar nav.

### 3.2 — Breadcrumb Component
Add `.breadcrumb` to the `.page-toolbar` in `header.php`:

```html
<div class="page-toolbar">
  <nav class="breadcrumb" aria-label="breadcrumb">
    <a href="/">Dashboard</a>
    <span class="bc-sep">/</span>
    <span class="bc-group"><?= $breadcrumb_group ?? '' ?></span>
    <?php if (!empty($breadcrumb_page)): ?>
    <span class="bc-sep">/</span>
    <span aria-current="page"><?= $breadcrumb_page ?></span>
    <?php endif; ?>
  </nav>
  <h2 class="page-title"><?= $page_title ?? '' ?></h2>
  <div class="page-actions" id="page-actions-slot"></div>
</div>
```

Each module page sets `$breadcrumb_group` and `$breadcrumb_page` before including `header.php`.

In `app.css`:
```css
.breadcrumb { display: flex; align-items: center; gap: 4px; font-size: 11.5px; color: var(--text-3); }
.breadcrumb a { color: var(--text-3); text-decoration: none; }
.breadcrumb a:hover { color: var(--accent); }
.bc-sep { color: var(--text-4); }
.breadcrumb [aria-current="page"] { color: var(--text-2); }
```

### 3.3 — Global Search Overlay
Add to `header.php` topbar:
```html
<button class="btn-icon" id="searchToggle" data-tooltip="Search (Ctrl+K)">
  <svg class="icon-18"><!-- search icon --></svg>
</button>
```

Add overlay to `header.php` (before closing `</body>` tag in `footer.php`):
```html
<div class="search-overlay" id="searchOverlay" hidden>
  <div class="search-modal">
    <input type="text" id="searchInput" placeholder="Search invoices, parties, work orders…" autocomplete="off">
    <div class="search-results" id="searchResults"></div>
  </div>
  <div class="search-backdrop" id="searchBackdrop"></div>
</div>
```

In `app.css`:
```css
.search-overlay { position: fixed; inset: 0; z-index: 900; display: flex; justify-content: center; padding-top: 80px; }
.search-overlay[hidden] { display: none; }
.search-modal { background: var(--surface); border-radius: var(--radius-lg); border: 1px solid var(--border); box-shadow: var(--shadow-lg); width: 100%; max-width: 600px; z-index: 901; overflow: hidden; }
.search-modal input { width: 100%; padding: 14px 16px; font-size: 14px; border: none; outline: none; background: transparent; color: var(--text); }
.search-results { max-height: 400px; overflow-y: auto; }
.search-group-label { font-size: 10.5px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.06em; color: var(--text-3); padding: 8px 16px 4px; }
.search-result-item { padding: 8px 16px; cursor: pointer; display: flex; gap: 10px; align-items: center; font-size: 13px; }
.search-result-item:hover, .search-result-item.active { background: var(--surface-2); }
.search-backdrop { position: fixed; inset: 0; z-index: 900; }
```

In `app.js`:
```javascript
// Global Search
const searchOverlay = document.getElementById('searchOverlay');
const searchInput = document.getElementById('searchInput');
let searchIndex = null;

document.addEventListener('keydown', e => {
  if ((e.ctrlKey || e.metaKey) && e.key === 'k') { e.preventDefault(); openSearch(); }
  if (e.key === 'Escape' && !searchOverlay.hidden) closeSearch();
  // N key: open new record
  if (e.key === 'n' && !['INPUT','TEXTAREA','SELECT'].includes(document.activeElement.tagName)) {
    document.querySelector('.btn-primary')?.click();
  }
});
document.getElementById('searchToggle')?.addEventListener('click', openSearch);
document.getElementById('searchBackdrop')?.addEventListener('click', closeSearch);

function openSearch() {
  searchOverlay.hidden = false;
  searchInput.focus();
  if (!searchIndex) loadSearchIndex();
}
function closeSearch() { searchOverlay.hidden = true; searchInput.value = ''; }

async function loadSearchIndex() {
  const r = await fetch('ajax_search_index.php');
  searchIndex = await r.json();
}

searchInput.addEventListener('input', debounce(() => {
  const q = searchInput.value.trim().toLowerCase();
  if (q.length < 2) { document.getElementById('searchResults').innerHTML = ''; return; }
  renderSearchResults(q);
}, 200));

function renderSearchResults(q) { /* filter searchIndex, group by type, render */ }
```

### 3.4 — `ajax_search_index.php` (NEW FILE)
Create `ajax_search_index.php` in the root:
```php
<?php
require 'includes/auth.php';
header('Content-Type: application/json');
$results = [];
// Invoices
$rows = $pdo->query("SELECT inv_no as ref, party_name as label, 'Invoice' as type, CONCAT('modules/billing/index.php?inv=', inv_no) as url FROM invoices ORDER BY id DESC LIMIT 200")->fetchAll();
$results['invoices'] = $rows;
// Quotations
// Work Orders
// Parties (from invoices)
// Employees
echo json_encode($results);
```

### 3.5 — Quick Actions Button
Add to topbar in `header.php`:
```html
<button class="btn-icon quick-add-btn" id="quickAddBtn" data-tooltip="Quick Actions (N)">
  <svg class="icon-18"><!-- plus icon --></svg>
</button>
<div class="quick-add-menu" id="quickAddMenu" hidden>
  <a href="modules/stock_out/add.php" class="qa-item">New Delivery Challan</a>
  <a href="modules/billing/index.php?new=1" class="qa-item">New Sales Invoice</a>
  <a href="modules/work_order/index.php?new=1" class="qa-item">New Work Order</a>
  <a href="modules/expense/index.php?new=1" class="qa-item">New Expense</a>
  <a href="modules/stock_in/add.php" class="qa-item">New GRN</a>
</div>
```

## 🧪 Test After Phase 3
- [ ] Sidebar shows 7 semantic groups (DASHBOARD, INVENTORY, STOCK TRANSACTIONS, SALES, PURCHASES, FINANCE, HUMAN RESOURCES, SYSTEM)
- [ ] COA appears under FINANCE, not Stock Transactions
- [ ] Party Ledger appears under SALES as nav item
- [ ] Breadcrumb shows on all pages (e.g. "Dashboard / Sales / Quotations")
- [ ] `Ctrl+K` opens search overlay
- [ ] Search overlay closes on Escape and backdrop click
- [ ] Quick Actions `+` button opens menu
- [ ] `N` key triggers primary action button

## 📝 Handoff for Phase 4
Tell next chat:
> "Phase 3 complete. Sidebar restructured into 7 semantic groups, COA moved to Finance, breadcrumbs added, global search overlay implemented (Ctrl+K), quick-actions button added. Starting Phase 4: Tables (density, sort, bulk actions, export CSV)."

---
*Part of erp_master-Plan.md → Sections 2, 3, 13, 19*
