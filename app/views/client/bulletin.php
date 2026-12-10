<main class="page">

  <div>
    <h2 style="margin:0 0 4px;font-size:clamp(26px,6vw,34px);letter-spacing:-0.02em">Bulletin</h2>
    <p style="margin:0;font-size:13.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent)">
      Mga anunsyo ng inyong barangay at ng lungsod.
    </p>
  </div>

  <!--
    One GET form for the search box, so the result stays a shareable URL.
  -->
  <form method="get" action="<?= formAction('client/bulletin') ?>"
        style="display:flex;flex-direction:column;gap:12px">
    <?= routeField('client/bulletin') ?>

    <input class="input" style="min-height:var(--control-h);font-size:15px" type="search" name="q"
           value="<?= e($filters['search']) ?>" placeholder="Search announcements…">

    <noscript>
      <button type="submit" class="btn btn-primary" style="min-height:46px">Apply</button>
    </noscript>
  </form>

  <!-- Announcements. Hairline dividers come from the background showing
       through the 2px gap, as the design does it. -->
  <div style="display:flex;flex-direction:column;gap:2px;background:var(--color-divider)">
    <?php foreach ($posts as $p): ?>
      <div style="background:var(--color-bg);padding:16px 2px;display:flex;flex-direction:column;gap:6px">
        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
          <span class="tag tag-accent" style="font-size:11px"><?= e($p['post_type']) ?></span>
          <?php if ($p['is_pinned']): ?>
            <span class="tag tag-outline" style="font-size:11px">Pinned</span>
          <?php endif; ?>
          <span style="font-size:11px;letter-spacing:0.06em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 50%,transparent)">
            <?= e(strtoupper(date('M j, Y', strtotime($p['created_at'])))) ?> ·
            <?= e($p['barangay_name'] ? 'Barangay ' . $p['barangay_name'] : 'Buong lungsod') ?>
          </span>
        </div>
        <span style="font-family:var(--font-heading);font-weight:800;font-size:17px;line-height:1.2">
          <?= e($p['title']) ?>
        </span>
        <span style="font-size:14px;color:color-mix(in srgb,var(--color-text) 72%,transparent);text-wrap:pretty">
          <?= e($p['body']) ?>
        </span>
      </div>
    <?php endforeach; ?>

    <?php if (!$posts): ?>
      <div style="background:var(--color-bg);padding:40px 2px">
        <p class="empty-title">Walang anunsyo.</p>
        <p class="empty-note">
          <?= $filters['search'] !== ''
              ? 'Subukang baguhin ang hinahanap.'
              : 'Balikan ito paminsan-minsan.' ?>
        </p>
      </div>
    <?php endif; ?>
  </div>

</main>
