<?php
/**
 * The action panel: one button per action the workflow allows, each opening
 * its dialog. Shared by the Employee and the Admin.
 *
 * A restricted case shows the hint instead of buttons — the case belongs to
 * the Admin's queue until they decide.
 */
$rp = $routePrefix;
$restricted = (bool) $complaint['is_restricted'];
// A pending withdrawal is separate work on the same case: the case keeps its
// phase, and these buttons decide the request rather than the case.
?>
<?php
  /*
   * Where an escalation stands, above the panel.
   *
   * Forwarded means staff have asked; Escalated means the Admin agreed and it
   * went out; Returned means the Admin sent it back. Once the case is being
   * worked again the banner goes, because it no longer describes the present
   * — the timeline keeps the history, which is its job.
   */
  $escalation = null;
  if (!empty($complaint['forwarded_agency'])) {
      $phase = $complaint['phase'];
      $sub   = $complaint['sub_status'] ?? null;

      // Disposition/Escalated is staff having asked; Archive/Referred is the
      // Admin having agreed and the case having gone out. Anywhere else the
      // banner is dropped, because it would describe a decision the case has
      // since moved past — the timeline keeps that history, which is its job.
      $escalation = match (true) {
          $phase === 'Approving' && ($complaint['pending_verdict'] ?? '') === 'Escalated'
              => [$complaint['forwarded_agency'] . ' to be approved for escalation',
                  'var(--color-surface)'],
          in_array($phase, ['Disposed','Archived'], true) && $sub === 'Escalated'
              => [$complaint['forwarded_agency'] . ' approved for escalation',
                  'var(--color-accent-100)'],
          default => null,
      };
  }
?>
<?php if ($escalation): ?>
  <div class="box" style="background:<?= $escalation[1] ?>">
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
      <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
        Respective city agency
      </span>
    </div>
    <span style="font-family:var(--font-heading);font-weight:800;font-size:16px;text-wrap:pretty">
      <?= e($escalation[0]) ?>
    </span>
  </div>
<?php endif; ?>

<?php if ($complaint['phase'] === 'Withdrawal'): ?>
  <!--
    Withdrawal is a stage now, so its buttons come from the action panel below
    like any other stage's. What stays here is the context those buttons need:
    what the resident said, and where the case will go back to if the request
    is refused.
  -->
  <div class="box box-accent">
    <div>
      <h6 style="margin:0 0 3px"><?= e(t('The resident asked to withdraw this')) ?></h6>
      <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent);text-wrap:pretty">
        Hindi pa ito tapos hangga't walang desisyon dito.
        <?php if (!empty($complaint['previous_status'])): ?>
          Kung tatanggihan, babalik ito sa <strong><?= e($complaint['previous_status']) ?></strong>.
        <?php endif; ?>
        <?php if (!empty($complaint['withdrawal_note'])): ?>
          <br>Dahilan: <?= e($complaint['withdrawal_note']) ?>
        <?php endif; ?>
      </span>
    </div>
  </div>
<?php endif; ?>

<?php if ($complaint['phase'] === 'Approving' && !empty($complaint['pending_verdict'])): ?>
  <!--
    The Admin has to know what they are approving. The verdict was chosen when
    staff pressed Dispose; showing it here means the decision being approved is
    the decision that was made.
  -->
  <div class="box box-accent">
    <div>
      <h6 style="margin:0 0 3px">
        Pasya ng staff: <?= e($complaint['pending_verdict']) ?>
      </h6>
      <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent);text-wrap:pretty">
        <?= $complaint['sub_status'] === 'Returned'
              ? 'Ibinalik ito sa staff. Kailangan ng bagong aksyon bago ulit isumite.'
              : 'Hinihintay ang pag-apruba ng Admin bago ito tuluyang tapusin.' ?>
      </span>
    </div>
  </div>
<?php endif; ?>

<?php if ($actions): ?>

  <div class="box">
    <h6 style="margin:0"><?= e(t('Action Panel')) ?></h6>
    <div class="cluster">
      <?php foreach ($actions as $name => $def):
              $slug = preg_replace('/\W/', '', $name) . '-' . (int) $complaint['id']; ?>
        <button type="button"
                class="btn <?= $name === 'Proceed' ? 'btn-primary' : 'btn-secondary' ?>"
                style="min-height:48px"
                data-dialog-open="<?= e($slug) ?>">
          <?= e(t($def['label'])) ?>
        </button>
      <?php endforeach; ?>
    </div>
    <p class="row-note" style="margin:0">
      <?= e(t(Phase::describe($complaint['phase']))) ?>
    </p>
  </div>

  <?php include VIEW_PATH . '/partials/case_dialog.php'; ?>

<?php else: ?>
  <div class="box">
    <h6 style="margin:0">Walang magagawa sa phase na ito</h6>
    <p class="row-note" style="margin:0"><?= e(t(Phase::describe($complaint['phase']))) ?></p>
  </div>
<?php endif; ?>
