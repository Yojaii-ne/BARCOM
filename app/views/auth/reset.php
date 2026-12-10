<?php
/**
 * Enter the code and choose a new password.
 *
 * Kept on its own page rather than behind a link in the email: a barangay
 * resident is likely reading the mail on a phone and typing six digits is
 * more reliable than following a long link that mail apps sometimes mangle.
 */
?>
<div class="auth-grid">
  <div class="auth-form">
    <div style="margin-bottom: 18px;">
      <span class="page-kicker">BARCOM</span>
      <h2 class="page-title" style="margin: 4px 0 6px;">Ilagay ang code.</h2>
      <p class="page-sub" style="text-wrap: pretty;">
        Anim na digit ang code, at may bisa ito sa loob ng
        <?= (int) PasswordReset::TTL_MINUTES ?> minuto.
      </p>
    </div>

    <form method="post" action="<?= url('reset/complete') ?>" class="stack" style="gap: 14px;">
      <?= csrfField() ?>

      <div class="field">
        <label for="email">Email</label>
        <input class="input" style="min-height: 48px;" type="email" id="email" name="email"
               value="<?= e($email) ?>" required autocomplete="email"
               <?= $email === '' ? 'autofocus' : '' ?>>
      </div>

      <div class="field">
        <label for="code">Code</label>
        <input class="input" style="min-height: 52px; font-size: 22px; letter-spacing: 0.4em;
                                    font-family: ui-monospace, monospace; text-align: center;"
               id="code" name="code" required inputmode="numeric" maxlength="6"
               pattern="[0-9]{6}" autocomplete="one-time-code" data-digits-only
               <?= $email !== '' ? 'autofocus' : '' ?> placeholder="000000">
      </div>

      <?php
        $pf = ['id'=>'password', 'name'=>'password', 'label'=>'Bagong password',
               'autocomplete'=>'new-password', 'rules'=>true];
        include VIEW_PATH . '/partials/password_field.php';

        $pf = ['id'=>'confirm_password', 'name'=>'confirm_password',
               'label'=>'Ulitin ang bagong password', 'autocomplete'=>'new-password'];
        include VIEW_PATH . '/partials/password_field.php';
      ?>

      <span style="font-size: 12.5px; color: color-mix(in srgb, var(--color-text) 62%, transparent);">
        Dapat <?= (int) Auth::MIN_PASSWORD_LENGTH ?> karakter man lang.
      </span>

      <button type="submit" class="btn btn-primary btn-block"
              style="min-height: 48px; justify-content: center; font-size: 15px;">
        Palitan ang password
      </button>

      <div class="hr" style="margin: 6px 0;"></div>

      <div style="display: flex; gap: 12px; flex-wrap: wrap; justify-content: space-between;">
        <a href="<?= url('login') ?>" style="font-size: 13.5px;">← Bumalik sa log in</a>
        <a href="<?= url('forgot') ?>?email=<?= rawurlencode($email) ?>" style="font-size: 13.5px;">
          Humiling ng bagong code
        </a>
      </div>
    </form>
  </div>

  <aside class="auth-panel">
    <span class="page-kicker">Kung wala pang dumarating</span>
    <h3 style="margin: 6px 0 10px; font-size: 20px; letter-spacing: -0.02em;">
      Tingnan ang spam folder.
    </h3>
    <p style="font-size: 13.5px; line-height: 1.6; text-wrap: pretty;">
      Minsan napupunta roon ang unang mensahe. Kung wala pa rin pagkatapos ng
      ilang minuto, humiling ng bago — mapapawalang-bisa nito ang luma.
    </p>
  </aside>
</div>
