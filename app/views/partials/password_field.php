<?php
/**
 * A password input with a Show/Hide button beside it.
 *
 * Used by every Change Password block so the three Settings screens cannot
 * drift apart. Include it with the field details in $pw:
 *
 *   <?php $pw = ['id' => 'old_password', 'label' => 'Old password',
 *                'placeholder' => 'Kasalukuyang password'];
 *         include VIEW_PATH . '/partials/password_field.php'; ?>
 *
 * 'name' defaults to 'id'. Without JavaScript the field simply stays masked,
 * which is the safe default.
 */
$pwId          = $pw['id'];
$pwName        = $pw['name']        ?? $pwId;
$pwLabel       = $pw['label'];
$pwPlaceholder = $pw['placeholder'] ?? '';
$pwAutocomplete = $pw['autocomplete'] ?? 'off';

// Show the requirements only where a password is being CHOSEN. On a sign-in
// box, or on the "current password" field, the rules are noise: the password
// already exists and cannot be changed by reading them.
$pwRules = !empty($pw['rules']);
?>
<div class="field">
  <label for="<?= e($pwId) ?>"><?= e($pwLabel) ?></label>
  <div class="pw-row">
    <input class="input" type="password"
           id="<?= e($pwId) ?>" name="<?= e($pwName) ?>"
           placeholder="<?= e($pwPlaceholder) ?>"
           autocomplete="<?= e($pwAutocomplete) ?>" required
           <?= $pwRules ? 'data-pw-rules' : '' ?>>
    <button type="button" class="btn btn-secondary pw-toggle"
            data-pw-toggle="#<?= e($pwId) ?>"
            aria-controls="<?= e($pwId) ?>" aria-pressed="false">Show</button>
  </div>
</div>
