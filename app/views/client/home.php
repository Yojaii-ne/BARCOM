<main class="page">

  <div>
    <span class="page-kicker"><?= e($todayLabel) ?></span>
    <h2 class="page-title">Magandang araw, <?= e($firstName) ?>.</h2>
    <p class="page-sub">Ano ang maitutulong namin sa inyo ngayon?</p>
  </div>

  <?php if ($actionable): ?>
    <div class="action-panel">
      <div class="action-panel-head">
        <span class="action-panel-title"><?= count($actionable) ?> kaso ang naghihintay sa inyo</span>
        <span class="action-panel-note">Kayo ang susunod na kikilos.</span>
      </div>
      <div class="row-list">
        <?php foreach ($actionable as $c): [$bg, $fg] = statusColors($c['status']); ?>
          <a class="row" href="<?= url('client/complaint/' . $c['id']) ?>">
            <span class="row-main">
              <span class="row-title"><?= e($c['category_name'] ?? 'Uncategorized') ?></span>
              <span class="row-note"><?= e($c['client_action_note'] ?: 'Kailangan ng inyong tugon.') ?></span>
            </span>
            <span class="tag" style="background: <?= $bg ?>; color: <?= $fg ?>;"><?= e($c['status']) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <div class="quick-grid">
    <a class="quick-tile quick-tile-accent" href="<?= url('client/complaint/new') ?>">
      <span class="quick-kicker">Quick action 1</span>
      <span class="quick-label">File a Complaint</span>
      <span class="quick-note">Magsumite ng bagong hinaing</span>
    </a>
    <a class="quick-tile quick-tile-surface" href="<?= url('client/track') ?>">
      <span class="quick-kicker">Quick action 2</span>
      <span class="quick-label">Track your Complaints</span>
      <span class="quick-note">
        <?= (int) $activeCount ?> active · <?= (int) $totalCount ?> total · <?= count($actionable) ?> need your action
      </span>
    </a>
  </div>

  <?php $routePrefix = 'client'; include VIEW_PATH . '/partials/upcoming.php'; ?>

  <div>
    <div class="section-head">
      <h6 style="margin:0">Recent Activity</h6>
      <a class="btn btn-ghost" href="<?= url('client/track') ?>">All complaints →</a>
    </div>
    <div class="row-list">
      <?php foreach ($recent as $c): [$bg, $fg] = statusColors($c['status']); ?>
        <a class="row" href="<?= url('client/complaint/' . $c['id']) ?>">
          <span class="row-main">
            <span class="row-trk"><?= e($c['tracking_no']) ?></span>
            <span class="row-title"><?= e($c['category_name'] ?? 'Uncategorized') ?></span>
            <span class="row-meta"><?= e(timeAgo($c['updated_at'])) ?></span>
          </span>
          <span class="tag" style="background: <?= $bg ?>; color: <?= $fg ?>; align-self:flex-start;"><?= e($c['status']) ?></span>
        </a>
      <?php endforeach; ?>
      <?php if (!$recent): ?>
        <div class="empty">
          <p class="empty-title">Wala pa kayong naisusumiteng reklamo.</p>
          <p class="empty-note">Pindutin ang “File a Complaint” para magsimula.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

</main>
