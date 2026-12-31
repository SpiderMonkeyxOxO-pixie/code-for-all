<?php
// Loaded by every site: puts the current promo code on the page.
// It is .php and not .js because the server and Cloudflare cache .js files for hours.
require __DIR__ . '/common.php';

header('Content-Type: text/javascript; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

try {
    $codes = read_data()['codes'];
} catch (Throwable $e) {
    // The sites then keep showing the code written in their HTML.
    error_log('promo panel: ' . $e->getMessage());
    exit('/* no code available */');
}

$bySite = [];
foreach (GROUPS as $id => $group) {
    if (isset($codes[$id])) {
        foreach ($group['sites'] as $site) {
            $bySite[$site] = $codes[$id]['code'];
        }
    }
}
?>
(function (codes) {
  var code = codes[location.hostname.toLowerCase().replace(/^www\./, "")];
  if (!code) return;

  function copy(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      return navigator.clipboard.writeText(text).catch(function () { legacyCopy(text); });
    }
    legacyCopy(text);
    return Promise.resolve();
  }

  function legacyCopy(text) {
    var box = document.createElement("textarea");
    box.value = text;
    document.body.appendChild(box);
    box.select();
    document.execCommand("copy");
    box.remove();
  }

  function apply() {
    ["promo-code", "promo-modal-code", "promoCodeValue", "dailyPromoCodeText"].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) (el.querySelector("span") || el).textContent = code;
    });

    // Rejekihub: the copy button carries its own copy of the code.
    document.querySelectorAll(".copy-btn[data-copy]").forEach(function (btn) {
      btn.setAttribute("data-copy", code);
      btn.setAttribute("aria-label", "Salin kode promo " + code);
    });

    // yono-777.*: the page's own copy function uses a fixed code.
    if (typeof window.copyPromoCode === "function") {
      window.copyPromoCode = function (event, btn) {
        if (event) {
          event.preventDefault();
          event.stopPropagation();
        }
        copy(code).then(function () {
          if (!btn) return;
          var label = btn.dataset.originalText || btn.textContent;
          btn.dataset.originalText = label;
          btn.textContent = "COPIED";
          setTimeout(function () { btn.textContent = label; }, 1200);
        });
      };
    }
    if (typeof window.fitPromoCodes === "function") window.fitPromoCodes();
  }

  // Repeated because the yono-777.* pages write their fixed code while loading.
  apply();
  document.addEventListener("DOMContentLoaded", apply);
  window.addEventListener("load", apply);
})(<?= json_encode((object) $bySite) ?>);
