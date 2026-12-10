<?php
/**
 * Activity timeline, shared by staff and residents.
 *
 * $iirBase is the route prefix for opening a report; omit it and entries are
 * shown without a link. $showInternal adds the staff-only notes.
 *
 * A case can pass through the same phase more than once — Proceedings and
 * Monitoring alternate by design — so repeats are shown as separate entries
 * rather than collapsed. A same-phase entry reads as one phrase instead of
 * "Monitoring → Monitoring", which is accurate but says nothing.
 *
 * Notes and files added alongside an entry are shown under it. That grouping
 * is the point of storing update_id against them: an internal observation and
 * the photograph it refers to belong together, and a case with a dozen
 * monitoring visits is unreadable if every file lands in one pile at the
 * bottom of the page.
 */
$iirBase      = $iirBase ?? null;
// The resident is expected to attend, so they get this link even where the
// IIR link is withheld from them.
$apptBase     = $apptBase ?? null;
$showInternal = $showInternal ?? false;
$extraNotes   = $extraNotes ?? [];
$entryFiles   = $entryFiles ?? [];
$sheetsByUpdate = $sheetsByUpdate ?? [];

/** What an action reads as, when there is no phase move to describe it. */
$verbs = [
    'filed'             => 'Complaint submitted',
    'iir'               => 'Monitoring Form',
    'idl'               => 'Incident Log Form',
    'schedule'          => 'Proceeding scheduled',
    'reschedule'        => 'Proceeding rescheduled',
    'recategorize'      => 'Re-categorized',
    'monitor'           => 'Monitoring update',
    'dispose'           => 'Completion',
    'validate'          => 'Validated',
    'proceed'           => 'Proceeding arranged',
    'withdraw_request'  => 'Withdrawal requested',
    'withdraw_decision' => 'Withdrawal request',
    'intervene'         => 'Flagged for intervention',
    'reschedule_request'=> 'Reschedule requested',
];
?>
<?php
  // Only the most recent few are shown until asked. History matters, but it
  // should not push the action panel — the reason most people open the page —
  // below a month of entries.
  $collapseAt = $timelineCollapse ?? 0;
  $visible    = $collapseAt > 0 ? array_slice($timeline, 0, $collapseAt) : $timeline;
  $hidden     = $collapseAt > 0 ? array_slice($timeline, $collapseAt)    : [];
?>
<div style="display:flex;flex-direction:column;border-left:2px solid var(--color-divider);padding-left:16px">
  <?php foreach ($visible as $t): ?>
    <?php
      $isRepeat = $t['to_status'] && $t['from_status'] && $t['from_status'] === $t['to_status'];
      $hasIir   = ($t['ref_type'] ?? null) === 'iir' && !empty($t['ref_id']);
      $hasAppt  = ($t['ref_type'] ?? null) === 'appointment' && !empty($t['ref_id']);
      $eid      = (int) $t['id'];
      $notes    = $extraNotes[$eid] ?? [];
      $files    = $entryFiles[$eid] ?? [];
    ?>
    <?php $tItem = $t; include VIEW_PATH . '/partials/timeline_entry.php'; ?>
  <?php endforeach; ?>

  <?php if ($hidden): ?>
    <details class="see-more" style="margin:0 0 20px">
      <summary>See more updates (<?= count($hidden) ?>)</summary>
      <div class="see-more-body" style="padding-top:12px">
        <?php foreach ($hidden as $t): ?>
          <?php $tItem = $t; include VIEW_PATH . '/partials/timeline_entry.php'; ?>
        <?php endforeach; ?>
      </div>
    </details>
  <?php endif; ?>

  <?php if (!$timeline): ?>
    <div class="empty">
      <p class="empty-title">Wala pang naitalang kilos.</p>
      <p class="empty-note"><?= e(t('Every step taken on this case appears here.')) ?></p>
    </div>
  <?php endif; ?>
</div>
