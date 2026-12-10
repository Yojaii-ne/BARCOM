<main class="page">
  <div>
    <span class="page-kicker">Appointments</span>
    <h2 class="page-title">Ang inyong mga nakatakdang pagdinig.</h2>
  </div>

  <div class="row-list">
    <?php foreach ($appointments as $a): ?>
      <a class="row" style="grid-template-columns:auto 1fr auto;align-items:center"
         href="<?= url('client/complaint/' . $a['complaint_id']) ?>">
        <span style="display:flex;flex-direction:column;align-items:center;background:var(--color-accent);color:var(--color-bg);padding:8px 12px;min-width:62px;">
          <span style="font-size:10px;letter-spacing:.1em;text-transform:uppercase;"><?= e(date('M', strtotime($a['scheduled_date']))) ?></span>
          <span style="font-family:var(--font-heading);font-weight:800;font-size:24px;line-height:1;"><?= e(date('j', strtotime($a['scheduled_date']))) ?></span>
        </span>
        <span class="row-main">
          <span class="row-title"><?= e($a['title']) ?></span>
          <span class="row-meta">
            <?= e(date('g:i A', strtotime($a['scheduled_time']))) ?> · <?= e($a['venue']) ?>
          </span>
          <span class="row-trk"><?= e($a['tracking_no']) ?></span>
        </span>
        <span class="tag tag-outline"><?= e($a['status']) ?></span>
      </a>
    <?php endforeach; ?>

    <?php if (!$appointments): ?>
      <div class="empty">
        <p class="empty-title">Walang nakatakdang appointment.</p>
        <p class="empty-note">Ipapaalam namin kapag may naka-schedule na pagdinig.</p>
      </div>
    <?php endif; ?>
  </div>
</main>
