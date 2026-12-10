<?php
/**
 * One staff member's profile.
 *
 * Employees read it; only the Admin may change it, which is why the fields
 * are rendered as text for staff and as a form for the Admin. The email is
 * never editable: it is the account's identity and changing it would lock
 * the person out of their own record.
 */
$rp = $routePrefix;
$canManage  = $canManage  ?? false;
// Only the Superadmin retires an account from this page.
$canArchive = $canArchive ?? false;
$term = ($person['role'] ?? 'employee') === 'admin' ? 'Administrator' : 'Employee';

$rows = [
  ['First name',      $person['first_name']],
  ['Middle name',     $person['middle_name'] ?: '—'],
  ['Last name',       $person['last_name']],
  ['Email',           $person['email'] . ' (cannot be changed)'],
  ['Sex',             $person['sex'] ?: '—'],
  ['Gender',          $person['gender'] ?: '—'],
  ['Date of birth',   $person['birthdate'] ? date('F j, Y', strtotime($person['birthdate'])) : '—'],
  ['Civil status',    $person['civil_status'] ?: '—'],
  ['Home address',    $person['address'] ?: '—'],
  ['Employee ID',     $person['employee_no'] ?: '—'],
  ['Employment date', $person['employment_date'] ? date('F j, Y', strtotime($person['employment_date'])) : '—'],
  ['Position',        $person['position'] ?: '—'],
];
?>
<main class="page" style="max-width:900px;gap:18px">

  <a class="btn btn-ghost" style="align-self:flex-start;min-height:44px"
     href="<?= url($rp . '/employees') ?>">← Employees</a>

  <div>
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
      <h2 style="margin:0;font-size:clamp(24px,5vw,32px);letter-spacing:-0.02em">
        <?= e(trim($person['first_name'] . ' ' . $person['last_name'])) ?>
      </h2>
      <?php if ($person['role'] === 'admin'): ?>
        <span class="tag tag-accent">Brgy. Secretary</span>
      <?php endif; ?>
      <?php if ($person['is_archived']): ?>
        <span class="tag tag-neutral">Archived</span>
      <?php endif; ?>
    </div>
    <span style="display:block;margin-top:6px;font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
      <?= e($person['position'] ?: 'Staff') ?> · Barangay <?= e($person['barangay_name']) ?>
    </span>
  </div>

  <div class="box">
    <h6 style="margin:0">Profile</h6>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px">
      <?php foreach ($rows as [$label, $value]): ?>
        <div style="display:flex;flex-direction:column;gap:2px">
          <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
            <?= e($label) ?>
          </span>
          <span style="font-size:14.5px"><?= e($value) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="box">
    <h6 style="margin:0">Contact numbers</h6>
    <?php if ($contacts): ?>
      <div style="display:flex;flex-direction:column;gap:2px;background:var(--color-divider)">
        <?php foreach ($contacts as $c): ?>
          <div style="background:var(--color-bg);padding:11px 2px;display:flex;flex-wrap:wrap;gap:10px;align-items:center">
            <span style="font-family:ui-monospace,monospace;font-size:14px"><?= e($c['contact_no']) ?></span>
            <span class="row-meta"><?= e($c['label'] ?: 'Mobile') ?></span>
            <?php if ($c['is_primary']): ?><span class="tag tag-accent" style="font-size:10.5px">Primary</span><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p class="row-note" style="margin:0">Wala pang naitalang numero.</p>
    <?php endif; ?>
  </div>

  <?php if ($canManage): ?>
    <!--
      The ID the Admin saw when the account was created. Shown to the Admin
      only: a colleague looking someone up has no reason to read it, and it is
      a personal document rather than a directory entry.
    -->
    <div class="box">
      <h6 style="margin:0">Uploaded employee ID</h6>
      <?php if (!empty($person['id_file_path'])): ?>
        <?php $isPdf = str_ends_with(strtolower($person['id_file_path']), '.pdf'); ?>
        <?php if ($isPdf): ?>
          <a class="btn btn-secondary" style="min-height:44px;align-self:flex-start"
             href="<?= asset('uploads/' . $person['id_file_path']) ?>" data-lightbox data-lightbox-name="ID ng kawani">
            Buksan ang ID (PDF)
          </a>
        <?php else: ?>
          <a href="<?= asset('uploads/' . $person['id_file_path']) ?>" data-lightbox data-lightbox-name="ID ng kawani"
             style="display:block;max-width:340px;border:1px solid var(--color-divider)">
            <img src="<?= asset('uploads/' . $person['id_file_path']) ?>"
                 alt="Employee ID" style="width:100%;display:block;filter:grayscale(1)">
          </a>
        <?php endif; ?>
      <?php else: ?>
        <p class="row-note" style="margin:0">
          Walang na-upload na ID para sa kawaning ito.
        </p>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($canArchive): ?>
    <!-- Archiving stops the account signing in without deleting the record:
         their name still stands against every case they handled. -->
    <form method="post" action="<?= url($rp . '/staff/archive') ?>" class="box"
          data-confirm-submit="<?= $person['is_archived']
                ? 'Ibabalik ito sa listahan. Magpatuloy?'
                : 'Hindi na siya makakapag-log in. Magpatuloy?' ?>">
      <?= csrfField() ?>
      <input type="hidden" name="user_id" value="<?= e($person['id']) ?>">
      <input type="hidden" name="tab" value="<?= $person['role'] === 'admin' ? 'administrators' : 'employees' ?>">
      <input type="hidden" name="archived" value="<?= $person['is_archived'] ? '0' : '1' ?>">
      <div>
        <h6 style="margin:0 0 3px">
          <?= $person['is_archived'] ? 'Ibalik ang' : 'I-archive ang' ?> <?= e(mb_strtolower($term)) ?>
        </h6>
        <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
          <?= $person['is_archived']
                ? 'Makakapag-log in siyang muli.'
                : 'Hindi na siya makakapag-log in, ngunit mananatili ang kanyang pangalan sa bawat kasong hinawakan niya.' ?>
        </span>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn btn-secondary">
          <?= $person['is_archived'] ? 'Ibalik' : 'I-archive' ?>
        </button>
      </div>
    </form>
  <?php endif; ?>

  <?php if (($person['role'] ?? '') !== 'admin'): ?>
  <div class="box">
    <?php
      // A desk is a grant of access, not a label: it decides which
      // confidential cases this person may open, and it is what fills "Mga
      // desk na bukas sa inyo" on their own Settings page. Only an Admin or
      // the Superadmin may change it.
      $mayEditDesks = in_array(Auth::role(), ['admin', 'superadmin'], true);
      $addable      = $availableDesks ?? [];
    ?>

    <div class="section-head" style="margin:0">
      <h6 style="margin:0">Mga kategoryang hinahawakan</h6>
      <span class="row-meta"><?= count($desks) ?> <?= count($desks) === 1 ? 'desk' : 'desks' ?></span>
    </div>

    <p class="row-note" style="margin:0">
      Ito ang lumalabas sa kanyang Settings bilang “Mga desk na bukas sa inyo”.
    </p>

    <?php if ($desks): ?>
      <div style="display:flex;flex-wrap:wrap;gap:6px">
        <?php foreach ($desks as $d): ?>
          <span class="desk-chip <?= $d['is_confidential'] ? 'is-confidential' : '' ?>">
            <?= e($d['name']) ?><?= $d['is_confidential'] ? ' · Confidential' : '' ?>
            <?php if ($mayEditDesks): ?>
              <form method="post" action="<?= url($rp . '/employee/desk/remove') ?>">
                <?= csrfField() ?>
                <input type="hidden" name="user_id" value="<?= (int) $person['id'] ?>">
                <input type="hidden" name="category_id" value="<?= (int) $d['id'] ?>">
                <button type="submit" class="desk-chip-x"
                        title="<?= e(t('Remove this desk')) ?>"
                        aria-label="<?= e(t('Remove')) ?> <?= e($d['name']) ?>">&times;</button>
              </form>
            <?php endif; ?>
          </span>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p class="row-note" style="margin:0">
        Wala pang naitakdang desk — hindi pa siya makakabukas ng kompidensyal na kaso.
      </p>
    <?php endif; ?>

    <?php if ($mayEditDesks && $addable): ?>
      <form method="post" action="<?= url($rp . '/employee/desk/add') ?>"
            style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end">
        <?= csrfField() ?>
        <input type="hidden" name="user_id" value="<?= (int) $person['id'] ?>">
        <div class="field" style="flex:1 1 220px">
          <label for="desk-add"><?= e(t('Add a department')) ?></label>
          <select class="input" id="desk-add" name="category_id" required>
            <option value=""><?= e(t('Choose a department')) ?></option>
            <?php foreach ($addable as $a): ?>
              <option value="<?= (int) $a['id'] ?>">
                <?= e($a['name']) ?><?= $a['is_confidential'] ? ' · Confidential' : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <button type="submit" class="btn btn-secondary"><?= e(t('Add')) ?></button>
      </form>
    <?php elseif ($mayEditDesks): ?>
      <span class="row-note"><?= e(t('Every department is already assigned to this person.')) ?></span>
    <?php endif; ?>
  </div>
  <?php endif; ?>

</main>
