<?php
/**
 * Suggested categories and suggested keywords, above the dictionary.
 *
 * Read-only for staff: they see what every barangay is proposing and what the
 * others said about it, but only the Superadmin approves. Showing it at all
 * is the point — a barangay about to suggest "rambulan" should discover that
 * three others already asked for it.
 */
$statusTag = function (string $status): array {
    return match ($status) {
        'approved' => ['Approved by Superadmin', 'background:var(--color-text);color:var(--color-bg)'],
        'rejected' => ['Hindi tinanggap', 'background:var(--color-surface);color:color-mix(in srgb,var(--color-text) 70%,transparent)'],
        default    => ['For Superadmin approval', 'background:var(--color-bg);color:var(--color-accent-700);outline:1px solid var(--color-divider)'],
    };
};
?>

<!-- ── Suggested categories ────────────────────────────────────────────── -->
<div style="display:flex;flex-direction:column;gap:10px">
  <div>
    <h6 style="margin:0 0 3px">Suggested categories</h6>
    <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent);text-wrap:pretty">
      Bagong kategoryang hinihiling ng mga Admin, kasama ang panimulang keywords.
      Basahin lamang — ang Superadmin ang mag-aapruba.
    </span>
  </div>

  <?php foreach ($categoryRequests as $r): [$label, $css] = $statusTag($r['status']); ?>
    <article style="border:1px solid var(--color-divider);padding:14px;display:flex;flex-direction:column;gap:8px">
      <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
        <span style="<?= $css ?>;font-size:11px;padding:4px 9px"><?= e($label) ?></span>
        <span style="font-family:var(--font-heading);font-weight:800;font-size:17px"><?= e($r['name']) ?></span>
        <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
          <?= e($r['department']) ?>
        </span>
      </div>

      <p style="margin:0;font-size:13.5px;line-height:1.5;text-wrap:pretty"><?= e($r['reason']) ?></p>

      <?php if (array_filter($r['keywords'])): ?>
        <div style="display:flex;flex-wrap:wrap;gap:6px">
          <?php foreach (['HIGH','MEDIUM','LOW'] as $tier): ?>
            <?php foreach ($r['keywords'][$tier] as $kw): ?>
              <span class="tag tag-outline" style="font-size:10.5px;font-family:ui-monospace,monospace">
                <?= e($kw) ?>
              </span>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <span style="font-size:12px;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
        <?= e($r['requested_by_name']) ?>
        <?= $r['barangay_name'] ? ' · Barangay ' . e($r['barangay_name']) : '' ?>
        · <?= e(date('M j, Y', strtotime($r['created_at']))) ?>
        · <?= (int) $r['comment_count'] ?> <?= (int) $r['comment_count'] === 1 ? 'comment' : 'comments' ?>
      </span>

      <?php if ($r['comments']): ?>
        <div style="background:var(--color-surface);padding:12px;display:flex;flex-direction:column;gap:10px">
          <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
            Comments from other barangays
          </span>
          <?php foreach ($r['comments'] as $c): ?>
            <div style="border-left:3px solid var(--color-divider);padding-left:11px">
              <span style="font-family:var(--font-heading);font-weight:800;font-size:13px">
                <?= e($c['author_name']) ?><?= $c['barangay_name'] ? ' — ' . e($c['barangay_name']) : '' ?>
              </span>
              <p style="margin:3px 0 2px;font-size:13.5px"><?= e($c['body']) ?></p>
              <span style="font-size:11px;color:color-mix(in srgb,var(--color-text) 50%,transparent)">
                <?= e(date('M j, Y', strtotime($c['created_at']))) ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>

  <?php if (!$categoryRequests): ?>
    <div class="empty">
      <p class="empty-title">Walang iminungkahing kategorya.</p>
      <p class="empty-note">Lilitaw dito ang mga hiling mula sa lahat ng barangay.</p>
    </div>
  <?php endif; ?>
</div>

<!-- ── Suggested keywords ──────────────────────────────────────────────── -->
<div style="display:flex;flex-direction:column;gap:10px">
  <div>
    <h6 style="margin:0 0 3px">Suggested keywords</h6>
    <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent);text-wrap:pretty">
      Mga salitang iminungkahi para sa umiiral na kategorya. Basahin lamang —
      ang Superadmin ang mag-aapruba.
    </span>
  </div>

  <?php foreach ($keywordSuggestions as $k): [$label, $css] = $statusTag($k['status']); ?>
    <article style="border:1px solid var(--color-divider);display:flex;flex-direction:column">
      <div style="padding:14px;display:flex;flex-direction:column;gap:8px">
        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
          <span style="<?= $css ?>;font-size:11px;padding:4px 9px"><?= e($label) ?></span>
          <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
            <?= e($k['category_name']) ?>
          </span>
          <span class="tag tag-outline" style="font-size:10.5px"><?= e($k['tier']) ?></span>
        </div>

        <span style="font-family:ui-monospace,monospace;font-size:14px"><?= e($k['keyword']) ?></span>

        <?php if (!empty($k['rationale'])): ?>
          <p style="margin:0;font-size:13px;color:color-mix(in srgb,var(--color-text) 70%,transparent)">
            <?= e($k['rationale']) ?>
          </p>
        <?php endif; ?>

        <span style="font-size:12px;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
          <?= e($k['suggested_by_name']) ?>
          <?= $k['barangay_name'] ? ' — ' . e($k['barangay_name']) : '' ?>
          · <?= e(date('M j, Y', strtotime($k['created_at']))) ?>
          · <?= (int) $k['comment_count'] ?> <?= (int) $k['comment_count'] === 1 ? 'comment' : 'comments' ?>
        </span>
      </div>

      <?php if ($k['comments']): ?>
        <div style="background:var(--color-surface);padding:12px 14px;display:flex;flex-direction:column;gap:10px;border-top:1px solid var(--color-divider)">
          <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
            Comments from other barangays
          </span>
          <?php foreach ($k['comments'] as $c): ?>
            <div style="border-left:3px solid var(--color-divider);padding-left:11px">
              <span style="font-family:var(--font-heading);font-weight:800;font-size:13px">
                <?= e($c['author_name']) ?><?= $c['barangay_name'] ? ' — ' . e($c['barangay_name']) : '' ?>
              </span>
              <p style="margin:3px 0 2px;font-size:13.5px"><?= e($c['body']) ?></p>
              <span style="font-size:11px;color:color-mix(in srgb,var(--color-text) 50%,transparent)">
                <?= e(date('M j, Y', strtotime($c['created_at']))) ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>

  <?php if (!$keywordSuggestions): ?>
    <div class="empty">
      <p class="empty-title">Walang iminungkahing keyword.</p>
      <p class="empty-note">Lilitaw dito ang mga mungkahi mula sa lahat ng barangay.</p>
    </div>
  <?php endif; ?>
</div>
