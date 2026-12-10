<!--
  Log In — the two-column split from the design: form on the left, accent
  panel on the right. Both halves are full-height and collapse to a single
  column below 340px per column, so the accent panel stacks under the form
  on a phone.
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
      <h2 style="margin: 0 0 6px; font-size: 32px; letter-spacing: -0.02em;">Log In</h2>
      <p style="margin: 0; font-size: 14px; color: color-mix(in srgb, var(--color-text) 65%, transparent);">
        Gamitin ang email na inirehistro sa barangay.
      </p>
    </div>

    <form method="post" action="<?= url('login/submit') ?>" style="display: flex; flex-direction: column; gap: 14px;">
      <?= csrfField() ?>

      <div class="field">
        <label for="email">Email</label>
        <input class="input" style="min-height: 46px;" type="email" id="email" name="email"
               value="<?= e(Session::old('email')) ?>"
               placeholder="juan.delacruz@email.com" required autofocus>
      </div>

      <?php $pw = ['id'=>'password', 'label'=>'Password', 'placeholder'=>'••••••••',
                   'autocomplete'=>'current-password'];
            include VIEW_PATH . '/partials/password_field.php'; ?>

      <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
        <label style="display: flex; align-items: center; gap: 8px; font-size: 13.5px; min-height: 44px;">
          <input type="checkbox" name="remember" value="1"> Remember me
        </label>
        <a href="<?= url('forgot') ?>" data-fp-open style="font-size: 13.5px;">Forgot password?</a>
      </div>

      <button type="submit" class="btn btn-primary btn-block"
              style="min-height: 48px; justify-content: center; font-size: 15px;">Log In</button>

      <div class="hr" style="margin: 6px 0;"></div>

      <!--
        Registration is for residents only. Staff, Admin and Superadmin
        accounts are created by someone who has seen the person's ID, so a
        sign-up link on a barangay device is an invitation to a mistake.
      -->
      <?php if (!$staffLogin): ?>
        <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
          <span style="font-size: 13.5px; color: color-mix(in srgb, var(--color-text) 65%, transparent);">
            Wala pang account?
          </span>
          <a class="btn btn-secondary" style="min-height: 46px;" href="<?= url('register') ?>">Sign Up</a>
        </div>
        <p style="margin: 6px 0 0; font-size: 12.5px; color: color-mix(in srgb, var(--color-text) 60%, transparent);">
          <a href="<?= url('help') ?>" style="color: var(--color-accent-700);"><?= e(t('Need help? Open the Help Center')) ?></a>
        </p>
        <?php if (Auth::verificationRequired()): ?>
          <p style="margin: 6px 0 0; font-size: 12.5px; color: color-mix(in srgb, var(--color-text) 60%, transparent);">
            May verification code na?
            <a href="<?= url('verify') ?>" style="color: var(--color-accent-700);">Ilagay ito dito</a>.
          </p>
        <?php endif; ?>
      <?php else: ?>
        <p style="margin: 0; font-size: 13px; color: color-mix(in srgb, var(--color-text) 62%, transparent); text-wrap: pretty;">
          Ang account ng kawani ay ginagawa ng Admin o Superadmin. Makipag-ugnayan
          sa kanila kung wala pa kayong access.
        </p>
        <p style="margin: 0; font-size: 12.5px; color: color-mix(in srgb, var(--color-text) 60%, transparent);">
          Residente? <a href="<?= url('login') ?>" style="color: var(--color-accent-700);">Mag-log in dito</a>.
        </p>
      <?php endif; ?>
    </form>
  </div>

  <?php // Outside the login <form>: the modal has forms of its own. ?>
  <?php include VIEW_PATH . '/auth/forgot_modal.php'; ?>

</div>
