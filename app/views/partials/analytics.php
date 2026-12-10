<?php
/**
 * Analytics — exploration, not documentation.
 *
 * Reports is the document you file; this is the screen you poke at. Both read
 * the same model, so a figure here and a figure there can never disagree.
 *
 * Nothing on this page names a person. It is counts, percentages, barangay
 * names and a date range, and the queries behind it cannot return anything
 * else. Counts small enough to identify somebody are shown as "<5".
 *
 * $tier is 'client', 'employee', 'admin' or 'superadmin'.
 */
$rp      = $rp ?? $routePrefix;
$isStaff = ($tier ?? 'client') !== 'client';
$a       = $analytics;
$rng     = $a['range'];
$prev    = $a['previous'];

/** Movement, as a short readable phrase. */
$delta = static function (?array $c): string {
    if ($c === null) return '';
    $arrow = $c['dir'] === 'up' ? '▲' : ($c['dir'] === 'down' ? '▼' : '—');
    return $arrow . ' ' . number_format(abs($c['pct']), 1) . '%';
};
$deltaTone = static fn (?array $c): string =>
    $c === null ? 'flat' : $c['dir'];

$route = $rp === 'client' && !Auth::check() ? 'analytics' : $rp . '/analytics';
?>
<main class="page page-wide">

  <!-- ── Heading ────────────────────────────────────────────────────────── -->
  <div class="barcom-noprint section-head">
    <div>
      <span class="page-kicker">Analytics</span>
      <h2 class="page-title" style="margin:4px 0">Ang lungsod sa bilang.</h2>
      <p class="page-sub" style="text-wrap:pretty">
        <?= $isStaff
              ? 'Mga kaso sa napiling panahon. Bilang at porsyento lamang — walang pangalan o tirahan.'
              : 'Buod ng mga napatunayang kaso sa buong Dasmariñas. Walang pangalan, tirahan o anumang makakakilala sa sinuman.' ?>
      </p>
    </div>
    <?php // Printing is a staff tool; residents and the public only look. ?>
    <?php if ($isStaff): ?>
    <button type="button" class="btn btn-secondary" style="min-height:46px" data-print>
      Print / Save as PDF
    </button>
    <?php endif; ?>
  </div>

  <!-- ── Filters ────────────────────────────────────────────────────────── -->
  <form method="get" action="<?= formAction($route) ?>" class="barcom-noprint box"
        style="display:flex;flex-direction:column;gap:12px">
    <?= routeField($route) ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(165px,1fr));gap:12px">

      <div class="field">
        <label for="an-period">Panahon</label>
        <select class="input" style="min-height:46px" id="an-period" name="period" data-autosubmit>
          <?php foreach (Analytics::PERIODS as $p): ?>
            <option value="<?= e($p) ?>" <?= $period === $p ? 'selected' : '' ?>><?= e($p) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field">
        <label for="an-start">Mula</label>
        <input class="input" style="min-height:46px" type="date" id="an-start" name="start"
               value="<?= e($opts['start'] ?? '') ?>">
      </div>
      <div class="field">
        <label for="an-end">Hanggang</label>
        <input class="input" style="min-height:46px" type="date" id="an-end" name="end"
               value="<?= e($opts['end'] ?? '') ?>">
      </div>

      <div class="field">
        <label for="an-type">Uri</label>
        <select class="input" style="min-height:46px" id="an-type" name="record_type" data-autosubmit>
          <?php foreach (['both'=>'Lahat','complaint'=>'Mga reklamo','incident'=>'Mga insidente'] as $k => $l): ?>
            <option value="<?= e($k) ?>" <?= ($opts['record_type'] ?? 'both') === $k ? 'selected' : '' ?>>
              <?= e($l) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <?php // The Admin's page is their own barangay and the control would
            // have one option, so it is shown only where it can change
            // something. ?>
      <?php if (!empty($barangays) && in_array($tier, ['client','superadmin'], true)): ?>
        <div class="field">
          <label for="an-brgy">Barangay</label>
          <select class="input" style="min-height:46px" id="an-brgy" name="barangay" data-autosubmit>
            <option value="">Lahat ng barangay</option>
            <?php foreach ($barangays as $bg): ?>
              <option value="<?= e($bg['id']) ?>" <?= (int) ($scopeId ?? 0) === (int) $bg['id'] ? 'selected' : '' ?>>
                <?= e($bg['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <?php if (!empty($categories)): ?>
        <div class="field">
          <label for="an-cat">Kategorya</label>
          <select class="input" style="min-height:46px" id="an-cat" name="category" data-autosubmit>
            <option value="">Lahat</option>
            <?php foreach ($categories as $cat): ?>
              <option value="<?= e($cat['id']) ?>"
                <?= (string) ($opts['category'] ?? '') === (string) $cat['id'] ? 'selected' : '' ?>>
                <?= e($cat['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
    </div>

    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
      <button type="submit" class="btn btn-secondary" style="min-height:46px">Ipakita</button>
      <span class="row-meta">
        <?= e($rng['label']) ?> · kumpara sa <?= e($prev['label']) ?>
      </span>
    </div>
  </form>

  <?php // Citizens (residents and the public) see three things only: the
        // filters above, the geo heat map, and the categories. Everything
        // else on this page is for staff. ?>
  <?php if ($isStaff): ?>
  <!-- ── KPIs ───────────────────────────────────────────────────────────── -->
  <section class="an-kpis">
    <?php foreach ($a['kpis']['cards'] as $c): ?>
      <div class="an-kpi">
        <span class="an-kpi-l"><?= e($c['label']) ?></span>
        <span class="an-kpi-n"><?= number_format($c['now']) ?></span>
        <?php if ($c['change'] !== null): ?>
          <span class="an-kpi-d tone-<?= e($deltaTone($c['change'])) ?>">
            <?= e($delta($c['change'])) ?>
            <span class="an-kpi-prev">vs <?= number_format($c['change']['was']) ?></span>
          </span>
        <?php else: ?>
          <?php // No comparison rather than a made-up one. "Up 100%" from
                // zero reads as a surge when it means one case followed none. ?>
          <span class="an-kpi-d tone-flat">walang maihahambing</span>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </section>

  <section class="an-rates">
    <?php foreach ([
      'Validation rate' => $a['kpis']['rates']['validation'],
      'Resolution rate' => $a['kpis']['rates']['resolution'],
      'Referral rate'   => $a['kpis']['rates']['referral'],
      'Multi-category'  => $a['kpis']['rates']['multi'],
      'AI accepted'     => $a['kpis']['rates']['ai'],
    ] as $label => $pct): ?>
      <div class="an-rate">
        <div class="an-rate-head">
          <span><?= e($label) ?></span><span class="an-rate-n"><?= $pct ?>%</span>
        </div>
        <div class="an-bar"><span style="width:<?= max(0, min(100, $pct)) ?>%"></span></div>
      </div>
    <?php endforeach; ?>
  </section>

  <!-- ── Lifecycle ──────────────────────────────────────────────────────── -->
  <?php if ($a['phases']['flow']): ?>
    <section class="box">
      <div class="section-head">
        <h6 style="margin:0">Daloy ng mga kaso</h6>
        <span class="row-meta">Saan naiipon ang trabaho</span>
      </div>
      <div class="an-flow">
        <?php foreach ($a['phases']['flow'] as $f): ?>
          <div class="an-stage">
            <span class="an-stage-name"><?= e($f['stage']) ?></span>
            <span class="an-stage-n"><?= number_format($f['remaining']) ?></span>
            <span class="an-stage-sub">
              pumasok <?= number_format($f['entered']) ?> · natapos <?= number_format($f['processed']) ?>
            </span>
            <span class="an-stage-sub"><?= $f['avg_days'] ?> araw sa yugtong ito</span>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if ($a['phases']['returned'] > 0): ?>
        <p class="row-note" style="margin:0">
          <?= number_format($a['phases']['returned']) ?> kasong naibalik sa staff matapos suriin.
        </p>
      <?php endif; ?>
    </section>
  <?php endif; ?>
  <?php endif; /* staff: KPIs, rates, flow */ ?>

  <!-- ── Categories ─────────────────────────────────────────────────────── -->
  <?php if ($a['categories']['rows']): ?>
    <section class="box">
      <div class="section-head">
        <h6 style="margin:0">Mga kategorya</h6>
        <span class="row-meta">
          <?= number_format($a['categories']['occurrences']) ?> tala sa
          <?= number_format($a['categories']['cases']) ?> kaso
        </span>
      </div>

      <?php // Said before the chart, not after it. A bar chart summing to
            // more than the case count is read as more cases unless the
            // reader is told otherwise first. ?>
      <p class="row-note" style="margin:0">
        Maaaring higit sa isa ang kategorya ng isang kaso, kaya ang kabuuan ng
        mga kategorya ay maaaring lumagpas sa bilang ng mga kaso.
      </p>

      <?php
        // Each bar in its category's own colour, the same one the map uses.
        // A reader who has learned that Peace & Order is red on the map
        // should not have to learn a second palette to read the chart.
        $catColors = array_column(Analytics::categoryColors(), 'color', 'name');
      ?>
      <div class="an-bars">
        <?php $top = max(array_column($a['categories']['rows'], 'occurrences') ?: [1]); ?>
        <?php foreach ($a['categories']['rows'] as $c): ?>
          <?php $colour = $catColors[$c['category']] ?? null; ?>
          <div class="an-barrow">
            <span class="an-barrow-l">
              <?php if ($colour): ?>
                <span class="cat-swatch" style="background:<?= e($colour) ?>"></span>
              <?php endif; ?>
              <?= e($c['category']) ?>
            </span>
            <span class="an-barrow-bar">
              <span style="width:<?= max(2, round($c['occurrences'] / $top * 100)) ?>%<?=
                    $colour ? ';background:' . e($colour) : '' ?>"></span>
            </span>
            <span class="an-barrow-n"><?= Analytics::safe($c['occurrences']) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <?php if ($isStaff && !empty($a['case_types'])): ?>
  <!-- ── Case types per category ────────────────────────────────────────── -->
    <section class="box" id="case-types">
      <div class="section-head">
        <h6 style="margin:0"><?= e(t('Case types per category')) ?></h6>
        <span class="row-meta"><?= e($rng['label']) ?></span>
      </div>
      <p class="row-note" style="margin:0">
        <?= e(t('Each case is counted once, under its own category. Use the period filter above (Monthly, Quarterly…) to change the months counted.')) ?>
      </p>
      <?php $catColors = $catColors ?? array_column(Analytics::categoryColors(), 'color', 'name'); ?>
      <div class="ct-grid">
        <?php foreach ($a['case_types'] as $ct): ?>
          <?php $colour = $catColors[$ct['category']] ?? null;
                $top    = max(array_merge([1], array_column($ct['types'], 'n'), [$ct['unset']])); ?>
          <div class="ct-card">
            <div class="ct-head">
              <span class="ct-title">
                <?php if ($colour): ?><span class="cat-swatch" style="background:<?= e($colour) ?>"></span><?php endif; ?>
                <?= e($ct['department'] !== '' ? $ct['department'] : $ct['category']) ?>
              </span>
              <span class="ct-total"><?= number_format($ct['total']) ?> <?= e(t($ct['total'] === 1 ? 'case' : 'cases')) ?></span>
            </div>
            <?php if ($ct['department'] !== '' && $ct['department'] !== $ct['category']): ?>
              <span class="row-meta"><?= e($ct['category']) ?></span>
            <?php endif; ?>
            <div class="an-bars">
              <?php foreach ($ct['types'] as $ty): ?>
                <div class="an-barrow<?= $ty['n'] === 0 ? ' is-zero' : '' ?>">
                  <span class="an-barrow-l"><?= e($ty['name']) ?></span>
                  <span class="an-barrow-bar"><span style="width:<?= $ty['n'] ? max(2, round($ty['n'] / $top * 100)) : 0 ?>%<?=
                        $colour ? ';background:' . e($colour) : '' ?>"></span></span>
                  <span class="an-barrow-n"><?= number_format($ty['n']) ?></span>
                </div>
              <?php endforeach; ?>
              <?php if ($ct['unset'] > 0): ?>
                <div class="an-barrow ct-unset">
                  <span class="an-barrow-l"><?= e(t('Not set yet')) ?></span>
                  <span class="an-barrow-bar"><span style="width:<?= max(2, round($ct['unset'] / $top * 100)) ?>%"></span></span>
                  <span class="an-barrow-n"><?= number_format($ct['unset']) ?></span>
                </div>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <?php if ($isStaff): ?>
  <!-- ── Multi-category ─────────────────────────────────────────────────── -->
  <?php $m = $a['multi']; ?>
  <?php if ($m['cases'] > 0): ?>
    <section class="box">
      <div class="section-head"><h6 style="margin:0">Mga kasong maraming kategorya</h6></div>
      <div class="an-kpis">
        <?php foreach ([
          'Isang kategorya'   => $m['single'],
          'Higit sa isa'      => $m['multi'],
          'Kabuuang tala'     => $m['associations'],
        ] as $l => $n): ?>
          <div class="an-kpi">
            <span class="an-kpi-l"><?= e($l) ?></span>
            <span class="an-kpi-n"><?= number_format($n) ?></span>
          </div>
        <?php endforeach; ?>
        <div class="an-kpi">
          <span class="an-kpi-l">Bahagdan</span>
          <span class="an-kpi-n"><?= $m['rate'] ?>%</span>
        </div>
        <div class="an-kpi">
          <span class="an-kpi-l">Kategorya kada kaso</span>
          <span class="an-kpi-n"><?= $m['avg'] ?></span>
        </div>
      </div>

      <?php if ($m['pairs']): ?>
        <span class="page-kicker">Madalas na magkasama</span>
        <table class="report-table">
          <thead><tr><th>Magkasamang kategorya</th><th class="num">Kaso</th></tr></thead>
          <tbody>
            <?php foreach ($m['pairs'] as $pair): ?>
              <tr>
                <td><?= e($pair['a']) ?> <span class="row-meta">+</span> <?= e($pair['b']) ?></td>
                <td class="num"><?= Analytics::safe($pair['cases_']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <!-- ── Trend ──────────────────────────────────────────────────────────── -->
  <?php if (count($a['trend']['points']) > 1): ?>
    <section class="box">
      <div class="section-head">
        <h6 style="margin:0">Takbo sa panahon</h6>
        <span class="row-meta">kada <?= e(strtolower($a['trend']['unit'])) ?></span>
      </div>
      <?php $pts = $a['trend']['points'];
            $peak = max(array_column($pts, 'total_') ?: [1]); ?>
      <div class="an-spark">
        <?php foreach ($pts as $pt): ?>
          <span class="an-spark-col" title="<?= e($pt['bucket']) ?>: <?= $pt['total_'] ?>">
            <span class="an-spark-bar" style="height:<?= max(3, round($pt['total_'] / $peak * 100)) ?>%"></span>
            <span class="an-spark-x"><?= e(substr($pt['bucket'], -5)) ?></span>
          </span>
        <?php endforeach; ?>
      </div>
      <div class="row-meta">
        Pinakamataas: <?= number_format($peak) ?> · kabuuan:
        <?= number_format(array_sum(array_column($pts, 'total_'))) ?>
      </div>
    </section>
  <?php endif; ?>

  <!-- ── Geography ──────────────────────────────────────────────────────── -->
  <?php // The same figures as the table below, on a real map. Drawn only
        // when a Superadmin has switched it on and given a key. ?>
  <?php include VIEW_PATH . '/partials/analytics_map.php'; ?>

  <?php if (count($a['geographic']) > 1): ?>
    <section class="box">
      <div class="section-head">
        <h6 style="margin:0">Ayon sa barangay</h6>
        <span class="row-meta">Bilang lamang — hindi sukatan ng peligro</span>
      </div>
      <?php // The wording matters. A barangay with more reports may simply be
            // one where people trust the barangay enough to report. ?>
      <table class="report-table">
        <thead>
          <tr><th>Barangay</th><th class="num">Kaso</th><th class="num">Bahagi</th>
              <th class="num">Napatunayan</th><th>Pinakamadalas</th></tr>
        </thead>
        <tbody>
          <?php foreach ($a['geographic'] as $g): ?>
            <tr>
              <td><?= e($g['barangay']) ?></td>
              <td class="num"><?= Analytics::safe($g['total_']) ?></td>
              <td class="num"><?= $g['share'] ?>%</td>
              <td class="num"><?= Analytics::safe($g['validated']) ?></td>
              <td>
                <?php $bits = [];
                      foreach ($g['top'] as $t) {
                          $bits[] = $t['category'] . ' (' . ($t['n'] === null ? '<5' : $t['n']) . ')';
                      }
                      echo e(implode(', ', $bits)); ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <div class="an-legend">
        <span><span class="an-sw an-sw-1"></span> Mas mababang konsentrasyon</span>
        <span><span class="an-sw an-sw-2"></span> Katamtaman</span>
        <span><span class="an-sw an-sw-3"></span> Mas mataas na konsentrasyon</span>
      </div>
    </section>
  <?php endif; ?>

  <?php // ── Everything below is operational detail: staff only. ──────────── ?>
  <?php if ($isStaff): ?>

    <!-- ── Escalation ───────────────────────────────────────────────────── -->
    <?php $esc = $a['escalation']; ?>
    <?php if ($esc['awaiting'] > 0 || $esc['referred'] > 0): ?>
      <section class="box">
        <div class="section-head"><h6 style="margin:0">Escalation at referral</h6></div>
        <div class="an-kpis">
          <div class="an-kpi">
            <span class="an-kpi-l">Hinihintay pang aprubahan</span>
            <span class="an-kpi-n"><?= number_format($esc['awaiting']) ?></span>
          </div>
          <div class="an-kpi">
            <span class="an-kpi-l">Naipadala na</span>
            <span class="an-kpi-n"><?= number_format($esc['referred']) ?></span>
          </div>
        </div>
        <?php if ($esc['offices']): ?>
          <table class="report-table">
            <thead><tr><th>Tanggapan ng lungsod</th><th class="num">Kaso</th><th class="num">Bahagi</th><th>Karaniwang kategorya</th></tr></thead>
            <tbody>
              <?php foreach ($esc['offices'] as $of): ?>
                <tr>
                  <td><?= e($of['office']) ?></td>
                  <td class="num"><?= Analytics::safe($of['cases']) ?></td>
                  <td class="num"><?= $of['share'] ?>%</td>
                  <td><?= e($of['top']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
        <p class="row-note" style="margin:0">
          Ang <strong>escalated</strong> ay pasya ng barangay; ang <strong>referred</strong>
          ay naipadala na. Hindi nakikita ng sistema ang naging aksyon ng tanggapan ng lungsod.
        </p>
      </section>
    <?php endif; ?>

    <!-- ── Proceedings & monitoring ─────────────────────────────────────── -->
    <?php $pr = $a['proceedings']; ?>
    <?php if ($pr['total'] > 0 || $pr['in_monitoring'] > 0): ?>
      <section class="box">
        <div class="section-head"><h6 style="margin:0">Proceedings at monitoring</h6></div>
        <div class="an-kpis">
          <?php foreach ([
            'Proceedings'        => $pr['total'],
            'Kasong may proceeding' => $pr['cases'],
            'Higit sa isa'       => $pr['multi'],
            'Kada kaso'          => $pr['avg_per_case'],
            'Reschedules'        => $pr['reschedules'],
            'Nasa monitoring'    => $pr['in_monitoring'],
            'Handa nang isara'   => $pr['ready_to_dispose'],
            'Araw sa monitoring' => $pr['avg_monitor_days'],
          ] as $l => $n): ?>
            <div class="an-kpi">
              <span class="an-kpi-l"><?= e($l) ?></span>
              <span class="an-kpi-n"><?= is_float($n) ? $n : number_format((int) $n) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
        <?php if ($pr['by_type']): ?>
          <div class="an-bars">
            <?php $tp = max($pr['by_type'] ?: [1]); ?>
            <?php foreach ($pr['by_type'] as $t => $n): ?>
              <div class="an-barrow">
                <span class="an-barrow-l"><?= e($t) ?></span>
                <span class="an-barrow-bar"><span style="width:<?= max(2, round($n / $tp * 100)) ?>%"></span></span>
                <span class="an-barrow-n"><?= number_format($n) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <!-- ── Withdrawals ──────────────────────────────────────────────────── -->
    <?php $wd = $a['withdrawal']; ?>
    <?php if ($wd['requests'] > 0): ?>
      <section class="box">
        <div class="section-head"><h6 style="margin:0">Mga hiling na iurong</h6></div>
        <div class="an-kpis">
          <?php foreach ([
            'Mga hiling'        => $wd['requests'],
            'Walang tugon pa'   => $wd['awaiting'],
            'Natugunan na'      => $wd['answered'],
            'Natuloy'           => $wd['completed'],
          ] as $l => $n): ?>
            <div class="an-kpi">
              <span class="an-kpi-l"><?= e($l) ?></span>
              <span class="an-kpi-n"><?= number_format($n) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
        <?php if ($wd['by_origin']): ?>
          <span class="page-kicker">Mula saang yugto</span>
          <table class="report-table">
            <tbody>
              <?php foreach ($wd['by_origin'] as $origin => $n): ?>
                <tr><td><?= e($origin) ?></td><td class="num"><?= Analytics::safe($n) ?></td></tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <!-- ── Archive ──────────────────────────────────────────────────────── -->
    <?php if ($a['archive']): ?>
      <section class="box">
        <div class="section-head">
          <h6 style="margin:0">Naka-archive</h6>
          <span class="row-meta">Hiwalay sa mga aktibong yugto</span>
        </div>
        <table class="report-table">
          <tbody>
            <?php foreach ($a['archive'] as $outcome => $n): ?>
              <tr><td><?= e($outcome) ?></td><td class="num"><?= Analytics::safe($n) ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </section>
    <?php endif; ?>

    <!-- ── AI ───────────────────────────────────────────────────────────── -->
    <?php $ai = $a['ai']; ?>
    <?php if ($ai['suggested'] > 0): ?>
      <section class="box">
        <div class="section-head"><h6 style="margin:0">Awtomatikong pag-uuri</h6></div>
        <div class="an-kpis">
          <?php foreach ([
            'May mungkahi'      => $ai['suggested'],
            'Tinanggap'         => $ai['accepted'],
            'Binago ng staff'   => $ai['modified'],
            'Walang kategorya'  => $ai['uncategorized'],
          ] as $l => $n): ?>
            <div class="an-kpi">
              <span class="an-kpi-l"><?= e($l) ?></span>
              <span class="an-kpi-n"><?= number_format((int) $n) ?></span>
            </div>
          <?php endforeach; ?>
          <div class="an-kpi">
            <span class="an-kpi-l">Tinanggap na bahagdan</span>
            <span class="an-kpi-n"><?= $ai['acceptance'] ?>%</span>
          </div>
        </div>
      </section>
    <?php endif; ?>

    <!-- ── Insights ─────────────────────────────────────────────────────── -->
    <?php if ($a['insights']): ?>
      <section class="box">
        <div class="section-head"><h6 style="margin:0">Mga natuklasan</h6></div>
        <?php // Descriptive only. Each line restates a table above; none of
              // them tells the barangay what to do. ?>
        <ul style="margin:0;padding-left:20px;display:flex;flex-direction:column;gap:6px">
          <?php foreach ($a['insights'] as $i): ?>
            <li style="text-wrap:pretty"><?= e($i) ?></li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>

    <!-- ── Data quality ─────────────────────────────────────────────────── -->
    <?php $q = $a['quality']; ?>
    <section class="box">
      <div class="section-head">
        <h6 style="margin:0">Kalidad ng datos</h6>
        <span class="row-meta">
          Huling update: <?= e($q['updated'] ? date('M j, Y · g:i A', strtotime($q['updated'])) : '—') ?>
        </span>
      </div>
      <?php // Not a score. Each line counts records that would distort
            // something above, so a reader can judge how much weight the
            // rest deserves. ?>
      <div class="an-kpis">
        <?php foreach ([
          'Hindi pa nasusuri'   => $q['pending'],
          'Walang kategorya'    => $q['uncategorized'],
          'Walang lokasyon'     => $q['no_location'],
          'Binago ang kategorya'=> $q['corrections'],
          'Maaaring doble'      => $q['possible_dupes'],
        ] as $l => $n): ?>
          <div class="an-kpi">
            <span class="an-kpi-l"><?= e($l) ?></span>
            <span class="an-kpi-n"><?= number_format((int) $n) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

  <?php endif; ?>

  <?php endif; /* staff: everything below the categories */ ?>

  <?php // Citizens: the geo heat map comes last, after the categories. ?>
  <?php if (!$isStaff): ?>
    <?php include VIEW_PATH . '/partials/analytics_map.php'; ?>
  <?php endif; ?>

  <p class="row-note" style="margin:0">
    Saklaw: <?= e($a['scope']['barangay']) ?> · <?= e($a['scope']['record_type']) ?> ·
    <?= e($rng['label']) ?>. Ang bilang na wala pang lima ay ipinapakita bilang &lt;5.
  </p>

</main>
