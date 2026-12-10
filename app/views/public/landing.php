<?php
/**
 * Landing page.
 *
 * Built to answer, in order, the questions a first-time resident actually
 * has: what is this, why use it, how do I file, how do I follow it, what
 * happens next, can I see the numbers, and is my information safe.
 *
 * Every figure on it is read from the database. The brief offered mock
 * values; a public page for a government service quoting invented numbers is
 * the one thing guaranteed to cost the trust it exists to build.
 */
$s       = $stats;
$pv      = $preview ?? ['categories' => [], 'barangays' => [], 'trend' => [], 'range' => ''];
$start   = Auth::check() ? url(Auth::homeRoute()) : url('register');
$startTx = Auth::check() ? 'Pumunta sa Dashboard' : 'Magsimula';

/** Counts small enough to point at somebody are shown as "<5". */
$safe = static fn (int $n): string => ($n > 0 && $n < 5) ? '<5' : number_format($n);

/** Neutral concentration band. Never "dangerous" or "hotspot". */
$band = static function (int $n, int $max): array {
    if ($max <= 0 || $n <= 0) return ['Mas mababa', 'ld-heat-1'];
    $r = $n / $max;
    return $r >= 0.67 ? ['Mas mataas', 'ld-heat-3'] : ($r >= 0.34 ? ['Katamtaman', 'ld-heat-2'] : ['Mas mababa', 'ld-heat-1']);
};
?>
<main class="ld-landing">

  <!-- ══ 2 · Hero ═════════════════════════════════════════════════════════ -->
  <section class="ld-hero">
    <div class="ld-hero-main">
      <span class="ld-eyebrow"><?= e(t('Barangay Complaint Management System')) ?><br>
        <span class="ld-eyebrow-sub"><?= e(t('For the City of Dasmariñas')) ?></span></span>

      <h1 class="ld-hero-title"><?= e(t('Submit your complaint.')) ?><br><?= e(t('Follow every step.')) ?></h1>

      <p class="ld-hero-lead"><?= e(t('A clearer, easier way to submit, follow and process barangay complaints and incidents.')) ?></p>
      <p class="ld-hero-sub"><?= e(t('In BARCOM every complaint is recorded, examined and acted on with transparency, accountability and care for the community.')) ?></p>

      <div class="ld-hero-actions">
        <a class="btn btn-primary ld-btn-lg" href="<?= e($start) ?>"><?= e($startTx) ?></a>
        <a class="btn btn-secondary ld-btn-lg" href="#paano"><?= e(t('How Does It Work?')) ?></a>
      </div>
    </div>

    <div class="ld-hero-side">
      <img class="ld-hero-photo" src="<?= asset('images/city-hall-dasmarinas.jpg') ?>"
           alt="Ang Dasmariñas City Hall, nakikita mula sa itaas"
           width="1600" height="1014" fetchpriority="high">
      <div class="ld-hero-card">
        <span class="ld-eyebrow"><?= e(t('How does it work?')) ?></span>
        <h2 class="ld-hero-card-title"><?= e(t('Tell us what happened.')) ?><br><?= e(t('We will guide you through the process.')) ?></h2>
        <p><?= e(t('File a complaint or incident through a clear process. BARCOM helps with correct categorisation, review, processing and follow-up through to an appropriate completion.')) ?></p>
        <?php // The shape of the process only. No real case appears here. ?>
        <?php // Numbered rather than joined by arrows: six steps do not fit one
              // row at this width, and an arrow left at the start of a wrapped
              // line reads as a broken sequence. ?>
        <ol class="ld-mini-flow" aria-label="Mga hakbang ng proseso">
          <?php foreach (['Submit','Review','Validate','Proceed','Monitor','Resolve / Refer'] as $n => $step): ?>
            <li><span class="ld-mini-n"><?= $n + 1 ?></span><?= e($step) ?></li>
          <?php endforeach; ?>
        </ol>
      </div>
    </div>
  </section>

  <!-- ══ 3 · Statistics ═══════════════════════════════════════════════════ -->
  <section class="ld-stat-strip" aria-label="Mga bilang ng sistema">
    <div class="ld-stat">
      <span class="ld-stat-n"><?= number_format($s['barangays']) ?></span>
      <span class="ld-stat-l"><?= e(t('Barangays served')) ?></span>
    </div>
    <div class="ld-stat">
      <span class="ld-stat-n"><?= number_format($s['total']) ?></span>
      <span class="ld-stat-l"><?= e(t('Cases recorded')) ?></span>
    </div>
    <div class="ld-stat">
      <span class="ld-stat-n"><?= number_format($s['processed']) ?></span>
      <span class="ld-stat-l"><?= e(t('Cases completed')) ?></span>
    </div>
    <div class="ld-stat">
      <?php // Not a performance figure. Every case in BARCOM is a digital
            // record by construction, and that is the claim being made. ?>
      <span class="ld-stat-n">100%</span>
      <span class="ld-stat-l"><?= e(t('Have a digital record')) ?></span>
    </div>
  </section>

  <!-- ══ 4 · About BARCOM ═════════════════════════════════════════════════ -->
  <section class="ld-lsec" id="tungkol">
    <div class="ld-lsec-head">
      <span class="ld-eyebrow"><?= e(t('The System')) ?></span>
      <h2 class="ld-lsec-title"><?= e(t('About BARCOM')) ?></h2>
    </div>
    <div class="ld-about-grid">
      <div class="ld-prose">
        <p>
          Ang <strong>BARCOM</strong><?= e(t('(Barangay Complaint Management System) is a digital platform designed to make the handling of barangay complaints and incidents more organised, accessible and transparent.')) ?></p>
        <p><?= e(t('It aims to reduce manual work, make cases easier to follow, and help barangay staff and officials make better, evidence-based decisions.')) ?></p>
        <p><?= e(t('Through digital case tracking, AI-assisted categorisation, geographic analytics, proceedings management, monitoring, escalation and reporting, BARCOM brings technology and public service together for more efficient administration.')) ?></p>
      </div>
      <div class="ld-pillars">
        <div class="ld-pillar">
          <span class="ld-pillar-h"><?= e(t('Organised')) ?></span>
          <p><?= e(t('One digital record for every complaint and incident.')) ?></p>
        </div>
        <div class="ld-pillar">
          <span class="ld-pillar-h">Transparent</span>
          <p><?= e(t('A clearer process and status tracking for authorised users.')) ?></p>
        </div>
        <div class="ld-pillar">
          <span class="ld-pillar-h">Data-driven</span>
          <p><?= e(t('Analytics and geographic insight to support planning and good governance.')) ?></p>
        </div>
      </div>
    </div>
  </section>

  <!-- ══ 5 · How it works ═════════════════════════════════════════════════ -->
  <section class="ld-lsec ld-lsec-alt" id="paano">
    <div class="ld-lsec-head">
      <span class="ld-eyebrow"><?= e(t('Six Steps')) ?></span>
      <h2 class="ld-lsec-title"><?= e(t('How does BARCOM work?')) ?></h2>
    </div>
    <ol class="ld-steps">
      <?php foreach ([
        ['Submit',      'Submit a complaint, or record an incident.'],
        ['Review',      'The information is examined, and the category may be corrected or clarified.'],
        ['Validate',    'Checked for completeness and suitability for the next step.'],
        ['Proceed',     'Where needed, the appropriate proceeding is held — investigation, inspection, mediation, conciliation, arbitration or hearing.'],
        ['Monitor',     'The result of the proceeding is recorded, and any further action is followed up.'],
        ['Completion', 'The case may be resolved, escalated, referred to the appropriate city office, or reach another suitable ending. It is then filed in the archive, along with its outcome.'],
      ] as $i => [$title, $text]): ?>
        <li class="ld-step">
          <span class="ld-step-n"><?= sprintf('%02d', $i + 1) ?></span>
          <span class="ld-step-t"><?= e($title) ?></span>
          <p><?= e($text) ?></p>
        </li>
      <?php endforeach; ?>
    </ol>
  </section>

  <!-- ══ 6 · Mission & Vision ═════════════════════════════════════════════ -->
  <section class="ld-lsec" id="misyon">
    <div class="ld-lsec-head">
      <span class="ld-eyebrow"><?= e(t('Purpose')) ?></span>
      <h2 class="ld-lsec-title"><?= e(t('Mission and Vision')) ?></h2>
    </div>
    <div class="ld-mv-grid">
      <div class="ld-mv-panel">
        <span class="ld-mv-label"><?= e(t('Mission')) ?></span>
        <p class="ld-mv-quote"><?= e(t('To deliver better, more accessible, transparent and accountable handling of barangay complaints and incidents through technology, an organised process, and service centred on the people it serves.')) ?></p>
        <p><?= e(t('BARCOM aims to help residents make their concerns heard, and to help barangay officials record, examine, follow and act on every case more efficiently.')) ?></p>
      </div>
      <div class="ld-mv-panel">
        <span class="ld-mv-label"><?= e(t('Vision')) ?></span>
        <p class="ld-mv-quote"><?= e(t('A more dependable, data-driven and citizen-centred barangay complaint management system that advances transparency, prompt service and good governance.')) ?></p>
        <p><?= e(t('BARCOM hopes to be part of a more organised and responsive community, where technology is used to improve public service and decision-making.')) ?></p>
      </div>
    </div>
  </section>

  <!-- ══ 7 · Public analytics ═════════════════════════════════════════════ -->
  <section class="ld-lsec ld-lsec-alt" id="analytics">
    <div class="ld-lsec-head ld-lsec-head-split">
      <div>
        <span class="ld-eyebrow">Transparency</span>
        <h2 class="ld-lsec-title"><?= e(t('Analytics and Transparency')) ?></h2>
        <p class="ld-lsec-lead"><?= e(t('BARCOM publishes anonymised and aggregated statistics to help the public understand the general pattern of complaints and incidents in the community.')) ?></p>
      </div>
      <a class="btn btn-primary" href="<?= url('analytics') ?>"><?= e(t('View the Analytics')) ?></a>
    </div>

    <div class="ld-preview-grid">
      <div class="ld-preview-card">
        <span class="ld-preview-h"><?= e(t('Most frequent categories')) ?></span>
        <?php if ($pv['categories']): ?>
          <?php $top = max(array_column($pv['categories'], 'occurrences') ?: [1]); ?>
          <?php foreach ($pv['categories'] as $c): ?>
            <div class="ld-pbar">
              <span class="ld-pbar-l"><?= e($c['category']) ?></span>
              <span class="ld-pbar-track"><span style="width:<?= max(3, round($c['occurrences'] / $top * 100)) ?>%"></span></span>
              <span class="ld-pbar-n"><?= $safe((int) $c['occurrences']) ?></span>
            </div>
          <?php endforeach; ?>
          <span class="ld-preview-note"><?= e(t('A case may have more than one category.')) ?></span>
        <?php else: ?>
          <p class="ld-preview-empty"><?= e(t('No data yet for this period.')) ?></p>
        <?php endif; ?>
      </div>

      <div class="ld-preview-card">
        <span class="ld-preview-h"><?= e(t('Trend over the last 12 months')) ?></span>
        <?php if (count($pv['trend']) > 1): ?>
          <?php $peak = max(array_column($pv['trend'], 'total_') ?: [1]); ?>
          <div class="ld-pspark">
            <?php foreach ($pv['trend'] as $pt): ?>
              <span class="ld-pcol" title="<?= e($pt['label'] . ' ' . substr($pt['bucket'], 0, 4)) ?>: <?= (int) $pt['total_'] ?>">
                <?php // An empty month keeps its place on the axis with a hairline
                      // rather than disappearing, so the gap is visible. ?>
                <span class="ld-pbar-v" style="height:<?= $pt['total_'] > 0 ? max(4, round($pt['total_'] / $peak * 100)) : 1 ?>%"></span>
                <span class="ld-px"><?= e($pt['label']) ?></span>
              </span>
            <?php endforeach; ?>
          </div>
          <span class="ld-preview-note"><?= e($pv['range']) ?></span>
        <?php else: ?>
          <p class="ld-preview-empty"><?= e(t('Not enough data yet to show a trend.')) ?></p>
        <?php endif; ?>
      </div>
    </div>

    <p class="ld-privacy-line" id="privacy">
      <strong>Privacy:</strong><?= e(t('The public analytics use only anonymised and aggregated data. No personal information about a complainant or respondent is shown — no names, addresses, contact numbers, exact locations or case IDs. Counts below five are shown as <5.')) ?></p>
  </section>

  <!-- ══ 8 · Geographic preview ═══════════════════════════════════════════ -->
  <section class="ld-lsec">
    <div class="ld-lsec-head ld-lsec-head-split">
      <div>
        <span class="ld-eyebrow"><?= e(t('Geography')) ?></span>
        <h2 class="ld-lsec-title"><?= e(t('Where are cases reported most often?')) ?></h2>
        <p class="ld-lsec-lead"><?= e(t('The geographic analytics show the aggregated distribution of validated complaints and incidents by barangay.')) ?></p>
      </div>
      <a class="btn btn-secondary" href="<?= url('analytics') ?>">View Full Analytics</a>
    </div>

    <?php if ($pv['barangays']): ?>
      <?php $max = max(array_column($pv['barangays'], 'validated') ?: [1]); ?>
      <?php // Barangay tiles, not a drawn map. There is no boundary data in the
            // system, and a map drawn without it would invent geography — the
            // one thing a public figure of this kind must not do. The tiles
            // carry the same information honestly, and say what they are. ?>
      <div class="ld-geo-tiles">
        <?php foreach ($pv['barangays'] as $g): ?>
          <?php [$bandLabel, $bandClass] = $band($g['validated'], $max); ?>
          <div class="ld-geo-tile <?= e($bandClass) ?>">
            <span class="ld-geo-name"><?= e($g['barangay']) ?></span>
            <span class="ld-geo-n"><?= $safe($g['validated']) ?></span>
            <span class="ld-geo-sub">napatunayang kaso · <?= e($bandLabel) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="ld-geo-legend">
        <span><i class="ld-heat-1"></i><?= e(t('Lower')) ?></span>
        <span><i class="ld-heat-2"></i><?= e(t('Moderate')) ?></span>
        <span><i class="ld-heat-3"></i><?= e(t('Higher')) ?></span>
      </div>
      <p class="ld-preview-note" style="margin-top:8px"><?= e(t('A simplified picture by barangay — not actual boundaries on a map. More reports do not mean a place is more dangerous; residents there may simply trust the barangay enough to report.')) ?></p>
    <?php else: ?>
      <p class="ld-preview-empty"><?= e(t('No validated cases yet for this period.')) ?></p>
    <?php endif; ?>
  </section>

  <!-- ══ 9 · User guide ═══════════════════════════════════════════════════ -->
  <section class="ld-lsec ld-lsec-alt" id="gabay">
    <div class="ld-lsec-head">
      <span class="ld-eyebrow">User Guide</span>
      <h2 class="ld-lsec-title"><?= e(t('How do I use BARCOM?')) ?></h2>
      <p class="ld-lsec-lead"><?= e(t('Choose the guide for your role in the system.')) ?></p>
    </div>

    <div class="ld-guide-primary" id="gabay-residente">
      <div class="ld-guide-primary-head">
        <span class="ld-guide-h"><?= e(t('For Residents')) ?></span>
        <a class="btn btn-primary" href="<?= e($start) ?>"><?= Auth::check() ? 'Pumunta sa Dashboard' : 'Create an Account' ?></a>
      </div>
      <ol class="ld-guide-cards">
        <?php foreach ([
          ['Create an Account', 'Register with the details asked for, and verify your account.'],
          ['Submit a Complaint', 'Describe what happened clearly, and add supporting evidence if you have it.'],
          ['Check the Category', 'AI-assisted categorisation suggests a suitable category. Authorised staff review it and can correct it.'],
          ['Follow your Complaint', 'See the current status and what happens next.'],
          ['Attend the Proceeding', 'If needed, attend the appointment or proceeding as scheduled.'],
          ['See the Result', 'You will see the outcome of the case, as far as your access allows.'],
        ] as $n => [$h, $t]): ?>
          <li class="ld-guide-card">
            <span class="ld-guide-n"><?= $n + 1 ?></span>
            <strong><?= e($h) ?></strong>
            <span><?= e($t) ?></span>
          </li>
        <?php endforeach; ?>
      </ol>
    </div>

    <div class="ld-guide-row" id="gabay-staff">
      <?php foreach ([
        ['For Barangay Staff', ['Review submitted complaints', 'Validate the information',
          'Review the AI-suggested category', 'Hold or record proceedings',
          'Record monitoring results', 'Update the action on the case',
          'Recommend an appropriate completion']],
        ['For Barangay Admin / Secretary', ['Manage complaints and incidents',
          'Follow staff actions', 'Suriin ang mga validation at pagtatapos',
          'Manage proceedings', 'Follow escalations and referrals',
          'View analytics and produce reports']],
        ['For CITO / Superadmin', ['Follow authorised city-wide data',
          'Compare barangay figures', 'Review city-wide analytics',
          'Follow referral patterns', 'Review data quality',
          'Produce city-wide reports', 'Configure system settings']],
      ] as [$h, $items]): ?>
        <div class="ld-guide">
          <span class="ld-guide-h"><?= e($h) ?></span>
          <ul class="ld-guide-list">
            <?php foreach ($items as $t): ?><li><?= e($t) ?></li><?php endforeach; ?>
          </ul>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- ══ 10 · Assistance ══════════════════════════════════════════════════ -->
  <section class="ld-lsec ld-help-band" id="tulong">
    <div class="ld-help-inner">
      <div>
        <h2 class="ld-lsec-title"><?= e(t('Need help?')) ?></h2>
        <p class="ld-lsec-lead"><?= e(t('You do not need to be good with technology to use BARCOM.')) ?></p>
        <p><?= e(t('Residents who need assistance may ask barangay staff for help in submitting and using the system.')) ?></p>
      </div>
      <div class="ld-help-card" id="accessibility">
        <span class="ld-help-h"><?= e(t('Help in person')) ?></span>
        <p><?= e(t('The barangay office is open Monday to Friday, 8:00 AM to 5:00 PM. Staff can sit with you while you submit.')) ?></p>
        <div class="ld-help-actions">
          <a class="btn btn-primary" href="#kontak"><?= e(t('Ask for Help')) ?></a>
          <a class="btn btn-secondary" href="#gabay">User Guide</a>
        </div>
      </div>
    </div>
  </section>

  <!-- ══ 11 · The team ════════════════════════════════════════════════════ -->
  <section class="ld-lsec" id="koponan">
    <div class="ld-about-us">
      <img class="ld-about-photo" src="<?= asset('images/kld-building.jpg') ?>"
           alt="Ang gusali ng kolehiyo" loading="lazy" width="1600" height="900">
      <div class="ld-lsec-head">
        <span class="ld-eyebrow"><?= e(t('About Us')) ?></span>
        <h2 class="ld-lsec-title"><?= e(t('Our Research &amp; Development Team')) ?></h2>
        <p class="ld-lsec-lead"><?= e(t('BARCOM was built by a team of Information Systems researchers and developers working together on research, system analysis, design, development, records management, statistics and technical implementation.')) ?></p>
        <p><?= e(t('Each member has a specific role while working together toward one goal: a dependable, accessible and data-driven system for better handling of barangay complaints and incidents.')) ?></p>
      </div>
    </div>

    <div class="ld-team-grid">
      <?php foreach ([
        ['echane',  'Joyce Ann B. Echane',   'Project Leader, System Architect & Full-Stack Developer',
         'Leads the overall development of BARCOM and is responsible for the system architecture and for implementing its major technical components across the front-end, back-end, database and system integration.',
         ['Project Leadership','System Architecture','Full-Stack Development','Database Integration','System Integration']],
        ['alfonso', 'Joyce Ann T. Alfonso',  'Research Associate & Design Consultant',
         'Supports the research activities of the project and advises on design, so that BARCOM is clearer, more accessible and easier to use for different kinds of user.',
         ['Research Support','Design Consultation','UI/UX Recommendations','Usability','Research Documentation']],
        ['rosales', 'Mary Joyce R. Rosales', 'Research Assistant & Records Manager',
         'Supports the team\'s research and manages project records, documentation, references and other information needed for the development and evaluation of BARCOM.',
         ['Research Assistance','Records Management','Documentation','Requirements Documentation']],
        ['sacopon', 'Frenchie B. Sacopon',   'Statistical Researcher & System Analyst',
         'Conducts technical and statistical research and analyses system requirements, processes and workflows to support the development and evaluation of BARCOM.',
         ['Statistical Research','Systems Analysis','Requirements Analysis','System Evaluation']],
      ] as [$slug, $name, $role, $about, $tags]): ?>
        <article class="ld-member">
          <img class="ld-member-photo" src="<?= asset('images/team/' . $slug . '.jpg') ?>"
               alt="<?= e($name) ?>" loading="lazy" width="400" height="400">
          <div class="ld-member-body">
            <h3 class="ld-member-name"><?= e($name) ?></h3>
            <span class="ld-member-role"><?= e($role) ?></span>
            <p><?= e($about) ?></p>
            <ul class="ld-member-tags">
              <?php foreach ($tags as $t): ?><li><?= e($t) ?></li><?php endforeach; ?>
            </ul>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- ══ 13 · Research context ════════════════════════════════════════════ -->
  <section class="ld-lsec ld-lsec-alt">
    <div class="ld-lsec-head">
      <span class="ld-eyebrow">Research &amp; Development</span>
      <h2 class="ld-lsec-title"><?= e(t('Our Research Focus')) ?></h2>
      <p class="ld-lsec-lead"><?= e(t('BARCOM was built as part of an academic research and development initiative focused on improving complaint management through information systems, artificial intelligence, geographic analytics and data-driven governance.')) ?></p>
    </div>
    <div class="ld-focus-grid">
      <?php foreach ([
        ['Digital Complaint Management', 'A structured digital process for recording, validating, tracking, monitoring and completing complaints and incidents.'],
        ['Artificial Intelligence', 'AI-assisted categorisation based on the narration, including cases with more than one category.'],
        ['Statistics & Data Analytics', 'Statistical analysis and data visualisation to reveal trends, patterns and distributions.'],
        ['Geographic Analytics', 'Aggregated patterns by barangay and city, without exposing personal information.'],
        ['Citizen-Centered Design', 'Simple, accessible and easy to use for residents and barangay personnel.'],
        ['Data-Driven Governance', 'Validated information to support better-informed planning and decision-making.'],
      ] as [$h, $t]): ?>
        <div class="ld-focus">
          <span class="ld-focus-h"><?= e($h) ?></span>
          <p><?= e($t) ?></p>
        </div>
      <?php endforeach; ?>
    </div>

    <blockquote class="ld-commitment">
      <p>"Technology should not replace public service. It should help make public service better."</p>
      <footer><?= e(t('We believe technology does not replace the responsibility and judgement of public servants. It should serve as a supporting tool that makes public service more organised, transparent, efficient and data-driven.')) ?></footer>
    </blockquote>
  </section>

  <!-- ══ 14 · Closing call to action ══════════════════════════════════════ -->
  <section class="ld-closing">
    <h2 class="ld-closing-title"><?= e(t('A Better Process. A Clearer Service.')) ?></h2>
    <p><?= e(t('Every complaint and incident is part of the voice of the community. Through careful recording, responsible processing and the use of data, BARCOM aims to help build a more responsive and accountable public service.')) ?></p>
    <div class="ld-hero-actions" style="justify-content:center">
      <a class="btn btn-primary ld-btn-lg" href="<?= e($start) ?>"><?= Auth::check() ? 'Pumunta sa Dashboard' : 'Magsimula sa BARCOM' ?></a>
      <a class="btn btn-secondary ld-btn-lg" href="<?= url('analytics') ?>"><?= e(t('View the Public Analytics')) ?></a>
    </div>
    <p class="ld-closing-final"><?= e(t('Submit your complaint. Follow every step. Together, let us improve the service to our community.')) ?></p>
  </section>

  <!-- ══ Legal ════════════════════════════════════════════════════════════ -->
  <section class="ld-lsec ld-legal" id="tuntunin">
    <?php // The footer links here, so these sections must exist. Short and
          // plain: what is collected, who sees it, and the terms of use. ?>
    <div class="ld-legal-grid">
      <div>
        <span class="ld-legal-h">Privacy Notice</span>
        <p><?= e(t('The information you give BARCOM is used only to process your complaint or incident. It is seen only by authorised barangay staff involved in the case. The public analytics are aggregated and contain no personal information. Cases in sensitive categories, such as VAWC, are seen only by staff with permission.')) ?></p>
      </div>
      <div>
        <span class="ld-legal-h">Terms of Use</span>
        <p><?= e(t('Use BARCOM for real barangay complaints and incidents. A deliberately false report may not be accepted. BARCOM is an academic research and development project and does not replace going to the barangay in person where that is needed.')) ?></p>
      </div>
      <div>
        <span class="ld-legal-h">Accessibility</span>
        <p><?= e(t('BARCOM is designed for phones and computers, is written in plain language, and works with a keyboard. If you have difficulty, barangay staff can help during office hours.')) ?></p>
      </div>
    </div>
  </section>

</main>
