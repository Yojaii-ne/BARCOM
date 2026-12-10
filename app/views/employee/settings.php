<?php
/**
 * Shared between the Employee and the Admin. $routePrefix decides which
 * role's routes the forms post to; it defaults to 'employee' so the
 * employee screens work unchanged, and the admin wrapper sets it to 'admin'.
 */
$rp = $routePrefix ?? 'employee';
?>
<main class="page page-narrow">
  <div>
    <span class="page-kicker">Settings</span>
    <h2 class="page-title">Ang inyong account.</h2>
  </div>

  <form method="post" action="<?= url($rp . '/settings/profile') ?>" class="box">
    <?= csrfField() ?>
    <h6 style="margin:0">Personal Information</h6>
    <div class="form-grid">
      <div class="field">
        <label for="first_name">First name</label>
        <input class="input" id="first_name" name="first_name" value="<?= e($user['first_name']) ?>" required>
      </div>
      <div class="field">
        <label for="last_name">Last name</label>
        <input class="input" id="last_name" name="last_name" value="<?= e($user['last_name']) ?>" required>
      </div>
      <div class="field field-wide">
        <label for="position">Posisyon</label>
        <input class="input" id="position" name="position" value="<?= e($user['position']) ?>">
      </div>
    </div>
    <label class="checkbox">
      <input type="checkbox" name="dark_mode" value="1" <?= $user['dark_mode'] ? 'checked' : '' ?>>
      <span>Dark mode</span>
    </label>
    <div class="form-actions"><button type="submit" class="btn btn-primary">I-save</button></div>
  </form>

  <!-- Read-only: only a superadmin may change desk grants. -->
  <div class="box">
    <h6 style="margin:0">Mga desk na bukas sa inyo</h6>
    <div class="cluster">
      <?php foreach ($desks as $d): ?>
        <span class="tag <?= $d['is_confidential'] ? 'tag-accent' : 'tag-neutral' ?>">
          <?= e($d['name']) ?>
        </span>
      <?php endforeach; ?>
      <?php if (!$desks): ?>
        <span class="row-note">Wala pang naitatalagang desk. Makipag-ugnayan sa Superadmin.</span>
      <?php endif; ?>
    </div>
  </div>

  <?php include VIEW_PATH . '/partials/settings_prefs.php'; ?>

  <form method="post" action="<?= url($rp . '/settings/password') ?>" class="box">
    <?= csrfField() ?>
    <h6 style="margin:0">Change Password</h6>
    <?php foreach ([
      ['id'=>'old_password',     'label'=>'Old password',     'placeholder'=>'Kasalukuyang password',    'autocomplete'=>'current-password'],
      ['id'=>'new_password',     'label'=>'New password',     'placeholder'=>'9+ char, letra, numero, simbolo',    'autocomplete'=>'new-password', 'rules'=>true],
      ['id'=>'confirm_password', 'label'=>'Confirm password', 'placeholder'=>'Ulitin ang bagong password','autocomplete'=>'new-password'],
    ] as $pw) { include VIEW_PATH . '/partials/password_field.php'; } ?>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Palitan ang password</button></div>
  </form>
  <?php // Account email (Change email), Help Center and Log Out. ?>
  <?php include VIEW_PATH . '/partials/settings_account.php'; ?>
</main>
