<?php
/**
 * One case, in full — shared by Staff, Admin and Superadmin.
 *
 * A partial with three thin wrappers, not three copies. It was three copies,
 * and they had drifted: the same screen showed different sections depending
 * on who was looking, and every change had to be made three times or it
 * silently reached only one role.
 *
 * Sections, in the order a staff member works through them:
 *
 *   Details        what was reported — the top of the page, because every
 *                  other section is about responding to it
 *   Timeline       what has happened since, newest first
 *   Gallery        everything attached, from anyone, newest first
 *   Action Panel   what can be done next
 *   Privacy        confidentiality controls
 *
 * The long sections collapse. A case with thirty timeline entries and twenty
 * photographs is unusable as one scroll, and the action buttons — the reason
 * most people open the page — end up below all of it.
 */
$rp   = $routePrefix;
// Back to the entry list for this case's stage, on its own tab. Without the
// tab the link dropped an incident onto the Complaints list, where it does
// not appear at all — so the reader arrived at an empty page and assumed the
// case had gone.
$backTab = ($caseType ?? 'complaint') === 'incident' ? 'incidents' : 'complaints';
$back = $backUrl ?? url($rp . '/cases/phase/' . Phase::slug($complaint['phase']))
                  . '?tab=' . $backTab;

$gallery    = $gallery ?? [];
$timeline   = $timeline ?? [];
$iirs       = $iirs ?? [];
$sheets     = $sheets ?? [];
$showAll    = ($showInternal ?? true);

// A desk invited onto a confidential case it does not hold may ACT on the
// case — that is why it was brought in — but must not read the narration,
// the evidence or the people involved. A VAWC case shared with
// Infrastructure to fix a streetlight does not become theirs to read.
$restricted = !empty($restricted);
if ($restricted) {
    $gallery  = [];
    $iirs     = [];
    $sheets   = [];
    $showAll  = false;
}

[$bg, $fg] = Phase::colors($complaint['phase']);
[$sb, $sf] = severityColors($complaint['severity']);
?>
<main class="page">

  <?php // Back to the entry list for the stage this case is in — not to the
        // board, because that is where the reader came from. ?>
  <a class="btn btn-ghost" style="align-self:flex-start;min-height:44px" href="<?= e($back) ?>">
    &larr; <?= e($complaint['phase']) ?> entries
  </a>

  <div>
    <span class="page-kicker mono"><?= e($complaint['tracking_no']) ?></span>
    <h2 class="page-title" style="margin:6px 0 8px">
      <?= e($complaint['category_name'] ?? 'Uncategorized') ?>
    </h2>
    <div class="cluster">
      <span class="tag" style="background:<?= $bg ?>;color:<?= $fg ?>">
        <?= e($complaint['phase']) ?><?= $complaint['sub_status'] ? ' · ' . e($complaint['sub_status']) : '' ?>
      </span>
      <span class="tag" style="background:<?= $sb ?>;color:<?= $sf ?>">
        Severity: <?= e($complaint['severity']) ?>
      </span>
      <?php if (!empty($complaint['pending_verdict'])): ?>
        <span class="tag tag-neutral">Pasya: <?= e($complaint['pending_verdict']) ?></span>
      <?php endif; ?>
      <?php if ((int) ($complaint['reopen_count'] ?? 0) > 0): ?>
        <?php // Worth seeing. A case reopened repeatedly is a process
              // failure that no single timeline entry reveals. ?>
        <span class="tag tag-neutral">
          Binuksang muli: <?= (int) $complaint['reopen_count'] ?>&times;
        </span>
      <?php endif; ?>
      <?php if ($complaint['is_confidential']): ?><span class="badge-confidential"><?= e(t('Confidential')) ?></span><?php endif; ?>
      <?php if ($complaint['vawc_override']): ?><span class="badge-confidential">VAWC override</span><?php endif; ?>
    </div>
  </div>

  <!-- ══ 1 · Details ═══════════════════════════════════════════════════════ -->
  <section class="box">
    <div class="section-head">
      <h6 style="margin:0"><?= e(t('Complaint Details')) ?></h6>
      <span class="row-meta">Isinumite <?= e(timeAgo($complaint['created_at'])) ?></span>
    </div>

    <?php if ($restricted): ?>
      <?php // Brought in to help, not to read. The case can still be acted on
            // through the Action Panel below; the narration, the people and
            // the evidence stay with the desk that holds the category. ?>
      <p class="row-note" style="margin:0">
        <?= e(t('This case is in a confidential category your department does not hold. You were brought in to help, so you can act on it below — but its details are not shown.')) ?>
      </p>
    <?php else: ?>
      <p style="margin:0;white-space:pre-wrap;text-wrap:pretty"><?= e($complaint['narration']) ?></p>

      <div class="row-meta">
        <span><?= e($complaint['is_anonymous'] ? 'Anonymous' : ($complaint['complainant_name'] ?? 'Walk-in')) ?></span><span>&middot;</span>
        <span><?= e($complaint['incident_location'] ?: 'Walang lugar na naitala') ?></span><span>&middot;</span>
        <span><?= e($complaint['source']) ?></span>
      </div>
    <?php endif; ?>

    <?php if (!$restricted): ?>
    <details class="see-more">
      <summary><?= e(t('See more details')) ?></summary>
      <div class="see-more-body">

        <?php $rows = array_filter([
          'Respondent'    => $complaint['respondent_name'] ?? null,
          'Assigned to'   => $complaint['assignee_name'] ?? null,
          'Petsa ng insidente' => !empty($complaint['incident_date'])
                              ? date('F j, Y', strtotime($complaint['incident_date'])) : null,
          'Referred to'   => $complaint['forwarded_agency'] ?? null,
          'Nasa yugtong ito simula' => !empty($complaint['stage_entered_at'])
                              ? timeAgo($complaint['stage_entered_at']) : null,
        ]); ?>
        <?php if ($rows): ?>
          <div class="kv-list">
            <?php foreach ($rows as $k => $v): ?>
              <div class="kv"><span class="kv-k"><?= e($k) ?></span><span class="kv-v"><?= e($v) ?></span></div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if ($showAll): ?>
          <hr class="rule">
          <span class="page-kicker"><?= e(t('Auto-categorization')) ?></span>
          <?php // Where it went, then what kind of case it is within that
                // department — the case type staff confirm in the assessment. ?>
          <div class="kv-list">
            <div class="kv"><span class="kv-k"><?= e(t('Department')) ?></span>
              <span class="kv-v"><?= e($complaint['category_dept'] ?: ($complaint['category_name'] ?: t('Uncategorized'))) ?></span></div>
            <div class="kv"><span class="kv-k"><?= e(t('Case type')) ?></span>
              <span class="kv-v"><?= e($complaint['case_class'] ?: t('To be set by barangay staff')) ?></span></div>
          </div>
          <div class="row-meta">
            <span>Confidence: <?= (int) $complaint['confidence'] ?>%</span><span>&middot;</span>
            <span>Priority: <?= (int) $complaint['priority'] ?></span>
            <?php if ($complaint['recategorized_at']): ?>
              <span>&middot;</span><span>Binago ng staff <?= e(timeAgo($complaint['recategorized_at'])) ?></span>
            <?php endif; ?>
          </div>
          <?php $matched = json_decode($complaint['matched_keywords'] ?? '[]', true) ?: []; ?>
          <?php if ($matched): ?>
            <div class="cluster">
              <?php foreach ($matched as $w): ?><span class="tag tag-neutral"><?= e($w) ?></span><?php endforeach; ?>
            </div>
          <?php endif; ?>
        <?php endif; ?>

        <?php if (!empty($idl)): ?>
          <hr class="rule">
          <span class="page-kicker">Incident Log Form</span>
          <div class="row-meta">
            <span><?= e($idl['channel']) ?></span><span>&middot;</span>
            <span><?= e($idl['incident_date']) ?> <?= e($idl['incident_time']) ?></span><span>&middot;</span>
            <span>Responders: <?= e($idl['responders'] ?: '—') ?></span>
          </div>
          <p style="margin:0;white-space:pre-wrap"><?= e($idl['narrative']) ?></p>
        <?php endif; ?>
      </div>
    </details>
    <?php endif; ?>
  </section>

  <!-- ══ Referred to a city office ═════════════════════════════════════════
       Above the timeline deliberately: once a case has left the barangay,
       which office holds it is the first thing anyone opening it wants, and
       burying it under a month of history means reading the history to find
       out. Renders nothing unless the case was actually escalated. -->
  <?php // AI case assessment and the complaint form, for staff to verify
        // and approve. Renders nothing for a restricted desk. ?>
  <?php include VIEW_PATH . '/partials/case_assessment.php'; ?>
  <?php include VIEW_PATH . '/partials/case_forms.php'; ?>

  <?php include VIEW_PATH . '/partials/case_agency.php'; ?>

  <!-- ══ 2 · Activity timeline and 3 · Gallery ══════════════════════════════
       Kept off the page until asked for: on a long case they pushed the
       Action Panel far down. Each opens in its own pop-up. -->
  <div class="box case-history-buttons">
    <button type="button" class="btn btn-secondary" data-popup-open="timeline-<?= (int) $complaint['id'] ?>">
      <?= e(t('Show Activity Timeline')) ?> <span class="row-meta">(<?= count($timeline) ?>)</span>
    </button>
    <button type="button" class="btn btn-secondary" data-popup-open="gallery-<?= (int) $complaint['id'] ?>">
      <?= e(t('Show Gallery')) ?> <span class="row-meta">(<?= count($gallery) ?>)</span>
    </button>
  </div>

  <div class="dialog-backdrop popup-panel" data-popup="timeline-<?= (int) $complaint['id'] ?>" hidden>
    <div class="dialog popup-wide" role="dialog" aria-modal="true" aria-label="<?= e(t('Activity Timeline')) ?>">
      <div class="popup-head">
        <span class="dialog-title"><?= e(t('Activity Timeline')) ?></span>
        <button type="button" class="btn btn-ghost" data-popup-close aria-label="Close">&times;</button>
      </div>
    <?php // Newest first, and only the first few until asked: the rest are
          // history, and they push the action panel off the screen. ?>
    <?php $timelineCollapse = 50;
          $iirBase  = $showAll ? $rp . '/iir/view' : null;
          $apptBase = $rp . '/appointment';
          include VIEW_PATH . '/partials/timeline.php'; ?>
    </div>
  </div>

  <div class="dialog-backdrop popup-panel" data-popup="gallery-<?= (int) $complaint['id'] ?>" hidden>
    <div class="dialog popup-wide" role="dialog" aria-modal="true" aria-label="<?= e(t('Gallery')) ?>">
      <div class="popup-head">
        <span class="dialog-title"><?= e(t('Gallery')) ?></span>
        <button type="button" class="btn btn-ghost" data-popup-close aria-label="Close">&times;</button>
      </div>
    <?php if (!$gallery): ?>
      <p class="row-note" style="margin:0">Wala pang nakalakip na larawan o file.</p>
    <?php else: ?>
      <?php $shown = array_slice($gallery, 0, 6); $rest = array_slice($gallery, 6); ?>
      <div class="gallery-grid">
        <?php foreach ($shown as $g): ?>
          <?php include VIEW_PATH . '/partials/gallery_item.php'; ?>
        <?php endforeach; ?>
      </div>

      <?php if ($rest): ?>
        <details class="see-more">
          <summary>See more (<?= count($rest) ?>)</summary>
          <div class="see-more-body">
            <div class="gallery-grid">
              <?php foreach ($rest as $g): ?>
                <?php include VIEW_PATH . '/partials/gallery_item.php'; ?>
              <?php endforeach; ?>
            </div>
          </div>
        </details>
      <?php endif; ?>
    <?php endif; ?>
    </div>
  </div>

  <!-- ══ 4 · Action panel ══════════════════════════════════════════════════ -->
  <?php include VIEW_PATH . '/partials/case_actions.php'; ?>
  <!-- ══ Collaborating departments ═════════════════════════════════════════
       Between what can be done to the case and who may see it — because
       bringing a desk in is part of the second question, not the first. -->
  <?php include VIEW_PATH . '/partials/case_collaboration.php'; ?>


  <!-- ══ 5 · Privacy ═══════════════════════════════════════════════════════
       Separate from the action panel, and after it, because the two answer
       different questions: what happens to this case, and who may read it.
       Being its own section is also what makes it reachable at every stage —
       nested in the panel it vanished wherever a stage offered no buttons. -->
  <?php include VIEW_PATH . '/partials/case_privacy.php'; ?>

</main>
