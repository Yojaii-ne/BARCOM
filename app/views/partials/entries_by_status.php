<?php
/**
 * The cases at one status, shared by the Admin and the Superadmin.
 *
 * $barangays is passed only by the Superadmin, who alone can look across
 * more than one.
 */
$rp = $routePrefix ?? 'admin';
$barangays = $barangays ?? [];
// The Superadmin has no "Show" scope: their question is which barangay.
$scopes = $scopes ?? [];
[$bg, $fg] = statusColors($status);
?>
<main class="page">
  <a class="btn btn-ghost" style="align-self:flex-start" href="<?= url($rp . '/cases') ?>?tab=<?= e($tab) ?>">← Cases board</a>

  <div class="cluster">
    <h2 class="page-title" style="margin:0">Entries by status</h2>
    <span class="tag" style="background: <?= $bg ?>; color: <?= $fg ?>; font-size:12.5px; padding:6px 14px;"><?= e($status) ?></span>
  </div>

  <?php
    // The same filter bar the board uses, so a tile opens a list filtered the
    // way the board was, and the tab is carried through.
    $catOptions = ['' => 'All categories', 'none' => 'Uncategorized'];
    foreach ($categories as $c) { $catOptions[$c['id']] = $c['name']; }

    $filter = [
      'action' => url($rp . '/cases/status/' . rawurlencode($status)),
      'search' => ['name'=>'q', 'value'=>$filters['search'],
                   'placeholder'=>'Tracking number, category, location, complainant…'],
      'selects' => [
        ['name'=>'sort', 'label'=>'Sort', 'value'=>$filters['sort'],
         'options'=>['Newest'=>'Newest first', 'Oldest'=>'Oldest first']],
        ...($scopes ? [[
          'name' => 'scope', 'label' => 'Show',
          'value' => $filters['scope'] ?? 'All cases',
          'options' => array_combine($scopes, $scopes),
        ]] : []),
        ...($barangays ? [[
          'name' => 'barangay', 'label' => 'Barangay',
          'value' => $barangayId ?: '',
          'options' => ['' => 'All barangays']
                       + array_column($barangays, 'name', 'id'),
        ]] : []),
        ['name'=>'category', 'label'=>'Category',
         'value'=>$filters['category'] === 'none' ? 'none' : ($filters['category'] ?: ''),
         'options'=>$catOptions],
      ],
      'hidden'      => ['tab' => $tab]
                       + (!empty($barangayId) ? ['barangay' => $barangayId] : []),
      'count'       => count($complaints),
      'count_label' => 'entries',
    ];
    include VIEW_PATH . '/partials/filter_bar.php';
  ?>

  <?php include VIEW_PATH . '/partials/entry_forms_overview.php'; ?>

  <div class="row-list">
    <?php foreach ($complaints as $c): ?>
      <a class="row row-lg" href="<?= url($rp . '/case/' . $c['id']) ?>">
        <span class="row-main">
          <span class="row-trk"><?= e($c['tracking_no']) ?></span>
          <span class="cluster">
            <span class="row-title" style="font-size:16px"><?= e($c['category_name'] ?? 'Uncategorized') ?></span>
            <?php if (empty($c['is_restricted'])): ?>
              <span class="tag tag-outline" style="font-size:10.5px"><?= e(t('Case type')) ?>: <?= e($c['case_class'] ?: t('Not set yet')) ?></span>
            <?php endif; ?>
            <?php if ($c['is_confidential']): ?><span class="badge-confidential">Confidential</span><?php endif; ?>
            <?php if (!empty($c['is_restricted'])): ?><span class="tag tag-accent">Restricted</span><?php endif; ?>
          </span>
          <span class="row-meta">
            <span><?= e($c['is_anonymous'] ? 'Anonymous' : ($c['complainant_name'] ?? 'Walk-in')) ?></span><span>·</span>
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
        <p class="empty-note">Subukang baguhin ang search o ang sort.</p>
      </div>
    <?php endif; ?>
  </div>
</main>
