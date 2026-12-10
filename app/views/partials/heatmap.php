<?php
/**
 * The heatmap — how many cases, by category and by period.
 *
 * Counts only: no name, no address, no case reaches this grid. Shared by the
 * resident's bulletin and the analytics board so the two cannot drift.
 *
 * Expects $heat from Heatmap::build(). The period and the scope label are
 * taken from whichever the including page already has — the bulletin keeps
 * them in $filters, the analytics board in $period and $scopeId.
 */
$heatPeriod = $heatPeriod ?? $filters['period'] ?? $period ?? 'Monthly';
$heatScope  = $heatScope  ?? $scopeLabel ?? 'Buong lungsod';
?>
<!-- Complaints by category. Real counts, shaded against the busiest cell. -->
  <div style="border:2px solid var(--color-divider);padding:16px;display:flex;flex-direction:column;gap:12px">
    <div style="display:flex;flex-direction:column;gap:3px">
      <h6 style="margin:0">Complaints by Category — <?= e($heatPeriod) ?></h6>
      <span style="font-size:12px;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
        <?= e($heatScope) ?> ·
        <?= $heat['total'] ? e($heat['total']) . ' na naitalang kaso' : 'walang naitalang kaso sa panahong ito' ?>
      </span>
    </div>

    <div style="display:flex;flex-direction:column;gap:2px">
      <?php foreach ($heat['rows'] as $r): ?>
        <div style="display:grid;grid-template-columns:92px 1fr;gap:8px;align-items:center">
          <span style="font-size:10.5px;text-transform:uppercase;letter-spacing:0.04em;color:color-mix(in srgb,var(--color-text) 60%,transparent);overflow:hidden;text-overflow:ellipsis;white-space:nowrap"
                title="<?= e($r['name']) ?>"><?= e($r['short']) ?></span>
          <div style="display:grid;grid-template-columns:repeat(7,1fr);gap:2px">
            <?php foreach ($r['cells'] as $c): ?>
              <div title="<?= e($c['title']) ?>" style="height:24px;background:<?= $c['bg'] ?>"></div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>

      <div style="display:grid;grid-template-columns:92px 1fr;gap:8px;margin-top:4px">
        <span></span>
        <div style="display:grid;grid-template-columns:repeat(7,1fr);gap:2px">
          <?php foreach ($heat['cols'] as $h): ?>
            <span style="font-size:10px;text-align:center;color:color-mix(in srgb,var(--color-text) 50%,transparent)"><?= e($h) ?></span>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
