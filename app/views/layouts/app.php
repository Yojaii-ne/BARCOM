<?php
/**
 * app layout — the signed-in shell, following the design's two-row header.
 *
 *   row 1  brand · role and barangay · user initials (tap = Settings)
 *   row 2  top nav — a burger plus Home / Alerts / Bulletin
 *
 * The burger opens the drawer on mobile. On desktop the same list is a
 * sticky left sidebar and the burger is hidden, exactly as the design does
 * it. There is no bottom bar: that was my invention and it is gone.
 *
 * Client has no drawer at all — its four destinations fit the nav row, and
 * Track and Appointments are reached from Home, as the design intends.
 */
$user = Auth::user();
$role = Auth::role();

// A dead session must not render a half-built page.
//
// If the session ends while a request is already in flight, every value this
// layout depends on becomes null: the navigation is built from $role, so it
// disappeared, and the profile panel was left open over a page with no way
// out of it. Sending the person to the log-in screen is the honest outcome
// and it is what they would have to do anyway.
if ($user === null || $role === null) {
    Session::flash('error', 'Nag-expire ang inyong session. Mag-log in po muli.');
    header('Location: ' . url('login'));
    exit;
}

// Row 2 — always visible. Same three for every role.
$topNav = match ($role) {
    'client' => [
        'Settings'  => 'client/settings',
        'Home'      => 'client/home',
        'Alerts'    => 'client/notifications',
        'Bulletin'  => 'client/bulletin',
        'Analytics'  => 'client/analytics',
    ],
    'employee' => [
        'Home'     => 'employee/home',
        'Alerts'   => 'employee/alerts',
        'Bulletin' => 'employee/bulletin',
        'Analytics'  => 'employee/analytics',
    ],
    'admin' => [
        'Home'     => 'admin/home',
        'Alerts'   => 'admin/alerts',
        'Bulletin' => 'admin/bulletin',
        'Analytics'  => 'admin/analytics',
    ],
    'superadmin' => [
        'Home'     => 'superadmin/home',
        'Alerts'   => 'superadmin/alerts',
        'Bulletin' => 'superadmin/bulletin',
        'Analytics'  => 'superadmin/analytics',
    ],
    default => [],
};

// Drawer / sidebar — everything else. Empty for client by design.
$drawer = match ($role) {
    'employee' => [
        'Cases'      => 'employee/cases',
        'Citizens'   => 'employee/citizens',
        'Categories' => 'employee/categories',
        'Employees'  => 'employee/employees',
        'Forms'      => 'employee/forms',
        'Settings'   => 'employee/settings',
    ],
    'admin' => [
        'Cases'      => 'admin/cases',
        'Citizens'   => 'admin/citizens',
        'Employees'  => 'admin/employees',
        'Categories' => 'admin/categories',
        'Forms'      => 'admin/forms',
        'Reports'    => 'admin/reports',
        'Audit Logs' => 'admin/audit',
        'Settings'   => 'admin/settings',
    ],
    'superadmin' => [
        'City Cases'     => 'superadmin/cases',
        'Citizens'       => 'superadmin/citizens',
        'Barangays'      => 'superadmin/barangays',
        'Categories'     => 'superadmin/categories',
        'Forms'          => 'superadmin/forms',
        'Reports'        => 'superadmin/reports',
        'Audit Logs'     => 'superadmin/audit',
        'Permissions'    => 'superadmin/permissions',
        'Configurations' => 'superadmin/configurations',
        'Settings'       => 'superadmin/settings',
    ],
    default => [],
};

$roleLabel = match ($role) {
    'client' => 'Resident', 'employee' => 'Staff',
    'admin' => 'Brgy. Secretary', 'superadmin' => 'City Admin', default => '',
};

// Both come from Auth, cached per request — a view never queries.
$initials      = Auth::initials();
$brgyName      = Auth::barangayName();
$settingsRoute = $role . '/settings';
?>
<!DOCTYPE html>
<html lang="tl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? APP_NAME) ?></title>
<link rel="icon" type="image/png" sizes="32x32" href="<?= asset('images/favicon-32.png') ?>">
<?php include VIEW_PATH . '/partials/pwa_head.php'; ?>
<link rel="stylesheet" href="<?= asset('css/ds.css') ?>">
<link rel="stylesheet" href="<?= asset('css/barcom.css') ?>">
</head>
<body<?= !empty($user['dark_mode']) ? ' class="dark"' : '' ?>>

<div class="app-shell">

  <div class="app-top">
    <header class="app-header">
      <a class="brand" href="<?= url(Auth::homeRoute()) ?>">
        <?php // The seal itself, not a letter standing in for it. ?>
        <img class="brand-logo" src="<?= asset('images/barcom-logo-96.png') ?>"
             alt="" width="40" height="40">
        <span class="brand-text">
          <span class="brand-name"><?= APP_NAME ?></span>
          <span class="brand-tagline"><?= e($roleLabel) ?> · <?= e($brgyName) ?></span>
        </span>
      </a>

      <!--
        Profile menu. The avatar is a button, not a link: tapping it opens a
        dropdown holding the account email (which goes to Settings) and Log
        Out. This is the primary way out of the app for every role, which is
        why the sidebar and drawer no longer carry their own Log Out.
      -->
      <?php // Beside the profile menu: a preference, kept small, always
            // reachable without opening a menu first. ?>
      <?php $langSwitchId = 'app'; include VIEW_PATH . '/partials/language_switch.php'; ?>

      <div class="profile-menu">
        <button type="button" class="header-user" data-profile-toggle
                aria-haspopup="true" aria-expanded="false" aria-controls="profile-dropdown">
          <span class="header-user-text">
            <span class="header-user-name"><?= e(Auth::fullName()) ?></span>
            <span class="header-user-role"><?= e($user['position'] ?? $roleLabel) ?></span>
          </span>
          <span class="avatar"><?= e($initials) ?></span>
          <span class="caret" aria-hidden="true"></span>
        </button>

        <div class="profile-dropdown" id="profile-dropdown" role="menu" hidden data-profile-dropdown>
          <a class="profile-item" role="menuitem" href="<?= url($settingsRoute) ?>">
            <span class="profile-item-email"><?= e($user['email']) ?></span>
            <span class="profile-item-sub">Tingnan ang Settings</span>
          </a>

          <a class="profile-item" role="menuitem" href="<?= url('help') ?>"><?= e(t('Help Center')) ?></a>

          <div class="hr"></div>

          <form method="post" action="<?= url('logout') ?>">
            <?= csrfField() ?>
            <button type="submit" class="profile-item profile-item-logout" role="menuitem">Log Out</button>
          </form>
        </div>
      </div>
    </header>

    <nav class="top-nav<?= $drawer ? ' has-burger' : '' ?>">
      <?php if ($drawer): ?>
        <button type="button" class="burger" title="Menu" aria-label="Menu"
                aria-expanded="false" data-drawer-open>
          <span class="burger-bars"><span></span><span></span><span></span></span>
        </button>
      <?php endif; ?>

      <?php
        // Unread alerts are counted once for the whole layout rather than per
        // link, so every page pays one query and no page pays two.
        $unreadAlerts = Auth::check() ? (new Notification())->unreadCount(Auth::id()) : 0;
      ?>
      <?php foreach ($topNav as $label => $route): ?>
        <a href="<?= url($route) ?>" class="top-nav-link<?= isActive($route) ? ' is-active' : '' ?>">
          <?= e(t($label)) ?>
          <?php if ($label === 'Alerts' && $unreadAlerts): ?>
            <span class="alert-badge"><?= $unreadAlerts > 99 ? '99+' : (int) $unreadAlerts ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
  </div>

  <div class="app-body">

    <?php if ($drawer): ?>
      <!-- Desktop sidebar. The drawer below shows the same list on mobile. -->
      <aside class="side-nav">
        <span class="side-nav-kicker">Side dashboard</span>
        <?php foreach ($drawer as $label => $route): ?>
          <a href="<?= url($route) ?>" class="side-nav-link<?= isActive($route) ? ' is-active' : '' ?>">
            <span><?= e(t($label)) ?></span>
          </a>
        <?php endforeach; ?>
        <!-- No Log Out here: it lives in the profile menu in the header. -->
      </aside>
    <?php endif; ?>

    <div class="app-main">
      <?php if ($msg = Session::getFlash('success')): ?>
        <div class="flash flash-success"><?= e($msg) ?></div>
      <?php endif; ?>
      <?php if ($msg = Session::getFlash('error')): ?>
        <div class="flash flash-error"><?= e($msg) ?></div>
      <?php endif; ?>

      <?= $content ?>
    </div>

  </div>
</div>

<?php if ($drawer): ?>
  <!-- Mobile drawer. Hidden until the burger is tapped; closes on the
       backdrop, on Escape, or on choosing a destination. -->
  <div class="drawer-backdrop" hidden data-drawer-backdrop>
    <nav class="drawer" aria-label="Menu">
      <div class="drawer-head">
        <img class="brand-logo" src="<?= asset('images/barcom-logo-96.png') ?>"
             alt="" width="40" height="40">
        <span class="brand-text">
          <span class="drawer-name"><?= e(Auth::fullName()) ?></span>
          <span class="drawer-role"><?= e($user['position'] ?? $roleLabel) ?></span>
        </span>
      </div>
      <div class="drawer-list">
        <?php foreach ($drawer as $label => $route): ?>
          <a href="<?= url($route) ?>" class="side-nav-link<?= isActive($route) ? ' is-active' : '' ?>">
            <span><?= e(t($label)) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
      <!-- No Log Out here either — see the profile menu in the header. -->
    </nav>
  </div>
<?php endif; ?>

<script src="<?= asset('js/barcom.js') ?>"></script>
</body>
</html>
