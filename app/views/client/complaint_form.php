<?php
$u = Auth::user();

// Present when reopened through Edit: the wizard prefills and updates the
// existing case instead of filing a new one.
$editing = $editing ?? null;
$existingFiles = $existingFiles ?? [];
$val = function (string $key, $fallback = '') use ($editing) {
    if ($editing && $editing[$key] !== null && $editing[$key] !== '') return $editing[$key];
    return Session::old($key, $fallback);
};
$contactRows = [
  ['NAME',          trim($u['first_name'] . ' ' . ($u['middle_name'] ? mb_substr($u['middle_name'],0,1) . '. ' : '') . $u['last_name'])],
  ['EMAIL',         $u['email']],
  ['MOBILE NUMBER', $primaryContact ?: '—'],
  ['HOME ADDRESS',  $u['address'] ?: '—'],
  ['BARANGAY',      $ownBarangay ? 'Barangay ' . $ownBarangay : '—'],
];
$steps = ['Describe','Details','Evidence','Contact','Review'];
?>
<main class="page page-narrow" style="max-width:760px;gap:18px">

  <!--
    One form, stepped in the browser. A server round-trip per step would drop
    the files the resident already chose, since a file input cannot be
    repopulated for security reasons — so the wizard is client-side and the
    whole thing posts once at the end.
  -->
  <!--
    novalidate is deliberate. Fields in a hidden step cannot be focused, so
    the browser's own validation refuses the submit and reports nothing the
    resident can see — a dead Submit button with no explanation. With it off,
    barcom.js validates each step on Continue and, on Submit, jumps back to
    whichever step holds the problem and shows the message there.

    The server re-validates everything regardless; this only affects where
    the resident is told.
  -->
  <form method="post" action="<?= url('client/complaint/store') ?>"
        enctype="multipart/form-data" id="complaint-wizard" novalidate
        style="display:flex;flex-direction:column;gap:18px">
    <?= csrfField() ?>
    <?php if ($editing): ?>
      <input type="hidden" name="edit_id" value="<?= e($editing['id']) ?>">
    <?php endif; ?>

    <div style="display:flex;align-items:center;gap:10px">
      <a class="btn btn-ghost" style="min-height:44px" href="<?= url('client/home') ?>">← Back</a>
      <span style="font-size:11px;letter-spacing:0.1em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent);margin-left:auto">
        Step <span data-step-number>1</span> of 5
      </span>
    </div>

    <!-- The rail: a bar per step, filled once reached. -->
    <div style="display:grid;grid-template-columns:repeat(5,1fr);gap:3px">
      <?php foreach ($steps as $i => $label): ?>
        <div style="display:flex;flex-direction:column;gap:6px" data-rail="<?= $i + 1 ?>">
          <div style="height:4px;background:var(--color-divider)" data-rail-bar></div>
          <span style="font-size:9.5px;letter-spacing:0.06em;text-transform:uppercase;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:color-mix(in srgb,var(--color-text) 55%,transparent)"
                data-rail-label><?= e($label) ?></span>
        </div>
      <?php endforeach; ?>
    </div>

    <h2 style="margin:0;font-size:clamp(24px,5.5vw,32px);letter-spacing:-0.02em" data-step-title>
      Describe your complaint
    </h2>

    <!-- ── 1 · Describe ── -->
    <section data-step="1" class="wizard-step wizard-step-stack">
      <div class="field">
        <label for="narration">Describe your complaint</label>
        <textarea class="input" style="min-height:170px;font-size:15px;line-height:1.5"
                  id="narration" name="narration" required
                  data-live-category="<?= url('client/complaint/preview') ?>"
                  placeholder="Isalaysay ang nangyari — kailan, saan, sino ang kasangkot, at ano ang hinihiling ninyong aksyon."><?= e($val('narration')) ?></textarea>
      </div>
      <p style="margin:0;font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
        Sa sarili ninyong salita. Walang tamang haba — ang mahalaga ay malinaw.
      </p>

      <!-- Advisory only. The stored category is decided server-side at submit. -->
      <div style="border:2px solid var(--color-divider);padding:14px;display:flex;flex-direction:column;gap:10px">
        <span style="font-size:11px;letter-spacing:0.1em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
          Auto-categorization
        </span>
        <span style="font-size:13px;color:color-mix(in srgb,var(--color-text) 60%,transparent)" data-cat-idle>
          Magsimulang mag-type — awtomatikong hahanapin ng sistema ang tamang kategorya at departamento.
        </span>
        <div class="wizard-step-stack" data-cat-result hidden>
          <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
            <span class="tag tag-accent" style="font-size:12px;padding:6px 12px" data-cat-name></span>
          </div>
          <span style="font-size:13px">Ipapasa sa <strong data-cat-dept></strong>.</span>
          <span style="font-size:13px"><?= e(t('Case type')) ?>:
            <strong data-cat-type></strong><span data-cat-type-none><?= e(t('To be set by barangay staff')) ?></span></span>
          <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent);text-wrap:pretty">
            Maaaring baguhin pa ng barangay staff ang kategorya matapos ang verification ng inyong reklamo.
          </span>
        </div>
      </div>
    </section>

    <!-- ── 2 · Details ── -->
    <section data-step="2" class="wizard-step wizard-step-grid" hidden>
      <div class="field" style="grid-column:1 / -1">
        <label for="barangay_id">Which barangay is this complaint about?</label>
        <select class="input" style="min-height:46px" id="barangay_id" name="barangay_id" required>
          <?php foreach ($barangays as $b): ?>
            <?php $selectedBrgy = $editing ? (int) $editing['barangay_id'] : (int) $u['barangay_id']; ?>
            <option value="<?= e($b['id']) ?>" <?= $selectedBrgy === (int) $b['id'] ? 'selected' : '' ?>>
              Barangay <?= e($b['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <span style="display:block;font-size:12px;margin-top:5px;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
          Kung sa ibang barangay nakatira ang respondent, piliin ang barangay niya.
        </span>
      </div>
      <div class="field">
        <label for="incident_date">Date of incident (optional)</label>
        <input class="input" style="min-height:46px" type="date" id="incident_date" name="incident_date" value="<?= e($val('incident_date')) ?>">
      </div>
      <div class="field">
        <label for="incident_time">Time of incident (optional)</label>
        <input class="input" style="min-height:46px" type="time" id="incident_time" name="incident_time" value="<?= e($val('incident_time')) ?>">
      </div>
      <?php // The location, with OpenStreetMap coordinates where the typed
            // place can be found. Optional by design: a complaint is never
            // blocked because a street could not be matched. ?>
      <?php
        $locValue = $val('incident_location');
        $locLat   = $val('incident_lat');
        $locLng   = $val('incident_lng');
        include VIEW_PATH . '/partials/location_picker.php';
      ?>
      <!--
        Involved persons. Not "respondent": at the point of filing, a resident
        naming someone does not yet know what part that person played, and
        asking them to decide invites a wrong label on a real name. The
        checkboxes let them say what they actually know, and none is required.
      -->
      <div class="field" style="grid-column:1 / -1">
        <label>Involved person (optional)</label>
        <span style="display:block;font-size:12.5px;margin:-2px 0 10px;color:color-mix(in srgb,var(--color-text) 62%,transparent);text-wrap:pretty">
          Maaari kayong magdagdag ng higit sa isa. Kung hindi ninyo alam ang
          buong pangalan, isulat ang alam ninyo.
        </span>

        <div data-repeat="involved" data-repeat-max="10"
             style="display:flex;flex-direction:column;gap:12px">
          <div data-repeat-row
               style="border:1px solid var(--color-divider);padding:12px;display:flex;flex-direction:column;gap:10px">
            <div style="display:flex;gap:8px;align-items:center">
              <span class="page-kicker" style="margin:0">
                Tao <span data-repeat-index>1</span>
              </span>
              <button type="button" class="btn btn-ghost"
                      style="min-height:34px;font-size:12px;margin-left:auto"
                      data-repeat-remove>Alisin</button>
            </div>

            <input class="input" style="min-height:46px" type="text"
                   name="involved_name[0]" data-repeat-name="involved_name[{i}]"
                   value="<?= e($val('respondent_name')) ?>"
                   placeholder="Pangalan ng taong sangkot">

            <div style="display:flex;flex-wrap:wrap;gap:14px">
              <?php foreach ([
                'respondent'  => 'Respondent / person of interest',
                'complainant' => 'Complainant / ang biktima',
                'witness'     => 'Witness',
              ] as $role => $label): ?>
                <label class="checkbox">
                  <input type="checkbox" value="1"
                         name="involved_role_<?= e($role) ?>[0]"
                         data-repeat-name="involved_role_<?= e($role) ?>[{i}]">
                  <span><?= e($label) ?></span>
                </label>
              <?php endforeach; ?>
            </div>

            <textarea class="input" name="involved_note[0]"
                      data-repeat-name="involved_note[{i}]" style="min-height:64px"
                      placeholder="Opsyonal: kaugnayan ninyo sa kanya, address, o paglalarawan"></textarea>
          </div>
        </div>

        <div style="margin-top:10px">
          <button type="button" class="btn btn-secondary" style="min-height:44px"
                  data-repeat-add="involved">+ Magdagdag ng taong sangkot</button>
        </div>
      </div>
    </section>

    <!-- ── 3 · Evidence ── -->
    <section data-step="3" class="wizard-step wizard-step-stack" hidden>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px">
        <!--
          Two entry points into the same list. capture="environment" asks a
          phone for the rear camera; on a desktop it falls back to the normal
          file picker, which is the sensible thing for it to do.
        -->
        <!--
          Take a photo opens the camera in the page. The file input behind it
          is the fallback: if getUserMedia is unavailable or the resident
          refuses permission, clicking still opens the device camera or picker
          rather than doing nothing.
        -->
        <label class="btn btn-primary"
               style="min-height:90px;flex-direction:column;align-items:flex-start;justify-content:flex-end;padding:14px;cursor:pointer"
               data-camera-tile>
          <span style="font-size:10px;letter-spacing:0.1em;text-transform:uppercase;opacity:0.85">Camera</span>
          <span style="font-size:16px">Take a photo</span>
          <input type="file" hidden accept="image/*" capture="environment" multiple
                 data-evidence-input data-camera-fallback>
        </label>
        <label class="btn btn-secondary"
               style="min-height:90px;flex-direction:column;align-items:flex-start;justify-content:flex-end;padding:14px;cursor:pointer">
          <span style="font-size:10px;letter-spacing:0.1em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">Upload</span>
          <span style="font-size:16px">Choose file</span>
          <input type="file" hidden accept="image/jpeg,image/png,image/webp,application/pdf" multiple data-evidence-input>
        </label>
      </div>

      <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
        JPG, PNG o PDF. Hanggang 8 MB kada file. Opsyonal ang ebidensya pero malaking tulong ito sa pagsusuri.
      </span>

      <!-- The real input that posts. Its list is rebuilt whenever a file is
           added or removed, so removing one genuinely un-attaches it. -->
      <input type="file" name="evidence[]" multiple hidden data-evidence-store>

      <?php if ($existingFiles): ?>
        <div style="display:flex;flex-direction:column;gap:8px">
          <span style="font-size:11px;letter-spacing:0.1em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
            Nakalagay na
          </span>
          <div class="evidence-list">
            <?php foreach ($existingFiles as $ef): ?>
              <div style="aspect-ratio:4 / 3;border:1px solid var(--color-divider);background:var(--color-surface);display:grid;place-items:center;overflow:hidden;position:relative">
                <?php if (str_starts_with((string) $ef['mime_type'], 'image/')): ?>
                  <img src="<?= asset('uploads/' . $ef['file_path']) ?>" alt="<?= e($ef['file_name']) ?>"
                       style="width:100%;height:100%;object-fit:cover;filter:grayscale(1)">
                <?php else: ?>
                  <span style="font-family:ui-monospace,monospace;font-size:10px;background:var(--color-bg);padding:4px 7px">PDF</span>
                <?php endif; ?>
                <span style="position:absolute;left:0;right:0;bottom:0;background:var(--color-bg);font-family:ui-monospace,monospace;font-size:10px;padding:4px 6px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e($ef['file_name']) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <div class="evidence-list" data-evidence-list hidden></div>
      <p style="margin:0;font-size:12.5px;color:var(--color-accent-700)" data-evidence-error hidden></p>
    </section>

    <!-- ── 4 · Contact ── -->
    <section data-step="4" class="wizard-step wizard-step-stack" hidden>
      <div style="background:var(--color-surface);padding:16px;display:flex;flex-direction:column;gap:12px">
        <div style="display:flex;align-items:baseline;justify-content:space-between;gap:10px">
          <span style="font-size:11px;letter-spacing:0.1em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
            From your profile
          </span>
          <!-- ?from carries the way back, so Settings can offer a return link. -->
          <a class="btn btn-ghost" style="min-height:40px" data-leave-to-settings
             href="<?= url('client/settings') ?>?from=complaint<?= $editing ? '&edit=' . (int) $editing['id'] : '' ?>">Edit in Settings →</a>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">
          <?php foreach ($contactRows as [$k, $v]): ?>
            <div style="display:flex;flex-direction:column;gap:2px;padding-bottom:8px;border-bottom:1px solid var(--color-divider)">
              <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)"><?= e($k) ?></span>
              <span style="font-size:14.5px"><?= e($v) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <label style="display:flex;gap:12px;align-items:flex-start;border:2px solid var(--color-divider);padding:14px;cursor:pointer">
        <input type="checkbox" style="margin-top:2px" name="is_anonymous" value="1"
                 <?= ($editing && $editing['is_anonymous']) ? 'checked' : '' ?> data-anon-toggle>
        <span style="display:flex;flex-direction:column;gap:4px">
          <span style="font-family:var(--font-heading);font-weight:800;font-size:15px">File anonymously</span>
          <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent)">
            Hindi ipapakita ang pangalan ninyo sa respondent. Kailangan pa rin kayong magpa-schedule sa barangay para sa verification.
          </span>
        </span>
      </label>

      <div class="anon-note" data-anon-note hidden>
        <span style="font-size:11px;letter-spacing:0.1em;text-transform:uppercase;color:var(--color-accent-700)">Anonymous filing</span>
        <span style="font-size:13.5px">
          Your complaint will show as <strong>Anonymous Complainant</strong>. Ang barangay staff lamang
          ang makakakita ng inyong contact para sa appointment.
        </span>
      </div>
    </section>

    <!-- ── 5 · Review ── -->
    <section data-step="5" class="wizard-step wizard-step-rows" hidden>
      <?php
        $review = [
          ['CATEGORY (AUTO)',       'data-review-category', 'To be set by barangay staff'],
          ['NARRATION',             'data-review-narration', '—'],
          ['COMPLAINT ABOUT',       'data-review-barangay',  '—'],
          ['DATE &amp; TIME OF INCIDENT', 'data-review-when', 'Not specified'],
          ['INCIDENT LOCATION',     'data-review-location',  '—'],
          ['INVOLVED PERSON',       'data-review-respondent','None given'],
          ['EVIDENCE',              'data-review-evidence',  'None attached'],
          ['FILED AS',              'data-review-filedas',   e(trim($u['first_name'] . ' ' . $u['last_name']))],
        ];
      ?>
      <?php foreach ($review as [$label, $attr, $default]): ?>
        <div style="background:var(--color-bg);padding:14px 2px;display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:6px">
          <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)"><?= $label ?></span>
          <span style="font-size:14.5px;text-wrap:pretty" <?= $attr ?>><?= $default ?></span>
        </div>
      <?php endforeach; ?>
    </section>

    <div style="display:flex;gap:10px;margin-top:4px">
      <button type="button" class="btn btn-secondary"
              style="min-height:50px;flex:1;justify-content:center" data-wizard-prev hidden>Previous</button>
      <button type="button" class="btn btn-primary"
              style="min-height:50px;flex:2;justify-content:center;font-size:15px" data-wizard-next>Continue</button>
      <button type="submit" class="btn btn-primary"
              style="min-height:50px;flex:2;justify-content:center;font-size:15px" data-wizard-submit hidden>
        <?= $editing ? 'Resubmit Complaint' : 'Submit Complaint' ?>
      </button>
    </div>

    <!-- Camera viewfinder. Hidden until Take a photo is pressed. -->
    <div class="dialog-backdrop" style="z-index:96" hidden data-camera-modal>
      <div class="dialog" style="max-width:560px;animation:barcomRise 0.16s ease-out">
        <div class="wizard-step-stack" style="gap:14px">
          <span class="dialog-title">Take a photo</span>
          <div style="background:var(--color-neutral-900);aspect-ratio:4 / 3;display:grid;place-items:center;overflow:hidden">
            <video data-camera-video autoplay playsinline muted
                   style="width:100%;height:100%;object-fit:cover"></video>
          </div>
          <p style="margin:0;font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)"
             data-camera-status>Hinihintay ang pahintulot sa camera…</p>
          <div style="display:flex;gap:10px">
            <button type="button" class="btn btn-secondary"
                    style="min-height:48px;flex:1;justify-content:center" data-camera-cancel>Kanselahin</button>
            <button type="button" class="btn btn-primary"
                    style="min-height:48px;flex:1;justify-content:center" data-camera-shoot disabled>Kunan</button>
          </div>
        </div>
      </div>
    </div>

    <noscript>
      <p style="margin:0;font-size:12.5px;color:var(--color-accent-700)">
        Naka-off ang JavaScript, kaya lahat ng hakbang ay nakikita nang sabay-sabay.
        Punan ang mga kailangan at pindutin ang Submit Complaint.
      </p>
    </noscript>
  </form>
</main>
