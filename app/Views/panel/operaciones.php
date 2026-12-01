<?php
/** @var array $activity @var array $operation */
$af = $activity['filters'];
$portals = $operation['portals'] ?? [];
$mlBlocked = !\App\Services\MercadolibreClient::configured() || empty($operation['mercadolibre_connected']) || !\App\Core\Env::bool('MERCADOLIBRE_ENABLED');
$labels = ['proppit' => 'Proppit', 'fincaraiz' => 'Finca Raiz', 'mercadolibre' => 'Mercado Libre'];
$statusUrl = url('/panel/operacion/estado', array_merge($af, ['activity' => 1, 'page' => $activity['page']]));
?>
<section class="portal-summary" data-live-operations data-url="<?= e($statusUrl) ?>">
  <?php foreach ($labels as $portal => $label):
      $q = $portals[$portal]['queue'] ?? [];
      $errors = (int) ($q['errors'] ?? $q['failed'] ?? 0);
      $blocked = $portal === 'mercadolibre' && $mlBlocked;
  ?>
    <article class="card summary-card">
      <header><h3><?= $label ?></h3><?php if ($blocked): ?><span class="badge badge-muted">Desactivado</span><?php endif; ?></header>
      <dl class="mini-stats">
        <div><dt>Publicados</dt><dd data-metric="<?= $portal ?>:published"><?= (int) ($q['published'] ?? 0) ?></dd></div>
        <div><dt>En cola</dt><dd data-metric="<?= $portal ?>:pending"><?= (int) ($q['pending'] ?? 0) ?></dd></div>
        <div class="<?= $errors ? 'has-errors' : '' ?>"><dt>Errores</dt><dd data-metric="<?= $portal ?>:errors"><?= $errors ?></dd></div>
      </dl>
      <p class="muted small">Ultima confirmacion: <span data-metric="<?= $portal ?>:last_synced_at"><?= e(when($q['last_synced_at'] ?? null)) ?></span></p>
      <form method="post" action="<?= e(url('/panel/' . $portal . '/procesar-cola')) ?>" data-ajax data-busy="Procesando <?= e($label) ?>…">
        <?= csrf_field() ?><input type="hidden" name="limit" value="10">
        <button class="btn btn-sm btn-block" type="submit"<?= $blocked ? ' disabled' : '' ?>>Procesar pendientes ahora</button>
      </form>
    </article>
  <?php endforeach; ?>
</section>

<section class="card">
  <div class="card-head">
    <nav class="tabs" aria-label="Tipo de actividad">
      <?php foreach (['queue' => 'Cola actual', 'errors' => 'Errores', 'history' => 'Historial'] as $value => $label): ?>
        <a href="<?= e(url('/panel/operaciones', array_merge($af, ['view' => $value, 'status' => '']))) ?>"<?= $af['view'] === $value ? ' aria-current="page"' : '' ?>><?= $label ?></a>
      <?php endforeach; ?>
    </nav>
    <span class="live-dot" data-freshness>En vivo</span>
  </div>
  <form class="toolbar" method="get" action="<?= e(url('/panel/operaciones')) ?>" data-auto-submit>
    <input type="hidden" name="view" value="<?= e($af['view']) ?>">
    <label class="search"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m21 21-4.3-4.3M11 18a7 7 0 1 1 0-14 7 7 0 0 1 0 14z"/></svg>
      <input name="q" type="search" value="<?= e($af['q']) ?>" placeholder="Codigo, titulo, barrio o error" aria-label="Buscar"></label>
    <select name="portal" aria-label="Portal"><?php foreach (['' => 'Todos los portales'] + $labels as $value => $label): ?><option value="<?= $value ?>"<?= $af['portal'] === $value ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select>
    <select name="action" aria-label="Accion"><?php foreach (['' => 'Todas las acciones', 'publish' => 'Publicar', 'update' => 'Actualizar', 'pause' => 'Despublicar / pausar', 'delete' => 'Eliminar', 'activate' => 'Activar', 'verify' => 'Verificar', 'sync_error' => 'Validacion del inmueble'] as $value => $label): ?><option value="<?= $value ?>"<?= $af['action'] === $value ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select>
    <?php if ($af['view'] !== 'errors'): ?>
      <select name="status" aria-label="Estado"><?php foreach (($af['view'] === 'history' ? ['' => 'Cualquier resultado', 'synced' => 'Confirmado', 'failed' => 'Con error'] : ['' => 'Cualquier estado', 'pending' => 'En espera', 'processing' => 'Procesando', 'failed' => 'Con error']) as $value => $label): ?><option value="<?= $value ?>"<?= $af['status'] === $value ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select>
    <?php endif; ?>
  </form>
  <div data-activity-results><?php require __DIR__ . '/activity-results.php'; ?></div>
</section>
