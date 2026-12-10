<?php
/**
 * The dictionary tab — what the matcher actually reads.
 *
 * Words are grouped by severity because that is what the tier means to the
 * engine: a HIGH match raises the case's severity on its own, a LOW one needs
 * company. Showing them in one undifferentiated list would hide that.
 */
$archived = $state === 'archived';
?>
<?php if ($archived && $orphanKeywords): ?>
  <!--
    Keywords retired on their own, while their category is still live. They
    would otherwise be invisible: the category is not in the archived list, so
    nothing would show them.
  -->
  <div class="box box-accent">
    <h6 style="margin:0">Naka-archive na keyword sa aktibong kategorya</h6>
    <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent)">
      Hindi na ito tumutugma sa bagong reklamo, ngunit buhay pa ang kategorya nito.
    </span>
    <?php foreach ($orphanKeywords as $catName => $group): ?>
      <div style="display:flex;flex-direction:column;gap:6px">
        <span class="row-meta"><?= e($catName) ?> · <?= e($group['department'] ?? '') ?></span>
        <?php foreach (['HIGH','MEDIUM','LOW'] as $tier): ?>
          <?php foreach ($group['tiers'][$tier] ?? [] as $k): ?>
            <div style="background:var(--color-bg);padding:9px 10px;display:flex;flex-wrap:wrap;gap:10px;align-items:center;border:1px solid var(--color-divider)">
              <span style="flex:1 1 220px">
                <span class="tag tag-neutral" style="font-size:10px"><?= e($tier) ?></span>
                <span style="font-family:ui-monospace,monospace;font-size:13px"><?= e($k['keyword']) ?></span>
                <?php if (!empty($k['archive_note'])): ?>
                  <br><span class="row-meta"><?= e($k['archive_note']) ?></span>
                <?php endif; ?>
              </span>
              <?php if ($canDecide): ?>
                <form method="post" action="<?= url($rp . '/dictionary/keyword') ?>"
                      data-reason-form
                      data-reason-what="Ibabalik ang salitang “<?= e($k['keyword']) ?>” sa diksyunaryo.">
                  <?= csrfField() ?>
                  <input type="hidden" name="keyword_id" value="<?= e($k['id']) ?>">
                  <input type="hidden" name="archived" value="0">
                  <input type="hidden" name="note" value="" data-reason-target>
                  <button type="submit" class="btn btn-secondary" style="min-height:36px;font-size:12px">
                    Restore
                  </button>
                </form>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>

<?php foreach ($dictionary as $c): ?>
  <div class="box">
    <div class="section-head" style="margin:0">
      <div style="display:flex;flex-direction:column;gap:3px">
        <div class="cluster">
          <?php // The colour this category is drawn in on the heat map, shown
                // beside its name so the two are learned together. ?>
          <span class="cat-swatch" style="background:<?= e($c['color'] ?? '#64748b') ?>"
                title="<?= e(t('Colour on the heat map')) ?>"></span>
          <a href="<?= url($rp . '/category/' . $c['id']) ?>"
             style="font-family:var(--font-heading);font-weight:800;font-size:17px;color:var(--color-text)">
            <?= e($c['name']) ?>
          </a>
          <?php if ($c['is_confidential']): ?><span class="badge-confidential">Confidential</span><?php endif; ?>
          <?php if ($c['always_high']): ?><span class="tag tag-accent">Always HIGH</span><?php endif; ?>
          <?php if ($c['auto_low']): ?><span class="tag tag-neutral">Auto LOW</span><?php endif; ?>
          <?php if (!$c['allows_high']): ?><span class="tag tag-neutral">No HIGH tier</span><?php endif; ?>
        </div>
        <span class="row-meta">
          <?= e($c['department']) ?> · <?= (int) $c['keyword_total'] ?> salita
          <?php if ($archived && !empty($c['archived_by_name'])): ?>
            · Na-archive ni <?= e($c['archived_by_name']) ?>
          <?php endif; ?>
        </span>
        <?php if ($archived && !empty($c['archive_note'])): ?>
          <span class="row-note"><?= e($c['archive_note']) ?></span>
        <?php endif; ?>

        <?php // Admin and Superadmin may change the colour. A desk officer
              // sees the swatch but cannot change what the whole barangay
              // reads the map by. ?>
        <?php if (in_array(Auth::role(), ['admin', 'superadmin'], true) && !$archived): ?>
          <form method="post" action="<?= url($rp . '/categories/color') ?>" class="cat-color-form">
            <?= csrfField() ?>
            <input type="hidden" name="category_id" value="<?= (int) $c['id'] ?>">
            <label for="color-<?= (int) $c['id'] ?>" class="row-meta"><?= e(t('Map colour')) ?></label>
            <input type="color" id="color-<?= (int) $c['id'] ?>" name="color"
                   value="<?= e($c['color'] ?: '#64748b') ?>" class="cat-color-input">
            <button type="submit" class="btn btn-ghost" style="min-height:32px;font-size:12px">
              <?= e(t('Save')) ?>
            </button>
          </form>
        <?php endif; ?>
      </div>

      <?php if ($canDecide): ?>
        <form method="post" action="<?= url($rp . '/dictionary/category') ?>"
              data-reason-form
              data-reason-what="<?= $archived
                    ? 'Ibabalik ang “' . e($c['name']) . '” sa diksyunaryo at muling tutugma sa mga reklamo.'
                    : 'Hindi na tutugma ang “' . e($c['name']) . '” sa bagong reklamo. Mananatili ang mga kasong nakatala na rito.' ?>">
          <?= csrfField() ?>
          <input type="hidden" name="category_id" value="<?= e($c['id']) ?>">
          <input type="hidden" name="archived" value="<?= $archived ? '0' : '1' ?>">
          <input type="hidden" name="note" value="" data-reason-target>
          <button type="submit" class="btn btn-secondary" style="min-height:38px;font-size:12.5px">
            <?= $archived ? 'Restore' : 'Archive' ?>
          </button>
        </form>
      <?php endif; ?>
    </div>

    <?php $kwTotal = count($c['tiers']['HIGH']) + count($c['tiers']['MEDIUM']) + count($c['tiers']['LOW']); ?>
    <details class="see-more kw-drop">
      <summary><?= e(t('Show keywords')) ?> (<?= (int) $kwTotal ?>)</summary>
    <div class="kw-tiers">
    <?php foreach (['HIGH','MEDIUM','LOW'] as $tier): ?>
      <div class="kw-tier" style="display:flex;flex-direction:column;gap:6px">
        <div class="cluster">
          <span class="tag <?= $tier === 'HIGH' ? 'tag-accent' : 'tag-neutral' ?>"><?= e($tier) ?></span>
          <span class="row-meta"><?= count($c['tiers'][$tier]) ?> salita</span>
        </div>

        <?php if ($c['tiers'][$tier]): ?>
          <div style="display:flex;flex-wrap:wrap;gap:6px">
            <?php foreach ($c['tiers'][$tier] as $k): ?>
              <?php if ($canDecide): ?>
                <!--
                  Just the word and its control. The reason is asked for in a
                  modal once the × is pressed: a textbox beside every keyword
                  made a list of a few hundred words unreadable, and most of
                  those boxes would never be typed in.
                -->
                <form method="post" action="<?= url($rp . '/dictionary/keyword') ?>"
                      data-reason-form
                      data-reason-what="<?= $archived
                            ? 'Ibabalik ang salitang “' . e($k['keyword']) . '” sa diksyunaryo.'
                            : 'Aalisin ang salitang “' . e($k['keyword']) . '” sa diksyunaryo. Hindi na ito tutugma sa bagong reklamo.' ?>"
                      style="display:inline-flex;align-items:center;gap:0;border:1px solid var(--color-divider)">
                  <?= csrfField() ?>
                  <input type="hidden" name="keyword_id" value="<?= e($k['id']) ?>">
                  <input type="hidden" name="archived" value="<?= $archived ? '0' : '1' ?>">
                  <input type="hidden" name="note" value="" data-reason-target>
                  <span style="font-family:ui-monospace,monospace;font-size:11.5px;padding:4px 8px">
                    <?= e($k['keyword']) ?>
                  </span>
                  <button type="submit" title="<?= $archived ? 'Restore' : 'Archive' ?>"
                          aria-label="<?= $archived ? 'Ibalik ang' : 'Alisin ang' ?> <?= e($k['keyword']) ?>"
                          style="border:0;border-left:1px solid var(--color-divider);cursor:pointer;
                                 background:var(--color-bg);font-size:12px;padding:5px 9px;min-height:28px">
                    <?= $archived ? '↺' : '×' ?>
                  </button>
                </form>
              <?php else: ?>
                <span class="tag tag-outline" style="font-family:ui-monospace,monospace;font-size:11.5px">
                  <?= e($k['keyword']) ?>
                </span>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <span class="row-note">
            <?= $tier === 'HIGH' && !$c['allows_high']
                  ? 'Walang HIGH tier ang kategoryang ito.'
                  : ($archived ? 'Walang naka-archive na salita sa antas na ito.'
                               : 'Wala pang salita sa antas na ito.') ?>
          </span>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    </div>
    </details>
  </div>
<?php endforeach; ?>

<?php if (!$dictionary): ?>
  <div class="empty">
    <p class="empty-title">
      <?= $archived ? 'Walang naka-archive na kategorya.' : 'Wala pang kategorya.' ?>
    </p>
    <p class="empty-note">
      <?= $archived
            ? 'Lilitaw dito ang bawat kategoryang inalis sa diksyunaryo.'
            : 'Ang Superadmin ang nagdadagdag ng kategorya.' ?>
    </p>
  </div>
<?php endif; ?>
