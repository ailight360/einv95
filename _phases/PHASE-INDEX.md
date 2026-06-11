# einv ERP Redesign — Phase Index (MICRO-PHASE EDITION)
**Project: R.M. Poly & Packaging — Enterprise UI/UX Redesign**
**Revised: June 2026 — All phases guaranteed to fit one free-account chat session**

---

## ⚡ Token Budget (Free Account Safety Rules)

| Limit | Conservative Target |
|-------|-------------------|
| Input (files uploaded) | ≤ 30,000 tokens |
| Output (code generated) | ≤ 25,000 tokens |
| Session total | ≤ 55,000 tokens |

> All 21 phases below are within this budget. No session should hit the limit.

---

## 📋 All Phases

| # | Phase | Files In | ~In | ~Out | ~Total | Done? |
|---|-------|----------|-----|------|--------|-------|
| 1 | CSS Variables & Base Typography | `app.css`, `pages.css` | 8k | 12k | 20k | ✅ |
| 2 | Layout Shell | `header.php`, `footer.php`, `app.css` | 11k | 14k | 25k | ✅ |
| 3A | Navigation Structure | `header.php`, `module_map.php`, `app.css` | 11k | 13k | 24k | ✅ |
| 3B | Global Search | `header.php`, `app.js`, `ajax_search_index.php` | 9k | 11k | 20k | ✅ |
| 4A | Table: Billing Index | `billing/index.php`, `billing/ajax_billing.php` | 26k | 22k | 48k | ✅ |
| 4B | Table: Quotation Index | `quotation/index.php`, `quotation/ajax_quotation.php` | 15k | 14k | 29k | ✅ |
| 4C | Table: Stock In + Stock Out | `stock_in/index`, `stock_in/ajax`, `stock_out/index`, `stock_out/ajax` | 13k | 13k | 26k | ⬜ |
| 4D | Table: Inventory + Expense | `inventory/index`, `expense/index`, `expense/ajax` | 18k | 16k | 34k | ⬜ |
| 4E | Table: Work Order + Activity Log | `work_order/index`, `work_order/ajax`, `activity_log/index`, `activity_log/ajax` | 17k | 15k | 32k | ⬜ |
| 4F | Table: HR (Employees + Advance) | `salary/employees.php`, `salary/advance.php` | 13k | 12k | 25k | ⬜ |
| 4G | Table: Users | `users/index.php`, `users/ajax_users.php` | 8k | 8k | 16k | ⬜ |
| 5A | Form Foundation (CSS + JS) | `app.css`, `app.js` | 33k | 8k | 41k | ⬜ |
| 5B | Form: Billing Modal | `billing/index.php` | 14k | 12k | 26k | ⬜ |
| 5C | Form: Quotation Modal | `quotation/index.php` | 10k | 10k | 20k | ⬜ |
| 5D | Form: Expense Modal + Stock Adds | `expense/index`, `stock_in/add`, `stock_out/add` | 26k | 20k | 46k | ⬜ |
| 5E | Form: WO + Employees + COA | `work_order/index`, `salary/employees`, `coa/index` | 24k | 18k | 42k | ⬜ |
| 6 | Dashboard | `index.php`, `app.css` | 28k | 22k | 50k | ⬜ |
| 7A | Ledger Pages | `billing/statement`, `supplier_ledger/statement` | 7k | 14k | 21k | ⬜ |
| 7B | Monthly Salary + Print CSS | `salary/monthly.php`, `print-shared.css`, `print-statement.css` | 12k | 10k | 22k | ⬜ |
| 8A | Column Visibility + Favorites | `app.js`, `app.css` | 33k | 7k | 40k | ⬜ |
| 8B | Keyboard Shortcuts + ARIA + Polish | `app.js`, `billing/index`, `work_order/index`, `salary/monthly` | 26k | 10k | 36k | ⬜ |

---

## 🔄 How to Run Each Phase

### Start prompt (copy-paste for every session):
```
Continue einv ERP redesign.

Phase [NUMBER] — [PHASE NAME]
Previous phases complete: 1, 2, 3A, 3B, 4A, 4B

Uploaded: einv-complete.zip (this file)

Read _phases/PHASE-[XX].md for the full checklist.
Implement every checklist item completely.
Output all changed files in full (no truncation).
Then zip only the changed files as einv-p[N]-output.zip.
```

### After receiving zip:
1. Extract into your project folder (overwrite)
2. Mark the phase ✅ in this index
3. Start the next session

---

## ✅ Completion Log

- [x] Phase 1  — 2026-06-11 (CSS tokens merged from p1-output)
- [x] Phase 2  — 2026-06-10
- [x] Phase 3A — 2026-06-10 (nav-groups confirmed in codebase)
- [x] Phase 3B — 2026-06-11 (search overlay HTML + CSS footer + ajax_search_index.php)
- [x] Phase 4A — 2026-06-10
- [x] Phase 4B — 2026-06-10
- [ ] Phase 4C — ___
- [ ] Phase 4D — ___
- [ ] Phase 4E — ___
- [ ] Phase 4F — ___
- [ ] Phase 4G — ___
- [ ] Phase 5A — ___
- [ ] Phase 5B — ___
- [ ] Phase 5C — ___
- [ ] Phase 5D — ___
- [ ] Phase 5E — ___
- [ ] Phase 6  — ___
- [ ] Phase 7A — ___
- [ ] Phase 7B — ___
- [ ] Phase 8A — ___
- [ ] Phase 8B — ___

---

## ⚡ Dependency Order

```
1 ✅ → 2 ✅ → 3A ✅ → 3B ✅
                         ↓
              4A ✅ → 4B ✅ → 4C → 4D → 4E → 4F → 4G
                                                   ↓
                                              5A → 5B → 5C → 5D → 5E
                                                                    ↓
                                                               6 (needs 2 + any 4x)
                                                                    ↓
                                                               7A → 7B
                                                                    ↓
                                                               8A → 8B
```

4C through 4G can run in any order after 4B.
5B through 5E can run in any order after 5A.
6 only needs Phase 2 + at least one 4x phase done.

---

## 🚀 NEXT PHASE: 4C — Stock In + Stock Out Tables

### Prompt to use:
```
Continue einv ERP redesign.

Phase 4C — Table: Stock In + Stock Out
Previous phases complete: 1, 2, 3A, 3B, 4A, 4B

Uploaded: einv-complete.zip

Read _phases/PHASE-04B-to-4G.md for the Phase 4C checklist.
Apply the same page-toolbar + filter-strip + data-table pattern used in billing/index.php
to: modules/stock_in/index.php, modules/stock_in/ajax_stock_in.php,
    modules/stock_out/index.php, modules/stock_out/ajax_stock_out.php

Output all 4 changed files in full (no truncation).
Zip as einv-p4c-output.zip.
```
