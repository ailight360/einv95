<?php
// modules/users/profile.php  — Any logged-in user can edit their own profile
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/header.php';
// modules/users/profile.php
// Breadcrumb
$GLOBALS['breadcrumb_group'] = 'System';
$GLOBALS['breadcrumb_page']  = 'My Profile';
include_layout_header('My Profile', 'profile');


$me = db()->prepare('SELECT * FROM users WHERE id = ?');
$me->execute([$_SESSION['user_id']]);
$user = $me->fetch();
if (!$user) { echo '<p>User not found.</p>'; exit; }

$avatarUrl = !empty($user['avatar']) ? AVATAR_URL . htmlspecialchars($user['avatar'], ENT_QUOTES) : '';
?>

<div class="page-header">
  <div class="page-header-left">
    <h2 class="page-title">My Profile</h2>
    <p class="page-sub">Update your personal information and profile photo</p>
  </div>
</div>

<div style="display:grid;grid-template-columns:280px 1fr;gap:24px;max-width:900px;" id="profileGrid">

  <!-- ── Avatar Card ───────────────────────── -->
  <div class="card" style="padding:28px 20px;text-align:center;align-self:start;">
    <div style="position:relative;display:inline-block;margin-bottom:16px;">
      <?php if ($avatarUrl): ?>
        <img id="avatarPreview" src="<?= $avatarUrl ?>"
             style="width:110px;height:110px;border-radius:50%;object-fit:cover;border:3px solid var(--accent);">
      <?php else: ?>
        <div id="avatarPreview"
             style="width:110px;height:110px;border-radius:50%;background:var(--accent);color:#fff;
                    display:flex;align-items:center;justify-content:center;font-size:2.5rem;font-weight:700;margin:0 auto;">
          <?= htmlspecialchars(strtoupper(substr($user['full_name']?:$user['username'],0,1)), ENT_QUOTES) ?>
        </div>
      <?php endif; ?>
      <label for="avatarInput" title="Change photo"
             style="position:absolute;bottom:2px;right:2px;width:28px;height:28px;border-radius:50%;
                    background:var(--accent);color:#fff;display:flex;align-items:center;justify-content:center;
                    cursor:pointer;box-shadow:0 2px 6px rgba(0,0,0,.3);">
        <svg class="icon icon-camera icon-13" viewBox="0 0 24 24"><use href="../../assets/icons/icons.svg#icon-camera"></use></svg>
      </label>
      <input type="file" id="avatarInput" accept="image/jpeg,image/png,image/webp" style="display:none">
    </div>
    <div style="font-weight:700;font-size:1.1rem;color:var(--text);"><?= sanitize($user['full_name']?:$user['username']) ?></div>
    <div style="font-size:.82rem;color:var(--text-3);margin-top:2px;"><?= sanitize($user['designation']?:'—') ?></div>
    <div style="margin-top:10px;">
      <?php
        $badge = match($user['role']) {
          'admin'  => '<span style="background:color-mix(in srgb,var(--danger) 15%,transparent);color:var(--danger);padding:3px 12px;border-radius:20px;font-size:.75rem;font-weight:700;">Admin</span>',
          'editor' => '<span style="background:color-mix(in srgb,#d97706 15%,transparent);color:#d97706;padding:3px 12px;border-radius:20px;font-size:.75rem;font-weight:700;">Editor</span>',
          default  => '<span style="background:color-mix(in srgb,var(--accent) 15%,transparent);color:var(--accent);padding:3px 12px;border-radius:20px;font-size:.75rem;font-weight:700;">Viewer</span>',
        };
        echo $badge;
      ?>
    </div>
    <button class="btn btn-primary" id="saveAvatarBtn" style="margin-top:18px;width:100%;display:none;">
      Upload Photo
    </button>
    <div id="avatarMsg" style="font-size:.8rem;margin-top:8px;"></div>
  </div>

  <!-- ── Profile Form ───────────────────────── -->
  <div class="card" style="padding:28px 28px;">
    <h3 style="margin:0 0 20px;font-size:1rem;font-weight:600;color:var(--text);">Personal Information</h3>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
      <div class="form-group" style="grid-column:1/-1">
        <label>Full Name <span class="c-danger">*</span></label>
        <input type="text" id="pf_full_name" class="form-control" value="<?= sanitize($user['full_name']) ?>">
      </div>
      <div class="form-group">
        <label>Username</label>
        <input type="text" class="form-control" value="<?= sanitize($user['username']) ?>" disabled
               style="background:var(--surface-2);color:var(--text-3);">
        <div style="font-size:.73rem;color:var(--text-3);margin-top:3px;">Username cannot be changed.</div>
      </div>
      <div class="form-group">
        <label>Designation</label>
        <input type="text" id="pf_designation" class="form-control"
               value="<?= sanitize($user['designation']??'') ?>" placeholder="Manager, Accountant...">
      </div>
      <div class="form-group">
        <label>Email</label>
        <input type="email" id="pf_email" class="form-control"
               value="<?= sanitize($user['email']??'') ?>" placeholder="you@example.com">
      </div>
      <div class="form-group">
        <label>Mobile</label>
        <input type="text" id="pf_mobile" class="form-control"
               value="<?= sanitize($user['mobile']??'') ?>" placeholder="+880...">
      </div>
    </div>

    <hr style="border:none;border-top:1px solid var(--border);margin:20px 0;">
    <h3 style="margin:0 0 16px;font-size:1rem;font-weight:600;color:var(--text);">Change Password</h3>
    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;">
      <div class="form-group">
        <label>Current Password</label>
        <input type="password" id="pf_old_password" class="form-control" placeholder="Current password">
      </div>
      <div class="form-group">
        <label>New Password</label>
        <input type="password" id="pf_new_password" class="form-control" placeholder="New password">
      </div>
      <div class="form-group">
        <label>Confirm New</label>
        <input type="password" id="pf_confirm_password" class="form-control" placeholder="Repeat new password">
      </div>
    </div>
    <div style="font-size:.78rem;color:var(--text-3);margin-top:-8px;margin-bottom:16px;">
      Leave password fields blank to keep your current password.
    </div>

    <div style="display:flex;gap:10px;justify-content:flex-end;align-items:center;">
      <span id="profileMsg" style="font-size:.85rem;"></span>
      <button class="btn btn-primary" id="saveProfileBtn">Save Changes</button>
    </div>
  </div>
</div>



<?php
require_once '../../includes/footer.php';
include_layout_footer_assets();
?>

<script>
const BASE = window.APP_BASE || '';
const AJAX = BASE + '/modules/users/ajax_users.php';

// ── Avatar upload ─────────────────────────────────────────────
const avatarInput   = document.getElementById('avatarInput');
const saveAvatarBtn = document.getElementById('saveAvatarBtn');
const avatarPreview = document.getElementById('avatarPreview');
const avatarMsg     = document.getElementById('avatarMsg');

let newAvatarFile = null;

avatarInput.addEventListener('change', e => {
  const file = e.target.files[0];
  if (!file) return;
  if (file.size > 2 * 1024 * 1024) { alert('Image must be under 2MB.'); return; }
  newAvatarFile = file;
  const reader = new FileReader();
  reader.onload = ev => {
    if (avatarPreview.tagName === 'IMG') {
      avatarPreview.src = ev.target.result;
    } else {
      // Replace the initial div with an img
      const img = document.createElement('img');
      img.id = 'avatarPreview';
      img.src = ev.target.result;
      img.style.cssText = 'width:110px;height:110px;border-radius:50%;object-fit:cover;border:3px solid var(--accent);';
      avatarPreview.replaceWith(img);
    }
    saveAvatarBtn.style.display = 'block';
  };
  reader.readAsDataURL(file);
});

saveAvatarBtn.addEventListener('click', async () => {
  if (!newAvatarFile) return;
  saveAvatarBtn.disabled = true;
  saveAvatarBtn.textContent = 'Uploading…';
  avatarMsg.textContent = '';
  const fd = new FormData();
  fd.append('action', 'upload_avatar');
  fd.append('avatar', newAvatarFile);
  try {
    const data = await csrfFetch(AJAX, fd);
    if (data.success) {
      avatarMsg.style.color = 'var(--success)';
      avatarMsg.textContent = 'Photo updated!';
      saveAvatarBtn.style.display = 'none';
      newAvatarFile = null;
    } else {
      avatarMsg.style.color = 'var(--danger)';
      avatarMsg.textContent = data.error || 'Upload failed.';
    }
  } finally {
    saveAvatarBtn.disabled = false;
    saveAvatarBtn.textContent = 'Upload Photo';
  }
});

// ── Profile save ──────────────────────────────────────────────
document.getElementById('saveProfileBtn').addEventListener('click', async () => {
  const full_name      = document.getElementById('pf_full_name').value.trim();
  const designation    = document.getElementById('pf_designation').value.trim();
  const email          = document.getElementById('pf_email').value.trim();
  const mobile         = document.getElementById('pf_mobile').value.trim();
  const old_password   = document.getElementById('pf_old_password').value;
  const new_password   = document.getElementById('pf_new_password').value;
  const confirm_password = document.getElementById('pf_confirm_password').value;

  if (!full_name) { alert('Full name is required.'); return; }
  if (new_password) {
    if (!old_password) { alert('Enter your current password to set a new one.'); return; }
    if (new_password.length < 6) { alert('New password must be at least 6 characters.'); return; }
    if (new_password !== confirm_password) { alert('New passwords do not match.'); return; }
  }

  const btn = document.getElementById('saveProfileBtn');
  const msg = document.getElementById('profileMsg');
  btn.disabled = true;
  btn.textContent = 'Saving…';
  msg.textContent = '';

  const fd = new FormData();
  fd.append('action', 'update_profile');
  fd.append('full_name', full_name);
  fd.append('designation', designation);
  fd.append('email', email);
  fd.append('mobile', mobile);
  if (new_password) {
    fd.append('old_password', old_password);
    fd.append('new_password', new_password);
  }
  try {
    const data = await csrfFetch(AJAX, fd);
    if (data.success) {
      msg.style.color = 'var(--success)';
      msg.textContent = 'Profile saved successfully!';
      // Clear password fields
      ['pf_old_password','pf_new_password','pf_confirm_password'].forEach(id => {
        document.getElementById(id).value = '';
      });
    } else {
      msg.style.color = 'var(--danger)';
      msg.textContent = data.error || 'Save failed.';
    }
  } finally {
    btn.disabled = false;
    btn.textContent = 'Save Changes';
  }
});

// Fix theme switching and mobile navigation triggers on profile view sub-routes
document.addEventListener('DOMContentLoaded', () => {
    // If you use a class or ID theme selector toggle button in your main menu:
    const themeToggleBtn = document.getElementById('themeToggle') || document.querySelector('.theme-toggle');
    if (themeToggleBtn) {
        themeToggleBtn.addEventListener('click', () => {
            const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
            const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', newTheme);
            localStorage.setItem('theme', newTheme);
        });
    }

    // Toggle Mobile Sidebar Menu Icon Listener 
    const mobileMenuBtn = document.getElementById('mobileMenuToggle') || document.querySelector('.nav-icon-mobile');
    const sidebarElement = document.querySelector('.sidebar') || document.getElementById('sidebarMenu');
    if (mobileMenuBtn && sidebarElement) {
        mobileMenuBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            sidebarElement.classList.toggle('active');
        });
    }
});
</script>
<?php include_layout_footer_close(); ?>


