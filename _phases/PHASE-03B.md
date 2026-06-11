# Phase 3B — Global Search
**~20k tokens total | Files: header.php, app.js, ajax_search_index.php**
**Prerequisite: Phase 3A complete**

## Goal
Add Ctrl+K / Cmd+K global search: modal overlay, grouped results, keyboard navigation. PHP builds a JSON index per-request; JS filters client-side.

## Files to Change
| File | What changes |
|------|-------------|
| `includes/header.php` | Add search modal HTML + trigger button in topbar |
| `assets/js/app.js` | Add search open/close, filter, keyboard nav logic |
| `ajax_search_index.php` | PHP returns JSON index of invoices, quotations, work orders, parties |

---

## Checklist

### 3B.1 — Search Modal HTML (header.php — add before `</body>` open or at end of header output)
```html
<!-- Global Search Modal -->
<div class="search-overlay" id="searchOverlay" hidden aria-modal="true" role="dialog" aria-label="Global search">
  <div class="search-box">
    <div class="search-input-row">
      <svg class="search-icon" viewBox="0 0 20 20" width="16" height="16">
        <circle cx="8.5" cy="8.5" r="5.5" stroke="currentColor" stroke-width="1.5" fill="none"/>
        <path d="M14 14l3 3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
      </svg>
      <input type="text" id="searchInput" class="search-input" placeholder="Search invoices, work orders, parties…" autocomplete="off" spellcheck="false">
      <kbd class="search-esc">Esc</kbd>
    </div>
    <div id="searchResults" class="search-results" role="listbox"></div>
    <div class="search-footer">
      <span><kbd>↑↓</kbd> navigate</span>
      <span><kbd>Enter</kbd> open</span>
      <span><kbd>Esc</kbd> close</span>
    </div>
  </div>
</div>
```

Add search trigger button in topbar (inside `.topbar-actions`):
```html
<button class="btn-icon" id="btnSearch" title="Search (Ctrl+K)" aria-label="Open global search">
  <svg viewBox="0 0 20 20" width="16" height="16">
    <circle cx="8.5" cy="8.5" r="5.5" stroke="currentColor" stroke-width="1.5" fill="none"/>
    <path d="M14 14l3 3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
  </svg>
</button>
```

### 3B.2 — Search CSS (app.css — append)
```css
/* === Global Search === */
.search-overlay {
  position: fixed; inset: 0; z-index: 10000;
  background: rgba(0,0,0,.7);
  display: flex; align-items: flex-start; justify-content: center;
  padding-top: 80px;
  backdrop-filter: blur(2px);
}
.search-overlay[hidden] { display: none; }

.search-box {
  width: 580px; max-width: calc(100vw - 32px);
  background: var(--surface-2);
  border: 1px solid var(--border-2);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-lg);
  overflow: hidden;
}

.search-input-row {
  display: flex; align-items: center; gap: 10px;
  padding: 12px 16px;
  border-bottom: 1px solid var(--border);
}
.search-icon { color: var(--text-3); flex-shrink: 0; }
.search-input {
  flex: 1; background: none; border: none; outline: none;
  font: var(--text-md) var(--font);
  color: var(--text-1);
}
.search-input::placeholder { color: var(--text-3); }
.search-esc {
  font-size: 11px; color: var(--text-3);
  background: var(--surface-3); border: 1px solid var(--border);
  border-radius: 4px; padding: 2px 6px;
}

.search-results { max-height: 400px; overflow-y: auto; }
.search-group-label {
  padding: 8px 16px 4px;
  font-size: 10.5px; font-weight: 600; text-transform: uppercase;
  letter-spacing: .07em; color: var(--text-3);
}
.search-item {
  display: flex; align-items: center; gap: 10px;
  padding: 8px 16px; cursor: pointer;
  transition: background var(--t-fast);
}
.search-item:hover,
.search-item.focused { background: var(--surface-3); }
.search-item-icon {
  width: 28px; height: 28px; border-radius: var(--radius-sm);
  background: var(--accent-subtle); display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
}
.search-item-main { flex: 1; min-width: 0; }
.search-item-title { font-size: var(--text-sm); color: var(--text-1); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.search-item-sub   { font-size: var(--text-xs); color: var(--text-3); }
.search-item-badge { font-size: 10px; }

.search-empty { padding: 32px 16px; text-align: center; color: var(--text-3); font-size: var(--text-sm); }

.search-footer {
  display: flex; gap: 16px;
  padding: 8px 16px;
  border-top: 1px solid var(--border);
  font-size: 11px; color: var(--text-3);
}
.search-footer kbd {
  background: var(--surface-3); border: 1px solid var(--border);
  border-radius: 3px; padding: 1px 5px; font-family: var(--font-mono);
}
```

### 3B.3 — Search JS (app.js — append)
```javascript
/* === Global Search === */
let searchIndex = null;
let searchFocusIdx = -1;

async function loadSearchIndex() {
  if (searchIndex) return;
  try {
    const res = await fetch('ajax_search_index.php');
    searchIndex = await res.json();
  } catch { searchIndex = []; }
}

function openSearch() {
  const overlay = document.getElementById('searchOverlay');
  overlay.removeAttribute('hidden');
  const input = document.getElementById('searchInput');
  input.value = '';
  document.getElementById('searchResults').innerHTML = '';
  searchFocusIdx = -1;
  loadSearchIndex().then(() => input.focus());
}

function closeSearch() {
  document.getElementById('searchOverlay').setAttribute('hidden', '');
}

function renderSearchResults(query) {
  const container = document.getElementById('searchResults');
  if (!query.trim() || !searchIndex) { container.innerHTML = ''; return; }

  const q = query.toLowerCase();
  const matches = searchIndex.filter(item =>
    item.title.toLowerCase().includes(q) ||
    (item.sub && item.sub.toLowerCase().includes(q))
  ).slice(0, 20);

  if (!matches.length) {
    container.innerHTML = '<div class="search-empty">No results for "' + query + '"</div>';
    return;
  }

  // Group by type
  const groups = {};
  matches.forEach(item => {
    if (!groups[item.type]) groups[item.type] = [];
    groups[item.type].push(item);
  });

  const typeLabels = {
    invoice: 'Sales Invoices', quotation: 'Quotations',
    work_order: 'Work Orders', party: 'Parties', employee: 'Employees'
  };

  let html = '';
  let idx = 0;
  Object.entries(groups).forEach(([type, items]) => {
    html += `<div class="search-group-label">${typeLabels[type] || type}</div>`;
    items.forEach(item => {
      html += `<div class="search-item" data-url="${item.url}" data-idx="${idx}" onclick="goSearchResult('${item.url}')">
        <div class="search-item-icon"><svg class="nav-icon" style="color:var(--accent)"><use href="#icon-${type === 'invoice' ? 'receipt' : type === 'work_order' ? 'clipboard' : 'file-text'}"/></svg></div>
        <div class="search-item-main">
          <div class="search-item-title">${item.title}</div>
          ${item.sub ? `<div class="search-item-sub">${item.sub}</div>` : ''}
        </div>
        ${item.badge ? `<span class="badge badge-${item.badge_class} search-item-badge">${item.badge}</span>` : ''}
      </div>`;
      idx++;
    });
  });

  container.innerHTML = html;
  searchFocusIdx = -1;
}

function goSearchResult(url) {
  closeSearch();
  window.location.href = url;
}

// Keyboard navigation
document.getElementById('searchInput')?.addEventListener('input', e => {
  renderSearchResults(e.target.value);
});

document.getElementById('searchInput')?.addEventListener('keydown', e => {
  const items = document.querySelectorAll('.search-item');
  if (e.key === 'ArrowDown') {
    e.preventDefault();
    searchFocusIdx = Math.min(searchFocusIdx + 1, items.length - 1);
  } else if (e.key === 'ArrowUp') {
    e.preventDefault();
    searchFocusIdx = Math.max(searchFocusIdx - 1, 0);
  } else if (e.key === 'Enter' && searchFocusIdx >= 0) {
    const url = items[searchFocusIdx]?.dataset.url;
    if (url) goSearchResult(url);
    return;
  } else if (e.key === 'Escape') { closeSearch(); return; }
  items.forEach((el, i) => el.classList.toggle('focused', i === searchFocusIdx));
  items[searchFocusIdx]?.scrollIntoView({ block: 'nearest' });
});

document.getElementById('btnSearch')?.addEventListener('click', openSearch);
document.getElementById('searchOverlay')?.addEventListener('click', e => {
  if (e.target === e.currentTarget) closeSearch();
});
document.addEventListener('keydown', e => {
  if ((e.ctrlKey || e.metaKey) && e.key === 'k') { e.preventDefault(); openSearch(); }
});
```

### 3B.4 — ajax_search_index.php (full rewrite)
```php
<?php
require 'includes/auth.php';
header('Content-Type: application/json');

$pdo = db();
$cid = $_SESSION['company_id'];
$results = [];

// Invoices
$rows = $pdo->prepare("SELECT id, inv_no, party_name, status, total_amount FROM invoices WHERE company_id=? ORDER BY id DESC LIMIT 200");
$rows->execute([$cid]);
foreach ($rows as $r) {
  $results[] = [
    'type'  => 'invoice',
    'title' => $r['inv_no'] . ' — ' . $r['party_name'],
    'sub'   => 'BDT ' . number_format($r['total_amount'], 2),
    'badge' => ucfirst($r['status']),
    'badge_class' => $r['status'],
    'url'   => 'modules/billing/index.php?highlight=' . $r['id'],
  ];
}

// Quotations
$rows = $pdo->prepare("SELECT id, quote_no, party_name, status FROM quotations WHERE company_id=? ORDER BY id DESC LIMIT 100");
$rows->execute([$cid]);
foreach ($rows as $r) {
  $results[] = [
    'type'  => 'quotation',
    'title' => $r['quote_no'] . ' — ' . $r['party_name'],
    'sub'   => ucfirst($r['status']),
    'url'   => 'modules/quotation/index.php?highlight=' . $r['id'],
  ];
}

// Work Orders
$rows = $pdo->prepare("SELECT id, wo_no, party_name, status FROM work_orders WHERE company_id=? ORDER BY id DESC LIMIT 100");
$rows->execute([$cid]);
foreach ($rows as $r) {
  $results[] = [
    'type'  => 'work_order',
    'title' => $r['wo_no'] . ' — ' . $r['party_name'],
    'sub'   => ucfirst(str_replace('_',' ',$r['status'])),
    'url'   => 'modules/work_order/index.php?highlight=' . $r['id'],
  ];
}

// Parties
$rows = $pdo->prepare("SELECT DISTINCT party_name FROM invoices WHERE company_id=? LIMIT 100");
$rows->execute([$cid]);
foreach ($rows as $r) {
  $results[] = [
    'type'  => 'party',
    'title' => $r['party_name'],
    'sub'   => 'Party',
    'url'   => 'modules/billing/statement.php?party=' . urlencode($r['party_name']),
  ];
}

echo json_encode($results);
```

---

## Test After Phase 3B
- [ ] Ctrl+K / Cmd+K opens the search overlay
- [ ] Clicking the search icon in topbar also opens it
- [ ] Typing filters results in real-time, grouped by type
- [ ] Arrow keys navigate results, focused item highlighted
- [ ] Enter on a focused result navigates to that page
- [ ] Esc or clicking backdrop closes the modal
- [ ] Empty query shows blank results (no error)

## Handoff
> Phase 3B done. Global search Ctrl+K modal with grouped results, keyboard nav, JSON index. Starting Phase 4B — Quotation table.
