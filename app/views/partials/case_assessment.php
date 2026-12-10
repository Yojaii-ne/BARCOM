<?php
/**
 * AI case assessment — staff verification.
 *
 * Department, case classification, severity, recommended office and the
 * complaint-form fields, as the AI (or the keyword engine) drafted them.
 * Staff correct what is wrong and approve; until then the form is a DRAFT and
 * cannot be given to the resident or handed to the City as official.
 *
 * Needs: $complaint, $restricted. Shown to Staff, Admin and Superadmin only.
 */
if (!in_array(Auth::role(), ['employee', 'admin', 'superadmin'], true) || !empty($restricted)) {
    return;
}

$asmt     = CaseAssessment::forCase($complaint);
$depts    = CaseAssessment::departments();
$classes  = CaseAssessment::classes();
$approved = $asmt['status'] === 'approved';
$invalid  = $asmt['status'] === 'invalidated';
$decided  = $approved || $invalid;          // locked until reopened
$hasDraft = $asmt['status'] !== 'none';
$ai       = $asmt['ai'];
$aiDeptId = (int) ($complaint['ai_category_id'] ?? 0);

// Preselect: the case's own department when it is in scope; otherwise the
// AI's suggestion when that is in scope; otherwise "outside scope".
$deptIds  = array_map(fn($d) => (int) $d['id'], $depts);
$selDept  = in_array((int) $complaint['category_id'], $deptIds, true) ? (int) $complaint['category_id']
          : (in_array($aiDeptId, $deptIds, true) ? $aiDeptId : 0);
$deptName = function (int $id) use ($depts): ?string {
    foreach ($depts as $d) {
        if ((int) $d['id'] === $id) return $d['name'];
    }
    return null;
};

$aiNote = match ($complaint['ai_status'] ?? 'none') {
    'suggested', 'accepted', 'overridden' => null,
    'skipped' => t('VAWC case — kept local, never sent to the AI. Drafted from the case details.'),
    'failed'  => t('The AI did not answer. Drafted from the case details.'),
    default   => t('Drafted from the case details (AI off or not yet run).'),
};
$lock = $decided ? 'disabled' : '';
$f    = $asmt['fields'];
?>
<section class="box" id="assessment">
  <div class="section-head">
    <h6 style="margin:0"><?= e(t('AI Case Assessment')) ?></h6>
    <span class="tag" style="background:<?= $approved ? '#dcfce7' : ($invalid ? '#fee2e2' : ($hasDraft ? '#fef3c7' : '#f1f5f9')) ?>;color:<?= $approved ? '#166534' : ($invalid ? '#991b1b' : ($hasDraft ? '#92400e' : '#334155')) ?>">
      <?= e($approved ? t('Validated') : ($invalid ? t('Invalidated') : ($hasDraft ? t('Draft — needs staff review') : t('Not yet prepared')))) ?>
    </span>
  </div>

  <?php if (!$hasDraft): ?>
    <p class="row-note" style="margin:0"><?= e(t('No assessment has been prepared for this case yet.')) ?></p>
    <form method="post" action="<?= url('case/assessment/run') ?>">
      <?= csrfField() ?>
      <input type="hidden" name="complaint_id" value="<?= e($complaint['id']) ?>">
      <button class="btn btn-primary" type="submit" style="min-height:44px"><?= e(t('Prepare draft')) ?></button>
    </form>
  <?php else: ?>

    <?php if ($invalid): ?>
      <div class="asmt-invalid">
        <strong><?= e(t('Invalidated by')) ?> <?= e($asmt['approver']['name'] ?? t('staff')) ?></strong>
        · <?= e(date('M j, Y g:i A', strtotime($asmt['approved_at']))) ?><br>
        <?= e(t('Reason')) ?>: <?= e($asmt['invalid_reason'] ?? '') ?>
      </div>
    <?php elseif ($approved): ?>
      <p class="row-note" style="margin:0">
        <?= e(t('Approved by')) ?> <?= e($asmt['approver']['name'] ?? t('staff')) ?>
        · <?= e(date('M j, Y g:i A', strtotime($asmt['approved_at']))) ?>.
        <?= e(t('The complaint form is official and can be downloaded.')) ?>
      </p>
    <?php else: ?>
      <p class="row-note" style="margin:0">
        <?= e(t('Check every field against the complaint. Nothing here is official until you approve it.')) ?>
      </p>
    <?php endif; ?>

    <?php if ($ai): ?>
      <div class="asmt-ai">
        <span class="page-kicker"><?= e(t('AI suggested')) ?></span>
        <div class="row-meta">
          <span><?= e(($aiDeptId ? ($deptName($aiDeptId) ?? '—') : t('Outside barangay scope (City)'))) ?></span><span>&middot;</span>
          <span><?= e($ai['case_class'] ?: '—') ?></span><span>&middot;</span>
          <span><?= e($ai['severity'] ?: '—') ?></span>
          <?php if (!empty($complaint['ai_confidence'])): ?>
            <span>&middot;</span><span><?= (int) round($complaint['ai_confidence'] * 100) ?>%</span>
          <?php endif; ?>
        </div>
        <?php if (!empty($complaint['ai_rationale'])): ?>
          <p class="row-note" style="margin:0"><?= e($complaint['ai_rationale']) ?></p>
        <?php endif; ?>
      </div>
    <?php elseif ($aiNote): ?>
      <p class="row-note" style="margin:0"><em><?= e($aiNote) ?></em></p>
    <?php endif; ?>

    <form method="post" action="<?= url('case/assessment/save') ?>" class="asmt-form" data-asmt>
      <?= csrfField() ?>
      <input type="hidden" name="complaint_id" value="<?= e($complaint['id']) ?>">

      <div class="asmt-grid">
        <?php // Department, and directly below it the Case type within that
              // department — staff may reclassify both until the form is
              // approved (i.e. before Validation). ?>
        <div class="asmt-stack">
          <div class="field">
            <label for="asmt-dept"><?= e(t('Department')) ?></label>
            <select class="input" id="asmt-dept" name="department_id" <?= $lock ?> data-asmt-dept>
              <option value="0" <?= $selDept === 0 ? 'selected' : '' ?>><?= e(t('Outside barangay scope — refer to the City')) ?></option>
              <?php foreach ($depts as $d): ?>
                <option value="<?= e($d['id']) ?>" <?= $selDept === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <?php $curClass  = (string) ($asmt['class'] ?? '');
                $deptTypes = array_column($classes[$selDept] ?? [], 'name');
                $isOther   = $curClass !== '' && !in_array($curClass, $deptTypes, true); ?>
          <div class="field">
            <label for="asmt-class-sel"><?= e(t('Case type')) ?></label>
            <select class="input" id="asmt-class-sel" <?= $lock ?> data-asmt-class
                    data-other-label="<?= e(t('Other (type it)')) ?>" data-choose-label="<?= e(t('Choose')) ?>" hidden>
              <option value=""><?= e(t('Choose')) ?></option>
              <?php foreach ($deptTypes as $n): ?>
                <option value="<?= e($n) ?>" <?= $curClass === $n ? 'selected' : '' ?>><?= e($n) ?></option>
              <?php endforeach; ?>
              <option value="__other" <?= $isOther ? 'selected' : '' ?>><?= e(t('Other (type it)')) ?></option>
            </select>
            <?php // The value that is saved. Without JavaScript it is typed
                  // here directly; with it, the list above fills it in. ?>
            <input class="input" id="asmt-class" name="case_class" maxlength="80" list="asmt-class-list"
                   value="<?= e($curClass) ?>" <?= $lock ?> placeholder="<?= e(t('e.g. Theft, Boundary Dispute')) ?>"
                   data-asmt-class-text>
            <datalist id="asmt-class-list"></datalist>
          </div>
        </div>

        <div class="asmt-stack">
          <div class="field">
            <label for="asmt-sev"><?= e(t('Priority / severity')) ?></label>
            <select class="input" id="asmt-sev" name="case_severity" <?= $lock ?>>
              <option value=""><?= e(t('Choose')) ?></option>
              <?php foreach (CaseAssessment::SEVERITIES as $s): ?>
                <option value="<?= $s ?>" <?= ($asmt['severity'] ?? '') === $s ? 'selected' : '' ?>><?= e(t($s)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <label for="asmt-office"><?= e(t('Recommended office')) ?></label>
            <input class="input" id="asmt-office" name="recommended_office" maxlength="160"
                   value="<?= e($asmt['office'] ?? '') ?>" <?= $lock ?>>
          </div>
        </div>
      </div>

      <details class="see-more" <?= $decided ? '' : 'open' ?>>
        <summary><?= e(t('Complaint form — extracted information')) ?></summary>
        <div class="see-more-body asmt-grid">
          <?php foreach (CaseAssessment::FIELDS as $k => $label):
                $wide = in_array($k, ['statement', 'relief_sought'], true); ?>
            <div class="field<?= $wide ? ' asmt-wide' : '' ?>">
              <label for="asmt-<?= $k ?>"><?= e(t($label)) ?></label>
              <?php if ($wide): ?>
                <textarea class="input" id="asmt-<?= $k ?>" name="f_<?= $k ?>" rows="<?= $k === 'statement' ? 6 : 2 ?>" <?= $lock ?>><?= e($f[$k] ?? '') ?></textarea>
              <?php else: ?>
                <input class="input" id="asmt-<?= $k ?>" name="f_<?= $k ?>"
                       type="<?= $k === 'incident_date' ? 'date' : ($k === 'incident_time' ? 'time' : 'text') ?>"
                       value="<?= e($f[$k] ?? '') ?>" maxlength="255" <?= $lock ?>>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </details>

      <div class="cluster" style="gap:8px">
        <?php if (!$decided): ?>
          <button class="btn btn-secondary" type="submit" name="intent" value="draft" style="min-height:44px"><?= e(t('Save draft')) ?></button>
          <?php // Opens the Validate / Invalidate pop-up below; nothing is sent yet. ?>
          <button class="btn btn-primary" type="button" style="min-height:44px" data-asmt-decide><?= e(t('Approve')) ?></button>
        <?php endif; ?>
        <a class="btn btn-ghost" style="min-height:44px" target="_blank" rel="noopener"
           href="<?= url('case/form/' . (int) $complaint['id']) ?>">
          <?= e($approved ? t('Download Validated Form') : ($invalid ? t('View form') : t('Preview (Pending Form)'))) ?>
        </a>
      </div>

      <?php if (!$decided): ?>
      <!-- Approve -> choose an action: Validate or Invalidate -->
      <div class="dialog-backdrop asmt-decide" data-asmt-popup hidden>
        <div class="dialog" role="dialog" aria-modal="true" aria-labelledby="asmt-decide-title" style="max-width:460px">
          <div class="wizard-step-stack" style="gap:14px">
            <span class="dialog-title" id="asmt-decide-title"><?= e(t('Choose an action')) ?></span>
            <p class="row-note" style="margin:0"><?= e(t('Validating approves the complaint form and moves the case to Validated. Invalidating rejects it and moves the case to Archived · Invalid.')) ?></p>

            <div class="asmt-choices" role="radiogroup">
              <label class="asmt-choice is-validate">
                <input type="radio" name="decide" value="validate" data-asmt-choice>
                <span class="asmt-choice-icon">&#10003;</span>
                <span><strong><?= e(t('Validate')) ?></strong><br><small><?= e(t('The form is correct. Make it official.')) ?></small></span>
              </label>
              <label class="asmt-choice is-invalidate">
                <input type="radio" name="decide" value="invalidate" data-asmt-choice>
                <span class="asmt-choice-icon">&#10005;</span>
                <span><strong><?= e(t('Invalidate')) ?></strong><br><small><?= e(t('The complaint is not valid. A reason is required.')) ?></small></span>
              </label>
            </div>

            <div class="field" data-asmt-reason hidden>
              <label for="asmt-invalid-reason"><?= e(t('Why are you invalidating this form?')) ?></label>
              <textarea class="input" id="asmt-invalid-reason" name="invalid_reason" rows="3" maxlength="500"
                        placeholder="<?= e(t('e.g. Duplicate of an earlier complaint, outside the barangay, false report…')) ?>"></textarea>
              <span class="field-hint"><?= e(t('The resident will see this reason.')) ?></span>
            </div>
            <p class="fp-alert" data-asmt-err hidden></p>

            <div class="dialog-actions" style="display:flex;gap:10px">
              <button type="button" class="btn btn-secondary" style="flex:1;min-height:48px;justify-content:center" data-asmt-cancel><?= e(t('Cancel')) ?></button>
              <button type="submit" class="btn btn-primary" style="flex:1;min-height:48px;justify-content:center"
                      name="intent" value="" data-asmt-submit disabled><?= e(t('Confirm')) ?></button>
            </div>
          </div>
        </div>
      </div>
      <?php endif; ?>
    </form>

    <div class="cluster" style="gap:8px">
      <?php if ($decided): ?>
        <form method="post" action="<?= url('case/assessment/reopen') ?>">
          <?= csrfField() ?>
          <input type="hidden" name="complaint_id" value="<?= e($complaint['id']) ?>">
          <button class="btn btn-ghost" type="submit" style="min-height:40px"
                  onclick="return confirm(<?= e(json_encode(t('Return the form to draft so it can be corrected?'))) ?>)"><?= e(t('Reopen for correction')) ?></button>
        </form>
      <?php else: ?>
        <form method="post" action="<?= url('case/assessment/run') ?>">
          <?= csrfField() ?>
          <input type="hidden" name="complaint_id" value="<?= e($complaint['id']) ?>">
          <button class="btn btn-ghost" type="submit" style="min-height:40px"
                  onclick="return confirm(<?= e(json_encode(t('Run the AI again? Unapproved edits on this draft will be replaced.'))) ?>)"><?= e(t('Re-run AI')) ?></button>
        </form>
      <?php endif; ?>
    </div>

    <script>
    (function () {
      var classes = <?= json_encode(array_map(fn($rows) => array_column($rows, 'name'), $classes), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
      var dept = document.querySelector('[data-asmt-dept]');
      var list = document.getElementById('asmt-class-list');
      var sel  = document.querySelector('[data-asmt-class]');
      var text = document.querySelector('[data-asmt-class-text]');
      if (!dept || !list || !sel || !text) return;
      // The list of case types for the chosen department, plus "Other" for
      // a type that is not listed. The text box shows only for "Other".
      function fill(keep) {
        var types = classes[dept.value] || [];
        var cur = text.value.trim();
        list.innerHTML = ''; sel.innerHTML = '';
        var o0 = document.createElement('option'); o0.value = ''; o0.textContent = sel.getAttribute('data-choose-label'); sel.appendChild(o0);
        types.forEach(function (n) {
          var o = document.createElement('option'); o.value = n; o.textContent = n; sel.appendChild(o);
          var d = document.createElement('option'); d.value = n; list.appendChild(d);
        });
        var oo = document.createElement('option'); oo.value = '__other'; oo.textContent = sel.getAttribute('data-other-label'); sel.appendChild(oo);
        if (keep && cur !== '') {
          sel.value = types.indexOf(cur) >= 0 ? cur : '__other';
        } else {
          // A new department: its own types apply, so the old one is cleared.
          sel.value = ''; text.value = '';
        }
        sync();
      }
      function sync() {
        var other = sel.value === '__other';
        text.hidden = !other;
        if (!other) text.value = sel.value;
      }
      sel.hidden = false;
      sel.addEventListener('change', function () { sync(); if (sel.value === '__other') text.focus(); });
      dept.addEventListener('change', function () { fill(false); });
      fill(true);
    })();

    (function () {
      var pop = document.querySelector('[data-asmt-popup]');
      var open = document.querySelector('[data-asmt-decide]');
      if (!pop || !open) return;
      var submit = pop.querySelector('[data-asmt-submit]');
      var reason = pop.querySelector('[data-asmt-reason]');
      var txt = pop.querySelector('#asmt-invalid-reason');
      var err = pop.querySelector('[data-asmt-err]');
      function close() { pop.hidden = true; document.body.style.overflow = ''; }
      open.addEventListener('click', function () {
        pop.hidden = false; document.body.style.overflow = 'hidden';
        pop.querySelectorAll('[data-asmt-choice]').forEach(function (r) { r.checked = false; });
        reason.hidden = true; submit.disabled = true; submit.value = ''; err.hidden = true;
        submit.className = 'btn btn-primary';
      });
      pop.querySelector('[data-asmt-cancel]').addEventListener('click', close);
      txt.addEventListener('input', function () { if (txt.value.trim()) err.hidden = true; });
      pop.addEventListener('click', function (e) { if (e.target === pop) close(); });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !pop.hidden) close(); });
      pop.querySelectorAll('[data-asmt-choice]').forEach(function (r) {
        r.addEventListener('change', function () {
          var inv = r.value === 'invalidate';
          reason.hidden = !inv;
          submit.disabled = false;
          submit.value = r.value;                                // intent = validate | invalidate
          submit.textContent = inv ? <?= json_encode(t('Invalidate form')) ?> : <?= json_encode(t('Validate form')) ?>;
          submit.className = 'btn ' + (inv ? 'asmt-btn-danger' : 'btn-primary');
          err.hidden = true;
          if (inv) txt.focus();
        });
      });
      pop.closest('form').addEventListener('submit', function (e) {
        if (e.submitter === submit && submit.value === 'invalidate' && !txt.value.trim()) {
          e.preventDefault();
          err.textContent = <?= json_encode(t('Write the reason before invalidating.')) ?>;
          err.hidden = false; txt.focus();
        }
      });
    })();
    </script>
  <?php endif; ?>
</section>
