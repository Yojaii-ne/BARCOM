<main class="page">
  <div class="section-head">
    <div>
      <span class="page-kicker">City Bulletin</span>
      <h2 class="page-title">Anunsyo sa buong lungsod.</h2>
    </div>
    <a class="btn btn-secondary" href="<?= url('superadmin/bulletin') ?>?archived=<?= $showArchived ? '0' : '1' ?>">
      <?= $showArchived ? 'Itago ang archived' : 'Ipakita ang archived' ?>
    </a>
  </div>

  <form method="post" action="<?= url('superadmin/bulletin/post') ?>" class="box">
    <?= csrfField() ?>
    <h6 style="margin:0">Bagong post — aabot sa lahat ng barangay</h6>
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
    <div class="form-actions"><button type="submit" class="btn btn-primary">Ilathala sa lungsod</button></div>
  </form>

  <div class="stack">
    <?php foreach ($posts as $p): ?>
      <article class="box">
        <div class="cluster">
          <span class="tag tag-accent"><?= e($p['post_type']) ?></span>
          <?php if ($p['is_pinned']): ?><span class="tag tag-outline">Pinned</span><?php endif; ?>
          <?php if ($p['is_archived']): ?><span class="tag tag-neutral">Archived</span><?php endif; ?>
          <?php if ($p['barangay_name']): ?>
            <!-- Whose announcement this is. A city-wide post has no barangay. -->
            <span class="tag tag-outline" style="font-size:10.5px">
              Barangay <?= e($p['barangay_name']) ?>
            </span>
          <?php else: ?>
            <span class="tag tag-accent" style="font-size:10.5px">Buong lungsod</span>
          <?php endif; ?>
          <form method="post" action="<?= url('superadmin/bulletin/archive') ?>"
                style="display:inline;margin-left:auto"
                data-confirm-submit="<?= $p['is_archived']
                      ? 'Ibabalik ito sa bulletin. Magpatuloy?'
                      : 'Hindi na ito makikita ng mga residente. Magpatuloy?' ?>">
            <?= csrfField() ?>
            <input type="hidden" name="post_id" value="<?= e($p['id']) ?>">
            <input type="hidden" name="archived" value="<?= $p['is_archived'] ? '0' : '1' ?>">
            <button type="submit" class="btn btn-ghost" style="min-height:36px;font-size:12px">
              <?= $p['is_archived'] ? 'Restore' : 'Archive' ?>
            </button>
          </form>
          <span class="row-meta push"><?= e(timeAgo($p['created_at'])) ?></span>
        </div>
        <h4 style="margin:0"><?= e($p['title']) ?></h4>
        <p style="margin:0;white-space:pre-wrap"><?= e($p['body']) ?></p>
        <span class="row-meta"><?= e($p['author_name']) ?> · <?= e($p['barangay_name'] ?? 'City-wide') ?></span>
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
