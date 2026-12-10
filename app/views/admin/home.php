<main class="page">

  <div>
    <span class="page-kicker"><?= e($todayLabel) ?></span>
    <h2 class="page-title">Magandang araw, <?= e($firstName) ?>.</h2>
    <p class="page-sub">
      <?= (int) $activeTotal ?> aktibong kaso
      <?php if ($unread): ?>
        · <a href="<?= url('admin/alerts') ?>" style="color:var(--color-accent-700)">
            <?= (int) $unread ?> bagong abiso
          </a>
      <?php endif; ?>
    </p>
  </div>

  <div class="quick-grid">
    <a class="quick-tile quick-tile-accent" href="<?= url('admin/cases') ?>">
      <span class="quick-kicker">Quick action 1</span>
      <span class="quick-label">Cases Board</span>
      <span class="quick-note"><?= (int) $activeTotal ?> active cases</span>
    </a>
    <a class="quick-tile quick-tile-surface" href="<?= url('admin/employees') ?>">
      <span class="quick-kicker">Quick action 2</span>
      <span class="quick-label">Employees</span>
      <span class="quick-note">Desks, accounts at archive</span>
    </a>
  </div>

  <?php $routePrefix = 'admin'; include VIEW_PATH . '/partials/upcoming.php'; ?>

</main>
