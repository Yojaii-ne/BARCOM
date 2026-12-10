<?php
/**
 * Shared between the Employee and the Admin. $routePrefix decides which
 * role's routes the forms post to; it defaults to 'employee' so the
 * employee screens work unchanged, and the admin wrapper sets it to 'admin'.
 */
$rp = $routePrefix ?? 'employee';
?>
<main class="page">
  <div class="section-head">
    <div>
      <span class="page-kicker">Bulletin</span>
      <h2 class="page-title">Mga anunsyo ng barangay.</h2>
    </div>
    <a class="btn btn-secondary" href="<?= url($rp . '/bulletin') ?>?archived=<?= $showArchived ? '0' : '1' ?>">
      <?= $showArchived ? 'Itago ang archived' : 'Ipakita ang archived' ?>
    </a>
  </div>

  <form method="post" action="<?= url($rp . '/bulletin/post') ?>" class="box">
    <?= csrfField() ?>
    <h6 style="margin:0">Bagong post</h6>
    <div class="form-grid">
      <div class="field">
        <label for="post_type">Uri</label>
        <select class="input" id="post_type" name="post_type">
          <option value="Announcement">Announcement</option>
          <option value="Advisory">Advisory</option>
          <option value="Report">Report</option>
        </select>
      </div>
      <div class="field">
        <label for="title">Pamagat</label>
        <input class="input" id="title" name="title" required>
      </div>
      <div class="field field-wide">
        <label for="body">Nilalaman</label>
        <textarea class="input" id="body" name="body" required></textarea>
      </div>
    </div>
    <label class="checkbox"><input type="checkbox" name="is_pinned" value="1"><span>I-pin sa itaas</span></label>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Ilathala</button></div>
  </form>

  <div class="stack">
    <?php foreach ($posts as $p): ?>
      <article class="box">
        <div class="cluster">
          <span class="tag tag-accent"><?= e($p['post_type']) ?></span>
          <?php if ($p['is_pinned']): ?><span class="tag tag-outline">Pinned</span><?php endif; ?>
          <?php if ($p['is_archived']): ?><span class="tag tag-neutral">Archived</span><?php endif; ?>
          <span class="row-meta push"><?= e(timeAgo($p['created_at'])) ?></span>
        </div>
        <h4 style="margin:0"><?= e($p['title']) ?></h4>
        <p style="margin:0;white-space:pre-wrap"><?= e($p['body']) ?></p>
        <span class="row-meta">
          <?= e($p['author_name']) ?> · <?= e($p['barangay_name'] ?? 'City-wide') ?>
        </span>
      </article>
    <?php endforeach; ?>
    <?php if (!$posts): ?>
      <div class="empty">
        <p class="empty-title">Walang post.</p>
        <p class="empty-note">Gamitin ang composer sa itaas.</p>
      </div>
    <?php endif; ?>
  </div>
</main>
