<?php
/** @var array $activity */
$esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$history = $activity['filters']['view'] === 'history';
$pageUrl = static fn (int $page): string => \App\Core\Url::to('/panel/operaciones') . '?' . http_build_query(array_merge($activity['filters'], ['page' => $page]));
$tone = ['pending' => 'warning', 'processing' => 'warning', 'failed' => 'danger', 'synced' => 'success'];
?>
<div class="list-meta"><span><?= $activity['total'] ? $activity['from'] . '–' . $activity['to'] . ' de ' . $activity['total'] : 'Sin resultados' ?> <?= $history ? 'operaciones registradas' : 'trabajos' ?></span></div>
<?php if (!$activity['items']): ?>
  <div class="empty-state"><p><?= $activity['filters']['view'] === 'errors' ? 'No hay errores pendientes. Todo en orden.' : ($history ? 'No hay operaciones registradas con estos filtros.' : 'No hay trabajos en cola.') ?></p></div>
<?php else: ?>
<div class="table-wrap"><table class="table activity">
  <thead><tr><th>Inmueble</th><th>Portal</th><th><?= $history ? 'Resultado' : 'Estado' ?></th><th>Detalle</th><th><?= $history ? 'Fecha' : 'Seguimiento' ?></th></tr></thead>
  <tbody>
  <?php foreach ($activity['items'] as $item): ?>
    <tr>
      <td><?php if ($item['reference_id'] !== null): ?><a class="strong-link" href="<?= $esc(\App\Core\Url::to('/panel/inmuebles') . '?' . http_build_query(['q' => $item['reference_id']])) ?>"><?= $esc($item['titulo'] ?: 'Sin titulo') ?></a><?php else: ?><strong>Inmueble retirado</strong><?php endif; ?>
        <small class="muted">#<?= $esc($item['reference_id'] ?? $item['inmueble_id']) ?><?= $item['barrio'] ? ' · ' . $esc($item['barrio']) : '' ?></small></td>
      <td><span class="portal-tag is-<?= $esc($item['portal']) ?>"><?= $esc($item['portal_label']) ?></span><small class="muted"><?= $esc($item['action_label']) ?></small></td>
      <td><span class="badge badge-<?= $esc($tone[$item['sync_status']] ?? 'neutral') ?>"><?= $esc(\App\Core\PortalDisplay::state($item['sync_status'])) ?></span><?php if (!$history && $item['remote_status']): ?><small class="muted">En portal: <?= $esc(\App\Core\PortalDisplay::state($item['remote_status'])) ?></small><?php endif; ?></td>
      <td class="detail-cell"><?php if ($item['last_error']): ?><span class="<?= $item['sync_status'] === 'failed' ? 'text-danger' : 'muted' ?>"><?= $esc($item['last_error']) ?></span><?php else: ?><span class="muted"><?= $item['sync_status'] === 'processing' ? 'Enviando o verificando respuesta.' : ($history ? 'Operacion confirmada.' : 'Pendiente del siguiente ciclo.') ?></span><?php endif; ?><?php if ($history): ?><small class="muted"><?= (int) $item['http_status'] > 0 ? 'HTTP ' . (int) $item['http_status'] : 'Validacion local' ?></small><?php endif; ?></td>
      <td class="nowrap"><time title="<?= $esc($item['updated_at']) ?>"><?= $esc(when($item['updated_at'])) ?></time><?php if (!$history && $item['attempts']): ?><small class="muted"><?= (int) $item['attempts'] ?> intentos</small><?php endif; ?><?php if (!$history && $item['portal'] === 'mercadolibre' && (int) $item['attempts'] >= 5): ?><small class="text-danger">Requiere revision manual</small><?php elseif (!$history && $item['next_attempt_at']): ?><small class="muted">Reintento: <?= $esc(when($item['next_attempt_at']) === 'Hace un momento' ? 'pronto' : date('H:i', strtotime((string) $item['next_attempt_at']))) ?></small><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
<?php if ($activity['pages'] > 1): ?>
<nav class="pagination" aria-label="Paginacion de operaciones">
  <?php if ($activity['page'] > 1): ?><a href="<?= $esc($pageUrl($activity['page'] - 1)) ?>">‹ Anterior</a><?php endif; ?>
  <span aria-current="page"><?= $activity['page'] ?> / <?= $activity['pages'] ?></span>
  <?php if ($activity['page'] < $activity['pages']): ?><a href="<?= $esc($pageUrl($activity['page'] + 1)) ?>">Siguiente ›</a><?php endif; ?>
</nav>
<?php endif; ?>
