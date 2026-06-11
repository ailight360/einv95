# einv ERP Redesign — Phase 1: Design Foundation
**Status: ⬜ NOT STARTED**
**Estimated session time: 1 chat session**
**Prerequisite: None**

---

## 🎯 Goal
Update CSS design tokens to match the compact enterprise spec. Merge conflicting badge definitions. Establish the `.filter-strip` component. No PHP changes — CSS only.

## 📂 Files to Change
| File | Change |
|------|--------|
| `assets/css/app.css` | Update CSS custom properties + merge badge classes + add new components |
| `assets/css/pages.css` | Merge conflicting badge/stat-card definitions into app.css, then trim |

## ✅ Checklist

### 1.1 — CSS Custom Properties (`:root`)
Update these token values in `app.css`:

| Token | Old Value | New Value |
|-------|-----------|-----------|
| `--sidebar-w` | `230px` | `220px` |
| `--sidebar-w-collapsed` | `60px` | `52px` |
| `--topbar-h` | `56px` | `44px` |
| `--radius` | `8px` | `6px` |
| `--radius-lg` | `12px` | `8px` |
| Add `--radius-sm` | — | `4px` |
| Add `--toolbar-h` | — | `40px` |
| Add `--header-total` | — | `84px` |
| Add `--content-pad` | — | `14px 16px` |
| Add `--surface-3` | — | `#e8eaed` |
| Add `--border-strong` | — | `#b0b8c1` |
| Add `--text-4` | — | `#9ca3af` |

### 1.2 — Component Heights
In `app.css`, update:
- `.form-control`, `select`, `input` → `height: 30px`, `padding: 6px 10px`
- `.btn` → `height: 30px`, `padding: 6px 14px`, `font-size: 12.5px`
- `.btn-sm` → `height: 26px`, `padding: 4px 10px`, `font-size: 12px`
- Add `.btn-xs` → `height: 22px`, `padding: 2px 7px`, `font-size: 11px`
- Add `.btn-icon` → `height: 30px`, `width: 30px`, `padding: 6px`

### 1.3 — Badge Merge
**Problem:** `pages.css` defines `.badge-info`, `.badge-warning`, `.badge-success`, `.badge-danger` with borders. `app.css` defines the same classes differently. They conflict.

**Fix:** Move all badge definitions into `app.css` as a single unified block. Add missing badges:
- `.badge-teal` (for "Delivered" status)
- `.badge-purple` (for "Locked" status)
- Remove border from all `.badge-*` — background + text color only at `10.5px / 600 weight`
- After merging, delete the badge section from `pages.css`

### 1.4 — Typography Scale
In `app.css`:
- Page title: `15px / 700`
- Section title: `13px / 600`
- Table `th`: `10.5px / 600 / uppercase / letter-spacing: 0.04em`
- Table `td`: `12.5px / 400`
- Form label: `11.5px / 500`
- KPI value: `20px / 700`
- KPI label: `10px / 600`
- Breadcrumb: `11.5px / 400 / --text-3`

### 1.5 — Filter Strip Component
Add to `app.css` (new component, no card wrapper):
```css
.filter-strip {
  display: flex;
  gap: 8px;
  align-items: flex-end;
  flex-wrap: wrap;
  padding: 0 0 10px 0;
}
.filter-strip .form-control,
.filter-strip select { height: 30px; }
```

### 1.6 — Table Density
Update `.data-table` in `app.css`:
- `th` padding: `8px 10px` (from `10px 14px`)
- `td` padding: `7px 10px` (from `10px 14px`)
- Row height becomes ~34px automatically from padding + 12.5px line height
- Add `.mono` utility: `font-family: 'IBM Plex Mono', monospace`
- Amount/quantity/code/date cells should use `.mono` class

### 1.7 — Tooltip Component
Add CSS-only tooltip to `app.css`:
```css
[data-tooltip] { position: relative; }
[data-tooltip]::after {
  content: attr(data-tooltip);
  position: absolute; bottom: calc(100% + 5px); left: 50%;
  transform: translateX(-50%);
  background: var(--text); color: var(--surface);
  padding: 3px 7px; border-radius: var(--radius-sm);
  font-size: 11px; white-space: nowrap;
  pointer-events: none; opacity: 0;
  transition: opacity .15s; z-index: 1000;
}
[data-tooltip]:hover::after { opacity: 1; }
```

### 1.8 — pages.css Cleanup
After merging badges into `app.css`:
- Remove the duplicate badge block from `pages.css`
- Remove `.stat-card` / `.stat-value` from `pages.css` (rename usages or move to a `statement-specific` section)
- Keep only truly page-specific styles in `pages.css`

## 🧪 Test After Phase 1
- [ ] All pages load without visual regression
- [ ] Topbar visually shorter (44px)
- [ ] Inputs/buttons visually shorter (30px)
- [ ] Table rows visually tighter (~34px)
- [ ] No badge styling conflicts visible
- [ ] `.filter-strip` renders flat (no card box around it) — verify on `expense/index.php`

## 📝 Handoff for Phase 2
Tell next chat:
> "Phase 1 complete. app.css and pages.css updated with new tokens, merged badges, and filter-strip component. Starting Phase 2: Layout System (page-toolbar, sidebar collapse, card/padding updates)."

---
*Part of erp_master-Plan.md → Section 19, Phase 1*
