<?php
/**
 * Overview of the newest generated forms (Proceeding Sheet, Monitoring
 * Sheet, Escalation / Resolution Form) on the cases in this Entry List, so
 * staff can track the paperwork without opening each case.
 *
 * Staff only — the forms hold internal findings. Needs: $complaints.
 */
if (!in_array(Auth::role(), ['employee', 'admin', 'superadmin'], true) || empty($complaints)) {
    return;
}
$recentForms = CaseForms::recentFor(array_column($complaints, 'id'), 6);
if (!$recentForms) {
    return;
}
?>
<section class="box entry-forms">
  <div class="section-head">
    <h6 style="margin:0"><?= e(t('Recent generated forms')) ?></h6>
    <span class="row-meta"><?= e(t('Newest first, from the cases in this list')) ?></span>
  </div>
  <div class="entry-forms-list">
    <?php foreach ($recentForms as $rf): $ok = $rf['status'] === 'approved'; ?>
      <a class="entry-form" href="<?= url('case/sheet/' . (int) $rf['id']) ?>" target="_blank" rel="noopener">
        <span class="entry-form-label"><?= e($rf['label']) ?></span>
        <span class="row-meta mono"><?= e($rf['tracking_no']) ?></span>
        <span class="row-meta"><?= e(timeAgo($rf['created_at'])) ?></span>
        <span class="entry-form-status <?= $ok ? 'is-ok' : 'is-draft' ?>"><?= e($ok ? t('Approved') : t('Draft')) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</section>
