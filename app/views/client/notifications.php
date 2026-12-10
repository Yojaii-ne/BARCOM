<main class="page">
  <div class="section-head">
    <div>
      <span class="page-kicker">Notifications</span>
      <h2 class="page-title">Mga abiso.</h2>
    </div>
    <form method="post" action="<?= url('client/notifications/read') ?>">
      <?= csrfField() ?>
      <button type="submit" class="btn btn-ghost">Mark all read</button>
    </form>
  </div>

  <div class="row-list">
    <?php foreach ($notifications as $n): ?>
      <a class="row" style="<?= $n['is_read'] ? '' : 'background: var(--color-accent-100);' ?>"
         href="<?= $n['complaint_id'] ? url('client/complaint/' . $n['complaint_id']) : url('client/notifications') ?>">
        <span class="row-main">
          <span class="row-title"><?= e($n['title']) ?></span>
          <span class="row-note"><?= e($n['body']) ?></span>
          <span class="row-meta"><?= e(timeAgo($n['created_at'])) ?></span>
        </span>
        <?php if (!$n['is_read']): ?>
          <span class="tag tag-accent">Bago</span>
        <?php endif; ?>
      </a>
    <?php endforeach; ?>

    <?php if (!$notifications): ?>
      <div class="empty">
        <p class="empty-title">Wala pang abiso.</p>
        <p class="empty-note">Makikita rito ang bawat update sa inyong mga kaso.</p>
      </div>
    <?php endif; ?>
  </div>
</main>
