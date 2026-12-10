<main class="page page-wide">
  <div>
    <span class="page-kicker"><?= e($todayLabel) ?></span>
    <h2 class="page-title">Magandang araw, <?= e($firstName) ?>.</h2>
    <p class="page-sub">
      <?= (int) $totalCases ?> kaso sa buong lungsod · <?= count($barangays) ?> barangay
      <?php if ($unread): ?>
        · <a href="<?= url('superadmin/alerts') ?>" style="color:var(--color-accent-700)">
            <?= (int) $unread ?> bagong abiso
          </a>
      <?php endif; ?>
    </p>
  </div>

  <div class="quick-grid">
    <a class="quick-tile quick-tile-accent" href="<?= url('superadmin/cases') ?>">
      <span class="quick-kicker">Quick action 1</span>
      <span class="quick-label">View City Cases</span>
      <span class="quick-note"><?= (int) $totalCases ?> kaso sa buong lungsod</span>
    </a>
    <a class="quick-tile quick-tile-surface" href="<?= url('superadmin/barangays') ?>">
      <span class="quick-kicker">Quick action 2</span>
      <span class="quick-label">View Barangays</span>
      <span class="quick-note"><?= count($barangays) ?> barangay · administrador at kawani</span>
    </a>
  </div>

  <?php $routePrefix = 'superadmin'; include VIEW_PATH . '/partials/upcoming.php'; ?>

  <div>
    <div class="section-head">
      <h6 style="margin:0">Mga barangay</h6>
      <a class="btn btn-ghost" href="<?= url('superadmin/barangays') ?>">Manage →</a>
    </div>
    <table class="data-table">
      <thead>
        <tr><th>Barangay</th><th>Residente</th><th>Kawani</th><th>Aktibong kaso</th><th>Kabuuan</th></tr>
      </thead>
      <tbody>
        <?php foreach ($barangays as $b): ?>
          <tr>
            <td><strong><?= e($b['name']) ?></strong><br><span class="row-meta mono"><?= e($b['code']) ?></span></td>
            <td><?= (int) $b['resident_count'] ?></td>
            <td><?= (int) $b['staff_count'] ?></td>
            <td><?= (int) $b['active_cases'] ?></td>
            <td><?= (int) $b['case_count'] ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div>
    <div class="section-head">
      <h6 style="margin:0">Pinakabagong audit</h6>
      <a class="btn btn-ghost" href="<?= url('superadmin/audit') ?>">Audit logs →</a>
    </div>
    <div class="row-list">
      <?php foreach (array_slice($recentAudit, 0, 8) as $log): ?>
        <div class="row" style="cursor:default">
          <span class="row-main">
            <span class="row-title"><?= e($log['description'] ?: $log['action']) ?></span>
            <span class="row-meta">
              <?= e($log['user_name'] ?: 'System') ?> · <?= e($log['barangay_name'] ?? 'City') ?>
              · <?= e(timeAgo($log['created_at'])) ?>
            </span>
          </span>
          <span class="tag tag-neutral"><?= e($log['action']) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- ── Archive sweep ─────────────────────────────────────────────────────
       Completed cases file themselves away once they have been quiet for the
       configured period. The timer does this on its own; the button exists
       because a thirty-day threshold cannot be demonstrated, and because an
       administrator sometimes wants the board tidied now rather than later.
  -->
  <div class="box">
    <div class="section-head">
      <div style="display:flex;flex-direction:column;gap:2px">
        <h6 style="margin:0">Archive sweep</h6>
        <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent);text-wrap:pretty">
          Ang mga kasong <strong>Completed</strong> na <?= (int) $archiveDays ?> araw nang
          walang galaw ay awtomatikong nailalagay sa <strong>Archived</strong>.
          Walang binubura — nananatili ang lahat ng talaan.
        </span>
      </div>
      <span class="tag <?= $archiveDue > 0 ? 'tag-neutral' : '' ?>">
        <?= (int) $archiveDue ?> nakahanda
      </span>
    </div>
    <form method="post" action="<?= url('superadmin/archive-sweep') ?>">
      <?= csrfField() ?>
      <button type="submit" class="btn btn-secondary" style="min-height:48px"
              <?= $archiveDue === 0 ? 'disabled' : '' ?>>
        Patakbuhin ang archive sweep ngayon
      </button>
    </form>
  </div>

</main>
