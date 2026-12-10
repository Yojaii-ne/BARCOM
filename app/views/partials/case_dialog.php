<?php
/**
 * The action dialogs — one per button on the action panel.
 *
 * Every one is the same three-step flow, because staff should learn it once:
 *
 *   1  the form        headline, note, camera, upload, plus whatever this
 *                      action needs — a category, a sheet, a verdict
 *   2  "Are you sure to update this complaint?"      Cancel · Confirm
 *   3  "You had successfully updated this case."     Go back · View Update
 *
 * Step 3 is rendered by the page after the redirect, not here: the case has
 * moved by then, and only the server knows where it landed.
 *
 * What a dialog contains comes from the action's `modal` kind in
 * config/phases.php, so a button moved between stages keeps its dialog and
 * the view never has to know which stage it is on.
 *
 * Expects: $complaint, $actions, $categories, $staff, $officials, $agencies,
 *          $appointments, $routePrefix, $caseType.
 */
$rp           = $routePrefix;
$appointments = $appointments ?? [];
$officials    = $officials ?? [];
$staff        = $staff ?? [];
$agencies     = $agencies ?? [];
?>
<?php foreach ($actions as $name => $def):
        $slug  = preg_replace('/\W/', '', $name) . '-' . (int) $complaint['id'];
        $kind  = $def['modal'] ?? 'basic';

        // The same button appears on both tabs, so the wording is adapted
        // here rather than by writing every headline twice. A staff member
        // reading "complaint" on the Incidents tab would reasonably wonder
        // whether they had opened the wrong case.
        // Translated FIRST, then the noun is swapped.
        //
        // The other order would look for the swapped English — "…an incident
        // complaint" — in the catalogue and never find it, so every headline
        // on the Incidents tab would silently fall back to English while the
        // Complaints tab read Filipino.
        $translated = t($def['headline'] ?? '');

        $isIncident = $caseType === 'incident';
        // Still used further down, in the "are you sure" step.
        $noun       = $isIncident ? t('incident') : t('complaint');
        $headline   = $isIncident
            ? str_replace(
                // Both languages, because the string being swapped is now in
                // whichever one the reader chose.
                ['complaint', 'Complaint', 'reklamo', 'Reklamo'],
                ['incident',  'Incident',  'insidente', 'Insidente'],
                $translated)
            : $translated;
        $parts = Phase::modalParts($kind);
        $needs = $def['needs'] ?? null;
?>
  <div class="dialog-backdrop" style="z-index:95" hidden
       data-dialog="<?= e($slug) ?>" data-dialog-kind="<?= e($kind) ?>">
    <div class="dialog" style="animation:barcomRise 0.16s ease-out">
      <form method="post" action="<?= url($rp . '/case/act') ?>" enctype="multipart/form-data">
        <?= csrfField() ?>
        <input type="hidden" name="complaint_id" value="<?= e($complaint['id']) ?>">
        <input type="hidden" name="action" value="<?= e($name) ?>">
        <?php // Where "Go back" should return to — the stage the case is in
              // now, before this action moves it. ?>
        <input type="hidden" name="from_stage" value="<?= e($complaint['phase']) ?>">

        <!-- ── Step 1 · the form ─────────────────────────────────────────── -->
        <div class="wizard-step-stack" data-stage="form">

          <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px">
            <span class="dialog-title" style="flex:1"><?= e(t($def['label'])) ?></span>
            <?php // The X. Closes without submitting; the browser keeps what
                  // was typed, so reopening does not lose it. ?>
            <button type="button" class="btn btn-ghost"
                    style="min-height:40px;padding:0 10px;flex:none;font-size:18px;line-height:1"
                    data-dialog-close aria-label="Isara">&times;</button>
          </div>

          <?php if (!empty($def['headline'])): ?>
            <p class="dialog-body" style="margin:0;text-wrap:pretty"><?= e($headline) ?></p>
          <?php endif; ?>

          <?php // ══ Choose an action ══
                // Not a destination of its own: the case has to go somewhere,
                // so the dialog asks where and then hands over to that
                // action's own modal. ?>
          <?php if (in_array('choose_action', $parts, true)): ?>
            <div class="field">
              <label for="ca-<?= e($slug) ?>">Choose an action</label>
              <select class="input" style="min-height:46px" id="ca-<?= e($slug) ?>"
                      name="choice" data-choose-action required>
                <option value="">— Pumili —</option>
                <?php foreach (($def['choices'] ?? []) as $choice): ?>
                  <option value="<?= e($choice) ?>"><?= e($choice) ?></option>
                <?php endforeach; ?>
              </select>
              <span class="row-note" style="margin-top:6px;display:block">
                Bubuksan ang modal ng napiling aksyon pagkatapos nito.
              </span>
            </div>
          <?php endif; ?>

          <?php // ══ Reason, for a reschedule ══ ?>
          <?php if (!empty($def['reason'])): ?>
            <div class="field">
              <label for="rr-<?= e($slug) ?>">Reason of Reschedule</label>
              <textarea class="input" style="min-height:80px" id="rr-<?= e($slug) ?>"
                        name="reschedule_reason" required
                        placeholder="Reschedule by stating the reason"></textarea>
            </div>
          <?php endif; ?>

          <?php // ══ The sheets ══ ?>
          <?php if (in_array('monitoring_sheet', $parts, true)): ?>
            <?php $sheet = 'monitoring'; include VIEW_PATH . '/partials/case_sheet.php'; ?>
          <?php endif; ?>
          <?php if (in_array('proceeding_sheet', $parts, true)): ?>
            <?php $sheet = 'proceeding'; include VIEW_PATH . '/partials/case_sheet.php'; ?>
          <?php endif; ?>

          <?php // ══ Recategorize ══ ?>
          <?php if (in_array('recategorize', $parts, true)): ?>
            <div class="field">
              <label for="rc-<?= e($slug) ?>">Recategorize</label>
              <select class="input" style="min-height:46px" id="rc-<?= e($slug) ?>"
                      name="category_id" data-initial="<?= e($complaint['category_id']) ?>">
                <option value="">Uncategorized</option>
                <?php foreach ($categories as $cat): ?>
                  <option value="<?= e($cat['id']) ?>"
                    <?= (int) $complaint['category_id'] === (int) $cat['id'] ? 'selected' : '' ?>>
                    <?= e($cat['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <?php // ══ Case type, directly below the category ══
                  // Reclassifiable until the case is validated (and while the
                  // complaint form is not yet decided). The list follows the
                  // category chosen above; "Automatic" reads it from the
                  // narration. ?>
            <?php if (in_array($complaint['phase'] ?? '', ['Pending', 'Under Review', 'Intervention'], true)
                      && in_array($complaint['form_status'] ?? 'none', ['none', 'draft'], true)): ?>
              <?php $rcClasses = array_map(fn($rows) => array_column($rows, 'name'), CaseAssessment::classes());
                    $rcCur     = (string) ($complaint['case_class'] ?? '');
                    $rcTypes   = $rcClasses[(int) $complaint['category_id']] ?? []; ?>
              <div class="field rc-type" data-rc-type
                   data-classes="<?= e(json_encode($rcClasses, JSON_UNESCAPED_UNICODE)) ?>"
                   data-auto-label="<?= e(t('Automatic (from the narration)')) ?>">
                <label for="ct-<?= e($slug) ?>"><?= e(t('Case type')) ?></label>
                <select class="input" style="min-height:46px" id="ct-<?= e($slug) ?>"
                        name="case_class" data-initial="<?= e($rcCur) ?>">
                  <option value=""><?= e(t('Automatic (from the narration)')) ?></option>
                  <?php if ($rcCur !== '' && !in_array($rcCur, $rcTypes, true)): ?>
                    <option value="<?= e($rcCur) ?>" selected><?= e($rcCur) ?></option>
                  <?php endif; ?>
                  <?php foreach ($rcTypes as $n): ?>
                    <option value="<?= e($n) ?>" <?= $rcCur === $n ? 'selected' : '' ?>><?= e($n) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            <?php endif; ?>
          <?php endif; ?>

          <?php // ══ Assign staff ══
                // Only staff who can actually see the case are offered, and
                // if that is nobody the control is left out rather than shown
                // empty. A confidential case in a barangay where no staff
                // holds that desk is the Admin's to handle — an empty
                // dropdown would suggest otherwise, and a populated one would
                // let the Admin assign somebody the case would then hide
                // from. ?>
          <?php if (in_array('assign', $parts, true) && $staff): ?>
            <div class="field">
              <label for="as-<?= e($slug) ?>">Assign Staff</label>
              <select class="input" style="min-height:46px" id="as-<?= e($slug) ?>"
                      name="assign_to" data-initial="<?= e($complaint['assigned_to']) ?>">
                <option value="">— Pumili —</option>
                <?php foreach ($staff as $s): ?>
                  <option value="<?= e($s['id']) ?>"
                    <?= (int) $complaint['assigned_to'] === (int) $s['id'] ? 'selected' : '' ?>>
                    <?= e($s['first_name'] . ' ' . $s['last_name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>

          <?php // ══ Complete As ══ ?>
          <?php if (in_array('dispose_as', $parts, true)): ?>
            <div class="field">
              <label for="da-<?= e($slug) ?>">Complete As</label>
              <select class="input" style="min-height:46px" id="da-<?= e($slug) ?>"
                      name="dispose_as" data-dispose-select required>
                <option value="">— Pumili —</option>
                <?php foreach (Phase::disposeAs() as $key => $d): ?>
                  <option value="<?= e($key) ?>"
                        <?= !empty($d['requires_admin']) ? 'data-requires-admin="1"' : '' ?>>
                  <?= e($d['label']) ?>
                </option>
                <?php endforeach; ?>
              </select>
            </div>

            <!--
              Escalation names where the case is going. A referral nobody can
              trace is not a referral, so both the office and the person in it
              are asked for, and both repeat.
            -->
            <div class="wizard-step-stack" data-when-dispose="Escalated" hidden>
              <?php foreach ([
                ['agency', 'City Agency / Offices',        'Piliin o isulat ang ahensya'],
                ['agency_staff', 'Specific agency staff / office', 'Pangalan o tanggapan'],
              ] as [$field, $label, $ph]): ?>
                <div class="field">
                  <label><?= e($label) ?></label>
                  <div data-repeat="<?= e($field) ?>-<?= e($slug) ?>" data-repeat-max="8"
                       style="display:flex;flex-direction:column;gap:8px">
                    <div data-repeat-row style="display:flex;gap:8px">
                      <input class="input" style="min-height:46px;flex:1"
                             name="<?= e($field) ?>[0]" data-repeat-name="<?= e($field) ?>[{i}]"
                             list="agencies-<?= e($slug) ?>" placeholder="<?= e($ph) ?>"
                             data-dispose-required>
                      <button type="button" class="btn btn-secondary" style="min-height:46px;flex:none"
                              data-repeat-remove aria-label="Alisin">&times;</button>
                    </div>
                  </div>
                  <div style="margin-top:8px">
                    <button type="button" class="btn btn-secondary"
                            style="min-height:42px;font-size:12.5px"
                            data-repeat-add="<?= e($field) ?>-<?= e($slug) ?>">+ Magdagdag</button>
                  </div>
                </div>
              <?php endforeach; ?>
              <datalist id="agencies-<?= e($slug) ?>">
                <?php foreach ($agencies as $a): ?><option value="<?= e($a) ?>"><?php endforeach; ?>
              </datalist>
            </div>
          <?php endif; ?>

          <?php // ══ State As ══ ?>
          <?php if (in_array('state_as', $parts, true)): ?>
            <div class="field">
              <label for="sa-<?= e($slug) ?>">State As</label>
              <select class="input" style="min-height:46px" id="sa-<?= e($slug) ?>"
                      name="state_as" required>
                <?php // Proceed asks whether the arrangement is settled;
                      // Complete asks whether the Admin still has to agree. ?>
                <?php foreach (Phase::stateAsChoices($kind === 'complete' ? 'complete' : 'proceed') as $c): ?>
                  <option value="<?= e($c) ?>"><?= e($c) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>

          <?php // ══ Note, camera, upload — on every dialog ══ ?>
          <div class="field">
            <label for="n-<?= e($slug) ?>">Note</label>
            <?php // New staff kept asking what this box is for. It is the
                  // message that goes on the case's timeline, and it is what
                  // the generated form prints under "Notes". ?>
            <?php $noteHelp = match ($kind) {
                'proceed'  => t('What the parties should know about this hearing that the Proceeding Sheet does not already say (e.g. what to bring). The resident sees it, and it prints under "Notes" on the Proceeding Sheet.'),
                'monitor'  => t('A short update the resident will see. Keep internal findings in the Monitoring Sheet above; those stay staff-only. It also prints under "Notes" on the Monitoring Sheet.'),
                'complete' => t('Resolved: write the terms of the settlement. Escalated: write why the case is going to the City. The resident sees it, and it prints on the Resolution or Escalation Form.'),
                'raise', 'validate' => t('Explain why you are doing this, so the Admin and the resident understand. It appears on the case timeline.'),
                default    => t('Tell the resident what was done and why. It appears on the case timeline for the resident and staff.'),
            }; ?>
            <span class="field-hint note-help"><?= e($noteHelp) ?>
              <?php if (($def['needs'] ?? null) === 'input'): ?>
                <strong><?= e(t('Required: a note, a photo or a file.')) ?></strong>
              <?php endif; ?>
            </span>
            <textarea class="input" style="min-height:96px" id="n-<?= e($slug) ?>" name="note"
                      data-dialog-note
                      placeholder="<?= e(t('Write the note here')) ?>"></textarea>
          </div>

          <div class="field">
            <label>Mga larawan at file</label>
            <?php
              // Which department, and which document — the lists depend on
              // the action, so they are worked out here where the action is
              // known. An action with nothing to file shows neither.
              $attachId          = 'act-' . $slug;
              $attachDepartments = $departments ?? [];

              // The stage matters: "Confirm" files proceeding notices under
              // Scheduling and an outcome form under Approving.
              $attachDocNames    = DocumentTypes::forAction($name, null, $complaint['phase'] ?? null);
              $attachAskDept     = DocumentTypes::asksDepartment($name);
              $attachAskPage     = DocumentTypes::asksPageNumber($name);

              // Complete files different paperwork depending on the outcome,
              // and the outcome is chosen in this same dialog — so every
              // possibility is rendered and the script narrows the list to
              // match what was picked.
              $attachDocByVerdict = [];
              if ($attachDocNames === []) {
                  $map = require APP_ROOT . '/config/documents.php';
                  // The stage-specific key first, for Confirm under Approving.
                  $key = isset($map[$name . '@' . ($complaint['phase'] ?? '')])
                       ? $name . '@' . $complaint['phase']
                       : $name;
                  if (isset($map[$key]) && !array_is_list($map[$key])) {
                      $attachDocByVerdict = $map[$key];
                      $attachDocNames     = array_values(array_unique(
                          array_merge(...array_values($attachDocByVerdict))));
                  }
              }
              include VIEW_PATH . '/partials/attachments.php'; ?>
          </div>

          <?php if ($needs === 'input'): ?>
            <p class="row-note" style="margin:0">
              Kailangan ng kahit isa: note, larawan, o file.
            </p>
          <?php elseif ($needs === 'ps'): ?>
            <p class="row-note" style="margin:0">
              Kailangang punan ang Proceeding Sheet Form bago maisumite.
            </p>
          <?php endif; ?>

          <div class="dialog-actions" style="display:flex;gap:10px;margin-top:4px">
            <button type="button" class="btn btn-secondary"
                    style="min-height:48px;flex:1;justify-content:center" data-dialog-close>Cancel</button>
            <button type="button" class="btn btn-primary"
                    style="min-height:48px;flex:1;justify-content:center"
                    <?= $needs ? 'data-needs="' . e($needs) . '"' : '' ?>
                    data-to-confirm>Submit</button>
          </div>
        </div>

        <!-- ── Step 2 · are you sure ─────────────────────────────────────── -->
        <div class="wizard-step-stack" style="gap:16px" data-stage="confirm" hidden>
          <span class="dialog-title">
            <?= e($isIncident ? t('Are you sure to update this incident?')
                              : t('Are you sure to update this complaint?')) ?>
          </span>
          <div style="background:var(--color-surface);padding:14px;display:flex;flex-direction:column;gap:10px">
            <?php // Echoed back, so Confirm is agreeing to something the
                  // person can still read rather than something they have
                  // scrolled past. ?>
            <?php foreach ([
              ['Action',           null,               $def['label']],
              ['Category',         "rc-{$slug}",       null],
              ['Assign staff',     "as-{$slug}",       null],
              ['Complete as',       "da-{$slug}",       null],
              ['State as',         "sa-{$slug}",       null],
              ['Chosen action',    "ca-{$slug}",       null],
            ] as [$label, $for, $fixed]): ?>
              <?php if ($fixed === null && ($for === null)) continue; ?>
              <div style="display:flex;flex-direction:column;gap:2px"
                   <?= $for ? 'data-echo-row="' . e($for) . '"' : '' ?>>
                <span class="echo-label"><?= e($label) ?></span>
                <span class="echo-value" <?= $for ? 'data-echo-for="' . e($for) . '"' : '' ?>>
                  <?= $fixed !== null ? e($fixed) : '—' ?>
                </span>
              </div>
            <?php endforeach; ?>
            <div style="display:flex;flex-direction:column;gap:2px">
              <span class="echo-label">Note</span>
              <span class="echo-value" style="font-family:var(--font-body);font-weight:400;text-wrap:pretty"
                    data-echo-for="n-<?= e($slug) ?>">—</span>
            </div>
          </div>
          <div class="dialog-actions" style="display:flex;gap:10px">
            <button type="button" class="btn btn-secondary"
                    style="min-height:50px;flex:1;justify-content:center;font-size:15px"
                    data-back-form>Cancel</button>
            <button type="submit" class="btn btn-primary"
                    style="min-height:50px;flex:1;justify-content:center;font-size:15px">Confirm</button>
          </div>
        </div>
      </form>
    </div>
  </div>
<?php endforeach; ?>

<?php // ── Step 3 · the success dialog ───────────────────────────────────────
      // Rendered after the redirect, because only the server knows where the
      // case landed. Shown once, then the flash is cleared. ?>
<?php // Only set immediately after an action, and cleared as it is read.
      // Defaulted here because the Superadmin's detail page never posts an
      // action and so never passes one. ?>
<?php $updateResult = $updateResult ?? null; ?>
<?php if (!empty($updateResult)): ?>
  <div class="dialog-backdrop" style="z-index:96" data-dialog-open-now>
    <div class="dialog action-success" style="animation:barcomRise 0.16s ease-out;max-width:460px">
      <div class="wizard-step-stack" style="gap:16px;align-items:center;text-align:center">
        <div class="result-pop-icon" aria-hidden="true">&#10003;</div>
        <span class="result-pop-title" style="color:#15803d">Successful</span>
        <span class="dialog-title">
          <?= e($updateResult['headline'] ?? 'You had successfully updated this case.') ?>
        </span>
        <p class="dialog-body" style="margin:0;text-wrap:pretty">
          <?= e($updateResult['message'] ?? '') ?> Choose your next action:
        </p>
        <div class="dialog-actions" style="display:flex;gap:10px">
          <a class="btn btn-secondary"
             style="min-height:50px;flex:1;justify-content:center;font-size:15px"
             href="<?= e($updateResult['back_url']) ?>">Go back</a>
          <a class="btn btn-primary"
             style="min-height:50px;flex:1;justify-content:center;font-size:15px"
             href="<?= e($updateResult['view_url']) ?>">View Update</a>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>
