<?php
/**
 * auth layout — Log In and Registration only.
 *
 * These two screens are full-height splits in the design, with no header and
 * no footer: the accent panel runs to the edge of the viewport. Flash
 * messages float over the top so an error is still visible.
 */
?>
<!DOCTYPE html>
<html lang="tl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? APP_NAME) ?></title>
<link rel="icon" type="image/png" sizes="32x32" href="<?= asset('images/favicon-32.png') ?>">
<?php include VIEW_PATH . '/partials/pwa_head.php'; ?>
<link rel="stylesheet" href="<?= asset('css/ds.css') ?>">
<link rel="stylesheet" href="<?= asset('css/barcom.css') ?>">
</head>
<body>

<?php if ($msg = Session::getFlash('success')): ?>
  <div class="flash flash-success flash-float"><?= e($msg) ?></div>
<?php endif; ?>
<?php if ($msg = Session::getFlash('error')): ?>
  <div class="flash flash-error flash-float"><?= e($msg) ?></div>
<?php endif; ?>

<?= $content ?>

<script src="<?= asset('js/barcom.js') ?>"></script>
</body>
</html>
