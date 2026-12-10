<?php $rp = $routePrefix ?? 'employee'; ?>
<main class="page page-narrow">
  <a class="btn btn-ghost" style="align-self:flex-start" href="<?= url($rp . '/cases') ?>">← Cases board</a>

  <div>
    <h2 class="page-title" style="margin:0 0 4px">Incident Investigation Report</h2>
    <p class="page-sub">Ang talaan ng pagdinig o mediation.</p>
  </div>

  <form method="post" action="<?= url($rp . '/iir/submit') ?>" class="stack">
    <?= csrfField() ?>

    <div class="box">
      <h6 style="margin:0">1 · Type of proceeding</h6>
      <div class="form-grid">
        <div class="field field-wide">
          <label for="complaint_id">Kaso</label>
          <select class="input" id="complaint_id" name="complaint_id" required>
            <?php if ($complaint): ?>
              <option value="<?= e($complaint['id']) ?>" selected>
                <?= e($complaint['tracking_no']) ?> — <?= e($complaint['category_name'] ?? 'Uncategorized') ?>
              </option>
            <?php endif; ?>
            <?php foreach ($openCases as $c): ?>
              <?php if ($complaint && (int) $complaint['id'] === (int) $c['id']) continue; ?>
              <option value="<?= e($c['id']) ?>">
                <?= e($c['tracking_no']) ?> — <?= e($c['category_name'] ?? 'Uncategorized') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="proceeding_type">Uri</label>
          <select class="input" id="proceeding_type" name="proceeding_type">
            <?php foreach (['Mediation','Conciliation','Arbitration','Investigation','Interrogation','Hearing'] as $t): ?>
              <option value="<?= e($t) ?>"><?= e($t) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="date_conducted">Date conducted</label>
          <input class="input" type="date" id="date_conducted" name="date_conducted" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="field field-wide">
          <label for="place_conducted">Place conducted</label>
          <input class="input" id="place_conducted" name="place_conducted" placeholder="Barangay Hall — Lupon Office">
        </div>
      </div>
    </div>

    <div class="box">
      <h6 style="margin:0">2 · Who was present</h6>
      <span style="font-size:12.5px;margin:-4px 0 0;color:color-mix(in srgb,var(--color-text) 62%,transparent);text-wrap:pretty">
        Isang pangalan kada linya. Ang mga naitala rito ay lilitaw sa
        Complainants at Respondents ng Citizens page, nakatali sa kasong ito.
      </span>

      <?php foreach ([
        ['complainant_side', 'Complainant side', 'complainant'],
        ['respondent_side',  'Respondent side',  'respondent'],
        ['witnesses',        'Witnesses',        'witness'],
      ] as [$field, $label, $group]): ?>
        <div class="field">
          <label><?= e($label) ?></label>
          <div data-repeat="iir-<?= e($group) ?>" data-repeat-max="12"
               style="display:flex;flex-direction:column;gap:8px">
            <div data-repeat-row style="display:flex;gap:8px">
              <input class="input" style="min-height:46px;flex:1"
                     name="<?= e($field) ?>[0]" data-repeat-name="<?= e($field) ?>[{i}]"
                     placeholder="Pangalan">
              <button type="button" class="btn btn-secondary" style="min-height:46px;flex:none"
                      data-repeat-remove aria-label="Alisin">×</button>
            </div>
          </div>
          <div style="margin-top:8px">
            <button type="button" class="btn btn-secondary" style="min-height:42px;font-size:12.5px"
                    data-repeat-add="iir-<?= e($group) ?>">
              + Magdagdag ng pangalan
            </button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="box">
      <h6 style="margin:0">3 · Statements and findings</h6>
      <div class="field">
        <label for="statements">Statements taken</label>
        <textarea class="input" id="statements" name="statements"></textarea>
      </div>
      <div class="field">
        <label for="findings">Findings</label>
        <textarea class="input" id="findings" name="findings"></textarea>
      </div>
      <div class="field">
        <label for="recommendation">Recommendation</label>
        <textarea class="input" id="recommendation" name="recommendation"></textarea>
      </div>
    </div>

    <div class="box">
      <h6 style="margin:0">4 · Evidence</h6>
      <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
        Larawan o dokumento mula sa pagdinig. JPG, PNG o PDF, hanggang 8 MB kada file.
      </span>
      <?php $attachId = 'iir-evidence'; include VIEW_PATH . '/partials/attachments.php'; ?>
    </div>

    <div class="box">
      <h6 style="margin:0">5 · Acknowledgement</h6>
      <div class="form-grid">
        <div class="field">
          <label for="prepared_by">Prepared by</label>
          <input class="input" id="prepared_by" name="prepared_by" value="<?= e(Auth::fullName()) ?>">
        </div>
        <div class="field">
          <label for="attested_by">Attested by</label>
          <input class="input" id="attested_by" name="attested_by">
        </div>
      </div>
      <!--
        Filed against a complaint, so the resident is waiting to hear
        something. The prompt is a deliberate pause, not a formality: the
        note goes straight onto their timeline.
      -->
      <input type="hidden" name="client_note" value="" data-iir-note-value>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary"
                <?= $isComplaint ? 'data-iir-submit' : '' ?>>Isumite ang IIR</button>
        <a class="btn btn-secondary" href="<?= url($rp . '/cases') ?>">Kanselahin</a>
      </div>
    </div>

    <?php if ($isComplaint): ?>
      <div class="dialog-backdrop" style="z-index:96" hidden data-iir-note-dialog>
        <div class="dialog" style="animation:barcomRise 0.16s ease-out">

          <div class="wizard-step-stack" style="gap:16px" data-note-stage="ask">
            <span class="dialog-title">Leave a note?</span>
            <p class="dialog-body" style="margin:0">
              Makikita ito ng nagreklamo sa kanyang timeline. Kung hindi, itatala pa rin
              ang ulat — wala lang siyang matatanggap na paliwanag.
            </p>
            <div style="display:flex;gap:10px">
              <button type="button" class="btn btn-secondary"
                      style="min-height:50px;flex:1;justify-content:center;font-size:15px"
                      data-note-no>No</button>
              <button type="button" class="btn btn-primary"
                      style="min-height:50px;flex:1;justify-content:center;font-size:15px"
                      data-note-yes>Yes</button>
            </div>
          </div>

          <div class="wizard-step-stack" style="gap:16px" data-note-stage="write" hidden>
            <span class="dialog-title">Note para sa nagreklamo</span>
            <div class="field">
              <label for="iir-client-note">Ano ang nais ninyong ipaalam?</label>
              <textarea class="input" style="min-height:110px" id="iir-client-note"
                        placeholder="Halimbawa: Nagkasundo kayong bumalik sa Martes, 10:00 AM."></textarea>
            </div>
            <div style="display:flex;gap:10px">
              <button type="button" class="btn btn-secondary"
                      style="min-height:48px;flex:1;justify-content:center" data-note-back>Bumalik</button>
              <button type="button" class="btn btn-primary"
                      style="min-height:48px;flex:1;justify-content:center" data-note-send>Isumite ang IIR</button>
            </div>
          </div>

        </div>
      </div>
    <?php endif; ?>

  </form>
</main>
