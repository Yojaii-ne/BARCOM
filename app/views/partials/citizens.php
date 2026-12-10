<?php
/**
 * Citizens — three tabs, as the specification lays them out.
 *
 *   Clients       registered residents, with ID verification
 *   Complainants  everyone who has filed, account or not
 *   Respondents   everyone named on a complaint, IDL or Monitoring Form
 *
 * Shared by the Employee, Admin and Superadmin. The Superadmin sees every
 * barangay; staff see their own.
 */
$rp = $routePrefix;
// Every barangay role may read a resident's record; only the Admin and
// Superadmin decide on the ID, which the record itself enforces.
$canOpenClients = $canOpenClients ?? true;
$clientCounts   = $clientCounts   ?? null;

/**
 * What each ID status is called on screen. The stored values are terse
 * because they are a database enum; these are what the barangay staff read.
 */
$idStatusLabel = [
    'none'     => 'None',
    'pending'  => 'Waiting for Verification',
    'verified' => 'Done Verification',
    'rejected' => 'Hindi natanggap — kailangang mag-upload muli',
];
?>
<main class="page page-wide">
  <div>
    <span class="page-kicker">Citizens</span>
    <h2 class="page-title"><?= e($scopeLabel) ?></h2>
  </div>

  <?php if ($tab === 'clients' && !empty($pendingIds)): ?>
    <div class="action-panel">
      <div class="action-panel-head">
        <span class="action-panel-title"><?= count($pendingIds) ?> ID ang naghihintay ng verification</span>
        <span class="action-panel-note">Kayo ang susunod na kikilos.</span>
      </div>
      <div class="row-list">
        <?php foreach ($pendingIds as $idr): ?>
          <div class="row" style="cursor:default;padding:13px var(--space-4)">
            <span class="row-main">
              <span class="row-title"><?= e($idr['resident_name']) ?></span>
              <span class="row-meta">
                <?= e($idr['id_type'] ?: 'Walang uri') ?> · <?= e(timeAgo($idr['created_at'])) ?>
              </span>
              <a class="btn btn-ghost" style="padding-left:0" target="_blank" rel="noopener"
                 href="<?= asset('uploads/' . $idr['file_path']) ?>">Tingnan ang ID →</a>
            </span>
            <span class="cluster">
              <?php foreach ([['verified','Verify','btn-primary'], ['rejected','Reject','btn-secondary']] as [$d, $label, $cls]): ?>
                <form method="post" action="<?= url($rp . '/citizens/verify') ?>">
                  <?= csrfField() ?>
                  <input type="hidden" name="id_record_id" value="<?= e($idr['id']) ?>">
                  <input type="hidden" name="decision" value="<?= e($d) ?>">
                  <button type="submit" class="btn <?= $cls ?>"
                    <?= $d === 'rejected' ? 'data-confirm="I-reject ang ID na ito?"' : '' ?>>
                    <?= e($label) ?>
                  </button>
                </form>
              <?php endforeach; ?>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <!-- Tabs -->
  <div class="cluster">
    <?php foreach (['clients'=>'Clients','complainants'=>'Complainants','respondents'=>'Respondents'] as $key => $label): ?>
      <a class="btn <?= $tab === $key ? 'btn-primary' : 'btn-secondary' ?>" style="min-height:46px"
         href="<?= url($rp . '/citizens') ?>?tab=<?= e($key) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>

  <?php if ($tab !== 'clients'): ?>
    <!-- Archived records are kept out of the way but stay reachable. -->
    <div class="cluster">
      <a class="btn btn-ghost<?= empty($filters['archived']) ? ' is-active-filter' : '' ?>"
         href="<?= url($rp . '/citizens') ?>?tab=<?= e($tab) ?>">Aktibo</a>
      <a class="btn btn-ghost<?= !empty($filters['archived']) ? ' is-active-filter' : '' ?>"
         href="<?= url($rp . '/citizens') ?>?tab=<?= e($tab) ?>&archived=1">Naka-archive</a>
    </div>
  <?php endif; ?>

  <?php if ($tab === 'clients' && $clientCounts !== null): ?>
    <!-- The size of the verification queue, before opening it. -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:2px;background:var(--color-divider)">
      <?php foreach (['none'=>'Registered','pending'=>'Unverified','verified'=>'Verified'] as $key => $label): ?>
        <a href="<?= url($rp . '/citizens') ?>?tab=clients&state=<?= e($key) ?>"
           style="padding:16px;text-decoration:none;display:flex;flex-direction:column;gap:4px;
                  background:<?= $clientState === $key ? 'var(--color-accent-100)' : 'var(--color-bg)' ?>">
          <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
            <?= e($label) ?>
          </span>
          <span style="font-family:var(--font-heading);font-weight:800;font-size:26px;line-height:1">
            <?= (int) $clientCounts[$key] ?>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($tab === 'clients'): ?>
    <!-- Sub-tabs: the registration and verification states. -->
    <div class="cluster">
      <?php foreach (['none'=>'Registered','pending'=>'Unverified','verified'=>'Verified'] as $key => $label): ?>
        <a class="btn btn-ghost<?= $clientState === $key ? ' is-active-filter' : '' ?>"
           href="<?= url($rp . '/citizens') ?>?tab=clients&state=<?= e($key) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php
    $selects = [
      ['name'=>'sort', 'label'=>'Filter', 'value'=>$filters['sort'],
       'options'=>['A-Z'=>'A–Z', 'Z-A'=>'Z–A', 'Newest'=>'Newest first', 'Oldest'=>'Oldest first']],
    ];
    if (!empty($barangays)) {
        $opts = ['' => 'All barangays'];
        foreach ($barangays as $b) { $opts[$b['id']] = $b['name']; }
        $selects[] = ['name'=>'barangay', 'label'=>'Barangay sa home address',
                      'value'=>$filters['barangay'] ?: '', 'options'=>$opts];
    }
    $filter = [
      'action' => url($rp . '/citizens'),
      'search' => ['name'=>'q', 'value'=>$filters['search'],
                   'placeholder'=>'Search name, contact number, address…'],
      'selects' => $selects,
      'hidden'  => ['tab' => $tab]
                   + ($tab === 'clients' ? ['state' => $clientState] : [])
                   + (!empty($filters['archived']) ? ['archived' => '1'] : []),
      'count'       => count($people),
      'count_label' => $tab === 'clients' ? 'residente' : ($tab === 'complainants' ? 'complainants' : 'respondents'),
    ];
    include VIEW_PATH . '/partials/filter_bar.php';
  ?>

  <table class="data-table">
    <thead>
      <tr>
        <th>Pangalan</th>
        <?php if ($tab === 'clients'): ?><th>Email</th><?php endif; ?>
        <th>Contact</th>
        <th>Barangay</th>
        <th><?= $tab === 'respondents' ? 'Kasong kinasangkutan' : 'Reklamo' ?></th>
        <?php if ($tab === 'clients'): ?>
          <th>ID status</th>
        <?php else: ?>
          <th>Oras ng huling edit</th>
          <th>Sino ang nag-edit</th>
        <?php endif; ?>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($people as $p): ?>
        <tr>
          <td>
            <?php if ($tab === 'clients'): ?>
              <?php if ($canOpenClients): ?>
                <a href="<?= url($rp . '/client/' . $p['id']) ?>?state=<?= e($clientState) ?>"
                   style="font-family:var(--font-heading);font-weight:800;color:var(--color-accent-700)">
                  <?= e(trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? ''))) ?>
                </a>
              <?php else: ?>
                <strong><?= e(trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? ''))) ?></strong>
              <?php endif; ?>
            <?php else: ?>
              <!-- Opens the demographic record, which staff can edit or archive. -->
              <a href="<?= url($rp . '/citizens/person/' . $p['id']) ?>?tab=<?= e($tab) ?>"
                 style="font-family:var(--font-heading);font-weight:800;color:var(--color-accent-700)">
                <?= e($p['full_name']) ?>
              </a>
              <?php if (empty($p['account_id'])): ?>
                <br><span class="row-meta">Walang account</span>
              <?php endif; ?>
            <?php endif; ?>
          </td>
          <?php if ($tab === 'clients'): ?>
            <td><?= e($p['email'] ?? '') ?></td>
          <?php endif; ?>
          <td><?= e($p['contact_no'] ?? '—') ?></td>
          <td><?= e($p['barangay_name'] ?? '—') ?></td>
          <td><?= (int) ($p['case_count'] ?? $p['complaint_count'] ?? 0) ?></td>
          <?php if ($tab === 'clients'): ?>
            <?php $st = $p['id_status'] ?? 'none'; ?>
            <td>
              <span class="tag <?= $st === 'verified' ? 'tag-accent' : 'tag-outline' ?>">
                <?= e($idStatusLabel[$st] ?? ucfirst($st)) ?>
              </span>
            </td>
          <?php else: ?>
            <td style="white-space:nowrap">
              <?= !empty($p['updated_at'])
                    ? e(date('M j, Y · g:i A', strtotime($p['updated_at'])))
                    : '—' ?>
            </td>
            <td>
              <?php if (!empty($p['edited_by_name'])): ?>
                <?= e($p['edited_by_name']) ?>
                <?php if (!empty($p['edited_by_position'])): ?>
                  <br><span class="row-meta"><?= e($p['edited_by_position']) ?></span>
                <?php endif; ?>
              <?php else: ?>
                <span class="row-meta">Awtomatiko mula sa form</span>
              <?php endif; ?>
            </td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>

      <?php if (!$people): ?>
        <tr><td colspan="7"><div class="empty">
          <p class="empty-title">Walang nahanap.</p>
          <p class="empty-note">
            <?php if ($tab === 'respondents'): ?>
              Nabubuo ang listahang ito mula sa mga pangalang naitala sa complaint, IDL at Monitoring Form.
            <?php elseif ($tab === 'complainants'): ?>
              Nabubuo ang listahang ito mula sa mga nagsumite ng reklamo at sa IDL.
            <?php else: ?>
              Subukang baguhin ang search o ang filter.
            <?php endif; ?>
          </p>
        </div></td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</main>
