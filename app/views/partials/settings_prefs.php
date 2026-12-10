<?php
/**
 * Preferences and contact numbers — the same for everyone who signs in.
 *
 * SMS only appears once the Superadmin has configured a provider: offering a
 * switch that cannot do anything is worse than not offering it, because the
 * person turns it on and then wonders why nothing arrives.
 */
// No silent default: posting this form to another role's route would fail
// in a way nobody could see. The including view must say who it is.
$rp = $rp ?? $routePrefix ?? throw new RuntimeException(
    'settings_prefs.php needs $rp — the including view must set it.');
?>
<?php // Its own box, outside the preferences form: this control posts to its
      // own route, and a form cannot be nested inside another — the browser
      // drops the inner one without a word. ?>
<div class="box" style="display:flex;flex-direction:column;gap:10px">
  <div>
    <h6 style="margin:0 0 3px"><?= e(t('Language')) ?></h6>
    <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent)">
      <?= e(t('Your language choice follows you on any device you log in from.')) ?>
    </span>
  </div>
  <?php $langSwitchId = 'settings'; include VIEW_PATH . '/partials/language_switch.php'; ?>
</div>

<form method="post" action="<?= url($rp . '/settings/preferences') ?>" class="box">
  <?= csrfField() ?>
  <div>
    <h6 style="margin:0 0 3px">Preferences</h6>
    <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent)">
      Mag-aapply agad ang dark mode. Ang mga abiso ay para sa pagbabago ng inyong kaso.
    </span>
  </div>

  <div style="display:flex;flex-direction:column;gap:12px">
    <label class="checkbox">
      <input type="checkbox" name="dark_mode" value="1" <?= $user['dark_mode'] ? 'checked' : '' ?>>
      <span><?= e(t('Dark mode')) ?></span>
    </label>

    <label class="checkbox">
      <input type="checkbox" name="notify_email" value="1" <?= $user['notify_email'] ? 'checked' : '' ?>>
      <span>
        Email notifications
        <span style="display:block;font-size:12px;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
          Ipapadala sa <?= e($user['email']) ?>
        </span>
      </span>
    </label>

    <?php if ($smsAvailable): ?>
      <label class="checkbox">
        <input type="checkbox" name="notify_sms" value="1" <?= $user['notify_sms'] ? 'checked' : '' ?>>
        <span>
          SMS notifications
          <span style="display:block;font-size:12px;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
            Sa inyong primary na numero
          </span>
        </span>
      </label>
    <?php else: ?>
      <!-- Kept visible but disabled, so the absence is explained rather than
           looking like a missing feature. -->
      <label class="checkbox" style="opacity:0.55">
        <input type="checkbox" disabled>
        <span>
          SMS notifications
          <span style="display:block;font-size:12px;color:color-mix(in srgb,var(--color-text) 60%,transparent)">
            Hindi pa naka-configure ng Superadmin ang SMS provider.
          </span>
        </span>
      </label>
    <?php endif; ?>
  </div>

  <div class="form-actions">
    <button type="submit" class="btn btn-primary">I-save ang preferences</button>
  </div>
</form>

<!-- ── Contact numbers ──────────────────────────────────────────────────── -->
<div class="box">
  <div>
    <h6 style="margin:0 0 3px">Mga contact number</h6>
    <span style="font-size:12.5px;color:color-mix(in srgb,var(--color-text) 65%,transparent)">
      Labing-isang digit, nagsisimula sa 09. Ang primary ang gagamitin sa SMS.
    </span>
  </div>

  <div style="display:flex;flex-direction:column;gap:2px;background:var(--color-divider)">
    <?php foreach ($contacts as $c): ?>
      <div style="background:var(--color-bg);padding:11px 2px;display:flex;flex-wrap:wrap;gap:10px;align-items:center">
        <span style="flex:1 1 160px;font-family:ui-monospace,monospace;font-size:14px">
          <?= e($c['contact_no']) ?>
          <?php if ($c['is_primary']): ?>
            <span class="tag tag-accent" style="font-size:10px;margin-left:6px">Primary</span>
          <?php endif; ?>
        </span>

        <div class="cluster">
          <?php if (!$c['is_primary']): ?>
            <form method="post" action="<?= url($rp . '/settings/contact/primary') ?>">
              <?= csrfField() ?>
              <input type="hidden" name="contact_id" value="<?= e($c['id']) ?>">
              <button type="submit" class="btn btn-secondary" style="min-height:38px;font-size:12.5px">
                Gawing primary
              </button>
            </form>
          <?php endif; ?>

          <form method="post" action="<?= url($rp . '/settings/contact/delete') ?>"
                data-confirm-submit="Tatanggalin ang numerong ito. Magpatuloy?">
            <?= csrfField() ?>
            <input type="hidden" name="contact_id" value="<?= e($c['id']) ?>">
            <button type="submit" class="btn btn-ghost" style="min-height:38px;font-size:12.5px">
              Tanggalin
            </button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>

    <?php if (!$contacts): ?>
      <div style="background:var(--color-bg);padding:16px 2px">
        <p class="row-note" style="margin:0">Wala pang naitalang numero.</p>
      </div>
    <?php endif; ?>
  </div>

  <form method="post" action="<?= url($rp . '/settings/contact') ?>"
        style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end">
    <?= csrfField() ?>
    <div class="field" style="flex:1 1 200px">
      <label for="new_contact">Magdagdag ng numero</label>
      <input class="input" style="min-height:46px" id="new_contact" name="contact_no"
             type="tel" inputmode="numeric" maxlength="11" pattern="09[0-9]{9}"
             data-digits-only data-ph-mobile
             placeholder="09XXXXXXXXX" required
             title="11 digits, nagsisimula sa 09 — halimbawa 09171234567">
      <span class="field-hint" data-hint-for="new_contact"></span>
    </div>
    <button type="submit" class="btn btn-secondary" style="min-height:46px">Idagdag</button>
  </form>
</div>
