<?php
/**
 * PWA tags for every layout: manifest, theme colour, iPhone icon/title, the
 * http -> https switch, and the service worker.
 */
?>
<?php // use-credentials: the host (InfinityFree) only serves files to visitors that
      // carry its security-check cookie, and browsers fetch the manifest WITHOUT
      // cookies unless told to — they then receive the check page instead of the
      // JSON ("Manifest: Line 1, column 1, Syntax error"). ?>
<?php // Served by PublicController::manifest() with full links, so PWABuilder
      // finds the icons whatever address it is given. ?>
<link rel="manifest" href="<?= e(url('manifest')) ?>" crossorigin="use-credentials">
<meta name="theme-color" content="#15653f">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="BARCOM">
<meta name="application-name" content="BARCOM">
<meta name="barcom-lang" content="<?= e(Lang::code()) ?>">
<?php // Phone notifications: the server's public key and where to register,
      // for signed-in people only. Never fatal if the setup is incomplete.
      $pushKey = null;
      if (Auth::check()) { try { $pushKey = WebPush::publicKey(); } catch (Throwable $e) { $pushKey = null; } } ?>
<?php if ($pushKey): ?>
<meta name="barcom-push" content="<?= e($pushKey) ?>"
      data-sub="<?= e(url('account/push/subscribe')) ?>" data-unsub="<?= e(url('account/push/unsubscribe')) ?>"
      data-test="<?= e(url('account/push/test')) ?>" data-csrf="<?= e(Session::csrf()) ?>">
<?php endif; ?>
<link rel="apple-touch-icon" sizes="180x180" href="<?= asset('images/apple-touch-icon.png') ?>">
<script>
  // Installing needs https. Done in the browser, which always knows the real
  // protocol, so it can never loop behind the host's proxy. Local addresses
  // (XAMPP) are left alone — browsers treat them as secure already.
  (function () {
    var h = location.hostname;
    var local = h === 'localhost' || h === '127.0.0.1' || /^192\.168\.|^10\.|\.local$/.test(h);
    if (location.protocol === 'http:' && !local) {
      location.replace('https://' + location.host + location.pathname + location.search + location.hash);
    }
  })();
  if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('<?= asset('sw.js') ?>').catch(function () {});
    });
  }
</script>
