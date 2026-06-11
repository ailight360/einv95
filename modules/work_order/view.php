<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';

// ── Module guard — must run before any DB queries (B5 fix) ───
if (!is_module_enabled('work_order')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Work Orders');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: index.php'); exit; }

$wo = db()->prepare('
    SELECT wo.*, c.name AS company, c.address AS co_address, c.mobile AS co_mobile
    FROM work_orders wo
    JOIN companies c ON wo.company_id = c.id
    WHERE wo.id = ?');
$wo->execute([$id]);
$wo = $wo->fetch();
if (!$wo) { header('Location: index.php'); exit; }

$items = db()->prepare('SELECT * FROM work_order_items WHERE wo_id=? ORDER BY sort_order,id');
$items->execute([$id]);
$items = $items->fetchAll();

$deliveries = db()->prepare('
    SELECT woso.stock_out_id, so.invoice, so.date, so.note AS so_note, c.name AS company,
           (SELECT COUNT(*) FROM stock_out_items WHERE stock_out_id=so.id) AS item_count
    FROM work_order_stock_out woso
    JOIN stock_out so ON so.id = woso.stock_out_id
    JOIN companies c  ON c.id  = so.company_id
    WHERE woso.wo_id = ?
    ORDER BY woso.linked_at DESC');
$deliveries->execute([$id]);
$deliveries = $deliveries->fetchAll();

$total_ordered   = array_sum(array_column($items, 'qty_ordered'));
$total_delivered = array_sum(array_column($items, 'qty_delivered'));
$overall_pct     = $total_ordered > 0 ? min(100, round($total_delivered / $total_ordered * 100)) : 0;

$STATUS_LABELS   = ['pending'=>'Pending','in_progress'=>'In Progress','ready'=>'Ready','delivered'=>'Delivered','cancelled'=>'Cancelled'];
$STATUS_COLORS   = ['pending'=>'#6b7280','in_progress'=>'#2563eb','ready'=>'#d97706','delivered'=>'#16a34a','cancelled'=>'#dc2626'];
$PRIORITY_LABELS = ['low'=>'Low','normal'=>'Normal','high'=>'High','urgent'=>'Urgent'];
$PRIORITY_COLORS = ['low'=>'#6b7280','normal'=>'#2563eb','high'=>'#d97706','urgent'=>'#dc2626'];

// ── Module guard ──────────────────────────────────────────────
if (!is_module_enabled('work_order')) {
    include_layout_header('Module Disabled', '');
    echo module_disabled_html('Work Orders');
    require_once '../../includes/footer.php';
    include_layout_footer_close();
    exit;
}
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'Stock Transactions';
$GLOBALS['breadcrumb_page']  = 'Work Order';
include_layout_header("WO — {$wo['wo_no']}", 'work_order');
?>

<!-- Back + actions bar -->
<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px">
  <a href="index.php" class="btn btn-ghost inline-icon"><svg class="icon icon-arrow-left icon-14" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-arrow-left"></use></svg> Work Orders</a>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <button class="btn btn-act-edit inline-icon" onclick="openEditModal()" title="Edit Work Order"><svg class="icon icon-edit icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg> Edit</button>
    <button class="btn btn-ghost" onclick="openLinkModal()">+ Link Delivery</button>
    <button class="btn btn-danger inline-icon" onclick="deleteWO()" title="Delete Work Order"><svg class="icon icon-trash icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg> Delete</button>
  </div>
</div>

<!-- Header card -->
<div class="card" style="margin-bottom:16px">
  <div style="display:grid;grid-template-columns:1fr auto;gap:16px;align-items:start">
    <div>
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:8px">
        <h2 style="font-size:20px;font-weight:700;margin:0"><?= htmlspecialchars($wo['wo_no']) ?></h2>
        <span style="background:<?= $STATUS_COLORS[$wo['status']]??'#6b7280' ?>;color:#fff;border-radius:99px;padding:2px 10px;font-size:11px;font-weight:600">
          <?= htmlspecialchars($STATUS_LABELS[$wo['status']] ?? $wo['status']) ?>
        </span>
        <span style="background:<?= $PRIORITY_COLORS[$wo['priority']]??'#6b7280' ?>;color:#fff;border-radius:99px;padding:2px 10px;font-size:11px;font-weight:600">
          <?= htmlspecialchars($PRIORITY_LABELS[$wo['priority']] ?? $wo['priority']) ?>
        </span>
      </div>
      <p style="font-size:15px;color:var(--text-2);margin-bottom:12px"><?= htmlspecialchars($wo['title']) ?></p>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px;font-size:12px">
        <div><span class="c-text3">Customer</span><br><strong><?= htmlspecialchars($wo['company']) ?></strong></div>
        <div><span class="c-text3">Order Date</span><br><strong><?= htmlspecialchars($wo['order_date']) ?></strong></div>
        <div>
          <span class="c-text3">Delivery Date</span><br>
          <?php
            $today    = date('Y-m-d');
            $overdue  = $wo['delivery_date'] && $wo['delivery_date'] < $today && !in_array($wo['status'],['delivered','cancelled']);
          ?>
          <strong style="<?= $overdue?'color:var(--danger)':'' ?>"><?= $wo['delivery_date'] ? htmlspecialchars($wo['delivery_date']) : '—' ?></strong>
          <?= $overdue ? '<span style="color:var(--danger);font-size:10px;margin-left:4px">OVERDUE</span>' : '' ?>
        </div>
        <div><span class="c-text3">Created</span><br><strong><?= date('Y-m-d', strtotime($wo['created_at'])) ?></strong></div>
      </div>
      <?php if ($wo['note']): ?>
        <div style="margin-top:12px;background:var(--surface-2);border-radius:6px;padding:10px 14px;font-size:12px;color:var(--text-2)">
          <strong style="color:var(--text-3);font-size:10px;text-transform:uppercase;letter-spacing:.06em">Note</strong><br>
          <?= nl2br(htmlspecialchars($wo['note'])) ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Overall progress circle/bar -->
    <div style="text-align:center;min-width:110px">
      <svg viewBox="0 0 80 80" width="80" height="80" style="transform:rotate(-90deg)">
        <circle cx="40" cy="40" r="34" fill="none" stroke="var(--border)" stroke-width="8"/>
        <circle cx="40" cy="40" r="34" fill="none"
          stroke="<?= $overall_pct>=100?'#16a34a':($overall_pct>0?'#2563eb':'#e5e7eb') ?>"
          stroke-width="8"
          stroke-dasharray="<?= round(2*M_PI*34,2) ?>"
          stroke-dashoffset="<?= round(2*M_PI*34*(1-$overall_pct/100),2) ?>"
          stroke-linecap="round"/>
      </svg>
      <div style="font-size:22px;font-weight:800;margin-top:-4px"><?= $overall_pct ?>%</div>
      <div class="hint">Overall Progress</div>
    </div>
  </div>
</div>

<!-- Status quick-set -->
<div class="card" style="margin-bottom:16px;padding:12px 18px">
  <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
    <span style="font-size:12px;color:var(--text-3);font-weight:500">Set Status:</span>
    <?php foreach($STATUS_LABELS as $sv => $sl): ?>
      <button class="btn btn-ghost btn-xs fs-11" onclick="setStatus('<?= $sv ?>')"
              <?= $wo['status']===$sv ? 'style="font-size:11px;background:var(--accent);color:#fff;border-color:var(--accent)"' : '' ?>>
        <?= $sl ?>
      </button>
    <?php endforeach; ?>
  </div>
</div>

<!-- Items & progress -->
<div class="card" style="padding:0;overflow:hidden;margin-bottom:16px">
  <div style="padding:14px 18px;border-bottom:1px solid var(--border);font-weight:600;font-size:14px">
    Items &amp; Delivery Progress
  </div>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>#</th>
          <th>Description</th>
          <th class="text-right">Ordered</th>
          <th class="text-right">Delivered</th>
          <th>Unit</th>
          <th style="min-width:140px">Progress</th>
          <th>Note</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach($items as $k => $it):
          $pct   = (float)$it['qty_ordered'] > 0 ? min(100, round((float)$it['qty_delivered'] / (float)$it['qty_ordered'] * 100)) : 0;
          $color = $pct >= 100 ? '#16a34a' : ($pct > 0 ? '#2563eb' : '#e5e7eb');
        ?>
        <tr>
          <td><?= $k+1 ?></td>
          <td><strong><?= htmlspecialchars($it['description']) ?></strong></td>
          <td class="text-right"><?= format_qty($it['qty_ordered']) ?></td>
          <td style="text-align:right;color:#16a34a;font-weight:600"><?= format_qty($it['qty_delivered']) ?></td>
          <td><?= htmlspecialchars($it['unit']??'') ?></td>
          <td>
            <div style="display:flex;align-items:center;gap:8px">
              <div style="background:#e5e7eb;border-radius:99px;height:8px;flex:1;overflow:hidden">
                <div style="height:100%;width:<?= $pct ?>%;background:<?= $color ?>;border-radius:99px;transition:width .3s"></div>
              </div>
              <span style="font-size:11px;color:#6b7280;white-space:nowrap"><?= $pct ?>%</span>
            </div>
          </td>
          <td class="hint"><?= htmlspecialchars($it['note']??'') ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$items): ?>
          <tr><td colspan="7" class="empty-cell">No items on this work order</td></tr>
        <?php endif; ?>
      </tbody>
      <?php if ($items): ?>
      <tfoot>
        <tr style="background:var(--surface-2);font-weight:600">
          <td colspan="2" style="text-align:right;padding:8px 10px;font-size:12px;color:var(--text-3)">Totals</td>
          <td style="text-align:right;padding:8px 10px"><?= format_qty($total_ordered) ?></td>
          <td style="text-align:right;padding:8px 10px;color:#16a34a"><?= format_qty($total_delivered) ?></td>
          <td colspan="3"></td>
        </tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<!-- Linked deliveries -->
<div class="table-shell">
  <div style="padding:14px 18px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center">
    <span style="font-weight:600;font-size:14px">Linked Deliveries (<?= count($deliveries) ?>)</span>
    <button class="btn btn-ghost btn-xs" onclick="openLinkModal()">+ Link Stock Out</button>
  </div>
  <div class="table-wrap">
    <table class="data-table" id="deliveriesTable">
      <thead>
        <tr>
          <th>Invoice / Ref</th>
          <th>Date</th>
          <th>Items</th>
          <th>Note</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="deliveriesTbody">
        <?php foreach($deliveries as $d): ?>
        <tr>
          <td><strong><?= htmlspecialchars($d['invoice']??'#'.$d['stock_out_id']) ?></strong></td>
          <td><?= htmlspecialchars($d['date']) ?></td>
          <td><?= (int)$d['item_count'] ?> item(s)</td>
          <td class="hint"><?= htmlspecialchars($d['so_note']??'') ?></td>
          <td>
            <div style="display:flex;gap:4px">
              <a href="<?= htmlspecialchars((APP_BASE ?? '') . '/modules/stock_out/print.php?id=' . $d['stock_out_id']) ?>" target="_blank" class="btn btn-icon-xs btn-act-print" title="Print"><svg class="icon icon-print icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-print"></use></svg></a>
              <button class="btn btn-icon-xs btn-act-void" onclick="unlinkSO(<?= $d['stock_out_id'] ?>)" title="Unlink Stock Out"><svg class="icon icon-unlink" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-unlink"></use></svg></button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$deliveries): ?>
          <tr id="noDelivRow"><td colspan="5" class="empty-cell">No deliveries linked yet</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>


<!-- ══ LINK STOCK OUT MODAL ══ -->
<div id="linkModal" style="display:none;position:fixed;inset:0;z-index:1000;background:rgba(0,0,0,.5);align-items:center;justify-content:center">
  <div style="background:var(--surface);border-radius:10px;padding:20px;max-width:500px;width:calc(100vw - 32px);max-height:90vh;overflow-y:auto;box-shadow:0 10px 40px rgba(0,0,0,.3)">
    <h4 style="margin-bottom:14px;font-size:14px;font-weight:600">Link a Delivery to this Work Order</h4>
    <p style="font-size:12px;color:var(--text-3);margin-bottom:12px">Only showing deliveries for <strong><?= htmlspecialchars($wo['company']) ?></strong></p>
    <div class="form-group">
      <label class="form-label">Search by Invoice / ID</label>
      <input type="text" id="lsSearch" class="form-control" placeholder="Type to search…">
    </div>
    <div id="lsResults" style="border:1px solid var(--border);border-radius:6px;max-height:240px;overflow-y:auto;margin-bottom:14px;font-size:12px">
      <div style="padding:14px;text-align:center;color:var(--text-3)">Type to search…</div>
    </div>
    <div style="display:flex;justify-content:flex-end">
      <button class="btn btn-ghost" id="lsClose">Close</button>
    </div>
  </div>
</div>


<!-- ══ EDIT MODAL ══ -->
<div id="editModal" class="drawer-overlay">
  <div style="background:var(--surface);border-radius:12px;max-width:700px;width:100%;margin:0 auto;box-shadow:0 20px 60px rgba(0,0,0,.3)">
    <div style="display:flex;justify-content:space-between;align-items:center;padding:18px 22px;border-bottom:1px solid var(--border)">
      <h3 style="font-size:15px;font-weight:600">Edit <?= htmlspecialchars($wo['wo_no']) ?></h3>
      <button id="editClose" class="modal-close" title="Close"><svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg></button>
    </div>
    <div style="padding:20px 22px">
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:14px">
        <div class="form-group m-0">
          <label class="form-label">WO No</label>
          <input type="text" id="eWoNo" class="form-control" value="<?= htmlspecialchars($wo['wo_no']) ?>">
        </div>
        <div class="form-group m-0">
          <label class="form-label">Order Date</label>
          <input type="date" id="eOrderDate" class="form-control" value="<?= htmlspecialchars($wo['order_date']) ?>">
        </div>
        <div class="form-group m-0">
          <label class="form-label">Delivery Date</label>
          <input type="date" id="eDeliveryDate" class="form-control" value="<?= htmlspecialchars($wo['delivery_date']??'') ?>">
        </div>
        <div class="form-group m-0">
          <label class="form-label">Priority</label>
          <select id="ePriority" class="form-control">
            <option value="low" <?= $wo['priority']==='low'?'selected':'' ?>>Low</option>
            <option value="normal" <?= $wo['priority']==='normal'?'selected':'' ?>>Normal</option>
            <option value="high" <?= $wo['priority']==='high'?'selected':'' ?>>High</option>
            <option value="urgent" <?= $wo['priority']==='urgent'?'selected':'' ?>>Urgent</option>
          </select>
        </div>
      </div>
      <div class="form-group mb-14">
        <label class="form-label">Title</label>
        <input type="text" id="eTitle" class="form-control" value="<?= htmlspecialchars($wo['title']) ?>">
      </div>

      <!-- Line items -->
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
        <span style="font-size:13px;font-weight:600">Items</span>
        <button type="button" class="btn btn-xs btn-ghost" id="eAddLine">+ Add Item</button>
      </div>
      <div style="overflow-x:auto;border:1px solid var(--border);border-radius:8px;margin-bottom:14px">
        <table style="width:100%;border-collapse:collapse;font-size:12px">
          <thead><tr class="bg-surface2">
            <th style="padding:7px 10px;text-align:left;font-weight:600;color:var(--text-2)">Description</th>
            <th style="padding:7px 10px;text-align:right;width:90px;font-weight:600;color:var(--text-2)">Qty Ordered</th>
            <th style="padding:7px 10px;width:75px;font-weight:600;color:var(--text-2)">Unit</th>
            <th style="padding:7px 10px;font-weight:600;color:var(--text-2)">Note</th>
            <th style="width:36px"></th>
          </tr></thead>
          <tbody id="eLineBody">
            <?php foreach($items as $idx => $it): ?>
            <tr data-idx="<?= $idx ?>" style="border-top:1px solid var(--border)">
              <td style="padding:5px 8px"><input class="form-control el-desc fs-12" value="<?= htmlspecialchars($it['description']) ?>"></td>
              <td style="padding:5px 8px"><input type="number" class="form-control el-qty fs-12 text-right" value="<?= (float)$it['qty_ordered'] ?>" min="0" step="0.001"></td>
              <td style="padding:5px 8px"><input type="text" class="form-control el-unit fs-12" value="<?= htmlspecialchars($it['unit']??'') ?>"></td>
              <td style="padding:5px 8px"><input type="text" class="form-control el-note fs-12" value="<?= htmlspecialchars($it['note']??'') ?>"></td>
              <td style="padding:4px"><button class="btn btn-icon-xs btn-danger btn-row-del el-del" data-idx="<?= $idx ?>" title="Remove"><svg class="icon icon-trash icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="form-group m-0">
        <label class="form-label">Note</label>
        <textarea id="eNote" class="form-control" rows="2"><?= htmlspecialchars($wo['note']??'') ?></textarea>
      </div>
    </div>
    <div style="display:flex;justify-content:flex-end;gap:10px;padding:14px 22px;border-top:1px solid var(--border)">
      <button class="btn btn-ghost" id="editCancelBtn">Cancel</button>
      <button class="btn btn-primary" id="editSaveBtn">Save Changes</button>
    </div>
  </div>
</div>

<?php
require_once '../../includes/footer.php';
include_layout_footer_assets();
?>
<script>
const AJAX  = `${window.APP_BASE || ''}/modules/work_order/ajax_work_order.php`;
const WO_ID = <?= $id ?>;
const CO_ID = <?= (int)$wo['company_id'] ?>;

/* ── Status set ── */
async function setStatus(status) {
  const fd = new FormData(); fd.append('action','set_status'); fd.append('id',WO_ID); fd.append('status',status);
  const r = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error,'error'); return; }
  showToast('Status updated','success');
  location.reload();
}

/* ── Delete ── */
async function deleteWO() {
  if (!confirm('Delete this work order? This cannot be undone.')) return;
  const fd = new FormData(); fd.append('action','delete'); fd.append('id',WO_ID);
  const r = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error,'error'); return; }
  showToast('Deleted','success');
  window.location.href = 'index.php';
}

/* ── Unlink SO ── */
async function unlinkSO(soId) {
  if (!confirm('Unlink this delivery?')) return;
  const fd = new FormData(); fd.append('action','unlink_so'); fd.append('wo_id',WO_ID); fd.append('stock_out_id',soId);
  const r = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error,'error'); return; }
  showToast('Unlinked — reloading progress…','success');
  setTimeout(() => location.reload(), 800);
}

/* ── Link modal ── */
function openLinkModal() {
  document.getElementById('lsSearch').value = '';
  document.getElementById('lsResults').innerHTML = '<div style="padding:14px;text-align:center;color:var(--text-3);font-size:12px">Type to search…</div>';
  document.getElementById('linkModal').style.display = 'flex';
  document.getElementById('lsSearch').focus();
}

async function searchSOs(q) {
  const r = await apiGet(`${AJAX}?action=search_so&company_id=${CO_ID}&q=${encodeURIComponent(q)}`);
  const box = document.getElementById('lsResults');
  if (!r.success || !r.rows.length) {
    box.innerHTML = '<div style="padding:14px;text-align:center;color:var(--text-3);font-size:12px">No deliveries found</div>';
    return;
  }
  box.innerHTML = r.rows.map(so => `
    <div onclick="linkSO(${so.id})"
         style="padding:10px 14px;border-bottom:1px solid var(--border);cursor:pointer;display:flex;justify-content:space-between;align-items:center;font-size:12px">
      <div>
        <strong>${so.invoice || '#'+so.id}</strong>
        <span style="color:var(--text-3);margin-left:8px">${so.date}</span>
      </div>
      <div style="display:flex;align-items:center;gap:8px">
        <span class="c-text3">${so.items} item(s)</span>
        <span style="color:var(--accent);font-size:11px">Link →</span>
      </div>
    </div>`).join('');
}

async function linkSO(soId) {
  const fd = new FormData(); fd.append('action','link_so'); fd.append('wo_id',WO_ID); fd.append('stock_out_id',soId);
  const r = await csrfFetch(AJAX, fd);
  if (!r.success) { showToast(r.error,'error'); return; }
  showToast('Delivery linked — reloading…','success');
  setTimeout(() => location.reload(), 800);
}

/* ── Edit modal ── */
function openEditModal() {
  document.getElementById('editModal').style.display = 'flex';
}

let eLines = <?= json_encode(array_map(fn($it) => [
  'description' => $it['description'],
  'qty_ordered' => (float)$it['qty_ordered'],
  'unit'        => $it['unit'] ?? '',
  'note'        => $it['note'] ?? '',
], $items)) ?>;

function renderEditLines() {
  const tbody = document.getElementById('eLineBody');
  tbody.innerHTML = eLines.map((it,i) => `
    <tr data-idx="${i}" class="divider-top">
      <td style="padding:5px 8px"><input class="form-control el-desc fs-12" value="${it.description.replace(/"/g,'&quot;')}"></td>
      <td style="padding:5px 8px"><input type="number" class="form-control el-qty fs-12 text-right" value="${it.qty_ordered}" min="0" step="0.001"></td>
      <td style="padding:5px 8px"><input type="text" class="form-control el-unit fs-12" value="${(it.unit||'').replace(/"/g,'&quot;')}"></td>
      <td style="padding:5px 8px"><input type="text" class="form-control el-note fs-12" value="${(it.note||'').replace(/"/g,'&quot;')}"></td>
      <td style="padding:4px"><button class="btn btn-icon-xs btn-danger btn-row-del el-del" data-idx="${i}" title="Remove"><svg class="icon icon-trash icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg></button></td>
    </tr>`).join('');
}

/* Wire handlers directly — DOM already ready when this script runs */
(function initViewPage() {
  document.getElementById('lsSearch').addEventListener('input', debounce(e => searchSOs(e.target.value), 300));
  document.getElementById('lsClose').addEventListener('click', () => { document.getElementById('linkModal').style.display='none'; });
  document.getElementById('linkModal').addEventListener('click', e => { if (e.target.id==='linkModal') document.getElementById('linkModal').style.display='none'; });

  document.getElementById('editClose').addEventListener('click', () => { document.getElementById('editModal').style.display='none'; });
  document.getElementById('editCancelBtn').addEventListener('click', () => { document.getElementById('editModal').style.display='none'; });

  document.getElementById('eAddLine').addEventListener('click', () => {
    eLines.push({description:'',qty_ordered:1,unit:'',note:''});
    renderEditLines();
    document.getElementById('eLineBody').querySelector('tr:last-child .el-desc')?.focus();
  });

  document.getElementById('eLineBody').addEventListener('input', e => {
    const tr = e.target.closest('tr[data-idx]'); if (!tr) return;
    const i = parseInt(tr.dataset.idx);
    if (e.target.classList.contains('el-desc')) eLines[i].description = e.target.value;
    if (e.target.classList.contains('el-qty'))  eLines[i].qty_ordered = parseFloat(e.target.value)||0;
    if (e.target.classList.contains('el-unit')) eLines[i].unit = e.target.value;
    if (e.target.classList.contains('el-note')) eLines[i].note = e.target.value;
  });
  document.getElementById('eLineBody').addEventListener('click', e => {
    if (e.target.classList.contains('el-del')) {
      eLines.splice(parseInt(e.target.dataset.idx), 1);
      renderEditLines();
    }
  });

  document.getElementById('editSaveBtn').addEventListener('click', async () => {
    const btn = document.getElementById('editSaveBtn');
    btn.disabled = true; btn.textContent = 'Saving…';
    try {
      // Sync eLines from DOM before saving
      document.querySelectorAll('#eLineBody tr[data-idx]').forEach(tr => {
        const i = parseInt(tr.dataset.idx);
        eLines[i].description = tr.querySelector('.el-desc').value;
        eLines[i].qty_ordered = parseFloat(tr.querySelector('.el-qty').value)||0;
        eLines[i].unit        = tr.querySelector('.el-unit').value;
        eLines[i].note        = tr.querySelector('.el-note').value;
      });

      const fd = new FormData();
      fd.append('action',        'save');
      fd.append('id',            WO_ID);
      fd.append('company_id',    CO_ID);
      fd.append('wo_no',         document.getElementById('eWoNo').value);
      fd.append('title',         document.getElementById('eTitle').value);
      fd.append('order_date',    document.getElementById('eOrderDate').value);
      fd.append('delivery_date', document.getElementById('eDeliveryDate').value);
      fd.append('priority',      document.getElementById('ePriority').value);
      fd.append('note',          document.getElementById('eNote').value);
      fd.append('items',         JSON.stringify(eLines));

      const r = await csrfFetch(AJAX, fd);
      if (!r.success) { showToast(r.error||'Error','error'); return; }
      showToast('Saved — reloading…','success');
      setTimeout(() => location.reload(), 700);
    } finally { btn.disabled=false; btn.textContent='Save Changes'; }
  });
})();
</script>
<?php include_layout_footer_close(); ?>
