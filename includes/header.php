<?php
// includes/header.php  –  Called at the top of every page
// Usage: include_layout_header('Page Title', 'module-key');
// Optionally set $breadcrumb_group and $breadcrumb_page before calling.

function include_layout_header(string $title = '', string $active = ''): void {
    require_once __DIR__ . '/config.php';
    require_once __DIR__ . '/auth.php';

    $theme   = get_setting('theme', 'light');
    $accent  = get_setting('accent_color', '#2563eb');
    $layout  = get_setting('layout', 'auto');
    $profile = db()->query('SELECT * FROM company_profile WHERE id=1')->fetch();
    $appName = $profile['company_name'] ?? APP_NAME;

    $logo = '';
    if (!empty($profile['logo'])) {
        $logo = UPLOAD_URL . htmlspecialchars($profile['logo'], ENT_QUOTES, 'UTF-8');
    }

    $base = APP_BASE; // e.g. '' or '/erp'

    // ── Module enabled states — driven from module_map.php ───────────────
    $_mod = [];
    $_moduleMap = require __DIR__ . '/module_map.php';
    foreach (array_keys($_moduleMap) as $_mk) {
        $_mod[$_mk] = (get_setting('module_' . $_mk, '1') !== '0');
    }

    // Compute relative depth from APP_ROOT for asset loading
    $scriptFs  = rtrim(str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME']), '/');
    $appRootFs = rtrim(str_replace('\\', '/', APP_ROOT), '/');
    $scriptDir = dirname($scriptFs);
    $relDepth  = 0;
    $tmp = $scriptDir;
    while (strlen($tmp) > strlen($appRootFs) && $relDepth < 10) {
        $tmp = dirname($tmp);
        $relDepth++;
    }
    $assetBase = str_repeat('../', $relDepth);

    // ── Breadcrumb — pages set $breadcrumb_group / $breadcrumb_page ──────
    // We reach back one scope level to pick them up if set.
    $bc_group = $GLOBALS['breadcrumb_group'] ?? '';
    $bc_page  = $GLOBALS['breadcrumb_page']  ?? '';

    // ── Group visibility helpers ──────────────────────────────────────────
    $hasInventory   = $_mod['inventory'] || $_mod['resin'] || $_mod['material'];
    $hasStockTx     = $_mod['stock_in']  || $_mod['stock_out'] || $_mod['work_order'];
    $hasSales       = $_mod['quotation'] || $_mod['billing']  || $_mod['billing_stmt'];
    $hasPurchases   = isset($_mod['supplier_ledger']) && $_mod['supplier_ledger'];
    $hasFinance     = $_mod['expense']   || $_mod['coa'];
    $hasHR          = $_mod['salary'];
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= $theme ?>" data-layout="<?= $layout ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title><?= sanitize($title ?: $appName) ?> — <?= sanitize($appName) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@300;400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= $assetBase ?>assets/css/app.css?v=<?= filemtime(__DIR__ . '/../assets/css/app.css') ?>">
<link rel="stylesheet" href="<?= $assetBase ?>assets/css/pages.css?v=<?= filemtime(__DIR__ . '/../assets/css/pages.css') ?>">
<link rel="stylesheet" href="<?= $assetBase ?>assets/css/icons.css?v=<?= filemtime(__DIR__ . '/../assets/css/icons.css') ?>">

<style>:root { --accent: <?= htmlspecialchars($accent, ENT_QUOTES) ?> }</style>
<script>window.APP_BASE = <?= json_encode($base) ?>; window.APP_ROLE = <?= json_encode($_SESSION['role'] ?? 'viewer') ?>; window.CSRF_TOKEN = <?= json_encode($_SESSION['csrf_token'] ?? '') ?>;</script>

<link rel="manifest" href="<?= $assetBase ?>manifest.json">
<meta name="theme-color" content="#111418">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="<?= sanitize($appName) ?>">
<link rel="shortcut icon" href="<?= $assetBase ?>favicon.ico" type="image/x-icon">
<link rel="icon" type="image/x-icon"         href="<?= $assetBase ?>favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="<?= $assetBase ?>assets/icons/favicon-32.png">
<link rel="icon" type="image/png" sizes="16x16" href="<?= $assetBase ?>assets/icons/favicon-16.png">
<link rel="apple-touch-icon"               href="<?= $assetBase ?>assets/icons/icon-192.png">
<link rel="apple-touch-icon" sizes="152x152" href="<?= $assetBase ?>assets/icons/icon-152.png">
<link rel="apple-touch-icon" sizes="192x192" href="<?= $assetBase ?>assets/icons/icon-192.png">
<link rel="icon" type="image/png" sizes="192x192" href="<?= $assetBase ?>assets/icons/icon-192.png">
<link rel="icon" type="image/png" sizes="96x96"   href="<?= $assetBase ?>assets/icons/icon-96.png">
</head>
<body class="role-<?= htmlspecialchars($_SESSION['role'] ?? 'viewer', ENT_QUOTES) ?>">

<div class="erp-shell">

<nav class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <?php if ($logo): ?>
      <img src="<?= $logo ?>" alt="Logo" class="brand-logo">
    <?php else: ?>
      <div class="brand-icon"><span>E</span></div>
    <?php endif; ?>
    <span class="brand-name"><?= sanitize($appName) ?></span>
  </div>
<ul class="nav-list">

  <!-- ── DASHBOARD ─────────────────────────────────── -->
  <li class="nav-item <?= $active === 'dashboard' ? 'active' : '' ?>">
    <a href="<?= $base ?>/index.php">
      <svg class="icon icon-home icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-home"></use></svg>
      <span>Dashboard</span>
    </a>
  </li>

  <!-- ── INVENTORY ─────────────────────────────────── -->
  <?php if ($hasInventory): ?>
  <li class="nav-group" id="navgroup-inventory">
    <div class="nav-group-toggle" onclick="toggleNavGroup(this)">
      <svg class="icon icon-sw-16" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-box"></use></svg>
      <span class="group-label">Inventory</span>
      <svg class="icon nav-chevron" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-chevron-down"></use></svg>
    </div>
    <ul class="nav-group-items">

    <?php if ($_mod['inventory']): ?>
    <li class="nav-item <?= str_starts_with($active,'inventory') ? 'active' : '' ?>">
      <a href="<?= $base ?>/modules/inventory/index.php">
        <svg class="icon icon-box icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-box"></use></svg>
        <span>Stock Overview</span>
      </a>
    </li>
    <?php endif; ?>

    <?php if ($_mod['material']): ?>
    <li class="nav-item <?= str_starts_with($active,'material') ? 'active' : '' ?>">
      <a href="<?= $base ?>/modules/material/index.php">
        <svg class="icon icon-grid icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-grid"></use></svg>
        <span>Material</span>
      </a>
    </li>
    <?php endif; ?>

    <?php if ($_mod['resin']): ?>
    <li class="nav-item <?= str_starts_with($active,'resin') ? 'active' : '' ?>">
      <a href="<?= $base ?>/modules/resin/index.php">
        <svg class="icon icon-flask icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-flask"></use></svg>
        <span>Resin</span>
      </a>
    </li>
    <?php endif; ?>

    </ul>
  </li>
  <?php endif; ?>

  <!-- ── STOCK TRANSACTIONS ─────────────────────────── -->
  <?php if ($hasStockTx): ?>
  <li class="nav-group" id="navgroup-stock">
    <div class="nav-group-toggle" onclick="toggleNavGroup(this)">
      <svg class="icon icon-sw-16" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-arrow-up-down"></use></svg>
      <span class="group-label">Stock Transactions</span>
      <svg class="icon nav-chevron" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-chevron-down"></use></svg>
    </div>
    <ul class="nav-group-items">

    <?php if ($_mod['stock_in']): ?>
    <li class="nav-item <?= str_starts_with($active,'stock_in') ? 'active' : '' ?>">
      <a href="<?= $base ?>/modules/stock_in/index.php">
        <svg class="icon icon-align-top icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-align-top"></use></svg>
        <span>Goods Received</span>
      </a>
    </li>
    <?php endif; ?>

    <?php if ($_mod['stock_out']): ?>
    <li class="nav-item <?= str_starts_with($active,'stock_out') ? 'active' : '' ?>">
      <a href="<?= $base ?>/modules/stock_out/index.php">
        <svg class="icon icon-align-bottom icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-align-bottom"></use></svg>
        <span>Delivery Challans</span>
      </a>
    </li>
    <?php endif; ?>

    <?php if ($_mod['work_order']): ?>
    <li class="nav-item <?= str_starts_with($active,'work_order') ? 'active' : '' ?>">
      <a href="<?= $base ?>/modules/work_order/index.php">
        <svg class="icon icon-note icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-note"></use></svg>
        <span>Work Orders</span>
      </a>
    </li>
    <?php endif; ?>

    </ul>
  </li>
  <?php endif; ?>

  <!-- ── SALES ─────────────────────────────────────── -->
  <?php if ($hasSales): ?>
  <li class="nav-group" id="navgroup-sales">
    <div class="nav-group-toggle" onclick="toggleNavGroup(this)">
      <svg class="icon icon-sw-16" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-credit-card"></use></svg>
      <span class="group-label">Sales</span>
      <svg class="icon nav-chevron" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-chevron-down"></use></svg>
    </div>
    <ul class="nav-group-items">

    <?php if ($_mod['quotation']): ?>
    <li class="nav-item <?= str_starts_with($active,'quotation') ? 'active' : '' ?>">
      <a href="<?= $base ?>/modules/quotation/index.php">
        <svg class="icon icon-file-lines icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-file-lines"></use></svg>
        <span>Quotations</span>
      </a>
    </li>
    <?php endif; ?>

    <?php if ($_mod['billing']): ?>
    <li class="nav-item <?= ($active === 'billing') ? 'active' : '' ?>">
      <a href="<?= $base ?>/modules/billing/index.php">
        <svg class="icon icon-credit-card icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-credit-card"></use></svg>
        <span>Sales Invoices</span>
      </a>
    </li>
    <?php endif; ?>

    <?php if ($_mod['billing_stmt']): ?>
    <li class="nav-item <?= $active === 'billing_stmt' ? 'active' : '' ?>">
      <a href="<?= $base ?>/modules/billing/statement.php">
        <svg class="icon icon-list icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-list"></use></svg>
        <span>Party Ledger</span>
      </a>
    </li>
    <?php endif; ?>

    </ul>
  </li>
  <?php endif; ?>

  <!-- ── PURCHASES ─────────────────────────────────── -->
  <?php if ($hasPurchases): ?>
  <li class="nav-group" id="navgroup-purchases">
    <div class="nav-group-toggle" onclick="toggleNavGroup(this)">
      <svg class="icon icon-sw-16" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-truck"></use></svg>
      <span class="group-label">Purchases</span>
      <svg class="icon nav-chevron" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-chevron-down"></use></svg>
    </div>
    <ul class="nav-group-items">
      <li class="nav-item <?= str_starts_with($active,'supplier_ledger') ? 'active' : '' ?>">
        <a href="<?= $base ?>/modules/supplier_ledger/index.php">
          <svg class="icon icon-truck icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-truck"></use></svg>
          <span>Supplier Ledger</span>
        </a>
      </li>
    </ul>
  </li>
  <?php endif; ?>

  <!-- ── FINANCE ────────────────────────────────────── -->
  <?php if ($hasFinance): ?>
  <li class="nav-group" id="navgroup-finance">
    <div class="nav-group-toggle" onclick="toggleNavGroup(this)">
      <svg class="icon icon-sw-16" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-receipt"></use></svg>
      <span class="group-label">Finance</span>
      <svg class="icon nav-chevron" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-chevron-down"></use></svg>
    </div>
    <ul class="nav-group-items">

    <?php if ($_mod['expense']): ?>
    <li class="nav-item <?= str_starts_with($active,'expense') ? 'active' : '' ?>">
      <a href="<?= $base ?>/modules/expense/index.php">
        <svg class="icon icon-receipt icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-receipt"></use></svg>
        <span>Expenses</span>
      </a>
    </li>
    <?php endif; ?>

    <?php if ($_mod['coa']): ?>
    <li class="nav-item <?= str_starts_with($active,'coa') ? 'active' : '' ?>">
      <a href="<?= $base ?>/modules/coa/index.php">
        <svg class="icon icon-clipboard-check icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-clipboard-check"></use></svg>
        <span>COA</span>
      </a>
    </li>
    <?php endif; ?>

    </ul>
  </li>
  <?php endif; ?>

  <!-- ── HUMAN RESOURCES ───────────────────────────── -->
  <?php if ($hasHR): ?>
  <li class="nav-group" id="navgroup-hr">
    <div class="nav-group-toggle" onclick="toggleNavGroup(this)">
      <svg class="icon icon-sw-16" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-users"></use></svg>
      <span class="group-label">Human Resources</span>
      <svg class="icon nav-chevron" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-chevron-down"></use></svg>
    </div>
    <ul class="nav-group-items">

    <li class="nav-item <?= $active === 'salary_employees' ? 'active' : '' ?>">
      <a href="<?= $base ?>/modules/salary/employees.php">
        <svg class="icon icon-users icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-users"></use></svg>
        <span>Employees</span>
      </a>
    </li>

    <li class="nav-item <?= $active === 'salary_monthly' ? 'active' : '' ?>">
      <a href="<?= $base ?>/modules/salary/monthly.php">
        <svg class="icon icon-calendar icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-calendar"></use></svg>
        <span>Monthly Salary</span>
      </a>
    </li>

    <li class="nav-item <?= $active === 'salary_advance' ? 'active' : '' ?>">
      <a href="<?= $base ?>/modules/salary/advance.php">
        <svg class="icon icon-credit-card icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-credit-card"></use></svg>
        <span>Salary Advances</span>
      </a>
    </li>

    </ul>
  </li>
  <?php endif; ?>

  <!-- ── SYSTEM ─────────────────────────────────────── -->
  <li class="nav-group" id="navgroup-system">
    <div class="nav-group-toggle" onclick="toggleNavGroup(this)">
      <svg class="icon icon-sw-16" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-settings"></use></svg>
      <span class="group-label">System</span>
      <svg class="icon nav-chevron" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-chevron-down"></use></svg>
    </div>
    <ul class="nav-group-items">

    <?php if (is_admin()): ?>
    <li class="nav-item <?= (str_starts_with($active,'users') || $active === 'profile') ? 'active' : '' ?>">
      <a href="<?= $base ?>/modules/users/index.php">
        <svg class="icon icon-users icon-sw-16" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-users"></use></svg>
        <span>Users</span>
      </a>
    </li>
    <?php endif; ?>

    <li class="nav-item <?= str_starts_with($active,'settings') ? 'active' : '' ?>">
      <a href="<?= $base ?>/modules/settings/index.php">
        <svg class="icon icon-settings icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-settings"></use></svg>
        <span>Settings</span>
      </a>
    </li>

    <?php if (is_admin() && $_mod['activity_log']): ?>
    <li class="nav-item <?= str_starts_with($active,'activity_log') ? 'active' : '' ?>">
      <a href="<?= $base ?>/modules/activity_log/index.php">
        <svg class="icon icon-file-text icon-sw-16" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-file-text"></use></svg>
        <span>Audit Log</span>
      </a>
    </li>
    <?php endif; ?>

    </ul>
  </li>

</ul>
  <button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle sidebar">
    <svg class="icon icon-menu icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-menu"></use></svg>
  </button>
</nav>

<div class="main-wrap">
  <header class="topbar">
    <button class="topbar-menu-btn" id="menuBtn" aria-label="Toggle menu">
      <span class="ham-bar"></span>
      <span class="ham-bar"></span>
      <span class="ham-bar"></span>
    </button>
    <h1 class="topbar-title"><?= sanitize($title) ?></h1>
    <div class="topbar-actions">
      <!-- Global Search -->
      <button class="btn-icon" id="searchToggle" data-tooltip="Search (Ctrl+K)" aria-label="Search">
        <svg class="icon icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-search"></use></svg>
      </button>
      <!-- Quick Actions -->
      <div class="quick-add-wrap" id="quickAddWrap">
        <button class="btn-icon" id="quickAddBtn" data-tooltip="Quick Add (N)" aria-label="Quick actions" aria-expanded="false">
          <svg class="icon icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-plus"></use></svg>
        </button>
        <div class="quick-add-menu" id="quickAddMenu" hidden>
          <?php if ($_mod['stock_in']): ?>
          <a href="<?= $base ?>/modules/stock_in/add.php" class="qa-item">
            <svg class="icon icon-sw-16" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-align-top"></use></svg>
            New GRN
          </a>
          <?php endif; ?>
          <?php if ($_mod['stock_out']): ?>
          <a href="<?= $base ?>/modules/stock_out/add.php" class="qa-item">
            <svg class="icon icon-sw-16" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-align-bottom"></use></svg>
            New Delivery Challan
          </a>
          <?php endif; ?>
          <?php if ($_mod['billing']): ?>
          <a href="<?= $base ?>/modules/billing/index.php?new=1" class="qa-item">
            <svg class="icon icon-sw-16" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-credit-card"></use></svg>
            New Sales Invoice
          </a>
          <?php endif; ?>
          <?php if ($_mod['work_order']): ?>
          <a href="<?= $base ?>/modules/work_order/index.php?new=1" class="qa-item">
            <svg class="icon icon-sw-16" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-note"></use></svg>
            New Work Order
          </a>
          <?php endif; ?>
          <?php if ($_mod['expense']): ?>
          <a href="<?= $base ?>/modules/expense/index.php?new=1" class="qa-item">
            <svg class="icon icon-sw-16" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-receipt"></use></svg>
            New Expense
          </a>
          <?php endif; ?>
        </div>
      </div>
      <!-- Theme Toggle -->
      <button class="btn-icon" id="themeToggle" title="Toggle theme">
        <svg class="icon icon-sun icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-sun"></use></svg>
        <svg class="icon icon-moon icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-moon"></use></svg>
      </button>
      <div class="topbar-user">
        <a href="<?= $base ?>/modules/users/profile.php" class="topbar-user-avatar"
           title="<?= sanitize($_SESSION['full_name'] ?? $_SESSION['username'] ?? '') ?>"
           style="text-decoration:none;display:flex;align-items:center;justify-content:center;">
          <?php if (!empty($_SESSION['avatar'])): ?>
            <img src="<?= AVATAR_URL . htmlspecialchars($_SESSION['avatar'], ENT_QUOTES) ?>"
                 style="width:32px;height:32px;border-radius:50%;object-fit:cover;">
          <?php else: ?>
            <?= htmlspecialchars(strtoupper(substr($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'U', 0, 1)), ENT_QUOTES) ?>
          <?php endif; ?>
        </a>
        <?php
        $csrf_logout = $_SESSION['csrf_logout'] ?? (bin2hex(random_bytes(16)));
        $_SESSION['csrf_logout'] = $csrf_logout;
        ?>
        <form method="POST" action="<?= $base ?>/logout.php" style="display:contents">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_logout, ENT_QUOTES) ?>">
          <button type="submit" class="btn-icon" title="Logout">
            <svg class="icon icon-logout icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-logout"></use></svg>
          </button>
        </form>
      </div>
    </div>
  </header>

  <?php if (!empty($bc_group) || !empty($bc_page)): ?>
  <div class="page-toolbar">
    <nav class="breadcrumb" aria-label="breadcrumb">
      <a href="<?= $base ?>/index.php">Dashboard</a>
      <?php if (!empty($bc_group)): ?>
      <span class="bc-sep">/</span>
      <span class="bc-group"><?= sanitize($bc_group) ?></span>
      <?php endif; ?>
      <?php if (!empty($bc_page)): ?>
      <span class="bc-sep">/</span>
      <span aria-current="page"><?= sanitize($bc_page) ?></span>
      <?php endif; ?>
    </nav>
    <h2 class="page-title"><?= sanitize($title) ?></h2>
    <div class="page-actions" id="page-actions-slot"></div>
  </div>
  <?php endif; ?>

  <div class="page-content">

<!-- ── Global Search Modal (Phase 3B) ──────────────────────── -->
<div class="search-overlay" id="searchOverlay" hidden aria-modal="true" role="dialog" aria-label="Global search">
  <div class="search-backdrop" id="searchBackdrop"></div>
  <div class="search-modal">
    <div class="search-input-row">
      <svg class="search-icon" viewBox="0 0 20 20" width="16" height="16" aria-hidden="true">
        <circle cx="8.5" cy="8.5" r="5.5" stroke="currentColor" stroke-width="1.5" fill="none"/>
        <path d="M14 14l3 3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
      </svg>
      <input type="text" id="searchInput" class="search-input" placeholder="Search invoices, work orders, parties…" autocomplete="off" spellcheck="false" aria-label="Search">
      <kbd class="search-kbd">Esc</kbd>
    </div>
    <div id="searchResults" class="search-results" role="listbox"></div>
    <div class="search-footer-bar">
      <span><kbd>↑↓</kbd> navigate</span>
      <span><kbd>Enter</kbd> open</span>
      <span><kbd>Esc</kbd> close</span>
    </div>
  </div>
</div>
<?php
}
