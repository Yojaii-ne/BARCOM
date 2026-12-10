<main class="page">

  <div>
    <h2 class="page-title" style="margin:0 0 4px">Track your Complaints</h2>
    <p class="page-sub"><?= e(t('Search a tracking number, or pick a status.')) ?></p>
  </div>

  <?php
    // Derived here rather than passed in: both are presentation concerns.
    $actionable = array_values(array_filter($complaints, fn($c) => !empty($c['needs_client_action'])));
    $isFiltered = $filters['status'] !== '' || $filters['barangay'] !== 0
               || $filters['search'] !== '' || $filters['sort'] !== 'New';
  ?>
  <?php if ($actionable): ?>
    <!-- Cases waiting on the resident, lifted to the top so they are not
         buried under the filters. -->
    <div class="action-panel">
      <div class="action-panel-head">
        <span class="action-panel-title">Needs your action</span>
        <span class="action-panel-note">
          <?= count($actionable) ?> <?= count($actionable) === 1 ? 'entry' : 'entries' ?>
        </span>
      </div>
      <div class="row-list">
        <?php foreach ($actionable as $c): [$bg, $fg] = statusColors($c['status']); ?>
          <a class="row" href="<?= url('client/complaint/' . $c['id']) ?>">
            <span class="row-main">
              <span class="row-trk"><?= e($c['tracking_no']) ?></span>
              <span class="row-title"><?= e($c['category_name'] ?? 'Uncategorized') ?></span>
              <span class="row-note"><?= e($c['client_action_note'] ?: 'Kailangan ng inyong tugon.') ?></span>
            </span>
            <span class="tag" style="background: <?= $bg ?>; color: <?= $fg ?>;"><?= e($c['status']) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <?php
    // The same filter bar every list screen uses, so Track cannot drift away
    // from the employee and superadmin boards.
    $brgyOptions = ['' => 'All barangays'];
    foreach ($barangaysFiled as $b) { $brgyOptions[$b['id']] = $b['name']; }

    $filter = [
      'action' => url('client/track'),
      'search' => [
        'name'        => 'q',
        'value'       => $filters['search'],
        'placeholder' => 'Search tracking number, category, location…',
      ],
      'selects' => [
        ['name'=>'barangay', 'label'=>'Barangay submission',
         'value'=>$filters['barangay'] ?: '', 'options'=>$brgyOptions],
        ['name'=>'status', 'label'=>'Status', 'value'=>$filters['status'],
         'options'=>['' => 'All statuses'] + array_combine($statuses, $statuses)],
        ['name'=>'sort', 'label'=>'Sort', 'value'=>$filters['sort'],
         'options'=>['New'=>'New — latest transaction first',
                     'Recent'=>'Recent — oldest first']],
      ],
      'count'       => count($complaints),
      'count_label' => 'complaint entries',
    ];
    include VIEW_PATH . '/partials/filter_bar.php';
  ?>

  <div class="row-list">
    <?php foreach ($complaints as $c): [$bg, $fg] = statusColors($c['status']); ?>
      <a class="row row-lg" href="<?= url('client/complaint/' . $c['id']) ?>">
        <span class="row-main">
          <span class="row-trk"><?= e($c['tracking_no']) ?></span>
          <span class="row-title" style="font-size:16px"><?= e($c['category_name'] ?? 'Uncategorized') ?></span>
          <?php // The case type, from the moment it is filed (Pending onward).
                // Hidden once the barangay has invalidated the form. ?>
          <?php if (!empty($c['case_class']) && ($c['form_status'] ?? '') !== 'invalidated'): ?>
            <span class="row-meta"><?= e(t('Case type')) ?>: <?= e($c['case_class']) ?></span>
          <?php endif; ?>
          <span class="row-meta">
            <span><?= e($c['barangay_name']) ?></span><span>·</span>
            <span><?= e(timeAgo($c['updated_at'])) ?></span>
          </span>
          <?php if ($c['needs_client_action']): ?>
            <span class="row-todo"><?= e($c['client_action_note'] ?: 'Kailangan ng inyong tugon.') ?></span>
          <?php endif; ?>
        </span>
        <span class="tag" style="background: <?= $bg ?>; color: <?= $fg ?>;"><?= e($c['status']) ?></span>
      </a>
    <?php endforeach; ?>

    <?php if (!$complaints): ?>
      <div class="empty">
        <p class="empty-title">Walang nahanap.</p>
        <p class="empty-note">Subukang baguhin ang status filter o ang barangay.</p>
      </div>
    <?php endif; ?>
  </div>

</main>
