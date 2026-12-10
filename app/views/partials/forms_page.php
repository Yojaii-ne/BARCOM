<?php
/**
 * Forms — a gallery of what may be used, and the requests that change it.
 *
 * Two tabs, each with the five case stages as subtabs. The gallery is files
 * people actually print; the requests tab is the argument about what those
 * files should say. Keeping them apart means nobody prints a draft.
 *
 * $canPropose and $canComment are the Admin; $canDecide is the Superadmin.
 */
$rp         = $routePrefix;
$canPropose = $canPropose ?? false;
$canComment = $canComment ?? false;
$canDecide  = $canDecide  ?? false;

$states = $tab === 'gallery'
        ? ['active' => 'Aktibo', 'archived' => 'Naka-archive']
        : ['pending' => 'Pending', 'approved' => 'Approved',
           'rejected' => 'Rejected', 'archived' => 'Archived'];

$statusTag = function (string $status): array {
    return match ($status) {
        'approved' => ['Approved by Superadmin', 'background:var(--color-text);color:var(--color-bg)'],
        'rejected' => ['Rejected', 'background:var(--color-surface);color:color-mix(in srgb,var(--color-text) 70%,transparent)'],
        default    => ['For Superadmin approval', 'background:var(--color-bg);color:var(--color-accent-700);outline:1px solid var(--color-divider)'],
    };
};

$qs = fn(array $extra = []) => http_build_query(array_merge([
        'tab' => $tab, 'type' => $formType, 'state' => $state, 'sort' => $sort,
      ], $extra));
?>
<main class="page">

  <div>
    <h2 class="page-title" style="margin:0 0 4px">Forms</h2>
    <p class="page-sub">
      Mga file na ginagamit sa mga kaso. Ang naaprubahan ay maaaring tingnan,
      i-download o i-print. Ang IDL ay nasa Incidents board, hindi dito.
    </p>
  </div>

  <!-- Two tabs. -->
  <div style="display:flex;gap:2px;background:var(--color-divider);align-self:flex-start">
    <?php foreach (['gallery'=>'Forms Gallery','requests'=>'Forms Requests'] as $key => $label): ?>
      <a href="<?= url($rp . '/forms') ?>?tab=<?= e($key) ?>&type=<?= e($formType) ?>"
         style="padding:13px 22px;min-height:48px;display:flex;align-items:center;text-decoration:none;
                font-family:var(--font-heading);font-weight:800;font-size:14px;
                background:<?= $tab === $key ? 'var(--color-accent)' : 'var(--color-bg)' ?>;
                color:<?= $tab === $key ? 'var(--color-bg)' : 'var(--color-text)' ?>">
        <?= e($label) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- The five case stages, as subtabs under whichever tab is open. -->
  <div style="display:flex;flex-wrap:wrap;gap:2px;background:var(--color-divider);align-self:flex-start">
    <?php foreach (FormProposal::TYPES as $t): $on = $formType === $t; ?>
      <a href="<?= url($rp . '/forms') ?>?<?= $qs(['type' => $t]) ?>"
         style="padding:9px 14px;min-height:40px;display:flex;align-items:center;text-decoration:none;
                font-family:var(--font-heading);font-weight:800;font-size:12.5px;
                background:<?= $on ? 'var(--color-text)' : 'var(--color-bg)' ?>;
                color:<?= $on ? 'var(--color-bg)' : 'var(--color-text)' ?>">
        <?= e($t === 'Resolution' ? 'Resolutions' : $t) ?> (<?= (int) ($typeCounts[$t] ?? 0) ?>)
      </a>
    <?php endforeach; ?>
  </div>

  <form method="get" action="<?= formAction($rp . '/forms') ?>"
        style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;max-width:520px">
    <?= routeField($rp . '/forms') ?>
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <input type="hidden" name="type" value="<?= e($formType) ?>">
    <div class="field">
      <label for="state">Ipakita</label>
      <select class="input" style="min-height:46px" id="state" name="state" data-autosubmit>
        <?php foreach ($states as $key => $label): ?>
          <option value="<?= e($key) ?>" <?= $state === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="sort">Sort</label>
      <select class="input" style="min-height:46px" id="sort" name="sort" data-autosubmit>
        <option value="Newest" <?= $sort === 'Newest' ? 'selected' : '' ?>>Newest first</option>
        <option value="Oldest" <?= $sort === 'Oldest' ? 'selected' : '' ?>>Oldest first</option>
      </select>
    </div>
  </form>

  <?php if ($tab === 'gallery'): ?>
    <?php include VIEW_PATH . '/partials/forms_gallery.php'; ?>
  <?php else: ?>
    <?php include VIEW_PATH . '/partials/forms_requests.php'; ?>
  <?php endif; ?>

</main>
