<?php require_once __DIR__ . '/support.php'; ?>
</main>
<footer class="splitnest-footer text-center text-sm text-slate-400 py-6 border-t border-slate-800">
  <div class="splitnest-footer-brand">
    <img src="<?= BASE_URL ?>/assets/icons/splitnest-icon-192.png?v=2" alt="" aria-hidden="true">
    <span>© 2026 SplitNest v<?= defined('APP_VERSION') ? APP_VERSION : '1.0' ?></span>
  </div>
  <div class="splitnest-footer-links">
    <a href="mailto:mariuserbanica@proton.me" class="hover:underline">mariuserbanica@proton.me</a>
    <span>·</span>
    <a href="https://mariusserbanica.co.uk/" target="_blank" rel="noopener" class="hover:underline">mariusserbanica.co.uk</a>
  </div>
<div class="app-coffee-footer-line"><?= app_coffee_support_html('SplitNest') ?></div></footer>
<script src="<?= BASE_URL ?>/assets/bills-mobile.js?v=5" defer></script>
</body>
</html>
