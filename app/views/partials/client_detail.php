<?php
/**
 * One resident's record — what they entered in their own account settings.
 *
 * Read-only for everyone: these are the resident's own details, so they are
 * theirs to change, not the barangay's. $canVerify is true only for the
 * Admin and Superadmin, who decide on the uploaded ID; staff see the same
 * record without the Approve and Reject buttons.
 */
$rp = $routePrefix;
$canVerify = $canVerify ?? false;
$rows = [
  ['First name',    $person['first_name']],
  ['Middle name',   $person['middle_name'] ?: '—'],
  ['Last name',     $person['last_name']],
  ['Email',         $person['email'] . ' (cannot be changed)'],
  ['Sex',           $person['sex'] ?: '—'],
  ['Gender',        $person['gender'] ?: '—'],
  ['Date of birth', $person['birthdate'] ? date('Y-m-d', strtotime($person['birthdate'])) : '—'],
  ['Civil status',  $person['civil_status'] ?: '—'],
  ['Home address',  $person['address'] ?: '—'],
  ['Barangay',      $person['barangay_name'] ? 'Barangay ' . $person['barangay_name'] : '—'],
];

$statusLabel = [
  'none'     => 'No ID yet',
  'pending'  => 'For verification',
  'verified' => 'Verified',
  'rejected' => 'Rejected — asked to re-upload',
][$person['id_status'] ?? 'none'];
?>
<main class="page" style="max-width:900px;gap:18px">

  <a class="btn btn-ghost" style="align-self:flex-start;min-height:44px"
     href="<?= url($rp . '/citizens') ?>?tab=clients&state=<?= e($backState) ?>">← Citizens</a>

  <div>
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
      <h2 style="margin:0;font-size:clamp(24px,5vw,32px);letter-spacing:-0.02em">
        <?= e(trim($person['first_name'] . ' ' . ($person['middle_name'] ? $person['middle_name'] . ' ' : '') . $person['last_name'])) ?>
      </h2>
      <span class="tag <?= ($person['id_status'] ?? '') === 'verified' ? 'tag-accent' : 'tag-outline' ?>">
        <?= e($statusLabel) ?>
      </span>
    </div>
    <span style="display:block;margin-top:6px;font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
      <?= e($person['email']) ?> · Joined <?= e(date('Y-m-d', strtotime($person['created_at']))) ?>
      · <?= (int) $complaintCount ?> <?= (int) $complaintCount === 1 ? 'complaint' : 'complaints' ?>
    </span>
  </div>

  <div class="box">
    <h6 style="margin:0">Profile</h6>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px">
      <?php foreach ($rows as [$label, $value]): ?>
        <div style="display:flex;flex-direction:column;gap:2px">
          <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
            <?= e($label) ?>
          </span>
          <span style="font-size:14.5px"><?= e($value) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="box">
    <h6 style="margin:0">Contact numbers</h6>
    <?php if ($contacts): ?>
      <div style="display:flex;flex-wrap:wrap;gap:6px">
        <?php foreach ($contacts as $c): ?>
          <span class="tag tag-outline" style="font-family:ui-monospace,monospace;font-size:12px">
            <?= e($c['contact_no']) ?><?= $c['is_primary'] ? ' · primary' : '' ?>
          </span>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p class="row-note" style="margin:0">Wala pang naitalang numero.</p>
    <?php endif; ?>
  </div>

  <!-- ── The ID, and the decision on it ──────────────────────────────────── -->
  <div class="box">
    <h6 style="margin:0">Valid ID</h6>

    <?php if (!$idRecord): ?>
      <p class="row-note" style="margin:0">
        Wala pang na-upload na ID ang residenteng ito, kaya wala pang maaaring aprubahan.
      </p>
    <?php else: ?>
      <div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">
        <a href="<?= asset('uploads/' . $idRecord['file_path']) ?>" data-lightbox data-lightbox-name="ID ng residente"
           style="flex:1 1 260px;max-width:340px;border:1px solid var(--color-divider);display:block">
          <img src="<?= asset('uploads/' . $idRecord['file_path']) ?>"
               alt="<?= e($idRecord['id_type'] ?: 'Valid ID') ?>"
               style="width:100%;display:block;filter:grayscale(1)">
        </a>
        <div style="flex:1 1 200px;display:flex;flex-direction:column;gap:4px">
          <span style="font-family:var(--font-heading);font-weight:800;font-size:16px">
            <?= e($idRecord['id_type'] ?: 'Valid ID') ?>
          </span>
          <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
            Submitted on <?= e(date('M j, Y', strtotime($idRecord['created_at']))) ?>
          </span>
          <?php if ($idRecord['review_note']): ?>
            <span style="font-size:13px;margin-top:6px">
              <strong>Huling desisyon:</strong> <?= e($idRecord['review_note']) ?>
            </span>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($idRecord['status'] === 'pending' && $canVerify): ?>
        <form method="post" action="<?= url($rp . '/citizens/verify') ?>" class="stack" style="gap:12px">
          <?= csrfField() ?>
          <input type="hidden" name="id_record_id" value="<?= e($idRecord['id']) ?>">
          <input type="hidden" name="return" value="client">

          <!-- The note travels to the resident, so a rejection can say what
               was wrong rather than leaving them to guess. -->
          <div class="field">
            <label for="note">Note para sa residente (opsyonal)</label>
            <textarea class="input" id="note" name="note" style="min-height:84px"
                      placeholder="Halimbawa: Malabo po ang litrato ng ID. Paki-upload muli."></textarea>
          </div>

          <div style="display:flex;flex-wrap:wrap;gap:10px">
            <button type="submit" name="decision" value="verified" class="btn btn-primary"
                    style="min-height:50px;flex:1 1 220px;justify-content:center">
              Approve ID — mark Verified
            </button>
            <button type="submit" name="decision" value="rejected" class="btn btn-secondary"
                    style="min-height:50px;flex:1 1 220px;justify-content:center"
                    data-confirm="I-reject ang ID na ito?">
              Reject — ask to re-upload
            </button>
          </div>
        </form>
      <?php elseif ($idRecord['status'] !== 'pending'): ?>
        <p class="row-note" style="margin:0">
          Naipasya na ito: <strong><?= e(ucfirst($idRecord['status'])) ?></strong>
          <?= $idRecord['reviewed_at'] ? ' noong ' . e(date('M j, Y', strtotime($idRecord['reviewed_at']))) : '' ?>.
        </p>
      <?php else: ?>
        <p class="row-note" style="margin:0">
          Naghihintay ng desisyon ng Admin. Ang Admin at Superadmin lang ang
          makakapag-apruba ng ID.
        </p>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <div>
    <div class="section-head">
      <h6 style="margin:0">Mga reklamo</h6>
      <span class="row-meta"><?= count($complaints) ?></span>
    </div>
    <div class="row-list">
      <?php foreach ($complaints as $c): [$bg, $fg] = statusColors($c['status']); ?>
        <a class="row" href="<?= url($rp . '/case/' . $c['id']) ?>">
          <span class="row-main">
            <span class="row-trk"><?= e($c['tracking_no']) ?></span>
            <span class="row-title"><?= e($c['category_name'] ?: 'Uncategorized') ?></span>
            <span class="row-meta">Isinumite <?= e(timeAgo($c['created_at'])) ?></span>
          </span>
          <span class="tag" style="background:<?= $bg ?>;color:<?= $fg ?>"><?= e($c['status']) ?></span>
        </a>
      <?php endforeach; ?>
      <?php if (!$complaints): ?>
        <div class="empty">
          <p class="empty-title">Wala pang naisumiteng reklamo.</p>
          <p class="empty-note">Lilitaw dito ang bawat reklamong isinumite niya.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

</main>
