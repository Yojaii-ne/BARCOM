<?php
/**
 * One scheduled hearing, in full.
 *
 * Shared by staff and the resident: everything here is what the people
 * attending need to know, so there is nothing to hold back from the person
 * expected to turn up.
 */
$rp = $routePrefix;
$canRequestReschedule = $canRequestReschedule ?? false;
$rows = [
  ['Type of meeting',      $appt['meeting_type']],
  // The typed names lead: they are what was actually asked for, and there
  // may be several. The matched account only adds a position.
  ['Requested Brgy. official',
      $appt['official_names']
        ?: ($appt['official_name']
            ? $appt['official_name'] . ($appt['official_position'] ? ' — ' . $appt['official_position'] : '')
            : '—')],
  ['Complainant',          $appt['complainant_side'] ?: '—'],
  ['Respondent',           $appt['respondent_side'] ?: '—'],
  ['Witness',              $appt['witnesses'] ?: '—'],
  ['Date of appointment',  date('F j, Y', strtotime($appt['scheduled_date']))],
  ['Time of appointment',  date('g:i A', strtotime($appt['scheduled_time']))],
  ['Place of meeting',     $appt['venue'] ?: '—'],
];
?>
<main class="page" style="max-width:820px;gap:18px">

  <a class="btn btn-ghost" style="align-self:flex-start;min-height:44px" href="<?= e($backUrl) ?>">
    ← Bumalik sa kaso
  </a>

  <div>
    <span style="font-family:ui-monospace,monospace;font-size:12.5px;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
      <?= e($appt['tracking_no']) ?>
    </span>
    <h2 style="margin:6px 0 8px;font-size:clamp(24px,5vw,32px);letter-spacing:-0.02em">
      Upcoming appointment
    </h2>
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
      <span class="tag tag-accent" style="font-size:12px;padding:5px 12px"><?= e($appt['meeting_type']) ?></span>
      <span class="tag tag-outline" style="font-size:12px;padding:5px 12px"><?= e($appt['status']) ?></span>
      <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
        Itinakda ni <?= e($appt['scheduled_by_name'] ?: 'barangay staff') ?>
        <?= $appt['scheduled_by_position'] ? ' (' . e($appt['scheduled_by_position']) . ')' : '' ?>
      </span>
    </div>
  </div>

  <div class="box">
    <h6 style="margin:0">Detalye ng pagdinig</h6>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px">
      <?php foreach ($rows as [$label, $value]): ?>
        <div style="display:flex;flex-direction:column;gap:2px">
          <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
            <?= e($label) ?>
          </span>
          <span style="font-size:14.5px;white-space:pre-wrap"><?= e($value) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if (!empty($appt['reschedule_note'])): ?>
    <div class="box box-accent">
      <h6 style="margin:0">
        <?= $appt['status'] === 'Reschedule Requested'
              ? 'Hiniling na palitan ang petsa' : 'Tala sa pagbabago ng schedule' ?>
      </h6>
      <p class="row-note" style="margin:0"><?= e($appt['reschedule_note']) ?></p>
      <?php if ($appt['status'] === 'Reschedule Requested'): ?>
        <!--
          Said plainly, because the risk here is a resident who reads "requested"
          as "granted" and does not turn up to a hearing that is still going
          ahead — with the other party sitting there waiting for them.
        -->
        <p class="row-note" style="margin:0">
          Nananatili pa rin ang <strong><?= e(date('F j, Y', strtotime($appt['scheduled_date']))) ?>,
          <?= e(date('g:i A', strtotime($appt['scheduled_time']))) ?></strong>
          hangga't wala pang pasya ang barangay. Dumalo po kayo kung hindi pa ito napapalitan.
        </p>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($rp === 'client' && !empty($canRequestReschedule)): ?>
    <div class="box">
      <div style="display:flex;flex-direction:column;gap:3px">
        <h6 style="margin:0">Hindi kayo makakadalo sa petsang ito?</h6>
        <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent);text-wrap:pretty">
          Maaari kayong humiling ng ibang petsa. Hiling po ito — susuriin ito ng
          barangay, at hindi mababago ang schedule hangga't wala pang pasya.
        </span>
      </div>
      <div>
        <button type="button" class="btn btn-secondary" style="min-height:48px"
                data-dialog-open="resched">Humiling ng ibang petsa</button>
      </div>
    </div>

    <div class="dialog-backdrop" style="z-index:95" hidden data-dialog="resched">
      <div class="dialog" style="animation:barcomRise 0.16s ease-out">
        <form method="post" action="<?= url('client/appointment/reschedule') ?>">
          <?= csrfField() ?>
          <input type="hidden" name="appointment_id" value="<?= e($appt['id']) ?>">

          <div class="wizard-step-stack" style="gap:16px" data-stage="form">
            <span class="dialog-title">Humiling ng ibang petsa</span>
            <p class="dialog-body" style="margin:0">
              Ipaliwanag po kung bakit hindi kayo makakadalo. Mananatili ang
              kasalukuyang petsa hangga't hindi pa ito napagpapasyahan.
            </p>
            <div class="field">
              <label for="note-resched">Dahilan</label>
              <textarea class="input" style="min-height:96px" id="note-resched" name="note" required
                        placeholder="Halimbawa: may lakad po ako sa trabaho sa araw na iyon."></textarea>
            </div>
            <div class="dialog-actions" style="display:flex;gap:10px">
              <button type="button" class="btn btn-secondary"
                      style="min-height:48px;flex:1;justify-content:center" data-dialog-close>Bumalik</button>
              <button type="button" class="btn btn-primary"
                      style="min-height:48px;flex:1;justify-content:center" data-to-confirm>Ituloy</button>
            </div>
          </div>

          <div class="wizard-step-stack" style="gap:16px" data-stage="confirm" hidden>
            <span class="dialog-title">Ipadala ang hiling na ibang petsa?</span>
            <div style="background:var(--color-surface);padding:14px;display:flex;flex-direction:column;gap:2px">
              <span class="echo-label">Dahilan</span>
              <span class="echo-value" style="font-family:var(--font-body);font-weight:400;text-wrap:pretty"
                    data-echo-for="note-resched">—</span>
            </div>
            <div class="dialog-actions" style="display:flex;gap:10px">
              <button type="button" class="btn btn-secondary"
                      style="min-height:50px;flex:1;justify-content:center;font-size:15px"
                      data-back-form>No</button>
              <button type="submit" class="btn btn-primary"
                      style="min-height:50px;flex:1;justify-content:center;font-size:15px">Yes</button>
            </div>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>

</main>
