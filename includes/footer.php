<?php
// includes/footer.php  –  Called at the bottom of every page

function _footer_asset_base(): string {
    $scriptFs  = rtrim(str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME']), '/');
    $appRootFs = rtrim(str_replace('\\', '/', APP_ROOT), '/');
    $scriptDir = dirname($scriptFs);
    $relDepth  = 0;
    $tmp = $scriptDir;
    while (strlen($tmp) > strlen($appRootFs) && $relDepth < 10) {
        $tmp = dirname($tmp);
        $relDepth++;
    }
    return str_repeat('../', $relDepth);
}

// Outputs closing shell divs + toast + confirm modal + search overlay + app.js script tag.
// Call this BEFORE any page-specific <script> blocks so app.js is parsed first.
function include_layout_footer_assets(): void {
    $assetBase = _footer_asset_base();
    $base      = defined('APP_BASE') ? APP_BASE : '';
?>
  </div><!-- .page-content -->
</div><!-- .main-wrap -->
</div><!-- .erp-shell -->

<!-- ── FAB Quick Menu (mobile only) ──────────────────── -->
<?php $fabBase = _footer_asset_base(); ?>
<div class="fab-wrap" id="fabWrap">
  <div class="fab-items" id="fabItems">

    <?php if (is_module_enabled('stock_in')): ?>
    <a href="<?= $fabBase ?>modules/stock_in/add.php" class="fab-item fab-item--stock-in">
      <span class="fab-item-label">Goods Received</span>
      <span class="fab-item-icon">
        <svg class="icon icon-sw-18" viewBox="0 0 24 24"><use href="<?= $fabBase ?>assets/icons/icons.svg#icon-align-top"></use></svg>
      </span>
    </a>
    <?php endif; ?>

    <?php if (is_module_enabled('stock_out')): ?>
    <a href="<?= $fabBase ?>modules/stock_out/add.php" class="fab-item fab-item--stock-out">
      <span class="fab-item-label">Delivery Challan</span>
      <span class="fab-item-icon">
        <svg class="icon icon-sw-18" viewBox="0 0 24 24"><use href="<?= $fabBase ?>assets/icons/icons.svg#icon-align-bottom"></use></svg>
      </span>
    </a>
    <?php endif; ?>

    <?php if (is_module_enabled('resin')): ?>
    <a href="<?= $fabBase ?>modules/resin/index.php" class="fab-item fab-item--resin">
      <span class="fab-item-label">Resin Record</span>
      <span class="fab-item-icon">
        <svg class="icon icon-sw-18" viewBox="0 0 24 24"><use href="<?= $fabBase ?>assets/icons/icons.svg#icon-flask"></use></svg>
      </span>
    </a>
    <?php endif; ?>

  </div>

  <button class="fab-main" id="fabMain" aria-label="Quick add" aria-expanded="false">
    <svg class="icon icon-sw-18" viewBox="0 0 24 24"><use href="<?= $fabBase ?>assets/icons/icons.svg#icon-plus"></use></svg>
  </button>
</div>
<div class="fab-backdrop" id="fabBackdrop"></div>

<!-- ── Toast container ────────────────────────────────── -->
<div id="toastContainer" class="toast-container" aria-live="polite"></div>

<!-- ── Confirm Modal ──────────────────────────────────── -->
<div id="confirmModal" class="modal-backdrop" style="display:none">
  <div class="modal-box">
    <div class="modal-icon modal-icon--danger">
      <svg class="icon icon-info icon-sw-18" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-info"></use></svg>
    </div>
    <h3 id="confirmTitle">Confirm Action</h3>
    <p id="confirmMessage">Are you sure? This cannot be undone.</p>
    <div class="modal-actions">
      <button class="btn btn-ghost" id="confirmCancel">Cancel</button>
      <button class="btn btn-danger" id="confirmOk">Delete</button>
    </div>
  </div>
</div>

<!-- ── Global Search Overlay ──────────────────────────── -->
<div class="search-overlay" id="searchOverlay" hidden>
  <div class="search-modal" role="dialog" aria-label="Global search" aria-modal="true">
    <div class="search-input-row">
      <svg class="icon icon-sw-18 search-icon" viewBox="0 0 24 24"><use href="<?= $assetBase ?>assets/icons/icons.svg#icon-search"></use></svg>
      <input type="text" id="searchInput" placeholder="Search invoices, parties, work orders…" autocomplete="off" autocorrect="off" spellcheck="false" aria-label="Search">
      <kbd class="search-kbd">Esc</kbd>
    </div>
    <div class="search-results" id="searchResults" role="listbox" aria-label="Search results"></div>
  </div>
  <div class="search-backdrop" id="searchBackdrop"></div>
</div>

<script src="<?= $assetBase ?>assets/js/app.js?v=<?= filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
<?php
}

// Outputs </body></html>. Call this after all page-specific <script> blocks.
function include_layout_footer_close(): void {
?>
<script>
(function () {
  var wrap     = document.getElementById('fabWrap');
  var btn      = document.getElementById('fabMain');
  var backdrop = document.getElementById('fabBackdrop');
  if (!wrap || !btn) return;

  function open() {
    wrap.classList.add('fab-open');
    btn.setAttribute('aria-expanded', 'true');
  }
  function close() {
    wrap.classList.remove('fab-open');
    btn.setAttribute('aria-expanded', 'false');
  }
  function toggle() {
    wrap.classList.contains('fab-open') ? close() : open();
  }

  btn.addEventListener('click', function (e) { e.stopPropagation(); toggle(); });
  backdrop.addEventListener('click', close);

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') close();
  });
})();
</script>
</body>
</html>
<?php
}

// Convenience wrapper for pages with no inline scripts (dashboard, print pages, etc.)
function include_layout_footer(): void {
    include_layout_footer_assets();
    include_layout_footer_close();
}
