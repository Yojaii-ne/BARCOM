<main class="page">
  <div>
    <span class="page-kicker"><?= e($todayLabel) ?></span>
    <h2 class="page-title">Magandang araw, <?= e($firstName) ?>.</h2>
    <p class="page-sub"><?= (int) $activeTotal ?> aktibong kaso · <?= (int) $unread ?> hindi pa nababasang alerts</p>
  </div>

  <div class="quick-grid">
    <a class="quick-tile quick-tile-accent" href="<?= url('employee/idl') ?>">
      <span class="quick-kicker">Quick action 1</span>
      <span class="quick-label">Log an Incident</span>
      <span class="quick-note">Incident Log Form</span>
    </a>
    <a class="quick-tile quick-tile-surface" href="<?= url('employee/cases') ?>">
      <span class="quick-kicker">Quick action 2</span>
      <span class="quick-label">Cases Board</span>
      <span class="quick-note"><?= (int) $activeTotal ?> active cases</span>
    </a>
  </div>

  <?php $routePrefix = 'employee'; include VIEW_PATH . '/partials/upcoming.php'; ?>

  <div>
    <div class="section-head">
      <h6 style="margin:0">Naghihintay ng pagsusuri</h6>
      <a class="btn btn-ghost" href="<?= url('employee/cases/status/Pending') ?>">View all →</a>
    </div>
    <div class="row-list">
      <?php foreach (array_slice($urgent, 0, 5) as $c): [$sb, $sf] = severityColors($c['severity']); ?>
        <a class="row" href="<?= url('employee/case/' . $c['id']) ?>">
          <span class="row-main">
            <span class="row-trk"><?= e($c['tracking_no']) ?></span>
            <span class="cluster">
              <span class="row-title"><?= e($c['category_name'] ?? 'Uncategorized') ?></span>
              <?php if ($c['is_confidential']): ?><span class="badge-confidential">Confidential</span><?php endif; ?>
            </span>
            <span class="row-meta">
              <?= e($c['is_anonymous'] ? 'Anonymous' : ($c['complainant_name'] ?? 'Walk-in')) ?>
              · <?= e(timeAgo($c['created_at'])) ?>
            </span>
          </span>
          <span class="tag" style="background: <?= $sb ?>; color: <?= $sf ?>;"><?= e($c['severity']) ?></span>
        </a>
      <?php endforeach; ?>
      <?php if (!$urgent): ?>
        <div class="empty">
          <p class="empty-title">Walang naghihintay na kaso.</p>
          <p class="empty-note">Lahat ng bagong reklamo ay nasuri na.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

</main>
