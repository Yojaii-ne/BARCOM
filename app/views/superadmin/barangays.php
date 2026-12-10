<?php
/**
 * Barangays — Overview, Administrators and Employees over the same city.
 *
 * The two people tabs render the same list with a different role, because
 * that is the only thing that differs between them. Overview is the
 * barangays themselves and keeps its own markup.
 */
$term = $tab === 'administrators' ? 'Administrator' : 'Employee';
?>
<main class="page page-wide">

  <div class="section-head">
    <div>
      <span class="page-kicker">Barangays</span>
      <h2 class="page-title" style="margin:4px 0 4px">Mga barangay ng Dasmariñas.</h2>
      <p class="page-sub">Ang mga barangay, ang kanilang administrador at ang kanilang kawani.</p>
    </div>
  </div>

  <div style="display:flex;gap:2px;background:var(--color-divider);align-self:flex-start">
    <?php foreach (['overview'=>'Overview','administrators'=>'Administrators','employees'=>'Employees']
                   as $key => $label): ?>
      <a href="<?= url('superadmin/barangays') ?>?tab=<?= e($key) ?>"
         style="padding:13px 22px;min-height:48px;display:flex;align-items:center;text-decoration:none;
                font-family:var(--font-heading);font-weight:800;font-size:14px;
                background:<?= $tab === $key ? 'var(--color-accent)' : 'var(--color-bg)' ?>;
                color:<?= $tab === $key ? 'var(--color-bg)' : 'var(--color-text)' ?>">
        <?= e($label) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- Every tab filters the same three ways. -->
  <form method="get" action="<?= formAction('superadmin/barangays') ?>" style="display:flex;flex-direction:column;gap:12px">
    <?= routeField('superadmin/barangays') ?>
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <div class="field">
      <label for="q">Search</label>
      <div style="display:flex;gap:8px">
        <input class="input" style="min-height:var(--control-h)" type="search" id="q" name="q"
               value="<?= e($filters['search']) ?>"
               placeholder="<?= $tab === 'overview' ? 'Pangalan ng barangay o kapitan…' : 'Pangalan, email, employee ID…' ?>">
        <button type="submit" class="btn btn-secondary" style="min-height:48px;flex:none">Search</button>
      </div>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">
      <div class="field">
        <label for="barangay">Barangay</label>
        <select class="input" style="min-height:46px" id="barangay" name="barangay" data-autosubmit>
          <option value="">All barangays</option>
          <?php foreach ($choices as $b): ?>
            <option value="<?= e($b['id']) ?>" <?= (int) $filters['barangay'] === (int) $b['id'] ? 'selected' : '' ?>>
              <?= e($b['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="status">Status</label>
        <select class="input" style="min-height:46px" id="status" name="status" data-autosubmit>
          <?php foreach (['Active','Archive'] as $st): ?>
            <option value="<?= e($st) ?>" <?= $filters['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </form>

  <?php if ($tab === 'overview'): ?>
    <?php include VIEW_PATH . '/partials/barangay_overview.php'; ?>
  <?php else: ?>

    <div class="section-head">
      <div>
        <h6 style="margin:0 0 3px">
          <?= $filters['status'] === 'Archive' ? 'Naka-archive na ' : '' ?><?= e($term) ?>s
        </h6>
        <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
          <?= count($people) ?> <?= count($people) === 1 ? 'tao' : 'katao' ?> sa buong lungsod.
        </span>
      </div>
      <button type="button" class="btn btn-primary" data-modal-open="add-staff">
        + <?= $tab === 'administrators' ? 'Add Administrator' : 'Add Employee' ?>
      </button>
    </div>

    <div class="row-list" data-staff-list="people" data-step="8">
      <?php foreach ($people as $p): ?>
        <div class="row" style="cursor:default" data-staff-row>
          <span class="row-main">
            <span class="cluster">
              <span class="row-title"><?= e(trim($p['first_name'] . ' ' . $p['last_name'])) ?></span>
              <?php if ($p['is_archived']): ?>
                <span class="tag tag-neutral">Archived</span>
              <?php endif; ?>
            </span>
            <span class="row-meta">
              <?= e($p['position'] ?: $term) ?>
              <?= $p['employee_no'] ? ' · ' . e($p['employee_no']) : '' ?>
              · <?= e($p['email']) ?>
              · Barangay <?= e($p['barangay_name'] ?? '—') ?>
            </span>
            <?php if ($tab === 'employees' && !empty($p['desk_names'])): ?>
              <span class="row-note">Desks: <?= e($p['desk_names']) ?></span>
            <?php endif; ?>
          </span>

          <!--
            View, Edit and Archive rather than case counts: an Administrator is
            managed here, not measured. Counts belong on Reports.
          -->
          <span class="cluster">
            <a class="btn btn-secondary" style="min-height:40px"
               href="<?= url('superadmin/employee/' . $p['id']) ?>">View</a>
            <a class="btn btn-secondary" style="min-height:40px"
               href="<?= url('superadmin/employee/' . $p['id']) ?>#edit">Edit</a>
            <form method="post" action="<?= url('superadmin/staff/archive') ?>" style="display:inline"
                  data-confirm-submit="<?= $p['is_archived']
                        ? 'Ibabalik ito sa listahan. Magpatuloy?'
                        : 'Hindi na siya makakapag-log in. Magpatuloy?' ?>">
              <?= csrfField() ?>
              <input type="hidden" name="user_id" value="<?= e($p['id']) ?>">
              <input type="hidden" name="tab" value="<?= e($tab) ?>">
              <input type="hidden" name="archived" value="<?= $p['is_archived'] ? '0' : '1' ?>">
              <button type="submit" class="btn btn-ghost" style="min-height:40px">
                <?= $p['is_archived'] ? 'Restore' : 'Archive' ?>
              </button>
            </form>
          </span>
        </div>
      <?php endforeach; ?>

      <?php if (!$people): ?>
        <div class="empty">
          <p class="empty-title">Walang <?= mb_strtolower($term) ?> na tumutugma.</p>
          <p class="empty-note">Subukang baguhin ang filter o ang search.</p>
        </div>
      <?php endif; ?>
    </div>

    <div class="staff-more" data-staff-more-wrap="people" hidden>
      <button type="button" class="btn btn-secondary" data-staff-more="people">Show more</button>
    </div>

    <?php
      // One form for both tabs; the role is what changes.
      $routePrefix = 'superadmin';
      $staffRole   = $tab === 'administrators' ? 'admin' : 'employee';
      $staffTerm   = $term;
      include VIEW_PATH . '/partials/staff_modal.php';
    ?>

  <?php endif; ?>

</main>
