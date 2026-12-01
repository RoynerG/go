<?php
/** @var array $fincaraiz @var array $proppit @var array $mlQueue @var bool $mlReady @var bool $mlConnected @var string $portal @var string $search @var array $rows @var array $pagination */
$frPct = $fincaraiz['quota'] > 0 ? min(100, round($fincaraiz['marked'] / $fincaraiz['quota'] * 100)) : 0;
$boostPct = $proppit['boosted_quota'] > 0 ? min(100, round($proppit['boosted'] / $proppit['boosted_quota'] * 100)) : 0;
$frFull = $fincaraiz['manual_on'] >= $fincaraiz['quota'];
$tabUrl = static fn (string $p, int $page = 1): string => url('/panel/cupos', ['portal' => $p, 'q' => $search, 'page' => $page > 1 ? $page : '']);
?>
<section class="quota-grid">
  <article class="card quota-card">
    <header><h3>Finca Raiz</h3><span class="badge badge-<?= $frPct >= 100 ? 'warning' : 'success' ?>"><?= $fincaraiz['auto_mark'] ? 'Reparto automatico' : 'Reparto manual' ?></span></header>
    <p class="quota-number"><strong><?= (int) $fincaraiz['marked'] ?></strong> / <?= (int) $fincaraiz['quota'] ?> <small>cupos en uso</small></p>
    <div class="meter<?= $frPct >= 100 ? ' is-full' : '' ?>" role="progressbar" aria-valuenow="<?= $frPct ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Cupo de Finca Raiz usado"><span style="width:<?= $frPct ?>%"></span></div>
    <?php if ($fincaraiz['marked'] > $fincaraiz['quota']): ?>
      <p class="alert alert-warning small">Hay <?= (int) ($fincaraiz['marked'] - $fincaraiz['quota']) ?> inmuebles marcados por encima del cupo. Desactiva los que sobran o Finca Raiz rechazara las publicaciones nuevas.</p>
    <?php endif; ?>
    <ul class="quota-facts">
      <li><strong><?= (int) $fincaraiz['active'] ?></strong> activos confirmados por Finca Raiz</li>
      <li><strong><?= (int) $fincaraiz['manual_on'] ?></strong> fijados a mano en el panel</li>
      <li><strong><?= (int) $fincaraiz['disabled'] ?></strong> desactivados en el portal</li>
    </ul>
    <p class="hint"><?= $fincaraiz['auto_mark']
        ? 'Los cupos libres se llenan solos con los inmuebles destacados y mas recientes. Lo que fijes aqui tiene prioridad.'
        : 'Solo se publican los inmuebles que actives aqui.' ?> Cupo contratado: <code>FINCARAIZ_QUOTA</code>.</p>
  </article>

  <article class="card quota-card">
    <header><h3>Proppit</h3><span class="badge badge-neutral">Sin limite de avisos</span></header>
    <p class="quota-number"><strong><?= (int) $proppit['published'] ?></strong> <small>publicados</small></p>
    <?php if ($proppit['boosted_quota'] > 0): ?>
      <p class="muted">Destacados: <?= (int) $proppit['boosted'] ?> / <?= (int) $proppit['boosted_quota'] ?></p>
      <div class="meter<?= $boostPct >= 100 ? ' is-full' : '' ?>"><span style="width:<?= $boostPct ?>%"></span></div>
    <?php else: ?>
      <p class="muted">Destacados: <?= (int) $proppit['boosted'] ?></p>
    <?php endif; ?>
    <ul class="quota-facts">
      <li><strong><?= (int) $proppit['marked'] ?></strong> marcados para publicar</li>
      <li><strong><?= (int) $proppit['manual_off'] ?></strong> excluidos a mano</li>
    </ul>
  </article>

  <article class="card quota-card" data-ml-packs-card data-url="<?= e(url('/panel/mercadolibre/paquetes')) ?>">
    <header><h3>Mercado Libre</h3><span class="badge badge-<?= $mlReady ? 'success' : 'muted' ?>"><?= $mlReady ? 'Conectado' : ($mlConnected ? 'Desactivado' : 'Sin conectar') ?></span></header>
    <p class="quota-number"><strong><?= (int) ($mlQueue['published'] ?? 0) ?></strong> <small>publicados</small></p>
    <div data-ml-packs-result class="packs">
      <?php if ($mlConnected): ?>
        <p class="muted">Consulta los cupos reales del paquete contratado.</p>
      <?php else: ?>
        <p class="muted">Conecta la cuenta para ver los cupos del paquete.</p>
      <?php endif; ?>
    </div>
    <?php if ($mlConnected): ?><button class="btn btn-sm" type="button" data-load-packs>Consultar cupos reales</button><?php endif; ?>
  </article>
</section>

<section class="card">
  <div class="card-head">
    <nav class="tabs" aria-label="Portal a gestionar">
      <a href="<?= e($tabUrl('fincaraiz')) ?>"<?= $portal === 'fincaraiz' ? ' aria-current="page"' : '' ?>>Finca Raiz</a>
      <a href="<?= e($tabUrl('proppit')) ?>"<?= $portal === 'proppit' ? ' aria-current="page"' : '' ?>>Proppit</a>
    </nav>
    <form class="toolbar toolbar-compact" method="get" action="<?= e(url('/panel/cupos')) ?>">
      <input type="hidden" name="portal" value="<?= e($portal) ?>">
      <label class="search"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m21 21-4.3-4.3M11 18a7 7 0 1 1 0-14 7 7 0 0 1 0 14z"/></svg>
        <input type="search" name="q" value="<?= e($search) ?>" placeholder="Buscar inmueble disponible" aria-label="Buscar inmueble"></label>
    </form>
  </div>
  <p class="muted card-sub">
    <?= $portal === 'fincaraiz'
        ? 'Activa o desactiva que inmuebles ocupan los cupos de Finca Raiz. Los que estan en uso aparecen primero.'
        : 'Elige que inmuebles disponibles se publican en Proppit. Despublicar aqui queda fijado: el cron no lo vuelve a subir.' ?>
  </p>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Inmueble</th><th>En el portal</th><th>Modo</th><th class="right">Accion</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $row):
          $id = (int) $row['id'];
          if ($portal === 'fincaraiz') {
              $state = portal_status('fincaraiz', $row['fincaraiz_remote_status'] ?? null, $row['fincaraiz_sync_status'] ?? null, $row['fincaraiz_desired_action'] ?? null);
              $on = (int) $row['publicar_fincaraiz'] === 1;
              $manual = $row['fincaraiz_manual'] ?? null;
              $onPath = "/panel/inmuebles/{$id}/fincaraiz/publicar";
              $offPath = "/panel/inmuebles/{$id}/fincaraiz/despublicar";
          } else {
              $state = portal_status('proppit', $row['remote_status'] ?? null, $row['sync_status'] ?? null, $row['desired_action'] ?? null);
              $on = (int) $row['publicar_proppit'] === 1;
              $manual = $row['proppit_manual'] ?? null;
              $onPath = "/panel/inmuebles/{$id}/publicar";
              $offPath = "/panel/inmuebles/{$id}/despublicar";
          }
          $isManual = $manual !== null && $manual !== '';
      ?>
        <tr>
          <td>
            <a class="property-cell" href="<?= e(url('/panel/inmuebles/' . $id)) ?>">
              <img src="<?= e($row['portada_url'] ?: 'https://gocartagenarealestate.com/wp-content/uploads/2025/01/cropped-favicon_1.png') ?>" alt="" loading="lazy">
              <span><strong><?= e($row['titulo']) ?></strong><small>#<?= e($row['reference_id']) ?> · <?= e($row['barrio'] ?: 'Sin barrio') ?> · <?= e(money(((float) $row['precio_venta']) ?: $row['precio_arriendo'])) ?></small></span>
            </a>
          </td>
          <td><span class="badge badge-<?= e($state['tone']) ?>"><?= e($state['label']) ?></span><?php if ($on && $state['label'] === 'Sin publicar'): ?><small class="muted">Se publicara en el siguiente ciclo</small><?php endif; ?></td>
          <td><?= $isManual ? '<span class="pin">' . ((int) $manual === 1 ? 'Fijado: publicar' : 'Fijado: no publicar') . '</span>' : '<span class="muted">Automatico' . ($on ? ' · en cupo' : '') . '</span>' ?></td>
          <td class="right row-actions">
            <?php if ($on): ?>
              <form method="post" action="<?= e(url($offPath)) ?>" data-ajax data-confirm="Se retirara del portal y quedara fijado como no publicar."><?= csrf_field() ?><button class="btn btn-sm btn-danger-ghost" type="submit">Desactivar</button></form>
            <?php else: ?>
              <form method="post" action="<?= e(url($onPath)) ?>" data-ajax><?= csrf_field() ?><button class="btn btn-sm btn-primary" type="submit"<?= $portal === 'fincaraiz' && $frFull ? ' disabled title="Cupo lleno con inmuebles fijados"' : '' ?>>Activar</button></form>
            <?php endif; ?>
            <?php if ($isManual): ?>
              <form method="post" action="<?= e(url("/panel/inmuebles/{$id}/{$portal}/automatico")) ?>" data-ajax><?= csrf_field() ?><button class="btn btn-sm btn-ghost" type="submit">Automatico</button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if (!$rows): ?><div class="empty-state"><p>No hay inmuebles disponibles con esa busqueda.</p></div><?php endif; ?>
  <?php if ($pagination['pages'] > 1): ?>
    <nav class="pagination" aria-label="Paginas">
      <?php for ($i = 1; $i <= $pagination['pages']; $i++): ?>
        <?php if ($i === $pagination['page']): ?><span aria-current="page"><?= $i ?></span><?php else: ?><a href="<?= e($tabUrl($portal, $i)) ?>"><?= $i ?></a><?php endif; ?>
      <?php endfor; ?>
    </nav>
  <?php endif; ?>
</section>
