<?php
/**
 * Which categories are confidential, and which are not.
 *
 * Everyone reads this — a staff member needs to know why a category never
 * appears in their filters, and an Admin needs to know before asking for a
 * change. Only the Superadmin can act, so the buttons render for them alone.
 *
 * Marking a category confidential carries its existing cases with it, which
 * is stated here rather than discovered afterwards.
 */
$canSetConfidential = $canSetConfidential ?? false;
?>
<div style="display:flex;flex-direction:column;gap:10px">
  <div>
    <h6 style="margin:0 0 3px">Confidentiality</h6>
    <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent);text-wrap:pretty">
      Ang kompidensyal na kategorya ay nababasa lamang ng kawaning may hawak nito,
      ng Admin at ng Superadmin.
      <?= $canSetConfidential
            ? 'Kayo lang ang makakapagtakda nito. Susunod din ang mga kasong nakatala na sa kategorya.'
            : 'Ang Superadmin lang ang makakapagtakda nito — maaari kayong humiling sa itaas.' ?>
    </span>
  </div>

  <div style="display:flex;flex-direction:column;gap:2px;background:var(--color-divider)">
    <?php foreach ($allCategories as $c): ?>
      <div style="background:var(--color-bg);padding:12px 2px;display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <div style="flex:1 1 240px;display:flex;flex-direction:column;gap:3px">
          <div class="cluster">
            <span style="font-family:var(--font-heading);font-weight:800;font-size:15px">
              <?= e($c['name']) ?>
            </span>
            <?php if ($c['is_confidential']): ?>
              <span class="badge-confidential">Confidential</span>
            <?php else: ?>
              <span class="tag tag-neutral" style="font-size:10.5px">Bukas sa lahat ng desk</span>
            <?php endif; ?>
          </div>
          <span class="row-meta"><?= e($c['department']) ?></span>
        </div>

        <?php if ($canSetConfidential): ?>
          <form method="post" action="<?= url('superadmin/categories/confidential') ?>"
                data-confirm-submit="<?= $c['is_confidential']
                      ? 'Mababasa na ito ng lahat ng desk, pati ang mga kasong nakatala na. Magpatuloy?'
                      : 'Ang mga kasong nakatala rito ay magiging kompidensyal din. Magpatuloy?' ?>">
            <?= csrfField() ?>
            <input type="hidden" name="category_id" value="<?= e($c['id']) ?>">
            <input type="hidden" name="confidential" value="<?= $c['is_confidential'] ? '0' : '1' ?>">
            <button type="submit" class="btn btn-secondary" style="min-height:40px;font-size:12.5px">
              <?= $c['is_confidential'] ? 'Undo — gawing bukas' : 'Mark confidential' ?>
            </button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</div>
