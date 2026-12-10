<?php
/**
 * Add a staff account. Rendered only for the Admin — an employee may look a
 * colleague up but not create accounts.
 *
 * The password is not typed here. It is generated on submit and sent to the
 * new employee, so nobody else ever knows it.
 */
$rp = $routePrefix;
// The Superadmin adds administrators with the same form; only the wording,
// the role posted, and the barangay field differ.
$staffRole = $staffRole ?? 'employee';
$staffTerm = $staffTerm ?? 'Employee';
$isAdmin   = $staffRole === 'admin';
$choices   = $choices ?? [];
$inModal   = $inModal ?? false;
$oldCats   = array_map('intval', (array) ($_SESSION['_old']['category_ids'] ?? []));
?>
<form method="post" action="<?= url($rp . ($rp === 'superadmin' ? '/staff/save' : '/employees/save')) ?>"
      class="<?= $inModal ? 'staff-form' : 'box box-accent' ?>" enctype="multipart/form-data">
  <?= csrfField() ?>
  <input type="hidden" name="role" value="<?= e($staffRole) ?>">

  <div class="staff-form-head">
    <h3 class="dialog-title" id="add-staff-title" style="margin:0 0 3px">
      Magdagdag ng <?= $isAdmin ? 'administrator' : 'kawani' ?>
    </h3>
    <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent);text-wrap:pretty">
      Ipapadala sa email ang pansamantalang password. Kailangan itong gamitin sa
      loob ng 2 araw.
    </span>
  </div>

  <div class="form-grid">
    <div class="field">
      <label for="first_name">First name</label>
      <input class="input" style="min-height:46px" id="first_name" name="first_name" required
             value="<?= e(Session::old('first_name')) ?>">
    </div>
    <div class="field">
      <label for="middle_name">Middle name</label>
      <input class="input" style="min-height:46px" id="middle_name" name="middle_name"
             value="<?= e(Session::old('middle_name')) ?>">
    </div>
    <div class="field">
      <label for="last_name">Last name</label>
      <input class="input" style="min-height:46px" id="last_name" name="last_name" required
             value="<?= e(Session::old('last_name')) ?>">
    </div>

    <div class="field">
      <label for="email">Email</label>
      <input class="input" style="min-height:46px" type="email" id="email" name="email" required
             value="<?= e(Session::old('email')) ?>"
             placeholder="pangalan@barcom.gov.ph">
    </div>
    <div class="field">
      <label for="sex">Sex</label>
      <select class="input" style="min-height:46px" id="sex" name="sex">
        <option value="">— Hindi nakasaad —</option>
        <?php foreach (['Male','Female','Prefer not to say'] as $o): ?>
          <option value="<?= e($o) ?>" <?= Session::old('sex') === $o ? 'selected' : '' ?>><?= e($o) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="birthdate">Date of birth</label>
      <input class="input" style="min-height:46px" type="date" id="birthdate" name="birthdate"
             value="<?= e(Session::old('birthdate')) ?>">
    </div>

    <div class="field">
      <label for="civil_status">Civil status</label>
      <select class="input" style="min-height:46px" id="civil_status" name="civil_status">
        <option value="">— Hindi nakasaad —</option>
        <?php foreach (['Single','Married','Widowed','Separated'] as $o): ?>
          <option value="<?= e($o) ?>" <?= Session::old('civil_status') === $o ? 'selected' : '' ?>><?= e($o) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="employee_no">Employee ID number</label>
      <input class="input" style="min-height:46px" id="employee_no" name="employee_no"
             value="<?= e(Session::old('employee_no')) ?>">
    </div>
    <div class="field">
      <label for="employment_date">Employment date</label>
      <input class="input" style="min-height:46px" type="date" id="employment_date" name="employment_date"
             value="<?= e(Session::old('employment_date')) ?>">
    </div>

    <?php if ($rp === 'superadmin'): ?>
      <div class="field">
        <label for="barangay_id">Barangay</label>
        <select class="input" style="min-height:46px" id="barangay_id" name="barangay_id" required>
          <option value="">— Piliin ang barangay —</option>
          <?php foreach ($choices as $b): ?>
            <option value="<?= e($b['id']) ?>" <?= (int) Session::old('barangay_id') === (int) $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>

    <div class="field">
      <label for="position">Employment position</label>
      <input class="input" style="min-height:46px" id="position" name="position"
             value="<?= e(Session::old('position')) ?>" placeholder="Barangay Tanod, Desk Officer…">
    </div>
    <div class="field field-wide">
      <label for="address">Home address</label>
      <input class="input" style="min-height:46px" id="address" name="address"
             value="<?= e(Session::old('address')) ?>" placeholder="Blk / Lot / Street, Purok o Sitio">
    </div>

    <!-- Several numbers, as staff often carry a personal and an office line. -->
    <div class="field field-wide">
      <label for="contact_0">Contact numbers</label>
      <div class="wizard-step-stack" style="gap:8px" data-contact-list>
        <div style="display:flex;gap:8px" data-contact-row>
          <input class="input" style="min-height:46px;flex:1" id="contact_0" name="contacts[]"
                 type="tel" inputmode="numeric" maxlength="11" pattern="09[0-9]{9}"
                 data-digits-only data-ph-mobile
                 placeholder="09XXXXXXXXX" title="11 digits, nagsisimula sa 09">
          <button type="button" class="btn btn-secondary" style="min-height:46px;flex:none"
                  data-contact-remove aria-label="Alisin ang numero">×</button>
        </div>
      </div>
      <div style="margin-top:8px">
        <button type="button" class="btn btn-secondary" style="min-height:44px" data-contact-add>
          + Magdagdag ng numero
        </button>
      </div>
      <span style="display:block;font-size:12px;margin-top:5px;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
        Labing-isang digit, nagsisimula sa 09.
      </span>
    </div>

    <div class="field field-wide">
      <label for="id_file">Upload <?= $isAdmin ? "administrator's" : 'employee' ?> ID</label>
      <input class="input" type="file" id="id_file" name="id_file"
             accept="image/jpeg,image/png,image/webp,application/pdf">
      <span style="display:block;font-size:12px;margin-top:5px;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
        JPG, PNG o PDF, hanggang 8 MB.
      </span>
    </div>

    <?php if (!$isAdmin): ?>
    <div class="field field-wide">
      <label>Mga kategoryang hahawakan</label>
      <span style="display:block;font-size:12.5px;margin:-2px 0 8px;color:color-mix(in srgb,var(--color-text) 62%,transparent);text-wrap:pretty">
        Piliin ang lahat ng hahawakan niya. Ito ang magtatakda kung aling mga
        kaso ang makikita niya sa Cases board. Ang kompidensyal na kategorya ay
        mababasa lamang ng kawaning may hawak nito.
      </span>
      <!-- A grid rather than a wrapping row: nine categories in one line wrap
           unevenly and become hard to scan for the one you want. -->
      <div class="checkbox-grid">
        <?php foreach ($categories as $c): ?>
          <label class="checkbox">
            <input type="checkbox" name="category_ids[]" value="<?= e($c['id']) ?>"
                   <?= in_array((int) $c['id'], $oldCats, true) ? 'checked' : '' ?>>
            <span>
              <?= e($c['name']) ?>
              <?php if ($c['is_confidential']): ?>
                <span class="badge-confidential" style="margin-left:4px">Confidential</span>
              <?php endif; ?>
            </span>
          </label>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <div class="form-actions<?= $inModal ? ' dialog-actions' : '' ?>">
    <?php if ($inModal): ?>
      <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
    <?php endif; ?>
    <button type="submit" class="btn btn-primary">
      <?= $isAdmin ? 'Idagdag ang administrator' : 'Idagdag ang kawani' ?>
    </button>
  </div>
</form>
