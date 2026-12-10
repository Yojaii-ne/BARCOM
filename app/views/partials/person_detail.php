<?php
/**
 * One complainant or respondent, with their demographic detail and the cases
 * they are named on.
 *
 * Shared by the Employee, Admin and Superadmin; $rp picks whose routes the
 * forms post to. These people hold no account, so this page is the only
 * record of them the barangay has.
 */
$rp = $routePrefix;
$roleLabels = ['complainant' => 'Complainant', 'respondent' => 'Respondent', 'witness' => 'Witness'];
?>
<main class="page" style="max-width:900px;gap:18px">

  <a class="btn btn-ghost" style="align-self:flex-start;min-height:44px"
     href="<?= url($rp . '/citizens') ?>?tab=<?= e($backTab) ?>">← Citizens</a>

  <div>
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
      <h2 style="margin:0;font-size:clamp(24px,5vw,32px);letter-spacing:-0.02em">
        <?= e($person['full_name']) ?>
      </h2>
      <?php if ($person['is_archived']): ?>
        <span class="tag tag-neutral" style="font-size:12px;padding:5px 12px">Archived</span>
      <?php endif; ?>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px">
      <?php foreach ($roles as $r): ?>
        <span class="tag tag-outline" style="font-size:12px;padding:5px 12px">
          <?= e($roleLabels[$r] ?? ucfirst($r)) ?>
        </span>
      <?php endforeach; ?>
      <?php if (empty($person['user_id'])): ?>
        <span class="tag tag-neutral" style="font-size:12px;padding:5px 12px">Walang account</span>
      <?php else: ?>
        <span class="tag tag-accent" style="font-size:12px;padding:5px 12px">
          Rehistrado — <?= e($person['account_email']) ?>
        </span>
      <?php endif; ?>
    </div>
    <span style="display:block;margin-top:8px;font-size:12.5px;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
      Huling na-edit <?= e(date('M j, Y · g:i A', strtotime($person['updated_at']))) ?>
      <?= $person['edited_by_name'] ? ' ni ' . e($person['edited_by_name']) : ' — awtomatiko mula sa form' ?>
    </span>
  </div>

  <?php if ($person['is_archived']): ?>
    <div class="box box-accent">
      <h6 style="margin:0">Naka-archive ang talaang ito</h6>
      <p class="row-note" style="margin:0">
        Hindi na ito lalabas sa listahan ng Citizens, ngunit nananatili ito sa mga kasong
        binanggit siya. Maaari itong ibalik anumang oras.
      </p>
    </div>
  <?php endif; ?>

  <!-- Demographic detail. Editable because it is usually taken down by hand. -->
  <form method="post" action="<?= url($rp . '/citizens/person/save') ?>" class="box">
    <?= csrfField() ?>
    <input type="hidden" name="person_id" value="<?= e($person['id']) ?>">
    <input type="hidden" name="tab" value="<?= e($backTab) ?>">

    <div style="display:flex;flex-direction:column;gap:3px">
      <h6 style="margin:0">Impormasyon</h6>
      <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
        Para sa demograpikong tala at sa mga abiso ng pagdinig.
      </span>
    </div>

    <div class="form-grid">
      <div class="field field-wide">
        <label for="full_name">Buong pangalan</label>
        <input class="input" style="min-height:46px" id="full_name" name="full_name" required
               value="<?= e($person['full_name']) ?>">
      </div>

      <div class="field">
        <label for="contact_no">Contact number</label>
        <input class="input" style="min-height:46px" id="contact_no" name="contact_no"
               value="<?= e($person['contact_no'] ?? '') ?>" placeholder="09XXXXXXXXX"
               type="tel" inputmode="numeric" maxlength="11" pattern="09[0-9]{9}"
               data-digits-only data-ph-mobile
               title="11 digits, nagsisimula sa 09 — halimbawa 09171234567">
        <span class="field-hint" data-hint-for="contact_no"></span>
      </div>

      <div class="field">
        <label for="barangay_id">Barangay</label>
        <select class="input" style="min-height:46px" id="barangay_id" name="barangay_id">
          <option value="">— Hindi alam —</option>
          <?php foreach ($barangays as $b): ?>
            <option value="<?= e($b['id']) ?>" <?= (int) $person['barangay_id'] === (int) $b['id'] ? 'selected' : '' ?>>
              <?= e($b['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field field-wide">
        <label for="address">Address</label>
        <input class="input" style="min-height:46px" id="address" name="address"
               value="<?= e($person['address'] ?? '') ?>" placeholder="Blk / Lot / Street, Purok o Sitio">
      </div>

      <div class="field">
        <label for="birthdate">Petsa ng kapanganakan</label>
        <input class="input" style="min-height:46px" type="date" id="birthdate" name="birthdate"
               value="<?= e($person['birthdate'] ?? '') ?>">
      </div>

      <div class="field">
        <label for="sex">Kasarian</label>
        <select class="input" style="min-height:46px" id="sex" name="sex">
          <option value="">— Hindi nakasaad —</option>
          <?php foreach (['Male','Female','Prefer not to say'] as $opt): ?>
            <option value="<?= e($opt) ?>" <?= ($person['sex'] ?? '') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field">
        <label for="civil_status">Civil status</label>
        <select class="input" style="min-height:46px" id="civil_status" name="civil_status">
          <option value="">— Hindi nakasaad —</option>
          <?php foreach (['Single','Married','Widowed','Separated'] as $opt): ?>
            <option value="<?= e($opt) ?>" <?= ($person['civil_status'] ?? '') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field">
        <label for="occupation">Hanapbuhay</label>
        <input class="input" style="min-height:46px" id="occupation" name="occupation"
               value="<?= e($person['occupation'] ?? '') ?>">
      </div>

      <div class="field field-wide">
        <label for="remarks">Karagdagang tala</label>
        <textarea class="input" id="remarks" name="remarks"
                  placeholder="Anumang detalyeng makakatulong sa pagdinig."><?= e($person['remarks'] ?? '') ?></textarea>
      </div>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">I-save ang pagbabago</button>
    </div>
  </form>

  <!-- Archiving is separate from saving, so it cannot happen by accident. -->
  <form method="post" action="<?= url($rp . '/citizens/person/archive') ?>" class="box"
        data-confirm-submit="<?= $person['is_archived']
              ? 'Ibabalik ito sa listahan ng Citizens. Magpatuloy?'
              : 'Itatago ito sa listahan ng Citizens. Mananatili pa rin ito sa mga kaso. Magpatuloy?' ?>">
    <?= csrfField() ?>
    <input type="hidden" name="person_id" value="<?= e($person['id']) ?>">
    <input type="hidden" name="tab" value="<?= e($backTab) ?>">
    <input type="hidden" name="archived" value="<?= $person['is_archived'] ? '0' : '1' ?>">

    <div style="display:flex;flex-direction:column;gap:3px">
      <h6 style="margin:0"><?= $person['is_archived'] ? 'Ibalik ang talaan' : 'I-archive ang talaan' ?></h6>
      <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)">
        <?= $person['is_archived']
              ? 'Muli itong lalabas sa listahan ng Citizens.'
              : 'Hindi ito buburahin — mananatili ito sa bawat kasong binanggit siya.' ?>
      </span>
    </div>
    <div class="form-actions">
      <button type="submit" class="btn btn-secondary">
        <?= $person['is_archived'] ? 'Ibalik sa listahan' : 'I-archive' ?>
      </button>
    </div>
  </form>

  <div>
    <div class="section-head">
      <h6 style="margin:0">Mga kasong kinasangkutan</h6>
      <span class="row-meta"><?= count($cases) ?> <?= count($cases) === 1 ? 'kaso' : 'mga kaso' ?></span>
    </div>
    <div class="row-list">
      <?php foreach ($cases as $c): [$bg, $fg] = statusColors($c['status']); ?>
        <a class="row" href="<?= url($rp . '/case/' . $c['id']) ?>">
          <span class="row-main">
            <span class="row-trk"><?= e($c['tracking_no']) ?></span>
            <span class="cluster">
              <span class="row-title"><?= e($c['category_name'] ?: 'Uncategorized') ?></span>
              <span class="tag tag-outline" style="font-size:10.5px">
                <?= e($roleLabels[$c['role']] ?? ucfirst($c['role'])) ?>
              </span>
            </span>
            <span class="row-meta">
              Mula sa <?= e(strtoupper($c['source'])) ?> · <?= e(timeAgo($c['created_at'])) ?>
            </span>
          </span>
          <span class="tag" style="background:<?= $bg ?>;color:<?= $fg ?>"><?= e($c['status']) ?></span>
        </a>
      <?php endforeach; ?>
      <?php if (!$cases): ?>
        <div class="empty">
          <p class="empty-title">Walang kasong nakatala.</p>
          <p class="empty-note">Lilitaw dito ang bawat kasong binanggit siya.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

</main>
