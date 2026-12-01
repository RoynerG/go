<?php
/** @var array $rows @var array $filters @var array $options @var array $summary @var array $pagination */
$inventory = $summary['inventory'] ?? [];
$pp = $summary['proppit'] ?? [];
$fr = $summary['fincaraiz'] ?? [];
$ml = $summary['mercadolibre'] ?? [];
$errors = (int) ($pp['errors'] ?? 0) + (int) ($fr['errors'] ?? 0) + (int) ($ml['failed'] ?? 0);
$queued = (int) ($pp['pending'] ?? 0) + (int) ($fr['pending'] ?? 0) + (int) ($ml['pending'] ?? 0)
    + (int) ($pp['processing'] ?? 0) + (int) ($fr['processing'] ?? 0) + (int) ($ml['processing'] ?? 0);
$query = array_filter($filters, static fn ($v) => $v !== '' && !is_array($v));
unset($query['proppit_estado'], $query['fincaraiz_estado'], $query['mercadolibre_estado'], $query['proppit_cola'], $query['fincaraiz_cola'], $query['mercadolibre_cola']);
if (isset($query['direccion'])) { $query['q'] = $query['direccion']; unset($query['direccion']); }
$pageUrl = static fn (int $page): string => url('/panel/inmuebles', $query + ['page' => $page]);
$moreFilters = ($filters['tipo_inmueble'] ?? '') !== '' || ($filters['barrio'] ?? '') !== '' || ($filters['categoria'] ?? '') !== '' || ($filters['codigo'] ?? '') !== '';
$from = $pagination['total'] ? ($pagination['page'] - 1) * $pagination['per_page'] + 1 : 0;
$to = min($pagination['total'], $pagination['page'] * $pagination['per_page']);
$portals = ['proppit' => 'Proppit', 'fincaraiz' => 'Finca Raiz', 'mercadolibre' => 'Mercado Libre'];
?>
<section class="stats">
  <a class="stat" href="<?= e(url('/panel/inmuebles', ['disponibilidad' => 'disponible'])) ?>">
    <span>Disponibles</span><strong><?= (int) ($inventory['available'] ?? 0) ?></strong><small>de <?= (int) ($inventory['total'] ?? 0) ?> inmuebles</small>
  </a>
  <a class="stat" href="<?= e(url('/panel/inmuebles', ['portal' => 'proppit', 'estado_portal' => 'publicado'])) ?>">
    <span>Proppit</span><strong><?= (int) ($pp['published'] ?? 0) ?></strong><small>publicados</small>
  </a>
  <a class="stat" href="<?= e(url('/panel/cupos')) ?>">
    <span>Finca Raiz</span><strong><?= (int) ($fr['published'] ?? 0) ?><em>/<?= (int) ($fr['quota'] ?? 0) ?></em></strong><small>activos del cupo</small>
  </a>
  <a class="stat" href="<?= e(url('/panel/inmuebles', ['portal' => 'mercadolibre', 'estado_portal' => 'publicado'])) ?>">
    <span>Mercado Libre</span><strong><?= (int) ($ml['published'] ?? 0) ?></strong><small>publicados</small>
  </a>
  <a class="stat<?= $queued ? ' is-warning' : '' ?>" href="<?= e(url('/panel/operaciones')) ?>">
    <span>En cola</span><strong><?= $queued ?></strong><small>tareas pendientes</small>
  </a>
  <a class="stat<?= $errors ? ' is-danger' : '' ?>" href="<?= e(url('/panel/operaciones', ['view' => 'errors'])) ?>">
    <span>Errores</span><strong><?= $errors ?></strong><small>por revisar</small>
  </a>
</section>

<section class="card">
  <form class="toolbar" method="get" action="<?= e(url('/panel/inmuebles')) ?>" data-auto-submit>
    <label class="search">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m21 21-4.3-4.3M11 18a7 7 0 1 1 0-14 7 7 0 0 1 0 14z"/></svg>
      <input type="search" name="q" value="<?= e($filters['direccion'] ?? '') ?>" placeholder="Buscar por titulo, codigo, barrio o direccion" aria-label="Buscar inmuebles">
    </label>
    <label class="field-inline"><span class="sr-only">Portal</span>
      <select name="portal" aria-label="Portal">
        <option value="">Todos los portales</option>
        <?php foreach ($portals as $key => $label): ?>
          <option value="<?= $key ?>"<?= ($filters['portal'] ?? '') === $key ? ' selected' : '' ?>><?= $label ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="field-inline"><span class="sr-only">Estado en el portal</span>
      <select name="estado_portal" aria-label="Estado en el portal" <?= ($filters['portal'] ?? '') === '' ? 'disabled title="Elige un portal primero"' : '' ?>>
        <option value="">Cualquier estado</option>
        <?php foreach (['publicado' => 'Publicado', 'pendiente' => 'En cola', 'error' => 'Con error', 'retirado' => 'Pausado / retirado', 'sin_publicar' => 'Sin publicar'] as $value => $label): ?>
          <option value="<?= $value ?>"<?= ($filters['estado_portal'] ?? '') === $value ? ' selected' : '' ?>><?= $label ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="field-inline"><span class="sr-only">Disponibilidad</span>
      <select name="disponibilidad" aria-label="Disponibilidad">
        <option value="">Disponibles y no disponibles</option>
        <option value="disponible"<?= ($filters['disponibilidad'] ?? '') === 'disponible' ? ' selected' : '' ?>>Solo disponibles</option>
        <option value="no_disponible"<?= ($filters['disponibilidad'] ?? '') === 'no_disponible' ? ' selected' : '' ?>>Solo no disponibles</option>
      </select>
    </label>
    <details class="more-filters"<?= $moreFilters ? ' open' : '' ?>>
      <summary class="btn btn-ghost">Mas filtros</summary>
      <div class="more-filters-grid">
        <label><span>Codigo</span><input name="codigo" value="<?= e($filters['codigo'] ?? '') ?>" placeholder="Ej. 4521"></label>
        <label><span>Tipo</span><select name="tipo_inmueble"><option value="">Todos</option><?php foreach ($options['tipos'] as $o): ?><option<?= ($filters['tipo_inmueble'] ?? '') === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select></label>
        <label><span>Categoria</span><select name="categoria"><option value="">Todas</option><?php foreach ($options['categorias'] as $o): ?><option<?= ($filters['categoria'] ?? '') === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select></label>
        <label><span>Barrio</span><select name="barrio"><option value="">Todos</option><?php foreach ($options['barrios'] as $o): ?><option<?= ($filters['barrio'] ?? '') === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select></label>
      </div>
    </details>
    <noscript><button class="btn" type="submit">Filtrar</button></noscript>
    <?php if ($query): ?><a class="btn btn-ghost" href="<?= e(url('/panel/inmuebles')) ?>">Limpiar</a><?php endif; ?>
  </form>

  <div class="list-meta">
    <span><?= $pagination['total'] ? "{$from}–{$to} de {$pagination['total']} inmuebles" : 'Sin resultados' ?></span>
  </div>

  <?php if (!$rows): ?>
    <div class="empty-state">
      <h2>No hay inmuebles con estos filtros</h2>
      <p>Prueba quitando filtros o crea un inmueble nuevo.</p>
      <a class="btn btn-primary" href="<?= e(url('/panel/inmuebles/nuevo')) ?>">+ Nuevo inmueble</a>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table properties">
        <thead>
          <tr><th>Inmueble</th><th>Precio</th><th>Proppit</th><th>Finca Raiz</th><th>Mercado Libre</th><th><span class="sr-only">Acciones</span></th></tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $row):
            $unavailable = ($row['estado'] ?? '') === 'no_disponible';
            $rent = (float) ($row['precio_arriendo'] ?? 0) > 0 && (float) ($row['precio_venta'] ?? 0) <= 0;
            $states = [
                'proppit' => portal_status('proppit', $row['remote_status'] ?? null, $row['sync_status'] ?? null, $row['desired_action'] ?? null),
                'fincaraiz' => portal_status('fincaraiz', $row['fincaraiz_remote_status'] ?? null, $row['fincaraiz_sync_status'] ?? null, $row['fincaraiz_desired_action'] ?? null),
                'mercadolibre' => portal_status('mercadolibre', $row['mercadolibre_remote_status'] ?? null, $row['mercadolibre_sync_status'] ?? null, $row['mercadolibre_desired_action'] ?? null),
            ];
            $manual = [
                'proppit' => $row['proppit_manual'] ?? null,
                'fincaraiz' => $row['fincaraiz_manual'] ?? null,
                'mercadolibre' => ($row['mercadolibre_intent'] ?? 'auto') === 'auto' ? null : 0,
            ];
            $detailUrl = url('/panel/inmuebles/' . (int) $row['id']);
        ?>
          <tr class="<?= $unavailable ? 'is-unavailable' : '' ?>" data-href="<?= e($detailUrl) ?>">
            <td>
              <a class="property-cell" href="<?= e($detailUrl) ?>">
                <img src="<?= e($row['portada_url'] ?: 'https://gocartagenarealestate.com/wp-content/uploads/2025/01/cropped-favicon_1.png') ?>" alt="" loading="lazy">
                <span>
                  <strong><?= e($row['titulo']) ?></strong>
                  <small>#<?= e($row['reference_id']) ?> · <?= e($row['barrio'] ?: 'Sin barrio') ?> · <?= e($row['tipo_inmueble'] ?: 'Sin tipo') ?></small>
                  <?php if ($unavailable): ?><span class="badge badge-muted">No disponible</span><?php endif; ?>
                </span>
              </a>
            </td>
            <td class="nowrap">
              <strong><?= e(money($rent ? $row['precio_arriendo'] : $row['precio_venta'])) ?></strong>
              <small class="muted"><?= $rent ? 'Arriendo' : 'Venta' ?> · <?= (int) $row['habitaciones'] ?> hab · <?= e(area($row['area_construida'] ?: $row['area_privada'])) ?></small>
            </td>
            <?php foreach ($states as $portal => $state): ?>
              <td data-label="<?= e($portals[$portal]) ?>">
                <span class="badge badge-<?= e($state['tone']) ?>"><?= e($state['label']) ?></span>
                <?php if ($manual[$portal] !== null && $manual[$portal] !== ''): ?>
                  <small class="pin" title="Decision fijada en el panel; el cron la respeta"><?= (int) $manual[$portal] === 1 ? 'Fijado: publicar' : 'Fijado: no publicar' ?></small>
                <?php elseif ($state['detail'] !== ''): ?>
                  <small class="muted"><?= e($state['detail']) ?></small>
                <?php endif; ?>
              </td>
            <?php endforeach; ?>
            <td class="row-actions">
              <a class="btn btn-sm" href="<?= e($detailUrl) ?>">Gestionar</a>
              <a class="btn btn-sm btn-ghost" href="<?= e(url('/panel/inmuebles/' . (int) $row['id'] . '/editar')) ?>">Editar</a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($pagination['total_pages'] > 1): ?>
      <nav class="pagination" aria-label="Paginas">
        <?php $p = $pagination['page']; $last = $pagination['total_pages']; ?>
        <?php if ($p > 1): ?><a href="<?= e($pageUrl($p - 1)) ?>" rel="prev">‹ Anterior</a><?php endif; ?>
        <?php for ($i = max(1, $p - 2); $i <= min($last, $p + 2); $i++): ?>
          <?php if ($i === $p): ?><span aria-current="page"><?= $i ?></span><?php else: ?><a href="<?= e($pageUrl($i)) ?>"><?= $i ?></a><?php endif; ?>
        <?php endfor; ?>
        <?php if ($p < $last): ?><a href="<?= e($pageUrl($p + 1)) ?>" rel="next">Siguiente ›</a><?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>
