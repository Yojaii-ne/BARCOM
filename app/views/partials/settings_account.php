<?php
/**
 * The foot of every Settings page, for every role: the account email (with
 * Change email), the Help Center, and Log Out.
 */
$acctUser = Auth::user();
?>
<section class="box" id="phone-notifications" data-push-box>
  <h6 style="margin:0"><?= e(t('Phone notifications')) ?></h6>
  <p class="row-note" style="margin:0">
    <?= e(t('Get a notification on this phone or computer when there is an update on a case — even when BARCOM is closed.')) ?>
  </p>
  <p class="push-status" data-push-status><?= e(t('Checking this device…')) ?></p>
  <p class="row-note" data-push-ios hidden style="margin:0">
    <?= e(t('On iPhone or iPad: tap Share, choose "Add to Home Screen", open BARCOM from the new icon, then turn this on.')) ?>
  </p>
  <div class="form-actions" style="justify-content:flex-start;flex-wrap:wrap;gap:8px">
    <button type="button" class="btn btn-primary" style="min-height:46px" data-push-on hidden><?= e(t('Turn on')) ?></button>
    <button type="button" class="btn btn-secondary" style="min-height:46px" data-push-test hidden><?= e(t('Send test notification')) ?></button>
    <button type="button" class="btn btn-secondary" style="min-height:46px" data-push-off hidden><?= e(t('Turn off')) ?></button>
  </div>
</section>

<section class="box" id="account-email">
  <h6 style="margin:0"><?= e(t('Account email')) ?></h6>
  <div class="kv-list">
    <div class="kv"><span class="kv-k"><?= e(t('Email')) ?></span><span class="kv-v" translate="no"><?= e($acctUser['email'] ?? '') ?></span></div>
  </div>
  <p class="row-note" style="margin:0">
    <?= e(t('To change it, enter your current email and the new one. A 6-digit code is sent to the new email to confirm it is yours.')) ?>
  </p>
  <div class="form-actions" style="justify-content:flex-start">
    <button type="button" class="btn btn-secondary" style="min-height:46px" data-ce-open><?= e(t('Change email')) ?></button>
  </div>
</section>

<section class="settings-foot">
  <a class="btn btn-secondary" style="min-height:48px" href="<?= url('help') ?>"><?= e(t('Help Center')) ?></a>
  <form method="post" action="<?= url('logout') ?>">
    <?= csrfField() ?>
    <button type="submit" class="btn btn-secondary settings-logout" style="min-height:48px">Log Out</button>
  </form>
</section>

<?php include VIEW_PATH . '/account/email_modal.php'; ?>
