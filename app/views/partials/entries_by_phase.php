<?php
/**
 * Entry list by stage — the cases behind one board card.
 *
 * Sort, Show and Category are on every stage. Beyond those, each stage offers
 * the extra question worth asking about it — Scheduling what the schedule is
 * waiting for, Proceedings the kind of proceeding, Disposed the verdict —
 * and those come from config/phases.php rather than being branched on here,
 * so the page cannot offer a filter the model does not implement.
 *
 * $barangays and $scopes are passed only by the roles that have them.
 */
$rp           = $routePrefix ?? 'employee';
$barangays    = $barangays ?? [];
$scopes       = $scopes ?? [];
$stageFilters = $stageFilters ?? [];
// Only the Superadmin filters by barangay; the other roles are already scoped
// to their own. Defaulted rather than assumed, because the closure below
// captures it by value and an undefined name there is a warning on every
// employee and admin page load.
$barangayId   = $barangayId ?? null;

[$bg, $fg] = Phase::colors($phase);

$route = $rp . '/cases/phase/' . Phase::slug($phase);
$url   = url($route);

// Every filter currently in force, so a link can change one and keep the rest.
$qs = function (array $extra = []) use ($tab, $filters, $stageFilters, $barangayId) {
    $base = [
        'tab'        => $tab,
        'q'          => $filters['search'],
        'sort'       => $filters['sort'],
        'category'   => $filters['category'] === 'none' ? 'none' : ($filters['category'] ?: ''),
        'scope'      => ($filters['scope'] ?? 'All cases') !== 'All cases' ? $filters['scope'] : '',
        'barangay'   => $barangayId ?? '',
    ];
    foreach (array_keys($stageFilters) as $key) {
        $base[$key] = $filters[$key === 'status' ? 'sub_status' : $key] ?? '';
    }
    return http_build_query(array_filter(array_merge($base, $extra),
                            fn ($v) => $v !== '' && $v !== null));
};

// The paperwork each case carries, fetched once for the rows on this page.
//
// Done here rather than in four controllers: every entry list renders through
// this one partial, and a summary wired per controller is a summary that goes
// missing from whichever list somebody adds next.
$docSummaries = [];
if (!empty($complaints)) {
    $summaryModel = new Complaint();
    foreach ($complaints as $__c) {
        $docSummaries[(int) $__c['id']] = $summaryModel->documentSummary((int) $__c['id']);
    }
}
// The newest generated form on each case, for its row.
$latestForms = in_array(Auth::role(), ['employee', 'admin', 'superadmin'], true) && !empty($complaints)
    ? CaseForms::latestPerCase(array_column($complaints, 'id')) : [];
?>
<main class="page page-wide">

  <a class="btn btn-ghost" style="align-self:flex-start;min-height:44px"
     href="<?= url($rp . '/cases') ?>?tab=<?= e($tab) ?>">← Cases Board</a>

  <div>
    <span class="page-kicker">Entry list by stage</span>
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:4px">
      <h2 class="page-title" style="margin:0"><?= e($phase) ?></h2>
      <span class="tag" style="background:<?= $bg ?>;color:<?= $fg ?>">
        <?= count($complaints) ?> <?= count($complaints) === 1 ? 'case' : 'cases' ?>
      </span>
      <span class="tag tag-outline"><?= e(Phase::boardOf($phase, $caseType) ?? '') ?></span>
    </div>
    <p class="page-sub" style="text-wrap:pretty"><?= e(Phase::describe($phase)) ?></p>
  </div>

  <!-- ── Filters ─────────────────────────────────────────────────────────── -->
  <form method="get" action="<?= formAction($route) ?>" style="display:flex;flex-direction:column;gap:12px">
    <?= routeField($route) ?>
    <input type="hidden" name="tab" value="<?= e($tab) ?>">

    <div class="field">
      <label for="q">Search</label>
      <div style="display:flex;gap:8px;align-items:flex-end">
        <input class="input" style="min-height:var(--control-h);flex:1" type="search" id="q" name="q"
               value="<?= e($filters['search']) ?>"
               placeholder="Tracking number, complainant, staff, date, category…">
        <button type="submit" class="btn btn-secondary" style="min-height:48px;flex:none">Search</button>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px">

      <?php // Sort. A select rather than the old toggle, so it reads the same
            // as every other filter beside it. ?>
      <div class="field">
        <label for="sort">Sort</label>
        <select class="input" style="min-height:46px" id="sort" name="sort" data-autosubmit>
          <option value="Newest" <?= $filters['sort'] === 'Newest' ? 'selected' : '' ?>>Newest first</option>
          <option value="Oldest" <?= $filters['sort'] === 'Oldest' ? 'selected' : '' ?>>Oldest first</option>
        </select>
      </div>

      <?php if ($scopes): ?>
        <div class="field">
          <label for="scope">Show</label>
          <select class="input" style="min-height:46px" id="scope" name="scope" data-autosubmit>
            <?php foreach ($scopes as $sc): ?>
              <option value="<?= e($sc) ?>" <?= ($filters['scope'] ?? '') === $sc ? 'selected' : '' ?>>
                <?= e($sc) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <?php if ($barangays): ?>
        <div class="field">
          <label for="barangay">Barangay</label>
          <select class="input" style="min-height:46px" id="barangay" name="barangay" data-autosubmit>
            <option value="">All barangays</option>
            <?php foreach ($barangays as $b): ?>
              <option value="<?= e($b['id']) ?>" <?= (int) ($barangayId ?? 0) === (int) $b['id'] ? 'selected' : '' ?>>
                <?= e($b['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <?php // The stage's own filters, in the order config declares them.
            // 'status' posts as `status` and is read back as sub_status,
            // which is the column it actually matches. ?>
      <?php foreach ($stageFilters as $key => $def):
              $name     = $key;
              $selected = $filters[$key === 'status' ? 'sub_status' : $key] ?? ''; ?>
        <div class="field">
          <label for="f-<?= e($key) ?>"><?= e($def['label']) ?></label>
          <select class="input" style="min-height:46px" id="f-<?= e($key) ?>"
                  name="<?= e($name) ?>" data-autosubmit>
            <option value="">
              <?= $key === 'proceeding' || $key === 'verdict' ? 'All types'
                  : ($key === 'origin' ? 'All stages' : 'All status') ?>
            </option>
            <?php foreach ($def['options'] as $value => $label): ?>
              <option value="<?= e($value) ?>" <?= (string) $selected === (string) $value ? 'selected' : '' ?>>
                <?= e($label) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endforeach; ?>

      <div class="field">
        <label for="category">Category</label>
        <select class="input" style="min-height:46px" id="category" name="category" data-autosubmit>
          <option value="">All categories</option>
          <option value="none" <?= $filters['category'] === 'none' ? 'selected' : '' ?>>Uncategorized</option>
          <?php foreach ($categories as $c): ?>
            <option value="<?= e($c['id']) ?>"
              <?= (string) $filters['category'] === (string) $c['id'] ? 'selected' : '' ?>>
              <?= e($c['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </form>

  <!-- ── The cases ───────────────────────────────────────────────────────── -->
  <?php include VIEW_PATH . '/partials/entry_forms_overview.php'; ?>

  <div class="row-list">
    <?php foreach ($complaints as $c): ?>
      <a class="row" href="<?= url($rp . '/case/' . $c['id']) ?>">
        <span class="row-main">
          <span class="row-trk"><?= e($c['tracking_no']) ?></span>
          <span class="cluster">
            <span class="row-title"><?= e($c['category_name'] ?: 'Uncategorized') ?></span>
            <?php if (empty($c['is_restricted'])): ?>
              <span class="tag tag-outline" style="font-size:10.5px"><?= e(t('Case type')) ?>: <?= e($c['case_class'] ?: t('Not set yet')) ?></span>
            <?php endif; ?>
            <?php if (!empty($c['sub_status'])): ?>
              <span class="tag tag-outline" style="font-size:10.5px"><?= e($c['sub_status']) ?></span>
            <?php endif; ?>
            <?php // In Approval the sub-status says how far along it is, not
                  // what was decided. The verdict is the thing being approved,
                  // so it is shown beside it. ?>
            <?php if ($phase === 'Approving' && !empty($c['pending_verdict'])): ?>
              <span class="tag tag-neutral" style="font-size:10.5px"><?= e($c['pending_verdict']) ?></span>
            <?php endif; ?>
            <?php // Where an escalated case went, on the row itself. On an
                  // Approving or Disposed list the office is what separates
                  // one row from the next, and opening each case to find out
                  // is the slow way to read a list. ?>
            <?php if (!empty($c['forwarded_agency'])
                      && in_array($phase, ['Approving','Disposed','Archived'], true)): ?>
              <?php $office = trim(explode('—', $c['forwarded_agency'])[0]); ?>
              <span class="tag tag-amber" style="font-size:10.5px">
                <?= e(mb_strimwidth($office, 0, 34, '…')) ?>
              </span>
            <?php endif; ?>
            <?php if ($phase === 'Withdrawal' && !empty($c['previous_status'])): ?>
              <span class="tag tag-neutral" style="font-size:10.5px">
                mula sa <?= e($c['previous_status']) ?>
              </span>
            <?php endif; ?>
          </span>
          <span class="row-meta">
            <?= e($c['complainant_name'] ?: 'Walang pangalan') ?>
            <?php if (!empty($c['barangay_name'])): ?> · <?= e($c['barangay_name']) ?><?php endif; ?>
            · Isinumite <?= e(timeAgo($c['created_at'])) ?>
          </span>


        </span>
        <?php // The stage, and directly beneath it the paperwork the case
              // carries for that stage. The two answer one question together:
              // where is this case, and does it have what it needs? ?>
        <span class="row-side">
          <span class="tag" style="background:<?= $bg ?>;color:<?= $fg ?>">
            <?= e($c['phase'] ?? $phase) ?>
          </span>

          <?php $docs = $docSummaries[(int) $c['id']] ?? null; ?>
          <?php if ($docs !== null): ?>
            <span class="doc-summary">
              <?php if (!$docs): ?>
                <span class="doc-summary-none"><?= e(t('No attachments')) ?></span>
              <?php else: foreach ($docs as $d): ?>
                <span class="doc-summary-tag">
                  <?= e(t($d['label'])) ?><?= $d['n'] > 1 ? ' ×' . (int) $d['n'] : '' ?>
                </span>
              <?php endforeach; endif; ?>
            </span>
          <?php endif; ?>

          <?php if (!empty($latestForms[(int) $c['id']])): $lf = $latestForms[(int) $c['id']]; ?>
            <span class="entry-row-form <?= $lf['status'] === 'approved' ? 'is-ok' : 'is-draft' ?>"
                  title="<?= e(t('Latest generated form')) ?>">
              <?= e($lf['label']) ?> · <?= e($lf['status'] === 'approved' ? t('Approved') : t('Draft')) ?>
            </span>
          <?php endif; ?>
        </span>
      </a>
    <?php endforeach; ?>

    <?php if (!$complaints): ?>
      <div class="empty">
        <p class="empty-title">Walang kaso sa <?= e($phase) ?>.</p>
        <p class="empty-note">Subukang baguhin ang filter o ang search.</p>
      </div>
    <?php endif; ?>
  </div>

</main>
