<?php
/**
 * Category confidentiality: what has been asked for, and the form to ask.
 *
 * Sits with the other requests, above the dictionary, because it is the same
 * kind of thing — a change one barangay wants that affects all of them, so
 * the others get to comment before the Superadmin decides.
 */
$rp = $routePrefix;

$statusTag = function (string $status): array {
    return match ($status) {
        'approved' => ['Approved by Superadmin', 'background:var(--color-text);color:var(--color-bg)'],
        'rejected' => ['Hindi tinanggap', 'background:var(--color-surface);color:color-mix(in srgb,var(--color-text) 70%,transparent)'],
        default    => ['For Superadmin approval', 'background:var(--color-bg);color:var(--color-accent-700);outline:1px solid var(--color-divider)'],
    };
};
?>
<div style="display:flex;flex-direction:column;gap:10px">
  <div>
    <h6 style="margin:0 0 3px">Category confidentiality requests</h6>
    <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent);text-wrap:pretty">
      Ang pagiging confidential ay para sa buong lungsod, kaya hindi ito basta
      napapalitan ng isang barangay. Humiling dito, magkomento sa hiling ng iba,
      at ang Superadmin ang magpapasya.
    </span>
  </div>

  <?php foreach ($confidentialityRequests as $r): [$label, $css] = $statusTag($r['status']); ?>
    <article style="border:1px solid var(--color-divider);display:flex;flex-direction:column">
      <div style="padding:14px;display:flex;flex-direction:column;gap:8px">
        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
          <span style="<?= $css ?>;font-size:11px;padding:4px 9px"><?= e($label) ?></span>
          <span style="font-family:var(--font-heading);font-weight:800;font-size:16px">
            <?= e($r['category_name']) ?>
          </span>
          <span class="tag <?= $r['direction'] === 'make' ? 'tag-accent' : 'tag-neutral' ?>" style="font-size:10.5px">
            <?= $r['direction'] === 'make' ? 'Gawing confidential' : 'Alisin ang confidential' ?>
          </span>
        </div>

        <p style="margin:0;font-size:13.5px;line-height:1.5;text-wrap:pretty"><?= e($r['reason']) ?></p>

        <span style="font-size:12px;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
          <?= e($r['requested_by_name']) ?>
          <?= $r['barangay_name'] ? ' — Barangay ' . e($r['barangay_name']) : '' ?>
          · <?= e(date('M j, Y', strtotime($r['created_at']))) ?>
          · <?= (int) $r['comment_count'] ?> <?= (int) $r['comment_count'] === 1 ? 'comment' : 'comments' ?>
        </span>
      </div>

      <?php if ($r['comments'] || $canComment): ?>
        <div style="background:var(--color-surface);padding:12px 14px;display:flex;flex-direction:column;gap:12px;border-top:1px solid var(--color-divider)">
          <?php if ($r['comments']): ?>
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
          <?php endif; ?>

          <?php if ($canComment && $r['status'] === 'pending'): ?>
            <form method="post" action="<?= url($rp . '/categories/confidentiality/comment') ?>"
                  style="display:flex;gap:8px;flex-wrap:wrap">
              <?= csrfField() ?>
              <input type="hidden" name="request_id" value="<?= e($r['id']) ?>">
              <input class="input" style="min-height:44px;flex:1 1 240px" name="body" required
                     placeholder="Magkomento sa hiling na ito…">
              <button type="submit" class="btn btn-secondary" style="min-height:44px">Ipasa</button>
            </form>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>

  <?php if (!$confidentialityRequests): ?>
    <div class="empty">
      <p class="empty-title">Walang hiling tungkol sa confidentiality.</p>
      <p class="empty-note">Lilitaw dito ang mga hiling mula sa lahat ng barangay.</p>
    </div>
  <?php endif; ?>

  <?php if ($canComment): ?>
    <form method="post" action="<?= url($rp . '/categories/confidentiality') ?>" class="box">
      <?= csrfField() ?>
      <div>
        <h6 style="margin:0 0 3px">Humiling ng pagbabago</h6>
        <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent)">
          Isang bukas na hiling lamang kada kategorya, para hindi mahati ang usapan.
        </span>
      </div>
      <div class="form-grid">
        <div class="field">
          <label for="conf_category">Kategorya</label>
          <select class="input" style="min-height:46px" id="conf_category" name="category_id" required>
            <?php foreach ($categories as $c): ?>
              <option value="<?= e($c['id']) ?>">
                <?= e($c['name']) ?><?= $c['is_confidential'] ? ' — confidential ngayon' : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field field-wide">
          <label for="conf_reason">Dahilan</label>
          <textarea class="input" id="conf_reason" name="reason" required
                    placeholder="Bakit kailangang baguhin ang pagiging confidential nito?"></textarea>
        </div>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary">Ipasa sa Superadmin</button>
      </div>
    </form>
  <?php endif; ?>
</div>
