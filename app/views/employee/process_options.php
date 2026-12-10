<main class="page page-narrow">
  <a class="btn btn-ghost" style="align-self:flex-start" href="<?= url('employee/case/' . $complaint['id']) ?>">← Bumalik sa kaso</a>

  <div>
    <span class="page-kicker mono"><?= e($complaint['tracking_no']) ?></span>
    <h2 class="page-title">Process Options</h2>
    <p class="page-sub">Piliin ang susunod na hakbang para sa kasong ito.</p>
  </div>

  <form method="post" action="<?= url('employee/case/process/submit') ?>" class="stack">
    <?= csrfField() ?>
    <input type="hidden" name="complaint_id" value="<?= e($complaint['id']) ?>">

    <div class="box">
      <div class="field">
        <label for="note">Note to the complainant</label>
        <textarea class="input" id="note" name="note"
                  placeholder="Ipapakita ito sa residente sa kanyang timeline."></textarea>
      </div>
      <label class="checkbox">
        <input type="checkbox" name="needs_client_action" value="1">
        <span>Kailangan ng tugon ng residente bago tayo makakilos</span>
      </label>
    </div>

    <div class="box">
      <h6 style="margin:0">Update Case Status</h6>
      <div class="field">
        <label for="action">Aksyon</label>
        <select class="input" id="action" name="action">
          <option value="">— Walang pipiliin (Ongoing) —</option>
          <option value="Schedule">Schedule</option>
          <option value="Forward">Forward</option>
          <option value="Resolve">Resolve</option>
        </select>
      </div>

      <!-- Schedule -->
      <div class="form-grid">
        <div class="field">
          <label for="appointment_date">Appointment date</label>
          <input class="input" type="date" id="appointment_date" name="appointment_date">
        </div>
        <div class="field">
          <label for="appointment_time">Appointment time</label>
          <input class="input" type="time" id="appointment_time" name="appointment_time">
        </div>
        <div class="field field-wide">
          <label for="venue">Venue</label>
          <input class="input" id="venue" name="venue" placeholder="Barangay Hall — Lupon Office">
        </div>
      </div>

      <!-- Forward -->
      <div class="field">
        <label for="agency">Ipapasa sa ahensya</label>
        <input class="input" id="agency" name="agency" placeholder="PNP, DSWD, City Legal Office…">
      </div>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">Itala ang aksyon</button>
      <a class="btn btn-secondary" href="<?= url('employee/case/' . $complaint['id']) ?>">Kanselahin</a>
    </div>
  </form>
</main>
