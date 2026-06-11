<?php
ob_start();
require_once '../../includes/config.php';
ob_clean();
header('Content-Type: application/json');

// Auth guard for AJAX endpoints
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthenticated']);
    exit;
}

// CLEAN-01: Use shared verify_csrf() from auth.php instead of inline CSRF copy
// CLEAN-02: Use shared can()/require_perm() instead of local _rbac_can/_rbac_deny
require_once '../../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ── Shared image helper — available to all actions ────────────
// Resize image to max 300px and re-encode as PNG to strip embedded payloads.
if (!function_exists('_resize_logo_png')) {
  function _resize_logo_png(string $src, string $dest): void {
    $info = @getimagesize($src);
    if (!$info) { copy($src, $dest); return; }
    [$w, $h, $type] = $info;
    $max = 300;
    if ($w > $max || $h > $max) {
      $scale = min($max / $w, $max / $h);
      $nw = (int)round($w * $scale);
      $nh = (int)round($h * $scale);
    } else { $nw = $w; $nh = $h; }
    $srcImg = match($type) {
      IMAGETYPE_JPEG => imagecreatefromjpeg($src),
      IMAGETYPE_PNG  => imagecreatefrompng($src),
      IMAGETYPE_GIF  => imagecreatefromgif($src),
      IMAGETYPE_WEBP => imagecreatefromwebp($src),
      default        => null,
    };
    if (!$srcImg) { copy($src, $dest); return; }
    $dst = imagecreatetruecolor($nw, $nh);
    imagealphablending($dst, false); imagesavealpha($dst, true);
    $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
    imagefill($dst, 0, 0, $transparent);
    imagecopyresampled($dst, $srcImg, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagepng($dst, $dest, 9);
    imagedestroy($srcImg); imagedestroy($dst);
  }
}

try {
  switch ($action) {

    // ── Appearance ──────────────────────────────────────────
    case 'save_appearance':
      require_perm('edit');
      $allowed_themes  = ['light', 'dark', 'auto'];
      $allowed_layouts = ['auto', 'desktop', 'tablet', 'mobile'];
      $theme   = in_array($_POST['theme'],  $allowed_themes)  ? $_POST['theme']  : 'light';
      $accent  = preg_match('/^#[0-9a-fA-F]{3,8}$/', $_POST['accent_color'] ?? '') ? $_POST['accent_color'] : '#2563eb';
      $layout  = in_array($_POST['layout'], $allowed_layouts) ? $_POST['layout'] : 'auto';
      set_setting('theme',        $theme);
      set_setting('accent_color', $accent);
      set_setting('layout',       $layout);
      json_response(['success' => true]);
      break;

    case 'set':
      // SEC-FIX-2: admin-only — arbitrary app_settings writes should not be editor-accessible
      if (!is_admin()) { json_response(['success'=>false,'error'=>'Permission denied.'], 403); }
      $key   = preg_replace('/[^a-z_]/', '', $_POST['key'] ?? '');
      $value = trim($_POST['value'] ?? '');
      if ($key) set_setting($key, $value);
      json_response(['success' => true]);
      break;

    // ── Module Manager ──────────────────────────────────────
    case 'save_modules':
      if (!is_admin()) { json_response(['success'=>false,'error'=>'Permission denied.'], 403); }
      $raw = $_POST['modules'] ?? '';
      if (!$raw) { json_response(['success'=>false,'error'=>'No module data received.']); }
      $states = json_decode($raw, true);
      if (!is_array($states)) { json_response(['success'=>false,'error'=>'Invalid module data.']); }

      // Allowed module keys — driven from module_map.php so adding a new module
      // here automatically enables save/read without touching this file. (B1 fix)
      $_moduleMap = require __DIR__ . '/../../includes/module_map.php';
      $allowed    = array_keys($_moduleMap);

      $saved = 0;
      foreach ($allowed as $mod) {
        if (array_key_exists($mod, $states)) {
          // Only accept '1' or '0'
          $val = ($states[$mod] === '1' || $states[$mod] === 1) ? '1' : '0';
          set_setting('module_' . $mod, $val);
          $saved++;
        }
      }

      // Only log when at least one module state was actually written (B8 fix)
      if ($saved > 0) {
        log_activity(
          'settings',
          'save_modules',
          'Module states updated (' . $saved . ' modules)',
          null
        );
      }

      json_response(['success' => true, 'saved' => $saved]);
      break;


    // ── Company Profile ──────────────────────────────────────
    case 'save_profile':
      // SEC-FIX-2: admin-only — company branding/contact details should not be editor-accessible
      if (!is_admin()) { json_response(['success'=>false,'error'=>'Permission denied.'], 403); }
      $name      = trim($_POST['company_name']   ?? '');
      $name2     = trim($_POST['company_name_2'] ?? '');
      $slogan    = trim($_POST['slogan']          ?? '');
      $slogan2   = trim($_POST['slogan_2']        ?? '');
      $address   = trim($_POST['address']         ?? '');
      $mobile    = trim($_POST['mobile']          ?? '');
      $emailRaw  = trim($_POST['email']           ?? '');
      $email     = filter_var($emailRaw, FILTER_VALIDATE_EMAIL) ? $emailRaw : '';
      $website   = trim($_POST['website']         ?? '');
      $themeColorRaw  = trim($_POST['theme_color']   ?? '#0969da');
      $themeColor     = preg_match('/^#[0-9a-fA-F]{3,8}$/', $themeColorRaw)  ? $themeColorRaw  : '#0969da';
      $themeColor2Raw = trim($_POST['theme_color_2'] ?? '#7c3aed');
      $themeColor2    = preg_match('/^#[0-9a-fA-F]{3,8}$/', $themeColor2Raw) ? $themeColor2Raw : '#7c3aed';
      $logo      = null;
      $logo2     = null;

      $allowed_ext  = ['jpg','jpeg','png','gif','webp'];
      // SEC-03: Also validate actual MIME type — not just file extension
      $allowed_mime = ['image/jpeg','image/png','image/gif','image/webp'];

      // _resize_logo_png is defined at file top level (available here)

      if (!empty($_FILES['logo']['tmp_name'])) {
        $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed_ext)) json_response(['success'=>false,'error'=>'Invalid image type'], 422);
        $mime = mime_content_type($_FILES['logo']['tmp_name']);
        if (!in_array($mime, $allowed_mime)) json_response(['success'=>false,'error'=>'Invalid image type'], 422);
        if ($_FILES['logo']['size'] > 2 * 1024 * 1024) json_response(['success'=>false,'error'=>'Image too large (max 2MB)'], 422);
        if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
        $filename = 'logo_' . time() . '_' . bin2hex(random_bytes(4)) . '.png';
        _resize_logo_png($_FILES['logo']['tmp_name'], UPLOAD_DIR . $filename);
        $logo = $filename;
      }

      if (!empty($_FILES['logo_2']['tmp_name'])) {
        $ext2 = strtolower(pathinfo($_FILES['logo_2']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext2, $allowed_ext)) json_response(['success'=>false,'error'=>'Invalid image type for logo 2'], 422);
        $mime2 = mime_content_type($_FILES['logo_2']['tmp_name']);
        if (!in_array($mime2, $allowed_mime)) json_response(['success'=>false,'error'=>'Invalid image type for logo 2'], 422);
        if ($_FILES['logo_2']['size'] > 2 * 1024 * 1024) json_response(['success'=>false,'error'=>'Logo 2 too large (max 2MB)'], 422);
        if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
        $filename2 = 'logo2_' . time() . '_' . bin2hex(random_bytes(4)) . '.png';
        _resize_logo_png($_FILES['logo_2']['tmp_name'], UPLOAD_DIR . $filename2);
        $logo2 = $filename2;
      }

      // BUG-M3 fix: static full-column UPDATE instead of dynamic $set concatenation.
      // Always read existing logo filenames from DB; override only if a new file was uploaded.
      $cur = db()->query("SELECT logo, logo_2 FROM company_profile WHERE id=1")->fetch();
      $l   = $logo  ?: ($cur['logo']   ?? '');
      $l2  = $logo2 ?: ($cur['logo_2'] ?? '');
      db()->prepare("UPDATE company_profile SET company_name=?, company_name_2=?, slogan=?, slogan_2=?, address=?, mobile=?, email=?, website=?, theme_color=?, theme_color_2=?, logo=?, logo_2=? WHERE id=1")
          ->execute([$name, $name2, $slogan, $slogan2, $address, $mobile, $email, $website, $themeColor, $themeColor2, $l, $l2]);
      log_activity('settings', 'save_profile', 'Company profile updated');
      json_response(['success' => true]);
      break;

    // ── Dropdown ─────────────────────────────────────────────
    case 'add_dropdown':
      require_perm('create');
      $valid_types = ['product','mfg','qty_uom','sources','material','supplier_product'];
      $type  = in_array($_POST['type'], $valid_types) ? $_POST['type'] : null;
      $value = trim($_POST['value'] ?? '');
      if (!$type || !$value) json_response(['success'=>false,'error'=>'Missing fields'], 422);
      $stmt = db()->prepare('INSERT INTO dropdown_values (type, value) VALUES (?,?)');
      $stmt->execute([$type, $value]);
      $newDdId = db()->lastInsertId();
      log_activity('settings', 'add_dropdown', "Dropdown '$value' (type: $type) added", (int)$newDdId);
      json_response(['success' => true, 'id' => $newDdId]);
      break;

    case 'edit_dropdown':
      require_perm('edit');
      $id    = (int)($_POST['id'] ?? 0);
      $value = trim($_POST['value'] ?? '');
      if (!$id || !$value) json_response(['success'=>false,'error'=>'Missing fields'], 422);
      db()->prepare('UPDATE dropdown_values SET value=? WHERE id=?')->execute([$value, $id]);
      log_activity('settings', 'edit_dropdown', "Dropdown #$id updated to '$value'", $id);
      json_response(['success' => true]);
      break;

    case 'delete_dropdown':
      require_perm('delete');
      $id = (int)($_POST['id'] ?? 0);
      if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'], 422);
      // Check if used
      $used = db()->prepare('SELECT COUNT(*) FROM stock_in_items WHERE product_id=? OR qty_uom_id=?');
      $used->execute([$id,$id]);
      if ($used->fetchColumn() > 0) json_response(['success'=>false,'error'=>'Value is in use by Stock In records'], 422);
      $used2 = db()->prepare('SELECT COUNT(*) FROM stock_out_items WHERE product_id=? OR qty_uom_id=?');
      $used2->execute([$id,$id]);
      if ($used2->fetchColumn() > 0) json_response(['success'=>false,'error'=>'Value is in use by Stock Out records'], 422);
      $used3 = db()->prepare('SELECT COUNT(*) FROM stock_in WHERE mfg_id=?');
      $used3->execute([$id]);
      if ($used3->fetchColumn() > 0) json_response(['success'=>false,'error'=>'Value is in use as a Manufacturer in Stock In records'], 422);
      $used4 = db()->prepare('SELECT COUNT(*) FROM resin_records WHERE source_id=?');
      $used4->execute([$id]);
      if ($used4->fetchColumn() > 0) json_response(['success'=>false,'error'=>'Value is in use as a Source in Resin records'], 422);
      db()->prepare('DELETE FROM dropdown_values WHERE id=?')->execute([$id]);
      log_activity('settings', 'delete_dropdown', "Dropdown #$id deleted", $id);
      json_response(['success' => true]);
      break;

    // ── Group Products ────────────────────────────────────────
    case 'add_group':
      require_perm('create');
      $name = trim($_POST['name'] ?? '');
      $p1   = (int)($_POST['product1_id'] ?? 0);
      $p2   = (int)($_POST['product2_id'] ?? 0);
      if (!$name || !$p1 || !$p2 || $p1 === $p2)
        json_response(['success'=>false,'error'=>'Invalid data'], 422);
      $stmt = db()->prepare('INSERT INTO group_products (name, product1_id, product2_id) VALUES (?,?,?)');
      $stmt->execute([$name, $p1, $p2]);
      $newGrpId = db()->lastInsertId();
      log_activity('settings', 'add_group', "Group product '$name' added", (int)$newGrpId);
      json_response(['success' => true, 'id' => $newGrpId]);
      break;

    case 'edit_group':
      require_perm('edit');
      $id   = (int)($_POST['id'] ?? 0);
      $name = trim($_POST['name'] ?? '');
      $p1   = (int)($_POST['product1_id'] ?? 0);
      $p2   = (int)($_POST['product2_id'] ?? 0);
      if (!$id || !$name || !$p1 || !$p2 || $p1 === $p2)
        json_response(['success'=>false,'error'=>'Invalid data'], 422);
      db()->prepare('UPDATE group_products SET name=?, product1_id=?, product2_id=? WHERE id=?')
          ->execute([$name, $p1, $p2, $id]);
      log_activity('settings', 'edit_group', "Group product #$id '$name' updated", $id);
      json_response(['success' => true]);
      break;

    case 'delete_group':
      require_perm('delete');
      $id = (int)($_POST['id'] ?? 0);
      if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'], 422);
      // Check usage in both stock_in and stock_out
      $used = db()->prepare('SELECT COUNT(*) FROM stock_in_items WHERE group_id=?');
      $used->execute([$id]);
      if ($used->fetchColumn() > 0) json_response(['success'=>false,'error'=>'Group is in use by Stock In records'], 422);
      $used2 = db()->prepare('SELECT COUNT(*) FROM stock_out_items WHERE group_id=?');
      $used2->execute([$id]);
      if ($used2->fetchColumn() > 0) json_response(['success'=>false,'error'=>'Group is in use by Stock Out records'], 422);
      db()->prepare('DELETE FROM group_products WHERE id=?')->execute([$id]);
      log_activity('settings', 'delete_group', "Group product #$id deleted", $id);
      json_response(['success' => true]);
      break;

    // ── Companies ─────────────────────────────────────────────
    case 'add_company':
      require_perm('create');
      $name    = trim($_POST['name'] ?? '');
      $mobile  = trim($_POST['mobile'] ?? '');
      $address = trim($_POST['address'] ?? '');
      $remarks = trim($_POST['remarks'] ?? '');
      if (!$name) json_response(['success'=>false,'error'=>'Name required'], 422);
      $stmt = db()->prepare('INSERT INTO companies (name, mobile, address, remarks) VALUES (?,?,?,?)');
      $stmt->execute([$name, $mobile, $address, $remarks]);
      $newCoId = db()->lastInsertId();
      log_activity('settings', 'add_company', "Company '$name' added", (int)$newCoId);
      json_response(['success' => true, 'id' => $newCoId]);
      break;

    case 'edit_company':
      require_perm('edit');
      $id      = (int)($_POST['id'] ?? 0);
      $name    = trim($_POST['name'] ?? '');
      $mobile  = trim($_POST['mobile'] ?? '');
      $address = trim($_POST['address'] ?? '');
      $remarks = trim($_POST['remarks'] ?? '');
      if (!$id || !$name) json_response(['success'=>false,'error'=>'Invalid data'], 422);
      db()->prepare('UPDATE companies SET name=?,mobile=?,address=?,remarks=? WHERE id=?')
          ->execute([$name, $mobile, $address, $remarks, $id]);
      log_activity('settings', 'edit_company', "Company #$id '$name' updated", $id);
      json_response(['success' => true]);
      break;

    case 'delete_company':
      require_perm('delete');
      $id = (int)($_POST['id'] ?? 0);
      if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'], 422);
      $used = db()->prepare('SELECT COUNT(*) FROM stock_out WHERE company_id=?');
      $used->execute([$id]);
      if ($used->fetchColumn() > 0) json_response(['success'=>false,'error'=>'Company has Stock Out records'], 422);
      $used2 = db()->prepare('SELECT COUNT(*) FROM quotations WHERE company_id=?');
      $used2->execute([$id]);
      if ($used2->fetchColumn() > 0) json_response(['success'=>false,'error'=>'Company has Quotation records'], 422);
      $used3 = db()->prepare('SELECT COUNT(*) FROM invoices WHERE company_id=?');
      $used3->execute([$id]);
      if ($used3->fetchColumn() > 0) json_response(['success'=>false,'error'=>'Company has Invoice records'], 422);
      $used4 = db()->prepare('SELECT COUNT(*) FROM work_orders WHERE company_id=?');
      $used4->execute([$id]);
      if ($used4->fetchColumn() > 0) json_response(['success'=>false,'error'=>'Company has Work Order records'], 422);
      db()->prepare('DELETE FROM companies WHERE id=?')->execute([$id]);
      log_activity('settings', 'delete_company', "Company #$id deleted", $id);
      json_response(['success' => true]);
      break;

    case 'list_companies':
      require_perm('view'); // P3-8 fix: company data should require at minimum view permission
      $rows = db()->query('SELECT * FROM companies ORDER BY name')->fetchAll();
      json_response(['success' => true, 'rows' => $rows]);
      break;

    // ── Print Pads ────────────────────────────────────────────
    case 'add_pad':
    case 'edit_pad':
      require_perm('edit');
      $padName     = trim($_POST['name']           ?? '');
      $companyName = trim($_POST['company_name']   ?? '');
      $tagline     = trim($_POST['tagline']        ?? '');
      $ftrAddress  = trim($_POST['footer_address'] ?? '');
      $ftrEmail    = trim($_POST['footer_email']   ?? '');
      $ftrMobile   = trim($_POST['footer_mobile']  ?? '');
      $ftrWebsite  = trim($_POST['footer_website'] ?? '');
      $headerH     = max(10, min(250, (int)($_POST['header_height'] ?? 28)));
      $footerH     = max(10, min(150, (int)($_POST['footer_height'] ?? 18)));
      $isDef       = ($_POST['is_default'] ?? '0') === '1' ? 1 : 0;

      if (!$padName) json_response(['success'=>false,'error'=>'Name required'], 422);

      $padUploadDir = APP_ROOT . '/uploads/pads/';
      if (!is_dir($padUploadDir)) mkdir($padUploadDir, 0755, true);

      $allowedExt = ['jpg','jpeg','png','webp'];

      if (!function_exists('upload_pad_image')) {
        function upload_pad_image(string $field, string $dir, array $allowed): ?string {
          if (empty($_FILES[$field]['tmp_name'])) return null;
          if ($_FILES[$field]['error'] !== UPLOAD_ERR_OK) return null;
          if ($_FILES[$field]['size'] > 2 * 1024 * 1024) return null;
          $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
          if (!in_array($ext, $allowed)) return null;
          // SEC-FIX-1: Validate actual MIME type — extension spoofing guard
          $allowed_mime = ['image/jpeg', 'image/png', 'image/webp'];
          $mime = mime_content_type($_FILES[$field]['tmp_name']);
          if (!in_array($mime, $allowed_mime)) return null;
          // SEC-FIX-1: Re-encode through GD to strip embedded payloads; always save as PNG
          $filename = $field . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.png';
          _resize_logo_png($_FILES[$field]['tmp_name'], $dir . $filename);
          return $filename;
        }
      }

      $logoImg = upload_pad_image('logo_img', $padUploadDir, $allowedExt);

      if ($isDef) {
        db()->query('UPDATE print_pads SET is_default=0');
      }

      if ($action === 'add_pad') {
        $maxOrder = db()->query('SELECT COALESCE(MAX(sort_order),0)+1 FROM print_pads')->fetchColumn();
        $sql = 'INSERT INTO print_pads
                  (name, company_name, tagline, footer_address, footer_email,
                   footer_mobile, footer_website, header_height, footer_height,
                   is_default, sort_order'
             . ($logoImg ? ', logo' : '')
             . ') VALUES (?,?,?,?,?,?,?,?,?,?,?'
             . ($logoImg ? ',?' : '') . ')';
        $params = [$padName, $companyName ?: null, $tagline ?: null,
                   $ftrAddress ?: null, $ftrEmail ?: null,
                   $ftrMobile ?: null, $ftrWebsite ?: null,
                   $headerH, $footerH, $isDef, $maxOrder];
        if ($logoImg) $params[] = $logoImg;
        db()->prepare($sql)->execute($params);
        json_response(['success'=>true, 'id'=>db()->lastInsertId()]);
      } else {
        $id = (int)($_POST['id'] ?? 0);
        if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'], 422);
        $sql = 'UPDATE print_pads SET
                  name=?, company_name=?, tagline=?, footer_address=?,
                  footer_email=?, footer_mobile=?, footer_website=?,
                  header_height=?, footer_height=?, is_default=?'
             . ($logoImg ? ', logo=?' : '')
             . ' WHERE id=?';
        $params = [$padName, $companyName ?: null, $tagline ?: null,
                   $ftrAddress ?: null, $ftrEmail ?: null,
                   $ftrMobile ?: null, $ftrWebsite ?: null,
                   $headerH, $footerH, $isDef];
        if ($logoImg) $params[] = $logoImg;
        $params[] = $id;
        db()->prepare($sql)->execute($params);
        json_response(['success'=>true]);
      }
      break;

    case 'set_pad_default':
      require_perm('edit');
      $id = (int)($_POST['id'] ?? 0);
      if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'], 422);
      db()->query('UPDATE print_pads SET is_default=0');
      db()->prepare('UPDATE print_pads SET is_default=1 WHERE id=?')->execute([$id]);
      json_response(['success'=>true]);
      break;

    case 'delete_pad':
      require_perm('delete');
      $id = (int)($_POST['id'] ?? 0);
      if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'], 422);
      // Remove uploaded image from disk
      $pad = db()->prepare('SELECT logo FROM print_pads WHERE id=?');
      $pad->execute([$id]);
      $pad = $pad->fetch();
      if ($pad) {
        $dir = APP_ROOT . '/uploads/pads/';
        if ($pad['logo'] && file_exists($dir . $pad['logo'])) unlink($dir . $pad['logo']);
      }
      db()->prepare('DELETE FROM print_pads WHERE id=?')->execute([$id]);
      json_response(['success'=>true]);
      break;

    case 'list_pads':
      require_perm('view'); // P3-9 fix: print pad config requires minimum view permission
      $rows = db()->query('SELECT * FROM print_pads ORDER BY sort_order ASC, id ASC')->fetchAll();
      json_response(['success'=>true, 'rows'=>$rows]);
      break;

    // ── Cache Clear (admin only) ────────────────────────────
    case 'clear_cache':
      if (!is_admin()) {
        http_response_code(403);
        json_response(['success'=>false,'error'=>'Admin only']);
        break;
      }
      // Flush PHP OpCache if available
      if (function_exists('opcache_reset')) {
        opcache_reset();
      }
      // Clear any application-level settings cache by resetting the session cache
      if (isset($_SESSION['settings_cache'])) {
        unset($_SESSION['settings_cache']);
      }
      // Re-fetch settings to warm cache
      log_activity('settings', 'clear_cache', 'System cache cleared by admin');
      json_response(['success'=>true, 'message'=>'Server cache cleared successfully']);
      break;

        /* ── Expense Categories ──────────────────────────────── */
        case 'expense_cat_list': {
            $rows = db()->query('SELECT id, name, sort_order FROM expense_categories ORDER BY sort_order, name')->fetchAll();
            json_response(['success' => true, 'rows' => $rows]);
            break;
        }

        case 'expense_cat_save': {
            if (!is_admin()) require_perm('admin');
            $id   = (int)($_POST['id']          ?? 0);
            $name = trim($_POST['name']           ?? '');
            $sort = (int)($_POST['sort_order']    ?? 0);
            if (!$name) json_response(['success' => false, 'error' => 'Name required'], 422);
            if ($id) {
                db()->prepare('UPDATE expense_categories SET name=?, sort_order=? WHERE id=?')
                    ->execute([$name, $sort, $id]);
            } else {
                db()->prepare('INSERT INTO expense_categories (name, sort_order) VALUES (?,?)')
                    ->execute([$name, $sort]);
                $id = (int)db()->lastInsertId();
            }
            log_activity('settings', 'expense_cat_save', "Expense category: {$name}", $id);
            json_response(['success' => true, 'id' => $id]);
            break;
        }

        case 'expense_cat_delete': {
            if (!is_admin()) require_perm('admin');
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) json_response(['success' => false, 'error' => 'ID required'], 422);
            // Guard: cannot delete if expenses reference this category
            $used = db()->prepare('SELECT COUNT(*) FROM expenses WHERE category_id=?');
            $used->execute([$id]);
            if ((int)$used->fetchColumn() > 0) {
                json_response(['success' => false, 'error' => 'Cannot delete: expenses are using this category'], 409);
            }
            $row = db()->prepare('SELECT name FROM expense_categories WHERE id=?');
            $row->execute([$id]);
            $name = $row->fetchColumn();
            db()->prepare('DELETE FROM expense_categories WHERE id=?')->execute([$id]);
            log_activity('settings', 'expense_cat_delete', "Expense category deleted: {$name}", $id);
            json_response(['success' => true]);
            break;
        }

    default:
      json_response(['success' => false, 'error' => 'Unknown action'], 400);
  }
} catch (\Throwable $e) {
  error_log('ajax_settings error: ' . $e->getMessage());
  json_response(['success' => false, 'error' => 'Server error. Please try again.'], 500);
}
