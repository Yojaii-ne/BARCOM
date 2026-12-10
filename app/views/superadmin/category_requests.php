<main class="page">
  <div class="section-head">
    <div>
      <span class="page-kicker">Category Requests</span>
      <h2 class="page-title">Mga mungkahing bagong kategorya.</h2>
      <p class="page-sub">
        <?= (int) $pending ?> naghihintay ng inyong desisyon. Ang aprubahan dito ay
        agad na magagamit sa lahat ng barangay.
      </p>
    </div>
  </div>

  <div class="cluster">
    <?php foreach (['pending'=>'Pending','approved'=>'Approved','rejected'=>'Rejected','all'=>'All'] as $k => $label): ?>
      <a class="btn <?= $status === $k ? 'btn-primary' : 'btn-secondary' ?>"
         href="<?= url('superadmin/category-requests') ?>?status=<?= e($k) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>

  <?php
    $canDecide = true;
    include VIEW_PATH . '/partials/category_requests.php';
  ?>
</main>
