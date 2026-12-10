<?php
/**
 * The collaborating departments, as a resident sees them.
 *
 * Above the timeline, because it answers a question the timeline raises: why
 * is another department writing on my case? Read-only — a resident does not
 * choose who works on it — and no names, only the department.
 */
$collabs = $collaborators ?? [];
if (!$collabs) {
    return;
}
?>
<section class="box">
  <div class="section-head">
    <h6 style="margin:0"><?= e(t('Departments working on this')) ?></h6>
  </div>
  <p class="row-note" style="margin:0">
    <?= e(t('These departments were brought in to help with your case.')) ?>
  </p>
  <div class="cluster" style="gap:8px;flex-wrap:wrap">
    <?php foreach ($collabs as $c): ?>
      <span class="tag tag-outline"><?= e($c['category']) ?></span>
    <?php endforeach; ?>
  </div>
</section>
