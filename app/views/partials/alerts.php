<?php
/**
 * Alerts — notifications, and the two queues that used to sit on the home
 * page. They belong here: both are things waiting on the reader, which is
 * what an alert is.
 *
 * $decisions and $escalations are passed only for the Admin; the employee
 * screen renders without them.
 */
$rp = $routePrefix ?? 'employee';
$decisions   = $decisions   ?? [];
$escalations = $escalations ?? [];
$unread      = $unread      ?? 0;
?>
<main class="page">

  <div class="section-head">
    <div>
      <span class="page-kicker">Alerts</span>
      <h2 class="page-title" style="margin:4px 0 0">
        Mga abiso
        <?php if ($unread): ?>
          <span class="alert-badge"><?= (int) $unread ?></span>
        <?php endif; ?>
      </h2>
    </div>
    <?php if ($unread): ?>
      <form method="post" action="<?= url($rp . '/alerts/read') ?>">
        <?= csrfField() ?>
        <button type="submit" class="btn btn-ghost">Mark all read</button>
      </form>
    <?php endif; ?>
  </div>

  <?php if ($decisions): ?>
    <div>
      <div class="section-head">
        <h6 style="margin:0">Naghihintay ng inyong desisyon</h6>
        <span class="row-meta"><?= count($decisions) ?> na-raise ng staff</span>
      </div>
      <div class="row-list">
        <?php foreach ($decisions as $c): ?>
          <a class="row" href="<?= url($rp . '/case/' . $c['id']) ?>">
            <span class="row-main">
              <span class="row-trk"><?= e($c['tracking_no']) ?></span>
              <span class="cluster">
                <span class="row-title"><?= e($c['category_name'] ?: 'Uncategorized') ?></span>
                <?php if ($c['is_confidential']): ?><span class="badge-confidential">Confidential</span><?php endif; ?>
              </span>
              <?php if (!empty($c['raise_note'])): ?>
                <span class="row-note"><?= e($c['raise_note']) ?></span>
              <?php endif; ?>
              <span class="row-meta">
                <?= e($c['raised_by_name'] ?: 'Staff') ?> · <?= e(timeAgo($c['raised_at'] ?: $c['updated_at'])) ?>
              </span>
            </span>
            <span class="tag tag-accent">Raised</span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($escalations): ?>
    <div>
      <div class="section-head">
        <h6 style="margin:0">Naghihintay ng pag-apruba ng escalation</h6>
        <span class="row-meta"><?= count($escalations) ?> naghihintay</span>
      </div>
      <div class="row-list">
        <?php foreach ($escalations as $c): ?>
          <a class="row" href="<?= url($rp . '/case/' . $c['id']) ?>">
            <span class="row-main">
              <span class="row-trk"><?= e($c['tracking_no']) ?></span>
              <span class="row-title"><?= e($c['category_name'] ?: 'Uncategorized') ?></span>
              <span class="row-meta"><?= e(timeAgo($c['updated_at'])) ?></span>
            </span>
            <span class="tag tag-outline">Forwarded</span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <div>
    <?php if ($decisions || $escalations): ?>
      <div class="section-head"><h6 style="margin:0">Mga notification</h6></div>
    <?php endif; ?>

    <div class="row-list">
      <?php foreach ($notifications as $n): ?>
        <a class="row" style="<?= $n['is_read'] ? '' : 'background: var(--color-accent-100);' ?>"
           href="<?= $n['complaint_id'] ? url($rp . '/case/' . $n['complaint_id']) : url($rp . '/alerts') ?>">
          <span class="row-main">
            <span class="cluster">
              <span class="row-title"><?= e($n['title']) ?></span>
              <?php if (!$n['is_read']): ?><span class="tag tag-accent" style="font-size:10.5px">Bago</span><?php endif; ?>
            </span>
            <?php if (!empty($n['body'])): ?><span class="row-note"><?= e($n['body']) ?></span><?php endif; ?>
            <span class="row-meta"><?= e(timeAgo($n['created_at'])) ?></span>
          </span>
        </a>
      <?php endforeach; ?>

      <?php if (!$notifications): ?>
        <div class="empty">
          <p class="empty-title">Walang abiso.</p>
          <p class="empty-note">Lilitaw dito ang bawat update sa inyong mga kaso.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

</main>
