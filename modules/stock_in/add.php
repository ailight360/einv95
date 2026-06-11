<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';  // auth before any DB work
require_once '../../includes/header.php';

$editId   = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editData = null;
$editItems= [];

if ($editId) {
  $editData = db()->prepare('SELECT s.*,d.value AS mfg_name FROM stock_in s JOIN dropdown_values d ON s.mfg_id=d.id WHERE s.id=?');
  $editData->execute([$editId]);
  $editData = $editData->fetch();
  if (!$editData) { header('Location: index.php'); exit; }
  $editItems = db()->prepare('SELECT i.*,
    p.value AS product_name,
    qu.value AS qty_uom_name,
    g.name AS group_name
    FROM stock_in_items i
    LEFT JOIN dropdown_values p  ON i.product_id=p.id
    LEFT JOIN dropdown_values qu ON i.qty_uom_id=qu.id
    LEFT JOIN group_products g   ON i.group_id=g.id
    WHERE i.stock_in_id=? ORDER BY i.sort_order, i.id');
  $editItems->execute([$editId]);
  $editItems = $editItems->fetchAll();
}

$products = get_dropdown('product');
$mfgs     = get_dropdown('mfg');
$qtyUoms  = get_dropdown('qty_uom');
$groups   = db()->query('SELECT g.*,p1.value AS p1,p2.value AS p2 FROM group_products g
  JOIN dropdown_values p1 ON g.product1_id=p1.id
  JOIN dropdown_values p2 ON g.product2_id=p2.id ORDER BY g.name')->fetchAll();

$pageTitle = $editId ? 'Edit GRN #' . $editId : 'New Goods Received Note';
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('stock_in')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Goods Received');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Stock Transactions';
$GLOBALS['breadcrumb_page']  = 'New GRN';
include_layout_header($pageTitle, 'stock_in');

function select_opts(array $items, $selected = 0): string {
  $html = '<option value="">— Select —</option>';
  foreach ($items as $i) {
    $sel  = ($i['id'] == $selected) ? ' selected' : '';
    $html .= "<option value=\"{$i['id']}\"{$sel}>" . htmlspecialchars($i['value'] ?? $i['name']) . '</option>';
  }
  return $html;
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
    <a href="index.php" class="btn btn-ghost btn-sm inline-icon"><svg class="icon icon-arrow-left icon-14" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-arrow-left"></use></svg> Back</a>
  </div>

  <form id="stockInForm">
    <input type="hidden" name="id" value="<?= $editId ?>">

    <!-- Header row -->
    <div class="grid-3 mb-18">
      <div class="form-group">
        <label class="form-label">Date *</label>
        <input type="date" name="date" class="form-control" required
               value="<?= $editData['date'] ?? date('Y-m-d') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Shift *</label>
        <select name="shift" class="form-control" required>
          <option value="day"       <?= (!$editData || $editData['shift']==='day')       ? 'selected' : '' ?>>☀️ Day</option>
          <option value="night"     <?= ($editData && $editData['shift']==='night')      ? 'selected' : '' ?>>🌙 Night</option>
          <option value="day_night" <?= ($editData && $editData['shift']==='day_night')  ? 'selected' : '' ?>>☀️🌙 Day + Night</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">MFG *</label>
        <select name="mfg_id" class="form-control" required>
          <?= select_opts($mfgs, $editData['mfg_id'] ?? 0) ?>
        </select>
      </div>
    </div>

    <div class="section-sep"></div>

    <!-- Product rows -->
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
          <?php if ($item['row_type'] === 'single'): ?>
            <?= singleRowHtml($products, $qtyUoms, $item) ?>
          <?php else: ?>
            <?= groupRowHtml($groups, $qtyUoms, $item) ?>
          <?php endif; ?>
        <?php endforeach; ?>
      <?php else: ?>
        <?= singleRowHtml($products, $qtyUoms) ?>
      <?php endif; ?>
    </div>

    <!-- Totals -->
    <div class="totals-bar mb-18">
      <span class="total-label">Total Qty:</span>
      <div id="totalQty" style="display:flex;gap:12px;flex-wrap:wrap"></div>
    </div>

    <!-- Actions -->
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
function singleRowHtml(array $products, array $qtyUoms, array $d = []): string {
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
        <label class="form-label">Product *</label>
        <div class="qa-wrap">
          <select name="rows[][product_id]" class="form-control" required>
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
  </div>
  <?php return ob_get_clean();
}

function groupRowHtml(array $groups, array $qtyUoms, array $d = []): string {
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
              <?= $g['id']==$gid ? 'selected' : '' ?>>
              <?= htmlspecialchars($g['name']) ?> (<?= htmlspecialchars($g['p1']) ?> + <?= htmlspecialchars($g['p2']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
        <button type="button" class="btn-qa btn-qa-group" title="Quick-add a new group product">+</button>
      </div>
      <input type="hidden" name="rows[][row_type]" value="group">
    </div>

    <!-- Shared qty row -->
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
let _qaMode    = null;   // 'product' | 'group'
let _qaTarget  = null;   // the <select> to update after adding

function openQA(mode, targetSelect) {
  _qaMode   = mode;
  _qaTarget = targetSelect;

  const panel = document.getElementById('qaPanel');
  document.getElementById('qaBodyProduct').hidden = (mode !== 'product');
  document.getElementById('qaBodyGroup').hidden   = (mode !== 'group');

  if (mode === 'product') {
    document.getElementById('qaTitle').textContent = 'Quick Add Product';
    document.getElementById('qaProductValue').value = '';
    setTimeout(() => document.getElementById('qaProductValue').focus(), 60);
  } else {
    document.getElementById('qaTitle').textContent = 'Quick Add Group Product';
    document.getElementById('qaGroupName').value = '';
    document.getElementById('qaGroupP1').value   = '';
    document.getElementById('qaGroupP2').value   = '';
    document.getElementById('qaGroupP1')._ss?.refresh();
    document.getElementById('qaGroupP2')._ss?.refresh();
    setTimeout(() => document.getElementById('qaGroupName').focus(), 60);
  }
  panel.hidden = false;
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

  let payload, newLabel;

  if (_qaMode === 'product') {
    const val = document.getElementById('qaProductValue').value.trim();
    if (!val) { showToast('Product name is required.', 'error'); btn.disabled=false; btn.textContent='Add'; return; }
    payload   = { action: 'add_dropdown', type: 'product', value: val };
    newLabel  = val;
  } else {
    const name = document.getElementById('qaGroupName').value.trim();
    const p1   = document.getElementById('qaGroupP1').value;
    const p2   = document.getElementById('qaGroupP2').value;
    if (!name || !p1 || !p2)      { showToast('All group fields are required.', 'error'); btn.disabled=false; btn.textContent='Add'; return; }
    if (p1 === p2)                 { showToast('Product 1 and Product 2 must differ.', 'error'); btn.disabled=false; btn.textContent='Add'; return; }
    const p1label = document.getElementById('qaGroupP1').options[document.getElementById('qaGroupP1').selectedIndex].text;
    const p2label = document.getElementById('qaGroupP2').options[document.getElementById('qaGroupP2').selectedIndex].text;
    payload  = { action: 'add_group', name, product1_id: p1, product2_id: p2 };
    newLabel = `${name} (${p1label} + ${p2label})`;
  }

  const r = await apiPost(`${BASE}/modules/settings/ajax_settings.php`, payload);
  btn.disabled = false; btn.textContent = 'Add';

  if (!r.success) { showToast(r.error || 'Error adding.', 'error'); return; }

  // Inject new option into the target <select> and select it
  if (_qaTarget) {
    const opt = new Option(newLabel, r.id, true, true);
    if (_qaMode === 'group') {
      // Store data-p1/p2 for group selects
      const p1label = document.getElementById('qaGroupP1').options[document.getElementById('qaGroupP1').selectedIndex].text;
      const p2label = document.getElementById('qaGroupP2').options[document.getElementById('qaGroupP2').selectedIndex].text;
      opt.dataset.p1 = p1label;
      opt.dataset.p2 = p2label;
    }
    _qaTarget.add(opt);
    _qaTarget.value = r.id;
    if (_qaTarget._ss) _qaTarget._ss.refresh();

    // Also inject into all other product selects and the JS template cache
    if (_qaMode === 'product') {
      document.querySelectorAll('select[name*="product_id"]').forEach(sel => {
        if (sel !== _qaTarget && !sel.querySelector(`option[value="${r.id}"]`)) {
          sel.add(new Option(newLabel, r.id));
        }
      });
      // Update JS template
      productSelectHtml += `<option value="${r.id}">${newLabel.replace(/</g,'&lt;')}</option>`;
      // Also update qaGroupP1 / qaGroupP2 with the new product
      ['qaGroupP1','qaGroupP2'].forEach(id => {
        const sel = document.getElementById(id);
        if (!sel.querySelector(`option[value="${r.id}"]`)) sel.add(new Option(newLabel, r.id));
      });
    } else {
      // Update JS group template
      groupSelectHtml += `<option value="${r.id}">${newLabel.replace(/</g,'&lt;')}</option>`;
      document.querySelectorAll('select.group-select').forEach(sel => {
        if (sel !== _qaTarget && !sel.querySelector(`option[value="${r.id}"]`)) {
          const o = new Option(newLabel, r.id);
          const p1label = document.getElementById('qaGroupP1').options[document.getElementById('qaGroupP1').selectedIndex].text;
          const p2label = document.getElementById('qaGroupP2').options[document.getElementById('qaGroupP2').selectedIndex].text;
          o.dataset.p1 = p1label; o.dataset.p2 = p2label;
          sel.add(o);
        }
      });
    }
  }

  showToast(`"${_qaMode === 'product' ? document.getElementById('qaProductValue').value.trim() : document.getElementById('qaGroupName').value.trim()}" added!`, 'success');
  closeQA();
  updateTotals();
});

// Delegate click for dynamically added + buttons
document.getElementById('productRows').addEventListener('click', e => {
  const btn = e.target.closest('.btn-qa-product, .btn-qa-group');
  if (!btn) return;
  const sel = btn.closest('.qa-wrap')?.querySelector('select');
  openQA(btn.classList.contains('btn-qa-product') ? 'product' : 'group', sel);
});

// ── JS row templates ────────────────────────────────────────
let productSelectHtml = `<option value="">— Select Product —</option>
  <?php foreach ($products as $p): echo "<option value='{$p['id']}'>" . htmlspecialchars($p['value'], ENT_QUOTES) . '</option>'; endforeach; ?>`;
let groupSelectHtml = `<option value="">— Select Group —</option>
  <?php foreach ($groups as $g): echo "<option value='{$g['id']}'>" . htmlspecialchars($g['name'] . ' (' . $g['p1'] . ' + ' . $g['p2'] . ')', ENT_QUOTES) . '</option>'; endforeach; ?>`;
const qtyUomHtml = `<option value="">—</option>
  <?php foreach ($qtyUoms as $u): echo "<option value='{$u['id']}'>" . htmlspecialchars($u['value'], ENT_QUOTES) . '</option>'; endforeach; ?>`;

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
          <select name="rows[][product_id]" class="form-control" required>${productSelectHtml}</select>
          <button type="button" class="btn-qa btn-qa-product" title="Quick-add a new product">+</button>
        </div>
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
        <select name="rows[][group_id]" class="form-control group-select" required>${groupSelectHtml}</select>
        <button type="button" class="btn-qa btn-qa-group" title="Quick-add a new group product">+</button>
      </div>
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
  document.getElementById('stockInForm').reset();
  const rows = document.getElementById('productRows');
  rows.innerHTML = '';
  const newRow = makeSingleRow();
  rows.appendChild(newRow);
  initSearchableSelects(newRow);
  updateTotals();
});

// ── Save ──────────────────────────────────────────────────
document.getElementById('stockInForm').addEventListener('submit', async e => {
  e.preventDefault();
  const form = e.target;
  const rows = [];
  form.querySelectorAll('.product-row').forEach(row => {
    const type = row.dataset.type;
    const entry = {
      row_type:   type,
      product_id: type === 'single' ? row.querySelector('[name*="product_id"]')?.value : null,
      group_id:   type === 'group'  ? row.querySelector('[name*="group_id"]')?.value   : null,
      qty:        row.querySelector('.qty-input')?.value || 0,
      qty_uom_id: row.querySelector('.qty-uom-select')?.value || null,
    };
    rows.push(entry);
  });

  const payload = {
    id:     form.querySelector('[name="id"]').value,
    date:   form.querySelector('[name="date"]').value,
    shift:  form.querySelector('[name="shift"]').value,
    mfg_id: form.querySelector('[name="mfg_id"]').value,
    rows:   JSON.stringify(rows)
  };

  const btn = document.getElementById('saveBtn');
  btn.disabled = true; btn.textContent = 'Saving…';

  const r = await apiPost(`${BASE}/modules/stock_in/ajax_stock_in.php`, { action: 'save', ...payload });
  btn.disabled = false; btn.textContent = payload.id ? 'Update' : 'Save';

  if (r.success) {
    showToast('GRN saved!', 'success');
    setTimeout(() => window.location.href = 'index.php', 800);
  } else {
    showToast(r.error || 'Error saving.', 'error');
  }
});

// Init totals
document.addEventListener("DOMContentLoaded", () => setTimeout(updateTotals, 150));
</script>
<?php include_layout_footer_close(); ?>
