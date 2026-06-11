<?php
/**
 * includes/print_pad.php
 * Include at the top of every print page (after config + auth).
 *
 * Renders:
 *   - A real HTML/CSS letterhead header  (company name, logo, tagline)
 *   - A real HTML/CSS letterhead footer  (address, email, mobile, website)
 *   - Dynamic @page margins matching the pad's reserved heights
 *   - A before-print picker modal
 *
 * Usage:
 *   require_once '../../includes/print_pad.php';
 *   render_pad_picker('../../');
 */

function render_pad_picker(string $prefix = '../../'): void {

    $pads = db()->query(
        'SELECT * FROM print_pads ORDER BY sort_order ASC, id ASC'
    )->fetchAll(PDO::FETCH_ASSOC);

    // Also load company_profile as fallback values
    $cp = db()->query('SELECT * FROM company_profile WHERE id=1')->fetch(PDO::FETCH_ASSOC);

    $padUrl  = rtrim(APP_BASE, '/') . '/uploads/pads/';
    $logoUrl = rtrim(APP_BASE, '/') . '/uploads/logos/';

?>
<link rel="stylesheet" href="../../assets/css/print-pad.css">

<!-- ── Letterhead header band ────────────────────────────────── -->
<div id="pad-header-band">
  <div class="pad-header-inner">
    <div class="pad-hdr-brand">
      <img class="pad-hdr-logo" id="pad-hdr-logo-img" src="" alt="" style="display:none">
      <div class="pad-hdr-text">
        <div class="pad-hdr-name"    id="pad-hdr-name"></div>
        <div class="pad-hdr-tagline" id="pad-hdr-tagline"></div>
      </div>
    </div>
    <div class="pad-hdr-right" id="pad-hdr-right"></div>
  </div>
</div>

<!-- ── Letterhead footer band ────────────────────────────────── -->
<div id="pad-footer-band">
  <div class="pad-footer-inner" id="pad-ftr-inner"></div>
</div>

<!-- Dynamic @page style -->
<style id="pad-page-style"></style>

<!-- ── Picker modal ──────────────────────────────────────────── -->
<div id="pad-picker-modal">
  <div id="pad-picker-box">
    <h3 style="display:flex;align-items:center;gap:8px"><svg class="icon icon-print icon-18" viewBox="0 0 24 24"><use href="../assets/icons/icons.svg#icon-print"></use></svg> Select Letterhead</h3>
    <p class="sub">Choose a pad to print on. Your selection is remembered.</p>

    <?php if (empty($pads)): ?>
      <p style="font-size:13px;color:#888;margin-bottom:18px;padding:14px;background:#f9fafb;border-radius:8px;text-align:center">
        No pads configured yet.<br>
        <a href="<?= rtrim(APP_BASE,'/') ?>/modules/settings/index.php" style="color:#2563eb;font-weight:600">
          Go to Settings → Print Pads
        </a> to add one.
      </p>
    <?php else: ?>

      <?php foreach ($pads as $pad):
          // Resolve display values — pad fields first, fall back to company_profile
          $dispName    = $pad['company_name'] ?: ($cp['company_name'] ?? '');
          $dispTagline = $pad['tagline']      ?? '';
          $dispAddr    = $pad['footer_address'] ?: ($cp['address'] ?? '');
          $dispEmail   = $pad['footer_email']   ?: ($cp['email']   ?? '');
          $dispMobile  = $pad['footer_mobile']  ?: ($cp['mobile']  ?? '');
          $dispWeb     = $pad['footer_website'] ?? '';
          // Logo: pad-specific logo or company logo
          $dispLogo    = '';
          if (!empty($pad['logo'])) {
              $dispLogo = $padUrl . $pad['logo'];
          } elseif (!empty($cp['logo'])) {
              $dispLogo = $logoUrl . $cp['logo'];
          }
      ?>
        <label class="pad-option"
               data-pad-id="<?= (int)$pad['id'] ?>"
               data-header-h="<?= (int)$pad['header_height'] ?>"
               data-footer-h="<?= (int)$pad['footer_height'] ?>"
               data-company="<?= htmlspecialchars($dispName,    ENT_QUOTES) ?>"
               data-tagline="<?= htmlspecialchars($dispTagline, ENT_QUOTES) ?>"
               data-logo="<?=    htmlspecialchars($dispLogo,    ENT_QUOTES) ?>"
               data-address="<?= htmlspecialchars($dispAddr,    ENT_QUOTES) ?>"
               data-email="<?=   htmlspecialchars($dispEmail,   ENT_QUOTES) ?>"
               data-mobile="<?=  htmlspecialchars($dispMobile,  ENT_QUOTES) ?>"
               data-website="<?= htmlspecialchars($dispWeb,     ENT_QUOTES) ?>">
          <input type="radio" name="pad_choice" value="<?= (int)$pad['id'] ?>"
                 <?= $pad['is_default'] ? 'checked' : '' ?>>
          <div class="pad-option-preview">
            <div class="pad-option-name"><?= htmlspecialchars($pad['name']) ?></div>
            <div class="pad-option-hint">
              Header: <?= (int)$pad['header_height'] ?>mm &nbsp;·&nbsp;
              Footer: <?= (int)$pad['footer_height'] ?>mm
              <?= $pad['is_default'] ? '&nbsp;·&nbsp; <strong style="color:#2563eb">Default</strong>' : '' ?>
            </div>
            <div class="pad-option-hdr-prev">
              <div class="pad-prev-co"><?= htmlspecialchars($dispName) ?></div>
              <?php if ($dispTagline): ?><div class="pad-prev-tag"><?= htmlspecialchars($dispTagline) ?></div><?php endif; ?>
              <?php if ($dispAddr || $dispEmail || $dispMobile || $dispWeb): ?>
                <div class="pad-prev-ftr">
                  <?= implode(' · ', array_filter([
                      $dispAddr   ? htmlspecialchars($dispAddr)   : '',
                      $dispEmail  ? htmlspecialchars($dispEmail)  : '',
                      $dispMobile ? htmlspecialchars($dispMobile) : '',
                      $dispWeb    ? htmlspecialchars($dispWeb)    : '',
                  ])) ?>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </label>
      <?php endforeach; ?>

      <label class="pad-no-pad-option" data-pad-id="0"
             data-header-h="0" data-footer-h="0"
             data-company="" data-tagline="" data-logo=""
             data-address="" data-email="" data-mobile="" data-website="">
        <input type="radio" name="pad_choice" value="0">
        <div class="pad-option-preview">
          <div class="pad-option-name" style="color:#6b7280">No letterhead</div>
          <div class="pad-option-hint">Print on blank paper</div>
        </div>
      </label>

    <?php endif; ?>

    <div class="pad-picker-actions">
      <button class="btn-pad-print" onclick="padPickerPrint()" style="display:inline-flex;align-items:center;gap:6px"><svg class="icon icon-print icon-16" viewBox="0 0 24 24"><use href="../assets/icons/icons.svg#icon-print"></use></svg> Print</button>
      <button class="btn-pad-cancel" onclick="history.back()" style="display:inline-flex;align-items:center;gap:6px"><svg class="icon icon-arrow-left icon-14" viewBox="0 0 24 24"><use href="../assets/icons/icons.svg#icon-arrow-left"></use></svg> Back</button>
    </div>
  </div>
</div>

<script>
(function () {
  var STORAGE_KEY = 'erp_pad_id';
  var modal      = document.getElementById('pad-picker-modal');
  var hdrBand    = document.getElementById('pad-header-band');
  var ftrBand    = document.getElementById('pad-footer-band');
  var hdrLogo    = document.getElementById('pad-hdr-logo-img');
  var hdrName    = document.getElementById('pad-hdr-name');
  var hdrTag     = document.getElementById('pad-hdr-tagline');
  var hdrRight   = document.getElementById('pad-hdr-right');
  var ftrInner   = document.getElementById('pad-ftr-inner');
  var pageStyle  = document.getElementById('pad-page-style');

  var MM_TO_PX = 3.7795; // 1mm at 96dpi

  // ── Highlight selected row ─────────────────────────────────────
  function refreshHighlight() {
    document.querySelectorAll('.pad-option, .pad-no-pad-option').forEach(function(el) {
      var r = el.querySelector('input[type=radio]');
      el.classList.toggle('selected', !!(r && r.checked));
    });
  }

  // ── Click row → select radio ───────────────────────────────────
  document.querySelectorAll('.pad-option, .pad-no-pad-option').forEach(function(el) {
    el.addEventListener('click', function() {
      var r = el.querySelector('input[type=radio]');
      if (r) { r.checked = true; refreshHighlight(); }
    });
  });

  // ── Build footer HTML from pad data ───────────────────────────
  function buildFooter(address, email, mobile, website) {
    var parts = [];
    if (address) parts.push('<span class="pad-ftr-item"><span class="pad-ftr-icon">📍</span>' + esc(address) + '</span>');
    if (mobile)  parts.push('<span class="pad-ftr-item"><span class="pad-ftr-icon">📞</span>' + esc(mobile)  + '</span>');
    if (email)   parts.push('<span class="pad-ftr-item"><span class="pad-ftr-icon">✉️</span>'  + esc(email)   + '</span>');
    if (website) parts.push('<span class="pad-ftr-item"><span class="pad-ftr-icon">🌐</span>' + esc(website) + '</span>');
    return parts.join('<span class="pad-ftr-sep">|</span>');
  }

  function esc(s) {
    return String(s)
      .replace(/&/g,'&amp;').replace(/</g,'&lt;')
      .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }

  // ── Apply a pad ────────────────────────────────────────────────
  function applyPad(d) {
    var headerH = parseInt(d.headerH) || 0;
    var footerH = parseInt(d.footerH) || 0;
    var hasContent = d.company || d.tagline || d.logo;
    var hasFooter  = d.address || d.email || d.mobile || d.website;

    // ─ Header band ──
    if (headerH > 0 && hasContent) {
      // Logo
      if (d.logo) {
        hdrLogo.src = d.logo;
        hdrLogo.style.display = 'block';
      } else {
        hdrLogo.style.display = 'none';
        hdrLogo.src = '';
      }
      // Company name
      hdrName.textContent = d.company || '';
      // Tagline
      hdrTag.textContent  = d.tagline || '';
      hdrTag.style.display = d.tagline ? 'block' : 'none';
      // Right side — contact details
      var rightParts = [];
      if (d.mobile)  rightParts.push(d.mobile);
      if (d.email)   rightParts.push(d.email);
      if (d.website) rightParts.push(d.website);
      hdrRight.innerHTML = rightParts.map(function(p){ return esc(p); }).join('<br>');

      hdrBand.style.display = 'block';
    } else {
      hdrBand.style.display = 'none';
    }

    // ─ Footer band ──
    if (footerH > 0 && hasFooter) {
      ftrInner.innerHTML = buildFooter(d.address, d.email, d.mobile, d.website);
      ftrBand.style.display = 'block';
    } else {
      ftrBand.style.display = 'none';
    }

    // ─ @page margins for print ──
    var hMm = headerH > 0 ? headerH + 'mm' : '15mm';
    var fMm = footerH > 0 ? footerH + 'mm' : '15mm';
    pageStyle.textContent =
      '@page { margin-top:' + hMm + '; margin-bottom:' + fMm + '; margin-left:15mm; margin-right:15mm; }';

    // ─ Screen body padding ──
    var hPx = headerH > 0 ? Math.ceil(headerH * MM_TO_PX) + 'px' : '0px';
    var fPx = footerH > 0 ? Math.ceil(footerH * MM_TO_PX) + 'px' : '0px';
    document.documentElement.style.setProperty('--pad-header-h', hPx);
    document.documentElement.style.setProperty('--pad-footer-h', fPx);
  }

  // ── Read data-* from a label element ──────────────────────────
  function padDataFromLabel(label) {
    if (!label) return null;
    return {
      padId:   label.dataset.padId,
      headerH: label.dataset.headerH,
      footerH: label.dataset.footerH,
      company: label.dataset.company  || '',
      tagline: label.dataset.tagline  || '',
      logo:    label.dataset.logo     || '',
      address: label.dataset.address  || '',
      email:   label.dataset.email    || '',
      mobile:  label.dataset.mobile   || '',
      website: label.dataset.website  || '',
    };
  }

  // ── Auto-apply on page load ────────────────────────────────────
  (function autoApplyOnLoad() {
    var savedId = localStorage.getItem(STORAGE_KEY);
    var label   = savedId !== null
      ? document.querySelector('[data-pad-id="' + savedId + '"]')
      : null;

    if (!label) {
      var checked = document.querySelector('input[name="pad_choice"]:checked');
      if (checked) {
        label = document.querySelector('[data-pad-id="' + checked.value + '"]');
        if (label) localStorage.setItem(STORAGE_KEY, checked.value);
      }
    } else {
      var r = label.querySelector('input[type=radio]');
      if (r) r.checked = true;
    }

    var d = padDataFromLabel(label);
    if (d && d.padId !== '0') applyPad(d);
    refreshHighlight();
  })();

  // ── Print button ───────────────────────────────────────────────
  window.padPickerPrint = function() {
    var selected = document.querySelector('input[name="pad_choice"]:checked');
    var padId    = selected ? selected.value : '0';
    localStorage.setItem(STORAGE_KEY, padId);

    var label = document.querySelector('[data-pad-id="' + padId + '"]');
    var d     = padDataFromLabel(label);

    if (d && padId !== '0') {
      applyPad(d);
    } else {
      applyPad({ padId:'0', headerH:0, footerH:0,
                 company:'', tagline:'', logo:'',
                 address:'', email:'', mobile:'', website:'' });
    }

    modal.style.display = 'none';
    window.print();
  };

  // ── Re-show modal after printing ──────────────────────────────
  window.addEventListener('afterprint', function() {
    modal.style.display = 'flex';
  });

})();
</script>
<?php
} // end render_pad_picker()

/**
 * get_pad_settings()
 * Returns the active pad display config used by the v12 print templates.
 *
 * Keys returned:
 *   header             – 'logo+name+contact' | 'logo+name' | 'name+contact' | 'none'
 *   footer             – 'company+docno+date' | 'docno+date' | 'none'
 *   show_header_border – bool
 *   show_footer_border – bool
 *
 * Values are stored in app_settings under:
 *   pad_header_style, pad_footer_style,
 *   pad_show_header_border, pad_show_footer_border
 *
 * Falls back to defaults that match pre-v12 behaviour when no setting exists.
 */
function get_pad_settings(): array {
    return [
        'header'             => get_setting('pad_header_style',        'logo+name+contact'),
        'footer'             => get_setting('pad_footer_style',        'company+docno+date'),
        'show_header_border' => get_setting('pad_show_header_border',  '1') === '1',
        'show_footer_border' => get_setting('pad_show_footer_border',  '1') === '1',
    ];
}
