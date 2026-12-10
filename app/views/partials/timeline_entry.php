<?php
/**
 * One timeline entry.
 *
 * Split out so the collapsed "See more" block renders identically to the
 * visible ones — two copies of this markup would drift the first time an
 * entry gained a field.
 */
$t = $tItem ?? $t;
$verbs = $verbs ?? [];
$extraNotes = $extraNotes ?? [];
$entryFiles = $entryFiles ?? [];
$showInternal = $showInternal ?? false;
$iirBase = $iirBase ?? null;
$apptBase = $apptBase ?? null;
$sheetsByUpdate = $sheetsByUpdate ?? [];

// Computed here rather than inherited from the loop that used to own this
// markup: the collapsed entries are rendered from a different loop, and an
// undefined name there is a warning on every long case.
$isRepeat = $t['to_status'] && $t['from_status'] && $t['from_status'] === $t['to_status'];
$eid      = (int) $t['id'];

// Did this update bring paperwork with it?
//
// Marked in red on the line, and said in words beside it. Some updates are
// not meant to carry a file — a note, a re-categorisation — so the marker is
// a prompt to look, not an accusation: the label says only that nothing was
// attached, which is a fact rather than a fault.
$hasFiles   = !empty($entryFiles[$eid]);
$dotColour  = $hasFiles ? 'var(--color-accent)' : 'var(--tone-red-fg, #a3282d)';
?>
    <div style="padding:0 0 20px;display:flex;flex-direction:column;gap:4px;position:relative">
      <span style="position:absolute;left:-23px;top:5px;width:10px;height:10px;background:<?= $dotColour ?>"
            title="<?= e($hasFiles ? t('Has an attachment') : t('No attachment')) ?>"></span>

      <?php if (!$hasFiles): ?>
        <span class="tl-noattach"><?= e(t('No Attachment')) ?></span>
      <?php endif; ?>

      <span style="font-size:11px;letter-spacing:0.06em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
        <?= e(strtoupper(date('M j, Y · g:i A', strtotime($t['created_at'])))) ?>
        <?= $t['actor_name'] ? ' — ' . e(strtoupper($t['actor_name'])) : '' ?>
      </span>

      <span style="font-family:var(--font-heading);font-weight:800;font-size:15px">
        <?php
          // A headline composed when the action happened wins over anything
          // worked out from the phase columns now: it names the category and
          // the people as they were at the time, which is what a record of a
          // moment should say.
          if (!empty($t['headline'])) {
              echo e($t['headline']);
          } elseif (isset($verbs[$t['action']]) && !$t['to_status']) {
              echo $verbs[$t['action']];
          } elseif ($t['to_status'] && $t['from_status'] && !$isRepeat) {
              echo e($t['from_status'] . ' → ' . $t['to_status']);
          } elseif ($t['to_status']) {
              echo e($t['to_status']);
          } elseif (isset($verbs[$t['action']])) {
              echo $verbs[$t['action']];
          } else {
              echo e(ucfirst(str_replace('_', ' ', $t['action'])));
          }
        ?>
        <?php if ($isRepeat): ?>
          <!-- Says why the same phase appears twice, rather than looking like a bug. -->
          <span class="tag tag-neutral" style="font-size:10.5px;padding:3px 8px;margin-left:4px">muli</span>
        <?php endif; ?>
        <?php if (empty($t['headline']) && $t['to_status'] && isset($verbs[$t['action']])
                  && !in_array($t['action'], ['status_change','phase_change'], true)): ?>
          <!-- Both facts matter: what happened, and where it left the case. -->
          <span class="tag tag-neutral" style="font-size:10.5px;padding:3px 8px;margin-left:4px">
            <?= $verbs[$t['action']] ?>
          </span>
        <?php endif; ?>
      </span>

      <?php if (!empty($t['note'])): ?>
        <span style="font-size:13.5px;color:color-mix(in srgb,var(--color-text) 70%,transparent);text-wrap:pretty">
          <?= e($t['note']) ?>
        </span>
      <?php endif; ?>

      <?php if ($showInternal && !empty($t['internal_note'])): ?>
        <span style="font-size:13px;color:color-mix(in srgb,var(--color-text) 62%,transparent);border-left:3px solid var(--color-divider);padding-left:10px">
          <strong>Internal:</strong> <?= e($t['internal_note']) ?>
        </span>
      <?php endif; ?>

      <?php // The extra notes, each labelled with who may read it. Staff see
            // both kinds; the resident's query has already filtered theirs. ?>
      <?php foreach ($notes as $n): ?>
        <div style="border-left:3px solid <?= $n['visible_to_resident']
                     ? 'var(--color-accent)' : 'var(--color-divider)' ?>;
                    padding-left:10px;margin-top:2px;display:flex;flex-direction:column;gap:2px">
          <?php if ($showInternal): ?>
            <span style="font-size:10.5px;letter-spacing:0.06em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
              <?= $n['visible_to_resident'] ? 'Nakikita ng residente' : 'Staff lamang' ?>
            </span>
          <?php endif; ?>
          <span style="font-size:13.5px;color:color-mix(in srgb,var(--color-text) 70%,transparent);text-wrap:pretty">
            <?= e($n['body']) ?>
          </span>
        </div>
      <?php endforeach; ?>

      <?php // Files that arrived with this entry, shown beside the note that
            // explains them rather than in one undifferentiated pile. ?>
      <?php // The form this entry filed, if it filed one. Shown here rather
            // than on a page of its own: "what did that monitoring visit
            // find" is a question about this entry, and sending the reader
            // elsewhere to answer it loses their place in the history. ?>
      <?php $sheet = $sheetsByUpdate[$eid] ?? null; ?>
      <?php if ($sheet && $showInternal): ?>
        <details class="see-more">
          <summary>View details — <?= e($sheet['kind']) ?></summary>
          <div class="see-more-body">
            <div class="kv-list">
              <?php foreach ($sheet['rows'] as $k => $v): ?>
                <?php if ($v === null || $v === '') continue; ?>
                <div class="kv">
                  <span class="kv-k"><?= e($k) ?></span>
                  <span class="kv-v" style="white-space:pre-wrap"><?= e($v) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
            <?php if ($sheet['kind'] === 'Monitoring Sheet'): ?>
              <span class="row-note">Para sa staff lamang ang sheet na ito.</span>
            <?php endif; ?>
          </div>
        </details>
      <?php endif; ?>

      <?php if ($files): ?>
        <details class="timeline-details" style="margin-top:6px">
          <summary style="cursor:pointer;font-size:12.5px;color:var(--color-accent-700);
                          font-family:var(--font-heading);font-weight:700">
            View details<?= count($files) > 1 ? ' (' . count($files) . ')' : '' ?>
          </summary>
          <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px">
          <?php foreach ($files as $f): ?>
            <a class="btn btn-secondary"
               style="min-height:40px;font-size:12.5px;max-width:100%"
               href="<?= url('uploads/' . $f['file_path']) ?>" target="_blank" rel="noopener">
              <?= ($f['capture_type'] ?? '') === 'camera' ? '📷' : '📎' ?>
              <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                <?= e($f['file_name'] ?: 'Attachment') ?>
              </span>
            </a>
          <?php endforeach; ?>
          </div>
        </details>
      <?php endif; ?>

      <?php if ($hasIir && $iirBase): ?>
        <a class="btn btn-ghost" style="align-self:flex-start;padding-left:0;min-height:40px"
           href="<?= url($iirBase . '/' . (int) $t['ref_id']) ?>">View detailed page →</a>
      <?php endif; ?>

      <?php if ($hasAppt && $apptBase): ?>
        <a class="btn btn-ghost" style="align-self:flex-start;padding-left:0;min-height:40px"
           href="<?= url($apptBase . '/' . (int) $t['ref_id']) ?>">View detailed page →</a>
      <?php endif; ?>
    </div>
