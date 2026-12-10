<main class="page page-narrow">
  <div>
    <span class="page-kicker">Configurations</span>
    <h2 class="page-title">Mga setting ng sistema.</h2>
  </div>

  <form method="post" action="<?= url('superadmin/configurations/save') ?>" class="stack">
    <?= csrfField() ?>

    <?php // ── Geographic heat map ────────────────────────────────────────── ?>
    <div class="box">
      <div class="section-head" style="margin:0">
        <h6 style="margin:0"><?= e(t('Geographic heat map')) ?></h6>
        <?php $mapOn = ($map['enabled'] ?? '0') === '1'; ?>
        <span class="row-meta state-flag">
          <span class="state-dot <?= $mapOn ? 'is-on' : '' ?>" aria-hidden="true"></span>
          <?= $mapOn ? 'Naka-on' : 'Naka-off' ?>
        </span>
      </div>

      <p class="row-note" style="margin:0">
        Ipinapakita ang bilang ng kaso kada barangay sa Analytics. Ang mga
        koordinado ng bawat barangay ay inilalagay sa Barangays — ang walang
        koordinado ay hindi lumalabas sa mapa.
      </p>

      <?php // The switch sits on its own row above the settings it
            // governs, not inside the grid of fields. In the grid it
            // shared a cell with its own caption. ?>
      <div class="switch-row">
          <?php // BEFORE the checkbox, not after. Both fields post when the
                // box is ticked, and PHP keeps the LAST value — so a hidden
                // "0" placed afterwards silently saved every switch as OFF. ?>
          <input type="hidden" name="config[map][enabled]" value="0">
          <label class="switch">
            <input type="checkbox" name="config[map][enabled]" value="1"
                   <?= ($map['enabled'] ?? '0') === '1' ? 'checked' : '' ?>>
            <span class="switch-track" aria-hidden="true"><span class="switch-knob"></span></span>
            <span class="switch-label">Ipakita ang heat map sa Analytics</span>
          </label>
      </div>
      <div class="form-grid">

        <?php // Nothing else to configure. OpenStreetMap tiles need no
              // account and no key — the MapTiler key, style URL, centre and
              // zoom were all removed with it. The map frames itself on the
              // barangays that have coordinates, which is more reliable than
              // a centre typed in by hand. ?>
        <div class="field field-wide">
          <span class="row-note">
            Gumagamit ng OpenStreetMap. Walang kailangang API key.
            Ang mga koordinado ng barangay ay inilalagay sa Barangays, at ang
            kulay kada kategorya ay sa Mga Kategorya.
          </span>
        </div>
      </div>
    </div>

    <?php // ── AI-assisted categorisation ──────────────────────────────────
          // First, because it is the setting most likely to be changed and
          // the one with a third party and a bill attached. ?>
    <div class="box">
      <div class="section-head" style="margin:0">
        <h6 style="margin:0">AI-assisted categorization</h6>
        <?php $aiOn = ($ai['enabled'] ?? '0') === '1'; ?>
        <span class="row-meta state-flag">
          <span class="state-dot <?= $aiOn ? 'is-on' : '' ?>" aria-hidden="true"></span>
          <?= $aiOn ? 'Naka-on' : 'Naka-off' ?>
        </span>
      </div>

      <p class="row-note" style="margin:0">
        Nagmumungkahi lamang ang modelo — hindi ito nagdedesisyon. Ang
        naitatalang kategorya ay galing pa rin sa keyword engine o sa staff.
        Ang mga kasong VAWC ay hindi kailanman ipinapadala palabas.
      </p>

      <?php // The switch sits on its own row above the settings it
            // governs, not inside the grid of fields. In the grid it
            // shared a cell with its own caption. ?>
      <div class="switch-row">
          <?php // BEFORE the checkbox, not after. Both fields post when the
                // box is ticked, and PHP keeps the LAST value — so a hidden
                // "0" placed afterwards silently saved every switch as OFF. ?>
          <input type="hidden" name="config[ai][enabled]" value="0">
          <label class="switch">
            <input type="checkbox" name="config[ai][enabled]" value="1"
                   <?= ($ai['enabled'] ?? '0') === '1' ? 'checked' : '' ?>>
            <span class="switch-track" aria-hidden="true"><span class="switch-knob"></span></span>
            <span class="switch-label">Gamitin ang AI bilang pangalawang opinyon</span>
          </label>
          <?php // An unchecked checkbox sends nothing, so a hidden field
                // carries the "off" value; the browser sends both and the
                // later one wins. Without this the setting could be turned
                // on but never off. ?>
        </div>
      <div class="form-grid">

        <div class="field field-wide">
          <label for="ai_key">API key</label>
          <input class="input" style="min-height:46px" type="password" id="ai_key"
                 name="config[ai][api_key]" autocomplete="new-password"
                 placeholder="<?= !empty($ai['api_key']) ? 'Naka-save na — iwanang blanko kung walang pagbabago' : 'sk-…' ?>"
                 value="">
          <span class="row-note">
            <?= !empty($ai['api_key'])
                  ? 'May naka-save na key. Ang blangkong field ay hindi ito binubura.'
                  : 'Wala pang naka-save na key.' ?>
          </span>
        </div>

        <div class="field">
          <label for="ai_model">Model</label>
          <input class="input" style="min-height:46px" id="ai_model" name="config[ai][model]"
                 value="<?= e($ai['model'] ?? 'gpt-5.6-luna') ?>" placeholder="gpt-5.6-luna">
          <span class="row-note">Ipinapadala nang buo sa provider.</span>
        </div>

        <div class="field">
          <label for="ai_timeout">Timeout (segundo)</label>
          <input class="input" style="min-height:46px" type="number" min="2" max="30"
                 id="ai_timeout" name="config[ai][timeout]" value="<?= e($ai['timeout'] ?? '8') ?>">
        </div>

        <div class="field">
          <label for="ai_cap">Monthly cap</label>
          <input class="input" style="min-height:46px" type="number" min="0"
                 id="ai_cap" name="config[ai][monthly_cap]" value="<?= e($ai['monthly_cap'] ?? '2000') ?>">
          <span class="row-note">0 = walang limitasyon.</span>
        </div>

        <div class="field field-wide">
          <label for="ai_endpoint">Endpoint</label>
          <input class="input" style="min-height:46px" id="ai_endpoint" name="config[ai][endpoint]"
                 value="<?= e($ai['endpoint'] ?? 'https://api.openai.com/v1/chat/completions') ?>">
        </div>
      </div>

      <?php
        // What the categoriser has actually been doing.
        //
        // Every failure path in AiCategorizer is deliberately quiet — a
        // complaint must never be blocked because a third party is down — but
        // quiet became invisible: the only way to know it had never run was
        // to read the database. This says so on the page.
        $aiLog = Database::all(
            "SELECT created_at, outcome, error, model FROM ai_log ORDER BY id DESC LIMIT 5");
        $aiLast = $aiLog[0] ?? null;
      ?>
      <div class="ai-status">
        <span class="row-meta" style="font-weight:700"><?= e(t('Recent activity')) ?></span>

        <?php if (!$aiLog): ?>
          <span class="row-note"><?= e(t('Nothing recorded yet — nothing has asked the model.')) ?></span>
        <?php else: ?>
          <?php if (($aiLast['outcome'] ?? '') === 'disabled'): ?>
            <span class="row-note ai-status-warn">
              <?= e(t('The last request was refused because the feature is switched off, or no API key is saved. Turn the switch on, paste the key, press I-save, then Subukan ang koneksyon.')) ?>
            </span>
          <?php endif; ?>

          <div class="ai-log">
            <?php foreach ($aiLog as $row): ?>
              <span class="ai-log-row">
                <span class="ai-log-when"><?= e(date('M j, g:i A', strtotime($row['created_at']))) ?></span>
                <span class="ai-log-out ai-out-<?= e($row['outcome']) ?>"><?= e($row['outcome']) ?></span>
                <span class="ai-log-err"><?= e($row['error'] ?: ($row['model'] ?: '')) ?></span>
              </span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary" style="min-height:46px">I-save</button>
        <?php // Sends one real request and reports what came back. Save
              // first: it tests what is stored, not what is typed. ?>
        <button type="submit" form="ai-test" class="btn btn-secondary" style="min-height:46px">
          Subukan ang koneksyon
        </button>
      </div>
      <span class="row-note">I-save muna bago subukan — ang naka-save na setting ang sinusubukan.</span>
    </div>

    <div class="box">
      <h6 style="margin:0">SMS integration</h6>
      <div class="form-grid">
        <div class="field">
          <label for="sms_provider">Provider</label>
          <input class="input" id="sms_provider" name="config[sms][provider]"
                 value="<?= e($sms['provider'] ?? '') ?>" placeholder="Semaphore, Twilio…">
        </div>
        <div class="field">
          <label for="sms_sender">Sender name</label>
          <input class="input" id="sms_sender" name="config[sms][sender_name]"
                 value="<?= e($sms['sender_name'] ?? '') ?>" placeholder="BARCOM">
        </div>
        <div class="field field-wide">
          <label for="sms_key">API key</label>
          <input class="input" type="password" id="sms_key" name="config[sms][api_key]"
                 value="<?= e($sms['api_key'] ?? '') ?>">
        </div>
      </div>
    </div>

    <div class="box">
      <div class="section-head" style="margin:0">
        <h6 style="margin:0 0 3px">Email integration</h6>
        <?php $emailOn = ($email['enabled'] ?? '1') !== '0'; ?>
        <span class="row-meta state-flag">
          <span class="state-dot <?= $emailOn ? 'is-on' : '' ?>" aria-hidden="true"></span>
          <?= $emailOn ? 'Naka-on' : 'Naka-off' ?>
        </span>
      </div>
      <div>
        <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent);text-wrap:pretty">
          Ito ang nagpapadala ng verification code sa pag-sign up, ng pansamantalang
          password ng bagong kawani, at ng mga abiso. Ang <strong>username</strong>
          ang switch: habang blangko ito, walang ipinapadala.
        </span>
      </div>

      <div class="form-grid">
        <div class="field">
          <label for="smtp_host">SMTP host</label>
          <input class="input" style="min-height:46px" id="smtp_host" name="config[email][smtp_host]"
                 value="<?= e($email['smtp_host'] ?? '') ?>" placeholder="smtp.gmail.com">
        </div>
        <div class="field">
          <label for="smtp_port">SMTP port</label>
          <input class="input" style="min-height:46px" id="smtp_port" name="config[email][smtp_port]"
                 value="<?= e($email['smtp_port'] ?? '587') ?>" inputmode="numeric">
          <span style="display:block;font-size:12px;margin-top:5px;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
            587 para sa TLS, 465 para sa SSL.
          </span>
        </div>

        <div class="field">
          <label for="smtp_user">SMTP username</label>
          <input class="input" style="min-height:46px" id="smtp_user" name="config[email][smtp_user]"
                 value="<?= e($email['smtp_user'] ?? '') ?>" autocomplete="off"
                 placeholder="buong email ng magpapadala">
        </div>
        <div class="field">
          <label for="smtp_pass">SMTP password</label>
          <input class="input" style="min-height:46px" type="password" id="smtp_pass"
                 name="config[email][smtp_pass]" autocomplete="new-password"
                 value="<?= e($email['smtp_pass'] ?? '') ?>">
          <span style="display:block;font-size:12px;margin-top:5px;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
            Sa Gmail, isang <em>app password</em> ito — hindi ang password ng account.
          </span>
        </div>

        <div class="field">
          <label for="smtp_secure">Encryption</label>
          <select class="input" style="min-height:46px" id="smtp_secure" name="config[email][smtp_secure]">
            <?php foreach (['tls' => 'STARTTLS (587)', 'ssl' => 'SSL / TLS (465)',
                            'none' => 'Wala — sa loob lamang ng sariling network']
                           as $v => $label): ?>
              <option value="<?= e($v) ?>" <?= ($email['smtp_secure'] ?? 'tls') === $v ? 'selected' : '' ?>>
                <?= e($label) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="from_address">From address</label>
          <input class="input" style="min-height:46px" type="email" id="from_address"
                 name="config[email][from_address]" value="<?= e($email['from_address'] ?? '') ?>">
        </div>

        <div class="field field-wide">
          <?php // BEFORE the checkbox, not after. Both fields post when the
                // box is ticked, and PHP keeps the LAST value — so a hidden
                // "0" placed afterwards silently saved every switch as OFF. ?>
          <input type="hidden" name="config[email][enabled]" value="0">
          <label class="switch">
            <input type="checkbox" name="config[email][enabled]" value="1"
                   <?= ($email['enabled'] ?? '1') !== '0' ? 'checked' : '' ?>>
            <?php // An unchecked box posts nothing at all, so without this the
                  // switch could be turned on but never off: the save would
                  // simply not mention it and the old value would stand. The
                  // browser sends both and the later one wins. ?>
            <span class="switch-track" aria-hidden="true"><span class="switch-knob"></span></span>
            <span class="switch-label">
              Payagan ang pagpapadala
              <span style="display:block;font-size:12px;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
                Kapag naka-off, binubuo pa rin at itinatala ang mensahe ngunit hindi ipinapadala.
              </span>
            </span>
          </label>
      </div>
      </div>

      <!--
        A test that reports the actual SMTP reply. "Walang dumating" is not
        something anyone can act on; "535 bad credentials" is.
      -->
      <div style="border-top:1px solid var(--color-divider);padding-top:14px;display:flex;flex-direction:column;gap:8px">
        <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent)">
          I-save muna ang mga setting bago mag-test.
        </span>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end">
          <div class="field" style="flex:1 1 220px;margin:0">
            <label for="test_to">Padalhan ng pagsubok</label>
            <input class="input" style="min-height:46px" type="email" id="test_to" name="test_to"
                   form="email-test" value="<?= e(Auth::user()['email'] ?? '') ?>">
          </div>
          <button type="submit" form="email-test" class="btn btn-secondary" style="min-height:46px">
            Magpadala ng test
          </button>
        </div>
      </div>
    </div>

    <div class="box">
      <h6 style="margin:0">Data backups</h6>
      <div class="field">
        <label for="backup_frequency">Frequency</label>
        <select class="input" id="backup_frequency" name="config[backup][frequency]">
          <?php foreach (['Daily','Weekly','Monthly','Manual'] as $f): ?>
            <option value="<?= e($f) ?>" <?= ($backup['frequency'] ?? 'Weekly') === $f ? 'selected' : '' ?>>
              <?= e($f) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">I-save ang configuration</button>
    </div>
  </form>

  <div class="box">
    <div class="section-head" style="margin:0">
      <h6 style="margin:0">Kasaysayan ng backup</h6>
      <form method="post" action="<?= url('superadmin/configurations/backup') ?>">
        <?= csrfField() ?>
        <button type="submit" class="btn btn-secondary">Mag-backup ngayon</button>
      </form>
    </div>
    <div class="row-list">
      <?php foreach ($backups as $b): ?>
        <div class="row" style="cursor:default">
          <span class="row-main">
            <span class="row-title mono"><?= e(basename($b['file_path'])) ?></span>
            <span class="row-meta"><?= e(timeAgo($b['created_at'])) ?></span>
          </span>
          <span class="tag tag-outline"><?= e(ucfirst($b['status'])) ?></span>
        </div>
      <?php endforeach; ?>
      <?php if (!$backups): ?>
        <div class="empty">
          <p class="empty-title">Wala pang backup.</p>
          <p class="empty-note">Pindutin ang “Mag-backup ngayon”.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <form method="post" action="<?= url('superadmin/configurations/test-email') ?>" id="email-test">
    <?= csrfField() ?>
  </form>

  <?php // Outside the save form, because a form cannot be nested in another.
        // The button inside the AI box refers to this one by id. ?>
  <form method="post" action="<?= url('superadmin/configurations/test-ai') ?>" id="ai-test">
    <?= csrfField() ?>
  </form>

</main>
