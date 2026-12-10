<main class="page page-narrow">
  <div>
    <span class="page-kicker">Suggestions</span>
    <h2 class="page-title">Mungkahi sa Superadmin.</h2>
  </div>

  <form method="post" action="<?= url('employee/suggestions/submit') ?>" class="box">
    <?= csrfField() ?>
    <div class="field">
      <label for="subject">Paksa</label>
      <input class="input" id="subject" name="subject" required>
    </div>
    <div class="field">
      <label for="body">Nilalaman</label>
      <textarea class="input" id="body" name="body" required></textarea>
    </div>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Ipasa</button></div>
  </form>

  <div class="row-list">
    <?php foreach ($suggestions as $s): ?>
      <div class="row" style="cursor:default">
        <span class="row-main">
          <span class="row-title"><?= e($s['subject']) ?></span>
          <span class="row-note"><?= e($s['body']) ?></span>
          <?php if ($s['response']): ?>
            <span class="timeline-internal"><strong>Sagot:</strong> <?= e($s['response']) ?></span>
          <?php endif; ?>
          <span class="row-meta"><?= e(timeAgo($s['created_at'])) ?></span>
        </span>
        <span class="tag tag-outline"><?= e($s['status']) ?></span>
      </div>
    <?php endforeach; ?>
    <?php if (!$suggestions): ?>
      <div class="empty">
        <p class="empty-title">Wala pa kayong naipapasang mungkahi.</p>
        <p class="empty-note">Gamitin ang form sa itaas.</p>
      </div>
    <?php endif; ?>
  </div>
</main>
