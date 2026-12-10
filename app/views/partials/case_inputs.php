<?php
/**
 * The input block shared by the Monitor and Dispose dialogs.
 *
 * Three things staff can supply, in any combination: notes, files, and photos.
 * Each note is repeatable and carries its own audience — a monitoring visit
 * often produces one observation the resident should read and another that is
 * an internal judgement about the respondent, and forcing both into one box
 * meant either over-sharing or writing nothing down.
 *
 * The first note is the timeline entry's own note and is always the
 * resident's; the added ones default to staff-only, because the safer
 * mistake is a note the resident cannot see rather than one they can.
 *
 * Expects:
 *   $slug        unique within the page
 *   $inputTitle  the heading above the block
 *   $noteLabel   what to call the first note
 *   $noteRequired
 */
$slug         = $slug;
$inputTitle   = $inputTitle   ?? 'Mga idadagdag';
$noteLabel    = $noteLabel    ?? 'Note';
$noteRequired = $noteRequired ?? false;
?>

<div class="field">
  <label for="n-<?= e($slug) ?>">
    <?= e($noteLabel) ?><?= $noteRequired ? '' : ' (opsyonal)' ?>
  </label>
  <textarea class="input" style="min-height:96px" id="n-<?= e($slug) ?>" name="note"
            <?= $noteRequired ? 'required' : '' ?>
            placeholder="Isulat ang dahilan o paliwanag." data-dialog-note></textarea>
  <span class="row-note" style="margin-top:6px;display:block">
    Nakikita ito ng residente sa kanilang timeline.
  </span>
</div>

<!--
  Additional notes. The template row is cloned by barcom.js; each clone gets
  its own audience control, so the decision is made per note rather than once
  for the whole submission.
-->
<div data-notes="<?= e($slug) ?>" data-notes-max="6"
     style="display:flex;flex-direction:column;gap:12px"></div>

<div>
  <button type="button" class="btn btn-secondary" style="min-height:42px;font-size:12.5px"
          data-notes-add="<?= e($slug) ?>">
    + Magdagdag ng note
  </button>
</div>

<!-- Cloned, never submitted: the template sits inside <template> so its
     fields carry no name until the clone is placed in the form. -->
<template data-notes-template="<?= e($slug) ?>">
  <div class="field" data-note-row
       style="border-left:3px solid var(--color-divider);padding-left:12px">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px">
      <label>Karagdagang note</label>
      <button type="button" class="btn btn-secondary" style="min-height:36px;font-size:12px"
              data-note-remove aria-label="Alisin ang note">×</button>
    </div>
    <textarea class="input" style="min-height:80px" data-note-body
              placeholder="Isulat ang karagdagang note."></textarea>
    <div style="margin-top:8px">
      <select class="input" style="min-height:42px;font-size:13px" data-note-visible>
        <option value="0">Para sa staff lamang</option>
        <option value="1">Makikita ito ng residente</option>
      </select>
    </div>
  </div>
</template>

<!-- Files and photos. -->
<div class="field">
  <label>Mga file at larawan</label>
  <?php $attachId = 'act-' . $slug;
        include VIEW_PATH . '/partials/attachments.php'; ?>
  <div style="margin-top:10px">
    <select class="input" style="min-height:42px;font-size:13px" name="attachments_visible">
      <option value="1">Makikita ng residente ang mga file na ito</option>
      <option value="0">Para sa staff lamang</option>
    </select>
  </div>
</div>
