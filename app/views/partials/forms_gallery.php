<?php
/**
 * The gallery — forms in force, or forms withdrawn.
 *
 * View opens the file where it can be printed; Download saves a copy under
 * its readable title. Only the Superadmin withdraws or restores one.
 */
$archived = $state === 'archived';
?>
<div style="display:flex;flex-direction:column;gap:2px;background:var(--color-divider)">
  <?php foreach ($approved as $f): ?>
    <div style="background:var(--color-bg);padding:14px 2px;display:flex;flex-wrap:wrap;gap:12px;align-items:flex-start">
      <div style="flex:1 1 280px;display:flex;flex-direction:column;gap:3px">
        <div class="cluster">
          <span style="font-family:var(--font-heading);font-weight:800;font-size:15px">
            <?= e($f['title']) ?>
          </span>
          <span class="tag tag-outline" style="font-size:10.5px"><?= e($f['form_type']) ?></span>
          <?php if ($archived): ?>
            <span class="tag tag-neutral" style="font-size:10.5px">Withdrawn</span>
          <?php endif; ?>
        </div>
        <?php if (!empty($f['description'])): ?>
          <span class="row-note"><?= e($f['description']) ?></span>
        <?php endif; ?>
        <span class="row-meta">
          Naaprubahan <?= e(date('M j, Y', strtotime($f['created_at']))) ?>
          <?= $f['version'] ? ' · v' . e($f['version']) : '' ?>
          <?php if ($archived && !empty($f['archived_by_name'])): ?>
            · Inalis ni <?= e($f['archived_by_name']) ?>
          <?php endif; ?>
        </span>
        <?php if ($archived && !empty($f['archive_note'])): ?>
          <span class="row-note"><?= e($f['archive_note']) ?></span>
        <?php endif; ?>
      </div>

      <div style="display:flex;flex-direction:column;gap:8px;align-items:flex-end">
        <?php if (!$archived && !empty($f['file_path'])): ?>
          <div class="cluster">
            <a class="btn btn-secondary" style="min-height:42px"
               href="<?= asset('uploads/' . $f['file_path']) ?>" target="_blank" rel="noopener">View</a>
            <a class="btn btn-secondary" style="min-height:42px"
               href="<?= url($rp . '/forms/download/' . $f['id']) ?>">Download</a>
            <a class="btn btn-ghost" style="min-height:42px"
               href="<?= asset('uploads/' . $f['file_path']) ?>#print" target="_blank" rel="noopener">Print</a>
          </div>
        <?php elseif (!$archived): ?>
          <span class="row-meta">Walang nakabit na file.</span>
        <?php endif; ?>

        <?php if ($canDecide): ?>
          <!--
            Withdrawing hides a form from everyone who would use it, so the
            reason is asked for at the moment of the decision rather than
            reconstructed later.
          -->
          <form method="post" action="<?= url($rp . '/forms/library-archive') ?>"
                style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"
                data-confirm-submit="<?= $archived
                      ? 'Maibabalik ito sa gamit ng lahat ng barangay. Magpatuloy?'
                      : 'Hindi na ito magagamit ng mga barangay. Magpatuloy?' ?>">
            <?= csrfField() ?>
            <input type="hidden" name="form_id" value="<?= e($f['id']) ?>">
            <input type="hidden" name="archived" value="<?= $archived ? '0' : '1' ?>">
            <input class="input" style="min-height:38px;font-size:12.5px;width:170px" name="note"
                   placeholder="<?= $archived ? 'Bakit ibinabalik?' : 'Bakit inaalis?' ?>">
            <button type="submit" class="btn btn-secondary" style="min-height:38px;font-size:12.5px">
              <?= $archived ? 'Restore' : 'Archive' ?>
            </button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>

  <?php if (!$approved): ?>
    <div style="background:var(--color-bg);padding:28px 2px">
      <p class="empty-title">
        <?= $archived
              ? 'Walang inalis na form sa ' . e($formType) . '.'
              : 'Wala pang naaprubahang form sa ' . e($formType) . '.' ?>
      </p>
      <p class="empty-note">
        <?= $archived
              ? 'Lilitaw dito ang bawat form na inalis sa gamit.'
              : 'Lilitaw dito ang bawat form na naaprubahan ng Superadmin.' ?>
      </p>
    </div>
  <?php endif; ?>
</div>
