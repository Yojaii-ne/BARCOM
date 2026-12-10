<?php
/**
 * The Admin's request form — one shape per kind, all posting to one route.
 *
 * Kept inside the tab it belongs to, so an Admin looking at keyword requests
 * is offered a keyword request and not a menu of three.
 */
?>
<form method="post" action="<?= url($rp . '/categories/request') ?>" class="form-grid">
  <?= csrfField() ?>
  <input type="hidden" name="kind" value="<?= e($tab) ?>">

  <?php if ($tab === 'category'): ?>
    <div class="field">
      <label for="rq_name">Pangalan ng kategorya</label>
      <input class="input" style="min-height:46px" id="rq_name" name="name" required
             placeholder="Halimbawa: Animal Control">
    </div>
    <div class="field">
      <label for="rq_dept">Nakatalagang desk</label>
      <input class="input" style="min-height:46px" id="rq_dept" name="department"
             placeholder="Halimbawa: Barangay Health Center">
    </div>
    <div class="field field-wide">
      <label for="rq_keywords">Panimulang keywords</label>
      <input class="input" style="min-height:46px" id="rq_keywords" name="keywords"
             placeholder="Ihiwalay ng kuwit: aso, kagat, gala">
    </div>

  <?php elseif ($tab === 'keyword'): ?>
    <div class="field">
      <label for="rq_cat">Kategorya</label>
      <select class="input" style="min-height:46px" id="rq_cat" name="category_id" required>
        <?php foreach ($allCategories as $c): ?>
          <option value="<?= e($c['id']) ?>"><?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="rq_tier">Severity level</label>
      <select class="input" style="min-height:46px" id="rq_tier" name="tier">
        <?php foreach (['HIGH','MEDIUM','LOW'] as $t): ?>
          <option value="<?= e($t) ?>" <?= $t === 'MEDIUM' ? 'selected' : '' ?>><?= e($t) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field field-wide">
      <label for="rq_kw">Keyword o mga keyword</label>
      <input class="input" style="min-height:46px" id="rq_kw" name="keyword" required
             placeholder="Ihiwalay ng kuwit: rambulan sa kanto, barilan">
    </div>

  <?php else: ?>
    <div class="field">
      <label for="rq_confcat">Kategorya</label>
      <select class="input" style="min-height:46px" id="rq_confcat" name="category_id" required>
        <?php foreach ($allCategories as $c): ?>
          <option value="<?= e($c['id']) ?>">
            <?= e($c['name']) ?><?= $c['is_confidential'] ? ' — confidential ngayon' : '' ?>
          </option>
        <?php endforeach; ?>
      </select>
      <span style="display:block;font-size:12px;margin-top:5px;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
        Ang direksyon ay batay sa kasalukuyang kalagayan nito.
      </span>
    </div>
  <?php endif; ?>

  <div class="field field-wide">
    <label for="rq_reason">Dahilan</label>
    <textarea class="input" id="rq_reason" name="reason" required
              placeholder="Bakit kailangan ito? Makikita at makokomentuhan ito ng ibang barangay."></textarea>
  </div>

  <div class="field-wide form-actions">
    <button type="submit" class="btn btn-primary">Ipasa sa Superadmin</button>
  </div>
</form>
