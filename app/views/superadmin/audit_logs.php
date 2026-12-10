<main class="page page-wide">
  <div>
    <span class="page-kicker">Audit Logs</span>
    <h2 class="page-title">Talaan ng bawat kilos.</h2>
    <p class="page-sub">
      Kabilang dito ang bawat pagbukas ng kompidensyal na kaso, kaya masusubaybayan
      ang access sa ilalim ng RA 9262.
    </p>
  </div>

  <form method="get" action="<?= formAction('superadmin/audit') ?>" class="form-grid">
    <?= routeField('superadmin/audit') ?>
    <div class="field field-wide">
      <label for="q">Search</label>
      <input class="input" type="search" id="q" name="q" value="<?= e($filters['q'] ?? '') ?>"
             placeholder="Paglalarawan o pangalan…">
    </div>
    <div class="field">
      <label for="action">Action</label>
      <select class="input" id="action" name="action" data-autosubmit>
        <option value="">Lahat</option>
        <?php foreach (['login','logout','create','update','delete','status_change','view_confidential',
                        'approve_keyword','verify_id','change_password','backup'] as $a): ?>
          <option value="<?= e($a) ?>" <?= ($filters['action'] ?? '') === $a ? 'selected' : '' ?>><?= e($a) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="barangay">Barangay</label>
      <select class="input" id="barangay" name="barangay" data-autosubmit>
        <option value="">Lahat</option>
        <?php foreach ($barangays as $b): ?>
          <option value="<?= e($b['id']) ?>" <?= (int) ($filters['barangay'] ?? 0) === (int) $b['id'] ? 'selected' : '' ?>>
            <?= e($b['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="from">Mula</label>
      <input class="input" type="date" id="from" name="from" value="<?= e($filters['from'] ?? '') ?>">
    </div>
    <div class="field">
      <label for="to">Hanggang</label>
      <input class="input" type="date" id="to" name="to" value="<?= e($filters['to'] ?? '') ?>">
    </div>
    <div class="field-wide form-actions">
      <button type="submit" class="btn btn-secondary">Mag-filter</button>
      <a class="btn btn-ghost" href="<?= url('superadmin/audit') ?>">I-clear</a>
    </div>
  </form>

  <span class="page-kicker" style="border-top:2px solid var(--color-divider);padding-top:12px">
    <?= count($logs) ?> entries
  </span>

  <table class="data-table">
    <thead>
      <tr><th>Kailan</th><th>Sino</th><th>Action</th><th>Paglalarawan</th><th>IP</th></tr>
    </thead>
    <tbody>
      <?php foreach ($logs as $l): ?>
        <tr>
          <td class="mono" style="white-space:nowrap"><?= e(date('M j, Y H:i', strtotime($l['created_at']))) ?></td>
          <td>
            <strong><?= e($l['user_name'] ?: 'System') ?></strong><br>
            <span class="row-meta"><?= e($l['user_role'] ?? '') ?> · <?= e($l['barangay_name'] ?? 'City') ?></span>
          </td>
          <td>
            <span class="tag <?= $l['action'] === 'view_confidential' ? 'tag-accent' : 'tag-neutral' ?>">
              <?= e($l['action']) ?>
            </span>
          </td>
          <td><?= e($l['description']) ?></td>
          <td class="mono row-meta"><?= e($l['ip_address']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$logs): ?>
        <tr><td colspan="5"><div class="empty">
          <p class="empty-title">Walang talaang tumutugma.</p>
          <p class="empty-note">Subukang baguhin ang filter.</p>
        </div></td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</main>
