<?php
/**
 * The Barangay Complaint Form, filled in from the case.
 *
 * Standalone page (no app layout) so it prints as one clean A4 sheet; the
 * toolbar is hidden when printing. "Download PDF" is the browser's own
 * Save-as-PDF, which every browser in the barangay hall already has.
 *
 * Until a staff member approves it the sheet carries a DRAFT mark across the
 * page and the "Verified by" line stays empty — it must not be mistaken for
 * the official form.
 *
 * @var array $c  the case row
 * @var array $a  CaseAssessment::forCase()
 */
$f        = $a['fields'];
$approved = $a['status'] === 'approved';
$brgy     = Database::one("SELECT name, captain, hall_address FROM barangays WHERE id = ?",
                          [(int) $c['barangay_id']]) ?: ['name' => '', 'captain' => '', 'hall_address' => ''];
$dept     = $a['in_scope'] === null ? '' : ($a['in_scope'] ? ($c['category_name'] ?? '') : 'Outside barangay scope — refer to the City');
// Two stages of the same form: PENDING (filed, not yet checked by staff)
// and VALIDATED (staff approved it).
$invalid   = $a['status'] === 'invalidated';
$formTitle = $approved ? 'VALIDATED COMPLAINT FORM' : ($invalid ? 'INVALIDATED COMPLAINT FORM' : 'PENDING COMPLAINT FORM');
$v        = fn($k) => trim((string) ($f[$k] ?? '')) !== '' ? e($f[$k]) : '<span class="blank">&nbsp;</span>';
$dateTxt  = !empty($f['incident_date']) && strtotime($f['incident_date'])
            ? date('F j, Y', strtotime($f['incident_date'])) : '';
$timeTxt  = !empty($f['incident_time']) && strtotime($f['incident_time'])
            ? date('g:i A', strtotime($f['incident_time'])) : '';
$back     = Auth::role() === 'client' ? url('client/complaint/' . (int) $c['id'])
                                      : url(Auth::role() . '/case/' . (int) $c['id']) . '#assessment';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $approved ? 'Validated' : 'Pending' ?> Complaint Form <?= e($c['tracking_no']) ?></title>
<style>
  :root { --ink:#111; --line:#333; --muted:#555; }
  * { box-sizing:border-box; }
  body { margin:0; background:#e9ece9; color:var(--ink); font:13px/1.45 "Times New Roman", Georgia, serif; }
  .toolbar { position:sticky; top:0; z-index:5; display:flex; gap:8px; flex-wrap:wrap; align-items:center;
             padding:10px 16px; background:#0f3d2a; color:#fff; font:14px system-ui, sans-serif; }
  .toolbar a, .toolbar button { min-height:40px; padding:8px 14px; border-radius:6px; border:1px solid #fff;
             background:transparent; color:#fff; text-decoration:none; font:inherit; cursor:pointer; }
  .toolbar .primary { background:#fff; color:#0f3d2a; font-weight:600; }
  .toolbar .state { margin-left:auto; padding:4px 10px; border-radius:999px; font-weight:600;
             background:<?= $approved ? '#16a34a' : '#d97706' ?>; }
  .sheet { position:relative; width:210mm; max-width:100%; min-height:297mm; margin:16px auto; padding:16mm 16mm 14mm;
           background:#fff; box-shadow:0 2px 12px rgba(0,0,0,.15); overflow:hidden; }
  .draft-mark { position:absolute; inset:0; display:flex; align-items:center; justify-content:center; pointer-events:none;
           font:700 120px/1 system-ui, sans-serif; color:rgba(217,119,6,.13); transform:rotate(-30deg); letter-spacing:.1em; }
  .head { display:grid; grid-template-columns:70px 1fr 70px; align-items:center; text-align:center; gap:8px; }
  .head img { width:70px; height:70px; object-fit:contain; }
  .head p { margin:0; }
  .head .brgy { font-weight:700; font-size:15px; text-transform:uppercase; }
  .office { margin-top:4px; font-weight:700; letter-spacing:.04em; }
  hr.double { border:0; border-top:3px double var(--line); margin:10px 0 12px; }
  h1 { margin:0 0 4px; text-align:center; font-size:18px; letter-spacing:.08em; }
  .meta { display:flex; justify-content:space-between; flex-wrap:wrap; gap:6px; margin-bottom:10px; }
  table { width:100%; border-collapse:collapse; margin-bottom:10px; }
  th, td { border:1px solid var(--line); padding:5px 7px; text-align:left; vertical-align:top; }
  th { width:30%; background:#f3f4f3; font-weight:600; }
  .pending-note { margin:0 0 10px; padding:8px 10px; border:1px dashed #d97706; background:#fffbeb; font-size:12.5px; text-align:center; }
  @media print { .pending-note { background:none; } }
  .sec { margin:12px 0 4px; font-weight:700; text-transform:uppercase; font-size:12px; letter-spacing:.06em; }
  .box { border:1px solid var(--line); padding:8px 10px; min-height:110px; white-space:pre-wrap; }
  .blank { display:inline-block; min-width:120px; }
  .sigs { display:grid; grid-template-columns:repeat(3, 1fr); gap:18px; margin-top:28px; text-align:center; }
  .sig .line { border-top:1px solid var(--ink); padding-top:3px; font-weight:600; min-height:20px; }
  .sig small { display:block; color:var(--muted); }
  .foot { margin-top:16px; font-size:10.5px; color:var(--muted); text-align:center; }
  @media (max-width:640px) {
    .sheet { padding:16px 12px; min-height:0; }
    .sigs { grid-template-columns:1fr; }
    .draft-mark { font-size:64px; }
  }
  @page { size:A4; margin:0; }
  @media print {
    body { background:#fff; }
    .toolbar { display:none; }
    .sheet { margin:0; box-shadow:none; width:auto; min-height:0; }
  }
</style>
</head>
<body>
  <div class="toolbar">
    <a href="<?= e($back) ?>">&larr; Back</a>
    <button type="button" class="primary" onclick="window.print()">Download PDF / Print</button>
    <span class="state"><?= $approved ? 'Validated by the barangay' : 'PENDING — not yet validated' ?></span>
  </div>

  <div class="sheet" translate="no">
    <?php if ($invalid): ?><div class="draft-mark" style="color:rgba(220,38,38,.13)">INVALID</div>
    <?php elseif (!$approved): ?><div class="draft-mark">PENDING</div><?php endif; ?>

    <div class="head">
      <img src="<?= asset('images/dasmarinas-seal.png') ?>" alt="">
      <div>
        <p>Republic of the Philippines</p>
        <p>Province of Cavite</p>
        <p>City of Dasmariñas</p>
        <p class="brgy">Barangay <?= e($brgy['name']) ?></p>
        <?php if (!empty($brgy['hall_address'])): ?><p><small><?= e($brgy['hall_address']) ?></small></p><?php endif; ?>
        <p class="office">OFFICE OF THE PUNONG BARANGAY</p>
      </div>
      <img src="<?= asset('images/barcom-logo-96.png') ?>" alt="">
    </div>
    <hr class="double">

    <h1><?= $formTitle ?></h1>
    <?php if ($invalid): ?>
      <p class="pending-note" style="border-color:#dc2626;background:#fef2f2">Invalidated by the barangay.
        Reason: <?= e($a['invalid_reason'] ?? '') ?></p>
    <?php elseif (!$approved): ?>
      <p class="pending-note">Please print this form, sign it, and submit it at the Barangay Hall.
        Barangay staff will check it and issue the validated complaint form.</p>
    <?php endif; ?>
    <div class="meta">
      <span><strong>Case No.:</strong> <?= e($c['tracking_no']) ?></span>
      <span><strong>Date filed:</strong> <?= e(date('F j, Y', strtotime($c['created_at']))) ?></span>
    </div>

    <div class="sec">I. Parties</div>
    <table>
      <tr><th>Complainant</th><td><?= $v('complainant_name') ?></td></tr>
      <tr><th>Address</th><td><?= $v('complainant_address') ?></td></tr>
      <tr><th>Contact no.</th><td><?= $v('complainant_contact') ?></td></tr>
      <tr><th>Respondent</th><td><?= $v('respondent_name') ?></td></tr>
      <tr><th>Respondent address</th><td><?= $v('respondent_address') ?></td></tr>
      <tr><th>Witnesses</th><td><?= $v('witnesses') ?></td></tr>
    </table>

    <div class="sec">II. Incident</div>
    <table>
      <tr><th>Date</th><td><?= $dateTxt !== '' ? e($dateTxt) : '<span class="blank">&nbsp;</span>' ?></td></tr>
      <tr><th>Time</th><td><?= $timeTxt !== '' ? e($timeTxt) : '<span class="blank">&nbsp;</span>' ?></td></tr>
      <tr><th>Place</th><td><?= $v('incident_location') ?></td></tr>
    </table>

    <div class="sec">III. Statement of facts</div>
    <div class="box"><?= e($f['statement'] ?? '') ?></div>

    <div class="sec">IV. Relief sought</div>
    <div class="box" style="min-height:50px"><?= e($f['relief_sought'] ?? '') ?></div>

    <div class="sec">V. For barangay use — case assessment</div>
    <table>
      <tr><th>Department</th><td><?= e($dept) ?></td></tr>
      <tr><th>Case classification</th><td><?= e($a['class'] ?? '') ?></td></tr>
      <tr><th>Priority / severity</th><td><?= e($a['severity'] ?? '') ?></td></tr>
      <tr><th>Recommended office</th><td><?= e($a['office'] ?? '') ?></td></tr>
    </table>

    <div class="sigs">
      <div class="sig">
        <div class="line"><?= e($f['complainant_name'] ?? '') ?></div>
        <small>Signature over printed name of complainant</small>
      </div>
      <div class="sig">
        <div class="line"><?= $approved && $a['approver'] ? e($a['approver']['name']) : '' ?></div>
        <small><?= $approved ? 'Validated by' : 'Received / validated by (barangay staff)' ?><?= $approved && !empty($a['approver']['position']) ? ' · ' . e($a['approver']['position']) : '' ?></small>
        <small><?= $approved && $a['approved_at'] ? e(date('F j, Y', strtotime($a['approved_at']))) : 'Date' ?></small>
      </div>
      <div class="sig">
        <div class="line"><?= e($brgy['captain'] ?? '') ?></div>
        <small>Punong Barangay</small>
      </div>
    </div>

    <p class="foot">
      <?= $approved
        ? 'Validated complaint form — checked and approved by barangay staff through BARCOM.'
        : 'PENDING complaint form generated by BARCOM. Not yet validated — submit it at the Barangay Hall for validation.' ?>
    </p>
  </div>
</body>
</html>
