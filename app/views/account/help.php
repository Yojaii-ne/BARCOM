<?php
/**
 * Help Center — FAQs, troubleshooting guides and how-to articles.
 *
 * $help     HelpContent::forRole() — faq / trouble / howto
 * $audience 'resident' or 'staff'
 * The articles are already in the reader's language (HelpContent::pick), so
 * the article area is marked translate="no".
 */
$sections = [
    'faq'     => [t('FAQs'),                 t('Quick answers to common questions.')],
    'trouble' => [t('Troubleshooting'),      t('Something is not working? Try these steps.')],
    'howto'   => [t('How-to articles'),      t('Step-by-step guides for everyday tasks.')],
];
$total = array_sum(array_map('count', $help));
?>
<main class="page page-narrow help-page">
  <div>
    <span class="page-kicker"><?= e(t('Help Center')) ?></span>
    <h2 class="page-title" style="margin:4px 0">
      <?= e($audience === 'resident' ? t('Help for residents') : t('Help for barangay staff')) ?>
    </h2>
    <p class="row-note" style="margin:0">
      <?= e($audience === 'resident'
          ? t('Filing, tracking and managing your complaints and your account.')
          : t('Reviewing, validating and managing cases, forms and reports.')) ?>
    </p>
  </div>

  <div class="help-search">
    <label for="help-q" class="visually-hidden"><?= e(t('Search help')) ?></label>
    <input class="input" type="search" id="help-q" placeholder="<?= e(t('Search help… e.g. password, code, case type')) ?>" data-help-search>
    <p class="row-note" data-help-none hidden style="margin:6px 0 0"><?= e(t('No article matches your search.')) ?></p>
  </div>

  <nav class="help-tabs" aria-label="<?= e(t('Help sections')) ?>">
    <?php foreach ($sections as $key => [$label]): ?>
      <a class="btn btn-secondary" href="#help-<?= $key ?>"><?= e($label) ?> <span class="help-count"><?= count($help[$key]) ?></span></a>
    <?php endforeach; ?>
  </nav>

  <?php foreach ($sections as $key => [$label, $intro]): ?>
    <section class="box help-section" id="help-<?= $key ?>" data-help-section>
      <div class="section-head" style="flex-direction:column;align-items:flex-start;gap:2px">
        <h6 style="margin:0"><?= e($label) ?></h6>
        <span class="row-meta"><?= e($intro) ?></span>
      </div>
      <div class="help-list" translate="no">
        <?php foreach ($help[$key] as $i => $item): ?>
          <?php $answer = $item['a'];
                $steps  = is_array($answer[0] ?? null) ? $answer[Lang::code() === 'en' ? 1 : 0] : null; ?>
          <details class="help-item" data-help-item id="help-<?= $key ?>-<?= $i + 1 ?>">
            <summary>
              <span><?= e(HelpContent::pick($item['q'])) ?></span>
              <?php if (!empty($item['admin'])): ?><span class="tag tag-outline" style="font-size:10.5px">Admin</span><?php endif; ?>
            </summary>
            <div class="help-body">
              <?php if ($steps !== null): ?>
                <ol><?php foreach ($steps as $st): ?><li><?= e($st) ?></li><?php endforeach; ?></ol>
              <?php else: ?>
                <p><?= e(HelpContent::pick($answer)) ?></p>
              <?php endif; ?>
            </div>
          </details>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endforeach; ?>

  <section class="box">
    <h6 style="margin:0"><?= e(t('Still need help?')) ?></h6>
    <p class="row-note" style="margin:0">
      <?= e($audience === 'resident'
          ? t('Visit or call your Barangay Hall during office hours. Never share your password or verification code with anyone — barangay staff will never ask for it.')
          : t('Ask your barangay Admin, or the Superadmin for desks, accounts and system settings.')) ?>
    </p>
  </section>
</main>

<script>
(function () {
  var q = document.querySelector('[data-help-search]');
  if (!q) return;
  var items = document.querySelectorAll('[data-help-item]');
  var none  = document.querySelector('[data-help-none]');
  // Open the article a link points to (#help-faq-3).
  if (location.hash) { var t = document.querySelector(location.hash); if (t && t.tagName === 'DETAILS') t.open = true; }
  q.addEventListener('input', function () {
    var v = q.value.trim().toLowerCase(), shown = 0;
    items.forEach(function (d) {
      var hit = !v || d.textContent.toLowerCase().indexOf(v) >= 0;
      d.hidden = !hit; if (hit) shown++;
      d.open = !!v && hit && v.length > 2;
    });
    document.querySelectorAll('[data-help-section]').forEach(function (s) {
      s.hidden = !s.querySelector('[data-help-item]:not([hidden])');
    });
    none.hidden = shown > 0;
  });
})();
</script>
