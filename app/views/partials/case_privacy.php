<?php
/**
 * Privacy Options — who owns this case.
 *
 * Its own section, and its own form. It was nested inside the action panel,
 * which meant two unrelated decisions shared one block: staff could not
 * change who a case belongs to without the buttons that move it sitting in
 * the way, and the privacy form disappeared entirely on any stage that
 * happened to offer no actions — Archived, for one, where reviewing who can
 * still read a closed case matters most.
 *
 * A private case is readable only by the assigned colleague, and by the Admin
 * and Superadmin — which is what keeps the setting reviewable rather than a
 * way to hide work.
 */
$rp    = $routePrefix;
$staff = $staff ?? [];

// Residents never see this. Everyone on staff does, at every stage.
if (Auth::role() === 'client') return;
?>
    <div class="box">
      <div style="display:flex;flex-direction:column;gap:3px">
        <h6 style="margin:0">Privacy Options</h6>
        <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent);text-wrap:pretty">
          Kapag private, ang itinalagang kawani lang ang makakabukas nito.
          Nananatiling nakikita ito ng Admin at Superadmin.
        </span>
      </div>

      <form method="post" action="<?= url($rp . '/case/privacy') ?>" class="form-grid">
        <?= csrfField() ?>
        <input type="hidden" name="complaint_id" value="<?= e($complaint['id']) ?>">

        <?php // Only staff this case would actually be visible to.
              //
              // A confidential case in a barangay where nobody holds that
              // desk offers nobody, and the control is replaced by a line
              // saying so: the Admin handles those themselves. An empty
              // dropdown would look broken, and a full one would let the
              // Admin assign somebody the case would then hide from — they
              // would hold a case they cannot open. ?>
        <?php $assignable = $assignableStaff ?? $staff; ?>
        <?php if ($assignable): ?>
        <div class="field">
          <label for="assign_to"><?= e(t('Assign to staff')) ?></label>
          <select class="input" style="min-height:46px" id="assign_to" name="assign_to">
            <option value="">— Buong desk —</option>
            <?php foreach ($assignable as $s): ?>
              <option value="<?= e($s['id']) ?>"
                <?= (int) $complaint['assigned_to'] === (int) $s['id'] ? 'selected' : '' ?>>
                <?= e($s['first_name'] . ' ' . $s['last_name']) ?><?= $s['position'] ? ' — ' . e($s['position']) : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php else: ?>
          <p class="row-note" style="margin:0;grid-column:1/-1">
            Walang staff na may access sa kategorya ng kasong ito, kaya ang Admin
            ang humahawak nito. Kapag nabigyan ng access ang isang staff sa
            kategoryang ito, lilitaw sila rito.
          </p>
        <?php endif; ?>

        <div class="field">
          <label for="privacy_note"><?= e(t('Reason (optional)')) ?></label>
          <input class="input" style="min-height:46px" id="privacy_note" name="privacy_note"
                 value="<?= e($complaint['privacy_note'] ?? '') ?>"
                 placeholder="Bakit kailangang i-private ito?">
        </div>

        <label class="radio field-wide">
          <input type="checkbox" name="is_private" value="1"
                 <?= !empty($complaint['is_private']) ? 'checked' : '' ?>>
          <span><?= e(t('Make this case private')) ?></span>
        </label>

        <div class="field-wide form-actions">
          <button type="submit" class="btn btn-secondary"><?= e(t('Save privacy settings')) ?></button>
          <?php if (!empty($complaint['is_private'])): ?>
            <span class="tag tag-neutral" style="align-self:center">
              Private — <?= e($complaint['assignee_name'] ?: 'walang itinalaga') ?>
            </span>
          <?php endif; ?>
        </div>
      </form>
    </div>

<?php // ── Who is on this case ──────────────────────────────────────────────
      // Assignment alone answers "whose case is it"; this answers "who has
      // touched it", which on a case handled over three weeks by four people
      // is the question actually being asked. Staff only — a resident sees
      // none of this. ?>
<?php $onCase = $staffOnCase ?? []; ?>
<?php if ($onCase): ?>
  <div class="box" style="display:flex;flex-direction:column;gap:10px">
    <div class="section-head">
      <h6 style="margin:0"><?= e(t('Assigned staff')) ?></h6>
      <span class="row-meta"><?= count($onCase) ?> on this case</span>
    </div>

    <div class="row-list">
      <?php foreach ($onCase as $person): ?>
        <div class="row" style="cursor:default">
          <span class="row-main">
            <span class="cluster">
              <span class="row-title"><?= e($person['name']) ?></span>
              <?php if ($person['assigned']): ?>
                <span class="tag tag-accent" style="font-size:10.5px"><?= e(t('Assigned')) ?></span>
              <?php endif; ?>
              <span class="tag tag-outline" style="font-size:10.5px"><?= e(ucfirst($person['role'])) ?></span>
            </span>
            <span class="row-meta">
              <?= $person['actions'] === 0
                    ? 'Wala pang naitalang aksyon'
                    : $person['actions'] . ' aksyon sa kasong ito' ?>
            </span>
          </span>
        </div>
      <?php endforeach; ?>
    </div>

    <p class="row-note" style="margin:0">
      Nakikita ng nakatalagang staff ang buong kaso at ang Activity Timeline nito,
      kahit hindi nila hawak ang kategorya.
    </p>
  </div>
<?php endif; ?>
