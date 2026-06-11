<?php
require_once '../../includes/config.php';
require_once '../../includes/header.php';
// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('resin')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Resin');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Inventory';
$GLOBALS['breadcrumb_page']  = 'Resin';
include_layout_header('Resin', 'resin');

$sources = get_dropdown('sources');

/* ── Fetch Dynamic Resin Columns from DB ─────────────────── */
$stmt = db()->query("SELECT name, label FROM resin_types ORDER BY id ASC");
$resinTypesFromDb = $stmt->fetchAll();

$resinCols = [];
foreach ($resinTypesFromDb as $rt) {
    $resinCols[$rt['name']] = $rt['label'];
}

// Fallback if no dynamic types exist yet
if (empty($resinCols)) {
    $resinCols = [
        'pp'    => 'PP',
        'lldpe' => 'LLDPE',
        'hdpe'  => 'HDPE',
        'fg_pp' => 'FG PP',
        'tpt'   => 'TPT',
        'cc'    => 'CC',
    ];
}

$BAG_KG = 25; /* 1 bag = 25 kg */
?>

<div class="page-toolbar">
  <div class="toolbar-left">
    <nav class="breadcrumb">
      <a href="<?= BASE ?>/dashboard.php">Dashboard</a>
      <span class="separator">/</span>
      <a href="#">Inventory</a>
      <span class="separator">/</span>
      <span class="current">Resin</span>
    </nav>
    <h1 class="page-title">Resin</h1>
    <p class="page-subtitle">Track raw material receipts and consumption</p>
  </div>
  <div class="toolbar-right">
    <button class="btn btn-secondary" onclick="toggleTypeManager()">
      <svg class="icon icon-settings icon-16" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-settings"></use></svg>
      Manage Resin Types
    </button>
  </div>
</div>

<div class="card mb-18" id="typeManagerPanel" style="display:none; background: var(--surface-2);">
    <div class="card-header"><span class="card-title">Manage Resin Item Types</span></div>
    <div style="padding:15px; display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
        <input type="text" id="newTypeName" class="form-control" style="width:200px" placeholder="e.g. PVC or HDPE_LITE">
        <button type="button" class="btn btn-primary" onclick="addNewResinType()">
          <svg class="icon icon-plus icon-14" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-plus"></use></svg>
          Add Item Type
        </button>
        <span style="color:var(--text-3)">|</span>
        <select id="removeTypeSelect" class="form-control" style="width:200px">
            <option value="">-- Select Type to Remove --</option>
            <?php foreach ($resinCols as $col => $label): ?>
                <option value="<?= $col ?>"><?= $label ?></option>
            <?php endforeach; ?>
        </select>
        <button type="button" class="btn btn-danger" onclick="removeResinType()">
          <svg class="icon icon-trash icon-14" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg>
          Remove Item Type
        </button>
    </div>
</div>

<div class="tabs-wrapper" data-tab-group="resin"><div class="tabs">
    <button class="tab-btn active" data-tab="entry">Data Entry</button>
    <button class="tab-btn"        data-tab="records">Records</button>
    <button class="tab-btn"        data-tab="summary">Summary</button>
</div>

<!-- ════════════════════════════════════════════════════════════
     TAB 1 — Data Entry
═════════════════════════════════════════════════════════════ -->
<div class="tab-panel active" id="tab-entry" data-tab-panel="entry">
<div class="card">
    <div class="card-header">
        <span class="card-title" id="resinFormTitle">New Resin Entry</span>
    </div>
    <form id="resinForm">
        <input type="hidden" id="resinEditId">

        <div class="grid-4-resin mb-18">
            <div class="form-group">
                <label class="form-label">Date *</label>
                <input type="date" id="resinDate" class="form-control" required value="<?= date('Y-m-d') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Shift *</label>
                <select id="resinShift" class="form-control">
                    <option value="day">☀️ Day</option>
                    <option value="night">🌙 Night</option>
                    <option value="day_night">🌓 Day & Night</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Transaction *</label>
                <select id="resinTxn" class="form-control">
                    <option value="in"><svg class="icon icon-inbox icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-inbox"></use></svg> In</option>
                    <option value="out"><svg class="icon icon-send icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-send"></use></svg> Out</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Source</label>
                <select id="resinSource" class="form-control">
                    <option value="">— Select —</option>
                    <?php foreach ($sources as $s): ?>
                        <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['value']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- Resin qty inputs -->
        <div class="grid-3 mb-18" id="resinInputs">
            <?php foreach ($resinCols as $col => $label): ?>
            <div class="form-group resin-input-group" data-type-col="<?= $col ?>">
                <label class="form-label"><?= $label ?> <span style="color:var(--text-3);font-size:10px">(Bags)</span></label>
                <input type="number" id="resin_<?= $col ?>" class="form-control resin-qty-input"
                       data-col="<?= $col ?>" min="0" step="0.001" placeholder="0">
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Live total row -->
        <div class="totals-bar mb-18">
            <div class="total-item">
                <span class="total-label">Total Bags</span>
                <span class="total-value" id="resinTotalBags">0</span>
            </div>
            <div class="total-item" style="margin-left:20px">
                <span class="total-label">Total KGs</span>
                <span class="total-value" id="resinTotalKgs">0</span>
            </div>
            <span style="font-size:11px;color:var(--text-3);margin-left:auto">1 Bag = <?= $BAG_KG ?> KG</span>
        </div>

        <div style="display:flex;gap:10px">
            <button type="submit" class="btn btn-primary" id="resinSaveBtn">Save Entry</button>
            <button type="button" class="btn btn-ghost"   id="resinClearBtn">Clear</button>
        </div>
    </form>
</div>
</div><!-- /tab-entry -->

<!-- ════════════════════════════════════════════════════════════
     TAB 2 — Records Table
═════════════════════════════════════════════════════════════ -->
<div class="tab-panel" id="tab-records" data-tab-panel="records">
<div class="card">
    <div class="card-header">
        <span class="card-title">Resin Records</span>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <div class="search-bar">
                <svg class="icon icon-search" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-search"></use></svg>
                <input type="text" id="resinSearch" placeholder="Search…">
            </div>
            <select id="resinFilterTxn" class="form-control" style="width:140px">
                <option value="">All Transactions</option>
                <option value="in">In only</option>
                <option value="out">Out only</option>
            </select>
        </div>
    </div>

    <div class="table-wrap overflow-x-auto">
        <table class="data-table" id="resinTable" style="min-width:900px">
            <thead><tr>
                <th>Date</th>
                <th>Shift</th>
                <th>Txn</th>
                <th>Source</th>
                <?php foreach ($resinCols as $col => $label): ?>
                    <th class="dynamic-th" data-label-col="<?= $label ?>" style="text-align:right;white-space:nowrap;min-width:60px"><?= $label ?></th>
                <?php endforeach; ?>
                <th class="text-right">Bags</th>
                <th class="text-right">KGs</th>
                <th>Action</th>
            </tr></thead>
            <tbody id="resinTbody">
                <tr><td colspan="<?= 8 + count($resinCols) ?>"><div class="empty-state"><p>Loading…</p></div></td></tr>
            </tbody>
        </table>
    </div>
    <div class="pagination" id="resinPagination"></div>
</div>
</div><!-- /tab-records -->

<!-- ════════════════════════════════════════════════════════════
     TAB 3 — Summary
═════════════════════════════════════════════════════════════ -->
<div class="tab-panel" id="tab-summary" data-tab-panel="summary">
<div class="card">
    <div class="card-header">
        <span class="card-title">Resin Balance Summary</span>
        <button class="btn btn-icon-xs btn-act-refresh" id="refreshSummary" title="Refresh"><svg class="icon icon-refresh-ccw icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-refresh-ccw"></use></svg></button>
    </div>
    <div id="summaryContent">
        <div class="empty-state"><p>Click Refresh to load.</p></div>
    </div>
</div>
</div><!-- /tab-summary --></div><!-- /tabs-wrapper -->

<?php
require_once '../../includes/footer.php';
include_layout_footer_assets();
?>

<script>
// BASE is defined globally in app.js
const BAG_KG    = <?= $BAG_KG ?>;
let resinCols = <?= json_encode(array_keys($resinCols)) ?>;
let resinLabels = <?= json_encode($resinCols) ?>;
let rPage = 1, rSearch = '', rTxn = '';

function toggleTypeManager() {
    const p = document.getElementById('typeManagerPanel');
    p.style.display = p.style.display === 'none' ? 'block' : 'none';
}

/* ── Dynamic Control Event Handlers ────────────────────── */
async function addNewResinType() {
    const rawVal = document.getElementById('newTypeName').value.trim();
    if(!rawVal) return showToast('Type field cannot be empty', 'error');
    
    const response = await apiPost(`${BASE}/modules/resin/ajax_resin.php`, {
        action: 'add_type',
        name: rawVal
    });
    
    if(response.success) {
        showToast('Resin type added successfully! Reloading...', 'success');
        location.reload();
    } else {
        showToast(response.error || 'Failed to add type', 'error');
    }
}

async function removeResinType() {
    const typeName = document.getElementById('removeTypeSelect').value;
    if(!typeName) return showToast('Please select an item type to remove', 'error');
    
    confirmAction('Remove Type', `Are you sure you want to remove type "${resinLabels[typeName]}"?`, async () => {
        const response = await apiPost(`${BASE}/modules/resin/ajax_resin.php`, {
            action: 'remove_type',
            name: typeName
        });
        
        if(response.success) {
            showToast('Resin type removed successfully! Reloading...', 'success');
            location.reload();
        } else {
            showToast(response.error || 'Failed to remove type', 'error');
        }
    });
}

/* ── Live bag/kg totals ──────────────────────────────────── */
function recalcResinTotals() {
    let bags = 0;
    document.querySelectorAll('.resin-qty-input').forEach(inp => {
        bags += parseFloat(inp.value || 0) || 0;
    });
    document.getElementById('resinTotalBags').textContent = formatNum(bags);
    document.getElementById('resinTotalKgs').textContent  = formatNum(bags * BAG_KG);
}
document.querySelectorAll('.resin-qty-input').forEach(i => i.addEventListener('input', recalcResinTotals));

/* ── Tab switching ──────────────────────────────────────── */
document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
        btn.classList.add('active');
        const target = btn.dataset.tab;
        document.getElementById('tab-' + target).classList.add('active');
        if (target === 'records') loadResinTable();
        if (target === 'summary') loadSummary();
    });
});

/* ── Save / Update ──────────────────────────────────────── */
document.getElementById('resinForm').addEventListener('submit', async e => {
    e.preventDefault();
    const id      = document.getElementById('resinEditId').value;
    const isEdit  = !!id;
    const payload = {
        action:      isEdit ? 'update' : 'save',
        date:        document.getElementById('resinDate').value,
        shift:       document.getElementById('resinShift').value,
        transaction: document.getElementById('resinTxn').value,
        source_id:   document.getElementById('resinSource').value,
    };
    if (isEdit) payload.id = id;
    resinCols.forEach(col => {
        payload[col] = document.getElementById('resin_' + col)?.value || 0;
    });

    const btn = document.getElementById('resinSaveBtn');
    btn.disabled = true; btn.textContent = 'Saving…';
    const r = await apiPost(`${BASE}/modules/resin/ajax_resin.php`, payload);
    btn.disabled = false;
    btn.textContent = isEdit ? 'Update Entry' : 'Save Entry';

    if (r.success) {
        showToast(isEdit ? 'Updated!' : 'Saved!', 'success');
        clearResinForm();
        if (isEdit) loadResinTable(rPage);
    } else {
        showToast(r.error || 'Error', 'error');
    }
});

function clearResinForm() {
    document.getElementById('resinEditId').value = '';
    document.getElementById('resinDate').value   = new Date().toISOString().slice(0,10);
    document.getElementById('resinShift').selectedIndex  = 0;
    document.getElementById('resinTxn').selectedIndex    = 0;
    document.getElementById('resinSource').selectedIndex = 0;
    resinCols.forEach(col => { document.getElementById('resin_' + col).value = ''; });
    recalcResinTotals();
    document.getElementById('resinFormTitle').textContent = 'New Resin Entry';
    document.getElementById('resinSaveBtn').textContent   = 'Save Entry';
}
document.getElementById('resinClearBtn').addEventListener('click', clearResinForm);

/* ── Load records table ─────────────────────────────────── */
async function loadResinTable(page = 1) {
    rPage = page;
    rSearch = document.getElementById('resinSearch').value;
    rTxn    = document.getElementById('resinFilterTxn').value;
    showTableLoading('resinTbody', 8 + resinCols.length);

    const r = await apiGet(
        `${BASE}/modules/resin/ajax_resin.php?action=list&page=${page}&search=${encodeURIComponent(rSearch)}&txn=${rTxn}`);
    const tbody = document.getElementById('resinTbody');
    const colCount = 8 + resinCols.length;

    if (!r.success || !r.rows.length) {
        tbody.innerHTML = `<tr><td colspan="${colCount}">
            <div class="empty-state"><p>No records found.</p></div></td></tr>`;
        document.getElementById('resinPagination').innerHTML = '';
        return;
    }

    tbody.innerHTML = r.rows.map(row => {
        const colCells = resinCols.map(col =>
            `<td class="text-right-mono">${row[col] > 0 ? formatNum(parseFloat(row[col])) : '—'}</td>`
        ).join('');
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
            ${colCells}
            <td style="text-align:right;font-weight:600;font-family:var(--font-mono)">${formatNum(parseFloat(row.bags || 0))}</td>
            <td style="text-align:right;font-weight:600;font-family:var(--font-mono)">${formatNum(parseFloat(row.kgs  || 0))}</td>
            <td class="table-actions">
                <button class="btn btn-icon-xs btn-act-edit btn-resin-edit"   data-id="${row.id}" title="Edit"><svg class="icon icon-edit" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg></button>
                <button class="btn btn-icon-xs btn-danger btn-resin-delete" data-id="${row.id}" title="Delete"><svg class="icon icon-trash" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button>
            </td>
        </tr>`;
    }).join('');

    buildPagination('resinPagination', r.total, r.per_page, r.page, p => loadResinTable(p));
}

/* Table actions */
document.getElementById('resinTbody').addEventListener('click', async e => {
    if (e.target.classList.contains('btn-resin-delete')) {
        const id = e.target.dataset.id;
        confirmAction('Delete Record', `Delete resin record #${id}?`, async () => {
            const r = await apiPost(`${BASE}/modules/resin/ajax_resin.php`, { action:'delete', id });
            if (r.success) { showToast('Deleted.', 'success'); loadResinTable(rPage); }
            else showToast(r.error || 'Error', 'error');
        });
    }
    if (e.target.classList.contains('btn-resin-edit')) {
        const id = e.target.dataset.id;
        const r  = await apiGet(`${BASE}/modules/resin/ajax_resin.php?action=view&id=${id}`);
        if (!r.success) { showToast('Error', 'error'); return; }
        const rec = r.row;
        document.getElementById('resinEditId').value = rec.id;
        document.getElementById('resinDate').value   = rec.date;
        document.getElementById('resinShift').value  = rec.shift;
        document.getElementById('resinTxn').value    = rec.transaction;
        document.getElementById('resinSource').value = rec.source_id || '';
        resinCols.forEach(col => {
            const el = document.getElementById('resin_' + col);
            if (el) el.value = rec[col] > 0 ? rec[col] : '';
        });
        recalcResinTotals();
        document.getElementById('resinFormTitle').textContent = `Edit Resin #${rec.id}`;
        document.getElementById('resinSaveBtn').textContent   = 'Update Entry';
        /* Switch to entry tab */
        document.querySelector('[data-tab="entry"]').click();
        document.getElementById('tab-entry').scrollIntoView({ behavior:'smooth' });
    }
});

document.getElementById('resinSearch').addEventListener('input',    debounce(() => loadResinTable(1)));
document.getElementById('resinFilterTxn').addEventListener('change', () => loadResinTable(1));

/* ── Summary ────────────────────────────────────────────── */
async function loadSummary() {
    const r = await apiGet(`${BASE}/modules/resin/ajax_resin.php?action=summary`);
    const el = document.getElementById('summaryContent');
    if (!r.success) { el.innerHTML = '<div class="empty-state"><p>Error loading summary.</p></div>'; return; }
    const d = r.data;
    const rows = resinCols.map(col => {
        const inV  = parseFloat(d.in?.[col]  || 0);
        const outV = parseFloat(d.out?.[col] || 0);
        const net  = inV - outV;
        return `<tr>
            <td><strong>${resinLabels[col]}</strong></td>
            <td style="text-align:right;font-family:var(--font-mono);color:var(--success)">${inV || '—'}</td>
            <td style="text-align:right;font-family:var(--font-mono);color:var(--danger)">${outV || '—'}</td>
            <td style="text-align:right;font-family:var(--font-mono);font-weight:700;color:${net<0?'var(--danger)':net===0?'var(--text-3)':'var(--text)'}">${net}</td>
            <td class="text-right-mono">${(net * BAG_KG)}</td>
        </tr>`;
    }).join('');

    el.innerHTML = `
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr>
                    <th>Resin</th>
                    <th class="text-right">Total In (Bags)</th>
                    <th class="text-right">Total Out (Bags)</th>
                    <th class="text-right">Balance (Bags)</th>
                    <th class="text-right">Balance (KGs)</th>
                </tr></thead>
                <tbody>${rows}</tbody>
                <tfoot>
                    <tr style="background:var(--surface-2);font-weight:700">
                        <td>TOTAL</td>
                        <td style="text-align:right;font-family:var(--font-mono);color:var(--success)">${d.total_in_bags || 0}</td>
                        <td style="text-align:right;font-family:var(--font-mono);color:var(--danger)">${d.total_out_bags || 0}</td>
                        <td class="text-right-mono">${d.net_bags || 0}</td>
                        <td class="text-right-mono">${d.net_kgs  || 0}</td>
                    </tr>
                </tfoot>
            </table>
        </div>`;
}

document.getElementById('refreshSummary').addEventListener('click', loadSummary);

// Initial load — only load the visible tab (entry is active; records load lazily)
loadResinTable();
</script>
<?php include_layout_footer_close(); ?>
