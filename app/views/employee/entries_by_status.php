<?php [$bg, $fg] = statusColors($status); ?>
<main class="page">
  <a class="btn btn-ghost" style="align-self:flex-start" href="<?= url('employee/cases') ?>?tab=<?= e($tab) ?>">← Cases board</a>

  <div class="cluster">
    <h2 class="page-title" style="margin:0">Entries by status</h2>
    <span class="tag" style="background: <?= $bg ?>; color: <?= $fg ?>; font-size:12.5px; padding:6px 14px;"><?= e($status) ?></span>
  </div>

  <?php
    // Every control posts together so the URL stays shareable, and the sort
    // genuinely reorders the list — it is the primary ORDER BY, not a
    // tiebreak behind priority.
    $catOptions = ['' => 'All categories', 'none' => 'Uncategorized'];
    foreach ($categories as $c) { $catOptions[$c['id']] = $c['name']; }
    $scopeOptions = array_combine($scopes, $scopes);

    $filter = [
      'action' => url('employee/cases/status/' . rawurlencode($status)),
      'search' => ['name'=>'q', 'value'=>$filters['search'],
                   'placeholder'=>'Tracking number, category, location, complainant…'],
      'selects' => [
        ['name'=>'sort', 'label'=>'Sort', 'value'=>$filters['sort'],
         'options'=>['Newest'=>'Newest first', 'Oldest'=>'Oldest first']],
        ['name'=>'scope', 'label'=>'Show', 'value'=>$filters['scope'], 'options'=>$scopeOptions],
        ['name'=>'category', 'label'=>'Category',
         'value'=>$filters['category'] === 'none' ? 'none' : ($filters['category'] ?: ''),
         'options'=>$catOptions],
      ],
      'hidden'      => ['tab' => $tab],
      'count'       => count($complaints),
      'count_label' => 'entries',
    ];
    include VIEW_PATH . '/partials/filter_bar.php';
  ?>

  <div class="row-list">
    <?php foreach ($complaints as $c): ?>
      <a class="row" style="min-height:78px;padding:15px 2px" href="<?= url('employee/case/' . $c['id']) ?>">
        <span class="row-main">
          <span class="row-trk"><?= e($c['tracking_no']) ?></span>
          <span class="cluster">
            <span class="row-title" style="font-size:16px"><?= e($c['category_name'] ?? 'Uncategorized') ?></span>
            <?php if ($c['is_confidential']): ?><span class="badge-confidential">Confidential</span><?php endif; ?>
          </span>
          <span class="row-meta">
            <span><?= e($c['is_anonymous'] ? 'Anonymous' : ($c['complainant_name'] ?? 'Walk-in')) ?></span><span>·</span>
            <span><?= e($c['barangay_name']) ?></span><span>·</span>
            <span>Severity: <?= e($c['severity']) ?></span><span>·</span>
            <span><?= e(timeAgo($c['updated_at'])) ?></span>
          </span>
        </span>
        <span class="tag" style="background: <?= $bg ?>; color: <?= $fg ?>;"><?= e($c['status']) ?></span>
      </a>
    <?php endforeach; ?>

    <?php if (!$complaints): ?>
      <div class="empty">
        <p class="empty-title">Walang entry sa status na ito.</p>
        <p class="empty-note">Subukang baguhin ang Show filter o ang search.</p>
      </div>
    <?php endif; ?>
  </div>
</main>
