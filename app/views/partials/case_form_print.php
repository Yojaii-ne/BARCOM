<?php
/**
 * A generated case form — Proceeding Sheet, Monitoring Sheet, Escalation
 * Form or Resolution Form — filled with exactly what was submitted.
 *
 * Standalone page so it prints as a clean A4 sheet. Watermarked DRAFT and
 * without a "Verified by" name until an authorised staff member approves it.
 *
 * @var array $f  CaseForms::find()
 * @var array $c  the case row
 */
$d        = $f['data'];
$approved = $f['status'] === 'approved';
$title    = CaseForms::KINDS[$f['kind']] ?? 'Case Form';
$brgy     = Database::one("SELECT name, captain, hall_address FROM barangays WHERE id = ?",
                          [(int) $c['barangay_id']]) ?: ['name' => '', 'captain' => '', 'hall_address' => ''];
$parties  = Database::all(
    "SELECT r.role, GROUP_CONCAT(DISTINCT p.full_name ORDER BY p.full_name SEPARATOR ', ') AS names
       FROM case_person_roles r JOIN case_persons p ON p.id = r.person_id
      WHERE r.complaint_id = ? GROUP BY r.role", [(int) $c['id']]);
$party    = array_column($parties, 'names', 'role');
$val      = fn($v) => trim((string) $v) !== '' ? e($v) : '<span class="blank">&nbsp;</span>';
$date     = fn($v) => !empty($v) && strtotime($v) ? date('F j, Y', strtotime($v)) : '';
$time     = fn($v) => !empty($v) && strtotime($v) ? date('g:i A', strtotime($v)) : '';
$isLupon  = in_array($f['kind'], ['proceeding', 'monitoring'], true);
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> <?= e($c['tracking_no']) ?></title>
<style>
  * { box-sizing:border-box; }
  body { margin:0; background:#e9ece9; color:#111; font:13px/1.45 "Times New Roman", Georgia, serif; }
  .toolbar { position:sticky; top:0; z-index:5; display:flex; gap:8px; flex-wrap:wrap; align-items:center;
             padding:10px 16px; background:#0f3d2a; color:#fff; font:14px system-ui, sans-serif; }
  .toolbar a, .toolbar button { min-height:40px; padding:8px 14px; border-radius:6px; border:1px solid #fff;
             background:transparent; color:#fff; text-decoration:none; font:inherit; cursor:pointer; }
  .toolbar .primary { background:#fff; color:#0f3d2a; font-weight:600; }
  .toolbar .state { margin-left:auto; padding:4px 10px; border-radius:999px; font-weight:600;
             background:<?= $approved ? '#16a34a' : '#d97706' ?>; }
  .sheet { position:relative; width:210mm; max-width:100%; min-height:297mm; margin:16px auto; padding:16mm;
           background:#fff; box-shadow:0 2px 12px rgba(0,0,0,.15); overflow:hidden; }
  .draft-mark { position:absolute; inset:0; display:flex; align-items:center; justify-content:center; pointer-events:none;
           font:700 120px/1 system-ui, sans-serif; color:rgba(217,119,6,.13); transform:rotate(-30deg); letter-spacing:.1em; }
  .head { display:grid; grid-template-columns:70px 1fr 70px; align-items:center; text-align:center; gap:8px; }
  .head img { width:70px; height:70px; object-fit:contain; }
  .head p { margin:0; }
  .brgy { font-weight:700; font-size:15px; text-transform:uppercase; }
  .office { margin-top:4px; font-weight:700; letter-spacing:.04em; }
  hr.double { border:0; border-top:3px double #333; margin:10px 0 12px; }
  h1 { margin:0 0 4px; text-align:center; font-size:18px; letter-spacing:.08em; text-transform:uppercase; }
  .meta { display:flex; justify-content:space-between; flex-wrap:wrap; gap:6px; margin-bottom:10px; }
  table { width:100%; border-collapse:collapse; margin-bottom:10px; }
  th, td { border:1px solid #333; padding:5px 7px; text-align:left; vertical-align:top; }
  th { width:32%; background:#f3f4f3; font-weight:600; }
  .sec { margin:12px 0 4px; font-weight:700; text-transform:uppercase; font-size:12px; letter-spacing:.06em; }
  .box { border:1px solid #333; padding:8px 10px; min-height:70px; white-space:pre-wrap; }
  .blank { display:inline-block; min-width:120px; }
  .sigs { display:grid; grid-template-columns:repeat(3, 1fr); gap:18px; margin-top:28px; text-align:center; }
  .sig .line { border-top:1px solid #111; padding-top:3px; font-weight:600; min-height:20px; }
  .sig small { display:block; color:#555; }
  .foot { margin-top:16px; font-size:10.5px; color:#555; text-align:center; }
  @media (max-width:640px) { .sheet { padding:16px 12px; min-height:0; } .sigs { grid-template-columns:1fr; } .draft-mark { font-size:64px; } }
  @page { size:A4; margin:0; }
  @media print { body { background:#fff; } .toolbar { display:none; } .sheet { margin:0; box-shadow:none; width:auto; min-height:0; } }
</style>
</head>
<body>
  <div class="toolbar">
    <a href="<?= url(Auth::role() . '/case/' . (int) $c['id']) ?>#case-forms">&larr; Back</a>
    <button type="button" class="primary" onclick="window.print()">Download PDF / Print</button>
    <span class="state"><?= $approved ? 'Approved' : 'DRAFT — not yet approved' ?></span>
  </div>

  <div class="sheet" translate="no">
    <?php if (!$approved): ?><div class="draft-mark">DRAFT</div><?php endif; ?>

    <div class="head">
      <img src="<?= asset('images/dasmarinas-seal.png') ?>" alt="">
      <div>
        <p>Republic of the Philippines</p>
        <p>Province of Cavite</p>
        <p>City of Dasmariñas</p>
        <p class="brgy">Barangay <?= e($brgy['name']) ?></p>
        <?php if (!empty($brgy['hall_address'])): ?><p><small><?= e($brgy['hall_address']) ?></small></p><?php endif; ?>
        <p class="office"><?= $isLupon ? 'OFFICE OF THE LUPONG TAGAPAMAYAPA' : 'OFFICE OF THE PUNONG BARANGAY' ?></p>
      </div>
      <img src="<?= asset('images/barcom-logo-96.png') ?>" alt="">
    </div>
    <hr class="double">

    <h1><?= e($title) ?></h1>
    <div class="meta">
      <span><strong>Case No.:</strong> <?= e($c['tracking_no']) ?></span>
      <span><strong>Date prepared:</strong> <?= e($date($d['prepared_at'] ?? $f['created_at'])) ?></span>
    </div>

    <div class="sec">I. The case</div>
    <table>
      <tr><th><?= ($c['case_type'] ?? '') === 'incident' ? 'Incident' : 'Complaint' ?> filed</th><td><?= e($date($c['created_at'])) ?></td></tr>
      <tr><th>Department</th><td><?= $val($c['category_name'] ?? '') ?></td></tr>
      <tr><th>Case classification</th><td><?= $val($c['case_class'] ?? '') ?></td></tr>
      <tr><th>Complainant</th><td><?= $val($party['complainant'] ?? '') ?></td></tr>
      <tr><th>Respondent</th><td><?= $val($party['respondent'] ?? ($c['respondent_name'] ?? '')) ?></td></tr>
      <tr><th>Stage when submitted</th><td><?= $val($d['stage'] ?? '') ?></td></tr>
    </table>

    <?php if ($f['kind'] === 'proceeding'): ?>
      <div class="sec">II. Proceeding</div>
      <table>
        <tr><th>Type of proceeding</th><td><?= $val($d['proceeding_type'] ?? '') ?></td></tr>
        <tr><th>Date</th><td><?= $val($date($d['scheduled_date'] ?? '')) ?></td></tr>
        <tr><th>Time</th><td><?= $val($time($d['scheduled_time'] ?? '')) ?></td></tr>
        <tr><th>Place of meeting</th><td><?= $val($d['place'] ?? '') ?></td></tr>
        <tr><th>Presiding officials</th><td><?= $val($d['officials'] ?? '') ?></td></tr>
        <tr><th>Complainant side</th><td><?= $val($d['complainant_side'] ?? '') ?></td></tr>
        <tr><th>Respondent side</th><td><?= $val($d['respondent_side'] ?? '') ?></td></tr>
        <tr><th>Witnesses</th><td><?= $val($d['witnesses'] ?? '') ?></td></tr>
        <tr><th>Stated as</th><td><?= $val($d['state_as'] ?? '') ?></td></tr>
        <?php if (!empty($d['reschedule_reason'])): ?>
          <tr><th>Reason for rescheduling</th><td><?= e($d['reschedule_reason']) ?></td></tr>
        <?php endif; ?>
      </table>

    <?php elseif ($f['kind'] === 'monitoring'): ?>
      <div class="sec">II. Monitoring</div>
      <table>
        <tr><th>Type of proceeding</th><td><?= $val($d['proceeding_type'] ?? '') ?></td></tr>
        <tr><th>Date conducted</th><td><?= $val($date($d['date_conducted'] ?? '')) ?></td></tr>
        <tr><th>Place conducted</th><td><?= $val($d['place'] ?? '') ?></td></tr>
        <tr><th>Complainant side</th><td><?= $val($d['complainant_side'] ?? '') ?></td></tr>
        <tr><th>Respondent side</th><td><?= $val($d['respondent_side'] ?? '') ?></td></tr>
        <tr><th>Witnesses</th><td><?= $val($d['witnesses'] ?? '') ?></td></tr>
      </table>
      <div class="sec">III. Statements</div>
      <div class="box"><?= e($d['statements'] ?? '') ?></div>
      <div class="sec">IV. Findings</div>
      <div class="box"><?= e($d['findings'] ?? '') ?></div>
      <div class="sec">V. Recommendation</div>
      <div class="box"><?= e($d['recommendation'] ?? '') ?></div>

    <?php elseif ($f['kind'] === 'escalation'): ?>
      <div class="sec">II. Escalation</div>
      <table>
        <tr><th>Escalated to (city office)</th><td><?= $val($d['offices'] ?? '') ?></td></tr>
        <tr><th>Contact person</th><td><?= $val($d['contact'] ?? '') ?></td></tr>
        <tr><th>Stated as</th><td><?= $val($d['state_as'] ?? '') ?></td></tr>
      </table>
      <div class="sec">III. Summary of the complaint</div>
      <div class="box"><?= e($c['narration'] ?? '') ?></div>

    <?php else: ?>
      <div class="sec">II. Resolution</div>
      <table>
        <tr><th>Outcome</th><td>Resolved at the barangay level</td></tr>
        <tr><th>Stated as</th><td><?= $val($d['state_as'] ?? '') ?></td></tr>
      </table>
    <?php endif; ?>

    <div class="sec"><?= $f['kind'] === 'resolution' ? 'III. Terms / details of the resolution'
                     : ($f['kind'] === 'monitoring' ? 'VI. Notes' : ($f['kind'] === 'escalation' ? 'IV. Reason for escalation / notes' : 'III. Notes')) ?></div>
    <div class="box"><?= e($d['note'] ?? '') ?></div>

    <div class="sigs">
      <div class="sig">
        <div class="line"><?= e($d['prepared_by'] ?? '') ?></div>
        <small>Prepared by<?= !empty($d['position']) ? ' · ' . e($d['position']) : '' ?></small>
      </div>
      <div class="sig">
        <div class="line"><?= $approved ? e($f['approver_name'] ?? '') : '' ?></div>
        <small>Verified / approved by<?= $approved && !empty($f['approver_position']) ? ' · ' . e($f['approver_position']) : '' ?></small>
        <small><?= $approved && $f['approved_at'] ? e($date($f['approved_at'])) : 'Date' ?></small>
      </div>
      <div class="sig">
        <div class="line"><?= e($brgy['captain'] ?? '') ?></div>
        <small>Punong Barangay<?= $isLupon ? ' / Lupon Chairman' : '' ?></small>
      </div>
    </div>

    <p class="foot">
      <?= $approved ? 'Generated through BARCOM and verified by barangay staff.'
                    : 'DRAFT generated through BARCOM. Not valid until verified and approved by barangay staff.' ?>
    </p>
  </div>
</body>
</html>
