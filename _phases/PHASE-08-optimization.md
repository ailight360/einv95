# einv ERP Redesign — Phase 8: Optimization & Polish
**Status: ⬜ NOT STARTED**
**Estimated session time: 1 chat session**
**Prerequisite: All previous phases complete**

---

## 🎯 Goal
Final polish pass: column visibility toggle for wide tables, inline status change for Work Orders and Salary, keyboard shortcut help modal, favorites bar, URL filter state persistence where not yet done, accessibility audit (ARIA, focus rings, contrast), and full CSS consolidation (`pages.css` → `app.css`).

## 📂 Files to Change
| File | Change |
|------|--------|
| `assets/css/app.css` | Column toggle styles, favorites bar, shortcut help modal, focus rings, final cleanup |
| `assets/js/app.js` | Column visibility, favorites system, shortcut help modal, inline status picker |
| `modules/work_order/index.php` | Inline status badge click (if not done in 4C) |
| `modules/salary/monthly.php` | Inline status badge click (per-row) |
| `assets/css/pages.css` | Merge remaining unique styles into app.css, then clear/minimize |
| All module `index.php` files | ARIA labels audit: `<caption class="sr-only">`, `aria-label` on buttons |

---

## ✅ Checklist

### 8.1 — Column Visibility Toggle (tables with 8+ columns)
Affects: `billing/index.php`, `work_order/index.php`, `salary/monthly.php`, `activity_log/index.php`.

Add a gear icon button in the table's top-right corner (inside `.table-shell` before the `<table>`):
```html
<div class="table-toolbar">
  <button class="btn-icon col-toggle-btn" data-table="billing-table" data-tooltip="Column Visibility">
    <svg class="icon-14"><!-- gear icon --></svg>
  </button>
</div>
```

Clicking opens a small popover checklist:
```html
<div class="col-toggle-panel" id="colPanel-billing-table" hidden>
  <label><input type="checkbox" data-col="0" checked> Invoice No</label>
  <label><input type="checkbox" data-col="1" checked> Date</label>
  <label><input type="checkbox" data-col="2" checked> Party</label>
  <!-- etc. -->
</div>
```

In `app.js`:
```javascript
function initColumnToggle(tableId) {
  const table = document.getElementById(tableId);
  const panel = document.getElementById('colPanel-' + tableId);
  const saved = JSON.parse(localStorage.getItem('cols_' + tableId) || 'null');

  panel.querySelectorAll('input[type=checkbox]').forEach(cb => {
    const col = parseInt(cb.dataset.col);
    if (saved && saved[col] === false) {
      cb.checked = false;
      toggleColumn(table, col, false);
    }
    cb.addEventListener('change', () => {
      toggleColumn(table, col, cb.checked);
      const state = {};
      panel.querySelectorAll('input').forEach(c => state[c.dataset.col] = c.checked);
      localStorage.setItem('cols_' + tableId, JSON.stringify(state));
    });
  });
}

function toggleColumn(table, colIndex, visible) {
  table.querySelectorAll(`tr > *:nth-child(${colIndex + 1})`).forEach(cell => {
    cell.style.display = visible ? '' : 'none';
  });
}
```

In `app.css`:
```css
.table-toolbar { display: flex; justify-content: flex-end; padding: 4px 8px; background: var(--surface-2); border-bottom: 1px solid var(--border); }
.col-toggle-panel { position: absolute; right: 0; top: 32px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); box-shadow: var(--shadow-md); padding: 10px 12px; z-index: 100; min-width: 160px; }
.col-toggle-panel label { display: flex; gap: 8px; align-items: center; font-size: 12px; padding: 3px 0; cursor: pointer; }
```

### 8.2 — Inline Status Change (Salary Monthly rows)
Each row's status badge in `monthly.php` is clickable (admin/editor only):

```javascript
document.querySelectorAll('.salary-status-badge[data-editable]').forEach(badge => {
  badge.addEventListener('click', function() {
    const id = this.dataset.id;
    const current = this.dataset.status;
    const allowed = { draft: ['approved'], approved: ['locked', 'draft'], locked: [] };
    const next = allowed[current];
    if (!next || next.length === 0) return;
    const menu = buildStatusMenu(next, (newStatus) => {
      apiPost('modules/salary/ajax_salary.php', { action: 'update_row_status', id, status: newStatus })
        .then(r => { if (r.success) { this.dataset.status = newStatus; this.textContent = newStatus; this.className = 'badge badge-' + statusColor(newStatus) + ' salary-status-badge'; } });
    });
    positionMenu(menu, this);
  });
});
```

### 8.3 — Keyboard Shortcut Help Modal (`?` key)
In `footer.php`, add one shared `#shortcutsModal`:
```html
<div class="modal" id="shortcutsModal" style="display:none">
  <div class="modal-dialog modal-md">
    <div class="modal-header">
      <h3>Keyboard Shortcuts</h3>
      <button onclick="closeModal('shortcutsModal')">✕</button>
    </div>
    <div class="modal-body">
      <table class="data-table">
        <tr><td><kbd>Ctrl+K</kbd></td><td>Open global search</td></tr>
        <tr><td><kbd>N</kbd></td><td>New record (when not in input)</td></tr>
        <tr><td><kbd>Esc</kbd></td><td>Close modal / overlay</td></tr>
        <tr><td><kbd>?</kbd></td><td>Show this help</td></tr>
      </table>
    </div>
  </div>
</div>
```

In `app.js`:
```javascript
document.addEventListener('keydown', e => {
  if (e.key === '?' && !['INPUT','TEXTAREA','SELECT'].includes(document.activeElement.tagName)) {
    openModal('shortcutsModal');
  }
});
```

In `app.css`:
```css
kbd { display: inline-block; padding: 2px 6px; font-family: 'IBM Plex Mono', monospace; font-size: 11px; background: var(--surface-2); border: 1px solid var(--border); border-bottom: 2px solid var(--border-strong); border-radius: 3px; }
```

### 8.4 — Favorites Bar
Add below `.page-toolbar` in `header.php` (hidden by default):
```html
<div class="favorites-bar" id="favBar" style="display:none">
  <div id="favItems"><!-- rendered by JS --></div>
  <button class="btn-icon btn-xs" onclick="addCurrentPageToFav()" data-tooltip="Add this page to favorites">
    <svg class="icon-12"><!-- star-plus --></svg>
  </button>
</div>
```

In `app.js`:
```javascript
const MAX_FAVS = 8;
function loadFavBar() {
  const favs = JSON.parse(localStorage.getItem('erp_favs') || '[]');
  const bar = document.getElementById('favItems');
  bar.innerHTML = favs.map(f =>
    `<a href="${f.url}" class="fav-item">${f.label}</a>`
  ).join('');
  if (favs.length > 0) document.getElementById('favBar').style.display = 'flex';
}
function addCurrentPageToFav() {
  const favs = JSON.parse(localStorage.getItem('erp_favs') || '[]');
  if (favs.length >= MAX_FAVS) { showToast('Maximum 8 favorites', 'warning'); return; }
  const label = document.querySelector('.page-title')?.textContent || document.title;
  const url = location.href;
  if (favs.find(f => f.url === url)) return;
  favs.push({ label, url });
  localStorage.setItem('erp_favs', JSON.stringify(favs));
  loadFavBar();
  showToast('Added to favorites', 'success');
}
```

In `app.css`:
```css
.favorites-bar { display: flex; gap: 6px; align-items: center; padding: 4px 16px; background: var(--surface-2); border-bottom: 1px solid var(--border); }
.fav-item { font-size: 11.5px; color: var(--text-2); text-decoration: none; padding: 2px 8px; border-radius: var(--radius-sm); background: var(--surface); border: 1px solid var(--border); white-space: nowrap; }
.fav-item:hover { background: var(--accent-subtle); color: var(--accent); }
```

### 8.5 — Accessibility Audit
For every data table in every module:
```html
<table class="data-table" id="billing-table">
  <caption class="sr-only">Sales Invoices List</caption>
  ...
```

For every icon-only button, ensure `data-tooltip` is set (renders as CSS tooltip from Phase 1). Where possible, also add `aria-label`:
```html
<button class="btn-icon" data-tooltip="Edit Invoice" aria-label="Edit Invoice">
```

In `app.css`, ensure focus rings are visible (not suppressed):
```css
:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
```
Remove any `outline: none` or `outline: 0` that suppresses keyboard focus indicators.

### 8.6 — `pages.css` → `app.css` Consolidation
After all phases complete, `pages.css` should only contain print-specific overrides or truly page-unique rules.

Steps:
1. Audit `pages.css` for any remaining rules not yet in `app.css`
2. Move each to a clearly commented section in `app.css`:
   ```css
   /* ── Statement Page ──────────────────────────────────────────── */
   ```
3. Remove moved rules from `pages.css`
4. What remains in `pages.css` should be < 30 rules

### 8.7 — Remove Inline `style=""` Attributes
Grep all PHP files for `style="` and replace with utility classes:
- `style="display:none"` → class `hidden` (add `.hidden { display: none; }` to app.css)
- `style="margin-top: 20px"` → class `mt-2` etc.
- `style="color: red"` → class `text-danger`

This is a cleanup pass — not all inline styles will be removable, but the bulk should be eliminated.

### 8.8 — Performance: Pagination Enforcement
Verify all tables enforce pagination (25 rows default). Any table currently returning all rows without LIMIT should be corrected. Add server-side `LIMIT` + `OFFSET` to all AJAX list queries if not already present.

---

## 🧪 Test After Phase 8 (Final QA Checklist)

**Column visibility:**
- [ ] Billing table gear icon shows column checklist
- [ ] Hiding a column persists on page refresh

**Keyboard shortcuts:**
- [ ] `?` opens shortcuts help modal
- [ ] `Ctrl+K` opens search (from any page)
- [ ] `N` triggers new record button (when not in input)
- [ ] `Esc` closes any open modal

**Favorites:**
- [ ] Star button adds current page to favorites bar
- [ ] Favorites bar appears after first fav added
- [ ] Max 8 favorites enforced with toast warning
- [ ] Favorites persist across page refreshes

**Accessibility:**
- [ ] Tab key navigates through all interactive elements in logical order
- [ ] Focus ring visible on all focused elements (keyboard navigation)
- [ ] All icon-only buttons have `data-tooltip` + `aria-label`
- [ ] All data tables have `<caption class="sr-only">`
- [ ] No `alert()` / `confirm()` / `prompt()` native dialogs anywhere

**CSS cleanup:**
- [ ] `pages.css` under 30 rules
- [ ] No duplicate class definitions between `app.css` and `pages.css`
- [ ] No `outline: none` suppressing focus rings
- [ ] Minimal inline `style=""` attributes remaining

---

## 🏁 Project Complete
After Phase 8, the einv ERP redesign is fully implemented. All 8 phases are marked ✅.

Final state:
- **All 12+ module pages** have dense tables (25+ rows at 1080p), filter strips, sort, export CSV
- **Sidebar** has 7 semantic groups, collapsible, icon-only mode
- **Navigation** has global search, breadcrumbs, quick actions, favorites, keyboard shortcuts
- **Forms** are standardized: 680px/900px, sticky footer, 2-column grid, inline validation
- **Dashboard** shows full operational picture on one screen
- **Ledgers** share a unified partial with month groups, running balance, print CSS
- **Design system** is a single source of truth in `app.css`

---
*Part of erp_master-Plan.md → Sections 13, 17, 18, 19*
