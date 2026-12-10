<?php
/**
 * Categories — four tabs over one dictionary.
 *
 * Dictionary is what the matcher actually uses. The three request tabs are
 * how it gets changed: an Admin asks, the other Admins comment, the
 * Superadmin decides. Staff read all of it, because a category that never
 * appears in their filters is something they need explained, not hidden.
 *
 * $canDecide is the Superadmin, $canRequest the Admin.
 */
$rp         = $routePrefix;
$canDecide  = $canDecide  ?? false;
$canRequest = $canRequest ?? false;

$tabs = [
  'dictionary'      => 'Diksyunaryo ng auto-categorization',
  'category'        => 'Category Request',
  'keyword'         => 'Keyword Request',
  'confidentiality' => 'Confidentiality Request',
];

// Dictionary is active/archived; a request is also pending/approved/rejected.
$states = $tab === 'dictionary'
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

/** The note box every decision carries, so a reason is never optional-by-omission. */
$noteField = function (string $id, string $placeholder) {
    ob_start(); ?>
    <div class="field">
      <label for="<?= e($id) ?>">Note</label>
      <textarea class="input" id="<?= e($id) ?>" name="note" style="min-height:64px"
                placeholder="<?= e($placeholder) ?>"></textarea>
    </div>
    <?php return ob_get_clean();
};
?>
<main class="page">

  <div>
    <span class="page-kicker">Categories</span>
    <h2 class="page-title" style="margin:4px 0 4px">Diksyunaryo ng auto-categorization.</h2>
    <p class="page-sub">
      Ang diksyunaryo ang tumutugma sa mga salita ng reklamo at incident.
      <?= $canDecide
            ? 'Kayo lang ang makakapag-apruba, mag-reject at mag-archive.'
            : ($canRequest
                ? 'Maaari kayong humiling ng pagbabago; ang Superadmin ang magpapasya.'
                : 'Basahin lamang — ang Admin ang humihiling at ang Superadmin ang nagpapasya.') ?>
    </p>
  </div>

  <div style="display:flex;flex-wrap:wrap;gap:2px;background:var(--color-divider);align-self:flex-start">
    <?php foreach ($tabs as $key => $label): $on = $tab === $key; ?>
      <a href="<?= url($rp . '/categories') ?>?tab=<?= e($key) ?>"
         style="padding:12px 18px;min-height:46px;display:flex;align-items:center;text-decoration:none;
                font-family:var(--font-heading);font-weight:800;font-size:13.5px;
                background:<?= $on ? 'var(--color-accent)' : 'var(--color-bg)' ?>;
                color:<?= $on ? 'var(--color-bg)' : 'var(--color-text)' ?>">
        <?= e($label) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <form method="get" action="<?= formAction($rp . '/categories') ?>" class="field" style="max-width:320px">
    <?= routeField($rp . '/categories') ?>
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <label for="state">Ipakita</label>
    <select class="input" style="min-height:46px" id="state" name="state" data-autosubmit>
      <?php foreach ($states as $key => $label): ?>
        <option value="<?= e($key) ?>" <?= $state === $key ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </form>

  <?php if ($tab === 'dictionary'): ?>
    <?php include VIEW_PATH . '/partials/cat_dictionary.php'; ?>
  <?php else: ?>
    <?php include VIEW_PATH . '/partials/cat_requests.php'; ?>
  <?php endif; ?>

</main>
