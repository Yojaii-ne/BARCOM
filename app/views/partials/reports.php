<?php
/**
 * Reports — one document, in sections.
 *
 * Not four reports behind a dropdown. An administrator asking "how did last
 * month go" wants the volume, the staff actions, the proceedings, the
 * referrals and the findings in one sheet they can print; four separate
 * reports made them generate, read and staple four times, and nothing showed
 * how the parts related.
 *
 * Controls carry .barcom-noprint, so a printed sheet is the report alone.
 */
$rp   = $routePrefix;
$r    = $report;
$rng  = $r['range'];
$sc   = $r['scope'];
$hist = $history ?? [];

$qs = fn (array $extra = []) => http_build_query(array_filter(array_merge([
        'period'      => $period,
        'start'       => $opts['start'] ?? '',
        'end'         => $opts['end'] ?? '',
        'agency'      => $opts['agency'] ?? '',
        'category'    => $opts['category'] ?? '',
        'record_type' => ($opts['record_type'] ?? 'both') !== 'both' ? $opts['record_type'] : '',
        'barangay'    => $scopeId ?: '',
      ], $extra), fn ($v) => $v !== '' && $v !== null));

/** Counts small enough to identify somebody are shown as "<5". */
$safe = fn (?int $n) => $n === null ? '<5' : number_format($n);
?>
<main class="page page-wide">

  <!-- ── Controls ───────────────────────────────────────────────────────── -->
  <div class="barcom-noprint section-head">
    <div>
      <span class="page-kicker">Reports</span>
      <h2 class="page-title" style="margin:4px 0">Barangay Case Report</h2>
      <p class="page-sub">Isang buong ulat. Maaaring i-print o i-save bilang PDF.</p>
    </div>
    <button type="button" class="btn btn-primary" style="min-height:46px" data-print>
      Print / Save as PDF
    </button>
  </div>

  <form method="get" action="<?= formAction($rp . '/reports') ?>"
        class="barcom-noprint box" style="display:flex;flex-direction:column;gap:12px">
    <?= routeField($rp . '/reports') ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px">

      <div class="field">
        <label for="period">Period</label>
        <select class="input" style="min-height:46px" id="period" name="period" data-autosubmit>
          <?php foreach ($periods as $p): ?>
            <option value="<?= e($p) ?>" <?= $period === $p ? 'selected' : '' ?>><?= e($p) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <?php // Shown always, not only for Custom: an administrator narrowing a
            // monthly report to a fortnight should not have to discover a
            // hidden control first. ?>
      <div class="field">
        <label for="start">From</label>
        <input class="input" style="min-height:46px" type="date" id="start" name="start"
               value="<?= e($opts['start'] ?? '') ?>">
      </div>
      <div class="field">
        <label for="end">To</label>
        <input class="input" style="min-height:46px" type="date" id="end" name="end"
               value="<?= e($opts['end'] ?? '') ?>">
      </div>

      <div class="field">
        <label for="record_type">Records</label>
        <select class="input" style="min-height:46px" id="record_type" name="record_type" data-autosubmit>
          <?php foreach (['both'=>'Complaints and incidents','complaint'=>'Complaints only',
                          'incident'=>'Incidents only'] as $k => $lbl): ?>
            <option value="<?= e($k) ?>" <?= ($opts['record_type'] ?? 'both') === $k ? 'selected' : '' ?>>
              <?= e($lbl) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field">
        <label for="category">Category</label>
        <select class="input" style="min-height:46px" id="category" name="category" data-autosubmit>
          <option value="">All categories</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= e($cat['id']) ?>"
              <?= (string) ($opts['category'] ?? '') === (string) $cat['id'] ? 'selected' : '' ?>>
              <?= e($cat['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <?php if ($agencies): ?>
        <div class="field">
          <label for="agency">City office</label>
          <select class="input" style="min-height:46px" id="agency" name="agency" data-autosubmit>
            <option value="">All offices</option>
            <?php foreach ($agencies as $a): ?>
              <option value="<?= e($a) ?>" <?= ($opts['agency'] ?? '') === $a ? 'selected' : '' ?>>
                <?= e($a) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
    </div>
    <div><button type="submit" class="btn btn-secondary" style="min-height:46px">Generate</button></div>
  </form>

  <!-- ── 1 · Cover ──────────────────────────────────────────────────────── -->
  <section class="box report-cover">
    <span class="page-kicker">Barangay Complaint Management System</span>
    <h3 style="margin:6px 0 2px;font-family:var(--font-heading)">Case Report</h3>
    <div class="kv-list" style="margin-top:10px">
      <div class="kv"><span class="kv-k">Period</span><span class="kv-v"><?= e($rng['label']) ?></span></div>
      <div class="kv"><span class="kv-k">Scope</span><span class="kv-v"><?= e($sc['barangay']) ?></span></div>
      <div class="kv"><span class="kv-k">Records</span><span class="kv-v"><?= e($sc['record_type']) ?></span></div>
      <div class="kv"><span class="kv-k">Category</span><span class="kv-v"><?= e($sc['category']) ?></span></div>
      <div class="kv"><span class="kv-k">Generated</span><span class="kv-v"><?= e($sc['generated_at']) ?> by <?= e($sc['generated_by']) ?></span></div>
    </div>
  </section>

  <!-- ── 2 · Executive summary ──────────────────────────────────────────── -->
  <section class="box report-section">
    <h6 class="report-h">1 · Executive summary</h6>
    <p style="margin:0;text-wrap:pretty"><?= e($r['summary']['observation']) ?></p>
    <div class="report-figures">
      <?php foreach ([
        'Total cases' => $r['summary']['total'],
        'Complaints'  => $r['summary']['complaints'],
        'Incidents'   => $r['summary']['incidents'],
        'Validated'   => $r['summary']['validated'],
        'Ongoing'     => $r['summary']['ongoing'],
        'Resolved'    => $r['summary']['resolved'],
        'Referred'    => $r['summary']['referred'],
        'Archived'    => $r['summary']['archived'],
      ] as $label => $n): ?>
        <div class="report-figure">
          <span class="report-figure-n"><?= number_format((int) $n) ?></span>
          <span class="report-figure-l"><?= e($label) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- ── 3 · Case summary ───────────────────────────────────────────────── -->
  <section class="box report-section">
    <h6 class="report-h">2 · Case summary</h6>
    <?php if (!$r['cases']['active'] && !$r['cases']['ended']): ?>
      <p class="row-note" style="margin:0">Walang kasong naitala sa panahong ito.</p>
    <?php else: ?>
      <?php // Being worked on and finished are kept apart deliberately: a case
            // in Monitoring and one archived as Invalid are not the same kind
            // of number, and adding them gives a total nobody can use. ?>
      <div class="report-cols">
        <div>
          <span class="page-kicker">Still being worked on</span>
          <table class="report-table">
            <?php foreach ($r['cases']['active'] as $stage => $n): ?>
              <tr><td><?= e($stage) ?></td><td class="num"><?= number_format($n) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$r['cases']['active']): ?><tr><td colspan="2">—</td></tr><?php endif; ?>
          </table>
        </div>
        <div>
          <span class="page-kicker">Concluded</span>
          <table class="report-table">
            <?php foreach ($r['cases']['ended'] as $key => $n): ?>
              <tr><td><?= e($key) ?></td><td class="num"><?= number_format($n) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$r['cases']['ended']): ?><tr><td colspan="2">—</td></tr><?php endif; ?>
          </table>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <!-- ── 4 · Action-phase performance ───────────────────────────────────── -->
  <?php if ($r['phases']['flow']): ?>
    <section class="box report-section">
      <h6 class="report-h">3 · Action-phase performance</h6>
      <table class="report-table">
        <thead><tr><th>Stage</th><th class="num">Entered</th><th class="num">Processed</th>
                   <th class="num">Remaining</th><th class="num">Avg days in stage</th></tr></thead>
        <tbody>
          <?php foreach ($r['phases']['flow'] as $f): ?>
            <tr>
              <td><?= e($f['stage']) ?></td>
              <td class="num"><?= number_format($f['entered']) ?></td>
              <td class="num"><?= number_format($f['processed']) ?></td>
              <td class="num"><?= number_format($f['remaining']) ?></td>
              <td class="num"><?= $f['avg_days'] ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php if ($r['phases']['returned'] > 0): ?>
        <p class="row-note" style="margin:0">
          <?= (int) $r['phases']['returned'] ?> case<?= $r['phases']['returned'] === 1 ? '' : 's' ?>
          returned to staff after review.
        </p>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <!-- ── 5 · Staff action performance ───────────────────────────────────── -->
  <?php if ($r['staff']): ?>
    <section class="box report-section">
      <h6 class="report-h">4 · Staff action performance</h6>
      <?php // Actions first, outcomes apart, and no ranking. Counting
            // resolutions rewards picking easy cases; a boundary dispute
            // needing three hearings may still end up referred. ?>
      <p class="row-note" style="margin:0">
        Bilang ng aksyon sa buong proseso, hindi bilang ng naresolba. Walang ranggo.
      </p>
      <div style="overflow-x:auto">
        <table class="report-table">
          <thead>
            <tr>
              <th>Staff</th><th class="num">Validated</th><th class="num">Raised</th>
              <th class="num">Recat.</th><th class="num">Proceedings</th><th class="num">Monitoring</th>
              <th class="num">Completed</th><th class="num">Approved</th>
              <th class="num">Assigned</th><th class="num">Cases</th><th class="num">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($r['staff'] as $s): ?>
              <tr>
                <td><?= e($s['staff']) ?></td>
                <td class="num"><?= $s['validated'] ?></td>
                <td class="num"><?= $s['raised'] ?></td>
                <td class="num"><?= $s['recategorized'] ?></td>
                <td class="num"><?= $s['proceedings'] ?></td>
                <td class="num"><?= $s['monitoring'] ?></td>
                <td class="num"><?= $s['disposed'] ?></td>
                <td class="num"><?= $s['approved'] ?></td>
                <td class="num"><?= $s['assigned'] ?></td>
                <td class="num"><?= $s['cases_touched'] ?></td>
                <td class="num"><?= $s['actions'] ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>

  <!-- ── 6 · Proceedings & monitoring ───────────────────────────────────── -->
  <?php $pr = $r['proceedings']; ?>
  <?php if ($pr['total'] > 0 || $pr['in_monitoring'] > 0): ?>
    <section class="box report-section">
      <h6 class="report-h">5 · Proceedings and monitoring</h6>
      <div class="report-figures">
        <?php foreach ([
          'Proceedings held'   => $pr['total'],
          'Cases involved'     => $pr['cases'],
          'More than one'      => $pr['multi'],
          'Avg per case'       => $pr['avg_per_case'],
          'Reschedules'        => $pr['reschedules'],
          'Monitoring records' => $pr['monitoring_acts'],
          'In monitoring'      => $pr['in_monitoring'],
          'Awaiting approval'  => $pr['ready_to_dispose'],
        ] as $label => $n): ?>
          <div class="report-figure">
            <span class="report-figure-n"><?= is_float($n) ? $n : number_format((int) $n) ?></span>
            <span class="report-figure-l"><?= e($label) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if ($pr['by_type']): ?>
        <table class="report-table">
          <thead><tr><th>Proceeding type</th><th class="num">Held</th></tr></thead>
          <tbody>
            <?php foreach ($pr['by_type'] as $t => $n): ?>
              <tr><td><?= e($t) ?></td><td class="num"><?= number_format($n) ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <!-- ── 7 · Completion & resolution ───────────────────────────────────── -->
  <?php $d = $r['disposition']; ?>
  <section class="box report-section">
    <h6 class="report-h">6 · Completion and resolution</h6>
    <div class="report-figures">
      <div class="report-figure">
        <span class="report-figure-n"><?= number_format($d['resolved']) ?></span>
        <span class="report-figure-l">Resolved</span>
      </div>
      <div class="report-figure">
        <span class="report-figure-n"><?= $d['rate'] ?>%</span>
        <span class="report-figure-l">Resolution rate</span>
      </div>
      <div class="report-figure">
        <span class="report-figure-n"><?= $d['avg_days'] ?></span>
        <span class="report-figure-l">Avg days to resolve</span>
      </div>
    </div>
    <?php if ($d['by_category']): ?>
      <table class="report-table">
        <thead><tr><th>Category</th><th class="num">Cases</th><th class="num">Resolved</th><th class="num">Rate</th></tr></thead>
        <tbody>
          <?php foreach ($d['by_category'] as $c): ?>
            <tr>
              <td><?= e($c['category']) ?></td>
              <td class="num"><?= number_format($c['total_']) ?></td>
              <td class="num"><?= number_format($c['resolved']) ?></td>
              <td class="num"><?= $c['rate'] ?>%</td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>

  <!-- ── 8 · Escalation ─────────────────────────────────────────────────── -->
  <?php $e = $r['escalation']; ?>
  <?php if ($e['awaiting'] > 0 || $e['referred'] > 0): ?>
    <section class="box report-section">
      <h6 class="report-h">7 · Escalation and city office referral</h6>
      <?php // Escalated and Referred are not the same thing: one is the
            // barangay deciding, the other is the case actually sent. ?>
      <div class="report-figures">
        <div class="report-figure">
          <span class="report-figure-n"><?= number_format($e['awaiting']) ?></span>
          <span class="report-figure-l">Awaiting confirmation</span>
        </div>
        <div class="report-figure">
          <span class="report-figure-n"><?= number_format($e['referred']) ?></span>
          <span class="report-figure-l">Referred to a city office</span>
        </div>
      </div>
      <?php if ($e['offices']): ?>
        <table class="report-table">
          <thead><tr><th>City office</th><th class="num">Cases</th><th class="num">Share</th><th>Common categories</th></tr></thead>
          <tbody>
            <?php foreach ($e['offices'] as $o): ?>
              <tr>
                <td><?= e($o['office']) ?></td>
                <td class="num"><?= number_format($o['cases']) ?></td>
                <td class="num"><?= $o['share'] ?>%</td>
                <td><?= e($o['top']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <p class="row-note" style="margin:0">
          Ang naitala lamang ay kung saan ipinasa ang kaso. Hindi nakikita ng sistema
          ang naging aksyon ng tanggapan ng lungsod.
        </p>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <!-- ── 9 · Geographic ─────────────────────────────────────────────────── -->
  <?php if (count($r['geographic']) > 1): ?>
    <section class="box report-section">
      <h6 class="report-h">8 · Geographic summary</h6>
      <table class="report-table">
        <thead><tr><th>Barangay</th><th class="num">Cases</th><th class="num">Share</th><th class="num">Validated</th><th>Most common</th></tr></thead>
        <tbody>
          <?php foreach ($r['geographic'] as $g): ?>
            <tr>
              <td><?= e($g['barangay']) ?></td>
              <td class="num"><?= number_format($g['total_']) ?></td>
              <td class="num"><?= $g['share'] ?>%</td>
              <td class="num"><?= number_format($g['validated']) ?></td>
              <td>
                <?php $bits = [];
                      foreach ($g['top'] as $t) $bits[] = $t['category'] . ' (' . $safe($t['n']) . ')';
                      echo e(implode(', ', $bits)); ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <p class="row-note" style="margin:0">
        Antas-barangay lamang. Walang address o koordinado sa ulat na ito.
      </p>
    </section>
  <?php endif; ?>

  <!-- ── 10 · AI categorisation ─────────────────────────────────────────── -->
  <?php $ai = $r['ai']; ?>
  <?php if ($ai['suggested'] > 0): ?>
    <section class="box report-section">
      <h6 class="report-h">9 · Automatic categorisation</h6>
      <div class="report-figures">
        <?php foreach ([
          'Suggested'          => $ai['suggested'],
          'Accepted unchanged' => $ai['accepted'],
          'Changed by staff'   => $ai['modified'],
          'Uncategorized'      => $ai['uncategorized'],
        ] as $label => $n): ?>
          <div class="report-figure">
            <span class="report-figure-n"><?= number_format((int) $n) ?></span>
            <span class="report-figure-l"><?= e($label) ?></span>
          </div>
        <?php endforeach; ?>
        <div class="report-figure">
          <span class="report-figure-n"><?= $ai['acceptance'] ?>%</span>
          <span class="report-figure-l">Acceptance rate</span>
        </div>
      </div>
    </section>
  <?php endif; ?>

  <!-- ── 10 · Case types per category ───────────────────────────────────── -->
  <?php if (!empty($r['case_types'])): ?>
    <section class="box report-section">
      <h6 class="report-h">10 · Case types per category</h6>
      <table class="report-table">
        <thead><tr><th>Category / department</th><th>Case type</th><th class="num">Cases</th></tr></thead>
        <tbody>
          <?php foreach ($r['case_types'] as $ct): ?>
            <?php $lines = $ct['types'];
                  if ($ct['unset'] > 0) $lines[] = ['name' => t('Not set yet'), 'n' => $ct['unset'], 'unset' => true];
                  $span = max(1, count($lines)) + 1; ?>
            <tr class="ct-cat">
              <td rowspan="<?= $span ?>">
                <strong><?= e($ct['department'] !== '' ? $ct['department'] : $ct['category']) ?></strong>
                <?php if ($ct['department'] !== '' && $ct['department'] !== $ct['category']): ?>
                  <br><small><?= e($ct['category']) ?></small>
                <?php endif; ?>
              </td>
              <td><strong>Total</strong></td>
              <td class="num"><strong><?= number_format($ct['total']) ?></strong></td>
            </tr>
            <?php foreach ($lines as $ty): ?>
              <tr<?= !empty($ty['unset']) ? ' class="ct-unset"' : '' ?>>
                <td><?= e($ty['name']) ?></td>
                <td class="num"><?= number_format($ty['n']) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
      <p class="row-note" style="margin:0">
        Each case is counted once, under its own category, for <?= e($rng['label']) ?>.
      </p>
    </section>
  <?php endif; ?>

  <!-- ── 11 · Findings ──────────────────────────────────────────────────── -->
  <?php if ($r['findings']): ?>
    <section class="box report-section">
      <h6 class="report-h">11 · Governance findings</h6>
      <?php // Descriptive, never prescriptive: each line restates something a
            // table above already shows. The report is evidence for a
            // decision, not the decision. ?>
      <ul style="margin:0;padding-left:20px;display:flex;flex-direction:column;gap:6px">
        <?php foreach ($r['findings'] as $f): ?>
          <li style="text-wrap:pretty"><?= e($f) ?></li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>

  <!-- ── 12 · Data notes ────────────────────────────────────────────────── -->
  <section class="box report-section">
    <h6 class="report-h">12 · Data notes</h6>
    <ul style="margin:0;padding-left:20px;display:flex;flex-direction:column;gap:6px;font-size:13px">
      <li>Bawat bilang ay galing sa aktuwal na talaan ng sistema para sa <?= e($rng['label']) ?>.</li>
      <li>Walang pangalan, address o contact sa ulat. Ang bilang na wala pang lima ay ipinapakita bilang &lt;5.</li>
      <li>Ang <em>Escalated</em> ay pasya ng barangay; ang <em>Referred</em> ay naipadala na.</li>
      <li>Ang sukatan ng staff ay bilang ng aksyon sa buong proseso, hindi bilang ng naresolba.</li>
      <li>Nilikha ng <?= e($sc['generated_by']) ?> noong <?= e($sc['generated_at']) ?>.</li>
    </ul>
  </section>

  <!-- ── History ────────────────────────────────────────────────────────── -->
  <?php if ($hist): ?>
    <section class="box barcom-noprint">
      <div class="section-head"><h6 style="margin:0">Recently generated</h6></div>
      <table class="report-table">
        <thead><tr><th>Period</th><th>Scope</th><th>Records</th><th>Generated</th><th>By</th></tr></thead>
        <tbody>
          <?php foreach ($hist as $h): ?>
            <tr>
              <td><?= e($h['period_label']) ?></td>
              <td><?= e($h['barangay_name'] ?: 'City-wide') ?></td>
              <td><?= e($h['record_type']) ?></td>
              <td><?= e(date('M j, Y · g:i A', strtotime($h['generated_at']))) ?></td>
              <td><?= e($h['generated_by_name'] ?: '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  <?php endif; ?>

</main>
