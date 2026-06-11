<?php
require_once 'includes/config.php';

// If already logged in, redirect to dashboard
if (!empty($_SESSION['user_id'])) {
    header('Location: ' . APP_BASE . '/index.php');
    exit;
}

$error = '';

// Generate CSRF token for the login form
if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token before doing anything else
    $submittedToken = $_POST['login_csrf'] ?? '';
    if (empty($submittedToken) || !hash_equals($_SESSION['login_csrf'], $submittedToken)) {
        $error = 'Invalid request. Please try again.';
    }

    if (empty($error)) {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $ip       = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

    if ($username === '' || $password === '') {
        $error = 'Please enter username and password.';
    } else {
        // SEC-01: Rate-limit by IP — max 5 failed attempts per 15 minutes
        $attStmt = db()->prepare(
            'SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND attempted_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)'
        );
        $attStmt->execute([$ip]);
        if ((int)$attStmt->fetchColumn() >= 5) {
            $error = 'Too many failed login attempts. Please wait 15 minutes and try again.';
        }
    }

    if (empty($error)) {
        $stmt = db()->prepare('SELECT id, username, password_hash, full_name, role, email, mobile, designation, avatar, is_active FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            if (!$user['is_active']) {
                $error = 'Your account has been deactivated. Contact an administrator.';
            } else {
            // SEC-01: Clear failed attempts for this IP on successful login
            db()->prepare('DELETE FROM login_attempts WHERE ip_address = ?')->execute([$ip]);
            session_regenerate_id(true);
            $_SESSION['user_id']     = $user['id'];
            $_SESSION['username']    = $user['username'];
            $_SESSION['full_name']   = $user['full_name'];
            $_SESSION['role']        = $user['role'];
            $_SESSION['email']       = $user['email'] ?? '';
            $_SESSION['mobile']      = $user['mobile'] ?? '';
            $_SESSION['designation'] = $user['designation'] ?? '';
            $_SESSION['avatar']      = $user['avatar'] ?? '';
            $_SESSION['is_active']   = $user['is_active'];

            // Safe redirect: only allow relative paths on this app (prevent open redirect)
            $redirect = $_GET['redirect'] ?? '';
            $base = ltrim(APP_BASE, '/');
            $path = ltrim($redirect, '/');
            // Reject: empty, non-root-relative, external URLs (http/https), protocol-relative (//),
            // or paths not under APP_BASE. The !str_starts_with('/', ...) guard blocks
            // javascript:/data: URIs when APP_BASE is '' (root deployment). SEC-FIX-3
            if ($redirect === ''
                || !str_starts_with($redirect, '/')
                || preg_match('#^https?://#i', $redirect)
                || str_starts_with($redirect, '//')
                || ($base !== '' && !str_starts_with($path, $base . '/') && $path !== $base)
            ) {
                $redirect = APP_BASE . '/index.php';
            }
            log_activity('auth', 'login', "User '{$user['username']}' logged in", $user['id']);
            header('Location: ' . $redirect);
            exit;
            } // end is_active check
        } else {
            // SEC-01: Log failed attempt
            db()->prepare('INSERT INTO login_attempts (ip_address, username, attempted_at) VALUES (?,?,NOW())')->execute([$ip, $username]);
            $error = 'Invalid username or password.';
        }
    }
    } // end empty($error) rate-limit check
} // end POST check

// Try to get app name / logo from DB (graceful fallback if DB not yet set up)
$appName = APP_NAME;
$logo    = '';
try {
    $profile = db()->query('SELECT company_name, logo FROM company_profile WHERE id=1')->fetch();
    if ($profile) {
        $appName = $profile['company_name'] ?: APP_NAME;
        if (!empty($profile['logo'])) {
            $logo = UPLOAD_URL . htmlspecialchars($profile['logo'], ENT_QUOTES, 'UTF-8');
        }
    }
} catch (Exception $e) { /* ignore – DB may not be set up yet */ }
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title>Login — <?= sanitize($appName) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@300;400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/app.css">
<link rel="stylesheet" href="assets/css/icons.css">
<link rel="shortcut icon" href="favicon.ico" type="image/x-icon">
<link rel="icon" type="image/x-icon"        href="favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="assets/icons/favicon-32.png">
<link rel="icon" type="image/png" sizes="16x16" href="assets/icons/favicon-16.png">
<link rel="apple-touch-icon" href="assets/icons/icon-192.png">
<link rel="manifest" href="manifest.json">
<link rel="stylesheet" href="assets/css/login.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-card">
    <div class="login-brand">
      <?php if ($logo): ?>
        <img src="<?= $logo ?>" alt="Logo" class="login-logo">
      <?php else: ?>
        <div class="login-icon"><span>E</span></div>
      <?php endif; ?>
      <h1><?= sanitize($appName) ?></h1>
      <p>Inventory ERP Login</p>
    </div>

    <?php if ($error): ?>
      <div class="login-error"><?= sanitize($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="">
      <input type="hidden" name="login_csrf" value="<?= htmlspecialchars($_SESSION['login_csrf'], ENT_QUOTES, 'UTF-8') ?>">
      <div class="form-group">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" autocomplete="username"
               value="<?= sanitize($_POST['username'] ?? '') ?>" required autofocus>
      </div>
      <div class="form-group">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" autocomplete="current-password" required>
      </div>
      <button type="submit" class="login-btn">Sign In</button>
    </form>
  </div>
  <div class="login-footer"><?= sanitize($appName) ?> &copy; <?= date('Y') ?></div>
</div>
</body>
</html>
