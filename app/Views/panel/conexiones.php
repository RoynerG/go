<?php
/** @var array $operation */
use App\Core\Env;
use App\Services\MercadolibreClient;
use App\Services\MercadolibrePayloadBuilder;
use App\Services\WordpressClient;

$mlConnected = !empty($operation['mercadolibre_connected']);
$mlConfigured = MercadolibreClient::configured();
$mlEnabled = Env::bool('MERCADOLIBRE_ENABLED');
$mlIssues = MercadolibreClient::configurationIssues();
$mlContactIssues = MercadolibrePayloadBuilder::contactIssues();
$set = static fn (string $key): bool => trim((string) Env::get($key, '')) !== '';
$checks = [
    'WordPress' => [WordpressClient::configured(), WordpressClient::configured() ? 'Panel conectado al plugin Portales Go Sync v2' : 'Falta WP_API_URL o API_SHARED_SECRET'],
    'Proppit' => [$set('PROPPIT_CLIENT_ID') || $set('PROPPIT_USER'), ($set('PROPPIT_CLIENT_ID') || $set('PROPPIT_USER')) ? 'Credenciales configuradas' : 'Faltan PROPPIT_CLIENT_ID/SECRET o PROPPIT_USER/PASSWORD'],
    'Finca Raiz' => [$set('FINCARAIZ_API_KEY') && $set('FINCARAIZ_CLIENT_ID'), ($set('FINCARAIZ_API_KEY') && $set('FINCARAIZ_CLIENT_ID') ? 'Credenciales configuradas' : 'Faltan FINCARAIZ_API_KEY o FINCARAIZ_CLIENT_ID') . ' · cupo ' . (int) Env::get('FINCARAIZ_QUOTA', '50')],
    'Mercado Libre' => [$mlConfigured && $mlConnected && $mlEnabled, !$mlConfigured ? 'Configuracion incompleta' : (!$mlConnected ? 'Falta autorizar la cuenta' : ($mlEnabled ? 'Cuenta conectada y sincronizando' : 'Conectada, sincronizacion desactivada'))],
];
?>
<section class="card">
  <h3>Estado de las integraciones</h3>
  <ul class="check-list">
    <?php foreach ($checks as $name => [$ok, $detail]): ?>
      <li class="<?= $ok ? 'ok' : 'warn' ?>"><strong><?= e($name) ?></strong><span><?= e($detail) ?></span></li>
    <?php endforeach; ?>
  </ul>
  <p class="muted small">Los valores secretos nunca se muestran; solo se indica si faltan.</p>
</section>

<section class="card" data-ml-packs-card data-url="<?= e(url('/panel/mercadolibre/paquetes')) ?>">
  <div class="card-head">
    <div><h3>Mercado Libre</h3><p class="muted"><?= e($checks['Mercado Libre'][1]) ?></p></div>
    <div class="actions">
      <form method="post" action="<?= e(url('/panel/mercadolibre/conectar')) ?>"><?= csrf_field() ?><button class="btn<?= $mlConnected ? ' btn-ghost' : ' btn-primary' ?>" type="submit"<?= !$mlConfigured ? ' disabled' : '' ?>><?= $mlConnected ? 'Reconectar cuenta' : 'Conectar cuenta' ?></button></form>
      <button class="btn btn-ghost" type="button" data-load-packs<?= !$mlConnected ? ' disabled' : '' ?>>Consultar cupos</button>
      <form method="post" action="<?= e(url('/panel/mercadolibre/procesar-cola')) ?>" data-ajax data-busy="Procesando Mercado Libre…"><?= csrf_field() ?><button class="btn btn-ghost" type="submit"<?= !$mlConnected || !$mlEnabled || !$mlConfigured ? ' disabled' : '' ?>>Procesar cola</button></form>
    </div>
  </div>
  <?php if ($mlIssues): ?>
    <div class="alert alert-warning"><strong>Pendiente en portales-go/.env</strong>
      <ul><?php foreach ($mlIssues as $name => $reason): ?><li><code><?= e($name) ?></code> — <?= e($reason) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>
  <?php if ($mlConnected && !$mlEnabled): ?>
    <div class="alert alert-info">Cuenta conectada pero sin publicar. Activa <code>MERCADOLIBRE_ENABLED=true</code> en el .env del servidor.</div>
  <?php endif; ?>
  <?php if ($mlContactIssues): ?>
    <div class="alert alert-warning"><strong>Contacto comercial pendiente para publicar</strong>
      <ul><?php foreach ($mlContactIssues as $name => $reason): ?><li><code><?= e($name) ?></code> — <?= e($reason) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>
  <div data-ml-packs-result class="packs"></div>
</section>

<section class="card">
  <h3>Ejecucion programada (cron)</h3>
  <dl class="facts facts-wide">
    <div><dt>Script de todos los portales</dt><dd><code>cron/portales-sync.php</code></dd></div>
    <div><dt>Frecuencia recomendada</dt><dd>Cada minuto en el hosting</dd></div>
    <div><dt>Ultima confirmacion registrada</dt><dd><?= e(when(max(array_filter([
        $operation['portals']['proppit']['queue']['last_synced_at'] ?? null,
        $operation['portals']['fincaraiz']['queue']['last_synced_at'] ?? null,
        $operation['portals']['mercadolibre']['queue']['last_synced_at'] ?? null,
    ]) ?: [null]))) ?></dd></div>
  </dl>
  <p class="muted small">El panel no puede verificar si el cron esta programado en el hosting; si la ultima confirmacion es muy antigua, revisalo en Hostinger.</p>
</section>
