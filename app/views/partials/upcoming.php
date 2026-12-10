<?php
/**
 * Upcoming appointment — the hearings within the next two days.
 *
 * Two days rather than the whole diary: a hearing three weeks out is not
 * something anyone needs on their home page every morning, and a list that is
 * always long stops being read.
 *
 * Shared by every interface, the resident's included, because all of them are
 * looking at the same hearing from different sides.
 */
$rp = $routePrefix;
// The Superadmin looks across every barangay, so each row has to say which
// one it belongs to; for everyone else the answer is always "ours".
$showBarangay = $rp === 'superadmin';
?>
<div class="box">
  <div class="section-head" style="margin:0">
    <h6 style="margin:0">Upcoming appointment</h6>
    <a class="btn btn-ghost" href="<?= url($rp . ($rp === 'client' ? '/appointments' : '/cases')) ?>">
      <?= $rp === 'client' ? 'Lahat' : 'Cases' ?> →
    </a>
  </div>

  <?php foreach ($upcoming as $a): ?>
    <a class="row" href="<?= url($rp . '/appointment/' . $a['id']) ?>">
      <span class="row-main">
        <span class="row-trk"><?= e($a['tracking_no']) ?></span>
        <span class="cluster">
          <span class="row-title"><?= e($a['meeting_type']) ?></span>
          <?php if ($a['scheduled_date'] === date('Y-m-d')): ?>
            <span class="tag tag-accent" style="font-size:10.5px">Ngayong araw</span>
          <?php elseif ($a['scheduled_date'] === date('Y-m-d', strtotime('+1 day'))): ?>
            <span class="tag tag-outline" style="font-size:10.5px">Bukas</span>
          <?php endif; ?>
        </span>
        <span class="row-note">
          <?= e(date('F j, Y', strtotime($a['scheduled_date']))) ?>
          · <?= e(date('g:i A', strtotime($a['scheduled_time']))) ?>
          · <?= e($a['venue'] ?: 'Barangay Hall') ?>
        </span>
        <span class="row-meta">
          <?php if ($showBarangay && !empty($a['barangay_name'])): ?>
            Barangay <?= e($a['barangay_name']) ?> ·
          <?php endif; ?>
          <?php if (!empty($a['official_name'])): ?>
            Mamamahala: <?= e($a['official_name']) ?>
            <?= $a['official_position'] ? ' (' . e($a['official_position']) . ')' : '' ?> ·
          <?php endif; ?>
          Itinakda ni <?= e($a['scheduled_by_name'] ?: 'barangay staff') ?>
        </span>
      </span>
      <span class="tag tag-neutral"><?= e($a['status']) ?></span>
    </a>
  <?php endforeach; ?>

  <?php if (!$upcoming): ?>
    <p class="row-note" style="margin:0">
      Walang nakatakdang pagdinig sa susunod na dalawang araw<?= $showBarangay ? ' sa alinmang barangay' : '' ?>.
    </p>
  <?php endif; ?>
</div>
