<?php
/**
 * One category, with every word that routes to it, grouped by severity.
 *
 * Read-only: the dictionary is changed through a suggestion the Superadmin
 * approves, never from here.
 */
$rp = $routePrefix;
$tierNote = [
  'HIGH'   => 'Isang tugma rito ay agad na nagtataas ng severity.',
  'MEDIUM' => 'Karaniwang bigat — ito ang pinakamadalas na tumugma.',
  'LOW'    => 'Mahina ang bigat; kailangan ng iba pang tugma bago mapili ang kategorya.',
];
?>
<main class="page" style="max-width:900px;gap:18px">

  <a class="btn btn-ghost" style="align-self:flex-start;min-height:44px"
     href="<?= url($rp . '/categories') ?>">← Categories</a>

  <div>
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
      <h2 style="margin:0;font-size:clamp(24px,5vw,32px);letter-spacing:-0.02em"><?= e($category['name']) ?></h2>
      <?php if ($category['is_confidential']): ?><span class="badge-confidential">Confidential</span><?php endif; ?>
      <?php if ($category['always_high']): ?><span class="tag tag-accent">Always HIGH</span><?php endif; ?>
      <?php if ($category['auto_low']): ?><span class="tag tag-neutral">Auto LOW</span><?php endif; ?>
      <?php if (!$category['allows_high']): ?><span class="tag tag-neutral">No HIGH tier</span><?php endif; ?>
    </div>
    <p style="margin:8px 0 0;font-size:14px;color:color-mix(in srgb,var(--color-text) 72%,transparent);text-wrap:pretty">
      <?= e($category['description']) ?>
    </p>
    <span style="display:block;margin-top:6px;font-size:12.5px;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
      <?= e($category['department']) ?> · <?= (int) $total ?> salita sa kabuuan
    </span>
  </div>

  <details class="box see-more kw-drop">
    <summary><?= e(t('Show keywords')) ?> (<?= (int) $total ?>)</summary>
  <div class="kw-tiers">
  <?php foreach (['HIGH','MEDIUM','LOW'] as $tier): ?>
    <div class="box kw-tier">
      <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:baseline;justify-content:space-between">
        <div style="display:flex;flex-direction:column;gap:3px">
          <div class="cluster">
            <span class="tag <?= $tier === 'HIGH' ? 'tag-accent' : 'tag-neutral' ?>"><?= e($tier) ?></span>
            <span class="row-meta"><?= count($keywords[$tier]) ?> salita</span>
          </div>
          <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
            <?= e($tierNote[$tier]) ?>
          </span>
        </div>
      </div>

      <?php if ($keywords[$tier]): ?>
        <div style="display:flex;flex-wrap:wrap;gap:6px">
          <?php foreach ($keywords[$tier] as $k): ?>
            <span class="tag tag-outline"
                  style="font-family:ui-monospace,monospace;font-size:11.5px"
                  title="<?= e(strtoupper($k['language'])) ?>"><?= e($k['keyword']) ?></span>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <p class="row-note" style="margin:0">
          <?= $tier === 'HIGH' && !$category['allows_high']
                ? 'Walang HIGH tier ang kategoryang ito ayon sa itinakda nito.'
                : 'Wala pang salita sa antas na ito.' ?>
        </p>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  </div>
  </details>

</main>
