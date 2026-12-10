<!--
  Verify Email — the step between sign-up and the first login.

  The messages ("we sent a code", "wrong code") are shown inline above the
  code box rather than as a pop-up: a pop-up sat on top of the very field
  the resident needed, and on a phone read as the whole screen.

  When the account is not known from the session (tab closed, code opened
  on another phone) the screen asks for the email too, so there is always
  somewhere to enter a code.
-->
<?php
$known   = $known ?? true;
$okMsg   = Session::getFlash('success');
$errMsg  = Session::getFlash('error');
?>
<div class="auth-split">

  <div class="auth-pane" data-no-popup>
    <a class="btn btn-ghost" style="align-self: flex-start; min-height: 44px;" href="<?= url('login') ?>">← Back</a>

    <div>
      <h2 style="margin: 0 0 6px; font-size: 32px; letter-spacing: -0.02em;">Verify your email</h2>
      <?php if ($known && $okMsg): ?>
        <p style="margin: 0; font-size: 14px; color: color-mix(in srgb, var(--color-text) 65%, transparent);">
          Ilagay sa ibaba ang 6-digit code. Mag-e-expire ito sa loob ng <?= (int) $ttlMinutes ?> minuto.
        </p>
      <?php elseif ($known): ?>
        <p style="margin: 0; font-size: 14px; color: color-mix(in srgb, var(--color-text) 65%, transparent);">
          Nagpadala kami ng 6-digit code sa <strong><?= e($email) ?></strong>.
          Ilagay ito sa ibaba. Mag-e-expire ito sa loob ng <?= (int) $ttlMinutes ?> minuto.
        </p>
      <?php else: ?>
        <p style="margin: 0; font-size: 14px; color: color-mix(in srgb, var(--color-text) 65%, transparent);">
          Ilagay ang email na ginamit ninyo sa pag-sign up at ang 6-digit code na natanggap ninyo.
        </p>
      <?php endif; ?>
    </div>

    <?php if ($okMsg): ?>
      <div class="verify-note verify-note-ok" role="status"><?= e($okMsg) ?></div>
    <?php endif; ?>
    <?php if ($errMsg): ?>
      <div class="verify-note verify-note-err" role="alert"><?= e($errMsg) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= url('verify/submit') ?>" style="display: flex; flex-direction: column; gap: 14px;">
      <?= csrfField() ?>

      <?php if ($known): ?>
        <input type="hidden" name="email" value="<?= e($email) ?>">
      <?php else: ?>
        <div class="field">
          <label for="v_email">Email</label>
          <input class="input" type="email" id="v_email" name="email" required
                 value="<?= e($email) ?>" autocomplete="email" style="min-height: 48px;">
        </div>
      <?php endif; ?>

      <div class="field">
        <label for="code">Verification code</label>
        <!-- inputmode numeric brings up the number pad on a phone;
             autocomplete one-time-code lets iOS and Android autofill it. -->
        <input class="input otp-input" type="text" id="code" name="code"
               inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
               autocomplete="one-time-code" placeholder="000000"
               required <?= $known ? 'autofocus' : '' ?> data-digits-only>
      </div>

      <button type="submit" class="btn btn-primary btn-block"
              style="min-height: 48px; justify-content: center; font-size: 15px;">Verify</button>
    </form>

    <div class="hr" style="margin: 6px 0;"></div>

    <form method="post" action="<?= url('verify/resend') ?>"
          style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
      <?= csrfField() ?>
      <span style="font-size: 13.5px; color: color-mix(in srgb, var(--color-text) 65%, transparent);">
        Hindi dumating ang code?
      </span>
      <?php if ($known): ?>
        <input type="hidden" name="email" value="<?= e($email) ?>">
      <?php else: ?>
        <?php // Resend needs the email too; the one typed above is copied in. ?>
        <input type="hidden" name="email" value="<?= e($email) ?>" data-copy-from="v_email">
      <?php endif; ?>
      <button type="submit" class="btn btn-secondary" style="min-height: 46px;">Resend code</button>
    </form>

    <p style="margin: 0; font-size: 12.5px; color: color-mix(in srgb, var(--color-text) 55%, transparent);">
      Tingnan din po ang inyong spam folder.
    </p>
  </div>

  <aside class="auth-panel">
    <span class="auth-panel-kicker">BARCOM</span>
    <h3 class="auth-panel-title">Isang hakbang na lang bago kayo makapagsumite.</h3>
  </aside>

</div>
<script>
  // Resend uses the email typed in the Verify form.
  document.querySelectorAll('[data-copy-from]').forEach(function (h) {
    var src = document.getElementById(h.getAttribute('data-copy-from'));
    if (!src) return;
    h.form.addEventListener('submit', function () { h.value = src.value; });
  });
</script>
