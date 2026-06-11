<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';  // auth before any DB work
require_once '../../includes/header.php';

$editId   = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editData = null;
$editItems= [];

if ($editId) {
    $editData = db()->prepare('
        SELECT so.*, c.name AS company_name
        FROM stock_out so
        JOIN companies c ON so.company_id = c.id
        WHERE so.id = ?');
    $editData->execute([$editId]);
    $editData = $editData->fetch();
    if (!$editData) { header('Location: index.php'); exit; }

    $editItems = db()->prepare('
        SELECT i.*,
            p.value  AS product_name,
            qu.value AS qty_uom_name,
            g.name   AS group_name
        FROM stock_out_items i
        LEFT JOIN dropdown_values p  ON i.product_id  = p.id
        LEFT JOIN dropdown_values qu ON i.qty_uom_id  = qu.id
        LEFT JOIN group_products  g  ON i.group_id    = g.id
        WHERE i.stock_out_id = ?
        ORDER BY i.sort_order, i.id');
    $editItems->execute([$editId]);
    $editItems = $editItems->fetchAll();
}

$products  = get_dropdown('product');
$qtyUoms   = get_dropdown('qty_uom');
$companies = db()->query('SELECT id, name FROM companies ORDER BY name')->fetchAll();
$groups    = db()->query('
    SELECT g.*, p1.value AS p1, p2.value AS p2
    FROM group_products g
    JOIN dropdown_values p1 ON g.product1_id = p1.id
    JOIN dropdown_values p2 ON g.product2_id = p2.id
    ORDER BY g.name')->fetchAll();

$pageTitle = $editId ? 'Edit Delivery Invoice #'.$editId : 'New Delivery Invoice';
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('stock_out')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Delivery Invoice');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Stock Transactions';
$GLOBALS['breadcrumb_page']  = 'New Delivery Challan';
include_layout_header($pageTitle, 'stock_out');

/* ── helper: build <option> list ── */
function so_opts(array $items, $sel = 0, string $labelKey = 'value'): string {
    $h = '<option value="">— Select —</option>';
    foreach ($items as $i) {
        $s  = ($i['id'] == $sel) ? ' selected' : '';
        $lbl = htmlspecialchars($i[$labelKey] ?? $i['name'] ?? '');
        $h  .= "<option value=\"{$i['id']}\"{$s}>{$lbl}</option>";
    }
    return $h;
}
?>

<!-- ── Quick-Add Mini-Modal ─────────────────────────────── -->
<div class="qa-panel" id="qaPanel" hidden>
  <div class="qa-box">
    <h4 id="qaTitle">Quick Add</h4>

    <!-- Product -->
    <div id="qaBodyProduct">
      <div class="form-group">
        <label class="form-label">Product Name *</label>
        <input type="text" id="qaProductValue" class="form-control" placeholder="e.g. Product ABC">
      </div>
    </div>

    <!-- Customer / Company -->
    <div id="qaBodyCompany" hidden>
      <div class="form-group">
        <label class="form-label">Customer Name *</label>
        <input type="text" id="qaCompanyName" class="form-control" placeholder="e.g. ABC Trading Co.">
      </div>
      <div class="form-group">
        <label class="form-label">Mobile</label>
        <input type="text" id="qaCompanyMobile" class="form-control" placeholder="Optional">
      </div>
      <div class="form-group">
        <label class="form-label">Address</label>
        <input type="text" id="qaCompanyAddress" class="form-control" placeholder="Optional">
      </div>
    </div>

    <!-- Group Product -->
    <div id="qaBodyGroup" hidden>
      <div class="form-group">
        <label class="form-label">Group Name *</label>
        <input type="text" id="qaGroupName" class="form-control" placeholder="e.g. Combo XY">
      </div>
      <div class="form-group">
        <label class="form-label">Product 1 *</label>
        <select id="qaGroupP1" class="form-control">
          <option value="">— Select —</option>
          <?php foreach ($products as $p): ?>
            <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['value']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Product 2 *</label>
        <select id="qaGroupP2" class="form-control">
          <option value="">— Select —</option>
          <?php foreach ($products as $p): ?>
            <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['value']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="qa-actions">
      <button type="button" class="btn btn-ghost btn-sm" id="qaCancelBtn">Cancel</button>
      <button type="button" class="btn btn-primary btn-sm" id="qaConfirmBtn">Add</button>
    </div>
  </div>
</div>


<div class="card">
    <div class="card-header">
        <span class="card-title"><?= $pageTitle ?></span>
        <div style="display:flex;gap:8px;align-items:center">
            <a href="index.php" class="btn btn-ghost btn-sm inline-icon"><svg class="icon icon-arrow-left icon-14" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-arrow-left"></use></svg> Back</a>
        </div>
    </div>

    <form id="stockOutForm">
        <input type="hidden" name="id" value="<?= $editId ?>">

        <!-- ── Header fields ───────────────────────────────────── -->
        <div class="grid-3-so-header mb-18">
            <div class="form-group">
                <label class="form-label">Date *</label>
                <input type="date" name="date" id="fieldDate" class="form-control" required
                       value="<?= $editData['date'] ?? date('Y-m-d') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">DI No</label>
                <div style="display:flex;gap:8px;align-items:center">
                    <input type="text" name="invoice" id="invoiceField" class="form-control"
                           placeholder="e.g. DI-000001"
                           value="<?= htmlspecialchars($editData['invoice'] ?? '') ?>"
                           style="flex:1"
                           <?= (!empty($editData['invoice_auto'])) ? 'readonly' : '' ?>>
                    <label class="check-row" style="white-space:nowrap;flex-shrink:0">
                        <input type="checkbox" id="autoInvoice"
                               <?= (!empty($editData['invoice_auto'])) ? 'checked' : '' ?>>
                        Auto
                    </label>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Customer *</label>
                <div class="qa-wrap">
                    <select name="company_id" id="fieldCompany" class="form-control" required>
                        <?= so_opts($companies, $editData['company_id'] ?? 0, 'name') ?>
                    </select>
                    <button type="button" class="btn-qa btn-qa-company" title="Quick-add a new customer">+</button>
                </div>
            </div>
        </div>

        <div class="section-sep"></div>

        <!-- ── Product rows ────────────────────────────────────── -->
        <div class="product-lines-header">
            <h3 style="font-size:13px;font-weight:600;color:var(--text-2)">Product Lines</h3>
            <div class="add-row-btns">
                <button type="button" class="btn btn-ghost btn-sm" id="addSingleRow">
                    <svg class="icon icon-plus" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-plus"></use></svg>
                    Single Product
                </button>
                <button type="button" class="btn btn-ghost btn-sm" id="addGroupRow">
                    <svg class="icon icon-plus" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-plus"></use></svg>
                    Group Product
                </button>
            </div>
        </div>

        <div class="product-rows" id="productRows">
            <?php if ($editItems): ?>
                <?php foreach ($editItems as $item): ?>
                    <?php echo $item['row_type'] === 'group'
                        ? soGroupRowHtml($groups,   $qtyUoms, $item)
                        : soSingleRowHtml($products, $qtyUoms, $item); ?>
                <?php endforeach; ?>
            <?php else: ?>
                <?= soSingleRowHtml($products, $qtyUoms) ?>
            <?php endif; ?>
        </div>

        <!-- ── Totals bar ───────────────────────────────────────── -->
        <div class="totals-bar mb-18">
            <span class="total-label">Total Qty:</span>
            <div id="totalQty" style="display:flex;gap:12px;flex-wrap:wrap"></div>
        </div>

        <!-- ── Note ─────────────────────────────────────────────── -->
        <div class="form-group mb-18">
            <label class="form-label">Note / Remarks</label>
            <textarea name="note" class="form-control" rows="3"
                      placeholder="Additional notes, instructions, or delivery details…"><?= htmlspecialchars($editData['note'] ?? '') ?></textarea>
        </div>

        <!-- ── Total Packages ────────────────────────────────────── -->
        <div class="form-group mb-18">
            <label class="form-label">Total Packages <span style="color:var(--text-3);font-weight:400">(saved &amp; shown on print)</span></label>
            <div style="display:flex;gap:10px;align-items:center">
                <input type="number" name="total_pkg" id="totalPkgInput" class="form-control" min="0" step="0.01"
                       style="width:50%"
                       placeholder="e.g. 10"
                       value="<?= htmlspecialchars($editData['total_pkg'] ?? '') ?>">
                <input type="text" name="pkg_unit" id="pkgUnitInput" class="form-control" maxlength="60"
                       style="width:50%"
                       placeholder="Unit, e.g. Dopes"
                       value="<?= htmlspecialchars($editData['pkg_unit'] ?? '') ?>">
            </div>
        </div>

        <!-- ── Actions ──────────────────────────────────────────── -->
        <div style="display:flex;gap:10px">
            <button type="submit" class="btn btn-primary" id="saveBtn">
                <svg class="icon icon-save" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-save"></use></svg>
                <?= $editId ? 'Update' : 'Save' ?>
            </button>
            <button type="button" class="btn btn-ghost" id="clearBtn">Clear</button>
        </div>
    </form>
</div>

<?php
/* ── PHP row-builder helpers ────────────────────────────────── */
function soSingleRowHtml(array $products, array $qtyUoms, array $d = []): string {
    $pid  = $d['product_id']  ?? 0;
    $qty  = isset($d['qty']) && $d['qty'] !== '' ? rtrim(rtrim(number_format((float)$d['qty'], 3, '.', ''), '0'), '.') : '';
    $qid  = $d['qty_uom_id']  ?? 0;
    ob_start(); ?>
    <div class="product-row" data-type="single">
        <div class="product-row-type">
            <svg class="icon icon-circle icon-12" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-circle"></use></svg>
            Single Product
        </div>
        <div class="row-actions">
            <button type="button" class="btn btn-icon-xs btn-act-clone btn-clone-row" title="Clone row"><svg class="icon icon-copy icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-copy"></use></svg></button>
            <button type="button" class="btn btn-icon-xs btn-danger btn-row-del btn-delete-row" title="Remove row"><svg class="icon icon-trash icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button>
        </div>
        <div class="product-row-grid">
            <div class="form-group">
                <label class="form-label">Product * </label> 
                <div class="qa-wrap" style="width:100%;">
                    <select name="rows[][product_id]" class="form-control product-select" required>
                        <option value="">— Select Product —</option>
                        <?php foreach ($products as $p): ?>
                            <option value="<?= $p['id'] ?>" <?= $p['id']==$pid?'selected':'' ?>><?= htmlspecialchars($p['value']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="btn-qa btn-qa-product" title="Quick-add a new product">+</button>
                </div>
                
                <input type="hidden" name="rows[][row_type]" value="single">
            </div>
            
            <div class="form-group">
                <label class="form-label">Qty</label>
                <input type="number" name="rows[][qty]" class="form-control qty-input" min="0" step="0.001" value="<?= $qty ?>">
            </div>
            
            <div class="form-group">
                <label class="form-label">Qty Unit</label>
                <select name="rows[][qty_uom_id]" class="form-control qty-uom-select">
                    <option value="">—</option>
                    <?php foreach ($qtyUoms as $u): ?>
                        <option value="<?= $u['id'] ?>" <?= $u['id']==$qid?'selected':'' ?>><?= htmlspecialchars($u['value']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
        </div>
        <div class="stock-badge-wrap"></div>
    </div>
    <?php return ob_get_clean();
}

function soGroupRowHtml(array $groups, array $qtyUoms, array $d = []): string {
    $gid    = $d['group_id']      ?? 0;
    $qty    = isset($d['qty']) && $d['qty'] !== '' ? rtrim(rtrim(number_format((float)$d['qty'], 3, '.', ''), '0'), '.') : '';
    $qid    = $d['qty_uom_id']    ?? 0;

    ob_start(); ?>
    <div class="product-row" data-type="group">
        <div class="product-row-type c-success">
            <svg class="icon icon-hexagon icon-12" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-hexagon"></use></svg>
            Group Product
        </div>
        <div class="row-actions">
            <button type="button" class="btn btn-icon-xs btn-act-clone btn-clone-row" title="Clone row"><svg class="icon icon-copy icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-copy"></use></svg></button>
            <button type="button" class="btn btn-icon-xs btn-danger btn-row-del btn-delete-row" title="Remove row"><svg class="icon icon-trash icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button>
        </div>

        <!-- Group selector -->
        <div class="form-group mb-10">
            <label class="form-label">Group *</label>
            <div class="qa-wrap">
                <select name="rows[][group_id]" class="form-control group-select" required>
                    <option value="">— Select Group —</option>
                    <?php foreach ($groups as $g): ?>
                        <option value="<?= $g['id'] ?>"
                          data-p1="<?= htmlspecialchars($g['p1'], ENT_QUOTES) ?>"
                          data-p2="<?= htmlspecialchars($g['p2'], ENT_QUOTES) ?>"
                          <?= $g['id']==$gid?'selected':'' ?>>
                            <?= htmlspecialchars($g['name'].' ('.$g['p1'].' + '.$g['p2'].')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="btn-qa btn-qa-group" title="Quick-add a new group product">+</button>
            </div>
            <div class="stock-badge-wrap"></div>
            <input type="hidden" name="rows[][row_type]" value="group">
        </div>

        <!-- Shared qty -->
        <div class="group-row-qty">
            <div class="form-group">
                <label class="form-label">Qty <span style="color:var(--text-3);font-weight:400">(deducted from both products equally)</span></label>
                <input type="number" name="rows[][qty]" class="form-control qty-input" min="0" step="0.001" value="<?= $qty ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Qty Unit</label>
                <select name="rows[][qty_uom_id]" class="form-control qty-uom-select">
                    <option value="">—</option>
                    <?php foreach ($qtyUoms as $u): ?>
                        <option value="<?= $u['id'] ?>" <?= $u['id']==$qid?'selected':'' ?>><?= htmlspecialchars($u['value']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

    </div>
    <?php return ob_get_clean();
}
?>
<?php
require_once '../../includes/footer.php';
include_layout_footer_assets();
?>
<script>
// BASE is defined globally in app.js

// ── Quick-Add state ────────────────────────────────────────────
let _qaMode    = null;   // 'product' | 'company' | 'group'
let _qaTarget  = null;   // the <select> to update after adding

function openQA(mode, targetSelect) {
  _qaMode   = mode;
  _qaTarget = targetSelect;

  document.getElementById('qaBodyProduct').hidden = (mode !== 'product');
  document.getElementById('qaBodyCompany').hidden = (mode !== 'company');
  document.getElementById('qaBodyGroup').hidden   = (mode !== 'group');

  if (mode === 'product') {
    document.getElementById('qaTitle').textContent = 'Quick Add Product';
    document.getElementById('qaProductValue').value = '';
    setTimeout(() => document.getElementById('qaProductValue').focus(), 60);
  } else if (mode === 'company') {
    document.getElementById('qaTitle').textContent = 'Quick Add Customer';
    document.getElementById('qaCompanyName').value    = '';
    document.getElementById('qaCompanyMobile').value  = '';
    document.getElementById('qaCompanyAddress').value = '';
    setTimeout(() => document.getElementById('qaCompanyName').focus(), 60);
  } else {
    document.getElementById('qaTitle').textContent = 'Quick Add Group Product';
    document.getElementById('qaGroupName').value = '';
    document.getElementById('qaGroupP1').value   = '';
    document.getElementById('qaGroupP2').value   = '';
    document.getElementById('qaGroupP1')._ss?.refresh();
    document.getElementById('qaGroupP2')._ss?.refresh();
    setTimeout(() => document.getElementById('qaGroupName').focus(), 60);
  }
  document.getElementById('qaPanel').hidden = false;
}

function closeQA() {
  document.getElementById('qaPanel').hidden = true;
  _qaMode = null; _qaTarget = null;
}

document.getElementById('qaCancelBtn').addEventListener('click', closeQA);
document.getElementById('qaPanel').addEventListener('click', e => {
  if (e.target === document.getElementById('qaPanel')) closeQA();
});

document.getElementById('qaConfirmBtn').addEventListener('click', async () => {
  const btn = document.getElementById('qaConfirmBtn');
  btn.disabled = true; btn.textContent = 'Adding…';

  let payload, newLabel, newId;

  if (_qaMode === 'product') {
    const val = document.getElementById('qaProductValue').value.trim();
    if (!val) { showToast('Product name is required.', 'error'); btn.disabled=false; btn.textContent='Add'; return; }
    payload  = { action: 'add_dropdown', type: 'product', value: val };
    newLabel = val;

  } else if (_qaMode === 'company') {
    const name    = document.getElementById('qaCompanyName').value.trim();
    const mobile  = document.getElementById('qaCompanyMobile').value.trim();
    const address = document.getElementById('qaCompanyAddress').value.trim();
    if (!name) { showToast('Customer name is required.', 'error'); btn.disabled=false; btn.textContent='Add'; return; }
    payload  = { action: 'add_company', name, mobile, address, remarks: '' };
    newLabel = name;

  } else {
    const name = document.getElementById('qaGroupName').value.trim();
    const p1   = document.getElementById('qaGroupP1').value;
    const p2   = document.getElementById('qaGroupP2').value;
    if (!name || !p1 || !p2)  { showToast('All group fields are required.', 'error'); btn.disabled=false; btn.textContent='Add'; return; }
    if (p1 === p2)             { showToast('Product 1 and Product 2 must differ.', 'error'); btn.disabled=false; btn.textContent='Add'; return; }
    const p1lbl = document.getElementById('qaGroupP1').options[document.getElementById('qaGroupP1').selectedIndex].text;
    const p2lbl = document.getElementById('qaGroupP2').options[document.getElementById('qaGroupP2').selectedIndex].text;
    payload  = { action: 'add_group', name, product1_id: p1, product2_id: p2 };
    newLabel = `${name} (${p1lbl} + ${p2lbl})`;
  }

  const r = await apiPost(`${BASE}/modules/settings/ajax_settings.php`, payload);
  btn.disabled = false; btn.textContent = 'Add';

  if (!r.success) { showToast(r.error || 'Error adding.', 'error'); return; }

  // Inject new option and auto-select it
  if (_qaTarget) {
    const opt = new Option(newLabel, r.id, true, true);
    if (_qaMode === 'group') {
      const p1lbl = document.getElementById('qaGroupP1').options[document.getElementById('qaGroupP1').selectedIndex].text;
      const p2lbl = document.getElementById('qaGroupP2').options[document.getElementById('qaGroupP2').selectedIndex].text;
      opt.dataset.p1 = p1lbl; opt.dataset.p2 = p2lbl;
    }
    _qaTarget.add(opt);
    _qaTarget.value = r.id;
    if (_qaTarget._ss) _qaTarget._ss.refresh();

    if (_qaMode === 'product') {
      // Propagate to all other product selects + JS template
      document.querySelectorAll('select[name*="product_id"]').forEach(sel => {
        if (sel !== _qaTarget && !sel.querySelector(`option[value="${r.id}"]`))
          sel.add(new Option(newLabel, r.id));
      });
      productOptsHtml += `<option value="${r.id}">${newLabel.replace(/</g,'&lt;')}</option>`;
      ['qaGroupP1','qaGroupP2'].forEach(id => {
        const s = document.getElementById(id);
        if (!s.querySelector(`option[value="${r.id}"]`)) s.add(new Option(newLabel, r.id));
      });

    } else if (_qaMode === 'group') {
      document.querySelectorAll('select.group-select').forEach(sel => {
        if (sel !== _qaTarget && !sel.querySelector(`option[value="${r.id}"]`)) {
          const p1lbl = document.getElementById('qaGroupP1').options[document.getElementById('qaGroupP1').selectedIndex].text;
          const p2lbl = document.getElementById('qaGroupP2').options[document.getElementById('qaGroupP2').selectedIndex].text;
          const o = new Option(newLabel, r.id);
          o.dataset.p1 = p1lbl; o.dataset.p2 = p2lbl;
          sel.add(o);
        }
      });
      groupOptsHtml += `<option value="${r.id}">${newLabel.replace(/</g,'&lt;')}</option>`;
    }
    // company: only one select, already updated above
  }

  const addedName = _qaMode === 'product' ? document.getElementById('qaProductValue').value.trim()
                  : _qaMode === 'company' ? document.getElementById('qaCompanyName').value.trim()
                  : document.getElementById('qaGroupName').value.trim();
  showToast(`"${addedName}" added!`, 'success');
  closeQA();
  updateTotals();
});

// Delegate click for dynamically added + buttons in product rows
document.getElementById('productRows').addEventListener('click', e => {
  const btn = e.target.closest('.btn-qa-product, .btn-qa-group');
  if (!btn) return;
  const sel = btn.closest('.qa-wrap')?.querySelector('select');
  openQA(btn.classList.contains('btn-qa-product') ? 'product' : 'group', sel);
});

// Company + button (static, in header)
document.querySelector('.btn-qa-company')?.addEventListener('click', e => {
  openQA('company', document.getElementById('fieldCompany'));
});

/* ── Dynamic row HTML (JS templates) ──────────────────────────── */
let productOptsHtml = `<option value="">— Select Product —</option><?php
    foreach ($products as $p) echo "<option value='{$p['id']}'>" . htmlspecialchars($p['value'], ENT_QUOTES) . '</option>';
?>`;
let groupOptsHtml = `<option value="">— Select Group —</option><?php
    foreach ($groups as $g) echo "<option value='{$g['id']}'>" . htmlspecialchars($g['name'].' ('.$g['p1'].' + '.$g['p2'].')', ENT_QUOTES) . '</option>';
?>`;
const qtyUomHtml = `<option value="">—</option><?php
    foreach ($qtyUoms as $u) echo "<option value='{$u['id']}'>" . htmlspecialchars($u['value'], ENT_QUOTES) . '</option>';
?>`;

function makeSingleRow() {
    const d = document.createElement('div');
    d.className = 'product-row'; d.dataset.type = 'single';
    d.innerHTML = `
        <div class="product-row-type"><svg class="icon icon-circle icon-12" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-circle"></use></svg> Single Product</div>
        <div class="row-actions">
            <button type="button" class="btn btn-icon-xs btn-act-clone btn-clone-row" title="Clone row"><svg class="icon icon-copy icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-copy"></use></svg></button>
            <button type="button" class="btn btn-icon-xs btn-danger btn-row-del btn-delete-row" title="Remove row"><svg class="icon icon-trash icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button>
        </div>
        <div class="product-row-grid">
            <div class="form-group"><label class="form-label">Product *</label>
                <div class="qa-wrap">
                    <select name="rows[][product_id]" class="form-control product-select" required>${productOptsHtml}</select>
                    <button type="button" class="btn-qa btn-qa-product" title="Quick-add a new product">+</button>
                </div>
                <div class="stock-badge-wrap"></div>
                <input type="hidden" name="rows[][row_type]" value="single">
            </div>
            <div class="form-group"><label class="form-label">Qty</label>
                <input type="number" name="rows[][qty]" class="form-control qty-input" min="0" step="0.001"></div>
            <div class="form-group"><label class="form-label">Qty Unit</label>
                <select name="rows[][qty_uom_id]" class="form-control qty-uom-select">${qtyUomHtml}</select></div>
        </div>`;
    return d;
}

function makeGroupRow() {
    const d = document.createElement('div');
    d.className = 'product-row'; d.dataset.type = 'group';
    d.innerHTML = `
        <div class="product-row-type c-success">
            <svg class="icon icon-hexagon icon-12" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-hexagon"></use></svg>
            Group Product
        </div>
        <div class="row-actions">
            <button type="button" class="btn btn-icon-xs btn-act-clone btn-clone-row" title="Clone row"><svg class="icon icon-copy icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-copy"></use></svg></button>
            <button type="button" class="btn btn-icon-xs btn-danger btn-row-del btn-delete-row" title="Remove row"><svg class="icon icon-trash icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button>
        </div>
        <div class="form-group mb-10">
            <label class="form-label">Group *</label>
            <div class="qa-wrap">
                <select name="rows[][group_id]" class="form-control group-select" required>${groupOptsHtml}</select>
                <button type="button" class="btn-qa btn-qa-group" title="Quick-add a new group product">+</button>
            </div>
            <div class="stock-badge-wrap"></div>
            <input type="hidden" name="rows[][row_type]" value="group">
        </div>
        <div class="group-row-qty">
            <div class="form-group">
                <label class="form-label">Qty <span style="color:var(--text-3);font-weight:400">(deducted from both products equally)</span></label>
                <input type="number" name="rows[][qty]" class="form-control qty-input" min="0" step="0.001">
            </div>
            <div class="form-group">
                <label class="form-label">Qty Unit</label>
                <select name="rows[][qty_uom_id]" class="form-control qty-uom-select">${qtyUomHtml}</select>
            </div>
        </div>
    `;
    return d;
}

document.getElementById('addSingleRow').addEventListener('click', () => {
    const row = makeSingleRow();
    document.getElementById('productRows').appendChild(row);
    initSearchableSelects(row);
    updateTotals();
});
document.getElementById('addGroupRow').addEventListener('click', () => {
    const row = makeGroupRow();
    document.getElementById('productRows').appendChild(row);
    initSearchableSelects(row);
    updateTotals();
});

document.getElementById('clearBtn').addEventListener('click', () => {
    document.getElementById('stockOutForm').reset();
    const rows = document.getElementById('productRows');
    rows.innerHTML = '';
    const newRow = makeSingleRow();
    rows.appendChild(newRow);
    initSearchableSelects(newRow);
    updateTotals();
});

/* ── Auto Invoice ─────────────────────────────────────────────── */
document.getElementById('autoInvoice').addEventListener('change', function () {
    const field = document.getElementById('invoiceField');
    if (this.checked) {
        fetch(`${BASE}/modules/stock_out/ajax_stock_out.php?action=auto_invoice`)
            .then(r => r.json())
            .then(d => { field.value = d.invoice; field.readOnly = true; });
    } else {
        field.value = '';
        field.readOnly = false;
    }
});

/* ── Form Submit ──────────────────────────────────────────────── */
document.getElementById('stockOutForm').addEventListener('submit', async e => {
    e.preventDefault();
    const form = e.target;
    const rows = [];
    form.querySelectorAll('.product-row').forEach(row => {
        const type = row.dataset.type;
        const entry = {
            row_type:   type,
            product_id: type === 'single' ? (row.querySelector('[name*="product_id"]')?.value || null) : null,
            group_id:   type === 'group'  ? (row.querySelector('[name*="group_id"]')?.value   || null) : null,
            qty:        row.querySelector('.qty-input')?.value     || 0,
            qty_uom_id: row.querySelector('.qty-uom-select')?.value || null,
        };
        rows.push(entry);
    });

    const payload = {
        id:           form.querySelector('[name="id"]').value,
        date:         form.querySelector('[name="date"]').value,
        invoice:      form.querySelector('[name="invoice"]').value,
        invoice_auto: document.getElementById('autoInvoice').checked ? 1 : 0,
        company_id:   form.querySelector('[name="company_id"]').value,
        note:         form.querySelector('[name="note"]').value,
        total_pkg:    form.querySelector('[name="total_pkg"]').value,
        pkg_unit:     form.querySelector('[name="pkg_unit"]').value,
        rows:         JSON.stringify(rows)
    };

    const btn = document.getElementById('saveBtn');
    btn.disabled = true; btn.textContent = 'Saving…';
    const r = await apiPost(`${BASE}/modules/stock_out/ajax_stock_out.php`, { action: 'save', ...payload });
    btn.disabled = false; btn.textContent = payload.id ? 'Update' : 'Save';

    if (r.success) {
        showToast('Delivery Invoice saved!', 'success');
        setTimeout(() => window.location.href = 'index.php', 800);
    } else {
        showToast(r.error || 'Error saving.', 'error');
    }
});

document.addEventListener("DOMContentLoaded", () => setTimeout(updateTotals, 150));

/* ── Stock availability check ─────────────────────────────────── */

// Cache to avoid repeated fetches for the same product/group
const _stockCache = {};

function fmtStock(net) {
    const parts = Object.entries(net)
        .filter(([, q]) => q !== 0)
        .map(([uom, q]) => `${formatNum(+q)}${uom ? ' ' + uom : ''}`);
    return parts.length ? parts.join(', ') : '0';
}

async function checkStockForRow(row) {
    const type  = row.dataset.type;
    const badge = row.querySelector('.stock-badge-wrap');
    if (!badge) return;

    let id, cacheKey, url;
    if (type === 'single') {
        const sel = row.querySelector('.product-select');
        id = sel ? sel.value : '';
        if (!id) { badge.innerHTML = ''; return; }
        cacheKey = 'product_' + id;
        url = `${BASE}/modules/stock_out/ajax_stock_out.php?action=get_stock&product_id=${id}`;
    } else {
        const sel = row.querySelector('.group-select');
        id = sel ? sel.value : '';
        if (!id) { badge.innerHTML = ''; return; }
        cacheKey = 'group_' + id;
        url = `${BASE}/modules/stock_out/ajax_stock_out.php?action=get_stock&group_id=${id}`;
    }

    badge.innerHTML = '<span class="stock-badge stock-badge-loading">Checking stock…</span>';

    if (!_stockCache[cacheKey]) {
        try {
            const res = await fetch(url);
            _stockCache[cacheKey] = await res.json();
        } catch(e) {
            badge.innerHTML = '';
            return;
        }
    }
    const data = _stockCache[cacheKey];
    if (!data.success) { badge.innerHTML = ''; return; }

    if (type === 'single') {
        const inStock = data.in_stock;
        const stockStr = fmtStock(data.stock || {});
        if (inStock) {
            badge.innerHTML = `<span class="stock-badge stock-badge-ok">✓ In Stock: ${stockStr}</span>`;
            row.classList.remove('row-out-of-stock');
        } else {
            badge.innerHTML = `<span class="stock-badge stock-badge-out">&#x2715; Out of Stock (${stockStr})</span>`;
            row.classList.add('row-out-of-stock');
        }
    } else {
        // Group: show both products + limiting stock
        const s = data.stock || {};
        const p1Name = s.p1?.name || 'Product 1';
        const p2Name = s.p2?.name || 'Product 2';
        const p1Str  = fmtStock(s.p1?.net || {});
        const p2Str  = fmtStock(s.p2?.net || {});
        const limStr = fmtStock(s.limiting || {});
        const inStock = data.in_stock;
        if (inStock) {
            badge.innerHTML = `
                <div class="stock-badge-group">
                    <span class="stock-badge stock-badge-ok">✓ In Stock</span>
                    <span class="stock-badge-detail">${p1Name}: ${p1Str}</span>
                    <span class="stock-badge-detail">${p2Name}: ${p2Str}</span>
                    <span class="stock-badge-detail stock-badge-limiting">Limiting: ${limStr}</span>
                </div>`;
            row.classList.remove('row-out-of-stock');
        } else {
            badge.innerHTML = `
                <div class="stock-badge-group">
                    <span class="stock-badge stock-badge-out">&#x2715; Out of Stock</span>
                    <span class="stock-badge-detail">${p1Name}: ${p1Str}</span>
                    <span class="stock-badge-detail">${p2Name}: ${p2Str}</span>
                </div>`;
            row.classList.add('row-out-of-stock');
        }
    }
}

// Delegate change events on product and group selects
document.getElementById('productRows').addEventListener('change', e => {
    const sel = e.target;
    if (sel.matches('.product-select') || sel.matches('.group-select')) {
        const row = sel.closest('.product-row');
        // Invalidate cache for previously selected value
        const cacheKey = row.dataset.type === 'single'
            ? 'product_' + sel.value
            : 'group_' + sel.value;
        delete _stockCache[cacheKey];
        checkStockForRow(row);
    }
});

// Check stock on page load for pre-filled edit rows
document.addEventListener('DOMContentLoaded', () => {
    setTimeout(() => {
        document.querySelectorAll('.product-row').forEach(checkStockForRow);
    }, 200);
});

// Block form submit if any row is out of stock
document.getElementById('stockOutForm').addEventListener('submit', e => {
    const outRows = document.querySelectorAll('.product-row.row-out-of-stock');
    if (outRows.length > 0) {
        e.preventDefault();
        e.stopImmediatePropagation();
        showToast('Cannot save: one or more products are out of stock. Please remove or replace them.', 'error');
        outRows[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}, true); // capture phase so it fires before the existing submit handler

</script>
<?php include_layout_footer_close(); ?>
