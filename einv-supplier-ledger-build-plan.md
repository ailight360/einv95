# Supplier Ledger Module — Complete Build Plan
## einv ERP · PHP/MySQL · Security-Hardened

---

## ⚠️ Free Account Usage Guide

| Phase | New Files | Modified Files | Output Tokens (approx) | Context Needed |
|---|---|---|---|---|
| **1** | `database_supplier.sql` | `ajax_settings.php`, `ajax_export.php` | **~3,500** | Tiny — paste snippets only |
| **2** | `ajax_supplier.php` (core) | — | **~8,000** | `ajax_billing.php` as reference |
| **3** | `index.php` (list + modal) | — | **~14,000** | `billing/index.php` as reference |
| **4** | *(append to)* `ajax_supplier.php` | — | **~6,000** | Phase 2 output + this plan |
| **5** | *(append to)* `index.php` | — | **~5,500** | Phase 3 output + this plan |
| **6** | *(append to)* `ajax_supplier.php` | — | **~5,000** | Phase 2+4 output + this plan |
| **7** | `statement.php` | — | **~7,500** | `billing/statement.php` as reference |
| **8** | `print_supplier_statement.php` | — | **~5,000** | `billing/print_statement.php` as reference |
| **9** | — | `module_map.php`, `header.php`, `ajax_export.php`, `settings/index.php` | **~6,000** | All 4 files + this plan |

**Total across all phases: ~60,500 tokens of output**

### Free Account Strategy
- Start a **fresh conversation** for each phase.
- Paste this plan file + the current ZIP **every time**.
- Phases 1, 4, 5, 6 are small — they can be combined if tokens allow.
- Phase 3 is the heaviest single output (~14K tokens). Start it fresh.
- Use "Continue" if Claude stops mid-file.

### Context to paste at the start of EACH phase conversation:

```
I'm building a Supplier Ledger module for my PHP/MySQL ERP (einv).
Uploading codebase as einv-83.zip and the build plan as einv-supplier-ledger-build-plan.md.
Build Phase N — [phase title].
Follow the exact security protocol in the plan (auth guard, CSRF, require_perm,
module guard, PDO prepared statements, transaction wrapping).
The codebase root inside the ZIP is: einv-82-fixed/
```

---

## Security Protocol — Exact Patterns From This ERP

These patterns are copy-pasted from the live `includes/auth.php` and
`modules/billing/ajax_billing.php`. Use them verbatim.

### AJAX file guard (`ajax_supplier.php`)
```php
<?php
ob_start();
require_once '../../includes/config.php';
ob_clean();
header('Content-Type: application/json');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthenticated']);
    exit;
}

require_once '../../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if (!is_module_enabled('supplier_ledger')) {
    json_response(['success' => false, 'error' => 'Module disabled.'], 403);
}
```

### PHP page guard (`index.php`, `statement.php`)
```php
<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';

if (!is_module_enabled('supplier_ledger')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Supplier Ledger');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}
include_layout_header('Supplier Ledger', 'supplier_ledger');
```

### Print page guard (`print_supplier_statement.php`)
```php
<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';

if (!is_module_enabled('supplier_ledger')) {
    http_response_code(404);
    header('Location: ' . APP_BASE . '/index.php');
    exit;
}
require_perm('print');
require_once '../../includes/print_shared.php';
```

### Role permission matrix

| Action | admin | editor | viewer |
|---|---|---|---|
| View list / statement / summary | ✓ | ✓ | ✓ |
| Print statement | ✓ | ✓ | ✓ |
| Create invoice | ✓ | ✓ | ✗ |
| Edit invoice | ✓ | ✓ | ✗ |
| Mark received | ✓ | ✓ | ✗ |
| Add payment | ✓ | ✓ | ✗ |
| Void invoice | ✓ | ✗ | ✗ |
| Delete invoice | ✓ | ✗ | ✗ |
| Delete payment | ✓ | ✗ | ✗ |

Enforced using the **shared** `require_perm()` from `includes/auth.php`.
Do **not** inline CSRF or permission checks — the ERP already cleaned those
patterns up. Always use:
- `require_perm('create')` / `require_perm('edit')` / `require_perm('delete')`
- `can('create')` for PHP-template button guards
- `window.APP_ROLE === 'admin'` / `!== 'viewer'` for JS-rendered button guards
  (UI-only — server side always authoritative)

### Input validation rules (enforced in every save/add action)
```php
// Cast IDs — never trust raw POST
$id = (int)($_POST['id'] ?? 0);

// Trim strings
$note = trim($_POST['note'] ?? '');

// Enum allowlist
if (!in_array($status, ['draft','received','partial','paid','void'])) {
    json_response(['success' => false, 'error' => 'Invalid status.'], 422);
}

// Amounts
$amount = round((float)($_POST['amount'] ?? 0), 2);

// Dates — validate format before DB insert
$invoice_date = trim($_POST['invoice_date'] ?? '');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $invoice_date)) {
    json_response(['success' => false, 'error' => 'Invalid date.'], 422);
}
```

### Transaction wrapping (every multi-table write)
```php
$pdo = db();
try {
    $pdo->beginTransaction();
    // ... inserts/updates ...
    recalc_supplier_invoice_status($inv_id);
    $pdo->commit();
} catch (\Throwable $e) {
    $pdo->rollBack();
    json_response(['success' => false, 'error' => 'Database error.'], 500);
}
```

### SQL — PDO prepared statements only
```php
// ✓ Correct
$stmt = db()->prepare('SELECT * FROM supplier_invoices WHERE id = ?');
$stmt->execute([$id]);

// ✓ Dynamic WHERE built safely
$where  = ['si.status != ?'];
$params = ['void'];
if ($supplier_id) { $where[] = 'si.supplier_id = ?'; $params[] = $supplier_id; }
$sql = 'SELECT ... FROM supplier_invoices si WHERE ' . implode(' AND ', $where);

// ✗ Never do this
$sql = "SELECT * FROM supplier_invoices WHERE id = $id";
```

---

## Architecture

```
modules/supplier_ledger/
    index.php                    ← Invoice list + new/edit modal + view modal
    statement.php                ← Per-supplier ledger (mirrors billing/statement.php)
    print_supplier_statement.php ← Print layout (mirrors billing/print_statement.php)
    ajax_supplier.php            ← ALL AJAX actions for this module

includes/
    module_map.php               ← ADD: 'supplier_ledger' entry in new Purchases group
    header.php                   ← ADD: Purchases nav group between work_order and Sales & Billing

modules/settings/
    ajax_settings.php            ← ADD: 'supplier_product' to $valid_types (3 places, 1 line each)
    ajax_export.php              ← ADD: 'supplier_product' + export/import supplier ledger cases
    index.php                    ← ADD: Supplier Ledger card in Data Export/Import section

database_supplier.sql            ← NEW: 3 tables + module enable INSERT
```

### Key naming conventions (matching ERP pattern)
| Concept | This module | Billing equivalent |
|---|---|---|
| Sequence prefix | `SI-XXXXX` | `BI-XXXXX` |
| Payment voucher | `VN-XXXXX` | `MR-XXXXX` |
| "Sent" equivalent | `received` | `sent` |
| Status on payment removal | `received` | `sent` |

---

## Database Schema

**Safe to re-run** (`IF NOT EXISTS` throughout). Run once after Phase 1.

### `supplier_invoices`
```sql
CREATE TABLE IF NOT EXISTS `supplier_invoices` (
  `id`           INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `supplier_id`  INT UNSIGNED   NOT NULL,
  `invoice_no`   VARCHAR(60)    NOT NULL,
  `invoice_date` DATE           NOT NULL,
  `due_date`     DATE           DEFAULT NULL,
  `ref_no`       VARCHAR(80)    DEFAULT '',
  `subtotal`     DECIMAL(14,2)  DEFAULT 0,
  `discount`     DECIMAL(14,2)  DEFAULT 0,
  `tax_pct`      DECIMAL(6,2)   DEFAULT 0,
  `tax_amount`   DECIMAL(14,2)  DEFAULT 0,
  `total`        DECIMAL(14,2)  DEFAULT 0,
  `amount_paid`  DECIMAL(14,2)  DEFAULT 0,
  `balance_due`  DECIMAL(14,2)  DEFAULT 0,
  `status`       ENUM('draft','received','partial','paid','void') DEFAULT 'draft',
  `note`         TEXT           DEFAULT NULL,
  `created_by`   INT UNSIGNED   DEFAULT NULL,
  `created_at`   DATETIME       DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_supp_inv_no` (`invoice_no`),
  KEY `idx_si_supplier`   (`supplier_id`),
  KEY `idx_si_date`       (`invoice_date`),
  KEY `idx_si_status`     (`status`),
  FOREIGN KEY (`supplier_id`) REFERENCES `companies`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### `supplier_invoice_items`
```sql
CREATE TABLE IF NOT EXISTS `supplier_invoice_items` (
  `id`           INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `invoice_id`   INT UNSIGNED   NOT NULL,
  `product_id`   INT UNSIGNED   DEFAULT NULL,
  `description`  VARCHAR(255)   NOT NULL DEFAULT '',
  `qty`          DECIMAL(12,3)  DEFAULT 0,
  `unit`         VARCHAR(40)    DEFAULT '',
  `unit_price`   DECIMAL(14,4)  DEFAULT 0,
  `line_total`   DECIMAL(14,2)  DEFAULT 0,
  `sort_order`   TINYINT UNSIGNED DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `fk_sii_inv`  (`invoice_id`),
  KEY `fk_sii_prod` (`product_id`),
  FOREIGN KEY (`invoice_id`) REFERENCES `supplier_invoices`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`product_id`) REFERENCES `dropdown_values`(`id`)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### `supplier_payments`
```sql
CREATE TABLE IF NOT EXISTS `supplier_payments` (
  `id`           INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `invoice_id`   INT UNSIGNED   NOT NULL,
  `supplier_id`  INT UNSIGNED   NOT NULL,
  `payment_date` DATE           NOT NULL,
  `amount`       DECIMAL(14,2)  NOT NULL,
  `method`       ENUM('cash','bank_transfer','cheque','other') DEFAULT 'cash',
  `voucher_no`   VARCHAR(60)    DEFAULT '',
  `reference`    VARCHAR(120)   DEFAULT '',
  `note`         TEXT           DEFAULT NULL,
  `created_at`   DATETIME       DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_sp_inv`  (`invoice_id`),
  KEY `fk_sp_supp` (`supplier_id`),
  FOREIGN KEY (`invoice_id`)  REFERENCES `supplier_invoices`(`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`supplier_id`) REFERENCES `companies`(`id`)          ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### Initial settings
```sql
INSERT IGNORE INTO app_settings (key_name, key_value)
VALUES ('module_supplier_ledger', '1');
```

---

## Status Flow

```
draft ──[mark_received]──► received ──[add_payment, amount < total]──► partial
                       └──[add_payment, amount = total]──────────────► paid
                       └──[void]──────────────────────────────────────► void (terminal)

partial ──[add_payment to reach total]──► paid
partial ──[delete last payment]─────────► received   (regression, same as billing)
paid    ──[delete a payment]────────────► partial / received
void    ── no transitions out
```

Status badge colours:
- `draft`     → grey badge  (`badge-grey`)
- `received`  → blue badge  (`badge-blue`)   ← equivalent to `sent` in billing
- `partial`   → orange badge (`badge-orange`)
- `paid`      → green badge (`badge-green`)
- `void`      → red badge   (`badge-red`)

---

## `recalc_supplier_invoice_status()` — Exact Pattern

Mirror of `recalc_invoice_status()` from `modules/billing/ajax_billing.php`.
Critical: regression on 0 payments must land at `received`, not `draft`.

```php
function recalc_supplier_invoice_status(int $inv_id): void {
    $inv = db()->prepare('SELECT total, status FROM supplier_invoices WHERE id=?');
    $inv->execute([$inv_id]);
    $row = $inv->fetch();
    if (!$row) return;
    if ($row['status'] === 'void') return; // never overwrite a voided invoice

    $total = (float)$row['total'];

    $paid_stmt = db()->prepare('SELECT COALESCE(SUM(amount),0) FROM supplier_payments WHERE invoice_id=?');
    $paid_stmt->execute([$inv_id]);
    $paid = (float)$paid_stmt->fetchColumn();

    if ($total <= 0) {
        $new_status = 'paid';
    } elseif ($paid <= 0) {
        // Regression: if payments removed, go back to 'received' (not 'draft')
        // because the invoice has already been received by us
        if (in_array($row['status'], ['partial', 'paid'])) {
            $new_status = 'received';
        } else {
            $new_status = $row['status']; // keep 'draft' or 'received'
        }
    } elseif ($paid >= $total) {
        $new_status = 'paid';
    } else {
        $new_status = 'partial';
    }

    db()->prepare('UPDATE supplier_invoices SET status=?, amount_paid=?, balance_due=? WHERE id=?')
        ->execute([$new_status, round($paid, 2), round($total - $paid, 2), $inv_id]);
}
```

---

## Phase 1 — Database + Dropdown Registration ✅ COMPLETE
**Estimated tokens: ~3,500**
**Output files: `database_supplier.sql` (new), 2 edits to existing settings files**

### What to build

**1. `database_supplier.sql`** — full schema above (3 tables + INSERT IGNORE).

**2. `modules/settings/ajax_settings.php`**

Find the 3 places where `$valid_types` is declared for dropdowns and add `'supplier_product'`:

```php
// Line ~182: case 'add_dropdown'
$valid_types = ['product','mfg','qty_uom','sources','material','supplier_product'];

// Lines ~194 and ~204 (edit_dropdown and delete_dropdown) do NOT use $valid_types —
// they look up by id only. No change needed there.
// Confirm by reading the file before editing.
```

**3. `modules/settings/ajax_export.php`**

Find `case 'import_dropdowns'` (~line 597) and add `'supplier_product'`:

```php
$valid_types = ['product', 'mfg', 'qty_uom', 'sources', 'material', 'supplier_product'];
```

### Verify
- Run `database_supplier.sql` on server
- Settings → Dropdowns → Type selector shows "Supplier Product"
- Add a test supplier product → saves to `dropdown_values`

---

## Phase 2 — `ajax_supplier.php` Core ✅ COMPLETE (read + save)
**Estimated tokens: ~8,000**
**Output: new file `modules/supplier_ledger/ajax_supplier.php`**
**Reference file to provide: `modules/billing/ajax_billing.php`**

### File structure

```
[security guard block — exact pattern from Security Protocol section above]
[recalc_supplier_invoice_status() function — exact pattern above]
[next_supplier_inv_no() function]

case 'next_no'     → GET, returns SI-XXXXX
case 'products'    → GET, returns supplier_product dropdown_values
case 'list'        → GET, paginated with filters
case 'view'        → GET, full invoice + items + payments
case 'save'        → POST, create or edit invoice (with line items)
```

### `next_supplier_inv_no()`
```php
function next_supplier_inv_no(): string {
    $stmt = db()->query("SELECT AUTO_INCREMENT FROM information_schema.TABLES
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'supplier_invoices'");
    $n = (int)$stmt->fetchColumn();
    if ($n < 1) {
        $fb = db()->query("SELECT COALESCE(MAX(id),0)+1 FROM supplier_invoices");
        $n  = (int)$fb->fetchColumn();
    }
    return 'SI-' . str_pad($n, 5, '0', STR_PAD_LEFT);
}
```

### `list` action — key structure
```php
case 'list':
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $per     = 25;
    $offset  = ($page - 1) * $per;
    $search  = trim($_GET['search'] ?? '');
    $sup_id  = (int)($_GET['supplier_id'] ?? 0);
    $status  = trim($_GET['status'] ?? '');

    $where  = ['1=1'];
    $params = [];
    if ($search)  { $where[] = '(si.invoice_no LIKE ? OR c.name LIKE ?)'; $params[] = "%$search%"; $params[] = "%$search%"; }
    if ($sup_id)  { $where[] = 'si.supplier_id = ?';  $params[] = $sup_id; }
    if ($status)  { $where[] = 'si.status = ?';        $params[] = $status; }

    $sql = "SELECT si.*, c.name AS supplier_name
            FROM supplier_invoices si
            JOIN companies c ON c.id = si.supplier_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY si.invoice_date DESC, si.id DESC
            LIMIT $per OFFSET $offset";
    // ... count query + json_response(['success'=>true,'rows'=>...,'total'=>...])
```

### `save` action — security rules
```php
case 'save':
    $id = (int)($_POST['id'] ?? 0);
    if ($id) {
        require_perm('edit');
        // Re-fetch supplier_id from DB — POST value is ignored (immutable after creation)
        $existing = db()->prepare('SELECT supplier_id, status FROM supplier_invoices WHERE id=?');
        $existing->execute([$id]);
        $existing = $existing->fetch();
        if (!$existing) json_response(['success'=>false,'error'=>'Invoice not found.'], 404);
        if ($existing['status'] === 'void') json_response(['success'=>false,'error'=>'Cannot edit a voided invoice.'], 422);
        $supplier_id = (int)$existing['supplier_id']; // from DB, not POST
    } else {
        require_perm('create');
        $supplier_id = (int)($_POST['supplier_id'] ?? 0);
        if (!$supplier_id) json_response(['success'=>false,'error'=>'Supplier required.'], 422);
    }
    // ... validation, transaction, recalc
```

### Verify
- `?action=next_no` → `{"success":true,"no":"SI-00001"}`
- POST `save` with valid data → row in `supplier_invoices` + rows in `supplier_invoice_items`
- POST `save` with `id=N` and wrong `supplier_id` in POST → server ignores, uses original

---

## Phase 3 — `index.php` (Invoice List ✅ COMPLETE + New/Edit Modal)
**Estimated tokens: ~14,000**
**Output: new file `modules/supplier_ledger/index.php`**
**Reference file to provide: `modules/billing/index.php`**

### Page layout
```
[page-header]
  Title: Supplier Ledger
  Right: [Supplier Statement →] [+ New Purchase Invoice (can('create') only)]

[filter bar .card]
  Search input | Supplier <select> | Status <select> | [Search] [Clear]

[.card.p-0-clip table-wrap]
  <table class="data-table">
  # | Invoice No | Date | Due Date | Supplier | Ref No | Total | Paid | Balance | Status | Actions
  (AJAX-loaded, paginated)

[Pagination]

[New/Edit Invoice Modal]
[View Invoice Modal]   ← placeholder div, populated in Phase 5
[Payment Modal]        ← placeholder div, populated in Phase 5
```

### Invoice table — action buttons (JS-rendered)

```javascript
function renderActions(row) {
    let btns = `<button class="btn btn-xs btn-ghost" onclick="viewInvoice(${row.id})">View</button>`;

    if (window.APP_ROLE !== 'viewer') {
        if (!['void','paid'].includes(row.status)) {
            btns += `<button class="btn btn-xs btn-ghost" onclick="editInvoice(${row.id})">Edit</button>`;
        }
        if (row.status === 'draft') {
            btns += `<button class="btn btn-xs btn-ghost" onclick="markReceived(${row.id})">Mark Received</button>`;
        }
        if (row.status !== 'void') {
            btns += `<button class="btn btn-xs btn-ghost" onclick="openPaymentModal(${row.id})">Pay</button>`;
        }
    }

    btns += `<button class="btn btn-xs btn-ghost" onclick="printInvoice(${row.id})" title="Print">
               <svg class="icon icon-print icon-14"…></svg></button>`;

    if (window.APP_ROLE === 'admin') {
        btns += `<button class="btn btn-xs btn-ghost c-danger" onclick="voidInvoice(${row.id})">Void</button>`;
        if (['draft','void'].includes(row.status)) {
            btns += `<button class="btn btn-xs btn-ghost c-danger" onclick="deleteInvoice(${row.id})">Del</button>`;
        }
    }
    return btns;
}
```

### New/Edit Invoice Modal — field list

| Field | Control | Notes |
|---|---|---|
| Supplier * | `<select>` from `companies` | New only — hidden on edit |
| Invoice No * | `<input type="text">` | Auto SI-XXXXX, editable |
| Invoice Date * | `<input type="date">` | — |
| Due Date | `<input type="date">` | Optional |
| Supplier Ref No | `<input type="text">` | Their PO/invoice number |
| Note | `<textarea>` | — |
| Line items table | Dynamic JS rows | Product ▼, Desc, Qty, Unit, Price, Total, ✕ |
| Discount | `<input type="number">` | Totals block |
| Tax % | `<input type="number">` | Totals block |

### Line items JS — key behaviour
```javascript
// On product select change:
productSelect.addEventListener('change', function() {
    const text = this.options[this.selectedIndex].text;
    if (this.value && this.value !== '__add_new') {
        descInput.value = text; // prefill description
    }
    if (this.value === '__add_new') {
        // only shown when APP_ROLE !== 'viewer'
        const typedText = this.dataset.typed || '';
        addSupplierProduct(typedText, this);
    }
});

// Totals live-calc:
function recalcTotals() {
    let subtotal = 0;
    document.querySelectorAll('.item-row').forEach(row => {
        const qty   = parseFloat(row.querySelector('.item-qty').value)   || 0;
        const price = parseFloat(row.querySelector('.item-price').value) || 0;
        const line  = qty * price;
        row.querySelector('.item-total').value = line.toFixed(2);
        subtotal += line;
    });
    const discount = parseFloat(document.getElementById('invDiscount').value) || 0;
    const taxPct   = parseFloat(document.getElementById('invTaxPct').value)   || 0;
    const taxAmt   = (subtotal - discount) * taxPct / 100;
    const total    = subtotal - discount + taxAmt;
    document.getElementById('calcSubtotal').textContent = fmt(subtotal);
    document.getElementById('calcTax').textContent      = fmt(taxAmt);
    document.getElementById('calcTotal').textContent    = fmt(total);
}
```

### PHP page security
```php
// New Invoice button — only rendered for editors and above
<?php if (can('create')): ?>
<button id="btnNewInvoice" class="btn btn-primary">+ New Purchase Invoice</button>
<?php endif; ?>
```

### Verify
- Invoice list loads paginated via AJAX
- Filter by supplier/status narrows results
- New modal: product dropdown loads supplier products, inline add-new works
- Save → appears in table with correct totals and status = `draft`
- Edit: `supplier_id` field is hidden, all other fields editable
- Viewer: no New button; server rejects save with 403

---

## Phase 4 — `ajax_supplier.php` Payment ✅ COMPLETE + Status Actions
**Estimated tokens: ~6,000**
**Output: append to `modules/supplier_ledger/ajax_supplier.php`**

Add these cases after `save`:

### `mark_received`
```php
case 'mark_received':
    require_perm('edit');
    $id = (int)($_POST['id'] ?? 0);
    $inv = db()->prepare('SELECT status FROM supplier_invoices WHERE id=?');
    $inv->execute([$id]);
    $row = $inv->fetch();
    if (!$row)                      json_response(['success'=>false,'error'=>'Invoice not found.'], 404);
    if ($row['status'] !== 'draft') json_response(['success'=>false,'error'=>'Only draft invoices can be marked received.'], 422);
    db()->prepare('UPDATE supplier_invoices SET status=\'received\', updated_at=NOW() WHERE id=?')->execute([$id]);
    log_activity('supplier_ledger', 'mark_received', "Invoice #$id marked received", $id);
    json_response(['success'=>true]);
    break;
```

### `add_payment`
```php
case 'add_payment':
    require_perm('edit');
    $inv_id  = (int)($_POST['invoice_id'] ?? 0);
    $amount  = round((float)($_POST['amount']  ?? 0), 2);
    $pmt_date = trim($_POST['payment_date'] ?? '');
    $method   = trim($_POST['method']       ?? 'cash');
    $voucher  = trim($_POST['voucher_no']   ?? '');
    $ref      = trim($_POST['reference']    ?? '');
    $note     = trim($_POST['note']         ?? '');

    if (!$inv_id || $amount <= 0) json_response(['success'=>false,'error'=>'Invalid invoice or amount.'], 422);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $pmt_date)) json_response(['success'=>false,'error'=>'Invalid date.'], 422);
    if (!in_array($method, ['cash','bank_transfer','cheque','other'])) $method = 'cash';

    $inv = db()->prepare('SELECT supplier_id, status FROM supplier_invoices WHERE id=?');
    $inv->execute([$inv_id]);
    $inv_row = $inv->fetch();
    if (!$inv_row)                          json_response(['success'=>false,'error'=>'Invoice not found.'], 404);
    if ($inv_row['status'] === 'void')      json_response(['success'=>false,'error'=>'Cannot add payment to voided invoice.'], 422);

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO supplier_payments (invoice_id, supplier_id, payment_date, amount, method, voucher_no, reference, note)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$inv_id, $inv_row['supplier_id'], $pmt_date, $amount, $method, '', $ref, $note]);
        $pmt_id = (int)$pdo->lastInsertId();
        if (empty($voucher)) $voucher = 'VN-' . str_pad($pmt_id, 5, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE supplier_payments SET voucher_no=? WHERE id=?')->execute([$voucher, $pmt_id]);
        recalc_supplier_invoice_status($inv_id);
        $pdo->commit();
    } catch (\Throwable $e) {
        $pdo->rollBack();
        json_response(['success'=>false,'error'=>'Database error.'], 500);
    }

    $upd = db()->prepare('SELECT amount_paid, balance_due, status FROM supplier_invoices WHERE id=?');
    $upd->execute([$inv_id]);
    $r = $upd->fetch();
    log_activity('supplier_ledger', 'add_payment', "Payment $voucher ৳$amount added to SI invoice #$inv_id", $pmt_id);
    json_response(['success'=>true,'paid'=>$r['amount_paid'],'due'=>$r['balance_due'],'status'=>$r['status'],'voucher_no'=>$voucher,'payment_id'=>$pmt_id]);
    break;
```

### `delete_payment`
```php
case 'delete_payment':
    require_perm('delete');
    $pmt_id = (int)($_POST['id'] ?? 0);
    $pmt = db()->prepare('SELECT invoice_id FROM supplier_payments WHERE id=?');
    $pmt->execute([$pmt_id]);
    $pmt_row = $pmt->fetch();
    if (!$pmt_row) json_response(['success'=>false,'error'=>'Payment not found.'], 404);
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM supplier_payments WHERE id=?')->execute([$pmt_id]);
        recalc_supplier_invoice_status((int)$pmt_row['invoice_id']);
        $pdo->commit();
    } catch (\Throwable $e) {
        $pdo->rollBack();
        json_response(['success'=>false,'error'=>'Database error.'], 500);
    }
    log_activity('supplier_ledger', 'delete_payment', "Payment #$pmt_id deleted", $pmt_id);
    json_response(['success'=>true]);
    break;
```

### `void`
```php
case 'void':
    require_perm('delete'); // admin only via role matrix
    $id = (int)($_POST['id'] ?? 0);
    $inv = db()->prepare('SELECT status FROM supplier_invoices WHERE id=?');
    $inv->execute([$id]);
    $row = $inv->fetch();
    if (!$row)                     json_response(['success'=>false,'error'=>'Invoice not found.'], 404);
    if ($row['status'] === 'void') json_response(['success'=>false,'error'=>'Already voided.'], 422);
    db()->prepare('UPDATE supplier_invoices SET status=\'void\', updated_at=NOW() WHERE id=?')->execute([$id]);
    log_activity('supplier_ledger', 'void', "Invoice #$id voided", $id);
    json_response(['success'=>true]);
    break;
```

### `delete`
```php
case 'delete':
    require_perm('delete');
    $id = (int)($_POST['id'] ?? 0);
    $inv = db()->prepare('SELECT status FROM supplier_invoices WHERE id=?');
    $inv->execute([$id]);
    $row = $inv->fetch();
    if (!$row) json_response(['success'=>false,'error'=>'Invoice not found.'], 404);
    if (!in_array($row['status'], ['draft','void'])) {
        json_response(['success'=>false,'error'=>'Only draft or voided invoices can be deleted.'], 422);
    }
    $pmt_count = db()->prepare('SELECT COUNT(*) FROM supplier_payments WHERE invoice_id=?');
    $pmt_count->execute([$id]);
    if ($pmt_count->fetchColumn() > 0) {
        json_response(['success'=>false,'error'=>'Cannot delete invoice with payments. Delete payments first.'], 422);
    }
    // CASCADE on supplier_invoice_items handles items
    db()->prepare('DELETE FROM supplier_invoices WHERE id=?')->execute([$id]);
    log_activity('supplier_ledger', 'delete', "Invoice #$id deleted", $id);
    json_response(['success'=>true]);
    break;
```

### Verify
- Add payment → status changes: draft→received (if never received, this should fail — mark_received first) → partial → paid
- Delete payment → status regresses to `received`
- Void → cannot edit, status locked
- Delete with payments → server 422
- Editor tries void/delete → server 403

---

## Phase 5 — View Modal + Payment Modal ✅ COMPLETE in `index.php`
**Estimated tokens: ~5,500**
**Output: append modal HTML + JS to `modules/supplier_ledger/index.php`**

### View Modal layout
```html
<!-- View Invoice Modal -->
<div id="viewModal" class="modal modal-xl" style="display:none">
  <div class="modal-content">
    <div class="modal-header">
      <div>
        <span id="vmInvoiceNo" style="font-family:monospace;font-weight:700"></span>
        <span id="vmStatus" class="badge" style="margin-left:8px"></span>
      </div>
      <button class="modal-close" onclick="closeModal('viewModal')">×</button>
    </div>
    <div class="modal-body">
      <!-- Supplier / dates row -->
      <div style="display:grid;grid-template-columns:1fr 1fr 1fr 1fr;gap:12px;margin-bottom:16px">
        <div><div class="form-label">Supplier</div><div id="vmSupplier" style="font-weight:600"></div></div>
        <div><div class="form-label">Invoice Date</div><div id="vmDate"></div></div>
        <div><div class="form-label">Due Date</div><div id="vmDue"></div></div>
        <div><div class="form-label">Supplier Ref</div><div id="vmRef" style="font-family:monospace"></div></div>
      </div>
      <!-- Line items -->
      <table class="data-table" id="vmItemsTable">
        <thead><tr><th>Description</th><th style="text-align:right">Qty</th><th>Unit</th><th style="text-align:right">Unit Price</th><th style="text-align:right">Line Total</th></tr></thead>
        <tbody id="vmItemsBody"></tbody>
      </table>
      <!-- Totals -->
      <div id="vmTotals" style="text-align:right;margin:12px 0"></div>
      <!-- Payment history -->
      <div style="margin-top:16px">
        <div class="form-label" style="margin-bottom:6px">Payment History</div>
        <table class="data-table" id="vmPmtTable">
          <thead><tr><th>Voucher No</th><th>Date</th><th>Method</th><th>Reference</th><th style="text-align:right">Amount</th>
            <?php if (can('delete')): ?><th style="width:40px"></th><?php endif; ?>
          </tr></thead>
          <tbody id="vmPmtBody"></tbody>
        </table>
      </div>
      <!-- Note -->
      <div id="vmNoteBlock" style="display:none;margin-top:12px">
        <div class="form-label">Note</div><div id="vmNote" style="color:var(--text-2)"></div>
      </div>
    </div>
    <div class="modal-footer" id="vmFooter"></div>
  </div>
</div>
```

### Payment Modal — pre-fills balance due
```javascript
function openPaymentModal(invoiceId) {
    const inv = window._invoiceCache[invoiceId]; // from last list render
    document.getElementById('pmtInvoiceId').value    = invoiceId;
    document.getElementById('pmtInvoiceNo').textContent = inv.invoice_no;
    document.getElementById('pmtBalance').textContent   = fmt(inv.balance_due);
    document.getElementById('pmtAmount').value = inv.balance_due > 0 ? inv.balance_due.toFixed(2) : '';
    document.getElementById('pmtDate').value   = new Date().toISOString().slice(0,10);
    openModal('paymentModal');
}
```

### View Modal footer — role-guarded buttons (JS)
```javascript
function buildVmFooter(inv) {
    let html = `<button class="btn btn-ghost" onclick="printInvoice(${inv.id})">Print</button>`;
    if (window.APP_ROLE !== 'viewer') {
        if (inv.status === 'draft') {
            html += `<button class="btn btn-primary" onclick="markReceived(${inv.id});closeModal('viewModal')">Mark Received</button>`;
        }
        if (!['void'].includes(inv.status)) {
            html += `<button class="btn btn-primary" onclick="closeModal('viewModal');openPaymentModal(${inv.id})">Add Payment</button>`;
        }
        if (!['void','paid'].includes(inv.status)) {
            html += `<button class="btn btn-ghost" onclick="closeModal('viewModal');editInvoice(${inv.id})">Edit</button>`;
        }
    }
    if (window.APP_ROLE === 'admin') {
        html += `<button class="btn btn-ghost c-danger" onclick="voidInvoice(${inv.id})">Void</button>`;
    }
    document.getElementById('vmFooter').innerHTML = html;
}
```

### Advance balance warning (same as billing)
```javascript
if (parseFloat(inv.balance_due) < 0) {
    showToast(`Supplier has an overpayment of ৳${fmt(Math.abs(inv.balance_due))}. New payment will increase overpayment.`, 'warning');
}
```

### Verify
- View modal shows correct invoice data, items, payments
- Payment delete button visible to admin only
- Payment modal pre-fills balance due
- Mark Received button visible only on draft invoices
- Void button visible admin only

---

## Phase 6 — `ajax_supplier.php` Statement + Summary
**Estimated tokens: ~5,000**
**Output: append to `modules/supplier_ledger/ajax_supplier.php`**

### `summary` action
```php
case 'summary':
    $rows = db()->query("
        SELECT c.id, c.name,
            COALESCE(SUM(CASE WHEN si.status != 'void' THEN si.total ELSE 0 END), 0) AS total_invoiced,
            COALESCE(SUM(sp.amount), 0) AS total_paid
        FROM companies c
        LEFT JOIN supplier_invoices si ON si.supplier_id = c.id
        LEFT JOIN supplier_payments sp ON sp.supplier_id = c.id
            AND sp.invoice_id IN (SELECT id FROM supplier_invoices WHERE status != 'void')
        GROUP BY c.id, c.name
        HAVING (total_invoiced > 0 OR total_paid > 0)
        ORDER BY c.name
    ")->fetchAll();

    $result = array_map(function($r) {
        $r['outstanding'] = round((float)$r['total_invoiced'] - (float)$r['total_paid'], 2);
        return $r;
    }, $rows);

    json_response(['success'=>true,'rows'=>$result]);
    break;
```

### `statement` action — structure
```php
case 'statement':
    $supplier_id = (int)($_GET['supplier_id'] ?? 0);
    $from        = trim($_GET['from'] ?? '');
    $to          = trim($_GET['to']   ?? '');

    if (!$supplier_id) json_response(['success'=>false,'error'=>'supplier_id required.'], 422);

    $company = db()->prepare('SELECT id, name, address FROM companies WHERE id=?');
    $company->execute([$supplier_id]);
    $company = $company->fetch();
    if (!$company) json_response(['success'=>false,'error'=>'Supplier not found.'], 404);

    // ── DR entries: supplier_invoices ──
    $iWhere  = "si.supplier_id = ? AND si.status != 'void'";
    $iParams = [$supplier_id];
    if ($from) { $iWhere .= ' AND si.invoice_date >= ?'; $iParams[] = $from; }
    if ($to)   { $iWhere .= ' AND si.invoice_date <= ?'; $iParams[] = $to;   }

    $iStmt = db()->prepare("
        SELECT si.id, si.invoice_date AS date, si.invoice_no AS ref,
               si.ref_no AS di_ref, si.total AS debit, si.status, si.note
        FROM supplier_invoices si
        WHERE $iWhere ORDER BY si.invoice_date, si.id
    ");
    $iStmt->execute($iParams);

    $ledger = [];
    foreach ($iStmt->fetchAll() as $r) {
        $ii = db()->prepare("SELECT description, qty, unit, unit_price FROM supplier_invoice_items WHERE invoice_id=? ORDER BY sort_order, id");
        $ii->execute([$r['id']]);
        $ledger[] = [
            'date'  => $r['date'],   'type'   => 'Invoice',
            'ref'   => $r['ref'],    'di_ref' => $r['di_ref'],
            'debit' => (float)$r['debit'], 'credit' => 0,
            'note'  => $r['note'],   'items'  => $ii->fetchAll(),
        ];
    }

    // ── CR entries: supplier_payments ──
    $pWhere  = 'sp.supplier_id = ?';
    $pParams = [$supplier_id];
    if ($from) { $pWhere .= ' AND sp.payment_date >= ?'; $pParams[] = $from; }
    if ($to)   { $pWhere .= ' AND sp.payment_date <= ?'; $pParams[] = $to;   }

    $pStmt = db()->prepare("
        SELECT sp.payment_date AS date, sp.voucher_no AS ref,
               sp.amount AS credit, sp.method, sp.reference, sp.note
        FROM supplier_payments sp
        JOIN supplier_invoices si ON sp.invoice_id = si.id AND si.status != 'void'
        WHERE $pWhere ORDER BY sp.payment_date, sp.id
    ");
    $pStmt->execute($pParams);
    foreach ($pStmt->fetchAll() as $r) {
        $ledger[] = [
            'date'   => $r['date'],   'type'   => 'Payment',
            'ref'    => $r['ref'],    'di_ref' => '',
            'debit'  => 0,            'credit' => (float)$r['credit'],
            'note'   => $r['note'] ?: ($r['method'] . ($r['reference'] ? ' · '.$r['reference'] : '')),
            'items'  => [],
        ];
    }

    // Sort by date (invoices before payments on same date)
    usort($ledger, fn($a,$b) => $a['date'] <=> $b['date'] ?: ($a['type'] === 'Invoice' ? -1 : 1));

    // Running balance (positive = we owe supplier)
    $balance = 0;
    foreach ($ledger as &$entry) {
        $balance += $entry['debit'] - $entry['credit'];
        $entry['balance'] = round($balance, 2);
    }
    unset($entry);

    // Totals
    $total_invoiced = array_sum(array_column($ledger, 'debit'));
    $total_paid     = array_sum(array_column($ledger, 'credit'));

    json_response([
        'success'        => true,
        'company'        => ['name' => $company['name'], 'address' => $company['address'] ?? ''],
        'ledger'         => $ledger,
        'total_invoiced' => round($total_invoiced, 2),
        'total_paid'     => round($total_paid, 2),
        'outstanding'    => round($total_invoiced - $total_paid, 2),
    ]);
    break;
```

### Verify
- `?action=summary` → suppliers with invoices/payments
- `?action=statement&supplier_id=X` → correct rows + running balance
- Date filter narrows results correctly
- Voided invoices excluded

---

## Phase 7 — `statement.php` (Per-Supplier Ledger UI)
**Estimated tokens: ~7,500**
**Output: new file `modules/supplier_ledger/statement.php`**
**Reference file to provide: `modules/billing/statement.php`**

Mirror of `modules/billing/statement.php`. Key differences:

| billing/statement.php | supplier_ledger/statement.php |
|---|---|
| "Party Ledger" title | "Supplier Ledger" title |
| Party select → all companies | Supplier select → all companies |
| AJAX endpoint: `ajax_billing.php` | AJAX endpoint: `ajax_supplier.php` |
| "Bill No" column header | "Purchase Invoice No" header |
| "DI No" column (stock-out link) | "Supplier Ref No" column (`ref_no`) |
| Invoice type badge: `badge-blue "Invoice"` | Same |
| Payment badge: `badge-green "Payment"` | Same |
| Balance > 0 = they owe us (danger) | Balance > 0 = we owe them (danger) |
| Print → `print_statement.php` | Print → `print_supplier_statement.php` |
| Back link → Billing Invoices | Back link → Supplier Ledger |

### Ledger table columns
```
# | Date | Type | Purchase Invoice No | Supplier Ref No | Description | Qty | Unit Price | Amount | Debit | Credit | Balance
```

### Balance colour logic (same as billing)
```javascript
const balColor = entry.balance > 0.009
    ? 'var(--danger)'   // positive = we owe supplier
    : entry.balance < -0.009
    ? 'var(--success)'  // negative = overpaid supplier
    : 'var(--text-3)';
```

### Grand total box labels
```javascript
// billing: "Balance Due" → supplier: same (we owe them = payable)
// billing: "Advance Balance" → supplier: "Overpayment" (we overpaid)
const lbl = out > 0 ? 'Balance Payable' : out < 0 ? 'Overpayment' : 'Fully Settled';
```

### Print button
```javascript
function openPrintLayout() {
    const supId = document.getElementById('stmtSupplier').value;
    const from  = document.getElementById('stmtFrom').value || '';
    const to    = document.getElementById('stmtTo').value   || '';
    window.open(
        `${window.APP_BASE||''}/modules/supplier_ledger/print_supplier_statement.php`
        + `?supplier_id=${encodeURIComponent(supId)}&from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`,
        '_blank'
    );
}
```

### Page header
```php
<div class="page-header">
  <div>
    <h2 class="page-title">Supplier Ledger</h2>
    <p class="page-subtitle">Purchase invoice &amp; payment history — per supplier</p>
  </div>
  <a href="index.php" class="btn btn-ghost inline-icon">← Invoices</a>
</div>
```

### Verify
- Select supplier → Load Ledger → rows render with running balance
- Date filter works
- Print opens correct URL

---

## Phase 8 — `print_supplier_statement.php`
**Estimated tokens: ~5,000**
**Output: new file `modules/supplier_ledger/print_supplier_statement.php`**
**Reference file to provide: `modules/billing/print_statement.php`**

Mirror of `modules/billing/print_statement.php`. Key differences:

| billing version | supplier version |
|---|---|
| `is_module_enabled('billing_stmt')` | `is_module_enabled('supplier_ledger')` |
| `$company_id = (int)$_GET['company_id']` | `$supplier_id = (int)$_GET['supplier_id']` |
| `FROM invoices inv WHERE inv.company_id=?` | `FROM supplier_invoices si WHERE si.supplier_id=?` |
| `JOIN invoice_items` | `JOIN supplier_invoice_items` |
| `FROM payments p WHERE p.company_id=?` | `FROM supplier_payments sp WHERE sp.supplier_id=?` |
| Title: "Account Statement" | Title: "Supplier Account Statement" |
| Column: "Bill No" / "DI No" | Column: "Purchase Invoice No" / "Supplier Ref No" |
| `$r['di_ref']` = stock-out invoice | `$r['di_ref']` = `ref_no` field |
| Balance label: "Balance Due" (positive = they owe) | "Balance Payable" (positive = we owe) |

### Security block (exact)
```php
<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';

if (!is_module_enabled('supplier_ledger')) {
    http_response_code(404);
    header('Location: ' . APP_BASE . '/index.php');
    exit;
}
require_perm('print');
require_once '../../includes/print_shared.php';

$supplier_id = (int)($_GET['supplier_id'] ?? 0);
$from        = trim($_GET['from'] ?? '');
$to          = trim($_GET['to']   ?? '');

if (!$supplier_id) print_error('Missing supplier_id');
$supplier = db()->prepare('SELECT * FROM companies WHERE id=?');
$supplier->execute([$supplier_id]);
$supplier = $supplier->fetch();
if (!$supplier) print_error('Supplier not found');
```

### Verify
- Opens as clean printable page
- Unauthenticated → redirected to login
- Module disabled → redirected to index
- Viewer without print perm → 403

---

## Phase 9 — Navigation, Module Registry, Settings Export/Import
**Estimated tokens: ~6,000**
**Output: 4 small edits to existing files**
**Files to provide: `includes/module_map.php`, `includes/header.php`, `modules/settings/ajax_export.php`, `modules/settings/index.php`**

### 9a. `includes/module_map.php`

Add after the `work_order` entry and before the `quotation`/Sales block:

```php
/* ── Purchases ──────────────────────────────────────────── */
'supplier_ledger' => [
    'label'      => 'Supplier Ledger',
    'group'      => 'Purchases',
    'icon'       => 'truck',
    'depends_on' => [],
    'admin_only' => false,
    'desc'       => 'Standalone purchase invoices and supplier payment tracking. Uses shared company/party list.',
],
```

### 9b. `includes/header.php`

Insert between the `work_order` `endif` and the `Sales & Billing` group label:

```php
  <?php endif; ?>  ← this is the work_order endif — insert AFTER it

  <?php if (isset($_mod['supplier_ledger']) && $_mod['supplier_ledger']): ?>
  <li class="nav-group-label">Purchases</li>
  <li class="nav-item <?= str_starts_with($active,'supplier_ledger') ? 'active' : '' ?>">
    <a href="<?= $base ?>/modules/supplier_ledger/index.php">
      <svg class="icon icon-truck icon-sw-18" viewBox="0 0 24 24">
        <use href="<?= $assetBase ?>assets/icons/icons.svg#icon-truck"></use>
      </svg>
      <span>Supplier Ledger</span>
    </a>
  </li>
  <?php endif; ?>

  <?php if ($_mod['quotation'] || ...): ?>  ← existing Sales & Billing group check
```

### 9c. `modules/settings/ajax_export.php` — two new cases

Add after `case 'export_party_ledger'` block:

```php
case 'export_supplier_ledger':
    $rows = db()->query("
        SELECT c.name AS supplier, si.invoice_no, si.invoice_date, si.due_date,
               si.ref_no, si.total AS invoice_total, si.amount_paid, si.balance_due,
               si.status AS invoice_status,
               sp.payment_date, sp.amount AS payment_amount,
               sp.method AS payment_method, sp.voucher_no,
               sp.reference, sp.note AS payment_note
        FROM companies c
        JOIN supplier_invoices si   ON si.supplier_id = c.id
        LEFT JOIN supplier_payments sp ON sp.invoice_id = si.id
        ORDER BY c.name, si.invoice_date DESC, sp.payment_date
    ")->fetchAll();
    log_activity('export', 'export_supplier_ledger', 'Supplier ledger exported (' . count($rows) . ' rows)');
    send_csv('supplier_ledger_' . date('Ymd') . '.csv', $rows);
    break;

case 'import_supplier_ledger': {
    require_perm('create');
    [$headers, $rows] = parse_csv_upload('file');
    $required = ['invoice_date', 'supplier', 'invoice_no'];
    foreach ($required as $col) {
        if (!in_array($col, $headers)) {
            json_response(['success' => false, 'error' => "CSV must have column: $col"], 422);
        }
    }

    // Same pattern as import_party_ledger but using supplier_invoices / supplier_payments tables.
    // voucher_no = VN-XXXXX (not MR-XXXXX)
    // supplier_id immutable after creation
    // recalc_supplier_invoice_status() instead of recalc_invoice_status()
    // ... [full implementation mirrors import_party_ledger exactly]
    break;
}
```

### 9d. `modules/settings/index.php`

Find the Data Export/Import section and add Supplier Ledger card alongside Party Ledger:

```html
<!-- Supplier Ledger export/import card -->
<div class="card">
  <div class="card-title">Supplier Ledger</div>
  <p class="text-sm c-text-2" style="margin-bottom:14px">
    Export purchase invoices and payments as CSV. Import migrates historical
    supplier data: auto-creates suppliers, records purchase invoices, and
    imports all payments.
  </p>
  <div style="display:flex;gap:8px">
    <button class="btn btn-ghost" onclick="exportSupplierLedger()">Export CSV</button>
    <button class="btn btn-ghost" onclick="document.getElementById('importSupplierLedgerFile').click()">Import CSV</button>
    <input type="file" id="importSupplierLedgerFile" accept=".csv" style="display:none"
           onchange="importSupplierLedger(this)">
  </div>
</div>
```

### Verify
- Nav shows "Purchases" group with "Supplier Ledger" when module enabled
- Module Manager shows "Supplier Ledger" with toggle (enable/disable)
- Export downloads `supplier_ledger_YYYYMMDD.csv`
- Re-import same file → `imported:0, updated:N` (idempotent)
- Import new CSV → correct counts in success toast

---

## Deliverables Summary

| Phase | File | Action |
|---|---|---|
| 1 | `database_supplier.sql` | CREATE — run on server |
| 1 | `modules/settings/ajax_settings.php` | EDIT — add `supplier_product` to `$valid_types` |
| 1 | `modules/settings/ajax_export.php` | EDIT — add `supplier_product` to import valid_types |
| 2 | `modules/supplier_ledger/ajax_supplier.php` | CREATE — security guard + next_no/products/list/view/save |
| 3 | `modules/supplier_ledger/index.php` | CREATE — invoice list + new/edit modal |
| 4 | `modules/supplier_ledger/ajax_supplier.php` | APPEND — mark_received/add_payment/delete_payment/void/delete |
| 5 | `modules/supplier_ledger/index.php` | APPEND — view modal + payment modal + JS |
| 6 | `modules/supplier_ledger/ajax_supplier.php` | APPEND — summary + statement |
| 7 | `modules/supplier_ledger/statement.php` | CREATE — per-supplier ledger UI |
| 8 | `modules/supplier_ledger/print_supplier_statement.php` | CREATE — print layout |
| 9 | `includes/module_map.php` | EDIT — add supplier_ledger entry |
| 9 | `includes/header.php` | EDIT — add Purchases nav group |
| 9 | `modules/settings/ajax_export.php` | EDIT — add export/import cases |
| 9 | `modules/settings/index.php` | EDIT — add export/import card |

**Each phase is independently testable. Always upload the latest ZIP + this plan file.**

---

## Key Design Decisions

**`supplier_id` is immutable after creation.** On edit, the server reads
`supplier_id` from the DB and ignores the POST value. This matches billing's
`company_id` immutability and prevents association tampering.

**`received` not `sent`.** We receive invoices from suppliers. "Sent" has
no meaning on the purchase side. Status maps: `sent` (billing) = `received`
(supplier ledger).

**`VN-` prefix for payments.** Outgoing payments are Voucher Numbers.
Incoming receipts (billing) are Money Receipts (`MR-`). Keeps numbering
unambiguous across modules.

**Shared `companies` table.** A company can be both customer and supplier.
No separate `suppliers` table. The `supplier_product` dropdown type keeps
purchase-side products separate from sale-side products.

**`ref_no` for supplier's own number.** The ERP's sequence is `invoice_no`
(`SI-XXXXX`). `ref_no` stores the supplier's reference for reconciliation.
Both appear in the ledger as separate columns.

**`recalc` must always run inside the same transaction** as the write that
triggers it. Never call `recalc_supplier_invoice_status()` outside a
`beginTransaction/commit` block when the triggering write is also transactional.
