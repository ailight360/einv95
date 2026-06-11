<?php
require_once '../../includes/config.php';
require_once '../../includes/header.php';
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('material')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Material');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Inventory';
$GLOBALS['breadcrumb_page']  = 'Material';
include_layout_header('Material', 'material');

$sources   = get_dropdown('sources');
$materials = get_dropdown('material');
$uoms      = get_dropdown('qty_uom');
?>

<div class="page-header">
  <div>
    <h2 class="page-title">Material</h2>
    <p class="page-subtitle">Track raw material receipts and consumption</p>
  </div>
</div>

<div class="tabs-wrapper" data-tab-group="material"><div class="tabs">
    <button class="tab-btn active" data-tab="entry">Data Entry</button>
    <button class="tab-btn"        data-tab="records">Records</button>
    <button class="tab-btn"        data-tab="balance">Inventory</button>
</div>

<!-- ════════════════════════════════════════════════════════════
     TAB 1 — Data Entry
═════════════════════════════════════════════════════════════ -->
<div class="tab-panel active" id="tab-entry" data-tab-panel="entry">
<div class="card">
    <div class="card-header">
        <span class="card-title" id="matFormTitle">New Material Entry</span>
    </div>
    <form id="matForm">
        <input type="hidden" id="matEditId">

        <!-- Header row -->
        <div class="grid-4-resin mb-18">
            <div class="form-group">
                <label class="form-label">Date *</label>
                <input type="date" id="matDate" class="form-control" required value="<?= date('Y-m-d') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Shift *</label>
                <select id="matShift" class="form-control">
                    <option value="day">☀️ Day</option>
                    <option value="night">🌙 Night</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Transaction *</label>
                <select id="matTxn" class="form-control">
                    <option value="in">
                        <svg class="icon icon-inbox icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-inbox"></use></svg> In
                    </option>
                    <option value="out">
                        <svg class="icon icon-send icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-send"></use></svg> Out
                    </option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Source</label>
                <select id="matSource" class="form-control">
                    <option value="">— Select —</option>
                    <?php foreach ($sources as $s): ?>
                        <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['value']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- Dynamic line items -->
        <div class="mb-12">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px">
                <span class="form-label" style="margin:0;font-weight:600">Materials</span>
                <button type="button" class="btn btn-xs btn-act-edit" id="addRowBtn">
                    <svg class="icon icon-plus icon-13 icon-sw-25 icon-mr3" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-plus"></use></svg>Add Row
                </button>
            </div>
            <div id="matItemsContainer">
                <!-- rows injected by JS -->
            </div>
        </div>

        <!-- Live total -->
        <div class="totals-bar mb-18">
            <div class="total-item">
                <span class="total-label">Total Qty</span>
                <span class="total-value" id="matTotalQty">0</span>
            </div>
        </div>

        <div style="display:flex;gap:10px">
            <button type="submit" class="btn btn-primary" id="matSaveBtn">Save Entry</button>
            <button type="button" class="btn btn-ghost"   id="matClearBtn">Clear</button>
        </div>
    </form>
</div>
</div><!-- /tab-entry -->

<!-- ════════════════════════════════════════════════════════════
     TAB 2 — Records
═════════════════════════════════════════════════════════════ -->
<div class="tab-panel" id="tab-records" data-tab-panel="records">
<div class="card">
    <div class="card-header">
        <span class="card-title">Material Records</span>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <div class="search-bar">
                <svg class="icon icon-search" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-search"></use></svg>
                <input type="text" id="matSearch" placeholder="Search…">
            </div>
            <select id="matFilterTxn" class="form-control" style="width:140px">
                <option value="">All Transactions</option>
                <option value="in">In only</option>
                <option value="out">Out only</option>
            </select>
        </div>
    </div>

    <div class="table-wrap overflow-x-auto">
        <table class="data-table" id="matTable" style="min-width:700px">
            <thead><tr>
                <th>Date</th>
                <th>Shift</th>
                <th>Txn</th>
                <th>Source</th>
                <th class="text-right">Total Qty</th>
                <th>Action</th>
            </tr></thead>
            <tbody id="matTbody">
                <tr><td colspan="6">
                    <div class="empty-state"><p>Loading…</p></div>
                </td></tr>
            </tbody>
        </table>
    </div>
    <div class="pagination" id="matPagination"></div>
</div>
</div><!-- /tab-records -->

<!-- ════════════════════════════════════════════════════════════
     TAB 3 — Inventory Balance
═════════════════════════════════════════════════════════════ -->
<div class="tab-panel" id="tab-balance" data-tab-panel="balance">
<div class="card">
    <div class="card-header">
        <span class="card-title">Material Balance</span>
        <button class="btn btn-icon-xs btn-act-refresh" id="refreshBalance" title="Refresh">
            <svg class="icon icon-refresh-ccw icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-refresh-ccw"></use></svg>
        </button>
    </div>

    <!-- Filters -->
    <div class="grid-3" style="margin-bottom:14px;padding:0 4px">
        <div class="form-group">
            <label class="form-label">From</label>
            <input type="date" id="balFrom" class="form-control">
        </div>
        <div class="form-group">
            <label class="form-label">To</label>
            <input type="date" id="balTo" class="form-control">
        </div>
        <div class="form-group">
            <label class="form-label">Material</label>
            <select id="balMaterial" class="form-control">
                <option value="">All Materials</option>
                <?php foreach ($materials as $m): ?>
                    <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['value']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div id="balanceContent">
        <div class="empty-state"><p>Click Refresh to load.</p></div>
    </div>
</div>
</div><!-- /tab-balance -->
</div><!-- /tabs-wrapper -->

<!-- ── View Record Modal ──────────────────────────────────── -->
<div id="matViewModal" class="modal-backdrop" style="display:none">
  <div class="modal modal-lg">
    <div class="modal-header">
      <span class="modal-title" id="matViewTitle">Record Details</span>
      <button class="modal-close" id="matViewClose" title="Close"><svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg></button>
    </div>
    <div class="modal-body" id="matViewBody">Loading…</div>
  </div>
</div>

<?php
require_once '../../includes/footer.php';
include_layout_footer_assets();
?>

<script>
const matMaterials = <?= json_encode(array_map(fn($m) => ['id'=>$m['id'],'value'=>$m['value']], $materials)) ?>;
const matUoms      = <?= json_encode(array_map(fn($u) => ['id'=>$u['id'],'value'=>$u['value']], $uoms)) ?>;
let mPage = 1, mSearch = '', mTxn = '';

/* ── Build row options HTML ─────────────────────────────── */
function buildMatOptions(arr, selected) {
    return arr.map(o =>
        `<option value="${o.id}"${o.id==selected?' selected':''}>${esc(o.value)}</option>`
    ).join('');
}

/* ── Add / Remove item rows ─────────────────────────────── */
let rowIdx = 0;
function addItemRow(materialId, qty, uomId) {
    const idx = rowIdx++;
    const div = document.createElement('div');
    div.className = 'mat-item-row';
    div.dataset.idx = idx;
    div.style.cssText = 'display:grid;grid-template-columns:1fr 110px 140px 36px;gap:8px;margin-bottom:8px;align-items:end';
    div.innerHTML = `
        <div class="form-group m-0">
            ${idx===0?'<label class="form-label">Material *</label>':''}
            <select class="form-control mat-material-sel" data-idx="${idx}">
                <option value="">— Select Material —</option>
                ${buildMatOptions(matMaterials, materialId)}
            </select>
        </div>
        <div class="form-group m-0">
            ${idx===0?'<label class="form-label">Qty *</label>':''}
            <input type="number" class="form-control mat-qty-inp" data-idx="${idx}"
                   min="0" step="0.001" placeholder="0" value="${qty||''}">
        </div>
        <div class="form-group m-0">
            ${idx===0?'<label class="form-label">UOM</label>':''}
            <select class="form-control mat-uom-sel" data-idx="${idx}">
                <option value="">— UOM —</option>
                ${buildMatOptions(matUoms, uomId)}
            </select>
        </div>
        <div style="${idx===0?'padding-top:22px':''}">
            <button type="button" class="btn btn-icon-xs btn-danger mat-remove-btn" data-idx="${idx}"
                    title="Remove" style="width:36px;height:36px;padding:0">
                <svg class="icon icon-x icon-14 icon-sw-25" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg>
            </button>
        </div>`;
    document.getElementById('matItemsContainer').appendChild(div);
    div.querySelector('.mat-qty-inp').addEventListener('input', recalcTotal);
}

function recalcTotal() {
    let total = 0;
    document.querySelectorAll('.mat-qty-inp').forEach(inp => {
        total += parseFloat(inp.value || 0) || 0;
    });
    document.getElementById('matTotalQty').textContent = formatNum(total);
}

document.getElementById('addRowBtn').addEventListener('click', () => addItemRow('','',''));

document.getElementById('matItemsContainer').addEventListener('click', e => {
    if (e.target.classList.contains('mat-remove-btn') || e.target.closest('.mat-remove-btn')) {
        const rows = document.querySelectorAll('.mat-item-row');
        if (rows.length <= 1) return; // enforce minimum 1 row
        e.target.closest('.mat-item-row').remove();
        recalcTotal();
    }
});

/* ── Tab switching ──────────────────────────────────────── */
document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
        btn.classList.add('active');
        const target = btn.dataset.tab;
        document.getElementById('tab-' + target).classList.add('active');
        if (target === 'records') loadMatTable();
        if (target === 'balance') loadBalance();
    });
});

/* ── Save / Update ──────────────────────────────────────── */
document.getElementById('matForm').addEventListener('submit', async e => {
    e.preventDefault();
    const id     = document.getElementById('matEditId').value;
    const isEdit = !!id;

    // Collect items
    const items = [];
    document.querySelectorAll('.mat-item-row').forEach(row => {
        const mat = row.querySelector('.mat-material-sel').value;
        const qty = row.querySelector('.mat-qty-inp').value;
        const uom = row.querySelector('.mat-uom-sel').value;
        if (mat && parseFloat(qty) > 0) {
            items.push({ material_id: mat, qty, uom_id: uom });
        }
    });

    if (!items.length) { showToast('Add at least one item with qty > 0', 'error'); return; }

    const payload = new FormData();
    payload.append('action', isEdit ? 'update' : 'save');
    payload.append('date',        document.getElementById('matDate').value);
    payload.append('shift',       document.getElementById('matShift').value);
    payload.append('transaction', document.getElementById('matTxn').value);
    payload.append('source_id',   document.getElementById('matSource').value);
    if (isEdit) payload.append('id', id);
    items.forEach((item, i) => {
        payload.append(`items[${i}][material_id]`, item.material_id);
        payload.append(`items[${i}][qty]`,         item.qty);
        payload.append(`items[${i}][uom_id]`,      item.uom_id);
    });
    const btn = document.getElementById('matSaveBtn');
    btn.disabled = true; btn.textContent = 'Saving…';

    try {
        const resp = await csrfFetch(`${BASE}/modules/material/ajax_material.php`, payload);
        const r = await resp.json();
        btn.disabled = false;
        btn.textContent = isEdit ? 'Update Entry' : 'Save Entry';
        if (r.success) {
            showToast(isEdit ? 'Updated!' : 'Saved!', 'success');
            clearMatForm();
            if (isEdit) loadMatTable(mPage);
        } else {
            showToast(r.error || 'Error', 'error');
        }
    } catch(err) {
        btn.disabled = false;
        btn.textContent = isEdit ? 'Update Entry' : 'Save Entry';
        showToast('Network error', 'error');
    }
});

function clearMatForm() {
    document.getElementById('matEditId').value    = '';
    document.getElementById('matDate').value      = new Date().toISOString().slice(0,10);
    document.getElementById('matShift').selectedIndex  = 0;
    document.getElementById('matTxn').selectedIndex    = 0;
    document.getElementById('matSource').selectedIndex = 0;
    document.getElementById('matItemsContainer').innerHTML = '';
    rowIdx = 0;
    addItemRow('','','');
    recalcTotal();
    document.getElementById('matFormTitle').textContent = 'New Material Entry';
    document.getElementById('matSaveBtn').textContent   = 'Save Entry';
}
document.getElementById('matClearBtn').addEventListener('click', clearMatForm);

/* ── Load records table ─────────────────────────────────── */
async function loadMatTable(page = 1) {
    mPage   = page;
    mSearch = document.getElementById('matSearch').value;
    mTxn    = document.getElementById('matFilterTxn').value;
    showTableLoading('matTbody', 6);

    const r = await apiGet(
        `${BASE}/modules/material/ajax_material.php?action=list&page=${page}&search=${encodeURIComponent(mSearch)}&txn=${mTxn}`);
    const tbody = document.getElementById('matTbody');

    if (!r.success || !r.rows.length) {
        tbody.innerHTML = `<tr><td colspan="6"><div class="empty-state"><p>No records found.</p></div></td></tr>`;
        document.getElementById('matPagination').innerHTML = '';
        return;
    }

    tbody.innerHTML = r.rows.map(row => {
        const txnBadge = row.transaction === 'in'
            ? '<span class="badge badge-green"><svg class="icon icon-inbox icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-inbox"></use></svg> In</span>'
            : '<span class="badge badge-red"><svg class="icon icon-send icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-send"></use></svg> Out</span>';
        const shiftBadge = row.shift === 'day'
            ? '<span class="badge badge-orange">☀️ Day</span>'
            : '<span class="badge badge-blue">🌙 Night</span>';
        return `<tr>
            <td>${esc(row.date)}</td>
            <td>${shiftBadge}</td>
            <td>${txnBadge}</td>
            <td>${esc(row.source_name || '—')}</td>
            <td style="text-align:right;font-weight:600;font-family:var(--font-mono)">${formatNum(parseFloat(row.total_qty||0))}</td>
            <td class="table-actions">
                <button class="btn btn-icon-xs btn-act-view  btn-mat-view"   data-id="${row.id}" title="View"><svg class="icon icon-eye icon-14" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-eye"></use></svg></button>
                <button class="btn btn-icon-xs btn-act-edit  btn-mat-edit"   data-id="${row.id}" title="Edit"><svg class="icon icon-edit icon-14" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg></button>
                <button class="btn btn-icon-xs btn-danger    btn-mat-delete" data-id="${row.id}" title="Delete"><svg class="icon icon-trash icon-14" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button>
            </td>
        </tr>`;
    }).join('');

    buildPagination('matPagination', r.total, r.per_page, r.page, p => loadMatTable(p));
}

/* Table row actions */
document.getElementById('matTbody').addEventListener('click', async e => {
    const btn = e.target.closest('[data-id]');
    if (!btn) return;
    const id = btn.dataset.id;

    if (btn.classList.contains('btn-mat-delete')) {
        confirmAction('Delete Record', `Delete material record #${id}?`, async () => {
            const r = await apiPost(`${BASE}/modules/material/ajax_material.php`, { action:'delete', id });
            if (r.success) { showToast('Deleted.', 'success'); loadMatTable(mPage); }
            else showToast(r.error || 'Error', 'error');
        });
    }

    if (btn.classList.contains('btn-mat-view')) {
        const r = await apiGet(`${BASE}/modules/material/ajax_material.php?action=view&id=${id}`);
        if (!r.success) { showToast('Error loading record', 'error'); return; }
        const rec = r.record;
        const txnBadge = rec.transaction === 'in'
            ? '<span class="badge badge-green">↓ In</span>'
            : '<span class="badge badge-red">↑ Out</span>';
        const shiftBadge = rec.shift === 'day' ? '☀️ Day' : '🌙 Night';
        const itemRows = r.items.map(it => `
            <tr>
                <td>${esc(it.material_name)}</td>
                <td class="text-right-mono">${formatNum(parseFloat(it.qty))}</td>
                <td>${esc(it.uom_name || '—')}</td>
            </tr>`).join('');
        document.getElementById('matViewTitle').textContent = `Record #${rec.id}`;
        document.getElementById('matViewBody').innerHTML = `
            <div class="grid-4-resin" style="margin-bottom:14px;gap:10px">
                <div><span class="form-label">Date</span><div style="font-weight:600">${esc(rec.date)}</div></div>
                <div><span class="form-label">Shift</span><div>${shiftBadge}</div></div>
                <div><span class="form-label">Transaction</span><div>${txnBadge}</div></div>
                <div><span class="form-label">Source</span><div>${esc(rec.source_name||'—')}</div></div>
            </div>
            <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Material</th><th class="text-right">Qty</th><th>UOM</th></tr></thead>
                <tbody>${itemRows}</tbody>
                <tfoot>
                    <tr style="font-weight:700;background:var(--surface-2)">
                        <td>Total</td>
                        <td class="text-right-mono">${formatNum(parseFloat(rec.total_qty))}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
            </div>`;
        document.getElementById('matViewModal').style.display = 'flex';
    }

    if (btn.classList.contains('btn-mat-edit')) {
        const r = await apiGet(`${BASE}/modules/material/ajax_material.php?action=view&id=${id}`);
        if (!r.success) { showToast('Error loading record', 'error'); return; }
        const rec = r.record;
        document.getElementById('matEditId').value    = rec.id;
        document.getElementById('matDate').value      = rec.date;
        document.getElementById('matShift').value     = rec.shift;
        document.getElementById('matTxn').value       = rec.transaction;
        document.getElementById('matSource').value    = rec.source_id || '';
        // Rebuild rows
        document.getElementById('matItemsContainer').innerHTML = '';
        rowIdx = 0;
        r.items.forEach(it => addItemRow(it.material_id, it.qty, it.uom_id));
        if (!r.items.length) addItemRow('','','');
        recalcTotal();
        document.getElementById('matFormTitle').textContent = `Edit Record #${rec.id}`;
        document.getElementById('matSaveBtn').textContent   = 'Update Entry';
        document.querySelector('[data-tab="entry"]').click();
        document.getElementById('tab-entry').scrollIntoView({ behavior:'smooth' });
    }
});

document.getElementById('matViewClose').addEventListener('click', () => {
    document.getElementById('matViewModal').style.display = 'none';
});
document.getElementById('matViewModal').addEventListener('click', e => {
    if (e.target.id === 'matViewModal') document.getElementById('matViewModal').style.display = 'none';
});

document.getElementById('matSearch').addEventListener('input',    debounce(() => loadMatTable(1)));
document.getElementById('matFilterTxn').addEventListener('change', () => loadMatTable(1));

/* ── Balance (Inventory) ────────────────────────────────── */
async function loadBalance() {
    const from = document.getElementById('balFrom').value;
    const to   = document.getElementById('balTo').value;
    const mat  = document.getElementById('balMaterial').value;
    let url    = `${BASE}/modules/material/ajax_material.php?action=balance`;
    if (from) url += `&date_from=${from}`;
    if (to)   url += `&date_to=${to}`;
    if (mat)  url += `&material_id=${mat}`;

    const el = document.getElementById('balanceContent');
    el.innerHTML = '<div class="empty-state"><p>Loading…</p></div>';

    const r = await apiGet(url);
    if (!r.success) { el.innerHTML = '<div class="empty-state"><p>Error loading balance.</p></div>'; return; }
    if (!r.rows.length) { el.innerHTML = '<div class="empty-state"><p>No data found.</p></div>'; return; }

    const rows = r.rows.map((row, i) => {
        const bal = parseFloat(row.balance);
        const balColor = bal < 0 ? 'var(--danger)' : bal === 0 ? 'var(--text-3)' : 'var(--success)';
        return `<tr>
            <td style="font-family:var(--font-mono);color:var(--text-3)">${i+1}</td>
            <td><strong>${esc(row.material_name)}</strong></td>
            <td style="text-align:right;font-family:var(--font-mono);color:var(--success)">${formatNum(parseFloat(row.qty_in))}</td>
            <td style="text-align:right;font-family:var(--font-mono);color:var(--danger)">${formatNum(parseFloat(row.qty_out))}</td>
            <td style="text-align:right;font-family:var(--font-mono);font-weight:700;color:${balColor}">${formatNum(bal)}</td>
            <td>${esc(row.uom_name || '—')}</td>
        </tr>`;
    }).join('');

    el.innerHTML = `<div class="table-wrap">
        <table class="data-table">
            <thead><tr>
                <th>No</th>
                <th>Material Name</th>
                <th class="text-right">Qty In</th>
                <th class="text-right">Qty Out</th>
                <th class="text-right">Balance</th>
                <th>UOM</th>
            </tr></thead>
            <tbody>${rows}</tbody>
        </table>
    </div>`;
}

document.getElementById('refreshBalance').addEventListener('click', loadBalance);
['balFrom','balTo','balMaterial'].forEach(id => {
    document.getElementById(id).addEventListener('change', loadBalance);
});

/* ── Init ───────────────────────────────────────────────── */
clearMatForm(); // seed first row
loadMatTable();
</script>
<?php include_layout_footer_close(); ?>
