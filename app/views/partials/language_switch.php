<?php
/**
 * The language toggle.
 *
 * Two languages, so a dropdown was the wrong control: it made a one-tap
 * choice into open-read-select-close, and sat in the header taking the room
 * of a real field. This is one button showing both options with the current
 * one marked, and pressing it switches.
 *
 * A form rather than a link, because it changes something. "back" carries the
 * current path so the person stays on the page they were reading; the handler
 * accepts only a same-site path.
 */
$current = Lang::code();
$other   = $current === 'en' ? 'fil' : 'en';
$here    = $_SERVER['REQUEST_URI'] ?? '';

/* Short labels. TG rather than FIL because that is what people write. */
$short = ['en' => 'EN', 'fil' => 'TG'];
?>
<form method="post" action="<?= url('language') ?>" class="lang-toggle">
  <?= csrfField() ?>
  <input type="hidden" name="back" value="<?= e($here) ?>">
  <input type="hidden" name="language" value="<?= e($other) ?>">

  <button type="submit" class="lang-toggle-btn" translate="no"
          title="<?= e($other === 'en' ? 'Switch to English' : 'Lumipat sa Tagalog') ?>"
          aria-label="<?= e($other === 'en' ? 'Switch to English' : 'Lumipat sa Tagalog') ?>">
    <?php foreach (['en', 'fil'] as $code): ?>
      <span class="lang-toggle-half <?= $current === $code ? 'is-on' : '' ?>"><?= $short[$code] ?></span>
    <?php endforeach; ?>
  </button>
</form>
