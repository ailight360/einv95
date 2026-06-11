<?php
// ============================================================
//  config.php  –  Database & App Configuration
// ============================================================

// ── APP_ROOT must be defined first — used by credential loader ──
define('APP_ROOT', dirname(__DIR__));

// ── Database credentials ──────────────────────────────────────
//  Loaded from a file ABOVE public_html — unreachable from web.
//  Location: /home/rmpolybd/db_credentials.php
$_credFile = dirname(dirname(APP_ROOT)) . '/db_credentials.php';
if (is_readable($_credFile)) {
    require_once $_credFile;
} else {
    define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
    define('DB_USER', getenv('DB_USER') ?: '');
    define('DB_PASS', getenv('DB_PASS') ?: '');
    define('DB_NAME', getenv('DB_NAME') ?: '');
}
unset($_credFile);
define('DB_CHARSET', 'utf8mb4');

define('APP_NAME',    'RM ERP');
define('APP_VERSION', '1.0.0');

// ── Timezone ──────────────────────────────────────────────────
date_default_timezone_set('Asia/Dhaka'); // UTC+6



// rest of the file continues unchanged...
// ── Dynamic base path (works in any subdirectory on cPanel) ──


(function () {
    $docRoot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
    $appRoot = rtrim(APP_ROOT, '/');
    $base    = str_replace($docRoot, '', $appRoot);
    $base    = rtrim($base, '/');
    define('APP_BASE', $base);
})();

define('UPLOAD_DIR', APP_ROOT . '/uploads/logos/');
define('AVATAR_DIR', APP_ROOT . '/uploads/avatars/');
define('AVATAR_URL', APP_BASE . '/uploads/avatars/');
define('UPLOAD_URL', APP_BASE . '/uploads/logos/');

// ──────────────────────────────────────────────
//  Session hardening (must run before any output)
// ──────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.use_strict_mode', '1');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        ini_set('session.cookie_secure', '1');
    }
    // P6-4 fix: replace default 'PHPSESSID' name — reduces fingerprinting of session cookie
    session_name('ERPSESS');
    session_start();
}

// ──────────────────────────────────────────────
//  PDO Connection (singleton)
// ──────────────────────────────────────────────
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn     = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            http_response_code(500);
            // Do not leak DB credentials or full error in production
            error_log('DB connection failed: ' . $e->getMessage());
            die(json_encode(['success' => false, 'error' => 'Database connection failed.']));
        }
    }
    return $pdo;
}

// ──────────────────────────────────────────────
//  Helpers
// ──────────────────────────────────────────────
function json_response(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function sanitize(string $str): string {
    return htmlspecialchars(trim($str), ENT_QUOTES, 'UTF-8');
}

/**
 * Shared in-request cache for app_settings.
 * Using a function instead of a global keeps the global namespace clean
 * while still allowing both get_setting() and set_setting() to share state.
 */
function &_settings_cache(): array {
    static $cache = [];
    return $cache;
}

function get_setting(string $key, string $default = ''): string {
    $cache = &_settings_cache();
    if (!isset($cache[$key])) {
        $stmt = db()->prepare('SELECT key_value FROM app_settings WHERE key_name = ?');
        $stmt->execute([$key]);
        $row         = $stmt->fetch();
        $cache[$key] = $row ? $row['key_value'] : $default;
    }
    return $cache[$key];
}

function set_setting(string $key, string $value): void {
    db()->prepare('INSERT INTO app_settings (key_name, key_value) VALUES (?,?)
                   ON DUPLICATE KEY UPDATE key_value = VALUES(key_value)')
       ->execute([$key, $value]);
    // Bust the shared cache so any subsequent get_setting() call in this
    // request reads the value just written, not a stale cached result. (B7 fix)
    $cache = &_settings_cache();
    $cache[$key] = $value;
}

// ── Module toggle helpers ─────────────────────────────────────
// Default '1' = all modules on. set to '0' to disable.
function is_module_enabled(string $module): bool {
    return get_setting('module_' . $module, '1') !== '0';
}

/**
 * Returns an HTML block to show when a module is disabled.
 * Render it INSIDE the ERP layout (after include_layout_header).
 */
function module_disabled_html(string $label): string {
    $home     = APP_BASE . '/index.php';
    $settings = APP_BASE . '/modules/settings/index.php';
    $adminBtn = is_admin()
        ? '<a href="' . htmlspecialchars($settings, ENT_QUOTES) . '" class="btn btn-primary" style="text-decoration:none">Module Settings</a>'
        : '';
    return
        '<div style="display:flex;flex-direction:column;align-items:center;justify-content:center;'
        . 'min-height:340px;padding:60px 24px;text-align:center">'
        . '<div style="width:64px;height:64px;border-radius:50%;background:var(--surface-2);'
        . 'border:1px solid var(--border);display:flex;align-items:center;justify-content:center;margin-bottom:20px">'
        . '<svg viewBox="0 0 24 24" style="width:28px;height:28px;stroke:var(--text-3);fill:none;stroke-width:1.5">'
        . '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>'
        . '</svg></div>'
        . '<h3 style="font-size:18px;font-weight:600;margin:0 0 8px;color:var(--text-1)">Module Disabled</h3>'
        . '<p style="color:var(--text-2);font-size:13px;margin:0 0 28px;max-width:400px;line-height:1.65">'
        . 'The <strong>' . htmlspecialchars($label, ENT_QUOTES) . '</strong> module is not currently active. '
        . 'Ask your administrator to enable it in Module Settings.'
        . '</p>'
        . '<div style="display:flex;gap:10px;flex-wrap:wrap;justify-content:center">'
        . '<a href="' . htmlspecialchars($home, ENT_QUOTES) . '" class="btn btn-ghost" style="text-decoration:none">← Dashboard</a>'
        . $adminBtn
        . '</div></div>';
}

function get_dropdown(string $type): array {
    $stmt = db()->prepare('SELECT id, value FROM dropdown_values WHERE type = ? ORDER BY value ASC');
    $stmt->execute([$type]);
    return $stmt->fetchAll();
}

/**
 * Generate a DI-XXXXXX string from a known row ID (post-insert).
 * Pass the result of $pdo->lastInsertId() to avoid AUTO_INCREMENT races.
 *
 * Usage:
 *   $stmt->execute([...]);
 *   $newId   = (int)$pdo->lastInsertId();
 *   $invoice = make_invoice_no($newId);
 *   $pdo->prepare('UPDATE stock_out SET invoice_auto=? WHERE id=?')
 *       ->execute([$invoice, $newId]);
 */
function make_invoice_no(int $id): string {
    return 'DI-' . str_pad($id, 6, '0', STR_PAD_LEFT);
}

/**
 * @deprecated Use make_invoice_no($lastInsertId) after insert instead.
 *             Kept for backward-compatibility only; do NOT call on concurrent saves.
 */
function auto_invoice(): string {
    $stmt = db()->query("SELECT AUTO_INCREMENT FROM information_schema.TABLES
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_out'");
    $n = (int)$stmt->fetchColumn();
    if ($n < 1) {
        $fb = db()->query('SELECT COALESCE(MAX(id),0)+1 FROM stock_out');
        $n  = (int)$fb->fetchColumn();
    }
    return make_invoice_no($n);
}

// ──────────────────────────────────────────────
//  Activity Logger
// ──────────────────────────────────────────────
function log_activity(string $module, string $action, string $detail, ?int $record_id = null): void {
    try {
        $user_id   = $_SESSION['user_id']   ?? null;
        $username  = $_SESSION['username']  ?? 'system';
        $full_name = $_SESSION['full_name'] ?? $username;
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

        db()->prepare('
            INSERT INTO activity_log
                (user_id, username, full_name, module, action, detail, record_id, ip_address, created_at)
            VALUES (?,?,?,?,?,?,?,?,NOW())
        ')->execute([$user_id, $username, $full_name, $module, $action, $detail, $record_id, $ip]);
    } catch (\Throwable $e) {
        error_log('log_activity failed: ' . $e->getMessage());
    }
}

// ──────────────────────────────────────────────
//  Auth helpers
// ──────────────────────────────────────────────
if (!function_exists('current_user')) {
    function current_user(): array {
        return [
            'id'          => $_SESSION['user_id']    ?? null,
            'username'    => $_SESSION['username']   ?? '',
            'full_name'   => $_SESSION['full_name']  ?? '',
            'role'        => $_SESSION['role']        ?? 'viewer',
            'email'       => $_SESSION['email']       ?? '',
            'mobile'      => $_SESSION['mobile']      ?? '',
            'designation' => $_SESSION['designation'] ?? '',
            'avatar'      => $_SESSION['avatar']      ?? '',
        ];
    }
}

if (!function_exists('is_admin')) {
    function is_admin(): bool { return ($_SESSION['role'] ?? '') === 'admin'; }
}

if (!function_exists('is_editor')) {
    function is_editor(): bool {
        $r = $_SESSION['role'] ?? '';
        return $r === 'admin' || $r === 'editor';
    }
}

// ── PHP 7.4 polyfills ────────────────────────────────────────
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool {
        return strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with(string $haystack, string $needle): bool {
        return $needle === '' || substr($haystack, -strlen($needle)) === $needle;
    }
}

// ── Quantity formatter ────────────────────────────────────────
// Strips trailing decimal zeros: 1000.000 → 1000,  1.5 → 1.5,  0.250 → 0.25
if (!function_exists('format_qty')) {
    function format_qty($v): string {
        $f = (float)$v;
        if ($f == (int)$f) return number_format((int)$f);
        return rtrim(rtrim(number_format($f, 3, '.', ','), '0'), '.');
    }
}
