<?php
/**
 * One attachment in the Gallery.
 *
 * Says who uploaded it and when, because on a case handled by four people
 * over three weeks a photograph with no author answers only half the
 * question it was attached to answer.
 */
$isImage = str_starts_with((string) ($g['mime_type'] ?? ''), 'image/');
$who     = $g['uploader_name'] ?: 'Residente';
$role    = $g['uploader_role'] ?? '';
?>
<div class="gallery-cell">
<?php
  // Images open in the page; anything else still opens the way the browser
  // prefers. data-lightbox is only added for images, so a PDF keeps its
  // normal behaviour rather than being shown in an <img> that cannot render
  // it.
  $lbLabel = trim(($g['department_name'] ?? '') . (!empty($g['doc_name']) ? ' — ' . $g['doc_name'] : ''))
             ?: ($g['file_name'] ?: 'Attachment');
  $lbMeta  = trim($who . ($role ? ' · ' . ucfirst($role) : '')
             . ' · ' . date('M j, Y · g:i A', strtotime($g['created_at'] ?? 'now')));
?>
<a class="gallery-item" href="<?= asset('uploads/' . $g['file_path']) ?>"
   <?php if ($isImage): ?>
     data-lightbox
     data-lightbox-name="<?= e($lbLabel) ?>"
     data-lightbox-meta="<?= e($lbMeta) ?>"
   <?php else: ?>
     target="_blank" rel="noopener"
   <?php endif; ?>>
  <?php if ($isImage): ?>
    <img src="<?= asset('uploads/' . $g['file_path']) ?>" alt="<?= e($g['file_name'] ?: 'Attachment') ?>"
         loading="lazy">
  <?php else: ?>
    <span class="gallery-doc"><?= e(strtoupper(pathinfo($g['file_name'] ?? '', PATHINFO_EXTENSION) ?: 'FILE')) ?></span>
  <?php endif; ?>

  <span class="gallery-meta">
    <?php // What the document IS, before what the file is called. A reader
          // looking for the Notice of Mediation is looking for that, not for
          // "IMG_2291.jpg". ?>
    <?php if (!empty($g['doc_name']) || !empty($g['department_name'])): ?>
      <span class="gallery-doc-label">
        <?php if (!empty($g['department_name'])): ?><?= e($g['department_name']) ?><?php endif; ?>
        <?php if (!empty($g['department_name']) && !empty($g['doc_name'])): ?> — <?php endif; ?>
        <?php if (!empty($g['doc_name'])): ?><?= e(t($g['doc_name'])) ?><?php endif; ?>
      </span>
    <?php endif; ?>
    <span class="gallery-name"><?= e($g['file_name'] ?: 'Attachment') ?></span>
    <span class="gallery-by">
      <?= ($g['capture_type'] ?? '') === 'camera' ? '📷 ' : '' ?>
      <?= e($who) ?><?= $role ? ' · ' . e(ucfirst($role)) : '' ?>
    </span>
    <span class="gallery-by"><?= e(date('M j, Y · g:i A', strtotime($g['created_at'] ?? 'now'))) ?></span>
    <?php if (!empty($g['update_headline'])): ?>
      <span class="gallery-by">Kalakip ng: <?= e($g['update_headline']) ?></span>
    <?php endif; ?>
  </span>
</a>

<?php // Download keeps the original file; print opens the browser's own
      // dialog. Both sit outside the link, so clicking the tile still opens
      // the viewer rather than starting a download by accident. ?>
<span class="gallery-tools">
  <a class="gallery-tool" href="<?= asset('uploads/' . $g['file_path']) ?>"
     download="<?= e($g['file_name'] ?: 'attachment') ?>"
     title="<?= e(t('Download')) ?>"><?= e(t('Download')) ?></a>
  <?php if ($isImage): ?>
    <button type="button" class="gallery-tool" data-print-image
            data-src="<?= asset('uploads/' . $g['file_path']) ?>"
            data-label="<?= e($lbLabel) ?>"><?= e(t('Print')) ?></button>
  <?php else: ?>
    <a class="gallery-tool" href="<?= asset('uploads/' . $g['file_path']) ?>"
       target="_blank" rel="noopener"><?= e(t('Print')) ?></a>
  <?php endif; ?>
</span>
</div>
