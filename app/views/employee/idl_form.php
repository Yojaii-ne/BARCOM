<?php $rp = $routePrefix ?? 'employee'; ?>
<main class="page page-narrow">
  <a class="btn btn-ghost" style="align-self:flex-start" href="<?= url($rp . '/cases') ?>">← Cases board</a>

  <div>
    <h2 class="page-title" style="margin:0 0 4px">Incident Log Form</h2>
    <p class="page-sub">Itala ang ulat na natanggap at ang naabutan sa lugar.</p>
  </div>

  <form method="post" action="<?= url($rp . '/idl/submit') ?>" enctype="multipart/form-data" class="stack">
    <?= csrfField() ?>

    <div class="box">
      <h6 style="margin:0">1 · How it came in</h6>
      <div class="form-grid">
        <div class="field">
          <label for="channel">Channel</label>
          <select class="input" id="channel" name="channel" required>
            <?php foreach (['Walk-in','Phone','Radio','Online','Referral','Patrol'] as $ch): ?>
              <option value="<?= e($ch) ?>"><?= e($ch) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="incident_date">Date of incident</label>
          <input class="input" type="date" id="incident_date" name="incident_date" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="field">
          <label for="incident_time">Time of incident</label>
          <input class="input" type="time" id="incident_time" name="incident_time" value="<?= date('H:i') ?>" required>
        </div>
      </div>
    </div>

    <div class="box">
      <h6 style="margin:0">2 · Who and where</h6>
      <div class="form-grid">
        <div class="field">
          <label for="reporting_person">Reporting person</label>
          <input class="input" id="reporting_person" name="reporting_person" placeholder="Pangalan, o 'Anonymous caller'">
        </div>
        <div class="field">
          <label for="contact_no">Contact number</label>
          <input class="input" id="contact_no" name="contact_no" placeholder="09171234567"
                 type="tel" inputmode="numeric" maxlength="11" pattern="09[0-9]{9}"
                 data-digits-only data-ph-mobile
                 value="<?= e(Session::old('contact_no')) ?>"
                 title="11 digits, nagsisimula sa 09">
          <span class="field-hint" data-hint-for="contact_no"></span>
        </div>
      <?php // The location, with OpenStreetMap coordinates where the typed
            // place can be found. Optional by design: a complaint is never
            // blocked because a street could not be matched. ?>
      <?php
        $locValue = '';
        $locLat   = '';
        $locLng   = '';
        include VIEW_PATH . '/partials/location_picker.php';
      ?>
        <div class="field field-wide">
          <label for="involved_person">Involved person / respondent</label>
          <input class="input" id="involved_person" name="involved_person" placeholder="Pangalan o paglalarawan">
        </div>
      </div>
    </div>

    <div class="box">
      <h6 style="margin:0">3 · What happened</h6>
      <div class="field">
        <label for="narrative">Narrative of the incident</label>
        <textarea class="input" id="narrative" name="narrative" required
                  placeholder="Isalaysay ang natanggap na ulat at ang naabutan sa lugar."
                  data-live-category="<?= url($rp . '/categorize') ?>"></textarea>
      </div>

      <!--
        The engine's reading of the narrative, offered for confirmation. The
        desk officer is the one who saw the incident, so the suggestion is
        never applied silently: they either confirm it or pick another.
      -->
      <div style="border:2px solid var(--color-divider);padding:14px;display:flex;flex-direction:column;gap:12px">
        <span style="font-size:11px;letter-spacing:0.1em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
          Auto-categorization
        </span>

        <span style="font-size:13px;color:color-mix(in srgb,var(--color-text) 60%,transparent)" data-cat-idle>
          Magsimulang mag-type sa salaysay — hahanapin ng sistema ang tamang kategorya.
        </span>

        <div style="display:flex;flex-direction:column;gap:10px" data-cat-result hidden>
          <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
            <span class="tag tag-accent" style="font-size:12px;padding:6px 12px" data-cat-name></span>
            <span style="font-size:13px">→ <strong data-cat-dept></strong></span>
          </div>
          <span style="font-size:13px"><?= e(t('Case type')) ?>:
            <strong data-cat-type></strong><span data-cat-type-none><?= e(t('To be set by barangay staff')) ?></span></span>
          <!-- Carries the engine's choice, so Confirm needs no second lookup. -->
          <input type="hidden" name="auto_category_id" value="" data-cat-id>

          <!--
            The model's opinion, when it has one and differs.
            Shown beside the engine's rather than replacing it: the desk
            officer saw the incident and decides. Silent when the two agree —
            a second panel saying the same thing is noise.
          -->
          <div data-ai-suggest hidden
               style="border-left:3px solid var(--color-accent);padding:10px 12px;background:var(--color-surface);
                      display:flex;flex-direction:column;gap:6px">
            <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
              Mungkahi ng AI
            </span>
            <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
              <span class="tag tag-outline" style="font-size:12px;padding:5px 10px" data-ai-name></span>
              <span style="font-size:12px;color:color-mix(in srgb,var(--color-text) 60%,transparent)"
                    data-ai-confidence></span>
            </div>
            <span style="font-size:12.5px;line-height:1.5;text-wrap:pretty" data-ai-reason></span>
            <div>
              <button type="button" class="btn btn-secondary" style="min-height:38px;font-size:12.5px"
                      data-ai-use>Gamitin ang mungkahi</button>
            </div>
          </div>

          <div style="display:flex;flex-wrap:wrap;gap:16px">
            <label class="radio">
              <input type="radio" name="category_choice" value="confirm" checked data-cat-choice>
              <span>Confirm</span>
            </label>
            <label class="radio">
              <input type="radio" name="category_choice" value="recategorize" data-cat-choice>
              <span>Re-categorize</span>
            </label>
          </div>

          <div class="field" data-cat-picker hidden>
            <label for="category_id">Piliin ang tamang kategorya</label>
            <select class="input" style="min-height:46px" id="category_id" name="category_id">
              <option value="">— Hayaang magpasya ang sistema —</option>
              <?php foreach ($categories as $cat): ?>
                <option value="<?= e($cat['id']) ?>"><?= e($cat['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </div>
      <div class="field">
        <label for="immediate_action">Immediate action taken</label>
        <textarea class="input" id="immediate_action" name="immediate_action"
                  placeholder="Ano ang ginawa ng tanod o desk officer sa lugar."></textarea>
      </div>
      <div class="field">
        <label for="responders">Responders dispatched</label>
        <input class="input" id="responders" name="responders" placeholder="Tanod J. Cruz, Tanod D. Perez">
      </div>
    </div>

    <div class="box">
      <h6 style="margin:0">4 · Evidence</h6>
      <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
        Larawan o dokumento. JPG, PNG o PDF, hanggang 8 MB kada file.
      </span>
      <?php $attachId = 'idl-evidence'; include VIEW_PATH . '/partials/attachments.php'; ?>
    </div>

    <div class="box">
      <h6 style="margin:0">5 · Case Status</h6>

      <?php // Only the stages an incident can genuinely start in.
            //
            // The old list offered Ongoing, Scheduled, Resolved, Forwarded
            // and Dismissed — none of which any stage has answered to since
            // the move to the eleven stages, so a logged incident landed
            // somewhere no board could show it. It also let an incident be
            // filed as Resolved, claiming work nobody had done. ?>
      <div class="field">
        <label for="starting_status">Set Case Status</label>
        <select class="input" id="starting_status" name="starting_status" data-idl-status>
          <?php foreach (Phase::idlStatuses() as $label => $def): ?>
            <option value="<?= e($label) ?>" data-hint="<?= e($def['hint']) ?>"
                    <?= $label === 'Under Review' ? 'selected' : '' ?>>
              <?= e($label) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <span class="row-note" style="margin-top:6px;display:block" data-idl-hint></span>
      </div>

      <?php // Cancel on the left, the forward action on the right — the order
            // the rest of the system uses, and the order it had before I
            // changed it. Review before submit, not submit and hope: a
            // dispatch log is written while somebody is standing at the desk,
            // and the first chance to check it should not be after it exists. ?>
      <div class="form-actions">
        <a class="btn btn-secondary" href="<?= url($rp . '/cases') ?>?tab=incidents">Kanselahin</a>
        <button type="button" class="btn btn-primary" data-idl-review>Suriin bago isumite</button>
      </div>
    </div>

    <!-- ── 6 · Review ──────────────────────────────────────────────────── -->
    <div class="box" data-idl-review-panel hidden>
      <div class="section-head">
        <h6 style="margin:0">6 · Suriin ang detalye</h6>
        <span class="row-meta">Tingnan bago isumite</span>
      </div>

      <?php // Filled by the browser from the fields above, so it shows what
            // will actually be sent rather than a second copy that could
            // drift out of step with it. ?>
      <div class="kv-list" data-idl-summary></div>

      <?php // Same order here: back on the left, forward on the right. ?>
      <div class="form-actions">
        <button type="button" class="btn btn-secondary" data-idl-back>&larr; Bumalik at baguhin</button>
        <button type="submit" class="btn btn-primary">Isumite</button>
      </div>
    </div>

  </form>
</main>
