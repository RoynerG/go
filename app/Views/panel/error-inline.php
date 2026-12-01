<section class="card empty-state">
  <h2>Algo no salio bien</h2>
  <p><?= e($message ?? 'Error desconocido.') ?></p>
  <a class="btn" href="<?= e(url('/panel/inmuebles')) ?>">Volver a inmuebles</a>
</section>
