<?php
/**
 * The two sheets, in one partial because they are the same document at two
 * different moments.
 *
 *   proceeding  what is being arranged — who is asked to attend, when, where
 *   monitoring  what happened — who came, what they said, what was found
 *
 * Both are written up in one sitting from notes already taken, so they are
 * one scrolling block rather than a wizard: paging through three steps adds
 * clicks without adding clarity, and the numbered sections give the same
 * structure without hiding anything.
 *
 * Expects $sheet ('monitoring'|'proceeding'), $slug, $complaint, $officials.
 */
$isMon = ($sheet ?? 'monitoring') === 'monitoring';
$pfx   = $isMon ? 'ms' : 'ps';
$officials = $officials ?? [];

// The labels differ between the two because the moment does. "Date conducted"
// on a hearing that has not happened would be asking staff to write down
// something that is not yet true.
$dateLabel  = $isMon ? 'Date Conducted'  : 'Date of Appointment';
$timeLabel  = $isMon ? 'Time Conducted'  : 'Time of Appointment';
$placeLabel = $isMon ? 'Place Conducted' : 'Place of Meeting';
$whoTitle   = $isMon ? 'Who was Present' : 'Requested to be Present';
$peopleLbl  = $isMon ? 'Present Brgy. Officials/Staffs' : 'Requested Brgy. Officials';
?>
<div class="box" data-sheet="<?= e($pfx) ?>" style="display:flex;flex-direction:column;gap:14px">

  <span class="page-kicker">
    <?= $isMon ? 'Monitoring Sheet Form' : 'Proceeding Sheet Form' ?>
  </span>

  <?php if ($isMon): ?>
    <p class="row-note" style="margin:0">
      Para sa staff lamang ang sheet na ito. Ang note, larawan at file sa labas
      nito ay nakikita ng residente.
    </p>
  <?php endif; ?>

  <!-- 1 · Type of proceeding -->
  <div style="display:flex;flex-direction:column;gap:10px">
    <span style="font-size:11px;letter-spacing:0.07em;text-transform:uppercase;
                 color:color-mix(in srgb,var(--color-text) 55%,transparent)">
      1 · Type of Proceeding
    </span>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px">
      <div class="field">
        <label for="<?= e($pfx) ?>t-<?= e($slug) ?>">Proceeding Type</label>
        <select class="input" style="min-height:46px" id="<?= e($pfx) ?>t-<?= e($slug) ?>"
                name="<?= e($pfx) ?>_type" data-sheet-field>
          <?php foreach (Phase::proceedingTypes() as $pt => $desc): ?>
            <option value="<?= e($pt) ?>" <?= $pt === 'Mediation' ? 'selected' : '' ?>>
              <?= e($pt === 'Inspection' ? 'On-site Inspection' : $pt) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="<?= e($pfx) ?>d-<?= e($slug) ?>"><?= e($dateLabel) ?></label>
        <input class="input" style="min-height:46px" type="date"
               id="<?= e($pfx) ?>d-<?= e($slug) ?>" name="<?= e($pfx) ?>_date" data-sheet-field
               <?= $isMon ? 'value="' . e(date('Y-m-d')) . '"' : '' ?>>
      </div>
      <div class="field">
        <label for="<?= e($pfx) ?>tm-<?= e($slug) ?>"><?= e($timeLabel) ?></label>
        <input class="input" style="min-height:46px" type="time"
               id="<?= e($pfx) ?>tm-<?= e($slug) ?>" name="<?= e($pfx) ?>_time" data-sheet-field>
      </div>
    </div>

    <div class="field">
      <label for="<?= e($pfx) ?>p-<?= e($slug) ?>"><?= e($placeLabel) ?></label>
      <input class="input" style="min-height:46px" id="<?= e($pfx) ?>p-<?= e($slug) ?>"
             name="<?= e($pfx) ?>_place" list="places-<?= e($slug) ?>" autocomplete="off"
             value="Barangay Hall — Lupon Office" data-sheet-field>
      <datalist id="places-<?= e($slug) ?>">
        <option value="Barangay Hall — Lupon Office">
        <option value="Barangay Hall — Session Hall">
        <option value="Barangay Outpost">
        <option value="On-site">
      </datalist>
    </div>
  </div>

  <!-- 2 · Who -->
  <div style="display:flex;flex-direction:column;gap:10px">
    <span style="font-size:11px;letter-spacing:0.07em;text-transform:uppercase;
                 color:color-mix(in srgb,var(--color-text) 55%,transparent)">
      2 · <?= e($whoTitle) ?>
    </span>
    <p class="row-note" style="margin:0">
      Isang pangalan kada linya, lahat opsyonal. Ang mga naitala rito ay
      lilitaw sa Complainants at Respondents ng Citizens page.
    </p>

    <?php foreach ([
      ['officials',   $peopleLbl,        '', true],
      ['complainant', 'Complainant Side', $complaint['complainant_name'] ?? '', false],
      ['respondent',  'Respondent Side',  $complaint['respondent_name'] ?? '', false],
      ['witness',     'Witness Side',     '', false],
    ] as [$key, $label, $prefill, $hasList]): ?>
      <div class="field">
        <label for="<?= e($pfx) ?><?= e($key) ?>-<?= e($slug) ?>"><?= e($label) ?></label>
        <div data-repeat="<?= e($pfx) ?>-<?= e($key) ?>-<?= e($slug) ?>" data-repeat-max="12"
             style="display:flex;flex-direction:column;gap:8px">
          <div data-repeat-row style="display:flex;gap:8px">
            <input class="input" style="min-height:46px;flex:1"
                   id="<?= e($pfx) ?><?= e($key) ?>-<?= e($slug) ?>"
                   name="<?= e($pfx) ?>_<?= e($key) ?>[0]"
                   data-repeat-name="<?= e($pfx) ?>_<?= e($key) ?>[{i}]"
                   <?= $hasList ? 'list="officials-' . e($slug) . '" autocomplete="off"' : '' ?>
                   value="<?= e($prefill) ?>" placeholder="Pangalan" data-sheet-field>
            <button type="button" class="btn btn-secondary" style="min-height:46px;flex:none"
                    data-repeat-remove aria-label="Alisin">&times;</button>
          </div>
        </div>
        <div style="margin-top:8px">
          <button type="button" class="btn btn-secondary" style="min-height:42px;font-size:12.5px"
                  data-repeat-add="<?= e($pfx) ?>-<?= e($key) ?>-<?= e($slug) ?>">
            + Magdagdag ng pangalan
          </button>
        </div>
      </div>
    <?php endforeach; ?>

    <datalist id="officials-<?= e($slug) ?>">
      <?php foreach ($officials as $o): ?>
        <option value="<?= e(trim($o['first_name'] . ' ' . $o['last_name'])) ?>">
          <?= e($o['position'] ?: 'Barangay official') ?>
        </option>
      <?php endforeach; ?>
    </datalist>
  </div>

  <?php // 3 · Only the monitoring sheet records an outcome. A proceeding that
        // has not happened has no statements to take. ?>
  <?php if ($isMon): ?>
    <div style="display:flex;flex-direction:column;gap:10px">
      <span style="font-size:11px;letter-spacing:0.07em;text-transform:uppercase;
                   color:color-mix(in srgb,var(--color-text) 55%,transparent)">
        3 · Statements and Findings
      </span>
      <?php foreach ([
        ['statements',     'Statements Taken'],
        ['findings',       'Findings'],
        ['recommendation', 'Recommendation'],
      ] as [$key, $label]): ?>
        <div class="field">
          <label for="ms<?= e($key) ?>-<?= e($slug) ?>"><?= e($label) ?></label>
          <textarea class="input" style="min-height:84px" id="ms<?= e($key) ?>-<?= e($slug) ?>"
                    name="ms_<?= e($key) ?>" data-sheet-field></textarea>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
