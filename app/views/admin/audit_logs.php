<main class="page page-wide">
  <div>
    <span class="page-kicker">Audit Logs</span>
    <h2 class="page-title">Talaan ng kilos sa barangay.</h2>
    <p class="page-sub">Kasama rito ang bawat pagbukas ng kompidensyal na kaso.</p>
  </div>

  <?php
    $filter = [
      'action' => url('admin/audit'),
      'search' => ['name'=>'q', 'value'=>$filters['q'] ?? '',
                   'placeholder'=>'Paglalarawan o pangalan…'],
      'selects' => [
        ['name'=>'action', 'label'=>'Action', 'value'=>$filters['action'] ?? '',
         'options'=>['' => 'Lahat'] + array_combine(
            ['login','logout','create','update','status_change','view_confidential',
             'raise','unrestrict','verify_id','change_password'],
            ['login','logout','create','update','status_change','view_confidential',
             'raise','unrestrict','verify_id','change_password'])],
      ],
      'count'       => count($logs),
      'count_label' => 'entries',
    ];
    include VIEW_PATH . '/partials/filter_bar.php';
  ?>

  <table class="data-table">
    <thead>
      <tr><th>Kailan</th><th>Sino</th><th>Action</th><th>Paglalarawan</th></tr>
    </thead>
    <tbody>
      <?php foreach ($logs as $l): ?>
        <tr>
          <td class="mono" style="white-space:nowrap"><?= e(date('M j, Y H:i', strtotime($l['created_at']))) ?></td>
          <td>
            <strong><?= e($l['user_name'] ?: 'System') ?></strong><br>
            <span class="row-meta"><?= e($l['user_role'] ?? '') ?></span>
          </td>
          <td>
            <span class="tag <?= $l['action'] === 'view_confidential' ? 'tag-accent' : 'tag-neutral' ?>">
              <?= e($l['action']) ?>
            </span>
          </td>
          <td><?= e($l['description']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$logs): ?>
        <tr><td colspan="4"><div class="empty">
          <p class="empty-title">Walang talaang tumutugma.</p>
          <p class="empty-note">Subukang baguhin ang filter.</p>
        </div></td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</main>
