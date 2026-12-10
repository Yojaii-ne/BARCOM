<?php
/**
 * The suggested-categories feed, shared by the Admin (who proposes and
 * comments) and the Superadmin (who decides).
 *
 * $canDecide is true only for the Superadmin; $canComment only for the Admin.
 */
$canDecide  = $canDecide  ?? false;
$canComment = $canComment ?? false;
$rp         = $routePrefix ?? 'admin';
?>
<div class="stack">
  <div>
    <h6 style="margin:0 0 4px">Suggested categories</h6>
    <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent);text-wrap:pretty">
      Nakikita ito ng mga Admin ng lahat ng barangay para makapagkomento.
      Ang Superadmin ang mag-aapruba bago ito gamitin sa buong sistema.
    </span>
  </div>

  <?php foreach ($requests as $r):
        $approved = $r['status'] === 'approved';
        $rejected = $r['status'] === 'rejected'; ?>
    <article class="box" style="gap:12px">
      <div class="cluster">
        <span class="row-title" style="font-size:16px"><?= e($r['name']) ?></span>
        <span class="tag <?= $approved ? 'tag-accent' : 'tag-neutral' ?>">
          <?= e(ucfirst($r['status'])) ?>
        </span>
        <span class="row-meta push"><?= e(timeAgo($r['created_at'])) ?></span>
      </div>

      <span class="row-meta">
        <?= e($r['department']) ?> · iminungkahi ni <?= e($r['requested_by_name']) ?>
        <?= $r['barangay_name'] ? '(' . e($r['barangay_name']) . ')' : '' ?>
      </span>

      <p style="margin:0;white-space:pre-wrap;font-size:13.5px"><?= e($r['reason']) ?></p>

      <?php if (array_filter($r['keywords'])): ?>
        <div class="stack" style="gap:6px">
          <span class="page-kicker">Mga iminungkahing keyword</span>
          <?php foreach (['HIGH','MEDIUM','LOW'] as $tier): ?>
            <?php if (empty($r['keywords'][$tier])) continue; ?>
            <div class="cluster">
              <span class="tag <?= $tier === 'HIGH' ? 'tag-accent' : 'tag-neutral' ?>"><?= e($tier) ?></span>
              <?php foreach ($r['keywords'][$tier] as $kw): ?>
                <span class="tag tag-outline"><?= e($kw) ?></span>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($r['comments']): ?>
        <div class="stack" style="gap:8px;border-top:2px solid var(--color-divider);padding-top:12px">
          <span class="page-kicker">
            <?= count($r['comments']) === 1 ? '1 comment' : count($r['comments']) . ' comments' ?>
          </span>
          <?php foreach ($r['comments'] as $c): ?>
            <div style="border-left:3px solid var(--color-divider);padding-left:12px">
              <span class="row-meta">
                <?= e($c['author_name']) ?>
                <?= $c['barangay_name'] ? ' · ' . e($c['barangay_name']) : '' ?>
                · <?= e(timeAgo($c['created_at'])) ?>
              </span>
              <p style="margin:2px 0 0;font-size:13.5px"><?= e($c['body']) ?></p>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($r['review_note']): ?>
        <p class="timeline-internal" style="margin:0">
          <strong>Desisyon:</strong> <?= e($r['review_note']) ?>
        </p>
      <?php endif; ?>

      <?php if ($canComment && $r['status'] === 'pending'): ?>
        <form method="post" action="<?= url($rp . '/categories/comment') ?>" class="stack"
              style="border-top:2px solid var(--color-divider);padding-top:12px;gap:8px">
          <?= csrfField() ?>
          <input type="hidden" name="request_id" value="<?= e($r['id']) ?>">
          <div class="field">
            <label for="cmt-<?= e($r['id']) ?>">Magkomento</label>
            <textarea class="input" id="cmt-<?= e($r['id']) ?>" name="body" required
                      style="min-height:72px"
                      placeholder="Ganito rin po ba ang nangyayari sa inyong barangay?"></textarea>
          </div>
          <div><button type="submit" class="btn btn-secondary">Ipadala ang komento</button></div>
        </form>
      <?php endif; ?>

      <?php if ($canDecide && $r['status'] === 'pending'): ?>
        <form method="post" action="<?= url('superadmin/category-requests/decide') ?>" class="stack"
              style="border-top:2px solid var(--color-accent);padding-top:12px;gap:10px"
              data-confirm-submit="Aaprubahan ito para sa buong lungsod. Magpatuloy?">
          <?= csrfField() ?>
          <input type="hidden" name="request_id" value="<?= e($r['id']) ?>">

          <span class="page-kicker">Mga watawat ng kategorya</span>
          <div class="cluster">
            <label class="checkbox">
              <input type="checkbox" name="is_confidential" value="1">
              <span>Kompidensyal (tulad ng VAWC)</span>
            </label>
            <label class="checkbox">
              <input type="checkbox" name="always_high" value="1">
              <span>Laging HIGH severity</span>
            </label>
            <label class="checkbox">
              <input type="checkbox" name="auto_low" value="1">
              <span>Auto LOW kung dokumento lang</span>
            </label>
            <label class="checkbox">
              <input type="checkbox" name="no_high" value="1">
              <span>Walang HIGH tier</span>
            </label>
          </div>

          <div class="field">
            <label for="note-<?= e($r['id']) ?>">Note sa desisyon</label>
            <input class="input" id="note-<?= e($r['id']) ?>" name="note"
                   placeholder="Makikita ng nagmungkahi at ng mga nagkomento.">
          </div>

          <div class="cluster">
            <button type="submit" name="decision" value="approve" class="btn btn-primary">
              Approve at ilabas sa lahat
            </button>
            <button type="submit" name="decision" value="reject" class="btn btn-secondary">
              Reject
            </button>
          </div>
        </form>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>

  <?php if (!$requests): ?>
    <div class="empty">
      <p class="empty-title">Walang iminungkahing kategorya.</p>
      <p class="empty-note">Makikita rito ang mga mungkahi mula sa lahat ng barangay.</p>
    </div>
  <?php endif; ?>
</div>
