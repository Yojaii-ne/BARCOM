<?php
/**
 * Ask for a reset code.
 *
 * The wording never confirms whether an address is registered — someone
 * typing neighbours' emails into this form should learn nothing about who
 * has an account, since having one here means having a complaint.
 */
?>
<div class="auth-grid">
  <div class="auth-form">
    <div style="margin-bottom: 18px;">
      <span class="page-kicker">BARCOM</span>
      <h2 class="page-title" style="margin: 4px 0 6px;">Nakalimutang password.</h2>
      <p class="page-sub" style="text-wrap: pretty;">
        Ilagay ang email na ginamit ninyo sa pag-sign up. Padadalhan namin kayo
        ng anim na digit na code.
      </p>
    </div>

    <form method="post" action="<?= url('forgot/send') ?>" class="stack" style="gap: 14px;">
      <?= csrfField() ?>
      <div class="field">
        <label for="email">Email</label>
        <input class="input" style="min-height: 48px;" type="email" id="email" name="email"
               value="<?= e($email) ?>" required autocomplete="email" autofocus
               placeholder="pangalan@email.com">
      </div>

      <button type="submit" class="btn btn-primary btn-block"
              style="min-height: 48px; justify-content: center; font-size: 15px;">
        Ipadala ang code
      </button>

      <div class="hr" style="margin: 6px 0;"></div>

      <div style="display: flex; gap: 12px; flex-wrap: wrap; justify-content: space-between;">
        <a href="<?= url('login') ?>" style="font-size: 13.5px;">← Bumalik sa log in</a>
        <a href="<?= url('reset') ?>" style="font-size: 13.5px;">May code na ako</a>
      </div>
    </form>
  </div>

  <aside class="auth-panel">
    <span class="page-kicker">Paalala</span>
    <h3 style="margin: 6px 0 10px; font-size: 20px; letter-spacing: -0.02em;">
      Hindi namin hinihingi ang inyong password.
    </h3>
    <p style="font-size: 13.5px; line-height: 1.6; text-wrap: pretty;">
      Walang kawani ng barangay ang hihingi ng inyong code o password. Kung may
      tumawag o nag-text na humihingi nito, huwag ibigay at ipagbigay-alam sa
      barangay hall.
    </p>
  </aside>
</div>

<?php $fpOpen = true; include VIEW_PATH . "/auth/forgot_modal.php"; ?>
