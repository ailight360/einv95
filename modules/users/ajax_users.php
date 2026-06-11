<?php
// modules/users/ajax_users.php
ob_start();
require_once '../../includes/config.php';
ob_clean();
header('Content-Type: application/json');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success'=>false,'error'=>'Unauthenticated']);
    exit;
}

// CLEAN-01: Use shared verify_csrf() from auth.php instead of inline CSRF copy
require_once '../../includes/auth.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
}
$action  = $_POST['action'] ?? $_GET['action'] ?? '';
$isAdmin = ($_SESSION['role'] ?? '') === 'admin';
$myId    = (int)$_SESSION['user_id'];

try {
    switch ($action) {

        // ── Add user (admin only) ──────────────────────────────────
        case 'add_user': {
            if (!$isAdmin) { json_response(['success'=>false,'error'=>'Permission denied.'],403); }
            $username    = trim($_POST['username'] ?? '');
            $full_name   = trim($_POST['full_name'] ?? '');
            $role        = $_POST['role'] ?? 'viewer';
            $password    = $_POST['password'] ?? '';
            $email       = trim($_POST['email'] ?? '');
            $mobile      = trim($_POST['mobile'] ?? '');
            $designation = trim($_POST['designation'] ?? '');

            if (!$username || !$full_name || !$password)
                json_response(['success'=>false,'error'=>'Username, full name and password are required.'],400);
            if (!in_array($role,['admin','editor','viewer']))
                json_response(['success'=>false,'error'=>'Invalid role.'],400);
            if (strlen($password) < 6)
                json_response(['success'=>false,'error'=>'Password must be at least 6 characters.'],400);

            $ck = db()->prepare('SELECT id FROM users WHERE username=?');
            $ck->execute([$username]);
            if ($ck->fetch()) json_response(['success'=>false,'error'=>'Username already exists.'],400);

            $hash = password_hash($password, PASSWORD_BCRYPT);
            db()->prepare('INSERT INTO users (username,password_hash,full_name,role,email,mobile,designation,is_active,created_by)
                           VALUES (?,?,?,?,?,?,?,1,?)')
               ->execute([$username,$hash,$full_name,$role,$email,$mobile,$designation,$myId]);

            log_activity('users','create',"User '{$username}' ({$role}) created");
            json_response(['success'=>true]);
            break;
        }

        // ── Update user (admin only) ───────────────────────────────
        case 'update_user': {
            if (!$isAdmin) { json_response(['success'=>false,'error'=>'Permission denied.'],403); }
            $id          = (int)($_POST['id'] ?? 0);
            $full_name   = trim($_POST['full_name'] ?? '');
            $role        = $_POST['role'] ?? '';
            $password    = $_POST['password'] ?? '';
            $email       = trim($_POST['email'] ?? '');
            $mobile      = trim($_POST['mobile'] ?? '');
            $designation = trim($_POST['designation'] ?? '');

            if (!$id || !$full_name || !in_array($role,['admin','editor','viewer']))
                json_response(['success'=>false,'error'=>'Invalid data.'],400);

            // Keep at least one admin
            if ($role !== 'admin') {
                $st = db()->prepare('SELECT COUNT(*) FROM users WHERE role=\'admin\' AND id!=?');
                $st->execute([$id]);
                if ((int)$st->fetchColumn() === 0)
                    json_response(['success'=>false,'error'=>'Cannot change role — at least one admin must remain.'],400);
            }

            if ($password) {
                if (strlen($password)<6) json_response(['success'=>false,'error'=>'Password must be at least 6 characters.'],400);
                $hash = password_hash($password, PASSWORD_BCRYPT);
                db()->prepare('UPDATE users SET full_name=?,role=?,email=?,mobile=?,designation=?,password_hash=? WHERE id=?')
                   ->execute([$full_name,$role,$email,$mobile,$designation,$hash,$id]);
            } else {
                db()->prepare('UPDATE users SET full_name=?,role=?,email=?,mobile=?,designation=? WHERE id=?')
                   ->execute([$full_name,$role,$email,$mobile,$designation,$id]);
            }
            log_activity('users','update',"User #{$id} updated");
            json_response(['success'=>true]);
            break;
        }

        // ── Toggle active (admin only) ─────────────────────────────
        case 'toggle_user': {
            if (!$isAdmin) { json_response(['success'=>false,'error'=>'Permission denied.'],403); }
            $id        = (int)($_POST['id'] ?? 0);
            $is_active = (int)($_POST['is_active'] ?? 0);
            if (!$id) json_response(['success'=>false,'error'=>'Invalid ID.'],400);
            // P7G-1: prevent admin accidentally deactivating their own account
            if (!$is_active && $id === $myId)
                json_response(['success'=>false,'error'=>'You cannot deactivate your own account.'],400);

            if (!$is_active) {
                $st = db()->prepare('SELECT role FROM users WHERE id=?');
                $st->execute([$id]);
                $u = $st->fetch();
                if ($u && $u['role']==='admin') {
                    $st2 = db()->query('SELECT COUNT(*) FROM users WHERE role=\'admin\' AND is_active=1');
                    if ((int)$st2->fetchColumn()<=1)
                        json_response(['success'=>false,'error'=>'Cannot deactivate the last active admin.'],400);
                }
            }
            db()->prepare('UPDATE users SET is_active=? WHERE id=?')->execute([$is_active?1:0,$id]);
            log_activity('users',$is_active?'activate':'deactivate',"User #{$id} ".($is_active?'activated':'deactivated'));
            json_response(['success'=>true]);
            break;
        }

        // ── Delete user (admin only) ───────────────────────────────
        case 'delete_user': {
            if (!$isAdmin) { json_response(['success'=>false,'error'=>'Permission denied.'],403); }
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) json_response(['success'=>false,'error'=>'Invalid ID.'],400);
            if ($id === $myId) json_response(['success'=>false,'error'=>'You cannot delete your own account.'],400);

            $st = db()->prepare('SELECT role FROM users WHERE id=?');
            $st->execute([$id]);
            $u = $st->fetch();
            if ($u && $u['role']==='admin') {
                $st2 = db()->query('SELECT COUNT(*) FROM users WHERE role=\'admin\'');
                if ((int)$st2->fetchColumn()<=1)
                    json_response(['success'=>false,'error'=>'Cannot delete the last admin account.'],400);
            }
            db()->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
            log_activity('users','delete',"User #{$id} deleted");
            json_response(['success'=>true]);
            break;
        }

        // ── Update own profile (any logged-in user) ────────────────
        case 'update_profile': {
            $full_name      = trim($_POST['full_name'] ?? '');
            $designation    = trim($_POST['designation'] ?? '');
            $email          = trim($_POST['email'] ?? '');
            $mobile         = trim($_POST['mobile'] ?? '');
            $old_password   = $_POST['old_password'] ?? '';
            $new_password   = $_POST['new_password'] ?? '';

            if (!$full_name) json_response(['success'=>false,'error'=>'Full name is required.'],400);

            if ($new_password) {
                if (strlen($new_password)<6) json_response(['success'=>false,'error'=>'New password must be at least 6 characters.'],400);
                // Verify old password
                $st = db()->prepare('SELECT password_hash FROM users WHERE id=?');
                $st->execute([$myId]);
                $u = $st->fetch();
                if (!$u || !password_verify($old_password, $u['password_hash']))
                    json_response(['success'=>false,'error'=>'Current password is incorrect.'],400);
                $hash = password_hash($new_password, PASSWORD_BCRYPT);
                db()->prepare('UPDATE users SET full_name=?,designation=?,email=?,mobile=?,password_hash=? WHERE id=?')
                   ->execute([$full_name,$designation,$email,$mobile,$hash,$myId]);
            } else {
                db()->prepare('UPDATE users SET full_name=?,designation=?,email=?,mobile=? WHERE id=?')
                   ->execute([$full_name,$designation,$email,$mobile,$myId]);
            }

            // Refresh session
            $_SESSION['full_name']   = $full_name;
            $_SESSION['designation'] = $designation;
            $_SESSION['email']       = $email;
            $_SESSION['mobile']      = $mobile;

            log_activity('users','update_profile',"User #{$myId} updated own profile");
            json_response(['success'=>true]);
            break;
        }

        // ── Upload avatar (any logged-in user) ─────────────────────
        case 'upload_avatar': {
            if (empty($_FILES['avatar'])) json_response(['success'=>false,'error'=>'No file uploaded.'],400);
            $file  = $_FILES['avatar'];
            $types = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
            $mime  = mime_content_type($file['tmp_name']);
            if (!isset($types[$mime])) json_response(['success'=>false,'error'=>'Only JPG, PNG, or WEBP images allowed.'],400);
            if ($file['size'] > 2*1024*1024) json_response(['success'=>false,'error'=>'Image must be under 2MB.'],400);

            // Ensure directory exists
            $dir = APP_ROOT . '/uploads/avatars/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);

            // Delete old avatar
            $st = db()->prepare('SELECT avatar FROM users WHERE id=?');
            $st->execute([$myId]);
            $old = $st->fetchColumn();
            if ($old && file_exists($dir.$old)) @unlink($dir.$old);

            $fname = 'avatar_' . $myId . '_' . bin2hex(random_bytes(4)) . '.' . $types[$mime];
            if (!move_uploaded_file($file['tmp_name'], $dir.$fname))
                json_response(['success'=>false,'error'=>'Failed to save file.'],500);

            db()->prepare('UPDATE users SET avatar=? WHERE id=?')->execute([$fname,$myId]);
            $_SESSION['avatar'] = $fname;
            log_activity('users','avatar',"User #{$myId} updated avatar");
            json_response(['success'=>true,'avatar'=>AVATAR_URL.$fname]);
            break;
        }

        default:
            json_response(['success'=>false,'error'=>'Unknown action.'],400);
    }
} catch (Throwable $e) {
    error_log('ajax_users error: ' . $e->getMessage());
    json_response(['success'=>false,'error'=>'Server error. Please try again.'],500);
}
