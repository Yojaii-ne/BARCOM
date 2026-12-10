<?php
/**
 * What each role sees beyond the public board.
 *
 * Staff get their own barangay and their own actions; the Admin adds their
 * barangay's staff, validation rate and agencies; the Superadmin adds the
 * integrity report. Each block is gated on the tier rather than hidden with
 * CSS, so a role cannot read what it should not by viewing source.
 */
?>
<?php if ($tier === 'employee'): ?>
  <div class="box">
    <div>
      <h6 style="margin:0 0 3px">Ang inyong barangay</h6>
      <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent)">
        Barangay <?= e($ownBarangayName) ?> lamang. Ang ibang barangay ay makikita
        sa buod ng lungsod sa itaas.
      </span>
    </div>
    <?= Chart::bars(array_map(
          fn($c) => ['label' => $c['name'], 'value' => (int) $c['total']],
          $ownCategories), 'Napatunayang kaso kada kategorya sa inyong barangay.') ?>
  </div>
<?php endif; ?>

<?php if (!empty($personal)): ?>
  <div class="box">
    <div>
      <h6 style="margin:0 0 3px">Ang inyong naaksyunan</h6>
      <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent)">
        Bilang ng kasong inyong personal na inaksyunan sa panahong ito.
      </span>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:2px;background:var(--color-divider)">
      <?php foreach ($personal as $label => $n): if ($label === 'Total') continue; ?>
        <div style="background:var(--color-bg);padding:14px;display:flex;flex-direction:column;gap:3px">
          <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
            <?= e($label) ?>
          </span>
          <span style="font-family:var(--font-heading);font-weight:800;font-size:22px;line-height:1">
            <?= (int) $n ?>
          </span>
        </div>
      <?php endforeach; ?>
    </div>
    <span class="row-meta">Kabuuan: <?= (int) $personal['Total'] ?> aksyon</span>
  </div>
<?php endif; ?>

<?php if (in_array($tier, ['admin','superadmin'], true)): ?>
  <!-- ── Validation rate ─────────────────────────────────────────────────── -->
  <div class="box">
    <div class="section-head" style="margin:0">
      <div>
        <h6 style="margin:0 0 3px">Validation rate</h6>
        <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent);text-wrap:pretty">
          <?= $tier === 'superadmin' ? 'Buong lungsod.' : 'Sa inyong barangay.' ?>
          Ilan sa mga isinumite ang naaksyunan talaga — ang parehong bilang na
          nasa apat na kahon sa itaas, tiningnan mula sa panig ng barangay.
        </span>
      </div>
      <span style="font-family:var(--font-heading);font-weight:800;font-size:30px">
        <?= e($validation['rate']) ?>%
      </span>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:2px;background:var(--color-divider)">
      <?php foreach ([
        ['Napatunayan', $validation['valid']],
        ['Hindi nagpatuloy', $validation['excluded']],
        ['Na-raise sa Admin', $validation['raised']],
        ['Kabuuang isinumite', $validation['total']],
      ] as [$label, $n]): ?>
        <div style="background:var(--color-bg);padding:14px;display:flex;flex-direction:column;gap:3px">
          <span style="font-size:10.5px;letter-spacing:0.08em;text-transform:uppercase;color:color-mix(in srgb,var(--color-text) 55%,transparent)">
            <?= e($label) ?>
          </span>
          <span style="font-family:var(--font-heading);font-weight:800;font-size:22px;line-height:1">
            <?= (int) $n ?>
          </span>
        </div>
      <?php endforeach; ?>
    </div>

    <?php if ($validation['breakdown']): ?>
      <!-- Broken out by reason: "forty excluded" invites suspicion,
           "thirty-one still pending" explains. -->
      <div style="display:flex;flex-direction:column;gap:6px">
        <span class="page-kicker">Bakit hindi nagpatuloy</span>
        <?php foreach ($validation['breakdown'] as $status => $d): ?>
          <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:baseline">
            <span class="tag tag-neutral" style="font-size:10.5px"><?= e($status) ?></span>
            <span style="font-family:ui-monospace,monospace;font-size:13px"><?= (int) $d['count'] ?></span>
            <span class="row-meta"><?= e($d['reason']) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- ── City agencies ───────────────────────────────────────────────────── -->
  <div class="box">
    <h6 style="margin:0">Mga isinangguni sa ahensya ng lungsod</h6>
    <?php if ($agencies): ?>
      <?= Chart::bars(array_map(
            fn($a) => ['label' => $a['name'], 'value' => (int) $a['total']],
            $agencies), 'Bilang ng kasong isinangguni kada ahensya.') ?>
      <div style="overflow-x:auto">
        <table class="data-table" style="min-width:420px">
          <thead><tr><th>Ahensya</th><th>Mga kategorya</th><th style="text-align:right">Bilang</th></tr></thead>
          <tbody>
            <?php foreach ($agencies as $a): ?>
              <tr>
                <td><strong><?= e($a['name']) ?></strong></td>
                <td>
                  <?php foreach ($a['categories'] as $cat => $n): ?>
                    <span class="tag tag-outline" style="font-size:10px"><?= e($cat) ?> · <?= (int) $n ?></span>
                  <?php endforeach; ?>
                </td>
                <td style="text-align:right"><?= (int) $a['total'] ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <p class="row-note" style="margin:0">Walang isinangguni sa panahong ito.</p>
    <?php endif; ?>
  </div>

  <?php if ($tier === 'admin' && $staffRows): ?>
    <div class="box" style="padding:0">
      <div style="padding:16px 18px;border-bottom:2px solid var(--color-divider)">
        <h6 style="margin:0">Kawani ng inyong barangay</h6>
        <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent)">
          Ang kawani ng ibang barangay ay hindi nakikita rito.
        </span>
      </div>
      <div style="overflow-x:auto">
        <table class="data-table" style="min-width:480px">
          <thead><tr><th>Kawani</th><th>Posisyon</th>
                     <th style="text-align:right">Hawak</th>
                     <th style="text-align:right">Naresolba</th>
                     <th style="text-align:right">Isinangguni</th></tr></thead>
          <tbody>
            <?php foreach ($staffRows as $s): ?>
              <tr>
                <td><strong><?= e($s['name']) ?></strong></td>
                <td><?= e($s['position']) ?></td>
                <td style="text-align:right"><?= (int) $s['handled'] ?></td>
                <td style="text-align:right"><?= (int) $s['resolved'] ?></td>
                <td style="text-align:right"><?= (int) $s['escalated'] ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php if ($tier === 'superadmin'): ?>
  <!-- ── The public dashboard's schedule ──────────────────────────────────── -->
  <form method="post" action="<?= url('superadmin/analytics/refresh') ?>" class="box">
    <?= csrfField() ?>
    <div>
      <h6 style="margin:0 0 3px">Pampublikong dashboard</h6>
      <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent);text-wrap:pretty">
        Ang nakikita ng residente ay ang huling na-update, hindi ang live na
        bilang — ang bagong sumbong ay hindi pa nasusuri ninuman.
        <?= $lastRefresh
              ? 'Huling na-update noong ' . e(date('M j, Y · g:i A', strtotime($lastRefresh))) . '.'
              : 'Hindi pa ito na-update kahit minsan.' ?>
      </span>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">
      <div class="field">
        <label for="refresh_time">Oras ng awtomatikong update</label>
        <input class="input" style="min-height:46px" type="time" id="refresh_time"
               name="refresh_time" value="<?= e($refreshTime) ?>">
      </div>
      <div class="field" style="justify-content:flex-end">
        <label class="checkbox">
          <input type="checkbox" name="auto_refresh" value="1" <?= $autoRefresh ? 'checked' : '' ?>>
          <span>Awtomatikong mag-update araw-araw</span>
        </label>
      </div>
    </div>

    <div class="form-actions" style="gap:8px">
      <button type="submit" class="btn btn-primary">I-save ang iskedyul</button>
      <button type="submit" name="action" value="now" class="btn btn-secondary">
        I-update ngayon
      </button>
    </div>
  </form>

  <div class="box">
    <div class="section-head" style="margin:0">
      <div>
        <h6 style="margin:0 0 3px">Data integrity</h6>
        <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent)">
          Ang hindi kasama sa pampublikong bilang, at kung bakit. Ito ang sagot
          sa tanong na "bakit apatnapu ang nakalagay gayong animnapu ang isinumite".
        </span>
      </div>
      <span style="font-family:var(--font-heading);font-weight:800;font-size:30px">
        <?= (int) $integrity['excluded'] ?>
      </span>
    </div>

    <?php foreach ($integrity['byBarangay'] as $name => $d): ?>
      <div style="display:flex;flex-direction:column;gap:5px;border-top:1px solid var(--color-divider);padding-top:10px">
        <div class="cluster">
          <span style="font-family:var(--font-heading);font-weight:800;font-size:14px">
            <?= e($name) ?>
          </span>
          <span class="row-meta"><?= (int) $d['total'] ?> hindi kasama</span>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:6px">
          <?php foreach ($d['statuses'] as $st): ?>
            <span class="tag tag-outline" style="font-size:10.5px">
              <?= e($st['status']) ?> · <?= (int) $st['count'] ?> — <?= e($st['reason']) ?>
            </span>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>

    <?php if (!$integrity['byBarangay']): ?>
      <p class="row-note" style="margin:0">
        Lahat ng kasong isinumite sa panahong ito ay naaksyunan. Walang hindi kasama.
      </p>
    <?php endif; ?>
  </div>
<?php endif; ?>
