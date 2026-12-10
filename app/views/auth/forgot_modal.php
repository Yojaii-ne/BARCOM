<?php
/**
 * Forgot-password modal — three steps in one pop-up:
 *
 *   1 · Email          send a 6-digit code
 *   2 · Code           enter it; a green check confirms it, then
 *                      "Change the password"
 *   3 · New password   New password + Confirm password → saved to the account
 *
 * Talks to forgot/ajax/* (AuthController). Without JavaScript the link still
 * goes to the old /forgot page, which keeps working.
 *
 * $fpOpen = true opens it on load (the /forgot page).
 */
$fpOpen = !empty($fpOpen);
?>
<div class="dialog-backdrop fp-backdrop" data-fp <?= $fpOpen ? 'data-fp-autoopen' : '' ?> hidden
     data-url-send="<?= e(url('forgot/ajax/send')) ?>"
     data-url-verify="<?= e(url('forgot/ajax/verify')) ?>"
     data-url-password="<?= e(url('forgot/ajax/password')) ?>"
     data-csrf="<?= e(Session::csrf()) ?>">
  <div class="dialog fp-dialog" role="dialog" aria-modal="true" aria-labelledby="fp-title">

    <div class="fp-head">
      <span class="dialog-title" id="fp-title"><?= e(t('Forgot password')) ?></span>
      <button type="button" class="btn btn-ghost fp-x" data-fp-close aria-label="Close">&times;</button>
    </div>

    <ol class="fp-steps" aria-hidden="true">
      <li data-fp-dot="1" class="is-on"><span>1</span><?= e(t('Email')) ?></li>
      <li data-fp-dot="2"><span>2</span><?= e(t('Code')) ?></li>
      <li data-fp-dot="3"><span>3</span><?= e(t('New password')) ?></li>
    </ol>

    <p class="fp-alert" data-fp-alert role="alert" hidden></p>

    <!-- ── 1 · Email ── -->
    <form class="fp-step" data-fp-step="1" novalidate>
      <p class="fp-text"><?= e(t('Enter the email you registered with. We will send a 6-digit code to it.')) ?></p>
      <div class="field">
        <label for="fp-email"><?= e(t('Email')) ?></label>
        <input class="input" type="email" id="fp-email" name="email" autocomplete="email"
               placeholder="juan.delacruz@email.com" required>
      </div>
      <button type="submit" class="btn btn-primary btn-block fp-btn"><?= e(t('Send code')) ?></button>
      <a class="btn btn-secondary btn-block fp-btn" data-fp-signup hidden href="<?= e(url('register')) ?>"><?= e(t('Sign Up instead')) ?></a>
    </form>

    <!-- ── 2 · Code ── -->
    <form class="fp-step" data-fp-step="2" novalidate hidden>
      <p class="fp-text" data-fp-sent></p>
      <div class="field">
        <label for="fp-code"><?= e(t('6-digit code')) ?></label>
        <input class="input fp-code" type="text" id="fp-code" name="code" inputmode="numeric"
               autocomplete="one-time-code" maxlength="6" pattern="\d{6}" placeholder="••••••" required>
      </div>

      <div class="fp-ok" data-fp-verified hidden>
        <span class="fp-ok-icon" aria-hidden="true">&#10003;</span>
        <span><strong><?= e(t('Code verified')) ?></strong><br><?= e(t('The code is correct. You can now change your password.')) ?></span>
      </div>

      <button type="submit" class="btn btn-primary btn-block fp-btn" data-fp-verify><?= e(t('Verify code')) ?></button>
      <button type="button" class="btn btn-primary btn-block fp-btn" data-fp-tochange hidden><?= e(t('Change the password')) ?></button>
      <div class="fp-links" data-fp-codelinks>
        <button type="button" class="fp-link" data-fp-resend><?= e(t('Resend code')) ?></button>
        <button type="button" class="fp-link" data-fp-back><?= e(t('Use a different email')) ?></button>
      </div>
    </form>

    <!-- ── 3 · New password ── -->
    <form class="fp-step" data-fp-step="3" novalidate hidden>
      <div class="field">
        <label for="fp-pass"><?= e(t('New password')) ?></label>
        <div class="fp-pw">
          <input class="input" type="password" id="fp-pass" name="password" autocomplete="new-password" required>
          <button type="button" class="fp-eye" data-fp-eye="fp-pass" aria-label="Show password" data-show="<?= e(t('Show')) ?>" data-hide="<?= e(t('Hide')) ?>"><?= e(t('Show')) ?></button>
        </div>
        <ul class="fp-rules" data-fp-rules>
          <?php // The same four rules Auth::passwordProblem() enforces on the server. ?>
          <li data-rule="len" data-min="<?= (int) Auth::MIN_PASSWORD_LENGTH ?>"><?= e(sprintf(t('At least %d characters'), Auth::MIN_PASSWORD_LENGTH)) ?></li>
          <li data-rule="letter"><?= e(t('At least one letter')) ?></li>
          <li data-rule="digit"><?= e(t('At least one number')) ?></li>
          <li data-rule="symbol"><?= e(t('At least one special character (e.g. ! @ # $ %)')) ?></li>
        </ul>
      </div>
      <div class="field">
        <label for="fp-pass2"><?= e(t('Confirm password')) ?></label>
        <div class="fp-pw">
          <input class="input" type="password" id="fp-pass2" name="confirm_password" autocomplete="new-password" required>
          <button type="button" class="fp-eye" data-fp-eye="fp-pass2" aria-label="Show password" data-show="<?= e(t('Show')) ?>" data-hide="<?= e(t('Hide')) ?>"><?= e(t('Show')) ?></button>
        </div>
        <span class="fp-match" data-fp-match></span>
      </div>
      <button type="submit" class="btn btn-primary btn-block fp-btn"><?= e(t('Save new password')) ?></button>
    </form>

    <!-- ── Done ── -->
    <div class="fp-step fp-done" data-fp-step="4" hidden>
      <div class="result-pop-icon" aria-hidden="true">&#10003;</div>
      <div class="result-pop-title" style="color:#15803d"><?= e(t('Password changed')) ?></div>
      <p class="fp-text" style="text-align:center"><?= e(t('Your new password is saved. Log in with it now.')) ?></p>
      <button type="button" class="btn btn-primary btn-block fp-btn" data-fp-login><?= e(t('Log in')) ?></button>
    </div>
  </div>
</div>
