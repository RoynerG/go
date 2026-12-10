<?php
/** @var array $inmueble @var ?array $mercadolibre @var bool $mlReady @var array $fincaraizQuota @var array $razones */
$id = (int) $inmueble['id'];
$u = $inmueble['ubicacion'] ?? [];
$pp = $inmueble['proppit'] ?? [];
$fr = $inmueble['fincaraiz'] ?? [];
$ml = $mercadolibre ?? [];
$media = array_values(array_filter($inmueble['multimedia'] ?? [], static fn ($m) => in_array($m['tipo'], ['portada', 'galeria'], true)));
$cover = $media[0]['url'] ?? null;
$unavailable = ($inmueble['estado'] ?? '') === 'no_disponible';
$rent = (float) ($inmueble['precio_arriendo'] ?? 0) > 0 && (float) ($inmueble['precio_venta'] ?? 0) <= 0;
$base = '/panel/inmuebles/' . $id;

$mode = static function ($manual): array {
    if ($manual === null || $manual === '') return ['Automatico', 'El cron decide segun disponibilidad y cupo.'];
    return (int) $manual === 1 ? ['Fijado: publicar', 'Se mantiene publicado aunque cambie el cupo automatico.'] : ['Fijado: no publicar', 'El cron no lo vuelve a publicar.'];
};
$action = static function (string $path, string $label, string $class = '', array $extra = []) {
    $confirm = isset($extra['confirm']) ? ' data-confirm="' . e($extra['confirm']) . '"' : '';
    $hidden = '';
    foreach ($extra['fields'] ?? [] as $name => $value) {
        $hidden .= '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">';
    }
    $disabled = !empty($extra['disabled']) ? ' disabled' : '';
    return '<form method="post" action="' . e(url($path)) . '" data-ajax' . $confirm . '>' . csrf_field() . $hidden
        . '<button class="btn ' . e($class) . '" type="submit"' . $disabled . '>' . e($label) . '</button></form>';
};
$ppState = portal_status('proppit', $pp['remote_status'] ?? null, $pp['sync_status'] ?? null, $pp['desired_action'] ?? null);
$frState = portal_status('fincaraiz', $fr['remote_status'] ?? null, $fr['sync_status'] ?? null, $fr['desired_action'] ?? null);
$mlState = portal_status('mercadolibre', $ml['remote_status'] ?? null, $ml['sync_status'] ?? null, $ml['desired_action'] ?? null);
$ppPublished = ($pp['remote_status'] ?? '') === 'published';
$frPublished = ($fr['remote_status'] ?? '') === 'active';
$frDisabled = ($fr['remote_status'] ?? '') === 'disabled' && trim((string) ($fr['external_id'] ?? '')) !== '';
$mlPublished = in_array($ml['remote_status'] ?? '', ['active', 'not_yet_active', 'under_review'], true);
$frFull = $fincaraizQuota['manual_on'] >= $fincaraizQuota['quota'] && (int) ($inmueble['fincaraiz_manual'] ?? -1) !== 1;
$logs = array_merge(
    array_map(static fn ($l) => $l + ['portal' => 'Proppit'], $inmueble['logs'] ?? []),
    array_map(static fn ($l) => $l + ['portal' => 'Finca Raiz'], $inmueble['fincaraiz_logs'] ?? [])
);
usort($logs, static fn ($a, $b) => strcmp((string) $b['created_at'], (string) $a['created_at']));
?>
<a class="back-link" href="<?= e(url('/panel/inmuebles')) ?>">‹ Volver a inmuebles</a>

<section class="card property-hero">
  <div class="hero-media"<?= $cover ? ' style="background-image:url(\'' . e($cover) . '\')"' : '' ?>></div>
  <div class="hero-body">
    <div class="hero-head">
      <div>
        <p class="eyebrow">#<?= e($inmueble['reference_id']) ?> · <?= e($inmueble['tipo_inmueble'] ?: 'Inmueble') ?> · <?= e($u['barrio'] ?? 'Sin barrio') ?></p>
        <h2><?= e($inmueble['titulo']) ?></h2>
      </div>
      <?php if ($unavailable): ?>
        <span class="badge badge-muted badge-lg">No disponible<?= !empty($inmueble['razon_despublicacion']) ? ' · ' . e($inmueble['razon_despublicacion']) : '' ?></span>
      <?php else: ?>
        <span class="badge badge-success badge-lg">Disponible</span>
      <?php endif; ?>
    </div>
    <p class="hero-price"><?= e(money($rent ? $inmueble['precio_arriendo'] : $inmueble['precio_venta'])) ?> <small><?= $rent ? 'arriendo / mes' : 'venta' ?></small></p>
    <ul class="specs">
      <li><strong><?= (int) $inmueble['habitaciones'] ?></strong> habitaciones</li>
      <li><strong><?= (int) $inmueble['banos'] ?></strong> banos</li>
      <li><strong><?= e(area($inmueble['area_construida'])) ?></strong> construidos</li>
      <li><strong><?= (int) $inmueble['parqueaderos'] ?></strong> parqueaderos</li>
      <?php if ($inmueble['estrato']): ?><li>Estrato <strong><?= (int) $inmueble['estrato'] ?></strong></li><?php endif; ?>
    </ul>
    <div class="hero-actions">
      <a class="btn btn-primary" href="<?= e(url($base . '/editar')) ?>">Editar inmueble</a>
      <?php if ($unavailable): ?>
        <?= $action($base . '/disponibilidad', 'Publicar de nuevo', '', ['fields' => ['estado' => 'disponible'], 'confirm' => 'El inmueble volvera a estar disponible en la web y los portales.']) ?>
      <?php else: ?>
        <button class="btn btn-danger-ghost" type="button" data-open-dialog="unpublish-dialog">Despublicar de la web</button>
      <?php endif; ?>
    </div>
  </div>
</section>

<h3 class="section-title">Portales</h3>
<?php if ($unavailable): ?>
  <div class="alert alert-info">El inmueble no esta disponible: el cron lo retira de todos los portales. Publicalo de nuevo para gestionar los portales.</div>
<?php endif; ?>
<section class="portal-grid">
  <article class="card portal-card">
    <header>
      <h4>Proppit</h4>
      <span class="badge badge-<?= e($ppState['tone']) ?>"><?= e($ppState['label']) ?></span>
    </header>
    <dl class="facts">
      <div><dt>Modo</dt><dd title="<?= e($mode($inmueble['proppit_manual'] ?? null)[1]) ?>"><?= e($mode($inmueble['proppit_manual'] ?? null)[0]) ?></dd></div>
      <div><dt>Ultima confirmacion</dt><dd><?= e(when($pp['last_synced_at'] ?? null)) ?></dd></div>
      <div><dt>Destacado</dt><dd><?= (int) $inmueble['is_boosted'] === 1 ? 'Si' : 'No' ?></dd></div>
      <div><dt>Exclusivo</dt><dd><?= (int) $inmueble['is_exclusive'] === 1 ? 'Si' : 'No' ?></dd></div>
    </dl>
    <?php if (!empty($pp['last_error'])): ?><p class="error-box"><?= e($pp['last_error']) ?></p><?php endif; ?>
    <?php if (!$unavailable): ?>
      <div class="actions">
        <?php if ($ppPublished): ?>
          <?= $action($base . '/actualizar', 'Actualizar', 'btn-sm') ?>
          <?= $action($base . '/despublicar', 'Despublicar', 'btn-sm btn-danger-ghost', ['confirm' => 'Se retirara de Proppit y el cron no lo volvera a publicar.']) ?>
        <?php else: ?>
          <?= $action($base . '/publicar', 'Publicar', 'btn-sm btn-primary') ?>
        <?php endif; ?>
        <?= $action($base . '/destacado', (int) $inmueble['is_boosted'] === 1 ? 'Quitar destacado' : 'Destacar', 'btn-sm btn-ghost') ?>
        <?= $action($base . '/exclusivo', (int) $inmueble['is_exclusive'] === 1 ? 'Quitar exclusivo' : 'Marcar exclusivo', 'btn-sm btn-ghost') ?>
        <?php if (($inmueble['proppit_manual'] ?? null) !== null): ?>
          <?= $action($base . '/proppit/automatico', 'Volver a automatico', 'btn-sm btn-ghost') ?>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </article>

  <article class="card portal-card">
    <header>
      <h4>Finca Raiz</h4>
      <span class="badge badge-<?= e($frState['tone']) ?>"><?= e($frState['label']) ?></span>
    </header>
    <dl class="facts">
      <div><dt>Modo</dt><dd><?= e($mode($inmueble['fincaraiz_manual'] ?? null)[0]) ?></dd></div>
      <div><dt>Ultima confirmacion</dt><dd><?= e(when($fr['last_synced_at'] ?? null)) ?></dd></div>
      <div><dt>Cupo</dt><dd><?= (int) $fincaraizQuota['marked'] ?> / <?= (int) $fincaraizQuota['quota'] ?> usados</dd></div>
      <div><dt>Aviso</dt><dd><?php if (!empty($fr['external_url'])): ?><a href="<?= e($fr['external_url']) ?>" target="_blank" rel="noopener">Ver en Finca Raiz ↗</a><?php else: ?>—<?php endif; ?></dd></div>
    </dl>
    <?php if (!empty($fr['last_error'])): ?><p class="error-box"><?= e($fr['last_error']) ?></p><?php endif; ?>
    <?php if (!$unavailable): ?>
      <div class="actions">
        <?php if ($frPublished): ?>
          <?= $action($base . '/fincaraiz/actualizar', 'Actualizar', 'btn-sm') ?>
          <?= $action($base . '/fincaraiz/despublicar', 'Despublicar', 'btn-sm btn-danger-ghost', ['confirm' => 'Se desactivara en Finca Raiz y liberara un cupo.']) ?>
        <?php else: ?>
          <?= $action($base . '/fincaraiz/publicar', $frDisabled ? 'Reactivar' : 'Publicar', 'btn-sm btn-primary', ['disabled' => $frFull]) ?>
        <?php endif; ?>
        <?php if (($fr['desired_action'] ?? '') === 'verify'): ?>
          <?= $action($base . '/fincaraiz/verificar', 'Verificar ahora', 'btn-sm btn-ghost') ?>
        <?php endif; ?>
        <?php if (($inmueble['fincaraiz_manual'] ?? null) !== null): ?>
          <?= $action($base . '/fincaraiz/automatico', 'Volver a automatico', 'btn-sm btn-ghost') ?>
        <?php endif; ?>
      </div>
      <?php if ($frFull && !$frPublished): ?><p class="hint">Cupo lleno con inmuebles fijados. <a href="<?= e(url('/panel/cupos')) ?>">Libera un cupo</a> para publicar este.</p><?php endif; ?>
    <?php endif; ?>
  </article>

  <article class="card portal-card">
    <header>
      <h4>Mercado Libre</h4>
      <span class="badge badge-<?= e($mlState['tone']) ?>"><?= e($mlState['label']) ?></span>
    </header>
    <dl class="facts">
      <div><dt>Modo</dt><dd><?= e(['auto' => 'Automatico', 'paused' => 'Fijado: pausado', 'deleted' => 'Eliminado definitivamente'][$ml['intent'] ?? 'auto'] ?? 'Automatico') ?></dd></div>
      <div><dt>Ultima confirmacion</dt><dd><?= e(when($ml['last_synced_at'] ?? null)) ?></dd></div>
      <div><dt>Tipo de aviso</dt><dd><?= e(['silver' => 'Plata', 'gold' => 'Oro', 'gold_premium' => 'Oro Premium'][$ml['listing_type_id'] ?? ''] ?? '—') ?></dd></div>
      <div><dt>Aviso</dt><dd><?php if (!empty($ml['external_url'])): ?><a href="<?= e($ml['external_url']) ?>" target="_blank" rel="noopener">Ver en Mercado Libre ↗</a><?php else: ?>—<?php endif; ?></dd></div>
    </dl>
    <?php if (!empty($ml['last_error'])): ?><p class="error-box"><?= e($ml['last_error']) ?></p><?php endif; ?>
    <?php if (!$mlReady): ?>
      <p class="hint">Mercado Libre no esta conectado o esta desactivado.<?php if (\App\Core\Auth::isAdmin()): ?> <a href="<?= e(url('/panel/conexiones')) ?>">Revisar conexion</a><?php endif; ?></p>
    <?php elseif (!$unavailable && ($ml['intent'] ?? '') !== 'deleted'): ?>
      <div class="actions">
        <?php if (in_array($ml['remote_status'] ?? '', ['closed', 'deleted'], true)): ?>
          <?= $action($base . '/mercadolibre/republicar', 'Republicar', 'btn-sm btn-primary', ['confirm' => 'El aviso finalizado no se puede reactivar. Se creara un aviso nuevo en Mercado Libre y usara un cupo del paquete.', 'fields' => ['confirm_republish' => '1']]) ?>
        <?php elseif ($mlPublished): ?>
          <?= $action($base . '/mercadolibre/actualizar', 'Actualizar', 'btn-sm') ?>
          <?= $action($base . '/mercadolibre/despublicar', 'Pausar', 'btn-sm btn-danger-ghost', ['confirm' => 'Se pausara en Mercado Libre y el cron no lo reactivara.']) ?>
        <?php else: ?>
          <?= $action($base . '/mercadolibre/publicar', ($ml['remote_status'] ?? '') === 'paused' ? 'Reactivar' : 'Publicar', 'btn-sm btn-primary') ?>
        <?php endif; ?>
        <?php if (!empty($ml['external_id'])): ?>
          <?= $action($base . '/mercadolibre/eliminar', 'Eliminar definitivamente', 'btn-sm btn-danger-ghost', ['confirm' => 'Se cerrara y eliminara de Mercado Libre. No se puede deshacer.', 'fields' => ['confirm_delete' => '1']]) ?>
        <?php endif; ?>
      </div>
      <form class="inline-form" method="post" action="<?= e(url($base . '/mercadolibre/antiguedad')) ?>" data-ajax>
        <?= csrf_field() ?>
        <label>Antiguedad si falta en origen (anos)
          <input name="property_age" type="number" min="0" max="999" value="<?= e($ml['property_age'] ?? '') ?>" placeholder="<?= e(\App\Core\Env::get('MERCADOLIBRE_DEFAULT_PROPERTY_AGE', '8')) ?>">
        </label>
        <button class="btn btn-sm btn-ghost" type="submit">Guardar</button>
      </form>
    <?php endif; ?>
  </article>
</section>

<section class="detail-columns">
  <div class="card">
    <h3>Descripcion</h3>
    <p class="prose"><?= nl2br(e($inmueble['descripcion'])) ?></p>
    <?php if (!empty($inmueble['caracteristicas'])): ?>
      <h3>Caracteristicas</h3>
      <ul class="chips"><?php foreach ($inmueble['caracteristicas'] as $f): ?><li><?= e($f['valor']) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <?php if (count($media) > 1): ?>
      <h3>Fotos (<?= count($media) ?>)</h3>
      <div class="gallery">
        <?php foreach ($media as $m): ?><a href="<?= e($m['url']) ?>" target="_blank" rel="noopener"><img src="<?= e($m['url']) ?>" alt="" loading="lazy"></a><?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <div class="stack">
    <div class="card">
      <h3>Ubicacion</h3>
      <dl class="facts">
        <div><dt>Direccion</dt><dd><?= e($u['direccion'] ?? '—') ?></dd></div>
        <div><dt>Barrio</dt><dd><?= e($u['barrio'] ?? '—') ?></dd></div>
        <div><dt>Ciudad</dt><dd><?= e(($u['ciudad'] ?? 'Cartagena') . ', ' . ($u['departamento'] ?? 'Bolivar')) ?></dd></div>
        <div><dt>Coordenadas</dt><dd><?= (float) ($u['latitud'] ?? 0) ? e($u['latitud'] . ', ' . $u['longitud']) : '<span class="text-danger">Sin coordenadas</span>' ?></dd></div>
      </dl>
    </div>
    <div class="card">
      <h3>Contactos</h3>
      <?php foreach ($inmueble['contactos'] ?? [] as $c): if (!$c['nombre'] && !$c['celular']) continue; ?>
        <p class="contact"><span class="muted"><?= e(ucfirst($c['tipo'])) ?></span><strong><?= e($c['nombre'] ?: '—') ?></strong><small><?= e(trim(($c['celular'] ?? '') . ' · ' . ($c['correo'] ?? ''), ' ·')) ?></small></p>
      <?php endforeach; ?>
    </div>
    <div class="card">
      <h3>Historial reciente</h3>
      <?php if (!$logs): ?><p class="muted">Sin envios registrados.</p><?php endif; ?>
      <ul class="timeline">
        <?php foreach (array_slice($logs, 0, 8) as $log): ?>
          <li class="<?= (int) $log['success'] ? 'ok' : 'fail' ?>">
            <strong><?= e($log['portal']) ?> · <?= e(\App\Core\PortalDisplay::action($log['action'])) ?></strong>
            <small><?= e(when($log['created_at'])) ?><?= $log['http_status'] ? ' · HTTP ' . (int) $log['http_status'] : '' ?></small>
            <?php if (!(int) $log['success'] && $log['error_message']): ?><span class="muted"><?= e(mb_strimwidth((string) $log['error_message'], 0, 160, '…')) ?></span><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</section>

<?php if (!$unavailable): ?>
<dialog class="dialog" id="unpublish-dialog">
  <form method="post" action="<?= e(url($base . '/disponibilidad')) ?>" data-ajax>
    <?= csrf_field() ?>
    <input type="hidden" name="estado" value="no_disponible">
    <h3>Despublicar inmueble</h3>
    <p class="muted">Se marcara como No disponible en la web y se retirara de Proppit, Finca Raiz y Mercado Libre.</p>
    <label class="field"><span>Razon</span>
      <?php if ($razones): ?>
        <select name="razon" required><option value="">Elige una razon</option><?php foreach ($razones as $r): ?><option value="<?= e($r['value']) ?>"><?= e($r['label']) ?></option><?php endforeach; ?></select>
      <?php else: ?>
        <input name="razon" required maxlength="120" placeholder="Ej. Vendido">
      <?php endif; ?>
    </label>
    <div class="dialog-actions">
      <button class="btn btn-ghost" type="button" data-close-dialog>Cancelar</button>
      <button class="btn btn-danger" type="submit">Despublicar</button>
    </div>
  </form>
</dialog>
<?php endif; ?>
