<?php
/**
 * public layout — landing, login, register, error pages.
 *
 * The header knows whether somebody is signed in. It did not need to before,
 * because a signed-in visitor was sent straight to their dashboard and never
 * saw this layout; now that everyone lands here, offering "Log In" to
 * somebody already logged in would be nonsense.
 */
?>
<!DOCTYPE html>
<html lang="tl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? APP_NAME) ?></title>
<link rel="icon" type="image/png" sizes="32x32" href="<?= asset('images/favicon-32.png') ?>">
<?php include VIEW_PATH . '/partials/pwa_head.php'; ?>
<meta name="description" content="BARCOM — Barangay Complaint Management System para sa Paliparan I, II at III, Lungsod ng Dasmariñas, Cavite.">
<link rel="stylesheet" href="<?= asset('css/ds.css') ?>">
<link rel="stylesheet" href="<?= asset('css/barcom.css') ?>">
</head>
<body class="public-layout">

<header class="app-header">
  <a class="brand" href="<?= url('landing') ?>">
    <img class="brand-logo" src="<?= asset('images/barcom-logo-96.png') ?>"
         alt="" width="40" height="40">
    <span class="brand-text">
      <span class="brand-name"><?= APP_NAME ?></span>
      <span class="brand-tagline">Barangay Complaint Management</span>
    </span>
  </a>

  <?php // A checkbox drives the phone menu, so it opens and closes with no
        // JavaScript at all. The label is the visible button; the checkbox
        // itself is hidden but stays focusable for keyboard users. ?>
  <input type="checkbox" id="nav-toggle" class="nav-toggle" aria-hidden="true">
  <label for="nav-toggle" class="nav-burger" aria-label="Buksan ang menu">
    <span></span><span></span><span></span>
  </label>

  <nav class="app-nav" aria-label="Pangunahing navigation">
    <a class="nav-link" href="<?= url('landing') ?>#tungkol">About</a>
    <a class="nav-link" href="<?= url('landing') ?>#misyon">Mission &amp; Vision</a>
    <a class="nav-link" href="<?= url('analytics') ?>">Analytics</a>
    <a class="nav-link" href="<?= url('landing') ?>#gabay">User Guide</a>
  </nav>

  <div class="header-actions">
    <?php $langSwitchId = 'public'; include VIEW_PATH . '/partials/language_switch.php'; ?>
    <?php if (Auth::check()): ?>
      <?php
        $u    = Auth::user() ?? [];
        $name = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: 'Account';
        // Two letters: a header has no room for a long name, and a monogram
        // still tells one account from another at a glance.
        $initials = strtoupper(mb_substr($u['first_name'] ?? 'B', 0, 1)
                             . mb_substr($u['last_name']  ?? '', 0, 1));
      ?>
      <!--
        A <details> element rather than a scripted menu: it opens without
        JavaScript, closes on Escape, and the browser already handles the
        keyboard and screen-reader behaviour a hand-rolled dropdown gets wrong.
      -->
      <details class="profile-menu">
        <summary aria-label="Profile menu">
          <span class="profile-avatar"><?= e($initials) ?></span>
          <span class="profile-name"><?= e($name) ?></span>
          <span class="profile-caret">&#9662;</span>
        </summary>

        <div class="profile-panel">
          <div class="profile-head">
            <span class="profile-head-name"><?= e($name) ?></span>
            <span class="profile-head-role"><?= e(ucfirst(Auth::role() ?? '')) ?></span>
          </div>

          <a class="profile-link" href="<?= url(Auth::homeRoute()) ?>">Dashboard</a>

          <?php // A POST, because logging out changes state and a plain link
                // that does so can be fired by anything that prefetches it. ?>
          <form method="post" action="<?= url('logout') ?>">
            <?= csrfField() ?>
            <button type="submit" class="profile-link profile-link-danger">Log Out</button>
          </form>
        </div>
      </details>
    <?php else: ?>
      <a class="btn btn-secondary" href="<?= url('register') ?>">Sign Up</a>
      <a class="btn btn-primary"   href="<?= url('login') ?>">Log In</a>
    <?php endif; ?>
  </div>
</header>

<?php if ($msg = Session::getFlash('success')): ?>
  <div class="flash flash-success"><?= e($msg) ?></div>
<?php endif; ?>
<?php if ($msg = Session::getFlash('error')): ?>
  <div class="flash flash-error"><?= e($msg) ?></div>
<?php endif; ?>

<?php // Asked once, right after logging in. Residents: file a complaint?
      // Staff, Admin, Superadmin: go straight to the dashboard?
      if (Session::get('ask_to_file') && Auth::check()):
        Session::forget('ask_to_file');
        $isResident = Auth::role() === 'client'; ?>
  <span hidden data-ask-file
        data-question="<?= e($isResident ? t('Gusto mo na bang magreklamo?') : t('Proceed to the dashboard?')) ?>"
        data-sub="<?= e($isResident ? t('You can file a complaint now, or look around first.')
                                    : t('Open the cases you handle now, or stay on this page.')) ?>"
        data-yes="<?= e(t('Yes')) ?>" data-no="<?= e(t('No')) ?>"
        data-href="<?= e(url($isResident ? 'client/complaint/new' : Auth::homeRoute())) ?>"></span>
<?php endif; ?>

<?= $content ?>

<footer class="site-footer">
  <div class="site-footer-grid">
    <div class="site-footer-col">
      <div class="site-footer-brand">
        <img src="<?= asset('images/barcom-logo-96.png') ?>" alt="" width="36" height="36">
        <div>
          <strong>BARCOM</strong>
          <span>Barangay Complaint Management System</span>
        </div>
      </div>
      <p>Para sa mas maayos, transparent, at citizen-centered na serbisyo.</p>
    </div>

    <div class="site-footer-col">
      <span class="site-footer-h">Quick Links</span>
      <a href="<?= url('landing') ?>#tungkol">About</a>
      <a href="<?= url('landing') ?>#misyon">Mission &amp; Vision</a>
      <a href="<?= url('analytics') ?>">Analytics</a>
      <a href="<?= url('landing') ?>#gabay">User Guide</a>
    </div>

    <div class="site-footer-col">
      <span class="site-footer-h">Access</span>
      <?php if (Auth::check()): ?>
        <a href="<?= url(Auth::homeRoute()) ?>">Dashboard</a>
      <?php else: ?>
        <a href="<?= url('register') ?>">Sign Up</a>
        <a href="<?= url('login') ?>">Log In</a>
      <?php endif; ?>
    </div>

    <div class="site-footer-col" id="kontak">
      <span class="site-footer-h">Contact</span>
      <span>City of Dasmariñas Socio-Economic Building</span>
      <span>Barangay Burol Main, Lungsod ng Dasmariñas</span>
      <span>Malapit sa Dasmariñas Arena, Government Center</span>
      <span>Lunes–Biyernes, 8:00 AM – 5:00 PM</span>
    </div>
  </div>

  <div class="site-footer-bottom">
    <span>BARCOM — Barangay Complaint Management System</span>
    <span>Academic Research &amp; Development Project · Lungsod ng Dasmariñas, Cavite</span>
    <span class="site-footer-legal">
      <a href="<?= url('landing') ?>#privacy">Privacy Notice</a>
      <a href="<?= url('landing') ?>#tuntunin">Terms of Use</a>
      <a href="<?= url('landing') ?>#accessibility">Accessibility</a>
    </span>
  </div>
</footer>

<script src="<?= asset('js/barcom.js') ?>"></script>
</body>
</html>
