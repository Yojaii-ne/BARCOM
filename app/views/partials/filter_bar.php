<?php
/**
 * Filter bar — search box above a responsive row of dropdowns.
 *
 * Every list screen in the design carries one, so it is defined once here
 * rather than re-typed per screen. Include it with $filter set:
 *
 *   $filter = [
 *     'action'      => url('client/track'),
 *     'search'      => ['name'=>'q', 'value'=>$search,
 *                       'placeholder'=>'Search tracking number, category, location…'],
 *     'selects'     => [
 *        ['name'=>'status', 'label'=>'Status', 'value'=>$status,
 *         'options'=>['' => 'All statuses'] + array_combine($statuses, $statuses)],
 *     ],
 *     'count'       => count($rows),
 *     'count_label' => 'complaint entries',
 *   ];
 *   include VIEW_PATH . '/partials/filter_bar.php';
 *
 * The form submits by GET, so a filtered view has its own URL: staff can
 * bookmark "Ongoing, my category" or paste it to a colleague. The selects
 * auto-submit; the search box submits on Enter, and a visible button is kept
 * for anyone who does not know that.
 */
$fAction     = $filter['action'];
$fSearch     = $filter['search']  ?? null;
$fSelects    = $filter['selects'] ?? [];
$fCount      = $filter['count']       ?? null;
$fCountLabel = $filter['count_label'] ?? 'results';
$fHidden     = $filter['hidden']      ?? [];   // values to carry through
?>
<?php // The route travels as a field when it lives in the query string:
      // a GET form replaces the query string with its own fields, which
      // would otherwise wipe the route out and land on the landing page. ?>
<form method="get" action="<?= e($fRoute ?? '') !== '' ? formAction($fRoute) : e($fAction) ?>" class="filter-bar">
  <?= ($fRoute ?? '') !== '' ? routeField($fRoute) : '' ?>
  <?php foreach ($fHidden as $hk => $hv): ?>
    <input type="hidden" name="<?= e($hk) ?>" value="<?= e($hv) ?>">
  <?php endforeach; ?>

  <?php if ($fSearch): ?>
    <div class="filter-search">
      <input class="input" type="search"
             name="<?= e($fSearch['name']) ?>"
             value="<?= e($fSearch['value'] ?? '') ?>"
             placeholder="<?= e($fSearch['placeholder'] ?? 'Search…') ?>"
             aria-label="<?= e($fSearch['placeholder'] ?? 'Search') ?>">
      <button type="submit" class="btn btn-secondary filter-search-btn">Search</button>
    </div>
  <?php endif; ?>

  <?php if ($fSelects): ?>
    <div class="filter-selects">
      <?php foreach ($fSelects as $sel): ?>
        <div class="field">
          <label for="filter-<?= e($sel['name']) ?>"><?= e($sel['label']) ?></label>
          <select class="input" id="filter-<?= e($sel['name']) ?>"
                  name="<?= e($sel['name']) ?>" data-autosubmit>
            <?php foreach ($sel['options'] as $value => $label): ?>
              <option value="<?= e($value) ?>"
                <?= (string) ($sel['value'] ?? '') === (string) $value ? 'selected' : '' ?>>
                <?= e($label) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</form>

<?php if ($fCount !== null): ?>
  <div class="filter-count">
    <span class="page-kicker"><?= (int) $fCount ?> <?= e($fCountLabel) ?></span>
    <?php
      // Offer a reset only when something is actually filtering the list,
      // so the control is not permanent furniture.
      $isFiltered = !empty($fSearch['value']);
      foreach ($fSelects as $sel) {
          if (($sel['value'] ?? '') !== '') $isFiltered = true;
      }
    ?>
    <?php if ($isFiltered): ?>
      <a class="btn btn-ghost" href="<?= e($fAction) ?><?= $fHidden ? '?' . http_build_query($fHidden) : '' ?>">
        Clear filters
      </a>
    <?php endif; ?>
  </div>
<?php endif; ?>
