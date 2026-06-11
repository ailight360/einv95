<?php
/**
 * print_shared.php — Shared CSS + toolbar helpers for all print views.
 * Include AFTER the PHP data setup but BEFORE <!DOCTYPE html>.
 *
 * Expects caller to have defined: $docTitle, $docNumber, $docLabel
 */

// Shared CSS — single source of truth for all print layouts
// ---------------------------------------------------------------------------
// Print CSS helpers
// ---------------------------------------------------------------------------

/**
 * print_root_css() — returns a <style> block containing only the dynamic
 * :root override for --blue (the theme colour).  All static CSS lives in
 * assets/css/print-shared.css which each print page links directly.
 */
function print_root_css(string $themeColor = '#0969da'): string {
    $tc = htmlspecialchars($themeColor, ENT_QUOTES);
    return "<style>:root { --blue: {$tc}; }</style>\n";
}

/** Back-compat aliases (callers still compile fine, output is now just :root). */
function print_shared_css(string $themeColor = '#0969da'): string {
    return print_root_css($themeColor);
}
function print_shared_css_with_color(string $themeColor = '#0969da'): string {
    return print_root_css($themeColor);
}

// Shared JS — switchCo + footer builder used by all print views
function print_shared_js(array $co1, array $co2, string $footerAddr, string $footerEmail, string $footerMobile, string $footerWebsite): string {
    return '<script>
var CO = {
  1: {
    name:    ' . json_encode($co1['name'])       . ',
    slogan:  ' . json_encode($co1['slogan'])     . ',
    logo:    ' . json_encode($co1['logo'])       . ',
    address: ' . json_encode($co1['address'])    . ',
    mobile:  ' . json_encode($co1['mobile'])     . ',
    color:   ' . json_encode($co1['color'] ?? '#0969da') . '
  },
  2: {
    name:    ' . json_encode($co2['name'])       . ',
    slogan:  ' . json_encode($co2['slogan'])     . ',
    logo:    ' . json_encode($co2['logo'])       . ',
    address: ' . json_encode($co2['address'])    . ',
    mobile:  ' . json_encode($co2['mobile'])     . ',
    color:   ' . json_encode($co2['color'] ?? '#7c3aed') . '
  }
};
var FOOTER_ADDR    = ' . json_encode($footerAddr)    . ';
var FOOTER_EMAIL   = ' . json_encode($footerEmail)   . ';
var FOOTER_MOBILE  = ' . json_encode($footerMobile)  . ';
var FOOTER_WEBSITE = ' . json_encode($footerWebsite) . ';

function switchCo(n) {
  var co = CO[n];
  // Header logo — guard: element may not exist on all print layouts
  var logoEl = document.getElementById("headerLogo");
  if (logoEl) {
    if (co.logo) { logoEl.src = co.logo; logoEl.style.display = "block"; }
    else          { logoEl.style.display = "none"; }
  }
  // Header name
  var nameEl = document.getElementById("headerName");
  if (nameEl) nameEl.textContent = co.name;
  // Header slogan
  var sloEl = document.getElementById("headerSlogan");
  if (sloEl) {
    if (co.slogan) { sloEl.textContent = co.slogan; sloEl.style.display = "block"; }
    else            { sloEl.style.display = "none"; }
  }
  // From-party block (invoice/stock layouts only) — safe null checks
  var fromNameEl = document.getElementById("fromName");
  if (fromNameEl) fromNameEl.textContent = co.name;
  var fromInfoEl = document.getElementById("fromInfo");
  if (fromInfoEl) {
    var fromParts = [];
    if (co.address) fromParts.push(co.address.replace(/\\n/g,"<br>"));
    if (co.mobile)  fromParts.push(co.mobile);
    fromInfoEl.innerHTML = fromParts.join("<br>");
  }
  // Apply company theme color — always runs regardless of layout
  if (co.color) {
    document.documentElement.style.setProperty("--blue", co.color);
  }
  var btn1 = document.getElementById("coBtnCo1");
  var btn2 = document.getElementById("coBtnCo2");
  if (btn1) btn1.className = (n===1) ? "active" : "";
  if (btn2) btn2.className = (n===2) ? "active" : "";
  // Footer — update ALL .doc-footer elements on the page (covers multi-page layouts)
  var parts = [];
  if (FOOTER_ADDR)    parts.push(FOOTER_ADDR.replace(/\\n/g,", "));
  if (FOOTER_EMAIL)   parts.push(FOOTER_EMAIL);
  if (FOOTER_WEBSITE) parts.push(FOOTER_WEBSITE);
  if (FOOTER_MOBILE)  parts.push(FOOTER_MOBILE);
  var footerText = parts.join(" \u00b7 ");
  document.querySelectorAll(".doc-footer").forEach(function(el) {
    el.textContent = footerText;
  });
  localStorage.setItem("erp_print_co", n);
}
function goBack() {
  if (window.history.length > 1 && document.referrer) {
    window.history.back();
  } else {
    window.close();
    setTimeout(function(){ window.location.href = "../../index.php"; }, 300);
  }
}
function initPrintCo() {
  var saved = parseInt(localStorage.getItem("erp_print_co")) || 1;
  switchCo(saved);
}
function setOrientation(mode) {
  document.body.classList.toggle("landscape", mode === "landscape");
  var btnP = document.getElementById("orientBtnPortrait");
  var btnL = document.getElementById("orientBtnLandscape");
  if (btnP) btnP.className = mode === "portrait"  ? "active" : "";
  if (btnL) btnL.className = mode === "landscape" ? "active" : "";
  localStorage.setItem("erp_print_orient", mode);
}
function initOrientation() {
  var saved = localStorage.getItem("erp_print_orient") || "portrait";
  setOrientation(saved);
}
</script>';
}

/**
 * P6-3 fix: print_error() — renders a friendly HTML error page instead of
 * a bare die() string, which could be confusing and looks unprofessional.
 * Call this instead of die() in all print_*.php files.
 */
function print_error(string $message, int $code = 400): void {
    http_response_code($code);
    $safe = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'>
<title>Error</title>
</head>
<body><div class='box'>
  <h2>Unable to load document</h2>
  <p>{$safe}</p>
  <a href='javascript:history.back()'>← Go back</a>
</div></body></html>";
    exit;
}
