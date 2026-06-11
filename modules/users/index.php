<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';

// Keep 'users' layout parameter here so sidebar matches perfectly
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'System';
$GLOBALS['breadcrumb_page']  = 'Users';
include_layout_header('User Management', 'users');

// Only admin can access this page
if (!is_admin()) {
    include '../../includes/403.php';
    exit;
}

$users = db()->query('
    SELECT u.*, c.username AS created_by_name
    FROM users u
    LEFT JOIN users c ON c.id = u.created_by
    ORDER BY u.id ASC
')->fetchAll();
?>

<div class="page-header">
  <div class="page-header-left">
    <h2 class="page-title">User Management</h2>
    <p class="page-sub">Manage system users and their access roles</p>
  </div>
  <div class="page-header-right">
    <button class="btn btn-primary" id="btnAddUser">
      <svg class="icon icon-plus icon-16 icon-sw-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-plus"></use></svg>
      Add User
    </button>
  </div>
</div>

<div class="role-legend" style="display:flex;gap:12px;margin-bottom:20px;flex-wrap:wrap;">
  <span class="badge badge-admin" style="padding:6px 12px;border-radius:20px;font-size:.78rem;font-weight:600;">👑 Admin — Full access</span>
  <span class="badge badge-editor inline-icon" style="padding:6px 12px;border-radius:20px;font-size:.78rem;font-weight:600;"><svg class="icon icon-edit icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg> Editor — Create, Edit, View, Print</span>
  <span class="badge badge-viewer" style="padding:6px 12px;border-radius:20px;font-size:.78rem;font-weight:600;">👁️ Viewer — View & Print only</span>
</div>

<div class="card">
  <div class="table-wrap">
    <table class="data-table" id="usersTable">
      <thead>
        <tr>
          <th>User</th>
          <th>Username</th>
          <th>Role</th>
          <th>Contact</th>
          <th>Status</th>
          <th>Created</th>
          <th style="width:100px">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): ?>
        <tr data-uid="<?= $u['id'] ?>">
          <td>
            <div style="display:flex;align-items:center;gap:10px;">
              <?php if ($u['avatar']): ?>
                <img src="<?= AVATAR_URL . htmlspecialchars($u['avatar'], ENT_QUOTES) ?>"
                     style="width:36px;height:36px;border-radius:50%;object-fit:cover;border:2px solid var(--border)">
              <?php else: ?>
                <div class="user-avatar-initials" style="width:36px;height:36px;border-radius:50%;background:var(--accent);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:.85rem;flex-shrink:0;">
                  <?= htmlspecialchars(strtoupper(substr($u['full_name'] ?: $u['username'], 0, 1)), ENT_QUOTES) ?>
                </div>
              <?php endif; ?>
              <div>
                <div style="font-weight:600;color:var(--text);"><?= sanitize($u['full_name'] ?: $u['username']) ?></div>
                <?php if ($u['designation']): ?>
                  <div style="font-size:.75rem;color:var(--text-3);"><?= sanitize($u['designation']) ?></div>
                <?php endif; ?>
              </div>
            </div>
          </td>
          <td><code style="background:var(--surface-2);padding:2px 6px;border-radius:4px;font-size:.82rem;"><?= sanitize($u['username']) ?></code></td>
          <td>
            <?php
              $roleBadge = match($u['role']) {
                'admin'  => '<span class="badge badge-danger">Admin</span>',
                'editor' => '<span class="badge badge-warning">Editor</span>',
                default  => '<span class="badge badge-info">Viewer</span>',
              };
              echo $roleBadge;
            ?>
          </td>
          <td>
            <div style="font-size:.83rem;color:var(--text-2);">
              <?php if ($u['email']): ?><div><?= sanitize($u['email']) ?></div><?php endif; ?>
              <?php if ($u['mobile']): ?><div><?= sanitize($u['mobile']) ?></div><?php endif; ?>
            </div>
          </td>
          <td>
            <?php if ($u['is_active']): ?>
              <span class="badge badge-success">Active</span>
            <?php else: ?>
              <span class="badge badge-danger">Inactive</span>
            <?php endif; ?>
          </td>
          <td style="font-size:.8rem;color:var(--text-3);"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
          <td>
            <div style="display:flex;gap:6px;">
              <button class="btn btn-icon-xs btn-act-edit btn-edit-user" title="Edit" data-id="<?= $u['id'] ?>">
                <svg class="icon icon-edit icon-15 icon-sw-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg>
              </button>
              <?php if ($u['username'] !== 'admin'): // protect default admin ?>
              <button class="btn btn-icon-xs btn-toggle-user <?= $u['is_active'] ? 'btn-act-toggle-on' : 'btn-act-toggle-off' ?>" title="<?= $u['is_active'] ? 'Deactivate' : 'Activate' ?>"
                      data-id="<?= $u['id'] ?>" data-active="<?= $u['is_active'] ?>">
                <svg viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" width="15" height="15">
                  <?php if ($u['is_active']): ?>
                    <circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/>
                  <?php else: ?>
                    <path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/>
                  <?php endif; ?>
                </svg>
              </button>
              <button class="btn btn-icon-xs btn-danger btn-delete-user" title="Delete" data-id="<?= $u['id'] ?>">
                <svg class="icon icon-trash icon-15 icon-sw-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-trash"></use></svg>
              </button>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal-backdrop" id="userModal" style="display:none">
  <div class="modal modal-md">
    <div class="modal-header">
      <h3 class="modal-title" id="userModalTitle">Add User</h3>
      <button class="modal-close" id="closeUserModal">
        <svg class="icon icon-x icon-18" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-x"></use></svg>
      </button>
    </div>
    <div class="modal-body" style="padding:20px 24px;">
      <input type="hidden" id="editUserId" value="">

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
        <div class="form-group" style="grid-column:1/-1">
          <label>Full Name <span class="c-danger">*</span></label>
          <input type="text" id="uf_full_name" class="form-control" placeholder="John Doe">
        </div>
        <div class="form-group">
          <label>Username <span class="c-danger">*</span></label>
          <input type="text" id="uf_username" class="form-control" placeholder="john.doe" autocomplete="off">
        </div>
        <div class="form-group">
          <label>Role <span class="c-danger">*</span></label>
          <select id="uf_role" class="form-control">
            <option value="viewer">Viewer</option>
            <option value="editor">Editor</option>
            <option value="admin">Admin</option>
          </select>
        </div>
        <div class="form-group">
          <label>Password <span id="pwdRequired" class="c-danger">*</span></label>
          <input type="password" id="uf_password" class="form-control" placeholder="Enter password" autocomplete="new-password">
          <div style="font-size:.75rem;color:var(--text-3);margin-top:3px;" id="pwdHint"></div>
        </div>
        <div class="form-group">
          <label>Confirm Password</label>
          <input type="password" id="uf_password2" class="form-control" placeholder="Repeat password">
        </div>
        <div class="form-group">
          <label>Email</label>
          <input type="email" id="uf_email" class="form-control" placeholder="john@example.com">
        </div>
        <div class="form-group">
          <label>Mobile</label>
          <input type="text" id="uf_mobile" class="form-control" placeholder="+880...">
        </div>
        <div class="form-group" style="grid-column:1/-1">
          <label>Designation</label>
          <input type="text" id="uf_designation" class="form-control" placeholder="Manager, Accountant...">
        </div>
      </div>

      <div id="roleInfo" style="background:var(--surface-2);border:1px solid var(--border);border-radius:var(--radius);padding:12px 14px;font-size:.82rem;color:var(--text-2);margin-top:4px;">
      </div>
    </div>
    <div class="modal-footer" style="padding:14px 24px;display:flex;gap:10px;justify-content:flex-end;border-top:1px solid var(--border);">
      <button class="btn btn-ghost" id="cancelUserModal">Cancel</button>
      <button class="btn btn-primary" id="saveUserBtn">Save User</button>
    </div>
  </div>
</div>



<?php
require_once '../../includes/footer.php';
include_layout_footer_assets();
?>

<script>
window.BASE = window.APP_BASE || '';
const AJAX = window.BASE + '/modules/users/ajax_users.php';

let usersData = <?= json_encode(array_map(fn($u) => [
  'id'=>$u['id'],'username'=>$u['username'],'full_name'=>$u['full_name'],
  'role'=>$u['role'],'email'=>$u['email']??'','mobile'=>$u['mobile']??'',
  'designation'=>$u['designation']??'','is_active'=>$u['is_active']
], $users)) ?>;

const roleInfoMap = {
  admin:  '👑 <strong>Admin</strong> — Full access: create, edit, delete, view, print, manage users & settings.',
  editor: '<svg class="icon icon-edit icon-15" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-edit"></use></svg> <strong>Editor</strong> — Can create, edit, view and print. Cannot delete records.',
  viewer: '👁️ <strong>Viewer</strong> — Can only view and print records. No create/edit/delete.',
};

document.addEventListener('DOMContentLoaded', () => {
    const modal      = document.getElementById('userModal');
    const titleEl    = document.getElementById('userModalTitle');
    const editId     = document.getElementById('editUserId');
    const saveBtn    = document.getElementById('saveUserBtn');
    const roleSelect = document.getElementById('uf_role');
    const roleInfo   = document.getElementById('roleInfo');
    const pwdHint    = document.getElementById('pwdHint');
    const pwdReq     = document.getElementById('pwdRequired');

    function updateRoleInfo() {
      if (roleInfo && roleSelect) {
        roleInfo.innerHTML = roleInfoMap[roleSelect.value] || '';
      }
    }
    if (roleSelect) {
      roleSelect.addEventListener('change', updateRoleInfo);
    }
    updateRoleInfo();

    function openModal(mode, userId=null) {
      const fields = ['full_name','username','role','password','password2','email','mobile','designation'];
      fields.forEach(f => { const el=document.getElementById('uf_'+f); if(el) el.value=''; });
      editId.value = '';

      if (mode === 'add') {
        titleEl.textContent = 'Add User';
        document.getElementById('uf_username').readOnly = false;
        pwdReq.textContent = '*';
        pwdHint.textContent = 'Required for new user.';
        roleSelect.value = 'viewer';
      } else {
        const u = usersData.find(x => Number(x.id) === Number(userId));
        if (!u) return;
        titleEl.textContent = 'Edit User';
        editId.value = u.id;
        document.getElementById('uf_full_name').value   = u.full_name || '';
        document.getElementById('uf_username').value    = u.username || '';
        document.getElementById('uf_username').readOnly = true;
        document.getElementById('uf_role').value        = u.role || 'viewer';
        document.getElementById('uf_email').value       = u.email || '';
        document.getElementById('uf_mobile').value      = u.mobile || '';
        document.getElementById('uf_designation').value = u.designation || '';
        pwdReq.textContent = '';
        pwdHint.textContent = 'Leave blank to keep current password.';
      }
      updateRoleInfo();
      modal.style.display = 'flex';
    }

    const btnAddUser = document.getElementById('btnAddUser');
    if (btnAddUser) btnAddUser.addEventListener('click', () => openModal('add'));
    
    ['closeUserModal', 'cancelUserModal'].forEach(id => {
       const el = document.getElementById(id);
       if (el) el.addEventListener('click', () => modal.style.display='none');
    });
    
    if (modal) {
      modal.addEventListener('click', e => { if(e.target===modal) modal.style.display='none'; });
    }

    const usersTable = document.getElementById('usersTable');
    if (usersTable) {
        usersTable.addEventListener('click', async (e) => {
            const btnEdit   = e.target.closest('.btn-edit-user');
            const btnToggle = e.target.closest('.btn-toggle-user');
            const btnDelete = e.target.closest('.btn-delete-user');

            if (btnEdit) {
                openModal('edit', parseInt(btnEdit.dataset.id));
            }
            
            else if (btnToggle) {
                const id = btnToggle.dataset.id;
                const active = btnToggle.dataset.active == '1' ? 0 : 1;
                const action = active ? 'Activate' : 'Deactivate';
                if (!confirm(`${action} this user?`)) return;
                
                const fd = new FormData();
                fd.append('action', 'toggle_user');
                fd.append('id', id);
                fd.append('is_active', active);
                const data = await csrfFetch(AJAX, fd);
                if (data.success) location.reload();
                else alert('Error: ' + (data.error || 'Unknown'));
            } 
            else if (btnDelete) {
                if (!confirm('Delete this user? This cannot be undone.')) return;
                const fd = new FormData();
                fd.append('action', 'delete_user');
                fd.append('id', btnDelete.dataset.id);
                const data = await csrfFetch(AJAX, fd);
                if (data.success) location.reload();
                else alert('Error: ' + (data.error || 'Unknown'));
            }
        });
    }

    if (saveBtn) {
        saveBtn.addEventListener('click', async () => {
          const id        = editId.value;
          const full_name = document.getElementById('uf_full_name').value.trim();
          const username  = document.getElementById('uf_username').value.trim();
          const role      = roleSelect.value;
          const password  = document.getElementById('uf_password').value;
          const password2 = document.getElementById('uf_password2').value;
          const email     = document.getElementById('uf_email').value.trim();
          const mobile    = document.getElementById('uf_mobile').value.trim();
          const designation= document.getElementById('uf_designation').value.trim();

          if (!full_name || !username || !role) { alert('Full name, username and role are required.'); return; }
          if (!id && !password) { alert('Password is required for a new user.'); return; }
          if (password && password !== password2) { alert('Passwords do not match.'); return; }
          if (password && password.length < 6)   { alert('Password must be at least 6 characters.'); return; }

          saveBtn.disabled = true;
          saveBtn.textContent = 'Saving…';
          try {
            const fd = new FormData();
            fd.append('action', id ? 'update_user' : 'add_user');
            if (id) fd.append('id', id);
            fd.append('full_name', full_name);
            fd.append('username', username);
            fd.append('role', role);
            if (password) fd.append('password', password);
            fd.append('email', email);
            fd.append('mobile', mobile);
            fd.append('designation', designation);

            const data = await csrfFetch(AJAX, fd);
            if (data.success) { location.reload(); }
            else { alert('Error: ' + (data.error || 'Unknown error')); }
          } finally {
            saveBtn.disabled = false;
            saveBtn.textContent = 'Save User';
          }
        });
    }

});
</script>

<?php include_layout_footer_close(); ?>