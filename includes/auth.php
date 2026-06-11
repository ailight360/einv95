<?php
// includes/auth.php
// Include this AFTER config.php on every protected page.

// ── CSRF token: generated once per session ────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Verify CSRF token on any state-changing (POST) request.
 * Checks POST body field first, then X-CSRF-Token header.
 * Exits with 403 JSON on failure.
 */
if (!function_exists('verify_csrf')) {
    function verify_csrf(): void {
        // 1. POST body (application/x-www-form-urlencoded or multipart)
        $token = $_POST['csrf_token'] ?? '';

        // 2. Custom header (sent by apiPost / csrfFetch in app.js)
        if (empty($token)) {
            $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        }

        // 3. Final fallback for edge-case servers
        if (empty($token) && function_exists('getallheaders')) {
            $h     = getallheaders();
            $token = $h['X-CSRF-Token'] ?? $h['x-csrf-token'] ?? $h['X-Csrf-Token'] ?? '';
        }

        if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'CSRF validation failed.']);
            exit;
        }
    }
}

// ── Redirect unauthenticated users ───────────────────────────
if (empty($_SESSION['user_id'])) {
    $redirect = urlencode($_SERVER['REQUEST_URI'] ?? '');
    header('Location: ' . APP_BASE . '/login.php' . ($redirect ? '?redirect=' . $redirect : ''));
    exit;
}

// ── Block inactive users ──────────────────────────────────────
if (isset($_SESSION['is_active']) && !$_SESSION['is_active']) {
    session_destroy();
    header('Location: ' . APP_BASE . '/login.php?err=inactive');
    exit;
}

// ── Role helpers ──────────────────────────────────────────────
if (!function_exists('current_role')) {
    function current_role(): string { return $_SESSION['role'] ?? 'viewer'; }
}

if (!function_exists('can')) {
    /**
     * Permission check.
     * admin  → everything
     * editor → create, edit, view, print  (NO delete)
     * viewer → view, print only
     */
    function can(string $perm): bool {
        $role = current_role();
        if ($role === 'admin')  return true;
        if ($role === 'editor') return in_array($perm, ['view', 'print', 'create', 'edit'], true);
        if ($role === 'viewer') return in_array($perm, ['view', 'print'], true);
        return false;
    }
}

if (!function_exists('require_perm')) {
    function require_perm(string $perm): void {
        if (!can($perm)) {
            http_response_code(403);
            $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
                   || str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')
                   || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => 'Permission denied.']);
            } else {
                include __DIR__ . '/403.php';
            }
            exit;
        }
    }
}
