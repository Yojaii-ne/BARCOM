<main class="page page-wide">
  <div>
    <span class="page-kicker">Permissions</span>
    <h2 class="page-title">Sino ang makakagawa ng ano.</h2>
  </div>

  <!-- Role tabs -->
  <div class="cluster">
    <?php foreach (['client' => 'Client', 'employee' => 'Employee', 'superadmin' => 'Superadmin'] as $key => $label): ?>
      <a class="btn <?= $role === $key ? 'btn-primary' : 'btn-secondary' ?>"
         href="<?= url('superadmin/permissions') ?>?role=<?= e($key) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>

  <div class="box">
    <h6 style="margin:0">Confidentiality levels</h6>
    <p class="row-note" style="margin:0">
      Ang kompidensyal na kategorya ay nakikita lamang ng kawaning binigyan ng desk na iyon.
      Itinatakda ito sa Employees screen ng bawat barangay.
    </p>
    <div class="row-list">
      <?php foreach ($confidential as $c): ?>
        <div class="row" style="cursor:default">
          <span class="row-main">
            <span class="cluster">
              <span class="row-title"><?= e($c['name']) ?></span>
              <span class="badge-confidential">Confidential</span>
            </span>
          </span>
          <span class="tag tag-neutral"><?= (int) $c['granted_count'] ?> kawani ang may access</span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <form method="post" action="<?= url('superadmin/permissions/save') ?>">
    <?= csrfField() ?>
    <input type="hidden" name="role" value="<?= e($role) ?>">

    <div class="section-head"><h6 style="margin:0">Pages and features</h6></div>

    <?php foreach ($pages as $groupName => $keys): ?>
      <h6 style="margin:18px 0 6px"><?= e($groupName) ?></h6>
      <table class="data-table">
        <thead>
          <tr><th>Page</th><th>View</th><th>Create</th><th>Edit</th><th>Delete</th></tr>
        </thead>
        <tbody>
          <?php foreach ($keys as $pageKey): $p = $matrix[$pageKey] ?? null; ?>
            <tr>
              <td class="mono"><?= e($pageKey) ?></td>
              <?php foreach (['view','create','edit','delete'] as $ability): ?>
                <td>
                  <input type="checkbox" name="perm[<?= e($pageKey) ?>][<?= e($ability) ?>]" value="1"
                         <?= !empty($p['can_' . $ability]) ? 'checked' : '' ?>>
                </td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endforeach; ?>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">I-save ang permissions</button>
    </div>
  </form>

  <form method="post" action="<?= url('superadmin/permissions/reset') ?>">
    <?= csrfField() ?>
    <button type="submit" class="btn btn-secondary"
            data-confirm="Babalik sa defaults ang lahat ng permissions. Magpatuloy?">Reset to defaults</button>
  </form>
</main>
