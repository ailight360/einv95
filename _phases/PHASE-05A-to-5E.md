# Phase 5A — Form Foundation (CSS + JS)
**~41k tokens total | Files: app.css (append), app.js (append)**
**Prerequisite: All 4x phases complete**

## Goal
Add all modal + form CSS classes to app.css and unified helper functions to app.js. Output is **append-only** — no existing code is rewritten. Small output despite large input files.

## Files to Change
| File | Strategy |
|------|----------|
| `assets/css/app.css` | Append new CSS blocks after last line |
| `assets/js/app.js` | Append new JS functions after last line |

---

## Checklist

### 5A.1 — Append to app.css (after last line)
```css
/* ===================================================
   PHASE 5A — Modal + Form System
   =================================================== */

/* Modal sizes */
.modal-sm   { max-width: 440px; }
.modal-md   { max-width: 680px; }
.modal-lg   { max-width: 900px; }
.modal-full { max-width: 95vw; }

.modal-dialog {
  max-height: 88vh;
  display: flex;
  flex-direction: column;
}
.modal-header {
  height: 48px; flex-shrink: 0;
  display: flex; align-items: center;
  padding: 0 16px 0 20px;
  border-bottom: 1px solid var(--border);
}
.modal-title { font-weight: 600; font-size: 14px; }
.modal-body  { flex: 1; overflow-y: auto; padding: 16px 20px; }
.modal-footer {
  height: 52px; flex-shrink: 0;
  display: flex; align-items: center;
  justify-content: flex-end; gap: 8px;
  padding: 0 16px;
  border-top: 1px solid var(--border);
  background: var(--surface);
}

/* Form grid */
.form-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 12px; }
.form-grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px 12px; }
.span-2 { grid-column: span 2; }
.span-3 { grid-column: span 3; }

.form-group  { display: flex; flex-direction: column; gap: 3px; }
.form-label  { font-size: 11.5px; font-weight: 500; color: var(--text-2); }
.form-label .req { color: var(--danger); margin-left: 2px; }
.form-error  { font-size: 11px; color: var(--danger); margin-top: 2px; display: none; }
.form-group.has-error .form-control { border-color: var(--danger); box-shadow: 0 0 0 3px var(--danger-subtle); }
.form-group.has-error .form-error   { display: block; }

.form-divider { grid-column: 1/-1; border: none; border-top: 1px solid var(--border); margin: 4px 0; }
.form-section-label {
  grid-column: 1/-1;
  font-size: 11px; font-weight: 600;
  color: var(--text-3); text-transform: uppercase; letter-spacing: .06em;
  margin-top: 4px;
}
```

### 5A.2 — Append to app.js (after last line)
```javascript
/* ===================================================
   PHASE 5A — Unified Modal + Form Helpers
   =================================================== */

function openModal(id) {
  const m = document.getElementById(id);
  if (!m) return;
  m.classList.add('active');
  m.removeAttribute('hidden');
  const first = m.querySelector('input:not([type=hidden]),select,textarea');
  if (first) setTimeout(() => first.focus(), 80);
}

function closeModal(id) {
  const m = document.getElementById(id);
  if (!m) return;
  m.classList.remove('active');
  m.setAttribute('hidden', '');
  const f = m.querySelector('form');
  if (f) {
    f.reset();
    f.querySelectorAll('.has-error').forEach(el => el.classList.remove('has-error'));
  }
}

function validateForm(form) {
  let ok = true;
  form.querySelectorAll('[required]').forEach(field => {
    const g = field.closest('.form-group');
    if (!field.value.trim()) { if (g) g.classList.add('has-error'); ok = false; }
    else { if (g) g.classList.remove('has-error'); }
  });
  return ok;
}

async function saveWithSpinner(btn, fn) {
  const orig = btn.innerHTML;
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner-sm"></span>';
  try { await fn(); }
  finally { btn.disabled = false; btn.innerHTML = orig; }
}

function showToast(msg, type = 'ok') {
  let c = document.querySelector('.toast-container');
  if (!c) { c = document.createElement('div'); c.className = 'toast-container'; document.body.appendChild(c); }
  const t = document.createElement('div');
  t.className = `toast toast-${type}`;
  t.textContent = msg;
  c.appendChild(t);
  setTimeout(() => t.remove(), 3500);
}

// Escape closes any open modal
document.addEventListener('keydown', e => {
  if (e.key === 'Escape')
    document.querySelectorAll('.modal.active').forEach(m => closeModal(m.id));
});
```

## Test After 5A
- [ ] Call `openModal('test')` in console — no errors
- [ ] Call `showToast('hello')` — toast appears bottom-right
- [ ] CSS classes `.form-grid-2`, `.modal-lg`, `.modal-footer` exist in computed styles

## Handoff
> Phase 5A done. Modal CSS + JS helpers appended. Starting Phase 5B — Billing modal rewrite.

---
---

# Phase 5B — Form: Billing Modal
**~26k tokens total | Files: billing/index.php**
**Prerequisite: Phase 5A complete**

## Goal
Rewrite only the invoice modal section in billing/index.php. Use `.modal-lg`, sticky footer, `form-grid-2`, autofocus, and `saveWithSpinner`.

## Checklist

### 5B.1 — Find the existing invoice modal
Locate the `<div id="invoiceModal"` (or similar) block. Replace the entire modal div with:

```html
<div class="modal modal-lg" id="invoiceModal" hidden>
  <div class="modal-dialog">
    <div class="modal-header">
      <span class="modal-title" id="invModalTitle">New Invoice</span>
      <button class="btn-icon ml-auto" onclick="closeModal('invoiceModal')" aria-label="Close">&#x2715;</button>
    </div>
    <div class="modal-body">
      <form id="invoiceForm" novalidate>
        <input type="hidden" id="invId" name="id">
        <div class="form-grid-2">
          <div class="form-group span-2">
            <label class="form-label" for="invParty">Party <span class="req">*</span></label>
            <select class="form-control" id="invParty" name="party_id" required>
              <option value="">Select party…</option>
            </select>
            <span class="form-error">Party is required</span>
          </div>
          <div class="form-group">
            <label class="form-label" for="invNo">Invoice No <span class="req">*</span></label>
            <input type="text" class="form-control" id="invNo" name="inv_no" required>
            <span class="form-error">Required</span>
          </div>
          <div class="form-group">
            <label class="form-label" for="invDate">Date <span class="req">*</span></label>
            <input type="date" class="form-control" id="invDate" name="inv_date" required>
            <span class="form-error">Required</span>
          </div>
          <div class="form-group">
            <label class="form-label" for="invDue">Due Date</label>
            <input type="date" class="form-control" id="invDue" name="due_date">
          </div>
          <div class="form-group">
            <label class="form-label" for="invStatus">Status</label>
            <select class="form-control" id="invStatus" name="status">
              <option value="draft">Draft</option>
              <option value="sent">Sent</option>
              <option value="partial">Partial</option>
              <option value="paid">Paid</option>
            </select>
          </div>
        </div>
        <hr class="form-divider" style="margin:12px 0">
        <div class="form-section-label">Line Items</div>
        <div class="table-shell" style="margin-bottom:8px">
          <table class="table table-dense">
            <thead><tr>
              <th>Description</th>
              <th style="width:80px">Qty</th>
              <th style="width:110px">Unit Price</th>
              <th style="width:110px" class="text-right">Total</th>
              <th style="width:32px"></th>
            </tr></thead>
            <tbody id="invLines"></tbody>
          </table>
        </div>
        <button type="button" class="btn btn-ghost btn-sm" onclick="addInvLine()">+ Add Line</button>
        <hr class="form-divider" style="margin:12px 0">
        <div class="form-grid-2" style="max-width:340px;margin-left:auto">
          <span class="form-label text-right" style="align-self:center">Subtotal</span>
          <span class="mono text-right" id="invSubtotal">0.00</span>
          <span class="form-label text-right" style="align-self:center">Discount</span>
          <input type="number" class="form-control mono text-right" id="invDiscount" name="discount" value="0" min="0" step="0.01" oninput="recalcInv()">
          <span class="form-label text-right" style="align-self:center">Tax %</span>
          <input type="number" class="form-control mono text-right" id="invTax" name="tax_pct" value="0" min="0" max="100" step="0.1" oninput="recalcInv()">
          <strong class="form-label text-right" style="align-self:center">Total</strong>
          <strong class="mono text-right" id="invTotal">0.00</strong>
        </div>
        <hr class="form-divider" style="margin:12px 0">
        <div class="form-group">
          <label class="form-label" for="invNotes">Notes</label>
          <textarea class="form-control" id="invNotes" name="notes" rows="2" style="resize:vertical"></textarea>
        </div>
      </form>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-ghost" onclick="closeModal('invoiceModal')">Cancel</button>
      <button type="button" class="btn btn-primary" id="btnSaveInv" onclick="saveInvoice()">Save Invoice</button>
    </div>
  </div>
</div>
```

### 5B.2 — Update JS open/save functions
Replace `openInvoiceModal()` (or equivalent) with:
```javascript
function openNewInvoice() {
  document.getElementById('invModalTitle').textContent = 'New Invoice';
  document.getElementById('invId').value = '';
  document.getElementById('invoiceForm').reset();
  document.getElementById('invLines').innerHTML = '';
  addInvLine();
  recalcInv();
  openModal('invoiceModal');
}
function saveInvoice() {
  const form = document.getElementById('invoiceForm');
  if (!validateForm(form)) return;
  saveWithSpinner(document.getElementById('btnSaveInv'), async () => {
    const data = new FormData(form);
    data.append('action', document.getElementById('invId').value ? 'update_invoice' : 'save_invoice');
    data.append('lines', JSON.stringify(collectInvLines()));
    const r = await fetch('ajax_billing.php', {method:'POST',body:data});
    const j = await r.json();
    if (j.success) { closeModal('invoiceModal'); loadInvoices(); showToast(j.message||'Saved'); }
    else showToast(j.error||'Error', 'error');
  });
}
```

## Test After 5B
- [ ] Invoice modal opens at 900px, body scrollable, footer sticky
- [ ] Required fields show validation error on empty submit
- [ ] Spinner appears on Save button while saving
- [ ] Toast shows on success/error

## Handoff
> Phase 5B done. Billing invoice modal rewritten. Starting Phase 5C — Quotation modal.

---
---

# Phase 5C — Form: Quotation Modal
**~20k tokens total | Files: quotation/index.php**
**Prerequisite: Phase 5A complete**

## Goal
Rewrite quotation modal HTML in quotation/index.php to match billing modal standard.

## Checklist

### 5C.1 — Replace quotation modal with modal-lg version
Same structure as billing modal but:
- Modal ID: `quoteModal`
- Fields: `quote_no`, `quote_date`, `expiry_date`, `party_id`, `status` (draft/sent/accepted/rejected/expired), `notes`
- Line items table: same columns as billing
- Totals: subtotal + discount + tax + total (same recalc pattern)

### 5C.2 — Update open/save functions
```javascript
function openNewQuote() { /* same pattern as billing */ openModal('quoteModal'); }
function saveQuote() {
  const form = document.getElementById('quoteForm');
  if (!validateForm(form)) return;
  saveWithSpinner(document.getElementById('btnSaveQuote'), async () => {
    const data = new FormData(form);
    data.append('action', document.getElementById('quoteId').value ? 'update_quote' : 'save_quote');
    data.append('lines', JSON.stringify(collectQuoteLines()));
    const r = await fetch('ajax_quotation.php', {method:'POST',body:data});
    const j = await r.json();
    if (j.success) { closeModal('quoteModal'); loadQuotes(); showToast(j.message||'Saved'); }
    else showToast(j.error||'Error','error');
  });
}
```

## Test After 5C
- [ ] Quote modal 900px, sticky footer, line items
- [ ] Status options: draft/sent/accepted/rejected/expired
- [ ] Escape closes, cancel clears form

## Handoff
> Phase 5C done. Quotation modal rewritten. Starting Phase 5D.

---
---

# Phase 5D — Forms: Expense Modal + Stock Add Pages
**~46k tokens total | Files: expense/index.php, stock_in/add.php, stock_out/add.php**
**Prerequisite: Phase 5A complete**

## Goal
Expense modal (680px). stock_in/add.php and stock_out/add.php converted to page-form layout (page-toolbar + form-grid-2 card layout).

## Checklist

### 5D.1 — Expense Modal (modal-md, 680px)
Fields in form-grid-2:
```
[Expense Head *]   — span-2, select
[Date *]           [Amount *]
[Payment Mode]     [Reference No]
[Description]      — span-2, textarea rows=2
```
Save via `ajax_expense.php` action `save_expense` / `update_expense`.

### 5D.2 — stock_in/add.php — Page Form Layout
Replace the existing page layout with:
```
page-toolbar:
  Breadcrumb: Dashboard / Goods Received / New GRN
  Title: New GRN  (or "Edit GRN #X" when editing)
  Actions: [Cancel → index.php] [Save GRN]

page-content (max-width: 900px):
  card: Header fields (form-grid-2)
    [Supplier *]    [GRN No *]
    [GRN Date *]    [Supplier Ref / Invoice No]
    [Notes — span-2]

  card: Line Items
    table-shell: Material | Qty | Unit | Unit Cost | Total | ✕
    [+ Add Item] button
    Grand Total (right-aligned)
```
JS `saveGrn()` uses `saveWithSpinner` + `validateForm`. On success: `window.location.href = 'index.php?saved=1'`.

### 5D.3 — stock_out/add.php — Page Form Layout
Same pattern but for Delivery Challans:
```
page-toolbar:
  Breadcrumb: Dashboard / Delivery Challans / New DC
  Title: New Delivery Challan
  Actions: [Cancel] [Save DC]

card: Header (form-grid-2)
  [Party *]         [DC No *]
  [DC Date *]       [Work Order (optional, select)]
  [Vehicle No]      [Driver Name]
  [Notes — span-2]

card: Line Items
  table-shell: Item | Qty | Unit | Rate | Total | ✕
  [+ Add Item]
  Grand Total
```

## Test After 5D
- [ ] Expense modal 680px, all fields fit without scroll
- [ ] stock_in/add.php shows page-toolbar with breadcrumb, form in cards
- [ ] stock_out/add.php same structure, has Vehicle No + Driver fields
- [ ] Both add pages validate required fields and show spinner on save

## Handoff
> Phase 5D done. Expense modal + both stock add pages updated. Starting Phase 5E.

---
---

# Phase 5E — Forms: Work Order + Employees + COA Modals
**~42k tokens total | Files: work_order/index.php, salary/employees.php, coa/index.php**
**Prerequisite: Phase 5A complete**

## Goal
Rewrite three modal forms to modal-md (680px) with form-grid-2 and sticky footer.

## Checklist

### 5E.1 — Work Order Modal (modal-md)
Fields in form-grid-2:
```
[WO No *]          [Date *]
[Party *]          — span-2
[Description *]    — span-2
[Qty Ordered *]    [Unit]
[Status]           [Target Delivery]
[Notes — span-2]
```

### 5E.2 — Employee Modal (modal-md)
Fields in form-grid-2:
```
[Full Name *]      [Employee Code]
[Department]       [Designation]
[Join Date]        [Status: Active/Inactive]
[Basic Salary *]   [Phone]
[Email]            [NID No]
[Address — span-2]
```

### 5E.3 — COA Account Modal (modal-md)
Fields in form-grid-2:
```
[Account Code *]   [Account Name *]
[Account Type *]   [Parent Account]
[Opening Balance]  [Balance Type: Dr/Cr]
[Description — span-2]
```

### 5E.4 — All three modals
- Use `openModal(id)` / `closeModal(id)` from Phase 5A
- Use `validateForm(form)` for required fields
- Use `saveWithSpinner(btn, fn)` for save buttons
- Show `showToast()` on success/error

## Test After 5E
- [ ] WO modal: wo_no + wo_date + party + description all required
- [ ] Employee modal: name + basic_salary required
- [ ] COA modal: code + name + type required
- [ ] All three: Escape closes, form resets on close

## Handoff
> Phase 5E done. All form modals complete. Starting Phase 6 — Dashboard.
