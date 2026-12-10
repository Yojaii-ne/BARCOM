<?php
/**
 * Collaborating departments.
 *
 * Sits between the Action Panel and Privacy Options: after what can be done
 * to the case, before who may see it — which is what this is a part of.
 *
 * Bringing a desk in does NOT change what the case is about. Its categories
 * are untouched, so the counts and the analytics stay honest; this is purely
 * about who else is working on it.
 */
$collabs   = $collaborators ?? [];
$canManage = in_array(Auth::role(), ['employee', 'admin', 'superadmin'], true) && empty($restricted);
$rp        = $rp ?? $routePrefix;
?>
<section class="box" id="collaboration">
  <div class="section-head">
    <h6 style="margin:0"><?= e(t('Collaborating departments')) ?></h6>
    <span class="row-meta">
      <?= $collabs ? count($collabs) . ' ' . e(t('on this case')) : e(t('None yet')) ?>
    </span>
  </div>

  <p class="row-note" style="margin:0">
    <?= e(t('A department brought in here can open this case and act on it. The case keeps its own category.')) ?>
  </p>

  <?php if ($collabs): ?>
    <div class="row-list">
      <?php foreach ($collabs as $c): ?>
        <div class="row" style="cursor:default">
          <span class="row-main">
            <span class="cluster">
              <span class="row-title"><?= e($c['category']) ?></span>
              <?php if (!empty($c['is_confidential'])): ?>
                <span class="tag tag-amber" style="font-size:10.5px"><?= e(t('Confidential')) ?></span>
              <?php endif; ?>
            </span>
            <span class="row-meta">
              <?php if (!empty($c['note'])): ?><?= e($c['note']) ?> · <?php endif; ?>
              <?= e(t('added by')) ?> <?= e($c['added_by_name'] ?: t('staff')) ?>
              · <?= e(date('M j, Y', strtotime($c['created_at']))) ?>
            </span>
          </span>

          <?php if ($canManage): ?>
            <form method="post" action="<?= url($rp . '/case/collaborator/remove') ?>">
              <?= csrfField() ?>
              <input type="hidden" name="complaint_id" value="<?= e($complaint['id']) ?>">
              <input type="hidden" name="category_id" value="<?= e($c['category_id']) ?>">
              <button type="submit" class="btn btn-ghost" style="min-height:36px">
                <?= e(t('Remove')) ?>
              </button>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($canManage && !empty($collabOptions)): ?>
    <form method="post" action="<?= url($rp . '/case/collaborator/add') ?>"
          style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end">
      <?= csrfField() ?>
      <input type="hidden" name="complaint_id" value="<?= e($complaint['id']) ?>">

      <div class="field" style="flex:1 1 200px">
        <label for="collab-cat"><?= e(t('Add a department')) ?></label>
        <select class="input" id="collab-cat" name="category_id" required>
          <option value=""><?= e(t('Choose a department')) ?></option>
          <?php foreach ($collabOptions as $opt): ?>
            <option value="<?= e($opt['id']) ?>"><?= e($opt['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field" style="flex:2 1 260px">
        <label for="collab-note"><?= e(t('Why (optional)')) ?></label>
        <input class="input" id="collab-note" name="note" maxlength="255"
               placeholder="<?= e(t('What is being asked of them')) ?>">
      </div>

      <button type="submit" class="btn btn-secondary"><?= e(t('Add')) ?></button>
    </form>
  <?php endif; ?>
</section>
