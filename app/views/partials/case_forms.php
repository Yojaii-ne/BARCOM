<?php
/**
 * Generated forms on a case — Proceeding Sheet, Monitoring Sheet, Escalation
 * and Resolution Form — each a DRAFT until an authorised staff member
 * approves it. Staff only; nothing renders for a restricted desk.
 *
 * Needs: $complaint, $restricted.
 */
if (!in_array(Auth::role(), ['employee', 'admin', 'superadmin'], true) || !empty($restricted)) {
    return;
}
$caseForms = CaseForms::forCase((int) $complaint['id']);
if (!$caseForms) {
    return;
}
$drafts = count(array_filter($caseForms, fn($x) => $x['status'] === 'draft'));
?>
<section class="box" id="case-forms">
  <div class="section-head">
    <h6 style="margin:0"><?= e(t('Generated forms')) ?></h6>
    <span class="row-meta"><?= $drafts ? $drafts . ' ' . e(t('awaiting approval')) : e(t('All approved')) ?></span>
  </div>
  <p class="row-note" style="margin:0">
    <?= e(t('Made from what was entered when Submit was pressed. A form stays a draft until approved.')) ?>
  </p>

  <div class="row-list">
    <?php foreach ($caseForms as $cf): $ok = $cf['status'] === 'approved'; ?>
      <div class="row" style="cursor:default;flex-wrap:wrap;gap:8px">
        <span class="row-main">
          <span class="cluster">
            <span class="row-title"><?= e(t(CaseForms::KINDS[$cf['kind']])) ?></span>
            <span class="tag" style="background:<?= $ok ? '#dcfce7' : '#fef3c7' ?>;color:<?= $ok ? '#166534' : '#92400e' ?>">
              <?= e($ok ? t('Approved') : t('Draft')) ?>
            </span>
          </span>
          <span class="row-meta">
            <?= e($cf['data']['action'] ?? '') ?> · <?= e($cf['data']['prepared_by'] ?? '') ?>
            · <?= e(date('M j, Y g:i A', strtotime($cf['created_at']))) ?>
            <?php if ($ok): ?> · <?= e(t('approved by')) ?> <?= e($cf['approver_name'] ?? '') ?><?php endif; ?>
          </span>
        </span>
        <span class="cluster" style="gap:6px">
          <a class="btn btn-ghost" style="min-height:36px" target="_blank" rel="noopener"
             href="<?= url('case/sheet/' . (int) $cf['id']) ?>"><?= e($ok ? t('Download') : t('Preview')) ?></a>
          <form method="post" action="<?= url($ok ? 'case/sheet/reopen' : 'case/sheet/approve') ?>">
            <?= csrfField() ?>
            <input type="hidden" name="form_id" value="<?= (int) $cf['id'] ?>">
            <button type="submit" class="btn <?= $ok ? 'btn-ghost' : 'btn-primary' ?>" style="min-height:36px"
                    onclick="return confirm(<?= e(json_encode($ok ? t('Return this form to draft?') : t('Approve this form and make it official?'))) ?>)">
              <?= e($ok ? t('Reopen') : t('Approve')) ?>
            </button>
          </form>
        </span>
      </div>
    <?php endforeach; ?>
  </div>
</section>
