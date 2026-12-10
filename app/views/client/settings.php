<?php
/** Resident settings. $rp is what the shared blocks read. */
$rp = 'client';
?>
<main class="page page-narrow">

  <?php if ($returnTo): ?>
    <!--
      Reached from the complaint form's "Edit in Settings". The way back is
      offered explicitly, because the browser's own Back button would leave
      the half-finished complaint behind — barcom.js restores the draft when
      this link is followed.
    -->
    <a class="btn btn-ghost" style="align-self:flex-start;min-height:44px"
       href="<?= e($returnTo) ?>">← Bumalik sa reklamo</a>
  <?php endif; ?>

  <div>
    <span class="page-kicker">Settings</span>
    <h2 class="page-title">Ang inyong account.</h2>
  </div>

  <!-- Personal information -->
  <form method="post" action="<?= url('client/settings/profile') ?>" class="box">
    <?= csrfField() ?>
    <h6 style="margin:0">Personal Information</h6>
    <div class="form-grid">
      <div class="field">
        <label for="first_name">First name</label>
        <input class="input" id="first_name" name="first_name" value="<?= e($user['first_name']) ?>" required>
      </div>
      <div class="field">
        <label for="middle_name">Middle name</label>
        <input class="input" id="middle_name" name="middle_name" value="<?= e($user['middle_name']) ?>">
      </div>
      <div class="field">
        <label for="last_name">Last name</label>
        <input class="input" id="last_name" name="last_name" value="<?= e($user['last_name']) ?>" required>
      </div>
      <div class="field">
        <label for="birthdate">Birthdate</label>
        <input class="input" type="date" id="birthdate" name="birthdate" value="<?= e($user['birthdate']) ?>">
      </div>
      <div class="field">
        <label for="sex">Sex</label>
        <select class="input" id="sex" name="sex">
          <option value="">—</option>
          <?php foreach (['Male','Female','Prefer not to say'] as $s): ?>
            <option value="<?= e($s) ?>" <?= $user['sex'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="barangay_id">Barangay</label>
        <select class="input" id="barangay_id" name="barangay_id">
          <option value="">— Piliin —</option>
          <?php foreach ($barangays as $b): ?>
            <option value="<?= e($b['id']) ?>" <?= (int) $user['barangay_id'] === (int) $b['id'] ? 'selected' : '' ?>>
              <?= e($b['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field field-wide">
        <label for="address">Address</label>
        <input class="input" id="address" name="address" value="<?= e($user['address']) ?>">
      </div>
    </div>
    <div class="form-actions"><button type="submit" class="btn btn-primary">I-save ang profile</button></div>
  </form>

  <!-- Contact numbers -->
  <div class="box">
    <h6 style="margin:0">Contact Numbers</h6>
    <div class="row-list">
      <?php foreach ($contacts as $c): ?>
        <div class="row" style="cursor:default">
          <span class="row-main">
            <span class="row-title mono"><?= e($c['contact_no']) ?></span>
            <span class="row-meta"><?= e($c['label']) ?></span>
          </span>
          <?php if ($c['is_primary']): ?><span class="tag tag-accent">Primary</span><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <form method="post" action="<?= url('client/settings/contact') ?>" class="form-grid">
      <?= csrfField() ?>
      <div class="field">
        <label for="contact_no">Contact number</label>
        <input class="input" id="contact_no" name="contact_no" placeholder="09171234567" required
               type="tel" inputmode="numeric" maxlength="11" pattern="09[0-9]{9}"
               data-digits-only data-ph-mobile
               title="11 digits, nagsisimula sa 09 — halimbawa 09171234567">
        <span class="field-hint" data-hint-for="contact_no"></span>
      </div>
      <div class="field">
        <label for="label">Label</label>
        <input class="input" id="label" name="label" value="Mobile">
      </div>
      <div class="field-wide form-actions">
        <button type="submit" class="btn btn-secondary">Idagdag ang numero</button>
      </div>
    </form>
  </div>

  <!--
    ID verification.

    The status leads, because "has it been accepted yet" is the only question
    a resident opens this for. A rejection shows the reason, or the resident
    re-uploads the same thing again.
  -->
  <?php
    [$idLabel, $idStyle] = match ($user['id_status']) {
        'verified' => ['Verified', 'background:var(--color-text);color:var(--color-bg)'],
        'pending'  => ['Naghihintay ng pagsusuri', 'background:var(--color-bg);color:var(--color-accent-700);outline:1px solid var(--color-divider)'],
        'rejected' => ['Hindi natanggap', 'background:var(--color-surface);color:color-mix(in srgb,var(--color-text) 70%,transparent)'],
        default    => ['Wala pang ID', 'background:var(--color-surface);color:color-mix(in srgb,var(--color-text) 70%,transparent)'],
    };
  ?>
  <div class="box">
    <div class="section-head" style="margin:0">
      <h6 style="margin:0">ID Verification</h6>
      <span style="<?= $idStyle ?>;font-size:11.5px;padding:5px 11px"><?= e($idLabel) ?></span>
    </div>

    <?php if ($user['id_status'] === 'verified'): ?>
      <p class="row-note" style="margin:0">
        Napatunayan na ang inyong pagkakakilanlan
        <?= $idRecord && $idRecord['reviewed_at']
              ? ' noong ' . e(date('F j, Y', strtotime($idRecord['reviewed_at']))) : '' ?>.
        Hindi na kailangang mag-upload muli.
      </p>
      <?php if ($idRecord && !empty($idRecord['file_path'])): ?>
        <a href="<?= asset('uploads/' . $idRecord['file_path']) ?>" target="_blank" rel="noopener"
           style="display:block;max-width:260px;border:1px solid var(--color-divider)">
          <img src="<?= asset('uploads/' . $idRecord['file_path']) ?>" alt="Inyong ID"
               style="width:100%;display:block;filter:grayscale(1)">
        </a>
      <?php endif; ?>

    <?php else: ?>
      <?php if ($user['id_status'] === 'pending'): ?>
        <p class="row-note" style="margin:0">
          Nasa Admin na ng barangay ang inyong ID. Aabisuhan namin kayo sa desisyon.
        </p>
      <?php elseif ($user['id_status'] === 'rejected'): ?>
        <div class="box box-accent" style="margin:0">
          <span style="font-family:var(--font-heading);font-weight:800;font-size:14px">
            Kailangang mag-upload muli
          </span>
          <?php if ($idRecord && !empty($idRecord['review_note'])): ?>
            <p style="margin:0;font-size:13.5px"><?= e($idRecord['review_note']) ?></p>
          <?php else: ?>
            <p style="margin:0;font-size:13.5px">
              Hindi natanggap ang huling ID. Subukang mag-upload ng mas malinaw na larawan.
            </p>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <form method="post" action="<?= url('client/settings/id') ?>" enctype="multipart/form-data"
            class="stack" style="gap:14px">
        <?= csrfField() ?>
        <div class="field">
          <label for="id_type">Uri ng ID</label>
          <select class="input" style="min-height:46px" id="id_type" name="id_type" required>
            <option value="">— Piliin ang uri —</option>
            <?php foreach ([
              'PhilSys (National ID)', "Driver's License", 'Passport',
              'UMID', "Voter's ID", 'Postal ID',
            ] as $type): ?>
              <option value="<?= e($type) ?>"><?= e($type) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <!-- Attach or photograph: a resident on a phone has the ID in their
             hand, and making them save a file first is a step for nothing. -->
        <div class="field">
          <label>Larawan ng ID</label>
          <?php $attachId = 'idv'; include VIEW_PATH . '/partials/attachments.php'; ?>
          <span style="display:block;font-size:12px;margin-top:6px;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
            JPG, PNG o WEBP, hanggang 8 MB. Tiyaking mabasa ang lahat ng nakasulat.
          </span>
        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-secondary">I-upload ang ID</button>
        </div>
      </form>
    <?php endif; ?>
  </div>

  <!-- Change password -->
  <form method="post" action="<?= url('client/settings/password') ?>" class="box">
    <?= csrfField() ?>
    <h6 style="margin:0">Change Password</h6>
    <?php foreach ([
      ['id'=>'old_password',     'label'=>'Old password',     'placeholder'=>'Kasalukuyang password',    'autocomplete'=>'current-password'],
      ['id'=>'new_password',     'label'=>'New password',     'placeholder'=>'9+ char, letra, numero, simbolo',    'autocomplete'=>'new-password', 'rules'=>true],
      ['id'=>'confirm_password', 'label'=>'Confirm password', 'placeholder'=>'Ulitin ang bagong password','autocomplete'=>'new-password'],
    ] as $pw) { include VIEW_PATH . '/partials/password_field.php'; } ?>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Palitan ang password</button></div>
  </form>


  <?php include VIEW_PATH . '/partials/settings_prefs.php'; ?>

  <?php // Account email (Change email), Help Center and Log Out. The client
        // has no drawer, so this Log Out must stay. ?>
  <?php include VIEW_PATH . '/partials/settings_account.php'; ?>

</main>
