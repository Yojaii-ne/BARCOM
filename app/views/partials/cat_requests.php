<?php
/**
 * One request tab, whatever kind it is.
 *
 * Category, keyword and confidentiality requests differ only in what they ask
 * for; the decision, the comments and the archiving are identical, so one
 * view serves all three rather than three that drift apart.
 */
$kindLabel = ['category' => 'kategorya', 'keyword' => 'keyword',
              'confidentiality' => 'confidentiality'][$tab] ?? $tab;
?>
<?php if ($canRequest): ?>
  <details class="case-section" <?= $requests ? '' : 'open' ?>>
    <summary class="case-section-head">
      <span style="font-family:var(--font-heading);font-weight:800;font-size:15px">
        + Add request
      </span>
      <span class="row-meta">Humiling ng bagong <?= e($kindLabel) ?></span>
    </summary>
    <div style="padding:14px 16px">
      <?php include VIEW_PATH . '/partials/cat_request_form.php'; ?>
    </div>
  </details>
<?php endif; ?>

<?php foreach ($requests as $r): [$label, $css] = $statusTag($r['status']); ?>
  <article style="border:1px solid var(--color-divider);display:flex;flex-direction:column">
    <div style="padding:14px;display:flex;flex-direction:column;gap:8px">
      <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
        <span style="<?= $css ?>;font-size:11px;padding:4px 9px"><?= e($label) ?></span>
        <?php if (!empty($r['is_archived'])): ?>
          <span class="tag tag-neutral" style="font-size:10.5px">Archived</span>
        <?php endif; ?>

        <?php if ($tab === 'category'): ?>
          <span style="font-family:var(--font-heading);font-weight:800;font-size:16px">
            <?= e($r['name']) ?>
          </span>
          <span class="row-meta"><?= e($r['department'] ?? '') ?></span>
        <?php elseif ($tab === 'keyword'): ?>
          <span class="row-meta"><?= e($r['category_name']) ?></span>
          <span class="tag tag-outline" style="font-size:10.5px"><?= e($r['tier']) ?></span>
        <?php else: ?>
          <span style="font-family:var(--font-heading);font-weight:800;font-size:16px">
            <?= e($r['category_name']) ?>
          </span>
          <span class="tag <?= ($r['direction'] ?? 'make') === 'make' ? 'tag-accent' : 'tag-neutral' ?>"
                style="font-size:10.5px">
            <?= ($r['direction'] ?? 'make') === 'make' ? 'Gawing confidential' : 'Alisin ang confidential' ?>
          </span>
        <?php endif; ?>
      </div>

      <?php if ($tab === 'keyword'): ?>
        <span style="font-family:ui-monospace,monospace;font-size:14px"><?= e($r['keyword']) ?></span>
      <?php endif; ?>

      <?php $reason = $r['reason'] ?? $r['rationale'] ?? ''; ?>
      <?php if ($reason !== ''): ?>
        <p style="margin:0;font-size:13.5px;line-height:1.5;text-wrap:pretty"><?= e($reason) ?></p>
      <?php endif; ?>

      <?php if ($tab === 'category' && !empty($r['keywords']) && array_filter($r['keywords'])): ?>
        <div style="display:flex;flex-wrap:wrap;gap:6px">
          <?php foreach (['HIGH','MEDIUM','LOW'] as $t): ?>
            <?php foreach ($r['keywords'][$t] ?? [] as $kw): ?>
              <span class="tag tag-outline" style="font-size:10.5px;font-family:ui-monospace,monospace">
                <?= e($kw) ?>
              </span>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <span style="font-size:12px;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
        <?= e($r['requested_by_name'] ?? $r['suggested_by_name'] ?? 'Admin') ?>
        <?= !empty($r['barangay_name']) ? ' — Barangay ' . e($r['barangay_name']) : '' ?>
        · <?= e(date('M j, Y', strtotime($r['created_at']))) ?>
        · <?= (int) ($r['comment_count'] ?? 0) ?> comments
      </span>

      <?php if (!empty($r['review_note'])): ?>
        <span style="font-size:13px">
          <strong>Pasya ng Superadmin:</strong> <?= e($r['review_note']) ?>
        </span>
      <?php endif; ?>
      <?php if (!empty($r['archive_note'])): ?>
        <span class="row-meta">Archive note: <?= e($r['archive_note']) ?></span>
      <?php endif; ?>
    </div>

    <div style="background:var(--color-surface);padding:12px 14px;display:flex;flex-direction:column;gap:12px;border-top:1px solid var(--color-divider)">
      <?php if (!empty($r['comments'])): ?>
        <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
          Comments from other barangays
        </span>
        <?php foreach ($r['comments'] as $c): ?>
          <div style="border-left:3px solid var(--color-divider);padding-left:11px">
            <span style="font-family:var(--font-heading);font-weight:800;font-size:13px">
              <?= e($c['author_name']) ?><?= !empty($c['barangay_name']) ? ' — ' . e($c['barangay_name']) : '' ?>
            </span>
            <p style="margin:3px 0 2px;font-size:13.5px"><?= e($c['body']) ?></p>
            <span style="font-size:11px;color:color-mix(in srgb,var(--color-text) 50%,transparent)">
              <?= e(date('M j, Y', strtotime($c['created_at']))) ?>
            </span>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>

      <?php if ($canRequest && $r['status'] === 'pending' && empty($r['is_archived'])): ?>
        <form method="post" action="<?= url($rp . '/categories/comment') ?>"
              style="display:flex;gap:8px;flex-wrap:wrap">
          <?= csrfField() ?>
          <input type="hidden" name="kind" value="<?= e($tab) ?>">
          <input type="hidden" name="request_id" value="<?= e($r['id']) ?>">
          <input class="input" style="min-height:44px;flex:1 1 240px" name="body" required
                 placeholder="Magkomento sa hiling na ito…">
          <button type="submit" class="btn btn-secondary" style="min-height:44px">Ipasa</button>
        </form>
      <?php endif; ?>

      <?php if ($canDecide && $r['status'] === 'pending'): ?>
        <form method="post" action="<?= url($rp . '/categories/decide') ?>" class="stack" style="gap:8px">
          <?= csrfField() ?>
          <input type="hidden" name="kind" value="<?= e($tab) ?>">
          <input type="hidden" name="request_id" value="<?= e($r['id']) ?>">
          <?= $noteField('note-' . $tab . '-' . $r['id'],
                'Ipaliwanag ang pasya para maintindihan ng humiling.') ?>
          <div style="display:flex;flex-wrap:wrap;gap:8px">
            <button type="submit" name="decision" value="approve" class="btn btn-primary"
                    style="min-height:44px">Aprubahan</button>
            <button type="submit" name="decision" value="reject" class="btn btn-secondary"
                    style="min-height:44px">Reject</button>
          </div>
        </form>
      <?php elseif ($canDecide): ?>
        <!-- Decided, so it can be filed away — or brought back if it was
             archived too soon. -->
        <form method="post" action="<?= url($rp . '/categories/archive') ?>" class="stack" style="gap:8px">
          <?= csrfField() ?>
          <input type="hidden" name="kind" value="<?= e($tab) ?>">
          <input type="hidden" name="request_id" value="<?= e($r['id']) ?>">
          <input type="hidden" name="archived" value="<?= !empty($r['is_archived']) ? '0' : '1' ?>">
          <?= $noteField('anote-' . $tab . '-' . $r['id'],
                !empty($r['is_archived']) ? 'Bakit ibinabalik?' : 'Bakit ina-archive?') ?>
          <div>
            <button type="submit" class="btn btn-secondary" style="min-height:44px">
              <?= !empty($r['is_archived']) ? 'Restore this request' : 'Archive this request' ?>
            </button>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </article>
<?php endforeach; ?>

<?php if (!$requests): ?>
  <div class="empty">
    <p class="empty-title">Walang <?= e($state) ?> na hiling sa <?= e($kindLabel) ?>.</p>
    <p class="empty-note">Baguhin ang filter sa itaas para makita ang iba.</p>
  </div>
<?php endif; ?>
