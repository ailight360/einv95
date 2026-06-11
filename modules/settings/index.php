<?php
require_once '../../includes/config.php';
require_once '../../includes/header.php';
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'System';
$GLOBALS['breadcrumb_page']  = 'Settings';
include_layout_header('Settings', 'settings');
require_once '../../includes/auth.php';

// Settings are admin-only
if (!is_admin()) {
    include '../../includes/403.php';
    exit;
}

$theme   = get_setting('theme', 'light');
$accent  = get_setting('accent_color', '#2563eb');
$layout  = get_setting('layout', 'auto');
$profile = db()->query('SELECT * FROM company_profile WHERE id=1')->fetch();

// Dropdown values grouped
$ddTypes = ['product' => 'Product', 'mfg' => 'MFG', 'qty_uom' => 'Qty UoM', 'sources' => 'Sources', 'material' => 'Material'];
$ddRows  = db()->query('SELECT * FROM dropdown_values ORDER BY type, value')->fetchAll();

// Group products with product names
$groups = db()->query('
  SELECT g.*, p1.value AS product1_name, p2.value AS product2_name
  FROM group_products g
  JOIN dropdown_values p1 ON g.product1_id = p1.id
  JOIN dropdown_values p2 ON g.product2_id = p2.id
  ORDER BY g.name
')->fetchAll();

$products = get_dropdown('product');

// Companies
$companies = db()->query('SELECT * FROM companies ORDER BY name')->fetchAll();

// Module map + current states
$moduleMap    = require '../../includes/module_map.php';
$moduleStates = [];
foreach (array_keys($moduleMap) as $mk) {
    $moduleStates[$mk] = (get_setting('module_' . $mk, '1') !== '0');
}

$accentColors = ['#2563eb','#7c3aed','#db2777','#dc2626','#d97706','#16a34a','#0891b2','#64748b','#111418'];
?>

<div class="page-header">
  <div>
    <h2 class="page-title">Settings</h2>
    <p class="page-subtitle">Application configuration and company profile</p>
  </div>
</div>

<div class="settings-grid">
<!-- ── Settings Nav ──────────────────────────────────────────── -->
<div class="settings-nav">
  <?php $navItems = [
    ['id'=>'sec-appearance','icon'=>'sun','label'=>'Appearance'],
    ['id'=>'sec-profile','icon'=>'user','label'=>'Company Profile'],
    ['id'=>'sec-dropdown','icon'=>'list','label'=>'Dropdown Values'],
    ['id'=>'sec-group','icon'=>'layers','label'=>'Group Products'],
    ['id'=>'sec-companies','icon'=>'briefcase','label'=>'Company Manager'],
    ['id'=>'sec-expense-cats','icon'=>'receipt','label'=>'Expense Categories'],
    ['id'=>'sec-modules','icon'=>'toggle','label'=>'Module Manager'],
    ['id'=>'sec-export','icon'=>'download','label'=>'Data Export / Import'],
    ['id'=>'sec-system','icon'=>'server','label'=>'System'],
  ];
  foreach ($navItems as $i => $n): ?>
    <div class="settings-nav-item <?= $i === 0 ? 'active' : '' ?>" data-target="<?= $n['id'] ?>">
      <?php
        $icons = [
          'sun'     => '<circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/>',
          'user'    => '<path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/>',
          'list'    => '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
          'layers'  => '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>',
          'download'=>'<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
          'toggle' =>'<rect x="1" y="5" width="22" height="14" rx="7"/><circle cx="16" cy="12" r="3"/>',
          'briefcase'=>'<rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/>',
          'printer'=>'<rect x="6" y="3" width="12" height="6" rx="1"/><path d="M6 17h12v4H6z"/><path d="M4 7h16a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2h-2v-3H6v3H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2z"/><circle cx="17" cy="10" r="1"/>', 'receipt'=>'<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1-2-1z"/><line x1="8" y1="9" x2="16" y2="9"/><line x1="8" y1="13" x2="16" y2="13"/>', 'server'=>'<rect x="2" y="2" width="20" height="8" rx="2"/><rect x="2" y="14" width="20" height="8" rx="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/>',
        ];
      ?>
      <svg viewBox="0 0 24 24"><?= $icons[$n['icon']] ?></svg>
      <?= $n['label'] ?>
    </div>
  <?php endforeach; ?>
</div>


<!-- ── Settings Content ─────────────────────────────────────── -->
<div>

<!-- 1. Appearance ─────────────────────────────────────────── -->
<div id="sec-appearance" class="settings-section">
  <div class="card">
    <div class="card-header"><span class="card-title">Appearance</span></div>

    <div class="grid-3 settings-appearance-row" style="margin-bottom:20px">
      <div class="form-group">
        <label class="form-label">Theme</label>
        <select class="form-control" id="themeSelect">
          <option value="light" <?= $theme==='light'?'selected':'' ?>>☀️ Light</option>
          <option value="dark"  <?= $theme==='dark'?'selected':'' ?>>🌙 Dark</option>
          <option value="auto"  <?= $theme==='auto'?'selected':'' ?>>🖥️ Auto (System)</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Layout</label>
        <select class="form-control" id="layoutSelect">
          <option value="auto"    <?= $layout==='auto'?'selected':'' ?>>Auto</option>
          <option value="desktop" <?= $layout==='desktop'?'selected':'' ?>>Desktop</option>
          <option value="tablet"  <?= $layout==='tablet'?'selected':'' ?>>Tablet</option>
          <option value="mobile"  <?= $layout==='mobile'?'selected':'' ?>>Mobile</option>
        </select>
      </div>
    </div>

    <div class="form-group">
      <label class="form-label">Accent Color</label>
      <div class="color-swatches" id="swatches">
        <?php foreach ($accentColors as $c): ?>
          <div class="color-swatch <?= $accent===$c?'selected':'' ?>"
               style="background:<?= $c ?>"
               data-color="<?= $c ?>"
               title="<?= $c ?>"></div>
        <?php endforeach; ?>
        <input type="color" id="customColor" value="<?= $accent ?>"
               style="width:28px;height:28px;border-radius:50%;border:2px solid var(--border);cursor:pointer;padding:0"
               title="Custom color">
      </div>
    </div>
    <div style="margin-top:16px">
      <button class="btn btn-primary" id="saveAppearance">Save Appearance</button>
    </div>
  </div>
</div>

<!-- 2. Company Profile ────────────────────────────────────── -->
<div id="sec-profile" class="settings-section" style="display:none">
  <div class="card">
    <div class="card-header"><span class="card-title">Company Profile</span></div>
    <form id="profileForm" enctype="multipart/form-data">

      <!-- Shared contact details -->
      <div class="mb-12">
        <span style="font-weight:600;font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:var(--text-3)">Shared Contact &amp; Address</span>
      </div>
      <div style="display:flex;gap:16px;flex-wrap:wrap;margin-bottom:12px">
        <div class="form-group" style="flex:1;min-width:180px">
          <label class="form-label">Mobile</label>
          <input type="text" name="mobile" class="form-control" value="<?= sanitize($profile['mobile'] ?? '') ?>">
        </div>
        <div class="form-group" style="flex:1;min-width:180px">
          <label class="form-label">Email</label>
          <input type="email" name="email" class="form-control" value="<?= sanitize($profile['email'] ?? '') ?>">
        </div>
        <div class="form-group" style="flex:1;min-width:180px">
          <label class="form-label">Website</label>
          <input type="url" name="website" class="form-control" placeholder="https://example.com" value="<?= sanitize($profile['website'] ?? '') ?>">
        </div>
      </div>
      <div class="form-group" style="margin-bottom:20px">
        <label class="form-label">Address (shown in footer)</label>
        <textarea name="address" class="form-control" rows="2"><?= sanitize($profile['address'] ?? '') ?></textarea>
      </div>

      <hr style="border:none;border-top:1px solid var(--border);margin:0 0 20px">

      <!-- Company 1 -->
      <div class="mb-12">
        <span style="font-weight:600;font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:var(--text-3)">Company 1 — Primary</span>
      </div>
      <div style="display:flex;gap:20px;align-items:flex-start;flex-wrap:wrap;margin-bottom:20px">
        <div style="display:flex;flex-direction:column;align-items:center;gap:8px">
          <?php if (!empty($profile['logo'])): ?>
            <img src="<?= UPLOAD_URL . $profile['logo'] ?>" class="logo-preview" alt="Logo 1" id="logoPreview">
          <?php else: ?>
            <div class="logo-preview" id="logoPreview" style="display:flex;align-items:center;justify-content:center;background:var(--surface-2);color:var(--text-3);font-size:11px">No Logo</div>
          <?php endif; ?>
          <label class="logo-upload-area" style="padding:6px 12px;font-size:12px;color:var(--text-2);cursor:pointer">
            <input type="file" name="logo" id="logoInput" accept="image/*" style="display:none">
            Upload Logo 1
          </label>
        </div>
        <div style="flex:1;min-width:220px">
          <div class="form-group mb-10">
            <label class="form-label">Company Name 1</label>
            <input type="text" name="company_name" class="form-control" value="<?= sanitize($profile['company_name'] ?? '') ?>">
          </div>
          <div class="form-group mb-10">
            <label class="form-label">Slogan / Tagline 1</label>
            <input type="text" name="slogan" class="form-control" placeholder="e.g. Quality you can trust" value="<?= sanitize($profile['slogan'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Print Theme Color — Company 1</label>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:4px">
              <div id="co1ColorSwatches" style="display:flex;gap:6px;flex-wrap:wrap">
                <?php
                $profileColors = ['#0969da','#7c3aed','#db2777','#dc2626','#d97706','#16a34a','#0891b2','#1c3a5e','#374151'];
                $co1Color = $profile['theme_color'] ?? '#0969da';
                foreach ($profileColors as $pc): ?>
                  <div class="color-swatch <?= $co1Color===$pc?'selected':'' ?>"
                       style="background:<?= $pc ?>;width:22px;height:22px;border-radius:50%;cursor:pointer;border:2.5px solid <?= $co1Color===$pc?'#fff':'transparent' ?>;box-shadow:<?= $co1Color===$pc?'0 0 0 2px '.$pc:'none' ?>;transition:all .15s"
                       data-color="<?= $pc ?>"
                       onclick="selectCo1Color('<?= $pc ?>')"
                       title="<?= $pc ?>"></div>
                <?php endforeach; ?>
              </div>
              <input type="color" id="co1CustomColor" name="theme_color" value="<?= htmlspecialchars($co1Color,ENT_QUOTES) ?>"
                     style="width:30px;height:30px;padding:2px;border-radius:50%;border:1px solid var(--border);cursor:pointer;background:none"
                     title="Custom color" onchange="selectCo1Color(this.value)">
            </div>
          </div>
        </div>
      </div>

      <hr style="border:none;border-top:1px solid var(--border);margin:0 0 20px">

      <!-- Company 2 -->
      <div class="mb-12">
        <span style="font-weight:600;font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:var(--text-3)">Company 2 — Alternate</span>
      </div>
      <div style="display:flex;gap:20px;align-items:flex-start;flex-wrap:wrap;margin-bottom:24px">
        <div style="display:flex;flex-direction:column;align-items:center;gap:8px">
          <?php if (!empty($profile['logo_2'])): ?>
            <img src="<?= UPLOAD_URL . $profile['logo_2'] ?>" class="logo-preview" alt="Logo 2" id="logo2Preview">
          <?php else: ?>
            <div class="logo-preview" id="logo2Preview" style="display:flex;align-items:center;justify-content:center;background:var(--surface-2);color:var(--text-3);font-size:11px">No Logo 2</div>
          <?php endif; ?>
          <label class="logo-upload-area" style="padding:6px 12px;font-size:12px;color:var(--text-2);cursor:pointer">
            <input type="file" name="logo_2" id="logo2Input" accept="image/*" style="display:none">
            Upload Logo 2
          </label>
        </div>
        <div style="flex:1;min-width:220px">
          <div class="form-group mb-10">
            <label class="form-label">Company Name 2</label>
            <input type="text" name="company_name_2" class="form-control" value="<?= sanitize($profile['company_name_2'] ?? '') ?>">
          </div>
          <div class="form-group mb-10">
            <label class="form-label">Slogan / Tagline 2</label>
            <input type="text" name="slogan_2" class="form-control" placeholder="e.g. Innovation &amp; Excellence" value="<?= sanitize($profile['slogan_2'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Print Theme Color — Company 2</label>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:4px">
              <div id="co2ColorSwatches" style="display:flex;gap:6px;flex-wrap:wrap">
                <?php
                $co2Color = $profile['theme_color_2'] ?? '#7c3aed';
                foreach ($profileColors as $pc): ?>
                  <div class="color-swatch <?= $co2Color===$pc?'selected':'' ?>"
                       style="background:<?= $pc ?>;width:22px;height:22px;border-radius:50%;cursor:pointer;border:2.5px solid <?= $co2Color===$pc?'#fff':'transparent' ?>;box-shadow:<?= $co2Color===$pc?'0 0 0 2px '.$pc:'none' ?>;transition:all .15s"
                       data-color="<?= $pc ?>"
                       onclick="selectCo2Color('<?= $pc ?>')"
                       title="<?= $pc ?>"></div>
                <?php endforeach; ?>
              </div>
              <input type="color" id="co2CustomColor" name="theme_color_2" value="<?= htmlspecialchars($co2Color,ENT_QUOTES) ?>"
                     style="width:30px;height:30px;padding:2px;border-radius:50%;border:1px solid var(--border);cursor:pointer;background:none"
                     title="Custom color" onchange="selectCo2Color(this.value)">
            </div>
          </div>
        </div>
      </div>

      <button type="submit" class="btn btn-primary">Save Profile</button>
    </form>
  </div>
</div>

<!-- 3. Dropdown Values ────────────────────────────────────── -->
<div id="sec-dropdown" class="settings-section" style="display:none">
  <div class="card">
    <div class="card-header"><span class="card-title">Add Dropdown Value</span></div>
    <div class="grid-2" style="align-items:end;gap:10px">
      <div class="form-group">
        <label class="form-label">Dropdown Type</label>
        <select class="form-control" id="ddType">
          <?php foreach ($ddTypes as $k => $v): ?>
            <option value="<?= $k ?>"><?= $v ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Value</label>
        <input type="text" class="form-control" id="ddValue" placeholder="Enter value…">
      </div>
    </div>
    <div style="margin-top:12px">
      <button class="btn btn-primary" id="saveDdBtn">Add Value</button>
    </div>
  </div>

  <div class="card" style="margin-top:16px">
    <div class="card-header">
      <span class="card-title">Dropdown Manager</span>
      <div class="search-bar">
        <svg class="icon icon-search" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-search"></use></svg>
        <input type="text" id="ddSearch" placeholder="Search…">
      </div>
    </div>
    <div class="table-wrap">
      <table class="data-table" id="ddTable">
        <thead><tr>
          <th>Type</th><th>Value</th><th>Action</th>
        </tr></thead>
        <tbody>
          <?php foreach ($ddRows as $row): ?>
          <tr data-id="<?= $row['id'] ?>" data-type="<?= $row['type'] ?>" data-value="<?= sanitize($row['value']) ?>">
            <td><span class="badge badge-blue"><?= $ddTypes[$row['type']] ?? $row['type'] ?></span></td>
            <td class="dd-value-cell"><?= sanitize($row['value']) ?></td>
            <td class="table-actions">
              <button class="btn btn-xs btn-act-edit btn-edit-dd"><svg class="icon icon-edit icon-12 icon-mr3" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg>Edit</button>
              <button class="btn btn-xs btn-danger btn-delete-dd"><svg class="icon icon-trash icon-12 icon-mr3" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg>Delete</button>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($ddRows)): ?>
          <tr><td colspan="3"><div class="empty-state"><p>No dropdown values yet.</p></div></td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- 4. Group Products ─────────────────────────────────────── -->
<div id="sec-group" class="settings-section" style="display:none">
  <div class="card">
    <div class="card-header"><span class="card-title">Add Group Product</span></div>
    <div class="grid-3" style="align-items:end;gap:10px">
      <div class="form-group">
        <label class="form-label">Group Name</label>
        <input type="text" class="form-control" id="gpName" placeholder="e.g. Plastic Combo">
      </div>
      <div class="form-group">
        <label class="form-label">Product 1</label>
        <select class="form-control" id="gpP1">
          <option value="">— Select —</option>
          <?php foreach ($products as $p): ?>
            <option value="<?= $p['id'] ?>"><?= sanitize($p['value']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Product 2</label>
        <select class="form-control" id="gpP2">
          <option value="">— Select —</option>
          <?php foreach ($products as $p): ?>
            <option value="<?= $p['id'] ?>"><?= sanitize($p['value']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div style="margin-top:12px">
      <button class="btn btn-primary" id="saveGpBtn">Save Group</button>
    </div>
  </div>

  <div class="card" style="margin-top:16px">
    <div class="card-header"><span class="card-title">Group Product Manager</span></div>
    <div class="table-wrap">
      <table class="data-table" id="gpTable">
        <thead><tr>
          <th>Group Name</th><th>Product 1</th><th>Product 2</th><th>Action</th>
        </tr></thead>
        <tbody>
          <?php foreach ($groups as $g): ?>
          <tr data-id="<?= $g['id'] ?>" data-name="<?= sanitize($g['name']) ?>"
              data-p1="<?= $g['product1_id'] ?>" data-p2="<?= $g['product2_id'] ?>">
            <td><?= sanitize($g['name']) ?></td>
            <td><?= sanitize($g['product1_name']) ?></td>
            <td><?= sanitize($g['product2_name']) ?></td>
            <td class="table-actions">
              <button class="btn btn-xs btn-act-edit btn-edit-gp"><svg class="icon icon-edit icon-12 icon-mr3" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg>Edit</button>
              <button class="btn btn-xs btn-danger btn-delete-gp"><svg class="icon icon-trash icon-12 icon-mr3" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg>Delete</button>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($groups)): ?>
          <tr><td colspan="4"><div class="empty-state"><p>No group products yet.</p></div></td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- 5. Company Manager ────────────────────────────────────── -->
<div id="sec-companies" class="settings-section" style="display:none">
  <div class="card">
    <div class="card-header"><span class="card-title">Add Company</span></div>
    <div class="grid-2">
      <div class="form-group">
        <label class="form-label">Company Name</label>
        <input type="text" class="form-control" id="coName" placeholder="Company name">
      </div>
      <div class="form-group">
        <label class="form-label">Mobile</label>
        <input type="text" class="form-control" id="coMobile" placeholder="+1 …">
      </div>
    </div>
    <div class="form-group" style="margin-top:10px">
      <label class="form-label">Address</label>
      <textarea class="form-control" id="coAddress" rows="2" placeholder="Full address"></textarea>
    </div>
    <div class="form-group" style="margin-top:10px">
      <label class="form-label">Remarks</label>
      <textarea class="form-control" id="coRemarks" rows="2" placeholder="Optional notes"></textarea>
    </div>
    <div style="margin-top:12px">
      <input type="hidden" id="coEditId">
      <button class="btn btn-primary" id="saveCoBtn">Save Company</button>
      <button class="btn btn-ghost" id="clearCoBtn" style="margin-left:8px">Clear</button>
    </div>
  </div>

  <div class="card" style="margin-top:16px">
    <div class="card-header">
      <span class="card-title">Company List</span>
      <div class="search-bar">
        <svg class="icon icon-search" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-search"></use></svg>
        <input type="text" id="coSearch" placeholder="Search…">
      </div>
    </div>
    <div class="table-wrap">
      <table class="data-table" id="coTable">
        <thead><tr>
          <th>Company Name</th><th>Mobile</th><th>Address</th><th>Remarks</th><th>Action</th>
        </tr></thead>
        <tbody id="coTbody">
          <?php foreach ($companies as $co): ?>
          <tr data-id="<?= $co['id'] ?>">
            <td><?= sanitize($co['name']) ?></td>
            <td><?= sanitize($co['mobile'] ?? '') ?></td>
            <td><?= sanitize($co['address'] ?? '') ?></td>
            <td><?= sanitize($co['remarks'] ?? '') ?></td>
            <td class="table-actions">
              <button class="btn btn-xs btn-act-edit btn-edit-co"><svg class="icon icon-edit icon-12 icon-mr3" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg>Edit</button>
              <button class="btn btn-xs btn-danger btn-delete-co"><svg class="icon icon-trash icon-12 icon-mr3" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg>Delete</button>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($companies)): ?>
          <tr><td colspan="5"><div class="empty-state"><p>No companies yet.</p></div></td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>


<!-- 6a. Expense Categories ─────────────────────────────────── -->
<div id="sec-expense-cats" class="settings-section" style="display:none">
  <div class="card">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center">
      <span class="card-title">Expense Categories</span>
      <button class="btn btn-primary btn-sm" id="btnNewExpCat">+ Add Category</button>
    </div>
    <div class="table-wrap">
      <table class="data-table" id="expCatTable">
        <thead>
          <tr>
            <th>#</th>
            <th>Category Name</th>
            <th style="width:80px;text-align:right">Sort Order</th>
            <th style="width:90px">Actions</th>
          </tr>
        </thead>
        <tbody id="expCatTbody">
          <tr><td colspan="4" class="empty-cell">Loading…</td></tr>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Inline add/edit form -->
  <div class="card" id="expCatForm" style="display:none">
    <div class="card-header"><span class="card-title" id="expCatFormTitle">Add Category</span></div>
    <div style="display:flex;gap:10px;align-items:flex-end;padding:0 0 4px">
      <input type="hidden" id="expCatId">
      <div class="form-group" style="margin:0;flex:1">
        <label class="form-label">Category Name *</label>
        <input type="text" id="expCatName" class="form-control" placeholder="e.g. Transport / Freight">
      </div>
      <div class="form-group" style="margin:0;width:120px">
        <label class="form-label">Sort Order</label>
        <input type="number" id="expCatSort" class="form-control" value="0" min="0">
      </div>
      <div style="display:flex;gap:6px;padding-bottom:1px">
        <button class="btn btn-ghost" id="expCatCancelBtn">Cancel</button>
        <button class="btn btn-primary" id="expCatSaveBtn">Save</button>
      </div>
    </div>
  </div>
</div>

<!-- 7. Module Manager ─────────────────────────────────────── -->
<div id="sec-modules" class="settings-section" style="display:none">
  <div class="card">
    <div class="card-header">
      <span class="card-title">Module Manager</span>
      <span style="font-size:12px;color:var(--text-3)">Admin only · Changes take effect immediately</span>
    </div>
    <p style="font-size:13px;color:var(--text-2);margin:0 0 20px;line-height:1.55">
      Enable or disable modules system-wide. Disabled modules are hidden from all users and their pages return a friendly notice.
      Dependency warnings are shown when a change may affect linked modules.
    </p>

    <?php
    // Group modules by group label
    $groups = [];
    foreach ($moduleMap as $key => $mod) {
        $groups[$mod['group']][$key] = $mod;
    }
    $groupIcons = [
        'Inventory'          => '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>',
        'Stock Transactions' => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>',
        'Sales & Billing'    => '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>',
        'HR'                 => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'System'             => '<rect x="2" y="2" width="20" height="8" rx="2"/><rect x="2" y="14" width="20" height="8" rx="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/>',
    ];
    foreach ($groups as $groupName => $mods): ?>

    <div style="margin-bottom:28px">
      <div style="display:flex;align-items:center;gap:8px;margin-bottom:14px;padding-bottom:10px;border-bottom:1px solid var(--border)">
        <svg viewBox="0 0 24 24" style="width:15px;height:15px;stroke:var(--text-3);fill:none;stroke-width:1.8;flex-shrink:0">
          <?= $groupIcons[$groupName] ?? '' ?>
        </svg>
        <span style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.07em;color:var(--text-3)"><?= htmlspecialchars($groupName) ?></span>
      </div>

      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:12px">
        <?php foreach ($mods as $key => $mod):
          $enabled  = $moduleStates[$key];
          $hasDeps  = !empty($mod['depends_on']);
          $depsHtml = '';
          if ($hasDeps) {
              $depsHtml = implode('', array_map(fn($d) =>
                  '<span class="badge badge-' . ($moduleStates[$d] ? 'blue' : 'red') . '" style="font-size:10px">'
                  . htmlspecialchars($moduleMap[$d]['label'] ?? $d) . '</span>',
                  $mod['depends_on']
              ));
          }
        ?>
        <div class="module-card <?= $enabled ? '' : 'module-card--off' ?>"
             data-module="<?= $key ?>"
             style="background:var(--surface-2);border:1px solid var(--border);border-radius:10px;padding:16px;transition:border-color .15s">

          <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px;margin-bottom:10px">
            <div style="display:flex;align-items:center;gap:8px">
              <div style="width:32px;height:32px;border-radius:8px;background:<?= $enabled ? 'var(--accent)' : 'var(--surface-3,var(--border))' ?>;display:flex;align-items:center;justify-content:center;flex-shrink:0;transition:background .2s" class="module-icon-bg">
                <svg viewBox="0 0 24 24" style="width:16px;height:16px;stroke:#fff;fill:none;stroke-width:1.8">
                  <use href="../../assets/icons/icons.svg#icon-<?= htmlspecialchars($mod['icon']) ?>"></use>
                </svg>
              </div>
              <div>
                <div style="font-weight:600;font-size:13px;color:var(--text-1)"><?= htmlspecialchars($mod['label']) ?></div>
                <?php if ($mod['admin_only']): ?>
                  <span style="font-size:10px;background:var(--accent);color:#fff;padding:1px 6px;border-radius:8px">Admin only</span>
                <?php endif; ?>
              </div>
            </div>
            <label class="toggle" style="flex-shrink:0" title="<?= $enabled ? 'Disable' : 'Enable' ?> <?= htmlspecialchars($mod['label']) ?>">
              <input type="checkbox" class="module-toggle" data-key="<?= $key ?>"
                     <?= $enabled ? 'checked' : '' ?>>
              <span class="toggle-slider"></span>
            </label>
          </div>

          <p style="font-size:12px;color:var(--text-2);margin:0 0 10px;line-height:1.5"><?= htmlspecialchars($mod['desc']) ?></p>

          <?php if ($hasDeps): ?>
          <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
            <span style="font-size:11px;color:var(--text-3)">Requires:</span>
            <?= $depsHtml ?>
          </div>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endforeach; ?>

    <div style="margin-top:8px;display:flex;align-items:center;gap:12px">
      <button class="btn btn-primary" id="saveModulesBtn">Save Module Settings</button>
      <span id="modulesSaveStatus" style="font-size:12px;color:var(--text-3)"></span>
    </div>
  </div>
</div>

<!-- 8. Data Export / Import ───────────────────────────────── -->

<?php
// Helper: build an export card
function exp_card(string $id, string $title, string $desc, string $export_action,
                  string $import_action = '', string $csv_cols = '', bool $admin_only = false): void {
  $admin_tag = $admin_only ? '<span style="font-size:10px;background:var(--accent);color:#fff;padding:1px 6px;border-radius:10px;margin-left:6px;vertical-align:middle">Admin</span>' : '';
  echo '<div class="card" style="margin-bottom:16px">';
  echo '<div class="card-header"><span class="card-title">' . $title . $admin_tag . '</span></div>';
  echo '<div style="padding:4px 0 8px">';
  echo '<p style="font-size:13px;color:var(--text-2);margin:0 0 14px">' . $desc . '</p>';

  // Export row
  echo '<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px">';
  echo '<span style="font-size:12px;font-weight:600;min-width:60px">Export</span>';
  echo '<button class="btn btn-primary fs-12" onclick="doExport(\'' . $export_action . '\', \'' . $id . '\')">';
  echo '<svg class="icon icon-download icon-13 icon-mr4 icon-va-2" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-download"></use></svg>';
  echo 'Download CSV</button>';
  echo '<span id="' . $id . '-status" style="font-size:12px;color:var(--text-3)"></span>';
  echo '</div>';

  // Import row (if applicable)
  if ($import_action) {
    echo '<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">';
    echo '<span style="font-size:12px;font-weight:600;min-width:60px">Import</span>';
    echo '<label class="btn btn-secondary" style="font-size:12px;cursor:pointer;margin:0">';
    echo '<input type="file" accept=".csv" style="display:none" onchange="doImport(this,\'' . $import_action . '\', \'' . $id . '\')">';
    echo '<svg class="icon icon-upload icon-13 icon-mr4 icon-va-2" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-upload"></use></svg>';
    echo 'Upload CSV</label>';
    if ($csv_cols) {
      echo '<span class="hint">Required columns: <code>' . $csv_cols . '</code></span>';
    }
    echo '</div>';
  }

  echo '</div></div>';
}
?>

<div id="sec-export" class="settings-section" style="display:none">

<!-- Resin Records -->
<?php exp_card('exp-resin','Resin Records',
  'Export all resin in/out records with shift, source, and material columns (PP, LLDPE, HDPE, FG PP, TPT, CC, Bags, KGs). Import adds new rows only.',
  'export_resin','import_resin','date, shift, transaction, source (optional), pp, lldpe, hdpe, fg_pp, tpt, cc'); ?>

<!-- Stock In -->
<?php exp_card('exp-stockin','Stock In',
  'Export stock-in headers and line items flattened into one CSV. Import groups rows by date+mfg+shift into new records.',
  'export_stock_in','import_stock_in','date, shift, mfg, product OR product_group, qty, qty_uom (optional)'); ?>

<!-- Stock Out -->
<?php exp_card('exp-stockout','Stock Out',
  'Export all stock-out records and their line items. Import not enabled — stock-out is linked to invoices and requires manual entry to preserve referential integrity.',
  'export_stock_out'); ?>

<!-- Invoices -->
<?php exp_card('exp-invoices','Billing Invoices',
  'Export invoice headers with totals, tax, payment status, and company. Import not offered — invoices must be created through the billing workflow.',
  'export_invoices'); ?>

<!-- Party Ledger -->
<?php exp_card('exp-ledger','Party Ledger — Historical Import',
  'Export party ledger as CSV. Import migrates old Excel data: auto-creates parties, creates historical ledger invoices (hidden from billing list by default, visible via the "Show Historical" toggle), and records all payments. Duplicate invoice numbers are skipped — safe to re-upload.',
  'export_party_ledger','import_party_ledger',
  'invoice_date, party, invoice_no, manual_di_no (opt), item_description, item_qty (opt), item_unit_price (opt), payment_date (opt), payment_amount (opt), payment_method (opt), mr_no (opt)'); ?>

<!-- Supplier Ledger -->
<?php if (is_module_enabled('supplier_ledger')): ?>
<?php exp_card('exp-supplier-ledger','Supplier Ledger — Historical Import',
  'Export purchase invoices and supplier payments as CSV. Import migrates historical supplier data: auto-creates suppliers from the company list, records purchase invoices, and imports all payments. Duplicate invoice numbers are skipped — safe to re-upload.',
  'export_supplier_ledger','import_supplier_ledger',
  'invoice_date, supplier, invoice_no, due_date (opt), ref_no (opt), item_description (opt), item_qty (opt), item_unit_price (opt), invoice_total (opt), payment_date (opt), payment_amount (opt), payment_method (opt), voucher_no (opt)'); ?>
<?php endif; ?>

<!-- Dropdown Values -->
<?php exp_card('exp-dd','Dropdown Values',
  'Export and import all dropdown options (Product, MFG, Qty UoM, Sources). Duplicate values are silently skipped on import.',
  'export_dropdowns','import_dropdowns','type, value  (type must be: product | mfg | qty_uom | sources | material)'); ?>

<!-- Group Products -->
<?php exp_card('exp-groups','Group Products',
  'Export and import product group definitions. Products referenced must already exist as dropdown values. Duplicate group names are skipped.',
  'export_groups','import_groups','name, product1, product2'); ?>

<!-- Companies -->
<?php exp_card('exp-companies','Companies / Parties',
  'Export and import your company / party list. Duplicate names are skipped on import.',
  'export_companies','import_companies','name, mobile (optional), address (optional), remarks (optional)'); ?>

<!-- App Settings -->
<?php exp_card('exp-settings','App Settings (key/value)',
  'Backup and restore application settings (theme, accent, layout, etc.). Admin only. On import, existing keys are updated.',
  'export_settings','import_settings','key, value', true); ?>

<!-- Full JSON Backup -->
<div class="card" style="margin-bottom:16px">
  <div class="card-header">
    <span class="card-title">Full JSON Backup
      <span style="font-size:10px;background:var(--accent);color:#fff;padding:1px 6px;border-radius:10px;margin-left:6px;vertical-align:middle">Admin</span>
    </span>
  </div>
  <div style="padding:4px 0 8px">
    <p style="font-size:13px;color:var(--text-2);margin:0 0 14px">Downloads a single JSON file containing all exportable data — dropdown values, group products, companies, resin records, stock in/out, invoices, payments, and app settings. Useful as a point-in-time snapshot before major changes.</p>
    <button class="btn btn-primary fs-12" onclick="doExport('export_full_backup','exp-fullbkp')">
      <svg class="icon icon-download icon-13 icon-mr4 icon-va-2" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-download"></use></svg>
      Download Full Backup (.json)
    </button>
    <span id="exp-fullbkp-status" style="font-size:12px;color:var(--text-3);margin-left:8px"></span>
  </div>
</div>

</div><!-- end sec-export -->

<!-- 9. System ─────────────────────────────────────────────── -->
<div id="sec-system" class="settings-section" style="display:none">
  <div class="card">
    <div class="card-header"><span class="card-title">System</span></div>
    <div style="padding:8px 0 16px">
      <p style="font-size:13px;color:var(--text-2);margin:0 0 16px">Manage application cache and PWA service worker. Use this if the app is showing stale data or after a major update.</p>

      <div style="display:flex;flex-direction:column;gap:12px;max-width:480px">

        <div style="background:var(--surface-2);border:1px solid var(--border);border-radius:8px;padding:16px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
          <div>
            <div style="font-weight:600;font-size:13px;margin-bottom:2px">Browser Cache (PWA)</div>
            <div style="font-size:12px;color:var(--text-3)">Clears service worker caches in this browser session.</div>
          </div>
          <button class="btn btn-danger" id="clearBrowserCacheBtn" style="white-space:nowrap">
            <svg class="icon icon-refresh icon-14 icon-mr5 icon-va-2" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-refresh"></use></svg>
            Clear Browser Cache
          </button>
        </div>

        <div style="background:var(--surface-2);border:1px solid var(--border);border-radius:8px;padding:16px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
          <div>
            <div style="font-weight:600;font-size:13px;margin-bottom:2px">Server Settings Cache</div>
            <div style="font-size:12px;color:var(--text-3)">Flushes PHP-side cached settings and session data.</div>
          </div>
          <button class="btn btn-danger" id="clearServerCacheBtn" style="white-space:nowrap">
            <svg class="icon icon-trash icon-14 icon-mr5 icon-va-2" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg>
            Clear Server Cache
          </button>
        </div>

        <div style="background:var(--surface-2);border:1px solid var(--border);border-radius:8px;padding:16px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
          <div>
            <div style="font-weight:600;font-size:13px;margin-bottom:2px">Clear All Caches</div>
            <div style="font-size:12px;color:var(--text-3)">Clears both browser PWA cache and server-side settings cache in one go.</div>
          </div>
          <button class="btn btn-danger" id="clearAllCacheBtn" style="white-space:nowrap">
            <svg class="icon icon-ban icon-14 icon-mr5 icon-va-2" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-ban"></use></svg>
            Clear All Caches
          </button>
        </div>

      </div>
    </div>
  </div>
</div>

</div><!-- end settings content -->
</div><!-- end settings-grid -->


<?php
require_once '../../includes/footer.php';
include_layout_footer_assets();
?>

<script>

// ══════════════════════════════════════════════════════════════
// SETTINGS NAV SWITCHING  ← THE FIX
// ══════════════════════════════════════════════════════════════
document.querySelectorAll('.settings-nav-item').forEach(function (navItem) {
  navItem.addEventListener('click', function () {
    // 1. Remove active state from all nav items
    document.querySelectorAll('.settings-nav-item').forEach(function (n) {
      n.classList.remove('active');
    });
    // 2. Set active on the clicked item
    this.classList.add('active');

    // 3. Hide every settings section
    document.querySelectorAll('.settings-section').forEach(function (sec) {
      sec.style.display = 'none';
    });

    // 4. Show only the target section
    var target = document.getElementById(this.dataset.target);
    if (target) target.style.display = '';

    // 5. Load expense categories lazily when that section is opened
    if (this.dataset.target === 'sec-expense-cats') {
      loadExpCats();
    }
  });
});

// ── Appearance ────────────────────────────────────────────────
document.querySelectorAll('.color-swatch').forEach(s => {
  s.addEventListener('click', () => {
    document.querySelectorAll('.color-swatch').forEach(x => x.classList.remove('selected'));
    s.classList.add('selected');
    document.getElementById('customColor').value = s.dataset.color;
    document.documentElement.style.setProperty('--accent', s.dataset.color);
  });
});
document.getElementById('customColor').addEventListener('input', function () {
  document.querySelectorAll('.color-swatch').forEach(x => x.classList.remove('selected'));
  document.documentElement.style.setProperty('--accent', this.value);
});

document.getElementById('themeSelect').addEventListener('change', function () {
  const val = this.value;
  const t = val === 'auto'
    ? (matchMedia('(prefers-color-scheme:dark)').matches ? 'dark' : 'light')
    : val;
  document.documentElement.setAttribute('data-theme', t);
});

document.getElementById('layoutSelect').addEventListener('change', function () {
  document.documentElement.setAttribute('data-layout', this.value);
  if (typeof applyLayout === 'function') applyLayout();
});

document.getElementById('saveAppearance').addEventListener('click', async () => {
  const theme  = document.getElementById('themeSelect').value;
  const accent = document.getElementById('customColor').value;
  const layout = document.getElementById('layoutSelect').value;
  const r = await apiPost(`${BASE}/modules/settings/ajax_settings.php`,
    { action: 'save_appearance', theme, accent_color: accent, layout });
  if (r.success) {
    const resolved = theme === 'auto'
      ? (matchMedia('(prefers-color-scheme:dark)').matches ? 'dark' : 'light')
      : theme;
    localStorage.setItem('erp_theme', resolved);
    localStorage.setItem('erp_layout', layout);
    html.setAttribute('data-layout', layout);
    if (typeof applyLayout === 'function') applyLayout();
    showToast('Appearance saved!', 'success');
  } else showToast(r.error || 'Error', 'error');
});

// ── Company Profile ───────────────────────────────────────────
document.getElementById('logoInput').addEventListener('change', function () {
  const f = this.files[0]; if (!f) return;
  const r = new FileReader();
  r.onload = e => {
    const el = document.getElementById('logoPreview');
    el.outerHTML = `<img src="${e.target.result}" class="logo-preview" id="logoPreview" alt="Logo">`;
  };
  r.readAsDataURL(f);
});

document.getElementById('logo2Input').addEventListener('change', function () {
  const f = this.files[0]; if (!f) return;
  const r = new FileReader();
  r.onload = e => {
    const el = document.getElementById('logo2Preview');
    el.outerHTML = `<img src="${e.target.result}" class="logo-preview" id="logo2Preview" alt="Logo 2">`;
  };
  r.readAsDataURL(f);
});

function selectCo1Color(color) {
  document.getElementById('co1CustomColor').value = color;
  document.querySelectorAll('#co1ColorSwatches .color-swatch').forEach(s => {
    const isSelected = s.dataset.color === color;
    s.style.border = isSelected ? '2.5px solid #fff' : '2.5px solid transparent';
    s.style.boxShadow = isSelected ? `0 0 0 2px ${color}` : 'none';
  });
}
function selectCo2Color(color) {
  document.getElementById('co2CustomColor').value = color;
  document.querySelectorAll('#co2ColorSwatches .color-swatch').forEach(s => {
    const isSelected = s.dataset.color === color;
    s.style.border = isSelected ? '2.5px solid #fff' : '2.5px solid transparent';
    s.style.boxShadow = isSelected ? `0 0 0 2px ${color}` : 'none';
  });
}

document.getElementById('profileForm').addEventListener('submit', async e => {
  e.preventDefault();
  const fd = new FormData(e.target);
  fd.append('action', 'save_profile');
  const r = await csrfFetch(`${BASE}/modules/settings/ajax_settings.php`, fd);
  if (r.success) showToast('Profile saved!', 'success');
  else showToast(r.error || 'Error', 'error');
});

// ── Dropdown values ───────────────────────────────────────────
let ddEditId = 0;

document.getElementById('saveDdBtn').addEventListener('click', async () => {
  const type  = document.getElementById('ddType').value;
  const value = document.getElementById('ddValue').value.trim();
  if (!value) { showToast('Please enter a value.', 'error'); return; }

  if (ddEditId) {
    const r = await apiPost(`${BASE}/modules/settings/ajax_settings.php`,
      { action: 'edit_dropdown', id: ddEditId, value });
    if (r.success) {
      showToast('Value updated!', 'success');
      const tr = document.querySelector(`#ddTable tbody tr[data-id="${ddEditId}"]`);
      if (tr) { tr.dataset.value = value; tr.querySelector('.dd-value-cell').textContent = value; }
      ddEditId = 0;
      document.getElementById('ddValue').value = '';
      document.getElementById('saveDdBtn').textContent = 'Add Value';
      document.getElementById('ddType').disabled = false;
    } else showToast(r.error || 'Error', 'error');
  } else {
    const r = await apiPost(`${BASE}/modules/settings/ajax_settings.php`,
      { action: 'add_dropdown', type, value });
    if (r.success) {
      showToast('Value added!', 'success');
      document.getElementById('ddValue').value = '';
      addDdRow(r.id, type, value);
    } else showToast(r.error || 'Error', 'error');
  }
});

function addDdRow(id, type, value) {
  const typeLabels = <?= json_encode($ddTypes) ?>;
  const tbody = document.querySelector('#ddTable tbody');
  tbody.querySelector('tr td[colspan]')?.parentElement.remove();
  const tr = document.createElement('tr');
  tr.dataset.id = id; tr.dataset.type = type; tr.dataset.value = value;
  tr.innerHTML = `<td><span class="badge badge-blue">${typeLabels[type] || type}</span></td>
    <td class="dd-value-cell">${value}</td>
    <td class="table-actions">
      <button class="btn btn-xs btn-act-edit btn-edit-dd"><svg class="icon icon-edit icon-12 icon-mr3" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg>Edit</button>
      <button class="btn btn-xs btn-danger btn-delete-dd"><svg class="icon icon-trash icon-12 icon-mr3" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg>Delete</button>
    </td>`;
  tbody.appendChild(tr);
}

document.querySelector('#ddTable tbody').addEventListener('click', e => {
  const tr = e.target.closest('tr'); if (!tr) return;
  if (e.target.closest('.btn-edit-dd')) {
    ddEditId = tr.dataset.id;
    document.getElementById('ddType').value = tr.dataset.type;
    document.getElementById('ddType').disabled = true;
    document.getElementById('ddValue').value = tr.dataset.value;
    document.getElementById('saveDdBtn').textContent = 'Update Value';
    document.getElementById('ddValue').focus();
    document.getElementById('sec-dropdown').scrollIntoView({ behavior: 'smooth' });
  }
  if (e.target.closest('.btn-delete-dd')) {
    const id = tr.dataset.id;
    confirmAction('Delete Value', `Delete "${tr.dataset.value}"?`, async () => {
      const r = await apiPost(`${BASE}/modules/settings/ajax_settings.php`, { action: 'delete_dropdown', id });
      if (r.success) { tr.remove(); showToast('Deleted.', 'success'); }
      else showToast(r.error || 'Error', 'error');
    });
  }
});

document.getElementById('ddSearch').addEventListener('input', debounce(function () {
  const q = this.value.toLowerCase();
  document.querySelectorAll('#ddTable tbody tr').forEach(tr => {
    tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
  });
}));

// ── Group Products ────────────────────────────────────────────
let gpEditId = 0;

document.getElementById('saveGpBtn').addEventListener('click', async () => {
  const name = document.getElementById('gpName').value.trim();
  const p1   = document.getElementById('gpP1').value;
  const p2   = document.getElementById('gpP2').value;
  if (!name || !p1 || !p2) { showToast('Fill all fields.', 'error'); return; }
  if (p1 === p2) { showToast('Products must be different.', 'error'); return; }

  if (gpEditId) {
    const r = await apiPost(`${BASE}/modules/settings/ajax_settings.php`,
      { action: 'edit_group', id: gpEditId, name, product1_id: p1, product2_id: p2 });
    if (r.success) {
      showToast('Group updated!', 'success');
      gpEditId = 0;
      clearGpForm();
      location.reload();
    } else showToast(r.error || 'Error', 'error');
  } else {
    const r = await apiPost(`${BASE}/modules/settings/ajax_settings.php`,
      { action: 'add_group', name, product1_id: p1, product2_id: p2 });
    if (r.success) {
      showToast('Group saved!', 'success');
      clearGpForm();
      location.reload();
    } else showToast(r.error || 'Error', 'error');
  }
});

function clearGpForm() {
  gpEditId = 0;
  ['gpName','gpP1','gpP2'].forEach(id => {
    const el = document.getElementById(id);
    el.tagName === 'SELECT' ? el.selectedIndex = 0 : (el.value = '');
  });
  document.getElementById('saveGpBtn').textContent = 'Save Group';
}

document.querySelector('#gpTable tbody').addEventListener('click', e => {
  const tr = e.target.closest('tr'); if (!tr) return;
  if (e.target.closest('.btn-edit-gp')) {
    gpEditId = tr.dataset.id;
    document.getElementById('gpName').value = tr.dataset.name;
    document.getElementById('gpP1').value   = tr.dataset.p1;
    document.getElementById('gpP2').value   = tr.dataset.p2;
    document.getElementById('saveGpBtn').textContent = 'Update Group';
    document.getElementById('sec-group').scrollIntoView({ behavior: 'smooth' });
  }
  if (e.target.closest('.btn-delete-gp')) {
    confirmAction('Delete Group', 'Delete this group product?', async () => {
      const r = await apiPost(`${BASE}/modules/settings/ajax_settings.php`,
        { action: 'delete_group', id: tr.dataset.id });
      if (r.success) { tr.remove(); showToast('Deleted.', 'success'); }
      else showToast(r.error || 'Error', 'error');
    });
  }
});

// ── Companies ─────────────────────────────────────────────────
document.getElementById('saveCoBtn').addEventListener('click', async () => {
  const id      = document.getElementById('coEditId').value;
  const name    = document.getElementById('coName').value.trim();
  const mobile  = document.getElementById('coMobile').value.trim();
  const address = document.getElementById('coAddress').value.trim();
  const remarks = document.getElementById('coRemarks').value.trim();
  if (!name) { showToast('Company name is required.', 'error'); return; }
  const r = await apiPost(`${BASE}/modules/settings/ajax_settings.php`,
    { action: id ? 'edit_company' : 'add_company', id, name, mobile, address, remarks });
  if (r.success) {
    showToast(id ? 'Updated!' : 'Company added!', 'success');
    clearCoForm();
    refreshCoTable();
  } else showToast(r.error || 'Error', 'error');
});

document.getElementById('clearCoBtn').addEventListener('click', clearCoForm);

function clearCoForm() {
  ['coEditId','coName','coMobile'].forEach(id => document.getElementById(id).value = '');
  ['coAddress','coRemarks'].forEach(id => document.getElementById(id).value = '');
  document.getElementById('saveCoBtn').textContent = 'Save Company';
}

async function refreshCoTable() {
  const r = await apiGet(`${BASE}/modules/settings/ajax_settings.php?action=list_companies`);
  const tbody = document.getElementById('coTbody');
  if (!r.rows?.length) {
    tbody.innerHTML = `<tr><td colspan="5"><div class="empty-state"><p>No companies.</p></div></td></tr>`;
    return;
  }
  tbody.innerHTML = r.rows.map(co => {
    const esc = s => (s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/"/g,'&quot;');
    return `<tr data-id="${esc(String(co.id))}" data-name="${esc(co.name)}" data-mobile="${esc(co.mobile||'')}"
        data-address="${esc(co.address||'')}" data-remarks="${esc(co.remarks||'')}">
      <td>${esc(co.name)}</td><td>${esc(co.mobile||'')}</td>
      <td>${esc(co.address||'')}</td><td>${esc(co.remarks||'')}</td>
      <td class="table-actions">
        <button class="btn btn-xs btn-act-edit btn-edit-co"><svg class="icon icon-edit icon-12 icon-mr3" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg>Edit</button>
        <button class="btn btn-xs btn-danger btn-delete-co"><svg class="icon icon-trash icon-12 icon-mr3" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg>Delete</button>
      </td>
    </tr>`;
  }).join('');
}

document.getElementById('coTbody').addEventListener('click', async e => {
  const tr = e.target.closest('tr'); if (!tr) return;
  if (e.target.closest('.btn-edit-co')) {
    document.getElementById('coEditId').value   = tr.dataset.id;
    document.getElementById('coName').value     = tr.dataset.name;
    document.getElementById('coMobile').value   = tr.dataset.mobile;
    document.getElementById('coAddress').value  = tr.dataset.address;
    document.getElementById('coRemarks').value  = tr.dataset.remarks;
    document.getElementById('saveCoBtn').textContent = 'Update Company';
    document.getElementById('sec-companies').scrollIntoView({ behavior: 'smooth' });
  }
  if (e.target.closest('.btn-delete-co')) {
    confirmAction('Delete Company', `Delete "${tr.dataset.name}"?`, async () => {
      const r = await apiPost(`${BASE}/modules/settings/ajax_settings.php`,
        { action: 'delete_company', id: tr.dataset.id });
      if (r.success) { tr.remove(); showToast('Deleted.', 'success'); }
      else showToast(r.error || 'Error', 'error');
    });
  }
});

document.getElementById('coSearch').addEventListener('input', debounce(function () {
  const q = this.value.toLowerCase();
  document.querySelectorAll('#coTable tbody tr').forEach(tr => {
    tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
  });
}));

// ── Cache Clear Buttons ──────────────────────────────────────
async function clearBrowserCache() {
  const btn = document.getElementById('clearBrowserCacheBtn');
  btn.disabled = true; btn.textContent = 'Clearing…';
  try {
    if ('serviceWorker' in navigator) {
      const regs = await navigator.serviceWorker.getRegistrations();
      for (const reg of regs) await reg.unregister();
    }
    if ('caches' in window) {
      const keys = await caches.keys();
      await Promise.all(keys.map(k => caches.delete(k)));
    }
    showToast(`Browser cache cleared (${new Date().toLocaleTimeString()})`, 'success');
  } catch(e) {
    showToast('Error clearing browser cache', 'error');
  } finally {
    btn.disabled = false;
    btn.innerHTML = '<svg class="icon icon-refresh icon-14 icon-mr5 icon-va-2" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-refresh"></use></svg>Clear Browser Cache';
  }
}

async function clearServerCache() {
  const btn = document.getElementById('clearServerCacheBtn');
  btn.disabled = true; btn.textContent = 'Clearing…';
  try {
    const r = await apiPost(`${BASE}/modules/settings/ajax_settings.php`, { action: 'clear_cache' });
    if (r.success) showToast('Server cache cleared.', 'success');
    else showToast(r.error || 'Error clearing server cache', 'error');
  } catch(e) {
    showToast('Error clearing server cache', 'error');
  } finally {
    btn.disabled = false;
    btn.innerHTML = '<svg class="icon icon-trash icon-14 icon-mr5 icon-va-2" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg>Clear Server Cache';
  }
}

document.getElementById('clearBrowserCacheBtn').addEventListener('click', () => {
  confirmAction('Clear Browser Cache', 'This will unregister the service worker and clear all PWA caches in this browser. Continue?', clearBrowserCache);
});
document.getElementById('clearServerCacheBtn').addEventListener('click', () => {
  confirmAction('Clear Server Cache', 'This will flush server-side settings cache. The page will reload. Continue?', clearServerCache);
});
document.getElementById('clearAllCacheBtn').addEventListener('click', () => {
  confirmAction('Clear All Caches', 'This will clear both browser PWA cache and server settings cache. Continue?', async () => {
    await clearBrowserCache();
    await clearServerCache();
  });
});

// ── Data Export / Import ──────────────────────────────────────
const EXPORT_BASE = BASE + '/modules/settings/ajax_export.php';

async function doExport(action, id) {
  const statusEl = document.getElementById(id + '-status');
  if (statusEl) statusEl.textContent = 'Preparing…';
  try {
    const params = new URLSearchParams({ action, csrf_token: window.CSRF_TOKEN || '' });
    const resp = await fetch(EXPORT_BASE + '?' + params.toString());
    const ct = resp.headers.get('Content-Type') || '';
    if (!resp.ok || ct.includes('json')) {
      const j = await resp.json().catch(() => ({}));
      showToast(j.error || 'Export failed.', 'error');
      if (statusEl) statusEl.textContent = '';
      return;
    }
    const cd = resp.headers.get('Content-Disposition') || '';
    const fnMatch = cd.match(/filename="?([^"]+)"?/);
    const filename = fnMatch ? fnMatch[1] : 'export_' + Date.now() + '.csv';
    const blob = await resp.blob();
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url; a.download = filename; a.click();
    URL.revokeObjectURL(url);
    if (statusEl) statusEl.textContent = 'Downloaded ✓';
    setTimeout(() => { if (statusEl) statusEl.textContent = ''; }, 4000);
  } catch(e) {
    showToast('Export error: ' + e.message, 'error');
    if (statusEl) statusEl.textContent = '';
  }
}

async function doImport(input, action, id) {
  if (!input.files || !input.files[0]) return;
  const statusEl = document.getElementById(id + '-status');
  if (statusEl) statusEl.textContent = 'Uploading…';
  const fd = new FormData();
  fd.append('action', action);
  fd.append('csrf_token', window.CSRF_TOKEN || '');
  fd.append('file', input.files[0]);
  try {
    const resp = await fetch(EXPORT_BASE, { method: 'POST', body: fd });
    const j = await resp.json();
    if (j.success) {
      let msg = 'Invoices added: ' + j.imported;
      if (j.updated)           msg += ', Updated: '         + j.updated;
      if (j.payments_imported) msg += ', Payments: '        + j.payments_imported;
      if (j.parties_created)   msg += ', Parties created: ' + j.parties_created;
      if (j.skipped)           msg += ', Skipped: '         + j.skipped;
      if (j.errors && j.errors.length) msg += ' (' + j.errors.join('; ') + ')';
      showToast(msg, 'success');
      if (statusEl) statusEl.textContent = msg + ' ✓';
      setTimeout(() => { if (statusEl) statusEl.textContent = ''; }, 5000);
    } else {
      showToast(j.error || 'Import failed.', 'error');
      if (statusEl) statusEl.textContent = '';
    }
  } catch(e) {
    showToast('Import error: ' + e.message, 'error');
    if (statusEl) statusEl.textContent = '';
  }
  input.value = '';
}

// ══════════════════════════════════════════════════════════════
// EXPENSE CATEGORIES
// ══════════════════════════════════════════════════════════════
const SETTINGS_AJAX = (window.APP_BASE || '') + '/modules/settings/ajax_settings.php';

async function loadExpCats() {
  const r = await apiGet(`${SETTINGS_AJAX}?action=expense_cat_list`);
  const tbody = document.getElementById('expCatTbody');
  if (!r || !r.success || !r.rows.length) {
    tbody.innerHTML = '<tr><td colspan="4" class="empty-cell">No categories yet</td></tr>';
    return;
  }
  tbody.innerHTML = r.rows.map((c, i) => `
    <tr>
      <td class="hint">${i+1}</td>
      <td>${c.name.replace(/&/g,'&amp;').replace(/</g,'&lt;')}</td>
      <td style="text-align:right;color:var(--text-3)">${c.sort_order}</td>
      <td>
        <div style="display:flex;gap:3px">
          <button class="btn btn-icon-xs btn-act-edit" title="Edit" onclick="editExpCat(${c.id},'${c.name.replace(/'/g,"\\'")}',${c.sort_order})">
            <svg class="icon icon-edit icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg>
          </button>
          <button class="btn btn-icon-xs btn-danger" title="Delete" onclick="deleteExpCat(${c.id},'${c.name.replace(/'/g,"\\'")}')">
            <svg class="icon icon-trash icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg>
          </button>
        </div>
      </td>
    </tr>`).join('');
}

document.getElementById('btnNewExpCat').addEventListener('click', () => {
  document.getElementById('expCatFormTitle').textContent = 'Add Category';
  document.getElementById('expCatId').value   = '';
  document.getElementById('expCatName').value = '';
  document.getElementById('expCatSort').value = '0';
  document.getElementById('expCatForm').style.display = '';
  document.getElementById('expCatName').focus();
});

function editExpCat(id, name, sort) {
  document.getElementById('expCatFormTitle').textContent = 'Edit Category';
  document.getElementById('expCatId').value   = id;
  document.getElementById('expCatName').value = name;
  document.getElementById('expCatSort').value = sort;
  document.getElementById('expCatForm').style.display = '';
  document.getElementById('expCatName').focus();
}

document.getElementById('expCatCancelBtn').addEventListener('click', () => {
  document.getElementById('expCatForm').style.display = 'none';
});

document.getElementById('expCatSaveBtn').addEventListener('click', async () => {
  const name = document.getElementById('expCatName').value.trim();
  if (!name) { showToast('Category name is required', 'error'); return; }
  const fd = new FormData();
  fd.append('action',     'expense_cat_save');
  fd.append('id',         document.getElementById('expCatId').value);
  fd.append('name',       name);
  fd.append('sort_order', document.getElementById('expCatSort').value);
  const r = await csrfFetch(SETTINGS_AJAX, fd);
  if (!r.success) { showToast(r.error || 'Save failed', 'error'); return; }
  showToast('Category saved', 'success');
  document.getElementById('expCatForm').style.display = 'none';
  loadExpCats();
});

async function deleteExpCat(id, name) {
  if (!confirm(`Delete category "${name}"? This cannot be undone if expenses use it.`)) return;
  const fd = new FormData();
  fd.append('action', 'expense_cat_delete');
  fd.append('id',     id);
  const r = await csrfFetch(SETTINGS_AJAX, fd);
  if (!r.success) { showToast(r.error || 'Delete failed', 'error'); return; }
  showToast('Category deleted', 'success');
  loadExpCats();
}

// ══════════════════════════════════════════════════════════════
// MODULE MANAGER
// ══════════════════════════════════════════════════════════════
(function () {
  const MODULE_DEPS   = <?= json_encode(array_map(fn($m) => $m['depends_on'], $moduleMap), JSON_PRETTY_PRINT) ?>;
  const MODULE_LABELS = <?= json_encode(array_map(fn($m) => $m['label'], $moduleMap)) ?>;

  function getRequiredBy(key) {
    return Object.entries(MODULE_DEPS)
      .filter(([, deps]) => deps.includes(key))
      .map(([k]) => k);
  }

  function isChecked(key) {
    const t = document.querySelector(`.module-toggle[data-key="${key}"]`);
    return t ? t.checked : true;
  }

  function updateCard(key, enabled) {
    const card = document.querySelector(`[data-module="${key}"]`);
    if (!card) return;
    card.classList.toggle('module-card--off', !enabled);
    const iconBg = card.querySelector('.module-icon-bg');
    if (iconBg) iconBg.style.background = enabled ? 'var(--accent)' : 'var(--surface-3,var(--border))';
  }

  function handleToggle(key, enabled) {
    if (!enabled) {
      const requiredBy  = getRequiredBy(key);
      const activeReqs  = requiredBy.filter(k => isChecked(k));
      if (activeReqs.length > 0) {
        const names = activeReqs.map(k => MODULE_LABELS[k] || k).join(', ');
        const ok = confirm(
          `"${MODULE_LABELS[key]}" is currently required by: ${names}.\n\n` +
          `Those modules may stop working correctly if you disable this. Disable anyway?`
        );
        if (!ok) {
          const t = document.querySelector(`.module-toggle[data-key="${key}"]`);
          if (t) t.checked = true;
          return;
        }
      }
    } else {
      const deps        = MODULE_DEPS[key] || [];
      const disabledDeps = deps.filter(k => !isChecked(k));
      if (disabledDeps.length > 0) {
        const names = disabledDeps.map(k => MODULE_LABELS[k] || k).join(', ');
        showToast(`Note: "${MODULE_LABELS[key]}" requires ${names} — please enable those too.`, 'warning');
      }
    }
    updateCard(key, enabled);
  }

  document.querySelectorAll('.module-toggle').forEach(toggle => {
    toggle.addEventListener('change', function () {
      handleToggle(this.dataset.key, this.checked);
    });
  });

  const saveBtn = document.getElementById('saveModulesBtn');
  if (saveBtn) {
    saveBtn.addEventListener('click', async () => {
      const states = {};
      document.querySelectorAll('.module-toggle').forEach(t => {
        states[t.dataset.key] = t.checked ? '1' : '0';
      });

      const warnings = [];
      Object.entries(MODULE_DEPS).forEach(([key, deps]) => {
        if (states[key] === '1') {
          deps.forEach(dep => {
            if (states[dep] === '0') {
              warnings.push(`"${MODULE_LABELS[key]}" requires "${MODULE_LABELS[dep]}" but that is disabled.`);
            }
          });
        }
      });

      if (warnings.length > 0) {
        const proceed = confirm('Dependency warning:\n\n' + warnings.join('\n') + '\n\nSave anyway?');
        if (!proceed) return;
      }

      const statusEl = document.getElementById('modulesSaveStatus');
      if (statusEl) statusEl.textContent = 'Saving…';
      saveBtn.disabled = true;

      const r = await apiPost(`${BASE}/modules/settings/ajax_settings.php`, {
        action: 'save_modules',
        modules: JSON.stringify(states)
      });

      saveBtn.disabled = false;
      if (r.success) {
        showToast('Module settings saved!', 'success');
        if (statusEl) {
          statusEl.textContent = 'Saved ✓';
          setTimeout(() => { statusEl.textContent = ''; }, 4000);
        }
      } else {
        showToast(r.error || 'Save failed', 'error');
        if (statusEl) statusEl.textContent = '';
      }
    });
  }
})();

</script>
<?php include_layout_footer_close(); ?>