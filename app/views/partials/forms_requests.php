<?php
/**
 * The requests tab — forms being argued about, not yet in use.
 *
 * The draft can be read by everyone at every stage: a form nobody can see is
 * a form nobody can sensibly comment on. What differs by role is who may act.
 */
?>
<?php if ($canPropose): ?>
  <details class="case-section" <?= $proposals ? '' : 'open' ?>>
    <summary class="case-section-head">
      <span style="font-family:var(--font-heading);font-weight:800;font-size:15px">
        + Add request
      </span>
      <span class="row-meta">Mag-upload ng form para suriin</span>
    </summary>
    <div style="padding:14px 16px">
      <form method="post" action="<?= url($rp . '/forms/propose') ?>" class="form-grid"
            enctype="multipart/form-data">
        <?= csrfField() ?>
        <div class="field">
          <label for="fp_type">Form type</label>
          <select class="input" style="min-height:46px" id="fp_type" name="form_type">
            <?php foreach (FormProposal::TYPES as $t): ?>
              <option value="<?= e($t) ?>" <?= $formType === $t ? 'selected' : '' ?>><?= e($t) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="fp_file">File</label>
          <input class="input" type="file" id="fp_file" name="draft" accept="application/pdf" required>
          <span style="display:block;font-size:12px;margin-top:5px;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
            PDF, hanggang 8 MB.
          </span>
        </div>
        <div class="field field-wide">
          <label for="fp_title">Pamagat</label>
          <input class="input" style="min-height:46px" id="fp_title" name="title"
                 placeholder="Iiwang blangko para gamitin ang pangalan ng file.">
        </div>
        <div class="field field-wide">
          <label for="fp_desc">Note — what changed and why</label>
          <textarea class="input" id="fp_desc" name="description" required
                    placeholder="Ipaliwanag ang binago para maintindihan ng ibang barangay."></textarea>
        </div>
        <div class="field-wide form-actions">
          <button type="submit" class="btn btn-primary">Submit for review</button>
        </div>
      </form>
    </div>
  </details>
<?php endif; ?>

<?php foreach ($proposals as $p): [$label, $css] = $statusTag($p['status']); ?>
  <article style="border:1px solid var(--color-divider);display:flex;flex-direction:column">
    <div style="padding:14px;display:flex;flex-direction:column;gap:6px">
      <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
        <span style="<?= $css ?>;font-size:11px;padding:4px 9px"><?= e($label) ?></span>
        <span class="row-meta"><?= e($p['form_type']) ?></span>
        <?php if (!empty($p['is_archived'])): ?>
          <span class="tag tag-neutral" style="font-size:10.5px">Archived</span>
        <?php endif; ?>
      </div>

      <span style="font-family:var(--font-heading);font-weight:800;font-size:16px"><?= e($p['title']) ?></span>

      <?php if (!empty($p['description'])): ?>
        <p style="margin:0;font-size:13.5px;color:color-mix(in srgb,var(--color-text) 72%,transparent);text-wrap:pretty">
          <?= e($p['description']) ?>
        </p>
      <?php endif; ?>

      <span style="font-size:12px;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
        <?= e($p['proposed_by_name']) ?>
        <?= $p['barangay_name'] ? ' — ' . e($p['barangay_name']) : '' ?>
        · <?= e(date('M j, Y', strtotime($p['created_at']))) ?>
        · <?= (int) $p['comment_count'] ?> comments
      </span>

      <?php if (!empty($p['review_note'])): ?>
        <span style="font-size:13px"><strong>Pasya ng Superadmin:</strong> <?= e($p['review_note']) ?></span>
      <?php endif; ?>
      <?php if (!empty($p['archive_note'])): ?>
        <span class="row-meta">Archive note: <?= e($p['archive_note']) ?></span>
      <?php endif; ?>

      <?php if (!empty($p['file_path'])): ?>
        <div class="cluster">
          <a class="btn btn-secondary" style="min-height:42px"
             href="<?= asset('uploads/' . $p['file_path']) ?>" target="_blank" rel="noopener">
            View the draft
          </a>
        </div>
      <?php endif; ?>
    </div>

    <div style="background:var(--color-surface);padding:12px 14px;display:flex;flex-direction:column;gap:12px;border-top:1px solid var(--color-divider)">
      <?php if (!empty($p['comments'])): ?>
        <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
          Comments from other barangays
        </span>
        <?php foreach ($p['comments'] as $c): ?>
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

      <?php if ($canComment && $p['status'] === 'pending' && empty($p['is_archived'])): ?>
        <form method="post" action="<?= url($rp . '/forms/comment') ?>"
              style="display:flex;gap:8px;flex-wrap:wrap">
          <?= csrfField() ?>
          <input type="hidden" name="proposal_id" value="<?= e($p['id']) ?>">
          <input class="input" style="min-height:44px;flex:1 1 240px" name="body" required
                 placeholder="Magkomento sa form na ito…">
          <button type="submit" class="btn btn-secondary" style="min-height:44px">Ipasa</button>
        </form>
      <?php endif; ?>

      <?php if ($canDecide && $p['status'] === 'pending'): ?>
        <form method="post" action="<?= url($rp . '/forms/decide') ?>" class="stack" style="gap:8px">
          <?= csrfField() ?>
          <input type="hidden" name="proposal_id" value="<?= e($p['id']) ?>">
          <div class="field">
            <label for="fnote-<?= e($p['id']) ?>">Note</label>
            <textarea class="input" id="fnote-<?= e($p['id']) ?>" name="note" style="min-height:64px"
                      placeholder="Ipaliwanag ang pasya para maintindihan ng humiling."></textarea>
          </div>
          <div style="display:flex;flex-wrap:wrap;gap:8px">
            <button type="submit" name="decision" value="approve" class="btn btn-primary"
                    style="min-height:44px">Aprubahan</button>
            <button type="submit" name="decision" value="reject" class="btn btn-secondary"
                    style="min-height:44px">Reject</button>
          </div>
        </form>
      <?php elseif ($canDecide): ?>
        <!-- Decided, so it can be filed away — or brought back, which returns
             the draft and the decision buttons with it. -->
        <form method="post" action="<?= url($rp . '/requests/archive') ?>" class="stack" style="gap:8px">
          <?= csrfField() ?>
          <input type="hidden" name="kind" value="form">
          <input type="hidden" name="request_id" value="<?= e($p['id']) ?>">
          <input type="hidden" name="archived" value="<?= !empty($p['is_archived']) ? '0' : '1' ?>">
          <div class="field">
            <label for="fanote-<?= e($p['id']) ?>">Note</label>
            <textarea class="input" id="fanote-<?= e($p['id']) ?>" name="note" style="min-height:56px"
                      placeholder="<?= !empty($p['is_archived']) ? 'Bakit ibinabalik?' : 'Bakit ina-archive?' ?>"></textarea>
          </div>
          <div>
            <button type="submit" class="btn btn-secondary" style="min-height:44px">
              <?= !empty($p['is_archived']) ? 'Restore this request' : 'Archive this request' ?>
            </button>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </article>
<?php endforeach; ?>

<?php if (!$proposals): ?>
  <div class="empty">
    <p class="empty-title">Walang <?= e($state) ?> na form sa <?= e($formType) ?>.</p>
    <p class="empty-note">Baguhin ang filter sa itaas para makita ang iba.</p>
  </div>
<?php endif; ?>
