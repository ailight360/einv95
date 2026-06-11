# Phase 1 — CSS Variables & Base Typography
**~20k tokens total | Files: app.css, pages.css**
**Prerequisite: none**

## Goal
Establish the design token foundation: CSS custom properties, typography scale, and base spacing. This is the CSS-only phase — no PHP files touched.

## Files to Change
| File | What changes |
|------|-------------|
| `assets/css/app.css` | Rewrite `:root` block + typography rules |
| `assets/css/pages.css` | Add `.page-toolbar`, `.breadcrumb`, `.page-title` rules |

---

## Checklist

### 1.1 — `:root` Design Tokens (app.css)
Replace the existing `:root` block with this complete token set:

```css
:root {
  /* Surfaces */
  --bg:         #0f1117;
  --surface:    #181c27;
  --surface-2:  #1e2333;
  --surface-3:  #252b3b;
  --card:       #1e2333;
  --border:     #2a3045;
  --border-2:   #323a52;

  /* Accent */
  --accent:         #4f8ef7;
  --accent-hover:   #3a7ef0;
  --accent-subtle:  rgba(79,142,247,.12);

  /* Text */
  --text-1:  #e8ecf4;
  --text-2:  #9aa3b8;
  --text-3:  #5c6680;

  /* Status */
  --success:        #22c55e;
  --success-subtle: rgba(34,197,94,.12);
  --warning:        #f59e0b;
  --warning-subtle: rgba(245,158,11,.12);
  --danger:         #ef4444;
  --danger-subtle:  rgba(239,68,68,.12);
  --info:           #06b6d4;
  --info-subtle:    rgba(6,182,212,.12);

  /* Badges */
  --badge-paid:     #22c55e;
  --badge-partial:  #f59e0b;
  --badge-draft:    #5c6680;
  --badge-sent:     #4f8ef7;
  --badge-overdue:  #ef4444;
  --badge-void:     #374151;

  /* Layout */
  --sidebar-w:      220px;
  --sidebar-w-sm:   52px;
  --topbar-h:       48px;
  --content-pad:    16px;

  /* Typography */
  --font:       'IBM Plex Sans', system-ui, sans-serif;
  --font-mono:  'IBM Plex Mono', 'Fira Code', monospace;
  --text-xs:    11px;
  --text-sm:    12px;
  --text-base:  13px;
  --text-md:    14px;
  --text-lg:    16px;

  /* Radius */
  --radius-sm:  4px;
  --radius:     6px;
  --radius-lg:  10px;

  /* Shadow */
  --shadow-sm:  0 1px 3px rgba(0,0,0,.4);
  --shadow:     0 4px 12px rgba(0,0,0,.5);
  --shadow-lg:  0 8px 28px rgba(0,0,0,.6);

  /* Transitions */
  --t-fast:  120ms ease;
  --t:       200ms ease;
}
```

### 1.2 — Base Typography (app.css)
Replace the `body` + heading rules with:

```css
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

html { font-size: 13px; -webkit-text-size-adjust: 100%; }

body {
  font-family: var(--font);
  font-size: var(--text-base);
  line-height: 1.5;
  color: var(--text-1);
  background: var(--bg);
  -webkit-font-smoothing: antialiased;
}

h1 { font-size: 18px; font-weight: 600; }
h2 { font-size: 15px; font-weight: 600; }
h3 { font-size: 13px; font-weight: 600; }
h4 { font-size: 12px; font-weight: 600; }

a { color: var(--accent); text-decoration: none; }
a:hover { color: var(--accent-hover); }

.mono { font-family: var(--font-mono); font-size: 12px; }
.text-right  { text-align: right; }
.text-center { text-align: center; }
.text-sm  { font-size: var(--text-sm); }
.text-xs  { font-size: var(--text-xs); }
.text-muted { color: var(--text-3); }
.text-danger { color: var(--danger); }
.text-success { color: var(--success); }
.text-warning { color: var(--warning); }
.fw-600 { font-weight: 600; }
.ml-auto { margin-left: auto; }
```

### 1.3 — Badge System (app.css)
Replace or add badge styles:

```css
.badge {
  display: inline-flex;
  align-items: center;
  padding: 2px 7px;
  border-radius: 10px;
  font-size: 10.5px;
  font-weight: 600;
  letter-spacing: .03em;
  white-space: nowrap;
}
.badge-paid     { background: var(--success-subtle); color: var(--success); }
.badge-partial  { background: var(--warning-subtle); color: var(--warning); }
.badge-draft    { background: rgba(92,102,128,.15);  color: var(--text-3); }
.badge-sent     { background: var(--accent-subtle);  color: var(--accent); }
.badge-overdue  { background: var(--danger-subtle);  color: var(--danger); }
.badge-void     { background: rgba(55,65,81,.2);     color: var(--text-3); }
.badge-active   { background: var(--success-subtle); color: var(--success); }
.badge-inactive { background: rgba(92,102,128,.15);  color: var(--text-3); }
.badge-pending  { background: var(--warning-subtle); color: var(--warning); }
.badge-info     { background: var(--info-subtle);    color: var(--info); }
```

### 1.4 — Utility Classes (app.css)
```css
/* Spinner */
.spinner-sm {
  display: inline-block;
  width: 14px; height: 14px;
  border: 2px solid rgba(255,255,255,.2);
  border-top-color: #fff;
  border-radius: 50%;
  animation: spin .6s linear infinite;
}
@keyframes spin { to { transform: rotate(360deg); } }

/* Toast */
.toast-container {
  position: fixed; bottom: 20px; right: 20px;
  display: flex; flex-direction: column; gap: 8px;
  z-index: 9999; pointer-events: none;
}
.toast {
  padding: 10px 16px;
  border-radius: var(--radius);
  font-size: var(--text-sm);
  font-weight: 500;
  background: var(--surface-3);
  color: var(--text-1);
  border-left: 3px solid var(--accent);
  box-shadow: var(--shadow);
  animation: toastIn .2s ease;
  pointer-events: auto;
}
.toast.toast-error  { border-left-color: var(--danger); }
.toast.toast-ok     { border-left-color: var(--success); }
@keyframes toastIn { from { opacity:0; transform:translateY(8px); } to { opacity:1; transform:none; } }
```

### 1.5 — Page Toolbar (pages.css)
Replace entire `pages.css` with:

```css
/* Page Toolbar — sticky strip above content */
.page-toolbar {
  position: sticky; top: var(--topbar-h);
  z-index: 10;
  background: var(--bg);
  border-bottom: 1px solid var(--border);
  padding: 8px var(--content-pad);
  display: flex; flex-direction: column; gap: 2px;
}
.breadcrumb {
  display: flex; align-items: center; gap: 6px;
  font-size: var(--text-xs); color: var(--text-3);
  line-height: 1;
}
.breadcrumb a { color: var(--text-3); }
.breadcrumb a:hover { color: var(--text-2); }
.breadcrumb .sep::before { content: '/'; }

.toolbar-row {
  display: flex; align-items: center; gap: 8px;
}
.page-title {
  font-size: 15px; font-weight: 600; color: var(--text-1);
  margin: 0; flex: 1;
}
.page-actions {
  display: flex; align-items: center; gap: 6px; margin-left: auto;
}

/* Filter strip — flat, no card */
.filter-strip {
  display: flex; align-items: center; gap: 6px;
  padding: 8px var(--content-pad);
  background: var(--bg);
  border-bottom: 1px solid var(--border);
  flex-wrap: wrap;
}
.filter-strip .form-control { height: 30px; font-size: var(--text-sm); padding: 0 8px; }
.filter-strip input[type=date] { width: 130px; }
.filter-strip select { min-width: 120px; }
.filter-strip .btn-link { font-size: var(--text-sm); color: var(--text-3); white-space: nowrap; }
.filter-strip .btn-link:hover { color: var(--danger); }
```

---

## Test After Phase 1
- [ ] Open any page — background is `#0f1117`, sidebar still visible
- [ ] Text is `#e8ecf4`, muted text is `#9aa3b8`
- [ ] Badges display with correct subtle bg + colored text
- [ ] No layout breakage (this phase is additive token changes)

## Handoff
> Phase 1 done. CSS tokens, typography, badges, spinner, toast, page-toolbar in pages.css all set. Starting Phase 2 — Layout Shell.
