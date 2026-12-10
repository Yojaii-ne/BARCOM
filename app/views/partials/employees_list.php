<?php
/**
 * The barangay's staff. Read-only for employees, who may look a colleague up
 * but not create accounts — that is the Admin's job, so the "Add Employee"
 * button and its modal are not rendered for them.
 *
 * Search, the category filter and the sort run in the browser over the rows
 * already on the page: a barangay has tens of staff, not thousands, so a
 * round trip per keystroke would only make the list slower. Without
 * JavaScript every row is simply shown.
 */
$rp           = $routePrefix;
$canManage    = $canManage ?? false;
$barangayName = $barangayName ?? '';
$total        = count($staff);
?>
<main class="page" style="gap:18px">

  <div class="section-head">
    <div>
      <span class="page-kicker">Employees</span>
      <h2 class="page-title" style="margin:4px 0 4px">Mga kawani ng barangay.</h2>
      <p class="page-sub">Pindutin ang pangalan para makita ang buong profile.</p>
    </div>
    <div class="cluster">
      <?php if ($showArchived): ?>
        <a class="btn btn-secondary" href="<?= url($rp . '/employees') ?>">Ipakita ang aktibo</a>
      <?php else: ?>
        <a class="btn btn-secondary" href="<?= url($rp . '/employees') ?>?archived=1">Naka-archive</a>
      <?php endif; ?>
      <?php if ($canManage): ?>
        <button type="button" class="btn btn-primary" data-modal-open="add-staff">+ Add Employee</button>
      <?php endif; ?>
    </div>
  </div>

  <div class="staff-tools" data-staff-tools="staff">
    <div class="staff-count">
      <span class="staff-count-num"><?= $total ?></span>
      <span class="staff-count-label">
        <span><?= $showArchived ? 'Naka-archive na kawani' : 'Aktibong kawani' ?></span>
        <?php if ($barangayName !== ''): ?>
          <span class="staff-count-brgy" translate="no">Brgy. <?= e($barangayName) ?></span>
        <?php endif; ?>
      </span>
    </div>

    <div class="field staff-search">
      <label for="staff-q">Search</label>
      <input class="input" type="search" id="staff-q" data-staff-search
             placeholder="Pangalan, email, employee ID, posisyon…" autocomplete="off">
    </div>
    <div class="field">
      <label for="staff-cat">Category</label>
      <select class="input" id="staff-cat" data-staff-cat>
        <option value="">Lahat ng kategorya</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= e($c['id']) ?>"><?= e($c['name']) ?></option>
        <?php endforeach; ?>
        <option value="none">Walang kategorya</option>
      </select>
    </div>
    <div class="field">
      <label for="staff-sort">Sort</label>
      <select class="input" id="staff-sort" data-staff-sort>
        <option value="newest">Newest to oldest</option>
        <option value="oldest">Oldest to newest</option>
        <option value="name">Name (A–Z)</option>
        <option value="category">By category</option>
      </select>
    </div>
  </div>

  <p class="staff-matching" data-staff-matching hidden></p>

  <div class="row-list" data-staff-list="staff" data-step="8">
    <?php foreach ($staff as $s):
            $name   = trim($s['first_name'] . ' ' . $s['last_name']);
            $deskIds = array_filter(explode(',', (string) ($s['desk_ids'] ?? '')));
    ?>
      <a class="row" href="<?= url($rp . '/employee/' . $s['id']) ?>" data-staff-row
         data-name="<?= e(mb_strtolower($s['last_name'] . ' ' . $s['first_name'])) ?>"
         data-search="<?= e(mb_strtolower($name . ' ' . $s['email'] . ' ' . $s['employee_no'] . ' ' . $s['position'] . ' ' . $s['desk_names'])) ?>"
         data-created="<?= (int) strtotime((string) $s['created_at']) ?>"
         data-desks="|<?= e(implode('|', $deskIds)) ?>|"
         data-firstdesk="<?= e(mb_strtolower(explode(',', (string) $s['desk_names'])[0] ?? '')) ?>">
        <span class="row-main">
          <span class="cluster">
            <span class="row-title"><?= e($name) ?></span>
            <?php if ($s['role'] === 'admin'): ?>
              <span class="tag tag-accent">Brgy. Secretary</span>
            <?php endif; ?>
            <?php if ($s['is_archived']): ?>
              <span class="tag tag-neutral">Archived</span>
            <?php endif; ?>
          </span>
          <span class="row-meta">
            <?= e($s['position'] ?: 'Staff') ?>
            <?= $s['employee_no'] ? ' · ' . e($s['employee_no']) : '' ?>
            · <?= e($s['email']) ?>
          </span>
          <?php if (!empty($s['desk_names'])): ?>
            <span class="row-note">Desks: <?= e($s['desk_names']) ?></span>
          <?php endif; ?>
        </span>
        <span class="tag tag-outline"><?= (int) $s['desk_count'] ?> categories</span>
      </a>
    <?php endforeach; ?>

    <?php if (!$staff): ?>
      <div class="empty">
        <p class="empty-title">Walang kawaning nakatala.</p>
        <p class="empty-note">Ang Admin ang nagdaragdag ng account ng kawani.</p>
      </div>
    <?php endif; ?>

    <div class="empty" data-staff-none hidden>
      <p class="empty-title">Walang kawaning tumutugma.</p>
      <p class="empty-note">Subukang baguhin ang filter o ang search.</p>
    </div>
  </div>

  <div class="staff-more" data-staff-more-wrap="staff" hidden>
    <button type="button" class="btn btn-secondary" data-staff-more="staff">Show more</button>
  </div>

  <?php if ($canManage): ?>
    <?php include VIEW_PATH . '/partials/staff_modal.php'; ?>
  <?php endif; ?>

</main>
