<?php
/**
 * Change-email modal — like Forgot password:
 *
 *   1 · Emails   current email, new email, confirm new email → code to the NEW email
 *   2 · Code     enter it; a correct code changes the account email
 *   3 · Done     green check; the old email gets a notice
 *
 * Talks to account/email/* (AccountController). Uses the forgot-password
 * modal's styles (fp-*).
 */
?>
<div class="dialog-backdrop fp-backdrop" data-ce hidden
     data-url-send="<?= e(url('account/email/send')) ?>"
     data-url-verify="<?= e(url('account/email/verify')) ?>"
     data-csrf="<?= e(Session::csrf()) ?>">
  <div class="dialog fp-dialog" role="dialog" aria-modal="true" aria-labelledby="ce-title">

    <div class="fp-head">
      <span class="dialog-title" id="ce-title"><?= e(t('Change email')) ?></span>
      <button type="button" class="btn btn-ghost fp-x" data-ce-close aria-label="Close">&times;</button>
    </div>

    <ol class="fp-steps" aria-hidden="true">
      <li data-ce-dot="1" class="is-on"><span>1</span><?= e(t('Email')) ?></li>
      <li data-ce-dot="2"><span>2</span><?= e(t('Code')) ?></li>
      <li data-ce-dot="3"><span>3</span><?= e(t('Done')) ?></li>
    </ol>

    <p class="fp-alert" data-ce-alert role="alert" hidden></p>

    <!-- ── 1 · Emails ── -->
    <form class="fp-step" data-ce-step="1" novalidate>
      <p class="fp-text"><?= e(t('Enter your current email, then the new email twice. We will send a 6-digit code to the NEW email.')) ?></p>
      <div class="field">
        <label for="ce-current"><?= e(t('Current email')) ?></label>
        <input class="input" type="email" id="ce-current" name="current_email" autocomplete="email" required>
      </div>
      <div class="field">
        <label for="ce-new"><?= e(t('New email')) ?></label>
        <input class="input" type="email" id="ce-new" name="new_email" autocomplete="off" required>
      </div>
      <div class="field">
        <label for="ce-confirm"><?= e(t('Confirm new email')) ?></label>
        <input class="input" type="email" id="ce-confirm" name="confirm_email" autocomplete="off" required>
        <span class="fp-match" data-ce-match></span>
      </div>
      <button type="submit" class="btn btn-primary btn-block fp-btn"><?= e(t('Send code')) ?></button>
    </form>

    <!-- ── 2 · Code ── -->
    <form class="fp-step" data-ce-step="2" novalidate hidden>
      <p class="fp-text" data-ce-sent></p>
      <div class="field">
        <label for="ce-code"><?= e(t('6-digit code')) ?></label>
        <input class="input fp-code" type="text" id="ce-code" name="code" inputmode="numeric"
               autocomplete="one-time-code" maxlength="6" pattern="\d{6}" placeholder="••••••" required>
      </div>
      <button type="submit" class="btn btn-primary btn-block fp-btn"><?= e(t('Confirm and change email')) ?></button>
      <div class="fp-links">
        <button type="button" class="fp-link" data-ce-resend><?= e(t('Resend code')) ?></button>
        <button type="button" class="fp-link" data-ce-back><?= e(t('Use a different email')) ?></button>
      </div>
    </form>

    <!-- ── 3 · Done ── -->
    <div class="fp-step fp-done" data-ce-step="3" hidden>
      <div class="result-pop-icon" aria-hidden="true">&#10003;</div>
      <div class="result-pop-title" style="color:#15803d"><?= e(t('Email changed')) ?></div>
      <p class="fp-text" style="text-align:center" data-ce-done></p>
      <button type="button" class="btn btn-primary btn-block fp-btn" data-ce-finish><?= e(t('Done')) ?></button>
    </div>
  </div>
</div>
