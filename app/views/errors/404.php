<div class="page page-narrow">
  <span class="page-kicker">404</span>
  <h1 class="page-title">Wala sa sistema ang page na ito.</h1>
  <p class="page-sub">Hindi mahanap ang <span class="mono"><?= e($path ?? '') ?></span>.</p>
  <div class="cluster">
    <a class="btn btn-primary" href="<?= url(Auth::check() ? Auth::homeRoute() : 'landing') ?>">Bumalik sa simula</a>
  </div>
</div>
