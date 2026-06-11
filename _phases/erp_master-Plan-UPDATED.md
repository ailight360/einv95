
# einv ERP — Complete Redesign Master Plan
### R.M. Poly & Packaging — Enterprise UI/UX Blueprint
**Version 1.0 | Authored for Solo Developer Implementation**

---

## Table of Contents

1. [Executive Summary](#1-executive-summary)
2. [ERP Information Architecture](#2-erp-information-architecture)
3. [ERP Layout Framework](#3-erp-layout-framework)
4. [Compact Enterprise Design Rules](#4-compact-enterprise-design-rules)
5. [Dashboard Redesign](#5-dashboard-redesign)
6. [Inventory Management Redesign](#6-inventory-management-redesign)
7. [Sales Module Redesign](#7-sales-module-redesign)
8. [Purchasing Module Redesign](#8-purchasing-module-redesign)
9. [Finance Module Redesign](#9-finance-module-redesign)
10. [HR Module Redesign](#10-hr-module-redesign)
11. [Administration Module Redesign](#11-administration-module-redesign)
12. [Enterprise Design System](#12-enterprise-design-system)
13. [Component Library Standards](#13-component-library-standards)
14. [Table Design Standards](#14-table-design-standards)
15. [Form Design Standards](#15-form-design-standards)
16. [Report & Ledger Design Standards](#16-report--ledger-design-standards)
17. [Responsive Strategy](#17-responsive-strategy)
18. [Future Scalability Plan](#18-future-scalability-plan)
19. [Implementation Roadmap](#19-implementation-roadmap)
20. [Final ERP UI/UX Specification](#20-final-erp-uiux-specification)

---

# 1. Executive Summary

## Redesign Vision

The einv ERP for R.M. Poly & Packaging is a solid, custom-built system with genuine enterprise intent. It uses IBM Plex Sans, a dark sidebar with accent-tinted background, CSS variables, a clean data-table system, and a well-structured AJAX-first interaction model. The codebase is clean and clearly the work of a developer who understands enterprise patterns.

However, after deep analysis of every module — from `header.php` to `monthly.php`, `billing/index.php`, `work_order/index.php`, `settings/index.php`, and `app.css` (1,974 lines) — a set of structural, density, and consistency gaps have been identified that, when resolved, will transform this from a competent custom ERP into a polished enterprise tool.

## Current Identified Issues

**Information Density**
- `page-content` padding is 24px on desktop — generous for operational staff who need data, not breathing room.
- Stat cards use `font-size: 24px` for values and `minmax(190px, 1fr)` grid — too large, too few KPIs visible at once.
- Card padding is 20px 24px — enterprise tools use 12px 16px for data panels.
- Table row padding is 10px 14px per cell — SAP Business One uses 6–8px.

**Navigation**
- The sidebar mixes unrelated sections in a flat list. "COA" appears under "Stock Transactions" — a conceptually wrong grouping (COA is a finance tool, not a stock tool).
- No collapsible sub-navigation. All items are top-level; future module growth will overflow the sidebar.
- No breadcrumb system — users lose context on deep sub-pages (ledger.php, statement.php, view.php).
- No global search — finding a specific invoice, work order, or party requires navigating to each module individually.
- No favorites or quick-access system for power users.

**Workflow Efficiency**
- Filter bars use a separate `.card` element with full card padding, pushing the data table ~80px further down the page.
- No inline row editing — every edit opens a full modal even for single-field changes (e.g., work order status).
- The "Billing Invoices" page has Party Ledger buried as a text link in the page header — not in the sidebar as a primary nav item.
- The salary workflow (monthly.php) places month/year selectors in a card with 20px padding above the main data grid, consuming significant vertical space.
- Modal forms for billing, quotations, and stock out are a single-scroll form — no step/section grouping makes them cognitively heavy.

**Consistency Gaps**
- `.page-subtitle` exists on some pages but not all.
- Filter bars are sometimes inside `.card` wrappers, sometimes in plain divs with inline styles.
- Work order tabs use `.wo-tab-active` (a page-specific class) instead of the global `.tab-btn.active` system.
- Status badges use multiple competing patterns: `.badge` + `.badge-*` globally, but statement.php defines its own `.stat-card`, `.stat-value` that conflict with the dashboard's `.stat-card`, `.stat-value`.
- The `expense` summary uses a separate modal triggered by `#btnExpSummary` — this data belongs on the page as a collapsible panel, not hidden behind a button.

**Missing Enterprise Patterns**
- No sticky filter toolbar (filters scroll away with the page).
- No column visibility toggle on wide tables.
- No bulk-action row selection on any table.
- No export button on any table (CSV/PDF).
- No keyboard shortcut system.
- No "New [Record]" keyboard shortcut (e.g., `N` to open new invoice modal).

## Redesign Objectives

1. Increase visible data per screen by 35–50% through density improvements.
2. Unify all module layouts under a single page-frame standard.
3. Introduce a 3-level navigation hierarchy with collapsible groups.
4. Add global search, breadcrumbs, and a favorites bar.
5. Establish a strict component library that eliminates one-off inline styles.
6. Reduce the click count for the 10 most common daily operations.
7. Make the sidebar navigation semantically correct (COA → Finance, not Stock Transactions).
8. Create a scalable design token system for future modules.

## Expected Business Benefits

- Staff complete daily data entry faster, reducing overtime risk.
- Fewer navigation errors — users stay oriented through breadcrumbs and active highlights.
- New modules can be added by any developer following this blueprint with zero design decisions required.
- Professional appearance suitable for client-facing screen sharing during quotations or invoices.
- Reduced training time for new staff — consistent patterns mean learning one module teaches all modules.

---

# 2. ERP Information Architecture

## Revised Module Hierarchy

The current sidebar has a structural error: COA (Chart of Accounts) is grouped under "Stock Transactions." COA is a Finance tool. This is corrected below. The sidebar is reorganized into 6 semantic groups.

```
DASHBOARD
  └─ Home (/)

INVENTORY
  ├─ Stock Overview      (current: Inventory)
  ├─ Materials           (current: Material)
  ├─ Resin               (current: Resin)
  └─ Product Groups      (currently in Settings — promote to dedicated view)

STOCK TRANSACTIONS
  ├─ Goods Received (GRN)      (current: stock_in)
  ├─ Delivery Challans (DC)    (current: stock_out)
  └─ Work Orders

SALES
  ├─ Quotations
  ├─ Sales Invoices            (current: Billing Invoices)
  └─ Party Ledger

PURCHASES
  ├─ Supplier Ledger
  └─ [Future: Purchase Orders]

FINANCE
  ├─ Expenses
  ├─ COA                       (moved from Stock Transactions)
  └─ [Future: P&L, Balance Sheet]

HUMAN RESOURCES
  ├─ Employees
  ├─ Monthly Salary
  └─ Salary Advances

SYSTEM
  ├─ Users
  ├─ Settings
  └─ Audit Log
```

## Sidebar Structure

**Desktop (expanded):** Fixed left sidebar, 220px wide. Each group has a collapsible toggle. Collapsed state stores in localStorage. Default: all groups expanded.

**Desktop (icon-only):** 52px wide. Icons only with tooltips on hover. Group labels hidden. Active state still highlighted.

**Collapsed groups:** The group label acts as a button. Clicking collapses/expands the submenu. An arrow icon (chevron-right / chevron-down) indicates state.

**Group structure (HTML pattern):**
```
nav-group
  nav-group-toggle   ← clickable label with chevron
  nav-group-items    ← collapsible list of nav-items
    nav-item         ← individual link
```

## Global Search

- Activated by `Ctrl+K` / `Cmd+K` (keyboard) or clicking the search icon in the topbar.
- A centered modal overlay appears with a search input.
- Search scans: invoice numbers, quotation numbers, work order numbers, party names, employee names, audit log entries.
- Results grouped by type: Invoices, Quotations, Work Orders, Parties, Employees.
- Arrow keys navigate results; Enter opens the record.
- No backend full-text index required initially — client-side search across a fetched JSON index per module, refreshed on load.
- **Priority: Phase 3 (Navigation).**

## Breadcrumb System

Every page outputs a 2–3 level breadcrumb directly below the topbar, above `.page-content`.

```
Dashboard > Sales > Quotations
Dashboard > HR > Monthly Salary > June 2026
Dashboard > Inventory > Stock Overview > Ledger — Product A
```

- Breadcrumbs use `aria-label="breadcrumb"` and `aria-current="page"` on the last item.
- Font: 12px, `--text-3` color, `/` separator.
- Height: 32px total (8px top padding, 8px bottom padding, 16px font line).
- The breadcrumb bar is part of a sticky `.page-toolbar` strip that also contains the page title and primary action button.

## Favorites System

- A horizontal "Favorites Bar" below the breadcrumb strip — hidden by default, revealed by a star icon.
- Users click the star on any page to add it to favorites.
- Favorites stored in localStorage (no server persistence needed for v1).
- Maximum 8 favorites displayed.
- Each favorite shows: icon + short label (e.g., "Billing", "June Salary", "Supplier: XYZ").

## Quick Actions System

- A "+" button in the topbar opens a Quick Actions menu with the 5 most common create actions:
  - New Delivery Challan
  - New Sales Invoice
  - New Work Order
  - New Expense
  - New GRN
- Keyboard shortcut: `N` when not in an input field opens this menu.
- These route directly to the relevant page and auto-open the create modal.

---

# 3. ERP Layout Framework

## Exact Dimension Specifications

### Sidebar

|
 State 
|
 Width 
|
|
---
|
---
|
|
 Expanded (default) 
|
`220px`
 (reduced from 230px — saves 10px) 
|
|
 Icon-only collapsed 
|
`52px`
 (reduced from 60px — tighter) 
|

**Why reduce:** 10px gained = more content area. At 1920px, `220px` sidebar leaves `1700px` for content — sufficient. At `1366px`, the difference is meaningful.

### Topbar (Header)

|
 Property 
|
 Value 
|
 Notes 
|
|
---
|
---
|
---
|
|
 Height 
|
`44px`
|
 Reduced from 56px — saves 12px of vertical space 
|
|
 Font size 
|
`13px`
|
 Down from 15px — still readable 
|
|
 Padding 
|
`0 16px`
|
 Down from 0 20px 
|
|
 Position 
|
`sticky; top: 0; z-index: 200`
|
 Already correct 
|

**The 12px topbar height reduction means ~1 extra table row is visible on every page, all day.**

### Page Toolbar (new component — replaces page-header)

A sticky secondary toolbar directly below the topbar. Contains: breadcrumbs (left), page title (center or left after breadcrumb), primary action button (right).

|
 Property 
|
 Value 
|
|
---
|
---
|
|
 Height 
|
`40px`
|
|
 Background 
|
`var(--surface)`
|
|
 Border bottom 
|
`1px solid var(--border)`
|
|
 Padding 
|
`0 16px`
|
|
 Position 
|
`sticky; top: 44px; z-index: 190`
|

This replaces the current `.page-header` div which uses `margin-bottom: 20px` and is not sticky. Making it sticky means the New button is always accessible without scrolling.

### Content Container

|
 Property 
|
 Value 
|
 Notes 
|
|
---
|
---
|
---
|
|
 Padding 
|
`14px 16px`
|
 Down from 
`24px`
 — significant density gain 
|
|
 Max width 
|
`none`
 (full width) 
|
 Enterprise tools use full width 
|
|
 Min width 
|
`0`
 (already correct) 
|
|

### Section Spacing

|
 Element 
|
 Value 
|
 Notes 
|
|
---
|
---
|
---
|
|
 Between cards 
|
`10px`
|
 Down from ~20px 
|
|
 Between filter bar and table 
|
`8px`
|
|
|
`.section-sep`
 height 
|
`1px`
|
 Already correct 
|
|
 Card padding (data panels) 
|
`0`
 (table flush) or 
`12px 14px`
|
 Down from 
`20px 24px`
|

### Form Layouts

- **Create / Edit forms:** Always in a modal or a split-pane slide-in, never a full page unless the form has 15+ fields.
- **Modal width:** `680px` max (existing: `95vw` — keep as is, improve `max-width`).
- **Multi-column forms:** 2-column for short fields (date, number, select), 1-column for text areas and notes.
- **Field gap:** `10px` vertical, `12px` horizontal in grid.

### Table Layouts

|
 Property 
|
 Value 
|
|
---
|
---
|
|
`th`
 padding 
|
`8px 10px`
 (from 10px 14px) 
|
|
`td`
 padding 
|
`7px 10px`
 (from 10px 14px) 
|
|
 Font size (td) 
|
`12.5px`
|
|
 Font size (th) 
|
`10.5px`
|
|
 Row height (approximate) 
|
`34px`
 (from ~42px) 
|
|
 Sticky header 
|
`position: sticky; top: 84px`
 (topbar + toolbar) 
|

**Density math:** At 1920×1080, with topbar (44px), toolbar (40px), filter strip (44px), content padding (14px × 2 = 28px), table header (26px), and pagination (34px), usable table body height is approximately **860px**. At 34px per row, **25 rows** are visible without scrolling. Current design shows ~17 rows.

### Modal Layouts

|
 Property 
|
 Value 
|
|
---
|
---
|
|
 Max width 
|
`720px`
|
|
 Max height 
|
`88vh`
|
|
 Header height 
|
`48px`
|
|
 Footer height 
|
`52px`
|
|
 Body padding 
|
`16px 20px`
|
|
 Border radius 
|
`10px`
|

---

# 4. Compact Enterprise Design Rules

## Measurable Standards

These are absolute, non-negotiable values. Every developer must follow them.

### Typography Scale

|
 Role 
|
 Size 
|
 Weight 
|
 Color Token 
|
|
---
|
---
|
---
|
---
|
|
 Page title 
|
`15px`
|
`700`
|
`--text`
|
|
 Section title 
|
`13px`
|
`600`
|
`--text`
|
|
 Table header (th) 
|
`10.5px`
|
`600`
|
`--text-2`
|
|
 Table cell (td) 
|
`12.5px`
|
`400`
|
`--text`
|
|
 Form label 
|
`11.5px`
|
`500`
|
`--text-2`
|
|
 Form input 
|
`13px`
|
`400`
|
`--text`
|
|
 Button 
|
`12.5px`
|
`500`
|
 depends 
|
|
 Badge 
|
`10.5px`
|
`600`
|
 depends 
|
|
 Breadcrumb 
|
`11.5px`
|
`400`
|
`--text-3`
|
|
 KPI value (large) 
|
`20px`
|
`700`
|
`--text`
|
|
 KPI label 
|
`10px`
|
`600`
|
`--text-3`
|
|
 Footnote / meta 
|
`11px`
|
`400`
|
`--text-3`
|

### Component Heights

|
 Component 
|
 Height 
|
|
---
|
---
|
|
 Input (form-control) 
|
`30px`
 (from 38px — 
`padding: 6px 10px`
) 
|
|
 Select 
|
`30px`
|
|
 Button (default) 
|
`30px`
 (
`padding: 6px 14px`
) 
|
|
 Button (small 
`.btn-sm`
) 
|
`26px`
 (
`padding: 4px 10px`
) 
|
|
 Button (extra small 
`.btn-xs`
) 
|
`22px`
 (
`padding: 2px 7px`
) 
|
|
 Table row 
|
`34px`
 approximate 
|
|
 Topbar 
|
`44px`
|
|
 Page toolbar 
|
`40px`
|
|
 Sidebar nav item 
|
`34px`
 (
`padding: 8px 14px`
) 
|
|
 Filter strip 
|
`44px`
|
|
 Pagination 
|
`30px`
 buttons 
|

### Card / Panel Padding

|
 Panel type 
|
 Padding 
|
|
---
|
---
|
|
 Data panel (wraps a table) 
|
`0`
 — table fills edge-to-edge 
|
|
 KPI card 
|
`10px 14px`
|
|
 Filter bar 
|
`10px 14px`
 (inline with inputs, no extra card wrapper) 
|
|
 Form section 
|
`14px 16px`
|
|
 Modal body 
|
`16px 20px`
|
|
 Settings section 
|
`14px 18px`
|

### Grid Spacing

|
 Context 
|
 Gap 
|
|
---
|
---
|
|
 KPI card grid 
|
`10px`
|
|
 Form field grid 
|
`10px`
|
|
 Filter bar inline 
|
`8px`
|
|
 Content card rows 
|
`10px`
|

### Margins

|
 Element 
|
 Margin 
|
|
---
|
---
|
|
 Between filter bar and table 
|
`8px`
|
|
 Between page sections 
|
`10px`
|
|
 Between KPI row and content 
|
`12px`
|
|
`.page-content`
 padding 
|
`14px 16px`
|

### Maximum Information on 1920×1080

Target layout at 1920×1080 with sidebar expanded:

```
Topbar:              44px   (sticky)
Page toolbar:        40px   (sticky, below topbar)
Content begins:      84px from top
Page padding top:    14px
Filter strip:        30px inputs + 10px padding above/below = ~50px
Gap:                 8px
Table header:        26px   (sticky)
Table body rows:     ~876px available → 25–27 rows at 34px each
Pagination:          30px
Status bar:          hidden or 0
Page padding bottom: 14px
─────────────────────────────────────────────────────
Total:               1080px ✓
```

---

# 5. Dashboard Redesign

## Philosophy

The current dashboard has the right data (sales stats, stock in/out, materials, expenses, recent log) but the layout is too generous. KPI cards are too large, and sections stack vertically, requiring scrolling.

The redesigned dashboard fits all critical operational data in a single 1080p screen with zero scrolling when the filter is set to "Today" or "This Month."

## Layout Wireframe (1920×1080, sidebar expanded)

```
┌──────────────────────────────────────────────────────────────────────┐
│ TOPBAR (44px) — App name breadcrumb | Search | Theme | User | Logout │
├──────────────────────────────────────────────────────────────────────┤
│ PAGE TOOLBAR (40px) — Dashboard | [This Month ▼] [Today ▼]           │
├──────────────────────────────────────────────────────────────────────┤
│ KPI ROW — 8 cards in 1 row (10px gap, 14px top padding)              │
│ [Billed ৳] [Paid ৳] [Due ৳] [Invoices] [Overdue] [GRN Qty] [DC Qty] [WO Open] │
├─────────────────────────────────────┬────────────────────────────────┤
│ COLUMN A (55%)                      │ COLUMN B (45%)                 │
│                                     │                                │
│ ┌─ Outstanding Invoices ──────────┐ │ ┌─ Recent Activity ──────────┐ │
│ │ Mini table: Party, Amount, Due  │ │ │ 6 rows: User, Action, Time │ │
│ │ 8 rows × 34px = 272px          │ │ │ 6 × 34px = 204px           │ │
│ └────────────────────────────────┘ │ └────────────────────────────┘ │
│                                     │                                │
│ ┌─ Active Work Orders ────────────┐ │ ┌─ Inventory Alerts ─────────┐ │
│ │ WO, Party, Due, Status, %      │ │ │ Products with qty < 0      │ │
│ │ 6 rows × 34px = 204px          │ │ │ 5 rows × 34px = 170px      │ │
│ └────────────────────────────────┘ │ └────────────────────────────┘ │
│                                     │                                │
│ ┌─ Recent GRN / DC ───────────────┐ │ ┌─ Expense Summary ──────────┐ │
│ │ Tabbed: GRN | Delivery          │ │ │ Bar or list: Cat, Amount   │ │
│ │ 5 rows × 34px = 170px           │ │ │ Top 5 cats this month      │ │
│ └────────────────────────────────┘ │ └────────────────────────────┘ │
│                                     │                                │
│                                     │ ┌─ HR Snapshot ──────────────┐ │
│                                     │ │ Active employees, Pending  │ │
│                                     │ │ advances, Month status     │ │
│                                     │ └────────────────────────────┘ │
└─────────────────────────────────────┴────────────────────────────────┘
```

## KPI Card Design

8 KPI cards in a single `grid-cols-8` row. Each card:

- Width: `~200px` (auto, flex-fill)
- Height: `72px`
- Padding: `10px 14px`
- Left border: `3px solid var(--accent-color-variant)`
- Layout: `KPI label (10px) | KPI value (20px mono) | KPI sub (11px)`
- No hover transform animation — static for data density

Cards (left to right):
1. **Month Billed** (blue) — total invoiced this month
2. **Month Collected** (green) — payments received
3. **Outstanding** (red) — unpaid balance
4. **Invoices** (teal) — count this month
5. **Overdue** (orange) — count past due date
6. **GRN Qty** (indigo) — stock received this month
7. **DC Qty** (purple) — stock dispatched this month
8. **Open WOs** (gray) — active work orders

## Outstanding Invoices Panel

Compact table:

|
 Party 
|
 Invoice # 
|
 Amount 
|
 Due 
|
 Status 
|
|
---
|
---
|
---
|
---
|
---
|
|
 (company) 
|
 (inv no) 
|
 ৳ (amount) 
|
 (date) 
|
 badge 
|

- Max 8 rows shown
- Link "View all →" at bottom right
- Click row → opens billing invoice page filtered to that party
- Sort by due date ascending (most urgent first)

## Work Orders Panel

|
 WO # 
|
 Customer 
|
 Due 
|
 Status 
|
 Progress 
|
|
---
|
---
|
---
|
---
|
---
|
|
 (number) 
|
 (name) 
|
 (date) 
|
 badge 
|
 progress bar 
|

- Max 6 rows
- Progress bar: `width: 80px; height: 4px` — compact
- Click row → opens work order view

## Inventory Alerts Panel

Shows products with `net_qty < 0` (currently computable from the inventory module logic):

|
 Product 
|
 Net Qty 
|
 UoM 
|
|
---
|
---
|
---
|
|
 (name) 
|
`-12.5`
 (red) 
|
 KG 
|

- If no negative stock: show "✓ All stock levels positive" in green.
- Max 5 rows.

## Expense Summary Panel

List view (not chart — charts are too heavy for compact design):

|
 Category 
|
 This Month 
|
|
---
|
---
|
|
 (cat name) 
|
 ৳ (amount) 
|

- Top 5 categories by spend
- Total row at bottom

## HR Snapshot Panel

Small info strip:

- Active Employees: N
- Pending Advances: N (link → advances list)
- This Month Salary: Draft / Approved / Not Started
- Link: Open Monthly Salary →

## Recent Activity Panel

Current activity log shows 6 rows — keep. Columns: Action type badge, User, Detail, Time ago.

---

# 6. Inventory Management Redesign

## Module Overview

The inventory module has three distinct data types: product stock tracking, material records, and resin records. They are logically separate and correctly separated in the sidebar. The core issue is layout density and missing workflow shortcuts.

## Stock Overview (inventory/index.php)

**Current issues:**
- Table renders all products in a flat list with no quick filter by product type or zero-stock hiding buried as a checkbox.
- No quick ledger link per product from the table row.
- Print is done via `window.print()` — which is fine but lacks a dedicated print preview.

**Recommended layout:**

```
PAGE TOOLBAR: Stock Overview | [Hide Zero Stock ☑] [Print ⎙] [Ledger View →]

FILTER STRIP: [Search product...] [Group ▼: All | Single | Grouped]

TABLE (sticky header):
  Product Name | Type | Net Qty | UoM | GRN (month) | DC (month) | Action
  ─────────────────────────────────────────────────────────────────────────
  (product)    | pill  | 1,240   | KG  | +320        | -180       | [Ledger]
```

- "Net Qty" negative values: red text, red row tint (already exists as `.neg-row` — keep).
- "GRN (month)" and "DC (month)" are new addition — show this month's movement inline. Gives ops manager immediate production context.
- [Ledger] button: opens `inventory/ledger.php?product_id=X` in a new tab or a slide-over panel.
- Group Ledger: `inventory/group_ledger.php` — accessible from the page header, not buried.

**Implementation priority: Medium** — current design works, these are enhancements.

## Materials (material/index.php)

**Current issues:**
- Material records use a dynamic header pattern (flexible columns). The filter/table layout should mirror the stock overview pattern for consistency.

**Recommended layout:**

```
PAGE TOOLBAR: Materials | [+ New Material Record]

FILTER STRIP: [Search...] [Transaction ▼: All | In | Out] [Date From] [Date To]

TABLE:
  Date | Shift | Transaction | Source | [Dynamic material columns...] | Total | Actions
```

- Column visibility toggle (gear icon): allows user to hide material columns they don't use daily.
- Totals row at bottom showing sum per column for the filtered period.

## Resin (resin/index.php)

**Current issues:**
- Fixed columns (PP, LLDPE, HDPE, FG PP, TPT, CC, Bags, KGs) make the table very wide on smaller screens.
- No date range filter is visible in the current structure.

**Recommended layout:**

```
PAGE TOOLBAR: Resin | [+ New Resin Entry]

FILTER STRIP: [Transaction ▼] [Source ▼] [Date From] [Date To] [Shift ▼]

TABLE (horizontal scroll allowed):
  Date | Shift | Tx | Source | PP | LLDPE | HDPE | FG PP | TPT | CC | Bags | KGs | Actions
```

- Mono font for all numeric columns.
- Column totals row sticky at the bottom of the visible table (not page bottom) — sum for filtered period.

## Goods Received / GRN (stock_in)

**Current issues:**
- `add.php` is a separate full-page form. This should remain as a page (form is complex), but needs the layout framework applied.

**Recommended layout:**

```
LIST PAGE:
PAGE TOOLBAR: Goods Received | [+ New GRN]

FILTER STRIP: [Search GRN...] [Date From] [Date To] [Shift ▼] [MFG ▼]

TABLE:
  GRN # | Date | Shift | MFG | Items (count) | Total Qty | Actions
  ───────────────────────────────────────────────────────────────────
  (row)  | pill  | pill  |     | 3 items       | 1,240 KG  | [View] [Edit] [Delete]
```

- Clicking a row expands an inline detail strip showing the line items (product, qty, uom) — no modal needed for read-only view.

**ADD/EDIT FORM PAGE:**

```
PAGE TOOLBAR: GRN — Add New | [Save GRN] [Cancel]

HEADER SECTION (2-col grid):
  [Date]  [Shift: Day | Night toggle]  [MFG ▼]

PRODUCT LINES SECTION:
  Line items table with inline add/remove — existing product-row pattern

FOOTER:
  [+ Add Single Product] [+ Add Group Product]   [Save GRN →]
```

## Delivery Challans / DC (stock_out)

Identical pattern to GRN. The add form already has a good structure — apply the new layout framework (reduced padding, sticky toolbar).

## Work Orders (work_order/index.php)

**Current issues:**
- Status tabs and filter card are two separate elements. The status filter should be integrated into the filter strip.
- The filter uses `.card.mb-14` for the filter — should be a flat `.filter-strip`.
- Progress column uses `width: 80px` progress bar — keep, it's compact.

**Recommended layout:**

```
PAGE TOOLBAR: Work Orders | [+ New Work Order]

FILTER STRIP: [Search...] [Party ▼] [Status ▼: All|Pending|In Progress|Ready|Delivered|Cancelled] [Date From] [Date To]

TABLE:
  WO # | Customer | Title | Order Date | Due Date | Priority | Status | Progress | Actions
```

- Inline status change: clicking the status badge opens a small dropdown (not a full modal) to change status. This is the single highest-impact UX improvement for this module.
- Priority badge: Low (gray) / Medium (orange) / High (red).
- Clicking WO # → opens `work_order/view.php` for detailed view.

---

# 7. Sales Module Redesign

## Quotations (quotation/index.php)

**Current issues:**
- Filters are inside a card with full card padding — should be a flat strip.
- "New Quotation" button is only in the page header — should also be accessible via the Quick Actions menu.
- No "Convert to Invoice" quick action from the quotation table row.

**Recommended layout:**

```
PAGE TOOLBAR: Quotations | [+ New Quotation]

FILTER STRIP: [Search...] [Party ▼] [Status ▼] [Date From] [Date To]

TABLE:
  # | Quote No | Date | Valid Until | Party | Total | Status | Actions
  ─────────────────────────────────────────────────────────────────────────
    |          |      |             |       | ৳     | badge  | [View] [Edit] [Print] [Delete]
```

**Quick action additions per row:**
- [Print] → opens `print_quote.php` in new tab
- [Convert to Invoice] (shown only for status: accepted) → creates a draft billing invoice pre-populated from the quotation

**Quotation form modal improvements:**
- Group fields into 2 visual sections: (1) Header — Party, Quote No, Date, Valid Until, Status; (2) Line Items.
- Subtotal / Discount / Tax / Total strip: make it sticky at the bottom of the modal body so it's always visible while editing line items.

## Sales Invoices / Billing (billing/index.php)

**Current issues:**
- The filter for "Historical" invoices is a separate toggle button — confusing. Historical vs. current should be a date range filter.
- Payment recording is hidden inside each invoice row action — should have a dedicated "Record Payment" quick button visible in the table row.
- Party Ledger is accessed via a ghost button in the page header — it should be a primary sidebar nav item (already in the sidebar as `billing_stmt` — the header button is redundant and should be removed).

**Recommended layout:**

```
PAGE TOOLBAR: Sales Invoices | [+ New Invoice]

FILTER STRIP: [Search...] [Party ▼] [Status ▼] [Date From] [Date To] [Show: Current | All ▼]

SUMMARY STRIP (below filter, above table):
  Total Billed: ৳X  |  Collected: ৳X  |  Outstanding: ৳X  |  Overdue: N
  (These are already computed per filter — show them inline, not just on dashboard)

TABLE:
  # | Invoice No | Date | Due Date | Party | Type | Total | Paid | Balance | Status | Actions
  ──────────────────────────────────────────────────────────────────────────────────────────────
    |            |      | (red if past due) |  |  | ৳    | ৳    | ৳       | badge  | [Pay] [Print] [Edit] [Delete]
```

- [Pay] button: opens a compact inline payment form (amount, date, method) — not the full edit modal.
- Due Date: red text + icon if past due.
- Balance column: green if positive (advance), red if due.

## Party Ledger (billing/statement.php)

**Current issues:**
- The stat cards (`.stat-card`) defined in `pages.css` conflict with the global `.stat-card` in `app.css`. These must be unified.
- The party selector requires a full page reload — should be a dynamic AJAX select.

**Recommended layout:**

```
PAGE TOOLBAR: Party Ledger | Party: [Select Party ▼] | [Date From] [Date To] | [Print Statement ⎙]

SUMMARY STRIP:
  Total Billed | Total Paid | Balance Due / Advance   (use global .kpi-strip component)

TABLE (ledger format):
  Date | Ref No | Type | Debit | Credit | Running Balance
  ─────────────────────────────────────────────────────────
  (grouped by month, month subtotal row)

FOOTER:
  Grand Total strip — Billed, Paid, Balance (use global .grand-total-box component)
```

- Running balance column: mono font, bold.
- Month subtotal rows: lightly shaded background, italic.
- Print button → `print_statement.php` — existing, keep.

---

# 8. Purchasing Module Redesign

## Supplier Ledger (supplier_ledger/index.php)

**Current issues:**
- Currently a single-module group with only one page — the "Purchases" nav group has only one item, making it feel sparse.
- The supplier ledger pattern mirrors the party ledger — they should share a unified ledger component.

**Recommended layout:**

```
PAGE TOOLBAR: Supplier Ledger | Supplier: [Select Supplier ▼] | [Date From] [Date To] | [Print Statement ⎙]

FILTER / SUMMARY STRIP:
  Total Purchases | Total Paid | Balance Due

TABLE (ledger format — identical structure to Party Ledger):
  Date | Ref No | Type | Debit | Credit | Running Balance

FOOTER:
  Grand Total strip
```

**Ledger layout:** Identical to Party Ledger. Create a shared `_ledger_table.php` partial that both `billing/statement.php` and `supplier_ledger/statement.php` include. This ensures: one place to fix bugs, one place to update styling.

**Search strategy:**
- Supplier name: typeahead/autocomplete select (not a plain dropdown if there are 20+ suppliers).
- Date range: From / To date pickers, defaults to current month.
- "Last 3 months" / "This year" quick presets as small text buttons next to the date pickers.

**Reporting structure:**
- Print Statement → `print_supplier_statement.php` (existing — keep, apply updated print CSS).
- Future: Add an "Export CSV" option that downloads the filtered ledger rows as CSV.

---

# 9. Finance Module Redesign

## Expenses (expense/index.php)

**Current issues:**
- The Expense Summary is hidden behind a modal button (`#btnExpSummary`). This important data should be accessible without a click.
- Category filter and status filter are correctly in the filter bar — good pattern, keep.
- "Void" status should visually dim the row (opacity 0.6) rather than relying solely on the badge.

**Recommended layout:**

```
PAGE TOOLBAR: Expenses | [+ New Expense]

SUMMARY STRIP (always visible, not modal-gated):
  This Month: ৳X  |  Approved: ৳X  |  Draft: ৳X  |  Top Category: (name)

FILTER STRIP: [Search...] [Category ▼] [Status ▼] [Date From] [Date To]

TABLE:
  # | Exp No | Date | Category | Party | Description | Total | Status | Actions
  ─────────────────────────────────────────────────────────────────────────────────
    |        |      |          |       |             | ৳     | badge  | [Edit] [Print] [Delete]
```

- Void rows: `opacity: 0.55; text-decoration: line-through` on amount.
- [Print] → `print_voucher.php`.
- Category totals: clicking a category badge in the table filters the table to that category.

**Expense Summary (redesigned — was a modal):**
Replace the modal with a collapsible `.summary-panel` below the filter strip. Toggled by a chevron. Shows:

```
┌─ Expense Summary — June 2026 ────────────────────── [▲ Collapse] ─┐
│ Category          | This Month  | Last Month  | % Change           │
│ Transport         | ৳ 45,000    | ৳ 38,000    | +18.4% ↑           │
│ Raw Materials     | ৳ 120,000   | ৳ 115,000   | +4.3% ↑            │
│ Utilities         | ৳ 22,000    | ৳ 22,000    | 0%                 │
│ ─────────────────────────────────────────────────────────────────  │
│ Total             | ৳ 187,000   | ৳ 175,000   | +6.8%              │
└───────────────────────────────────────────────────────────────────┘
```

## COA (coa/index.php)

**Current issues:**
- COA is grouped under "Stock Transactions" in the sidebar. This is semantically wrong — COA is a Finance tool.
- **Fix:** Move COA to the Finance nav group. (Sidebar restructuring — see Section 2.)

**Recommended layout:**

```
PAGE TOOLBAR: Chart of Accounts | [+ New COA Entry] [Print COA ⎙]

FILTER STRIP: [Search...] [Account Type ▼] [Date From] [Date To]

TABLE:
  # | Account Code | Account Name | Type | Debit | Credit | Balance | Actions
```

- Account code: mono font.
- Balance: color-coded (green if positive, red if negative).
- Print → `print_coa.php` (existing).

---

# 10. HR Module Redesign

## Employees (salary/employees.php)

**Current issues:**
- Employee list likely uses a standard table — need to confirm the exact structure from the file.
- The employee profile should show key HR data at a glance: status, salary package, advance balance, last salary month.

**Recommended layout:**

```
PAGE TOOLBAR: Employees | [+ New Employee]

FILTER STRIP: [Search name...] [Status ▼: Active | Inactive | All] [Department ▼]

TABLE:
  # | Name | Designation | Department | Salary Package | Status | Joined | Actions
  ────────────────────────────────────────────────────────────────────────────────────
    |      |             |            | ৳ (base)        | badge  |        | [Edit] [View] [Deactivate]
```

**Employee Detail View (inline expand or side panel):**
When a row is expanded, show:
- Basic Info: Name, designation, department, join date, contact.
- Salary Package: base, OT rate, off days.
- Advance Balance: current outstanding.
- Last 3 months salary: status badges (Draft / Approved / Not Processed).

## Monthly Salary (salary/monthly.php)

**Current issues:**
- Month/year selector is inside a card with full padding — 50px of vertical space for 2 dropdowns.
- The action buttons (Save All Draft, Toggle Bonus, Unlock All, Approve All, Save All, Print Sheet) are all in the page header at once — cognitively overwhelming.
- "Unlock All" and "Approve All" are powerful admin actions that should be guarded by a confirm dialog.

**Recommended layout:**

```
PAGE TOOLBAR: Monthly Salary | Year: [2026 ▼] Month: [June ▼] [Load →] | [Save Draft] [Approve All] [Print Sheet]

ACTION BAR (below toolbar, only when month is loaded):
  Showing: 12 employees | 3 Draft | 2 Approved | 7 Pending | [+ Bonus Toggle]

SALARY TABLE:
  Employee | Days | OT Hrs | Basic | OT Pay | Bonus | Deductions | Net Pay | Status | Actions
  ──────────────────────────────────────────────────────────────────────────────────────────────
  (name)   | [28] | [4.5]  | ৳     | ৳      | [+]   | ৳          | ৳ (bold)| badge  | [Save] [Approve] [Lock]
```

- All numeric cells are inline-editable: clicking a cell activates it for editing (contenteditable or input shown on focus).
- Net Pay column: monospace font, bold, auto-calculated on input change.
- Status badge clickable: Draft → Approved → Locked (admin only).
- [Approve All] button: requires a confirm modal with count of rows that will be approved.
- Print Sheet button only appears after month is loaded (already implemented — keep this behavior).

## Salary Advances (salary/advance.php)

**Recommended layout:**

```
PAGE TOOLBAR: Salary Advances | [+ New Advance]

FILTER STRIP: [Search employee...] [Status ▼: All | Pending | Approved | Recovered] [Date From] [Date To]

SUMMARY STRIP:
  Total Advanced: ৳X  |  Recovered: ৳X  |  Outstanding: ৳X

TABLE:
  # | Employee | Date | Amount | Reason | Recovery Month | Status | Actions
  ─────────────────────────────────────────────────────────────────────────────
    |          |      | ৳      |        |                | badge  | [Edit] [Delete]
```

---

# 11. Administration Module Redesign

## Users (users/index.php)

**Recommended layout:**

```
PAGE TOOLBAR: Users | [+ New User] (admin only)

TABLE:
  # | Name | Username | Role | Last Login | Status | Actions
  ──────────────────────────────────────────────────────────────────────
    |      |          | badge|            | badge  | [Edit] [Reset PW] [Deactivate]
```

- Role badges: Admin (red), Editor (orange), Viewer (blue) — already in `pages.css`, keep.
- [Reset PW] button: admin-only action with confirm dialog.
- Profile page (`users/profile.php`): accessible via topbar avatar click — keep current pattern.

## Settings (settings/index.php)

**Current issues:**
- Settings uses a 2-column grid (`settings-grid`: 220px nav + 1fr content) — this is a good pattern, keep.
- The Settings navigation has 9 items — some can be grouped: Appearance + System = "General", Dropdown Values + Group Products = "Data Management".

**Recommended Settings navigation:**

```
General
  ├─ Appearance (theme, accent, layout)
  └─ System (server info, error log)

Company
  └─ Company Profile

Data Management
  ├─ Dropdown Values
  ├─ Group Products
  └─ Company Manager

Finance
  └─ Expense Categories

Modules
  └─ Module Manager

Data
  └─ Export / Import
```

This reduces 9 flat items to 6 grouped items — easier to navigate.

## Audit Log (activity_log/index.php)

**Recommended layout:**

```
PAGE TOOLBAR: Audit Log | [Date From] [Date To] [Export CSV ⬇]

FILTER STRIP: [Search action/user...] [User ▼] [Module ▼] [Action Type ▼]

TABLE:
  Timestamp | User | Module | Action | Record ID | Details | IP
  ──────────────────────────────────────────────────────────────────
  (datetime) |     |  badge |  badge |           | (detail)|
```

- Timestamp: full datetime, mono font.
- Module badge: color-coded by module.
- Action badge: Create (green), Update (blue), Delete (red), Login (gray).
- Row click: expand inline to show full detail JSON (formatted, not raw).

---

# 12. Enterprise Design System

## Color System

### Semantic Palette (CSS Custom Properties)

```css
:root {
  /* Brand */
  --accent:          #2563eb;     /* Primary blue — keep existing */
  --accent-hover:    #1d4ed8;
  --accent-subtle:   rgba(37, 99, 235, 0.10);

  /* Status */
  --success:         #16a34a;
  --success-subtle:  rgba(22, 163, 74, 0.10);
  --warning:         #d97706;
  --warning-subtle:  rgba(217, 119, 6, 0.10);
  --danger:          #dc2626;
  --danger-subtle:   rgba(220, 38, 38, 0.10);
  --info:            #0891b2;
  --info-subtle:     rgba(8, 145, 178, 0.10);

  /* Neutral surface (Light) */
  --bg:              #f3f4f6;     /* Slightly cooler than current #f5f6f8 */
  --surface:         #ffffff;
  --surface-2:       #f1f3f5;
  --surface-3:       #e8eaed;     /* New — for nested panels */
  --border:          #dde1e7;
  --border-strong:   #b0b8c1;    /* For table header separators */

  /* Text */
  --text:            #111418;
  --text-2:          #4b5563;
  --text-3:          #6b7280;
  --text-4:          #9ca3af;    /* Placeholder, disabled */

  /* Sidebar */
  --sidebar-bg:      #111418;    /* Keep existing dark sidebar */
  --sidebar-text:    #9ca3af;
  --sidebar-hover:   rgba(255, 255, 255, 0.07);
  --sidebar-active:  #ffffff;
  --sidebar-active-bg: var(--accent);

  /* Dimensions */
  --sidebar-w:       220px;
  --sidebar-w-collapsed: 52px;
  --topbar-h:        44px;
  --toolbar-h:       40px;

  /* Radius */
  --radius:          6px;       /* Reduced from 8px — more enterprise */
  --radius-lg:       8px;       /* Reduced from 12px */
  --radius-sm:       4px;       /* New */

  /* Shadow */
  --shadow:          0 1px 3px rgba(0,0,0,0.07), 0 2px 8px rgba(0,0,0,0.04);
  --shadow-md:       0 2px 12px rgba(0,0,0,0.10);
  --shadow-lg:       0 4px 24px rgba(0,0,0,0.13);
}

[data-theme="dark"] {
  --bg:              #0c0e11;
  --surface:         #161a20;
  --surface-2:       #1c2028;
  --surface-3:       #222835;
  --border:          #262d3a;
  --border-strong:   #374050;
  --text:            #e2e8f0;
  --text-2:          #94a3b8;
  --text-3:          #64748b;
  --text-4:          #475569;
}
```

### Status Color Usage Rules

|
 Color 
|
 Use for 
|
|
---
|
---
|
|
`--success`
|
 Paid, Approved, Active, Positive balance, GRN In 
|
|
`--warning`
|
 Draft, Pending, Partial payment, Overdue approaching 
|
|
`--danger`
|
 Overdue, Rejected, Void, Negative stock, Deleted 
|
|
`--info`
|
 In Progress, Sent, Information states 
|
|
`--accent`
|
 Primary actions, Active nav, Focus states, Links 
|
|
`--text-3`
|
 Neutral states: Expired, Cancelled, Muted 
|

## Typography

### Font Family

|
 Role 
|
 Font 
|
 Fallback 
|
|
---
|
---
|
---
|
|
 UI / Body 
|
`IBM Plex Sans`
|
`Inter, system-ui, sans-serif`
|
|
 Numbers / Codes 
|
`IBM Plex Mono`
|
`JetBrains Mono, monospace`
|

**Reasoning:** IBM Plex Sans is already loaded — keep it. The IBM Plex family was designed for IBM's enterprise products. It is highly legible at small sizes, which is critical for dense ERP tables.

### Heading Scale

|
 Element 
|
 Size 
|
 Weight 
|
|
---
|
---
|
---
|
|
 Page title 
|
`15px`
|
`700`
|
|
 Section title 
|
`13px`
|
`600`
|
|
 Card title 
|
`12.5px`
|
`600`
|
|
 Subsection 
|
`12px`
|
`500`
|

No H1–H6 semantic headings needed in application UI (these are for document content). Use semantic `<h2>` for page title, `<h3>` for section title, but style with the above scale.

## Icon System

**Current:** Custom SVG sprite at `assets/icons/icons.svg` with stroke-based icons (stroke-width: 1.8). This is an excellent system — it is lightweight, customizable via CSS `currentColor`, and avoids icon font FOUT issues.

**Recommendation:** Keep the SVG sprite system. Standardize the icon size classes:

|
 Class 
|
 Size 
|
 Use 
|
|
---
|
---
|
---
|
|
`.icon-12`
|
 12×12 
|
 Inline text, tiny badges 
|
|
`.icon-14`
|
 14×14 
|
 Button icons (default) 
|
|
`.icon-16`
|
 16×16 
|
 Table action buttons 
|
|
`.icon-18`
|
 18×18 
|
 Nav icons, topbar icons 
|
|
`.icon-20`
|
 20×20 
|
 Empty state icons 
|
|
`.icon-24`
|
 24×24 
|
 Modal header icons, alerts 
|

**Stroke width standard:**
- 12–16px icons: `stroke-width: 2`
- 18–24px icons: `stroke-width: 1.8`

**Do not use:** Font Awesome, Bootstrap Icons, or other icon fonts. The current SVG sprite approach is superior for this ERP.

---

# 13. Component Library Standards

## Tables

**Purpose:** Primary data display across all modules.

**Size:** Full-width within content area. No fixed max-width.

**Usage rules:**
- Every data table must be wrapped in `.table-shell` (replaces current `.card.p-0-clip` pattern — rename for clarity).
- Sticky thead: `position: sticky; top: calc(var(--topbar-h) + var(--toolbar-h))` = 84px.
- All tables must have a `<caption class="sr-only">` for accessibility.
- Alternating row striping: optional, but if used, `--surface-2` every even row at 50% opacity.
- Hover state: `--surface-2` on `tbody tr:hover` — already correct.

**Best practices:**
- Never put action buttons in the first column.
- Checkbox column (for bulk select) always first.
- Action column always last, right-aligned.
- Numeric columns: right-aligned, mono font.
- Date columns: fixed width ~90px, format `DD MMM YYYY`.

## Forms

**Purpose:** Data creation and editing.

**Size:** Form inputs standardized to `height: 30px` (from current ~38px).

**Usage rules:**
- Labels always above the input, never inside (placeholder is acceptable only for search bars).
- Required fields: asterisk `*` after label in `--danger` color.
- Form groups: `gap: 10px` vertical, `12px` in grid layouts.
- Fieldset grouping: use `<fieldset>` + `<legend>` for logical grouping in large forms.

**Best practices:**
- Tab order must follow visual reading order (left to right, top to bottom).
- Enter key in the last field of a simple form should submit (add `form.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') submitForm() })`).
- Autofocus the first empty field when a modal opens.

## Buttons

**Purpose:** Triggering actions.

**Sizes:**

|
 Class 
|
 Padding 
|
 Height 
|
 Font 
|
 Use 
|
|
---
|
---
|
---
|
---
|
---
|
|
`.btn`
|
`6px 14px`
|
`30px`
|
`12.5px`
|
 Default 
|
|
`.btn-sm`
|
`4px 10px`
|
`26px`
|
`12px`
|
 Secondary actions 
|
|
`.btn-xs`
|
`2px 7px`
|
`22px`
|
`11px`
|
 Table row actions 
|
|
`.btn-icon`
|
`6px`
|
`30px`
|
 — 
|
 Icon-only with border 
|

**Usage rules:**
- One `.btn-primary` per page section maximum.
- Destructive actions: `.btn-danger` with confirm dialog — never fire immediately.
- Loading state: add `.loading` class that adds a spinner and `disabled` attribute.
- Never use `<a>` styled as a button for actions — use `<button>`.

**Variant guide:**

|
 Variant 
|
 When to use 
|
|
---
|
---
|
|
`btn-primary`
|
 The single most important action on the page 
|
|
`btn-ghost`
|
 Secondary / tertiary actions, filter toggles 
|
|
`btn-danger`
|
 Destructive: delete, void 
|
|
`btn-success`
|
 Approve, mark paid 
|
|
`btn-warning`
|
 Caution actions: unlock, override 
|

## Cards

**Purpose:** Grouping related content.

**Sizes:**

|
 Type 
|
 Padding 
|
 Border radius 
|
|
---
|
---
|
---
|
|
 Data panel (table) 
|
`0`
|
`6px`
|
|
 KPI card 
|
`10px 14px`
|
`6px`
|
|
 Form section 
|
`14px 16px`
|
`6px`
|
|
 Info panel 
|
`12px 14px`
|
`6px`
|

**Usage rules:**
- Remove the `box-shadow` from cards in the main content area — border-only is sufficient and avoids visual noise at density.
- Keep `box-shadow` only on: modals, dropdowns, toasts, and the sidebar (implied elevation).
- Do not nest cards more than 1 level deep.

## Dropdowns

**Purpose:** Select from a list of options (context menus, filter selects).

**Size:** Height `30px`, padding `6px 10px`. Chevron icon replaces browser default arrow.

**Usage rules:**
- For more than 20 options: use a searchable select (custom typeahead or a lightweight library like Choices.js — already not used, evaluate `tom-select` as a lightweight option).
- Group-related options with `<optgroup>`.
- Never use a dropdown for binary choices — use a toggle or radio buttons.

## Tabs

**Purpose:** Switching between views within the same page context.

**Size:** Tab button `padding: 8px 14px`, `font-size: 13px`.

**Usage rules:**
- Maximum 6 tabs per tab group.
- Active tab: `border-bottom: 2px solid var(--accent); color: var(--accent)`.
- Tab panels: immediate display (no animation).
- Do not use tabs for navigation between pages — use the sidebar.

**Bug fix:** The work order page uses `.wo-tab-active` — unify to `.tab-btn.active` global class.

## Modals

**Purpose:** Data creation, editing, confirmation.

**Sizes:**

|
 Size 
|
 Max-width 
|
 Use 
|
|
---
|
---
|
---
|
|
 Small 
|
`440px`
|
 Confirm dialogs, simple forms 
|
|
 Medium 
|
`680px`
|
 Standard create/edit forms 
|
|
 Large 
|
`900px`
|
 Complex forms with line items 
|
|
 Full 
|
`95vw`
|
 Document-style editors 
|

**Usage rules:**
- Always trap focus within the modal (keyboard accessibility).
- Close on Escape key.
- Close on backdrop click for non-destructive modals only.
- Confirm dialogs: two buttons only (Cancel + Confirm). Confirm is `.btn-danger` for destructive, `.btn-primary` for regular.
- Large modals (billing, quotation, stock out): always have a sticky footer with the save button. Users should never need to scroll to find the save button.

## Search Bars

**Purpose:** Filtering table data.

**Size:** `height: 30px`, `max-width: 280px`, padded inline icon.

**Usage rules:**
- Always the first element in the filter strip.
- Debounce input: 250ms before firing the filter/search.
- Clear button (×) appears when input is not empty.
- Placeholder: `"Search [entity]…"` — always specific, never generic "Search".

## Filters

**Purpose:** Narrowing table results by dimension.

**Pattern:** Flat `.filter-strip` div — no card wrapper, no extra padding beyond the content area's existing padding.

```
.filter-strip {
  display: flex;
  gap: 8px;
  align-items: flex-end;
  flex-wrap: wrap;
  padding: 0 0 10px 0;   /* bottom only — space from table */
}
```

**Usage rules:**
- Filters update the table on change (no "Apply" button needed for simple selects and text search).
- Date range: two date inputs side by side with a separator "–".
- "Reset filters" link (small, `--text-3` color) appears only when any filter is active.

## Status Badges

**Purpose:** Displaying record state.

**Size:** `padding: 2px 7px; font-size: 10.5px; font-weight: 600; border-radius: 999px`.

**Standard statuses and colors:**

|
 Status 
|
 Badge class 
|
|
---
|
---
|
|
 Draft 
|
`badge-gray`
|
|
 Sent / Pending 
|
`badge-blue`
|
|
 Approved / Paid / Active 
|
`badge-green`
|
|
 Partial 
|
`badge-orange`
|
|
 Overdue / Rejected 
|
`badge-red`
|
|
 Void / Cancelled 
|
`badge-gray`
 (with strikethrough on row) 
|
|
 In Progress 
|
`badge-blue`
|
|
 Ready 
|
`badge-green`
|
|
 Delivered 
|
`badge-teal`
 (new) 
|
|
 Locked 
|
`badge-purple`
 (new) 
|

**Bug fix:** `pages.css` defines `.badge-info`, `.badge-warning`, `.badge-success`, `.badge-danger` with border — these overlap with `app.css` global `.badge-*` classes. **Merge into a single definition in `app.css`.** All badge variants must have the same structure: `background-color (subtle) + text-color + optional border`. Remove the border from status badges for cleaner appearance at small sizes.

## Alerts

**Purpose:** System messages, inline validation errors, page-level warnings.

**Sizes:**

|
 Type 
|
 Use 
|
|
---
|
---
|
|
`.alert-info`
|
 Informational notices 
|
|
`.alert-success`
|
 Success confirmation (prefer toast for transient messages) 
|
|
`.alert-warning`
|
 Caution, data might be stale 
|
|
`.alert-danger`
|
 Error, required action 
|

**Usage rules:**
- Transient success messages: always toast (bottom-right, auto-dismiss after 4 seconds).
- Persistent errors (e.g., form validation summary): inline alert above the form.
- Never show more than one alert of the same type simultaneously.

## Tooltips

**Purpose:** Revealing labels for icon-only buttons or truncated cell content.

**Implementation:** CSS-only tooltip via `data-tooltip` attribute + `::after` pseudo-element. No JavaScript library.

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
  transition: opacity .15s;
  z-index: 1000;
}
[data-tooltip]:hover::after { opacity: 1; }
```

**Usage rules:**
- Required for all icon-only buttons (`[data-tooltip="Delete"]`, `[data-tooltip="Print"]`).
- Never on elements with visible text labels — redundant.

---

# 14. Table Design Standards

## Dense Row Layouts

Every data table in the ERP uses a single row standard:

|
 Element 
|
 Value 
|
|
---
|
---
|
|
`th`
 padding 
|
`8px 10px`
|
|
`td`
 padding 
|
`7px 10px`
|
|
 Row height 
|
`~34px`
 (set by line-height, not height property) 
|
|
 Font size (td) 
|
`12.5px`
|
|
 Font size (th) 
|
`10.5px`
|
|
 th letter-spacing 
|
`0.04em`
|
|
 th text-transform 
|
`uppercase`
|
|
 th font-weight 
|
`600`
|
|
 th color 
|
`var(--text-2)`
|
|
 td color 
|
`var(--text)`
|
|
 Row hover 
|
`background: var(--surface-2)`
|
|
 Row border 
|
`1px solid var(--border)`
 bottom only 
|
|
 Mono font for 
|
 amounts, quantities, codes, dates 
|

## Sticky Headers

```css
.table-shell { overflow-x: auto; border-radius: var(--radius); border: 1px solid var(--border); }
.data-table thead th {
  position: sticky;
  top: 0;            /* Relative to .table-shell scroll container */
  z-index: 10;
  background: var(--surface-2);
}
```

**Note:** For sticky `th` to work inside a scrolling container, `position: sticky` is relative to the nearest scrolling ancestor. The `table-shell` must have `overflow-x: auto` and the sticky `top` is `0` within that container. The entire `.table-shell` sits below the sticky topbar+toolbar — the shell itself scrolls, the header stays at the top of the shell.

## Column Management

- An optional column visibility toggle: gear icon button in the table's top-right corner.
- Clicking opens a small popover with a checklist of column names.
- Hidden columns store their preference in `localStorage` keyed by table ID.
- Only available on tables with 8+ columns.
- **Priority: Phase 8 (Optimization).**

## Search Integration

- Search input is part of the `.filter-strip`, above the table.
- Search fires on input with 250ms debounce.
- Matching text is highlighted in table cells using `<mark>` wrapping — CSS: `mark { background: rgba(255,215,0,0.35); color: inherit; }`
- Search clears when the filter strip's reset link is clicked.

## Filters

- Date range: two `<input type="date">` with `min`/`max` constraints.
- All select filters: change event immediately triggers table reload.
- Filter state is reflected in the URL query string (pushState) so the page can be bookmarked or refreshed without losing filter state.
  - Example: `billing/index.php?company=5&status=overdue&from=2026-01-01&to=2026-06-09`

## Sorting

- Clicking any column header sorts by that column.
- Visual indicator: `▲` / `▼` next to the column header label.
- Default sort: most relevant for each module (e.g., billing: date DESC, inventory: product name ASC).
- Sort state stored in `localStorage` per table.

## Pagination

**Standard:**

|
 Property 
|
 Value 
|
|
---
|
---
|
|
 Default page size 
|
 25 rows 
|
|
 Page size options 
|
 25, 50, 100 
|
|
 Button size 
|
`26px × 26px`
|
|
 Font 
|
`11px`
|
|
 Position 
|
 Below table, left-aligned (count info) + right-aligned (page buttons) 
|

```
Showing 1–25 of 143 records    [◄] [1] [2] [3] ... [6] [►]    Per page: [25 ▼]
```

**Pagination info:** `font-size: 11px; color: var(--text-3)`.

## Bulk Actions

**Pattern:**
1. Checkbox column: first column, `width: 36px`.
2. When ≥1 row selected, a "Bulk Action Bar" slides in above the table (or replaces the filter strip).
3. Bulk action bar shows: "N rows selected | [Approve All] [Export] [Delete] | Deselect".
4. Select-all checkbox in `th` selects/deselects all visible rows.

**Available bulk actions by module:**

|
 Module 
|
 Bulk Actions 
|
|
---
|
---
|
|
 Billing Invoices 
|
 Export CSV, Mark Sent, Void 
|
|
 Quotations 
|
 Export CSV 
|
|
 Expenses 
|
 Approve, Void, Export CSV 
|
|
 Salary Monthly 
|
 Approve All, Save Draft All 
|
|
 GRN / DC 
|
 Export CSV 
|
|
 Audit Log 
|
 Export CSV 
|

## Export Actions

- Every table has an "Export" button in the page toolbar (not the filter strip).
- Export options: CSV (always), PDF (for ledgers and reports).
- CSV export: pure PHP — `header('Content-Type: text/csv')`, iterate query results with `fputcsv`.
- Export respects current filters — it exports only what's currently filtered/visible.

---

# 15. Form Design Standards

## Create Forms

**Standard pattern:**
1. Triggered by a button (page toolbar or table action).
2. Opens in a modal appropriate to form complexity.
3. Header: "New [Record Type]".
4. Footer: [Cancel (ghost)] [Save as Draft (ghost)] [Save (primary)] — only show "Draft" if the record has a draft state.
5. Autofocus first field on open.

## Edit Forms

**Standard pattern:**
1. Triggered by the row's [Edit] button or by clicking the row itself (configurable).
2. Pre-populated with existing data.
3. Header: "Edit [Record Type] — [Reference Number]".
4. Footer: [Cancel (ghost)] [Save Changes (primary)] — no "Save as Draft" for edits.

## Multi-Column Forms

**2-column grid** (most common for ERP forms):

```css
.form-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 12px; }
.form-grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px 12px; }
```

**Column span rules:**
- Notes / Remarks / Description: always `grid-column: span 2` or `span 3`.
- Party / Company name: `span 2` (important context field deserves more width).
- Dates, amounts, codes: single column.

## Validation

**Inline validation pattern:**
- Validate on blur (when user leaves a field), not on input.
- Error state: `border-color: var(--danger); box-shadow: 0 0 0 3px var(--danger-subtle)`.
- Error message: `.form-error` — `font-size: 11px; color: var(--danger); margin-top: 3px`.
- Required field left empty: error on submit attempt, autofocus on first invalid field.

**Server-side validation:**
- PHP validates all inputs before DB write (always, regardless of client-side validation).
- AJAX endpoint returns `{ success: false, errors: { field: "message" } }`.
- JavaScript applies error classes to matching fields by name attribute.

## Error Handling

**Toast for:** Save success, Delete success, Network error.
**Inline alert for:** Validation errors on submit, Business rule violations (e.g., "Cannot void a paid invoice").
**Modal for:** Confirm before destructive action.

**Never:** `alert()`, `confirm()`, `prompt()` — no native browser dialogs. All dialogs use the custom modal component.

## Save Workflows

**Standard flow:**
1. User clicks [Save].
2. Button shows spinner + `disabled`.
3. AJAX POST to `ajax_*.php`.
4. On success: close modal + toast "Saved successfully" + reload table.
5. On error: re-enable button + show inline error.

**Optimistic UI (future enhancement):** For inline edits (status change, single field), update the DOM immediately and roll back on error.

## Keyboard Navigation

|
 Key 
|
 Action 
|
|
---
|
---
|
|
`Tab`
|
 Move to next field 
|
|
`Shift+Tab`
|
 Move to previous field 
|
|
`Enter`
|
 Submit form (when in last field or explicit submit button focused) 
|
|
`Escape`
|
 Close modal / cancel 
|
|
`Ctrl+K`
|
 Open global search 
|
|
`N`
|
 New record (when not in input) 
|
|
`?`
|
 Show keyboard shortcuts help 
|

---

# 16. Report & Ledger Design Standards

## Shared Ledger Template

Both Party Ledger and Supplier Ledger use this identical structure. Create `_ledger_table.php` partial.

```
┌─ PARTY/SUPPLIER LEDGER ─────────────────────────────────────────────┐
│ Entity: [Company Name]    Period: [From] – [To]    Balance: ৳ XX,XXX │
├──────────┬─────────────┬────────────┬────────────┬────────────┬──────┤
│ Date     │ Reference   │ Type       │ Debit (৳) │ Credit (৳)│ Bal  │
├──────────┼─────────────┼────────────┼────────────┼────────────┼──────┤
│ [Month group header row, lightly shaded]                             │
│ 01 Jun   │ INV-2026-01 │ Invoice    │ 50,000    │           │ 50,000│
│ 05 Jun   │ PMT-2026-01 │ Payment    │           │ 30,000    │ 20,000│
├──────────┼─────────────┼────────────┼────────────┼────────────┼──────┤
│ [June Subtotal]          │           │ 50,000    │ 30,000    │ 20,000│
├──────────┴─────────────┴────────────┴────────────┴────────────┴──────┤
│ GRAND TOTAL               │           │ XX,XXX    │ XX,XXX    │ XX,XXX│
└──────────────────────────────────────────────────────────────────────┘
```

**Specifications:**
- All monetary values: mono font, right-aligned.
- Month group rows: `background: var(--surface-2); font-weight: 600; font-size: 11px; text-transform: uppercase; letter-spacing: 0.06em`.
- Grand total row: `background: var(--surface-3); font-weight: 700`.
- Running balance: color-coded (green if credit/advance, red if debit/due).
- Debit column: light red background tint `rgba(220, 38, 38, 0.04)`.
- Credit column: light green background tint `rgba(22, 163, 74, 0.04)`.

## Expense Reports

```
┌─ EXPENSE REPORT ────────────────────────────────────────────────────┐
│ Period: [Month/Year]    Filter: [Category]                           │
├─────────┬──────────────┬──────────────┬────────────┬────────────────┤
│ Date    │ Exp No       │ Category     │ Party      │ Amount (৳)    │
├─────────┼──────────────┼──────────────┼────────────┼────────────────┤
│ [Category group header]                                              │
│ row     │              │              │            │                │
│ [Category subtotal]     │              │            │ X,XXX         │
├─────────┴──────────────┴──────────────┴────────────┼────────────────┤
│ TOTAL                                              │ XX,XXX         │
└─────────────────────────────────────────────────────┴────────────────┘
```

## Inventory Reports

**Stock Summary (current inventory module):**

```
Product Name | Type | Total In | Total Out | Net Stock | UoM | Alert
─────────────────────────────────────────────────────────────────────
(name)       | pill |  1,240   |   980     |  260      | KG  | ✓ / ⚠
```

**Movement Report (ledger.php):**

```
Date | Type | Ref No | Qty In | Qty Out | Running Balance | UoM
─────────────────────────────────────────────────────────────────
(grouped by month)
```

## Salary Reports

**Print Sheet (print_sheet.php):**

```
SALARY SHEET — [Month Year]               [Company Name]
─────────────────────────────────────────────────────────────────────────
# │ Employee    │ Days │ OT Hrs │ Basic    │ OT Pay   │ Bonus │ Net Pay
──┼─────────────┼──────┼────────┼──────────┼──────────┼───────┼─────────
  │             │      │        │ ৳        │ ৳        │ ৳     │ ৳ (bold)
──┴─────────────┴──────┴────────┴──────────┴──────────┴───────┴─────────
  TOTAL         │      │        │ ৳ XX,XXX │ ৳ X,XXX  │       │ ৳ XX,XXX
```

**Print Slip (print_slip.php):** Individual per-employee — A5 size, existing layout is appropriate.

## Shared Report Design Rules

1. All monetary columns: `font-family: var(--font-mono); text-align: right`.
2. All date columns: `white-space: nowrap; width: 88px`.
3. Summary/total rows: always at the bottom of their group, `font-weight: 700`.
4. Print CSS: all sidebar, topbar, filters, buttons hidden. Content fills the page.
5. Report title block: Company name, Report title, Period, Generated date/time, Generated by.
6. Page numbers in print: `counter(page) " of " counter(pages)` via CSS `@page`.

---

# 17. Responsive Strategy

## 1920×1080 (Primary Target)

- Sidebar: 220px expanded (default).
- Content width: 1700px.
- KPI grid: 8 columns.
- Dashboard: 55/45 two-column layout.
- Tables: show all columns.
- Forms: 2–3 column grid.
- Modal: up to 900px wide.

## 1600×900

- Sidebar: 220px (still expanded by default).
- Content width: 1380px.
- KPI grid: 6 columns (8 wraps to 2 rows naturally with `auto-fill, minmax(160px, 1fr)`).
- Dashboard: 55/45 layout maintained.
- Tables: all columns visible.
- Forms: 2-column grid.

**No changes needed** — the flexible grid system handles this automatically.

## 1366×768

- Sidebar: Consider default to icon-only (52px) on first load if viewport < 1440px. Saves 168px of critical width.
- Content width: 1314px (if sidebar collapsed) or 1146px (if expanded).
- KPI grid: 4 columns, 2 rows.
- Dashboard: Stack to single column.
- Tables: Hide lowest-priority columns (e.g., "Type" in billing, "Source" in resin).
- Column hiding CSS: `@media (max-width: 1400px) { .col-hide-lg { display: none; } }`
- Forms: 2-column grid maintained.

## Tablet (768–1024px)

- Sidebar: hidden by default, slides in on hamburger tap.
- Content: full width.
- KPI grid: 3 columns.
- Dashboard: single column.
- Tables: hide secondary columns, horizontal scroll for complex tables.
- Column hiding: `@media (max-width: 1024px) { .col-hide-md { display: none; } }`
- Filter strip: wraps to 2 rows.
- Forms: 2-column collapses to 1-column.

## Mobile (<768px)

- Sidebar: full overlay on open, otherwise hidden.
- Content padding: `10px`.
- KPI grid: 2 columns.
- Tables: show only 3–4 critical columns; "tap to expand" row for full details.
- Forms: always 1-column.
- Buttons: full width.
- Page toolbar: title only, primary action button as floating action button (bottom-right).

**Mobile is secondary.** The ERP is designed for desktop operational use. Mobile support is for: managers checking dashboards, viewing records, approving items. No complex data entry is expected on mobile.

---

# 18. Future Scalability Plan

## Adding New Modules

Any new module must follow this checklist to maintain design consistency:

### Step 1 — Register the Module

Add to `includes/module_map.php`:
```php
'new_module' => ['label' => 'New Module', 'icon' => 'icon-name', 'group' => 'Finance'],
```

The sidebar will automatically pick it up via the module map loop in `header.php`.

### Step 2 — Create the File Structure

```
modules/new_module/
  index.php          ← list page
  ajax_new_module.php ← AJAX handler
  print_*.php         ← print views (if needed)
```

### Step 3 — Use Existing Patterns

- Include `include_layout_header('Page Title', 'module_key')` at the top.
- Use `.filter-strip` for filters (not a card wrapper).
- Use `.table-shell > .data-table` for the data table.
- Use `.page-toolbar` for the sticky toolbar (once implemented).
- All AJAX calls through `apiPost()` helper in `app.js`.
- All output through `esc()` XSS helper.
- CSRF token from `window.CSRF_TOKEN`.

### Step 4 — No New CSS Files

All module-specific styles go into `app.css` under a clearly commented section:
```css
/* ── New Module ──────────────────────────────────────────────── */
```

No inline `<style>` blocks in PHP files. No separate CSS files per module (except print stylesheets).

### Step 5 — Component Reuse Check

Before writing any new CSS, check if an existing component covers the need:
- Status display → `.badge-*`
- Action buttons → `.btn-xs` in `table-actions`
- Summary numbers → `.kpi-strip` (new component to be built in Phase 6)
- Ledger → `_ledger_table.php` partial

## Design Token Upgrades

When a new product-wide color scheme or brand change is needed: update CSS custom properties in `:root` only. All components inherit. No component-level color code changes needed.

## Navigation Group Capacity

Each sidebar group should contain a maximum of 6 items. If a group exceeds 6 items, split it into two groups or introduce a two-level submenu.

## Database Schema Compatibility

The ERP uses `dropdown_values` for extensible configuration (products, UoMs, sources, materials). New modules should:
- Reuse `dropdown_values` for simple option lists by adding a new `type` value.
- Create dedicated tables for entities with multiple attributes.
- Follow the header + line items pattern (e.g., `stock_in` + `stock_in_items`) for transactional data.

---

# 19. Implementation Roadmap

> **📂 PHASED EXECUTION:** This roadmap has been split into 10 individual phase files in `einv-phases/`.
> Each phase is sized to complete in one free-tier chat session (one codebase upload + full output).
> See `einv-phases/PHASE-INDEX.md` for status tracking and session start instructions.
>
> | Phase File | Status |
> |-----------|--------|
> | PHASE-01-design-foundation.md | ⬜ NOT STARTED |
> | PHASE-02-layout-system.md | ⬜ NOT STARTED |
> | PHASE-03-navigation.md | ⬜ NOT STARTED |
> | PHASE-04A-tables-billing-quotation.md | ⬜ NOT STARTED |
> | PHASE-04B-tables-stock-inventory-expense.md | ⬜ NOT STARTED |
> | PHASE-04C-tables-workorder-hr-log-users.md | ⬜ NOT STARTED |
> | PHASE-05-forms.md | ⬜ NOT STARTED |
> | PHASE-06-dashboard.md | ⬜ NOT STARTED |
> | PHASE-07-reports-ledgers.md | ⬜ NOT STARTED |
> | PHASE-08-optimization.md | ⬜ NOT STARTED |

---

## Phase 1 — Design Foundation ⬜
**Duration: 1–2 days | Session file: PHASE-01-design-foundation.md**

**Objectives:**
- Update CSS custom properties to the new design token values (smaller radius, adjusted colors, reduced border).
- Set new standard heights: topbar 44px, input 30px, button 30px.
- Audit and merge conflicting badge class definitions between `app.css` and `pages.css`.
- Establish the `.filter-strip` component (flat, no card wrapper).

**Dependencies:** None. No PHP changes.

**Risks:** Visual regression on existing pages as padding/sizes change. Mitigate: change one variable at a time and test each page.

**Expected outcome:** All pages look slightly more compact. No functional changes. The groundwork for density improvements is in place.

---

## Phase 2 — Layout System ⬜
**Duration: 2–3 days | Session file: PHASE-02-layout-system.md**

**Objectives:**
- Implement `.page-toolbar` (sticky secondary bar with breadcrumb, title, primary action).
- Reduce `.page-content` padding to `14px 16px`.
- Reduce `.card` padding to `12px 14px` for data panels; `0` for table-wrapping panels.
- Rename `.card.p-0-clip` to `.table-shell` throughout all PHP files.
- Reduce card-to-card gaps from 20px to 10px.
- Implement sidebar group collapse (collapsible `<ul>` groups with localStorage persistence).

**Dependencies:** Phase 1 tokens.

**Risks:** The sticky `.page-toolbar` at `top: 44px` must not conflict with sticky table headers at `top: 84px`. Test thoroughly at 1366×768.

**Expected outcome:** Each module page shows ~8 more rows of data without scrolling. Navigation is collapsible and semantically organized.

---

## Phase 3 — Navigation ⬜
**Duration: 2–3 days | Session file: PHASE-03-navigation.md**

**Objectives:**
- Restructure `header.php` sidebar: COA moves to Finance group, all groups are collapsible.
- Implement global search overlay (`Ctrl+K`).
- Add breadcrumb component to `.page-toolbar`.
- Implement Quick Actions `+` button in topbar with 5 shortcuts.
- Add keyboard shortcut `N` for new record.

**Dependencies:** Phase 2 layout. The `.page-toolbar` must exist before breadcrumbs can be placed in it.

**Risks:** Global search requires a JSON index endpoint. Create `ajax_search_index.php` that returns a lightweight index of all searchable records. This may be slow on first load if data is large — add server-side pagination/limit.

**Expected outcome:** Users can navigate to any record in 2 keystrokes. Context is never lost. Sidebar is semantically organized.

---

## Phase 4 — Tables ⬜ (Split into 4A / 4B / 4C)
> **Phase 4 is split into 3 sub-phases** due to codebase size.
> - **4A:** billing + quotation → PHASE-04A-tables-billing-quotation.md
> - **4B:** stock_in + stock_out + inventory + expense → PHASE-04B-tables-stock-inventory-expense.md
> - **4C:** work_order + salary + activity_log + users → PHASE-04C-tables-workorder-hr-log-users.md

**Duration: 3–4 days total | Session files: PHASE-04A/B/C**

**Objectives:**
- Apply new table density (th: 8px 10px, td: 7px 10px) across all 12+ module table pages.
- Implement sticky `thead` within `.table-shell` (scrolling container).
- Add sort indicators to all column headers.
- Add URL-state persistence for filters (pushState).
- Add checkbox column and bulk action bar to: billing, quotations, expenses, salary monthly.
- Add Export CSV to: billing, expenses, audit log, GRN, DC.

**Dependencies:** Phase 2 layout (`.table-shell` must be standardized).

**Risks:** Sorting on the client side (existing AJAX pattern) is safe. Bulk actions require new AJAX endpoints (`action: 'bulk_approve'`, `action: 'bulk_export'`). Plan each endpoint before coding.

**Expected outcome:** Every table shows 25+ rows at 1080p. Bulk operations reduce repetitive clicking by 80%.

---

## Phase 5 — Forms ⬜
**Duration: 3–4 days | Session file: PHASE-05-forms.md**

**Objectives:**
- Standardize all modal forms: medium (680px) and large (900px) sizes.
- Implement sticky modal footer (save button always visible).
- Apply 2-column `.form-grid-2` to all create/edit modals.
- Implement inline validation (blur-triggered, AJAX error mapping).
- Add keyboard submit (Enter key in last field) to all simple modals.
- Autofocus first field on modal open.
- Unify "Save workflow" (button spinner, toast on success, error display on failure).

**Dependencies:** Phase 4 (must complete tables first to establish the page frame that modals appear on top of).

**Risks:** Retrofitting existing modals across billing, quotation, stock_in/out, work_order, expenses, salary, COA is labor-intensive. Prioritize by frequency of use: billing → quotation → expenses → stock_out → stock_in → work_order → others.

**Expected outcome:** All forms are consistent, keyboard-navigable, and provide immediate validation feedback.

---

## Phase 6 — Dashboard ⬜
**Duration: 2–3 days | Session file: PHASE-06-dashboard.md**

**Objectives:**
- Implement the new 2-column dashboard layout.
- Build the 8-card KPI row with dynamic data.
- Build Outstanding Invoices mini-table panel.
- Build Active Work Orders panel.
- Build Inventory Alerts panel (negative stock).
- Build Expense Summary panel (replaces current modal summary).
- Build HR Snapshot panel.
- Build Recent Activity panel.
- Add date range quick filter (Today / This Week / This Month) to dashboard toolbar.

**Dependencies:** Phase 2 (page-toolbar), Phase 4 (table standards for mini-tables).

**Risks:** The dashboard queries multiple modules — if any module is disabled, its panel should gracefully hide (already done via `$_mod` checks — extend this pattern to the new panels). Performance: all dashboard queries should be executed in parallel (not sequential) by grouping them efficiently. Consider using a single `ajax_dashboard.php` endpoint for all data.

**Expected outcome:** The entire operational picture of the business is visible on one screen. Zero scrolling required at 1080p.

---

## Phase 7 — Reports ⬜
**Duration: 2–3 days | Session file: PHASE-07-reports-ledgers.md**

**Objectives:**
- Create shared `_ledger_table.php` partial used by both Party Ledger and Supplier Ledger.
- Add month-group header rows and running balance to both ledgers.
- Add Export CSV to ledger pages.
- Implement collapsible Expense Summary panel (replacing the modal approach).
- Standardize print CSS across all print views.
- Add `@page` CSS with page counter for printed reports.
- Add "Generated by" and timestamp to all print headers.

**Dependencies:** Phase 5 (forms finalized) since some reports are triggered from form completions.

**Risks:** The running balance calculation for the ledger must be done server-side (PHP), not client-side. Verify that the current `billing/statement.php` and `supplier_ledger/statement.php` already compute running balance correctly.

**Expected outcome:** Ledgers are professional-quality, printable, exportable. Consistent across Party and Supplier.

---

## Phase 8 — Optimization ⬜
**Duration: 2–4 days (ongoing) | Session file: PHASE-08-optimization.md**

**Objectives:**
- Implement column visibility toggle for tables with 8+ columns.
- Implement inline status change (click badge → dropdown) for Work Orders and Salary.
- Add keyboard shortcut help modal (`?` key).
- Add Favorites Bar (star + localStorage).
- Add URL filter state persistence where not yet implemented.
- Performance audit: reduce DOM nodes on large tables (virtual scrolling or pagination enforcement).
- Accessibility audit: ARIA labels on all interactive elements, focus rings, color contrast check (WCAG AA minimum).
- Codebase cleanup: remove all inline `style=""` attributes replaced by utility classes.
- Consolidate `pages.css` into `app.css` (or keep separate but eliminate conflicts).

**Dependencies:** All prior phases complete.

**Risks:** Inline status change requires careful RBAC checks — only editors/admins can change status. Ensure the AJAX endpoint validates the role before writing.

**Expected outcome:** The ERP achieves full design consistency. Power users operate primarily via keyboard. Accessibility meets enterprise standards.

---

# 20. Final ERP UI/UX Specification

This section is the authoritative single source of truth. Any design decision not explicitly covered here should default to the pattern most similar to what is specified below.

## Canonical Layout Structure

```
<body class="role-{role}">
  <div class="erp-shell">

    <nav class="sidebar" id="sidebar">
      <div class="sidebar-brand">...</div>
      <ul class="nav-list">
        <li class="nav-group">
          <div class="nav-group-toggle">
            [icon] Group Label [chevron]
          </div>
          <ul class="nav-group-items">
            <li class="nav-item [active]"><a href="...">...</a></li>
          </ul>
        </li>
      </ul>
      <button class="sidebar-toggle">...</button>
    </nav>

    <div class="main-wrap">

      <header class="topbar">
        [hamburger] [global-search] [title] [quick-add] [theme] [user] [logout]
      </header>

      <div class="page-toolbar">
        <nav class="breadcrumb">...</nav>
        <h2 class="page-title">...</h2>
        <div class="page-actions">
          [Export] [Primary Action Button]
        </div>
      </div>

      <div class="page-content">

        <div class="filter-strip">
          [search] [filters...] [reset]
        </div>

        <div class="table-shell">
          <table class="data-table">
            <thead>...</thead>
            <tbody>...</tbody>
          </table>
        </div>

        <div class="table-footer">
          [showing info] [pagination] [per-page]
        </div>

      </div>

    </div>

  </div>
</body>
```

## Canonical Page CSS Variables (Computed)

|
 Variable 
|
 Value 
|
 Purpose 
|
|
---
|
---
|
---
|
|
`--sidebar-w`
|
`220px`
|
 Expanded sidebar 
|
|
`--sidebar-w-collapsed`
|
`52px`
|
 Icon-only sidebar 
|
|
`--topbar-h`
|
`44px`
|
 Top navigation bar 
|
|
`--toolbar-h`
|
`40px`
|
 Secondary page toolbar 
|
|
`--header-total`
|
`84px`
|
`topbar + toolbar`
 combined 
|
|
`--content-pad`
|
`14px 16px`
|
 Page content padding 
|
|
`--card-pad`
|
`12px 14px`
|
 Standard card padding 
|
|
`--table-pad-th`
|
`8px 10px`
|
 Table header cell 
|
|
`--table-pad-td`
|
`7px 10px`
|
 Table body cell 
|
|
`--row-h`
|
`~34px`
|
 Approximate table row height 
|
|
`--input-h`
|
`30px`
|
 Form input height 
|
|
`--btn-h`
|
`30px`
|
 Default button height 
|
|
`--radius`
|
`6px`
|
 Standard border radius 
|
|
`--radius-lg`
|
`8px`
|
 Large border radius (modals, cards) 
|

## Canonical AJAX Pattern

All AJAX calls use the `apiPost()` helper function (defined in `app.js`):

```javascript
// Standard AJAX POST — returns parsed JSON
async function apiPost(url, data) {
  data.csrf_token = window.CSRF_TOKEN;
  const r = await fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(data)
  });
  return r.json();
}
```

All AJAX endpoints return:
```json
{ "success": true/false, "message": "...", "data": {} }
```

Error responses include:
```json
{ "success": false, "message": "Validation failed", "errors": { "field_name": "Error text" } }
```

## Canonical Status System

Every module with status transitions must follow:

```
DRAFT → SENT/PENDING → APPROVED/PAID → LOCKED/DELIVERED
                     ↓
                   VOID (terminal, from any non-locked state)
```

Module-specific variants:

|
 Module 
|
 States 
|
|
---
|
---
|
|
 Quotations 
|
 draft → sent → accepted / rejected / expired 
|
|
 Sales Invoices 
|
 draft → sent → partial → paid / void 
|
|
 Work Orders 
|
 pending → in_progress → ready → delivered / cancelled 
|
|
 Expenses 
|
 draft → approved → void 
|
|
 Salary 
|
 draft → approved → locked 
|
|
 Advances 
|
 pending → approved → recovering → recovered 
|

## Canonical Print Architecture

All print views:
- Separate PHP file (`print_*.php`).
- Include `print_shared.php` for company header.
- Load dedicated print CSS from `assets/css/print-*.css`.
- No sidebar, topbar, or action buttons rendered.
- `@media print` rules in the dedicated CSS file.
- Paper size: A4 (210mm × 297mm) as default. `@page { size: A4; margin: 15mm 12mm; }`

## Design Principles Summary

These 10 principles govern every design decision in the einv ERP:

1. **Density over decoration.** Every pixel must carry information or enable interaction.
2. **Consistency over creativity.** Use existing patterns before inventing new ones.
3. **Keyboard first.** Every common action has a keyboard shortcut. Mouse is supplementary.
4. **Data visible without scrolling.** At 1920×1080, a user should see all daily operational data without scrolling.
5. **One primary action per page.** There is always one clear next step — the primary button.
6. **Errors are immediate.** Validation feedback appears in under 100ms of the triggering action.
7. **Status is always visible.** Every record's current state is shown as a color-coded badge without clicking.
8. **Print is first class.** Every report and ledger must produce a professional, printable document.
9. **No modal for reading.** Information is shown inline. Modals are only for writing (create/edit/confirm).
10. **Module parity.** Every module must implement: filter strip, sortable table, bulk actions, CSV export, and print.

---

## Appendix A — File Change Index

When implementing this blueprint, these files require changes:

|
 File 
|
 Change Type 
|
 Priority 
|
|
---
|
---
|
---
|
|
`assets/css/app.css`
|
 Major update (tokens, components) 
|
 Phase 1 
|
|
`assets/css/pages.css`
|
 Merge conflicts into app.css 
|
 Phase 1 
|
|
`includes/header.php`
|
 Sidebar structure, topbar, toolbar 
|
 Phases 2–3 
|
|
`includes/footer.php`
|
 Verify cleanup 
|
 Phase 2 
|
|
`index.php`
 (dashboard) 
|
 Full redesign 
|
 Phase 6 
|
|
`modules/billing/index.php`
|
 Filter strip, table density, pay button 
|
 Phase 4 
|
|
`modules/billing/statement.php`
|
 Ledger template, badge conflicts 
|
 Phase 7 
|
|
`modules/quotation/index.php`
|
 Filter strip, table density 
|
 Phase 4 
|
|
`modules/expense/index.php`
|
 Summary panel, filter strip 
|
 Phases 4, 7 
|
|
`modules/inventory/index.php`
|
 Filter strip, table density 
|
 Phase 4 
|
|
`modules/stock_in/index.php`
|
 Filter strip, table density 
|
 Phase 4 
|
|
`modules/stock_out/index.php`
|
 Filter strip, table density 
|
 Phase 4 
|
|
`modules/work_order/index.php`
|
 Tab unification, inline status 
|
 Phases 4, 8 
|
|
`modules/supplier_ledger/statement.php`
|
 Ledger template 
|
 Phase 7 
|
|
`modules/salary/monthly.php`
|
 Month selector density, action bar 
|
 Phase 5 
|
|
`modules/salary/employees.php`
|
 Filter strip, table density 
|
 Phase 4 
|
|
`modules/salary/advance.php`
|
 Filter strip, summary strip 
|
 Phase 4 
|
|
`modules/coa/index.php`
|
 Move to Finance group (sidebar only) 
|
 Phase 3 
|
|
`modules/activity_log/index.php`
|
 Filter strip, export 
|
 Phase 4 
|
|
`modules/users/index.php`
|
 Table density 
|
 Phase 4 
|
|
`modules/settings/index.php`
|
 Nav grouping 
|
 Phase 8 
|
|
 New: 
`includes/_ledger_table.php`
|
 Shared ledger partial 
|
 Phase 7 
|
|
 New: 
`ajax_search_index.php`
|
 Global search endpoint 
|
 Phase 3 
|

---

*Blueprint completed. This document is the single source of truth for all UI/UX decisions in the einv ERP redesign.*
*Last updated: June 2026 | For R.M. Poly & Packaging by the einv development team.*
