<?php
/**
 * "Add Employee" / "Add Administrator" — the add-staff form in a modal,
 * opened by the button beside Archived.
 *
 * When the server turns the form back (an email already in use, a bad
 * number), the page comes back with the modal already open and the typed
 * values kept; the reason shows in the usual message pop-up above it.
 *
 * Expects the same variables as employee_form.php.
 */
$reopen     = Session::getFlash('reopen_staff') !== null;
$inModal    = true;
?>
<div class="dialog-backdrop staff-backdrop" data-modal="add-staff" <?= $reopen ? 'data-modal-autoopen' : '' ?> hidden>
  <div class="dialog staff-dialog" role="dialog" aria-modal="true" aria-labelledby="add-staff-title">
    <?php include VIEW_PATH . '/partials/employee_form.php'; ?>
  </div>
</div>
