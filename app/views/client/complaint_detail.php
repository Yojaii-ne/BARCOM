<?php
[$sBg, $sFg] = statusColors($complaint['status']);
$board  = Workflow::boardOf($complaint['status'], $caseType) ?: 'Waitlist';
$u      = Auth::user();
$anon   = (bool) $complaint['is_anonymous'];

$detailRows = [
  ['COMPLAINT ABOUT',   $complaint['barangay_name'] ? 'Barangay ' . $complaint['barangay_name'] : '—'],
  // A zero date can exist on rows written before empty strings were
  // normalised to null, so both are treated as "not given".
  ['DATE OF INCIDENT',  (!empty($complaint['incident_date']) && $complaint['incident_date'] !== '0000-00-00')
                        ? date('M j, Y', strtotime($complaint['incident_date'])) : 'No specified date'],
  ['TIME OF INCIDENT',  (!empty($complaint['incident_time']) && $complaint['incident_time'] !== '00:00:00')
                        ? date('g:i A', strtotime($complaint['incident_time'])) : 'No specified time'],
  ['INCIDENT LOCATION', $complaint['incident_location'] ?: '—'],
];
$contactRows = [
  ['NAME',          $anon ? 'Anonymous Complainant' : trim($u['first_name'] . ' ' . $u['last_name'])],
  ['EMAIL',         $u['email']],
  ['MOBILE NUMBER', $primaryContact ?: '—'],
  ['ADDRESS',       $u['address'] ?: '—'],
];
?>
<main class="page" style="max-width:900px;gap:18px">

  <a class="btn btn-ghost" style="align-self:flex-start;min-height:44px" href="<?= url('client/track') ?>">← All complaints</a>

  <div style="display:flex;flex-direction:column;gap:10px">
    <span style="font-family:ui-monospace,monospace;font-size:12.5px;letter-spacing:0.02em;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
      <?= e($complaint['tracking_no']) ?>
    </span>
    <h2 style="margin:0;font-size:clamp(24px,5.5vw,34px);letter-spacing:-0.02em">
      <?= e($complaint['category_name'] ?: 'For categorization') ?>
    </h2>
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
      <span class="tag" style="background:<?= $sBg ?>;color:<?= $sFg ?>;font-size:12px;padding:5px 12px">
        <?= e($complaint['status']) ?>
      </span>
      <?php if (!empty($complaint['case_class']) && ($complaint['form_status'] ?? '') !== 'invalidated'): ?>
        <span class="tag tag-outline" style="font-size:12px;padding:5px 12px"><?= e(t('Case type')) ?>: <?= e($complaint['case_class']) ?></span>
      <?php endif; ?>
      <?php if ($anon): ?>
        <span class="tag tag-outline" style="font-size:12px;padding:5px 12px"><?= e(t('Filed anonymously')) ?></span>
      <?php endif; ?>
    </div>
    <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
      Barangay <?= e($complaint['barangay_name']) ?> · <?= e($board) ?> board ·
      Last transaction <?= e(date('M j, Y · g:i A', strtotime($complaint['updated_at']))) ?>
    </span>
  </div>

  <?php // The complaint form. Before staff validate it: the PENDING form to
        // print and bring to the barangay. After: the VALIDATED form. ?>
  <?php $validated   = ($complaint['form_status'] ?? '') === 'approved';
        $invalidated = ($complaint['form_status'] ?? '') === 'invalidated'; ?>
  <?php if ($invalidated): ?>
    <div class="box client-form-box is-invalidated">
      <span>
        <strong><?= e(t('Your complaint form was invalidated')) ?></strong><br>
        <span class="row-note"><?= e(t('Reason')) ?>: <?= e($complaint['form_invalid_reason'] ?? '') ?></span>
      </span>
    </div>
  <?php else: ?>
  <div class="box client-form-box <?= $validated ? 'is-validated' : 'is-pending' ?>">
    <span>
      <strong><?= e($validated ? t('Your Validated Complaint Form is ready') : t('Pending Complaint Form')) ?></strong><br>
      <span class="row-note"><?= e($validated
          ? t('Checked and approved by the barangay. You may download or print it.')
          : t('Download or print this form, sign it, and submit it when you go to the Barangay Hall. Staff will validate it there.')) ?></span>
    </span>
    <a class="btn btn-primary" style="min-height:44px" target="_blank" rel="noopener"
       href="<?= url('case/form/' . (int) $complaint['id']) ?>"><?= e($validated ? t('Download Validated Form') : t('Download / Print Pending Form')) ?></a>
  </div>
  <?php endif; ?>

  <!--
    While a complaint is still Pending the category came from the keyword
    engine and no one has checked it, so the resident is told so plainly. It
    sits in the same panel as a real barangay note, because to the resident it
    is the same kind of message.
  -->
  <?php if ($showPreliminaryNotice): ?>
    <div style="border:2px solid var(--color-accent);display:flex;flex-direction:column">
      <div style="background:var(--color-accent);color:var(--color-bg);padding:10px 14px;font-size:11px;letter-spacing:0.1em;text-transform:uppercase">
        Note from barangay
      </div>
      <div style="padding:14px;display:flex;flex-direction:column;gap:10px">
        <p style="margin:0;font-size:14.5px;line-height:1.5;text-wrap:pretty">
          The category assigned is preliminary. It may be reclassified upon staff
          verification to ensure proper routing.
        </p>
        <?php if ($latestNote && !empty($latestNote['note'])): ?>
          <p style="margin:0;font-size:14.5px;line-height:1.5;text-wrap:pretty;border-top:1px solid color-mix(in srgb,var(--color-accent) 35%,transparent);padding-top:10px">
            <?= e($latestNote['note']) ?>
          </p>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>

  <!-- A note the barangay addressed to the resident, newest first. -->
  <?php if ($latestNote && !$showPreliminaryNotice): ?>
    <div style="border:2px solid var(--color-accent);display:flex;flex-direction:column">
      <div style="background:var(--color-accent);color:var(--color-bg);padding:10px 14px;font-size:11px;letter-spacing:0.1em;text-transform:uppercase">
        Note from barangay — <?= e($latestNote['actor_name'] ?: 'Barangay staff') ?>
      </div>
      <div style="padding:14px;display:flex;flex-direction:column;gap:14px">
        <p style="margin:0;font-size:14.5px;line-height:1.5;text-wrap:pretty"><?= e($latestNote['note']) ?></p>
        <?php if ($nextAppointment): ?>
          <div style="background:var(--color-surface);padding:12px;display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px">
            <?php foreach ([
              ['DATE',  date('M j, Y', strtotime($nextAppointment['scheduled_date']))],
              ['TIME',  date('g:i A', strtotime($nextAppointment['scheduled_time']))],
              ['VENUE', $nextAppointment['venue']],
            ] as [$k, $v]): ?>
              <div style="display:flex;flex-direction:column;gap:2px">
                <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)"><?= e($k) ?></span>
                <span style="font-size:14px;font-family:var(--font-heading);font-weight:800"><?= e($v) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?php if ($complaint['forwarded_agency']): ?>
          <div style="display:flex;flex-direction:column;gap:3px;border-top:1px solid var(--color-divider);padding-top:12px">
            <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">Respective city agency</span>
            <span style="font-size:14.5px"><?= e($complaint['forwarded_agency']) ?></span>
          </div>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>

  <!-- Action panel. Buttons come from the workflow, never hard-coded. -->
  <div style="border:2px solid var(--color-divider);padding:16px;display:flex;flex-direction:column;gap:12px">
    <div style="display:flex;flex-direction:column;gap:3px">
      <h6 style="margin:0"><?= e(t('Action Panel')) ?></h6>
      <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
        <?= e(Phase::forClient($complaint['phase'], $complaint['sub_status'] ?? null)) ?>
      </span>
    </div>

    <?php if (!empty($complaint['withdrawal_requested'])): ?>
      <!--
        The request is pending, so the button is gone and its state is shown
        instead. Letting them ask twice would put two entries on the staff
        board for one decision.
      -->
      <div class="box box-accent">
        <h6 style="margin:0 0 3px"><?= e(t('Your request to withdraw has been sent')) ?></h6>
        <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent);text-wrap:pretty">
          Sinusuri pa ito ng barangay. Hanggang wala pang desisyon, patuloy pa rin
          ang kaso sa <strong><?= e($complaint['phase']) ?></strong>.
          <?php if (!empty($complaint['withdrawal_note'])): ?>
            <br>Dahilan na inyong isinulat: <?= e($complaint['withdrawal_note']) ?>
          <?php endif; ?>
        </span>
      </div>
    <?php endif; ?>

    <?php if (!$actions && empty($canWithdraw)): ?>
      <div style="background:var(--color-surface);padding:14px;font-size:13.5px">
        View only — wala nang maaaring gawin sa hinaing na ito. Makikita pa rin ninyo
        ang mga naging proseso sa ibaba.
      </div>
    <?php else: ?>
      <div style="display:flex;flex-wrap:wrap;gap:10px">
        <?php foreach ($actions as $name => $def):
                $slug    = preg_replace('/\W/', '', $name);
                $primary = !empty($def['edit_form']);
        ?>
          <?php if ($primary): ?>
            <!-- Edit reopens the entry form with the answers already given. -->
            <a class="btn btn-primary"
               style="min-height:50px;flex:1 1 160px;justify-content:center;font-size:15px"
               href="<?= url('client/complaint/edit/' . $complaint['id']) ?>"><?= e($def['label']) ?></a>
          <?php else: ?>
            <button type="button" class="btn btn-secondary"
                    style="min-height:50px;flex:1 1 160px;justify-content:center;font-size:15px"
                    data-dialog-open="<?= e($slug) ?>"><?= e($def['label']) ?></button>
          <?php endif; ?>
        <?php endforeach; ?>

        <?php // There is no separate "Iurong ang kaso" button. It was the same
              // action as Withdraw under a second name, so the panel offered
              // two buttons that did one thing — and a resident choosing
              // between them had to guess whether they differed. The action
              // comes from the stage's own list, like every other. ?>
      </div>
    <?php endif; ?>
  </div>

<?php
    // The action dialogs.
    //
    // The same three steps staff see — form, "are you sure", then the result
    // — because a resident withdrawing a case or asking to move a hearing is
    // doing something just as consequential, and deserves the same chance to
    // read it back before committing.
    foreach ($actions as $name => $def):
      if (!empty($def['edit_form'])) continue;
      $slug = preg_replace('/\W/', '', $name);
  ?>
    <div class="dialog-backdrop" style="z-index:95" hidden data-dialog="<?= e($slug) ?>">
      <div class="dialog" style="animation:barcomRise 0.16s ease-out">
        <form method="post" action="<?= url('client/complaint/act') ?>" enctype="multipart/form-data">
          <?= csrfField() ?>
          <input type="hidden" name="complaint_id" value="<?= e($complaint['id']) ?>">
          <input type="hidden" name="action" value="<?= e($name) ?>">

          <div class="wizard-step-stack" data-stage="form">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px">
              <span class="dialog-title" style="flex:1"><?= e($def['label']) ?></span>
              <?php // Closes without sending. What was typed stays, so
                    // reopening does not start from nothing. ?>
              <button type="button" class="btn btn-ghost"
                      style="min-height:40px;padding:0 10px;flex:none;font-size:18px;line-height:1"
                      data-dialog-close aria-label="Isara">&times;</button>
            </div>

            <?php if (!empty($def['headline'])): ?>
              <p class="dialog-body" style="margin:0;text-wrap:pretty"><?= e($def['headline']) ?></p>
            <?php endif; ?>

            <div class="field">
              <label for="note-<?= e($slug) ?>">
                Note<?= ($def['note'] ?? 'none') === 'required' ? '' : ' (opsyonal)' ?>
              </label>
              <textarea class="input" style="min-height:96px" id="note-<?= e($slug) ?>" name="note"
                        data-dialog-note
                        <?= ($def['note'] ?? 'none') === 'required' ? 'required' : '' ?>
                        placeholder="Update by posting a note to be viewed by the staff."></textarea>
            </div>

            <div class="field">
              <label><?= e(t('Photos and files')) ?></label>
              <?php $attachId = 'cl-' . $slug . '-' . (int) $complaint['id'];
                    include VIEW_PATH . '/partials/attachments.php'; ?>
            </div>

            <div style="display:flex;gap:10px;margin-top:4px">
              <button type="button" class="btn btn-secondary"
                      style="min-height:48px;flex:1;justify-content:center" data-dialog-close>Cancel</button>
              <button type="button" class="btn btn-primary"
                      style="min-height:48px;flex:1;justify-content:center"
                      <?= !empty($def['needs']) ? 'data-needs="' . e($def['needs']) . '"' : '' ?>
                      data-to-confirm>Submit</button>
            </div>
          </div>

          <div class="wizard-step-stack" style="gap:16px" data-stage="confirm" hidden>
            <span class="dialog-title"><?= e($def['confirm'] ?? 'Are you sure to send this request?') ?></span>
            <div style="background:var(--color-surface);padding:14px;display:flex;flex-direction:column;gap:2px">
              <span class="echo-label">Note</span>
              <span class="echo-value" style="font-family:var(--font-body);font-weight:400;text-wrap:pretty"
                    data-echo-for="note-<?= e($slug) ?>">—</span>
            </div>
            <div style="display:flex;gap:10px">
              <button type="button" class="btn btn-secondary"
                      style="min-height:50px;flex:1;justify-content:center;font-size:15px" data-back-form>Cancel</button>
              <button type="submit" class="btn btn-primary"
                      style="min-height:50px;flex:1;justify-content:center;font-size:15px">Confirm</button>
            </div>
          </div>
        </form>
      </div>
    </div>
  <?php endforeach; ?>

  <?php // The result, after the redirect. Only the server knows where the
        // case ended up, so this is rendered on the way back rather than
        // guessed here. ?>
  <?php $updateResult = $updateResult ?? null; ?>
  <?php if (!empty($updateResult)): ?>
    <div class="dialog-backdrop" style="z-index:96" data-dialog-open-now>
      <div class="dialog" style="animation:barcomRise 0.16s ease-out;max-width:460px">
        <div class="wizard-step-stack" style="gap:16px">
          <span class="dialog-title">
            <?= e($updateResult['headline'] ?? 'You had successfully sent your request.') ?>
          </span>
          <p class="dialog-body" style="margin:0;text-wrap:pretty"><?= e(t('Choose your next action:')) ?></p>
          <div style="display:flex;gap:10px">
            <a class="btn btn-secondary"
               style="min-height:50px;flex:1;justify-content:center;font-size:15px"
               href="<?= e($updateResult['back_url']) ?>"><?= e(t('Go back')) ?></a>
            <a class="btn btn-primary"
               style="min-height:50px;flex:1;justify-content:center;font-size:15px"
               href="<?= e($updateResult['view_url']) ?>">View Update</a>
          </div>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <!-- Filed complaint -->
  <div style="display:flex;flex-direction:column;gap:2px;background:var(--color-divider)">
    <div style="background:var(--color-bg);padding:4px 0 10px"><h6 style="margin:0"><?= e(t('Filed Complaint')) ?></h6></div>

    <div style="background:var(--color-bg);padding:14px 0">
      <span style="display:block;font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent);margin-bottom:6px"><?= e(t('Narration')) ?></span>
      <p style="margin:0;font-size:15px;line-height:1.55;text-wrap:pretty"><?= e($complaint['narration']) ?></p>
    </div>

    <div style="background:var(--color-bg);padding:14px 0;display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px">
      <?php foreach ($detailRows as [$k, $v]): ?>
        <div style="display:flex;flex-direction:column;gap:2px">
          <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)"><?= e($k) ?></span>
          <span style="font-size:14.5px"><?= e($v) ?></span>
        </div>
      <?php endforeach; ?>
    </div>

    <div style="background:var(--color-bg);padding:14px 0">
      <span style="display:block;font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent);margin-bottom:6px"><?= e(t('Involved person / respondent')) ?></span>
      <span style="font-size:14.5px"><?= e($complaint['respondent_name'] ?: '—') ?></span>
    </div>

    <div style="background:var(--color-bg);padding:14px 0">
      <span style="display:block;font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent);margin-bottom:8px"><?= e(t('Evidence')) ?></span>
      <?php if ($evidence): ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:8px">
          <?php foreach ($evidence as $ev): ?>
            <a href="<?= asset('uploads/' . $ev['file_path']) ?>" target="_blank" rel="noopener"
               style="aspect-ratio:4 / 3;border:1px solid var(--color-divider);background:var(--color-surface);display:grid;place-items:center;overflow:hidden;position:relative">
              <?php if (str_starts_with((string) $ev['mime_type'], 'image/')): ?>
                <img src="<?= asset('uploads/' . $ev['file_path']) ?>" alt="<?= e($ev['file_name']) ?>"
                     style="width:100%;height:100%;object-fit:cover;filter:grayscale(1)">
              <?php else: ?>
                <span style="font-family:ui-monospace,monospace;font-size:10px;background:var(--color-bg);padding:4px 7px">PDF</span>
              <?php endif; ?>
              <span style="position:absolute;left:0;right:0;bottom:0;background:var(--color-bg);font-family:ui-monospace,monospace;font-size:10px;padding:4px 6px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                <?= e($ev['file_name']) ?>
              </span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <span style="font-size:14.5px">None attached</span>
      <?php endif; ?>
    </div>

    <div style="background:var(--color-bg);padding:14px 0 4px">
      <span style="display:block;font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent);margin-bottom:8px">Your Contact Info</span>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px">
        <?php foreach ($contactRows as [$k, $v]): ?>
          <div style="display:flex;flex-direction:column;gap:2px;min-width:0">
            <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)"><?= e($k) ?></span>
            <span style="font-size:14.5px;overflow-wrap:anywhere"><?= e($v) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <?php // Above the timeline: it answers the question the timeline raises —
        // why is another department writing on my case? ?>
  <?php include VIEW_PATH . '/partials/case_collaboration_note.php'; ?>

  <!-- Activity timeline and gallery, each in its own pop-up -->
  <?php $cid = (int) $complaint['id'];
        $gallery = $gallery ?? (new Complaint())->gallery($cid, false); ?>
  <div class="box case-history-buttons">
    <button type="button" class="btn btn-secondary" data-popup-open="timeline-<?= $cid ?>">
      <?= e(t('Show Activity Timeline')) ?> <span class="row-meta">(<?= count($timeline ?? []) ?>)</span>
    </button>
    <button type="button" class="btn btn-secondary" data-popup-open="gallery-<?= $cid ?>">
      <?= e(t('Show Gallery')) ?> <span class="row-meta">(<?= count($gallery) ?>)</span>
    </button>
  </div>

  <div class="dialog-backdrop popup-panel" data-popup="timeline-<?= $cid ?>" hidden>
    <div class="dialog popup-wide" role="dialog" aria-modal="true" aria-label="<?= e(t('Activity Timeline')) ?>">
      <div class="popup-head">
        <span class="dialog-title"><?= e(t('Activity Timeline')) ?></span>
        <button type="button" class="btn btn-ghost" data-popup-close aria-label="Close">&times;</button>
      </div>
      <?php $iirBase = null; $apptBase = 'client/appointment'; $showInternal = false;   // the note only, not the report
            include VIEW_PATH . '/partials/timeline.php'; ?>
    </div>
  </div>

  <div class="dialog-backdrop popup-panel" data-popup="gallery-<?= $cid ?>" hidden>
    <div class="dialog popup-wide" role="dialog" aria-modal="true" aria-label="<?= e(t('Gallery')) ?>">
      <div class="popup-head">
        <span class="dialog-title"><?= e(t('Gallery')) ?></span>
        <button type="button" class="btn btn-ghost" data-popup-close aria-label="Close">&times;</button>
      </div>
      <?php if (!$gallery): ?>
        <p class="row-note" style="margin:0"><?= e(t('No photos or files attached yet.')) ?></p>
      <?php else: ?>
        <div class="gallery-grid">
          <?php foreach ($gallery as $g): ?>
            <?php include VIEW_PATH . '/partials/gallery_item.php'; ?>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

</main>
