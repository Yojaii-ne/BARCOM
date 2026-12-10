<!--
  Registration — same split as Log In, with the accent panel carrying its own
  line. Extra fields (name, barangay, contact) sit above the credentials so
  the resident is identified before they choose a password.
-->
<div class="auth-centre">

  <div class="auth-pane">
    <?php // Both marks at the top, centred: the system's own and the city's.
          // On a phone this is all that remains of the green panel — the
          // panel's job was to say whose service this is, and two seals do
          // that in a fraction of the height. ?>
    <div class="auth-seals">
      <img class="auth-seal auth-seal-barcom" src="<?= asset('images/barcom-logo-512.png') ?>"
           alt="BARCOM" width="120" height="120">
      <img class="auth-seal" src="<?= asset('images/dasmarinas-seal.png') ?>"
           alt="Opisyal na selyo ng Lungsod ng Dasmariñas" width="120" height="120">
    </div>
    <a class="btn btn-ghost" style="align-self: flex-start; min-height: 44px;" href="<?= url('landing') ?>">← Back</a>

    <div>
      <h2 style="margin: 0 0 6px; font-size: 32px; letter-spacing: -0.02em;">Create Account</h2>
      <p style="margin: 0; font-size: 14px; color: color-mix(in srgb, var(--color-text) 65%, transparent);">
        Kailangan ito para masubaybayan ninyo ang inyong reklamo.
      </p>
    </div>

    <form method="post" action="<?= url('register/submit') ?>" style="display: flex; flex-direction: column; gap: 14px;">
      <?= csrfField() ?>

      <div class="form-grid">
        <div class="field">
          <label for="first_name">First name</label>
          <input class="input" style="min-height: 46px;" id="first_name" name="first_name"
                 value="<?= e(Session::old('first_name')) ?>" required>
        </div>
        <div class="field">
          <label for="last_name">Last name</label>
          <input class="input" style="min-height: 46px;" id="last_name" name="last_name"
                 value="<?= e(Session::old('last_name')) ?>" required>
        </div>
      </div>

      <div class="field">
        <label for="barangay_id">Barangay</label>
        <select class="input" style="min-height: 46px;" id="barangay_id" name="barangay_id">
          <option value="">— Piliin ang inyong barangay —</option>
          <?php foreach ($barangays as $b): ?>
            <option value="<?= e($b['id']) ?>"
              <?= (string) Session::old('barangay_id') === (string) $b['id'] ? 'selected' : '' ?>>
              <?= e($b['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field">
        <label for="contact_no">Contact number</label>
        <!-- PH mobile: 11 digits starting 09. inputmode brings up the number
             pad, maxlength stops the 12th character, and data-digits-only
             strips anything pasted in. The server re-checks all of this. -->
        <input class="input" style="min-height: 46px;" id="contact_no" name="contact_no"
               type="tel" inputmode="numeric" maxlength="11" pattern="09[0-9]{9}"
               value="<?= e(Session::old('contact_no')) ?>" placeholder="09171234567"
               required data-digits-only data-ph-mobile
               title="11 digits, starting with 09 — halimbawa 09171234567">
        <span class="field-hint" data-hint-for="contact_no">11 digits, nagsisimula sa 09</span>
      </div>

      <div class="field">
        <label for="email">Email</label>
        <input class="input" style="min-height: 46px;" type="email" id="email" name="email"
               value="<?= e(Session::old('email')) ?>"
               placeholder="juan.delacruz@email.com" required>
      </div>

      <?php $pw = ['id'=>'password', 'label'=>'Password', 'placeholder'=>'9+ char, letra, numero, simbolo',
                   'autocomplete'=>'new-password', 'rules'=>true];
            include VIEW_PATH . '/partials/password_field.php'; ?>

      <?php $pw = ['id'=>'confirm_password', 'label'=>'Confirm Password',
                   'placeholder'=>'Ulitin ang password', 'autocomplete'=>'new-password'];
            include VIEW_PATH . '/partials/password_field.php'; ?>

      <button type="submit" class="btn btn-primary btn-block"
              style="min-height: 48px; justify-content: center; font-size: 15px;">Sign Up</button>

      <div class="hr" style="margin: 6px 0;"></div>

      <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
        <span style="font-size: 13.5px; color: color-mix(in srgb, var(--color-text) 65%, transparent);">
          May account na?
        </span>
        <a class="btn btn-secondary" style="min-height: 46px;" href="<?= url('login') ?>">Log In</a>
      </div>
      <p style="margin: 6px 0 0; font-size: 12.5px; color: color-mix(in srgb, var(--color-text) 60%, transparent);">
          <a href="<?= url('help') ?>" style="color: var(--color-accent-700);"><?= e(t('Need help? Open the Help Center')) ?></a>
        </p>
    </form>
  </div>


</div>
