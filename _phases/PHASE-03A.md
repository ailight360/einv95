# Phase 3A — Navigation Structure
**~24k tokens total | Files: header.php, module_map.php, app.css**
**Prerequisite: Phase 2 complete**

## Goal
Rebuild the sidebar into semantic nav groups with collapsible sections, chevron indicators, and localStorage state. Fix the COA misplacement (move from Stock to Finance group). Add breadcrumb output to header.

## Files to Change
| File | What changes |
|------|-------------|
| `includes/header.php` | Rewrite sidebar nav HTML to use nav-group structure |
| `includes/module_map.php` | Reorganise module definitions into 7 semantic groups |
| `assets/css/app.css` | Add nav-group, nav-item, chevron, collapse transition CSS |

---

## Checklist

### 3A.1 — module_map.php: Semantic Groups
Replace the flat module list with a grouped structure:

```php
<?php
// module_map.php — 7 semantic navigation groups
// Each entry: ['key' => route_key, 'label' => display, 'icon' => svg_id, 'url' => path]

$nav_groups = [
  'dashboard' => [
    'label' => 'Dashboard',
    'icon'  => 'icon-home',
    'items' => [
      ['key'=>'dashboard','label'=>'Home','url'=>'/','icon'=>'icon-home'],
    ],
  ],
  'inventory' => [
    'label' => 'Inventory',
    'icon'  => 'icon-box',
    'items' => [
      ['key'=>'inventory',  'label'=>'Stock Overview',  'url'=>'modules/inventory/index.php',  'icon'=>'icon-layers'],
      ['key'=>'material',   'label'=>'Materials',       'url'=>'modules/material/index.php',   'icon'=>'icon-cube'],
      ['key'=>'resin',      'label'=>'Resin',           'url'=>'modules/resin/index.php',      'icon'=>'icon-droplet'],
    ],
  ],
  'stock_tx' => [
    'label' => 'Stock Transactions',
    'icon'  => 'icon-arrows',
    'items' => [
      ['key'=>'stock_in',    'label'=>'Goods Received (GRN)', 'url'=>'modules/stock_in/index.php',    'icon'=>'icon-arrow-down'],
      ['key'=>'stock_out',   'label'=>'Delivery Challans',   'url'=>'modules/stock_out/index.php',   'icon'=>'icon-arrow-up'],
      ['key'=>'work_order',  'label'=>'Work Orders',         'url'=>'modules/work_order/index.php',  'icon'=>'icon-clipboard'],
    ],
  ],
  'sales' => [
    'label' => 'Sales',
    'icon'  => 'icon-tag',
    'items' => [
      ['key'=>'quotation', 'label'=>'Quotations',     'url'=>'modules/quotation/index.php',          'icon'=>'icon-file-text'],
      ['key'=>'billing',   'label'=>'Sales Invoices', 'url'=>'modules/billing/index.php',            'icon'=>'icon-receipt'],
      ['key'=>'billing_ledger','label'=>'Party Ledger','url'=>'modules/billing/statement.php',       'icon'=>'icon-book'],
    ],
  ],
  'purchases' => [
    'label' => 'Purchases',
    'icon'  => 'icon-shopping-cart',
    'items' => [
      ['key'=>'supplier_ledger','label'=>'Supplier Ledger','url'=>'modules/supplier_ledger/index.php','icon'=>'icon-book-open'],
    ],
  ],
  'finance' => [
    'label' => 'Finance',
    'icon'  => 'icon-dollar',
    'items' => [
      ['key'=>'expense', 'label'=>'Expenses', 'url'=>'modules/expense/index.php', 'icon'=>'icon-credit-card'],
      ['key'=>'coa',     'label'=>'Chart of Accounts', 'url'=>'modules/coa/index.php', 'icon'=>'icon-list'],
    ],
  ],
  'hr' => [
    'label' => 'Human Resources',
    'icon'  => 'icon-users',
    'items' => [
      ['key'=>'employees',   'label'=>'Employees',     'url'=>'modules/salary/employees.php', 'icon'=>'icon-user'],
      ['key'=>'monthly',     'label'=>'Monthly Salary','url'=>'modules/salary/monthly.php',   'icon'=>'icon-calendar'],
      ['key'=>'advance',     'label'=>'Salary Advance','url'=>'modules/salary/advance.php',   'icon'=>'icon-dollar'],
    ],
  ],
  'system' => [
    'label' => 'System',
    'icon'  => 'icon-settings',
    'items' => [
      ['key'=>'users',        'label'=>'Users',        'url'=>'modules/users/index.php',        'icon'=>'icon-user-check'],
      ['key'=>'settings',     'label'=>'Settings',     'url'=>'modules/settings/index.php',     'icon'=>'icon-settings'],
      ['key'=>'activity_log', 'label'=>'Audit Log',    'url'=>'modules/activity_log/index.php', 'icon'=>'icon-activity'],
    ],
  ],
];

// Current module key — set this before including header.php
// e.g. $active_module = 'billing';
$active_module = $active_module ?? '';
```

### 3A.2 — header.php: Nav Group HTML
Replace the sidebar `<nav>` block with:

```php
<nav class="sidebar-nav" aria-label="Main navigation">
<?php foreach ($nav_groups as $group_key => $group): ?>
  <?php
    // Is any item in this group active?
    $group_active = false;
    foreach ($group['items'] as $item) {
      if ($item['key'] === $active_module) { $group_active = true; break; }
    }
    // Single-item groups (Dashboard) render flat, not collapsible
    $flat = count($group['items']) === 1;
  ?>
  <?php if ($flat): ?>
    <?php $item = $group['items'][0]; ?>
    <a href="<?= $item['url'] ?>"
       class="nav-item nav-flat <?= $active_module === $item['key'] ? 'active' : '' ?>"
       data-tooltip-sm="<?= esc($item['label']) ?>">
      <svg class="nav-icon"><use href="#<?= $item['icon'] ?>"/></svg>
      <span class="nav-label"><?= esc($item['label']) ?></span>
    </a>
  <?php else: ?>
    <div class="nav-group <?= $group_active ? 'open' : '' ?>" data-group="<?= $group_key ?>">
      <button class="nav-group-toggle" aria-expanded="<?= $group_active ? 'true' : 'false' ?>">
        <svg class="nav-icon"><use href="#<?= $group['icon'] ?>"/></svg>
        <span class="nav-label"><?= esc($group['label']) ?></span>
        <svg class="nav-chevron" viewBox="0 0 16 16" width="12" height="12">
          <path d="M4 6l4 4 4-4" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round"/>
        </svg>
      </button>
      <div class="nav-group-items">
        <?php foreach ($group['items'] as $item): ?>
          <a href="<?= $item['url'] ?>"
             class="nav-item <?= $active_module === $item['key'] ? 'active' : '' ?>"
             data-tooltip-sm="<?= esc($item['label']) ?>">
            <svg class="nav-icon nav-icon-sm"><use href="#<?= $item['icon'] ?>"/></svg>
            <span class="nav-label"><?= esc($item['label']) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
<?php endforeach; ?>
</nav>
```

### 3A.3 — Nav CSS (app.css — add after existing sidebar rules)
```css
/* === Nav Groups === */
.nav-group { overflow: hidden; }

.nav-group-toggle {
  width: 100%;
  display: flex; align-items: center; gap: 8px;
  padding: 8px 12px;
  background: none; border: none; cursor: pointer;
  color: var(--text-2); font-size: var(--text-sm);
  font-family: var(--font); font-weight: 500;
  text-align: left; border-radius: var(--radius-sm);
  transition: color var(--t-fast), background var(--t-fast);
}
.nav-group-toggle:hover { background: var(--surface-3); color: var(--text-1); }

.nav-chevron {
  margin-left: auto; transition: transform var(--t);
  flex-shrink: 0; color: var(--text-3);
}
.nav-group.open .nav-chevron { transform: rotate(180deg); }

.nav-group-items {
  max-height: 0; overflow: hidden;
  transition: max-height .25s ease;
}
.nav-group.open .nav-group-items { max-height: 400px; }

.nav-item {
  display: flex; align-items: center; gap: 8px;
  padding: 7px 12px 7px 28px;
  color: var(--text-2); font-size: var(--text-sm);
  border-radius: var(--radius-sm);
  transition: color var(--t-fast), background var(--t-fast);
  white-space: nowrap; overflow: hidden;
}
.nav-flat { padding-left: 12px; }
.nav-item:hover { background: var(--surface-3); color: var(--text-1); }
.nav-item.active {
  background: var(--accent-subtle);
  color: var(--accent);
  font-weight: 600;
}

.nav-icon { width: 14px; height: 14px; flex-shrink: 0; }
.nav-icon-sm { width: 13px; height: 13px; flex-shrink: 0; opacity: .7; }

/* Collapsed sidebar (icon-only) */
.sidebar.collapsed .nav-label,
.sidebar.collapsed .nav-chevron,
.sidebar.collapsed .nav-group-toggle .nav-label { display: none; }
.sidebar.collapsed .nav-group-items { max-height: 0 !important; }
.sidebar.collapsed .nav-group-toggle { padding: 8px; justify-content: center; }
.sidebar.collapsed .nav-item { padding: 8px; justify-content: center; }
```

### 3A.4 — Collapse Toggle JS (add to app.js or inline in header.php)
```javascript
// Nav group toggle — persist state in localStorage
document.querySelectorAll('.nav-group-toggle').forEach(btn => {
  btn.addEventListener('click', () => {
    const group = btn.closest('.nav-group');
    const key = group.dataset.group;
    const isOpen = group.classList.toggle('open');
    btn.setAttribute('aria-expanded', isOpen);
    const saved = JSON.parse(localStorage.getItem('nav_collapsed') || '{}');
    saved[key] = !isOpen;
    localStorage.setItem('nav_collapsed', JSON.stringify(saved));
  });
});

// Restore collapsed state on load
(function restoreNav() {
  const saved = JSON.parse(localStorage.getItem('nav_collapsed') || '{}');
  document.querySelectorAll('.nav-group').forEach(group => {
    const key = group.dataset.group;
    if (saved[key]) {
      group.classList.remove('open');
      const btn = group.querySelector('.nav-group-toggle');
      if (btn) btn.setAttribute('aria-expanded', 'false');
    }
  });
})();
```

---

## Test After Phase 3A
- [ ] All 7 nav groups render with correct labels
- [ ] Clicking a group header collapses/expands it with smooth animation
- [ ] Chevron rotates on toggle
- [ ] Active module item highlighted in accent color
- [ ] Collapsed state persists after page reload
- [ ] COA appears under Finance group (not Stock Transactions)
- [ ] Dashboard link renders flat (no toggle button)

## Handoff
> Phase 3A done. Nav groups, module_map restructured, collapse/expand with localStorage. Starting Phase 3B — Global Search.
