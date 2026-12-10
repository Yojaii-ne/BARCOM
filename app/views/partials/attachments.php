<?php
/**
 * Attachments — attach a file or take a photo, then rename or remove either
 * before submitting.
 *
 * Used by the Monitor and Dispose dialogs. Everything
 * is scoped to this one block, so several can sit on the same page without
 * interfering: each dialog on a case detail renders its own.
 *
 * How the rename survives the submit: a FileList is read-only and its entries
 * cannot be renamed, so the chosen files are copied into a hidden input
 * through a DataTransfer, and the display names travel alongside as JSON in
 * the same order. The server pairs them up. Renaming therefore changes what
 * is stored, not just what is shown.
 *
 * Expects $attachId — unique within the page.
 *
 * Also expects, where the dialog has them:
 *   $attachDepartments — categories, for "which department is this from"
 *   $attachDocNames    — the document names this action can produce
 *
 * Both dropdowns label the whole batch attached in this dialog, not each
 * file. One action produces one kind of paperwork; asking per file would be
 * four questions to attach four pages of the same notice.
 */
$aid       = $attachId;
$depts     = $attachDepartments ?? [];
$docNames  = $attachDocNames ?? [];

// Complete files different paperwork depending on the outcome, and the
// outcome is chosen in this same dialog. Every possibility is rendered and
// the list narrows when the outcome is picked, so a resolved case is never
// offered an Escalation Form.
$docByVerdict = $attachDocByVerdict ?? [];

// Respond, Undo and Edit do not file a department's paperwork — they answer,
// reverse or correct something already on the case — so they are not asked
// which department it came from.
$askDept = ($attachAskDept ?? true) && $depts;
$askPage = ($attachAskPage ?? true) && $docNames;
?>
<div class="attach" data-attach="<?= e($aid) ?>">

  <?php if ($askDept || $docNames): ?>
    <?php // What this paperwork IS, asked before it is attached — a file
          // named later is a file nobody labels. Both are required once the
          // dialog offers them, so nothing reaches the gallery unnamed. ?>
    <div class="filter-grid" style="margin-bottom:10px">
      <?php if ($askDept): ?>
        <div class="field">
          <label for="<?= e($aid) ?>-dept"><?= e(t('Document from what department')) ?></label>
          <select class="input" id="<?= e($aid) ?>-dept" name="attach_department_id" data-attach-dept>
            <option value=""><?= e(t('Choose a department')) ?></option>
            <?php foreach ($depts as $d): ?>
              <option value="<?= e($d['id']) ?>"><?= e($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <?php if ($docNames): ?>
        <div class="field">
          <label for="<?= e($aid) ?>-doc"><?= e(t('Name of document')) ?></label>
          <select class="input" id="<?= e($aid) ?>-doc" name="attach_doc_name" data-attach-doc>
            <option value=""><?= e(t('Choose a document')) ?></option>
            <?php foreach ($docNames as $n): ?>
              <option value="<?= e($n) ?>"><?= e(t($n)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <?php if ($askPage): ?>
        <?php // Which page of that document this is. A three-page notice
              // arrives as three photographs, and without this they sit in
              // upload order with no way to tell which is the first. ?>
        <div class="field">
          <label for="<?= e($aid) ?>-page"><?= e(t('Page number')) ?></label>
          <select class="input" id="<?= e($aid) ?>-page" name="attach_page_number" data-attach-page>
            <option value=""><?= e(t('Not numbered')) ?></option>
            <?php foreach (DocumentTypes::pageNumbers() as $pn): ?>
              <option value="<?= (int) $pn ?>"><?= (int) $pn ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
    </div>

    <?php if ($docByVerdict): ?>
      <script>
      (function () {
        var map  = <?= json_encode($docByVerdict, JSON_UNESCAPED_UNICODE) ?>;
        var wrap = document.querySelector('[data-attach="<?= e($aid) ?>"]');
        if (!wrap) { return; }

        var docs = wrap.querySelector('[data-attach-doc]');
        // The outcome lives in the same dialog, outside this component.
        var form = wrap.closest('form') || document;
        var pick = form.querySelector('[name="verdict"], [name="dispose_as"], [data-complete-as]');
        if (!docs || !pick) { return; }

        var all = Array.prototype.slice.call(docs.options);

        function narrow() {
          var allowed = map[pick.value] || null;
          docs.innerHTML = '';
          all.forEach(function (o) {
            // The empty prompt always stays, or the field cannot be cleared.
            if (o.value === '' || !allowed || allowed.indexOf(o.value) !== -1) {
              docs.appendChild(o.cloneNode(true));
            }
          });
        }

        pick.addEventListener('change', narrow);
        narrow();
      })();
      </script>
    <?php endif; ?>
  <?php endif; ?>

  <div style="display:flex;flex-wrap:wrap;gap:8px">
    <label class="btn btn-secondary" style="min-height:44px;cursor:pointer">
      + Attach file
      <input type="file" hidden multiple
             accept="image/jpeg,image/png,image/webp,application/pdf" data-attach-input>
    </label>

    <!--
      Take a photo opens the camera in the page. The file input behind it is
      the fallback: without getUserMedia, or if permission is refused,
      clicking still opens the device camera rather than doing nothing.
    -->
    <label class="btn btn-secondary" style="min-height:44px;cursor:pointer" data-attach-camera>
      + Take a photo
      <input type="file" hidden accept="image/*" capture="environment"
             data-attach-input data-attach-camera-fallback>
    </label>
  </div>

  <!-- What actually posts. Rebuilt whenever the list changes. -->
  <input type="file" name="attachments[]" multiple hidden data-attach-store>
  <input type="hidden" name="attachment_names" value="[]" data-attach-names>

  <div class="attach-list" data-attach-list hidden></div>
  <p class="attach-error" data-attach-error hidden></p>

  <!-- Camera viewfinder for this block. -->
  <div class="dialog-backdrop" style="z-index:97" hidden data-attach-cam-modal>
    <div class="dialog" style="max-width:560px;animation:barcomRise 0.16s ease-out">
      <div class="wizard-step-stack" style="gap:14px">
        <span class="dialog-title">Take a photo</span>
        <div style="background:var(--color-neutral-900);aspect-ratio:4 / 3;display:grid;place-items:center;overflow:hidden">
          <video data-attach-cam-video autoplay playsinline muted
                 style="width:100%;height:100%;object-fit:cover"></video>
        </div>
        <p style="margin:0;font-size:12.5px;color:color-mix(in srgb,var(--color-text) 62%,transparent)"
           data-attach-cam-status>Hinihintay ang pahintulot sa camera…</p>
        <div style="display:flex;gap:10px">
          <button type="button" class="btn btn-secondary"
                  style="min-height:48px;flex:1;justify-content:center" data-attach-cam-cancel>Kanselahin</button>
          <button type="button" class="btn btn-primary"
                  style="min-height:48px;flex:1;justify-content:center" data-attach-cam-shoot disabled>Kunan</button>
        </div>
      </div>
    </div>
  </div>
</div>
