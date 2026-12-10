<?php
/**
 * The barangays themselves — the Overview tab.
 *
 * Kapitan and contact are edited in place: they change often enough that a
 * separate page for two fields would be more clicks than the edit is worth.
 * Everything else is a link to where that thing is actually managed.
 */
?>
<div style="overflow-x:auto">
  <table class="data-table" style="min-width:900px">
    <thead>
      <tr>
        <th>Barangay</th>
        <th>Kapitan</th>
        <th>Email / Contact</th>
        <th>Administrator</th>
        <th style="text-align:right">Kawani</th>
        <th style="text-align:right">Kaso</th>
        <th>Status</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($barangays as $b): ?>
        <tr>
          <td>
            <strong><?= e($b['name']) ?></strong>
            <br><span class="row-meta" style="font-family:ui-monospace,monospace"><?= e($b['code']) ?></span>
          </td>

          <!-- Two fields, one form: saving either saves both, which is what
               someone correcting a row expects. -->
          <td colspan="2" style="padding-right:0">
            <form method="post" action="<?= url('superadmin/barangays/save') ?>"
                  style="display:flex;flex-wrap:wrap;gap:6px;align-items:center">
              <?= csrfField() ?>
              <input type="hidden" name="id" value="<?= e($b['id']) ?>">
              <input class="input" style="min-height:38px;flex:1 1 150px;font-size:13px"
                     name="captain" value="<?= e($b['captain'] ?? '') ?>" placeholder="Pangalan ng kapitan">
              <input class="input" style="min-height:38px;flex:1 1 170px;font-size:13px"
                     type="email" name="email" value="<?= e($b['email'] ?? '') ?>" placeholder="email@barangay.gov.ph">
              <input class="input" style="min-height:38px;flex:1 1 130px;font-size:13px"
                     name="contact_no" value="<?= e($b['contact_no'] ?? '') ?>"
                     type="tel" inputmode="numeric" maxlength="11" pattern="09[0-9]{9}"
                     data-digits-only data-ph-mobile placeholder="09XXXXXXXXX"
                     title="11 digits, nagsisimula sa 09">
              <button type="submit" class="btn btn-secondary" style="min-height:38px;font-size:12px">Save</button>
            </form>
          </td>

          <td>
            <?php if (!empty($b['admin_id'])): ?>
              <!-- From here the Superadmin can open, edit or archive them. -->
              <a href="<?= url('superadmin/employee/' . $b['admin_id']) ?>"
                 style="font-family:var(--font-heading);font-weight:800;color:var(--color-accent-700)">
                <?= e($b['admin_name']) ?>
              </a>
              <br><span class="row-meta"><?= e($b['admin_email']) ?></span>
            <?php else: ?>
              <a class="btn btn-secondary" style="min-height:38px;font-size:12px"
                 href="<?= url('superadmin/barangays') ?>?tab=administrators&barangay=<?= e($b['id']) ?>">
                + Add
              </a>
            <?php endif; ?>
          </td>

          <td style="text-align:right"><?= (int) $b['staff_count'] ?></td>
          <td style="text-align:right">
            <?= (int) $b['case_count'] ?>
            <?php if ((int) $b['active_cases']): ?>
              <br><span class="row-meta"><?= (int) $b['active_cases'] ?> aktibo</span>
            <?php endif; ?>
          </td>

          <td>
            <span class="tag <?= $b['is_active'] ? 'tag-accent' : 'tag-neutral' ?>">
              <?= $b['is_active'] ? 'Active' : 'Archived' ?>
            </span>
          </td>

          <td style="text-align:right">
            <form method="post" action="<?= url('superadmin/barangays/archive') ?>"
                  data-confirm-submit="<?= $b['is_active']
                        ? 'Hindi na makakapagtala ng bagong kaso ang barangay na ito. Magpatuloy?'
                        : 'Ibabalik ito sa serbisyo. Magpatuloy?' ?>">
              <?= csrfField() ?>
              <input type="hidden" name="id" value="<?= e($b['id']) ?>">
              <input type="hidden" name="active" value="<?= $b['is_active'] ? '0' : '1' ?>">
              <button type="submit" class="btn btn-ghost" style="min-height:38px;font-size:12px">
                <?= $b['is_active'] ? 'Archive' : 'Restore' ?>
              </button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>

      <?php if (!$barangays): ?>
        <tr><td colspan="8">
          <p class="empty-title">Wala pang barangay.</p>
          <p class="empty-note">Idagdag ang una sa form sa ibaba.</p>
        </td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<!-- Kept where it has always been, at the foot of Overview. -->
<form method="post" action="<?= url('superadmin/barangays/save') ?>" class="box">
  <?= csrfField() ?>
  <h6 style="margin:0">Magdagdag ng barangay</h6>
  <div class="form-grid">
    <div class="field">
      <label for="nb_name">Pangalan</label>
      <input class="input" style="min-height:46px" id="nb_name" name="name" required
             placeholder="Halimbawa: Paliparan 4">
    </div>
    <div class="field">
      <label for="nb_code">Code</label>
      <input class="input" style="min-height:46px" id="nb_code" name="code" required
             placeholder="PALIPARAN4">
      <span style="display:block;font-size:12px;margin-top:5px;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
        Ginagamit ito sa tracking number, kaya hindi na ito mapapalitan.
      </span>
    </div>
    <div class="field">
      <label for="nb_captain">Kapitan</label>
      <input class="input" style="min-height:46px" id="nb_captain" name="captain">
    </div>
    <div class="field">
      <label for="nb_email">Email</label>
      <input class="input" style="min-height:46px" type="email" id="nb_email" name="email">
    </div>
    <div class="field">
      <label for="nb_contact">Contact number</label>
      <input class="input" style="min-height:46px" id="nb_contact" name="contact_no"
             type="tel" inputmode="numeric" maxlength="11" pattern="09[0-9]{9}"
             data-digits-only data-ph-mobile placeholder="09XXXXXXXXX"
             title="11 digits, nagsisimula sa 09">
      <span class="field-hint" data-hint-for="nb_contact"></span>
    </div>
    <div class="field field-wide">
      <label for="nb_hall">Hall address</label>
      <input class="input" style="min-height:46px" id="nb_hall" name="hall_address">
    </div>
  </div>
  <div class="form-actions">
    <button type="submit" class="btn btn-primary">Idagdag ang barangay</button>
  </div>
</form>
