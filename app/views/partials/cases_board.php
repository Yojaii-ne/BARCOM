<?php
/**
 * The Cases Board, shared by the Admin and the Superadmin.
 *
 * $barangays is passed only by the Superadmin: their question is which
 * barangay, so the barangay filter takes the place of the Admin's "Show"
 * dropdown rather than sitting beside it.
 *
 * The three boards sit on top so the shape of the barangay's workload reads
 * at a glance. What needs the Admin comes below them, collapsible: these
 * lists grow, and a board you have to scroll past is a board nobody looks at.
 */
$rp        = $routePrefix ?? 'admin';
$barangays = $barangays ?? [];
$scopes    = $scopes ?? [];

$qs = fn(array $extra = []) => http_build_query(array_filter(array_merge([
        'tab'      => $tab,
        'barangay' => $barangayId ?? '',
        'q'        => $filters['search'],
        // The Superadmin filters by barangay and passes no scope at all.
        'scope'    => ($filters['scope'] ?? 'All cases') !== 'All cases' ? $filters['scope'] : '',
        'category' => $filters['category'] === 'none' ? 'none' : ($filters['category'] ?: ''),
        // Carried through, so opening a stage keeps the order just chosen.
        'sort'     => ($filters['sort'] ?? 'Newest') !== 'Newest' ? $filters['sort'] : '',
      ], $extra), fn($v) => $v !== '' && $v !== null));

$row = function (array $c) use ($tab, $rp) {
    [$bg, $fg] = statusColors($c['status']);
    ob_start(); ?>
    <a class="row" href="<?= url($rp . '/case/' . $c['id']) ?>">
      <span class="row-main">
        <span class="row-trk"><?= e($c['tracking_no']) ?></span>
        <span class="cluster">
          <span class="row-title"><?= e($c['category_name'] ?: 'Uncategorized') ?></span>
          <?php if (empty($c['is_restricted'])): ?>
            <span class="tag tag-outline" style="font-size:10.5px"><?= e(t('Case type')) ?>: <?= e($c['case_class'] ?: t('Not set yet')) ?></span>
          <?php endif; ?>
          <?php if ($c['is_confidential']): ?><span class="badge-confidential">Confidential</span><?php endif; ?>
          <?php if (!empty($c['is_private'])): ?><span class="tag tag-neutral">Private</span><?php endif; ?>
        </span>
        <?php if (!empty($c['raise_note'])): ?>
          <span class="row-note"><?= e($c['raise_note']) ?></span>
        <?php endif; ?>
        <span class="row-meta">
          <?= e($c['is_anonymous'] ? 'Anonymous' : ($c['complainant_name'] ?? 'Walk-in')) ?>
          · Severity: <?= e($c['severity']) ?>
          · Isinumite <?= e(timeAgo($c['created_at'])) ?>
        </span>
      </span>
      <span class="tag" style="background:<?= $bg ?>;color:<?= $fg ?>"><?= e($c['status']) ?></span>
    </a>
    <?php return ob_get_clean();
};
?>
<main class="page">

  <div class="section-head">
    <div>
      <span class="page-kicker"><?= $barangays ? 'City Cases' : 'Cases Board' ?></span>
      <h2 class="page-title" style="margin:4px 0 4px">
        <?= $barangays ? 'Mga kaso ng lungsod.' : 'Mga kaso ng barangay.' ?>
      </h2>
      <p class="page-sub">Collaborative workflow. Pindutin ang status card para makita ang listahan.</p>
    </div>
    <?php if ($rp !== 'superadmin'): ?>
      <!-- The Superadmin oversees rather than takes reports at a desk. -->
      <a class="btn btn-primary" href="<?= url($rp . '/idl') ?>">Log an Incident</a>
    <?php endif; ?>
  </div>

  <div style="display:flex;gap:2px;background:var(--color-divider);align-self:flex-start">
    <?php foreach (['complaints'=>'Complaints','incidents'=>'Incidents'] as $key => $label): ?>
      <a href="<?= url($rp . '/cases') ?>?tab=<?= e($key) ?>"
         style="padding:13px 22px;min-height:48px;display:flex;align-items:center;text-decoration:none;
                font-family:var(--font-heading);font-weight:800;font-size:14px;
                background:<?= $tab === $key ? 'var(--color-accent)' : 'var(--color-bg)' ?>;
                color:<?= $tab === $key ? 'var(--color-bg)' : 'var(--color-text)' ?>">
        <?= e($label) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <form method="get" action="<?= formAction($rp . '/cases') ?>" style="display:flex;flex-direction:column;gap:12px">
    <?= routeField($rp . '/cases') ?>
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <div class="field">
      <label for="q">Search <?= $tab === 'incidents' ? 'Incidents' : 'Complaints' ?></label>
      <?php // The button shares the row's height rather than setting its own.
            // It used to be 48px against a 46px field, and since the row is a
            // flex container the field stretched up to meet it — putting the
            // search box two pixels out of line with every dropdown beside it. ?>
      <div class="field-row">
        <input class="input" type="search" id="q" name="q"
               value="<?= e($filters['search']) ?>"
               placeholder="Tracking number, category, location, complainant…">
        <button type="submit" class="btn btn-secondary">Search</button>
      </div>
    </div>
    <div class="filter-grid">
      <?php if ($barangays): ?>
        <div class="field">
          <label for="barangay">Barangay</label>
          <select class="input" style="min-height:46px" id="barangay" name="barangay" data-autosubmit>
            <option value="">All barangays</option>
            <?php foreach ($barangays as $b): ?>
              <option value="<?= e($b['id']) ?>" <?= (int) $barangayId === (int) $b['id'] ? 'selected' : '' ?>>
                <?= e($b['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php else: ?>
        <div class="field">
          <label for="scope">Show</label>
          <select class="input" style="min-height:46px" id="scope" name="scope" data-autosubmit>
            <?php foreach ($scopes as $sc): ?>
              <option value="<?= e($sc) ?>" <?= $filters['scope'] === $sc ? 'selected' : '' ?>><?= e($sc) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <?php // Sort sits with Show and Category, because it answers the same
            // kind of question: which entries, and in what order. Newest
            // first by default — the board is read to see what has just come
            // in far more often than to review the oldest. ?>
      <div class="field">
        <label for="sort">Sort</label>
        <select class="input" style="min-height:46px" id="sort" name="sort" data-autosubmit>
          <option value="Newest" <?= ($filters['sort'] ?? 'Newest') !== 'Oldest' ? 'selected' : '' ?>>Newest first</option>
          <option value="Oldest" <?= ($filters['sort'] ?? '') === 'Oldest' ? 'selected' : '' ?>>Oldest first</option>
        </select>
      </div>

      <div class="field">
        <label for="category">Category</label>
        <select class="input" style="min-height:46px" id="category" name="category" data-autosubmit>
          <option value="">All categories</option>
          <option value="none" <?= $filters['category'] === 'none' ? 'selected' : '' ?>>Uncategorized</option>
          <?php foreach ($categories as $c): ?>
            <option value="<?= e($c['id']) ?>" <?= (string) $filters['category'] === (string) $c['id'] ? 'selected' : '' ?>>
              <?= e($c['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </form>

  <!--
    The three boards.

    Action Waitlist is counted by phase; Withdrawal by phase but only where a
    citizen has asked to withdraw; Archive by the reason it ended, since every
    archived case shares one phase and it is the reason that differs.

    A case with a withdrawal request appears on the Withdrawal board and not
    on Action, so the same case is never counted twice in one glance.
  -->
  <?php
    /**
     * Three boards, stacked as rows.
     *
     * Not side-by-side columns: three columns of four cards are cramped on a
     * projector and, on a phone, either collapse into one long column that
     * loses the grouping or scroll sideways, which people do not discover.
     * Stacked rows keep Validation → Progression → Disposition readable at
     * every width.
     *
     * Counts are keyed by stage, and a stage sits on exactly one board, so no
     * case is counted twice and none can fall between boards.
     */
    $toneVar = static fn (string $tone): string => "var(--tone-{$tone})";
  ?>
  <?php foreach ($boards as $boardName => $cards):
          $meta       = Phase::boardMeta($boardName);
          $boardTotal = 0;
          $needsAction = 0;
          foreach ($cards as $c) {
              $boardTotal += (int) ($counts[$c]['total'] ?? 0);
              // Amber means somebody must act. Summing it per board gives a
              // supervisor the workload at a glance without reading eleven
              // separate numbers.
              if (Phase::tone($c) === 'amber') {
                  $needsAction += (int) ($counts[$c]['total'] ?? 0);
              }
          } ?>
    <?php // A <details> so the counts fold away without JavaScript.
          //
          // order:2 puts the boards after the entry lists: .page is a flex
          // column, so the reading order is set here rather than by moving
          // the markup — the board's numbers are a summary of the list, and a
          // summary belongs after the thing it sums up. ?>
    <details class="board board-<?= e($meta['tint']) ?> board-after" open>
      <summary class="board-head">
        <div style="display:flex;flex-direction:column;gap:2px">
          <h6 style="margin:0"><?= e(t($boardName)) ?></h6>
          <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
            <?= e(t($meta['note'])) ?>
          </span>
        </div>
        <div style="display:flex;flex-direction:column;gap:2px;text-align:right">
          <span class="row-meta"><?= $boardTotal ?> <?= e(t($boardTotal === 1 ? 'case' : 'cases')) ?></span>
          <?php if ($needsAction > 0): ?>
            <span style="font-size:11.5px;font-weight:700;color:var(--tone-amber-fg)">
              <?= $needsAction ?> <?= e(t('needs action')) ?>
            </span>
          <?php endif; ?>
        </div>
      </summary>

      <?php
        /*
         * Quick actions: the stages on this board that are waiting on somebody.
         *
         * The board answers "how much is there"; these answer "what do I open
         * first". Only the stages that need action, only the ones with cases,
         * and the biggest first — a row of eleven links would be the same
         * problem the board already has.
         *
         * Empty by design when nothing is waiting: a board that is up to date
         * should say so by showing nothing, not by offering buttons that lead
         * to empty lists.
         */
        $quick = [];
        foreach ($cards as $c) {
            $n = (int) ($counts[$c]['total'] ?? 0);
            if ($n > 0 && Phase::tone($c) === 'amber') {
                $quick[] = ['stage' => $c, 'n' => $n];
            }
        }
        usort($quick, static fn ($a, $b) => $b['n'] <=> $a['n']);
        $quick = array_slice($quick, 0, 3);
      ?>
      <?php if ($quick): ?>
        <div class="board-quick">
          <span class="board-quick-label"><?= e(t('Quick actions')) ?></span>
          <?php foreach ($quick as $q): ?>
            <a class="board-quick-link"
               href="<?= url($rp . '/cases/phase/' . Phase::slug($q['stage'])) ?>?<?= $qs([]) ?>">
              <?= e($q['stage']) ?>
              <span class="board-quick-n"><?= $q['n'] ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="board-grid">
        <?php foreach ($cards as $card):
                $stat  = $counts[$card] ?? ['total'=>0,'subs'=>[],'oldest_days'=>0];
                $n     = (int) $stat['total'];
                $tone  = Phase::tone($card);
                $subs  = array_filter($stat['subs'] ?? []); ?>
          <a class="stage-card tone-<?= e($tone) ?><?= $n === 0 ? ' is-empty' : '' ?>"
             href="<?= url($rp . '/cases/phase/' . Phase::slug($card)) ?>?<?= $qs([]) ?>">
            <span class="stage-count"><?= $n ?></span>
            <span class="stage-name"><?= e($card) ?></span>

            <?php // The sub-state breakdown, so the card says something the
                  // colour alone cannot — and still says it in black and white. ?>
            <?php if ($subs): ?>
              <span class="stage-subs">
                <?php $bits = [];
                      foreach ($subs as $sub => $cnt) $bits[] = $cnt . ' ' . $sub;
                      echo e(implode(' · ', $bits)); ?>
              </span>
            <?php endif; ?>

            <?php // Monitoring is the loop-back hub, so it is where cases sit
                  // longest. A week is the point at which that is worth saying. ?>
            <?php if ($n > 0 && (int) $stat['oldest_days'] >= 7): ?>
              <span class="stage-age">oldest: <?= (int) $stat['oldest_days'] ?> days</span>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>
      </div>
    </details>
  <?php endforeach; ?>

  <!-- ── What needs the Admin, below the boards ───────────────────────────── -->
  <?php
    $sections = [
      ...(isset($decisions) ? [['Naghihintay ng inyong desisyon', $decisions,
         'Na-raise ng staff. Kayo lang ang makakapagpasya.', true]] : []),
      ...(isset($escalations) ? [['Naghihintay ng pag-apruba ng escalation', $escalations,
         'Ipinasa ng staff para aprubahan bago umabot sa ahensya.', true]] : []),
      ['Pinakabagong entry', $recent,
       'Lahat ng entry, pinakabago sa itaas.', false],
    ];
  ?>
  <?php foreach ($sections as [$heading, $rows, $note, $openByDefault]): ?>
    <details class="case-section case-section-first" <?= $openByDefault && $rows ? 'open' : '' ?>>
      <summary class="case-section-head">
        <span style="display:flex;flex-direction:column;gap:2px">
          <span style="font-family:var(--font-heading);font-weight:800;font-size:15px"><?= e($heading) ?></span>
          <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)"><?= e($note) ?></span>
        </span>
        <span class="row-meta"><?= count($rows) ?> <?= count($rows) === 1 ? 'entry' : 'entries' ?></span>
      </summary>

      <!-- Scrolls rather than growing without limit: these lists get long. -->
      <div class="case-section-body">
        <div class="row-list">
          <?php foreach ($rows as $c) echo $row($c); ?>
          <?php if (!$rows): ?>
            <div class="empty">
              <p class="empty-title">Walang entry dito.</p>
              <p class="empty-note">Subukang baguhin ang filter o ang search.</p>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </details>
  <?php endforeach; ?>

  <!-- Search results open over the board, so a tracking number is not chased
       past three boards and two lists. -->
  <?php if ($filters['search'] !== ''): ?>
    <div class="dialog-backdrop" style="z-index:95" hidden data-search-dialog>
      <div class="dialog" style="max-width:720px;max-height:86vh;overflow:auto;animation:barcomRise 0.16s ease-out">
        <div class="wizard-step-stack" style="gap:14px">
          <div style="display:flex;align-items:baseline;justify-content:space-between;gap:10px">
            <span class="dialog-title">Search results</span>
            <span class="row-meta"><?= count($results) ?> <?= count($results) === 1 ? 'match' : 'matches' ?></span>
          </div>
          <p class="dialog-body" style="margin:0">
            “<?= e($filters['search']) ?>” — pindutin ang entry para buksan ang detalye.
          </p>
          <div class="row-list">
            <?php foreach ($results as $c) echo $row($c); ?>
            <?php if (!$results): ?>
              <div class="empty">
                <p class="empty-title">Walang nahanap.</p>
                <p class="empty-note">Subukan ang tracking number, kategorya, lugar o pangalan.</p>
              </div>
            <?php endif; ?>
          </div>
          <div style="display:flex;gap:10px">
            <a class="btn btn-secondary" style="min-height:48px;flex:1;justify-content:center"
               href="<?= url($rp . '/cases') ?>?tab=<?= e($tab) ?>">Clear search</a>
            <button type="button" class="btn btn-primary"
                    style="min-height:48px;flex:1;justify-content:center" data-search-close>Isara</button>
          </div>
        </div>
      </div>
    </div>
  <?php endif; ?>

</main>
