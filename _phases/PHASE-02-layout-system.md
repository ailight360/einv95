# einv ERP Redesign — Phase 2: Layout System
**Status: ✅ COMPLETE**
**Estimated session time: 1 chat session**
**Prerequisite: Phase 1 complete**

---

## 🎯 Goal
Implement the sticky `.page-toolbar` component. Reduce content padding. Standardize `.table-shell`. Implement sidebar group collapse with localStorage. Update `header.php` layout structure.

## 📂 Files to Change
| File | Change |
|------|--------|
| `includes/header.php` | Sidebar group structure + collapse toggle + `.page-toolbar` |
| `includes/footer.php` | Verify cleanup (no stray inline styles) |
| `assets/css/app.css` | `.page-toolbar`, `.sidebar` collapse, `.page-content`, `.table-shell` |

## ✅ Checklist

### 2.1 — `.page-toolbar` Component (NEW)
Add to `app.css`:
```css
.page-toolbar {
  height: var(--toolbar-h); /* 40px */
  background: var(--surface);
  border-bottom: 1px solid var(--border);
  padding: 0 16px;
  display: flex;
  align-items: center;
  gap: 12px;
  position: sticky;
  top: var(--topbar-h); /* 44px */
  z-index: 190;
}
.page-toolbar .page-title { font-size: 15px; font-weight: 700; margin: 0; flex: 1; }
.page-toolbar .page-actions { display: flex; gap: 8px; align-items: center; }
```

In `header.php`: Output `<div class="page-toolbar">` as part of the layout shell (leave page title and actions to each page's PHP to inject via a passed `$page_title` + `$page_actions` pattern, or use output buffering). Simplest approach: each page echoes its own `<div class="page-toolbar">` block right after the `header.php` include.

### 2.2 — `.page-content` Padding Reduction
In `app.css`:
```css
.page-content { padding: 14px 16px; }  /* was 24px */
```

### 2.3 — Card Padding Reduction
In `app.css`:
- `.card` default padding: `12px 14px` (from `20px 24px`)
- `.card.p-0` (table wrapper): `padding: 0`
- Rename `.card.p-0-clip` → `.table-shell` (add new class, keep old as alias during transition)

### 2.4 — `.table-shell` Component (RENAME + ENHANCE)
In `app.css`:
```css
.table-shell {
  border-radius: var(--radius);
  border: 1px solid var(--border);
  overflow-x: auto;
  background: var(--surface);
}
.table-shell .data-table thead th {
  position: sticky;
  top: 0;
  z-index: 10;
  background: var(--surface-2);
}
```

In PHP files: do a find+replace of `class="card p-0-clip"` → `class="table-shell"` across all module index files.

Files to update:
- `modules/billing/index.php`
- `modules/quotation/index.php`
- `modules/expense/index.php`
- `modules/inventory/index.php`
- `modules/stock_in/index.php`
- `modules/stock_out/index.php`
- `modules/work_order/index.php`
- `modules/salary/employees.php`
- `modules/salary/advance.php`
- `modules/activity_log/index.php`
- `modules/users/index.php`
- `modules/coa/index.php`
- `modules/material/index.php`
- `modules/resin/index.php`

### 2.5 — Card-to-Card Gap Reduction
In `app.css`:
- `.section-sep` height: `1px` (already correct — verify)
- Grid/flex gap between cards: `10px` (from ~20px)
- Between filter bar and table: `8px` margin

### 2.6 — Sidebar Group Collapse Structure
In `header.php`, restructure each nav section as a collapsible group:

```html
<li class="nav-group">
  <div class="nav-group-toggle" onclick="toggleNavGroup(this)">
    <svg class="icon-18">...</svg>
    <span>INVENTORY</span>
    <svg class="icon-14 nav-chevron">...</svg>
  </div>
  <ul class="nav-group-items">
    <li class="nav-item"><a href="...">Stock Overview</a></li>
    ...
  </ul>
</li>
```

In `app.js`, add:
```javascript
function toggleNavGroup(el) {
  const group = el.closest('.nav-group');
  const items = group.querySelector('.nav-group-items');
  const isOpen = group.classList.toggle('collapsed');
  localStorage.setItem('nav_group_' + el.querySelector('span').textContent.trim(), isOpen ? '0' : '1');
}
// On page load, restore collapsed state
document.querySelectorAll('.nav-group-toggle span').forEach(span => {
  const key = 'nav_group_' + span.textContent.trim();
  if (localStorage.getItem(key) === '0') {
    span.closest('.nav-group').classList.add('collapsed');
  }
});
```

In `app.css`:
```css
.nav-group.collapsed .nav-group-items { display: none; }
.nav-group.collapsed .nav-chevron { transform: rotate(-90deg); }
.nav-chevron { transition: transform 0.15s; }
```

### 2.7 — Sidebar Icon-Only Collapse (52px)
In `app.css`:
```css
.sidebar.collapsed { width: var(--sidebar-w-collapsed); /* 52px */ }
.sidebar.collapsed .nav-group-toggle span,
.sidebar.collapsed .nav-group-items,
.sidebar.collapsed .sidebar-brand .brand-name { display: none; }
.sidebar.collapsed .nav-item a { justify-content: center; }
```

### 2.8 — Footer Cleanup
In `footer.php`: remove any inline `style=""` attributes. Verify the mobile FAB button still works correctly with the new layout.

## 🧪 Test After Phase 2
- [ ] `.page-toolbar` is sticky at 44px from top (below topbar)
- [ ] Page content starts at 84px from top total
- [ ] Card padding visually tighter (12px)
- [ ] Table rows visible without extra whitespace from card padding
- [ ] Sidebar groups collapse/expand on click
- [ ] Sidebar collapse state persists on page refresh (localStorage)
- [ ] Sidebar icon-only mode works (52px)
- [ ] No scrollbar appears from padding changes on any module

## 📝 Handoff for Phase 3
Tell next chat:
> "Phase 2 complete. page-toolbar added to header.php, table-shell renamed, card padding reduced, sidebar group collapse implemented with localStorage. Starting Phase 3: Navigation (sidebar restructure + global search + breadcrumbs)."

---
*Part of erp_master-Plan.md → Section 19, Phase 2*
