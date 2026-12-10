<?php
/**
 * Where the case was referred — shown above the Activity Timeline.
 *
 * Only for cases that were actually escalated, and only once they have
 * reached the stages where the referral is the live fact about the case:
 * Approving (the verdict awaiting confirmation), Disposed and Archived.
 *
 * Above the timeline on purpose. Once a case leaves the barangay, the first
 * question anybody opening it asks is which office has it — and burying that
 * under a month of history means reading the whole history to find out.
 *
 * The recorded field may hold several offices, and a contact after an
 * em dash. The offices are split out; the contact is shown to staff, who
 * need somebody to ring, and never appears in a report.
 */
$agency = trim((string) ($complaint['forwarded_agency'] ?? ''));

$escalated = $agency !== ''
    && (($complaint['pending_verdict'] ?? '') === 'Escalated'
        || ($complaint['sub_status'] ?? '') === 'Escalated'
        || ($complaint['disposition_type'] ?? '') === 'Escalate');

if (!$escalated || !in_array($complaint['phase'] ?? '', ['Approving', 'Disposed', 'Archived'], true)) {
    return;
}

[$officeLine, $contactLine] = array_pad(explode('—', $agency, 2), 2, '');
$offices  = array_filter(array_map('trim', explode(',', $officeLine)));
$contacts = array_filter(array_map('trim', explode(',', (string) $contactLine)));
?>
<section class="box case-agency">
  <div class="section-head">
    <h6 style="margin:0">Referred to city office</h6>
    <span class="tag tag-amber"><?= e($complaint['phase']) ?></span>
  </div>

  <div class="kv-list">
    <div class="kv">
      <span class="kv-k">Office</span>
      <span class="kv-v">
        <?php foreach ($offices as $o): ?>
          <span class="tag tag-outline" style="margin-right:6px"><?= e($o) ?></span>
        <?php endforeach; ?>
      </span>
    </div>

    <?php if ($contacts): ?>
      <div class="kv">
        <span class="kv-k">Contact</span>
        <span class="kv-v"><?= e(implode(', ', $contacts)) ?></span>
      </div>
    <?php endif; ?>

    <?php if (!empty($complaint['disposed_at'])): ?>
      <div class="kv">
        <span class="kv-k">Referred on</span>
        <span class="kv-v"><?= e(date('F j, Y', strtotime($complaint['disposed_at']))) ?></span>
      </div>
    <?php endif; ?>

    <div class="kv">
      <span class="kv-k">Status</span>
      <span class="kv-v">
        <?= ($complaint['phase'] ?? '') === 'Approving'
              ? 'Hinihintay ang pag-apruba bago ipadala.'
              : 'Naipadala na sa tanggapan ng lungsod.' ?>
      </span>
    </div>
  </div>

  <p class="row-note" style="margin:0">
    Naitala lamang kung saan ipinasa ang kaso. Hindi nakikita ng sistema ang
    naging aksyon ng tanggapan ng lungsod.
  </p>
</section>
