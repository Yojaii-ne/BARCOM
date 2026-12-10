<?php
/**
 * One Monitoring Form, in full.
 *
 * Still backed by `iir_records`: the document did not change, only its name.
 * It was called an Investigation & Inquiry Report until the Monitoring phase
 * gave it a clearer one.
 *
 * Shared by staff and residents. $backUrl is where the reader came from, so
 * the same page serves the employee case detail and the resident's own
 * complaint without either needing its own copy.
 *
 * Nothing staff-only appears here: the form records a proceeding both sides
 * attended, and the resident is entitled to read what was set down about it.
 */
$sections = [
  '1 · Type of proceeding' => [
    ['Kaso',            $iir['tracking_no'] . ($iir['category_name'] ? ' — ' . $iir['category_name'] : '')],
    ['Uri',             $iir['proceeding_type']],
    ['Date conducted',  $iir['date_conducted'] ? date('F j, Y', strtotime($iir['date_conducted'])) : '—'],
    ['Place conducted', $iir['place_conducted'] ?: '—'],
  ],
  '2 · Who was present' => [
    ['Complainant side', $iir['complainant_side'] ?: '—'],
    ['Respondent side',  $iir['respondent_side'] ?: '—'],
    ['Witnesses',        $iir['witnesses'] ?: '—'],
  ],
  '3 · Statements and findings' => [
    ['Statements taken', $iir['statements'] ?: '—'],
    ['Findings',         $iir['findings'] ?: '—'],
    ['Recommendation',   $iir['recommendation'] ?: '—'],
  ],
  '4 · Acknowledgement' => [
    ['Prepared by', $iir['prepared_by'] ?: '—'],
    ['Attested by', $iir['attested_by'] ?: '—'],
  ],
];
?>
<main class="page" style="max-width:820px;gap:18px">

  <a class="btn btn-ghost" style="align-self:flex-start;min-height:44px" href="<?= e($backUrl) ?>">← Bumalik sa kaso</a>

  <div>
    <span style="font-family:ui-monospace,monospace;font-size:12.5px;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
      <?= e($iir['tracking_no']) ?>
    </span>
    <h2 style="margin:6px 0 8px;font-size:clamp(24px,5vw,32px);letter-spacing:-0.02em">
      Monitoring Form
    </h2>
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
      <span class="tag tag-accent" style="font-size:12px;padding:5px 12px"><?= e($iir['proceeding_type']) ?></span>
      <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
        Naitala <?= e(date('M j, Y · g:i A', strtotime($iir['created_at']))) ?>
      </span>
    </div>
  </div>

  <?php foreach ($sections as $heading => $rows): ?>
    <div class="box">
      <h6 style="margin:0"><?= e($heading) ?></h6>
      <div style="display:flex;flex-direction:column;gap:14px">
        <?php foreach ($rows as [$label, $value]): ?>
          <div style="display:flex;flex-direction:column;gap:3px">
            <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
              <?= e($label) ?>
            </span>
            <span style="font-size:14.5px;line-height:1.5;white-space:pre-wrap;text-wrap:pretty"><?= e($value) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endforeach; ?>

</main>
