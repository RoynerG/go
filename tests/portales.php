<?php

declare(strict_types=1);

// Decisiones manuales por portal, cupo de Finca Raiz y despublicacion.
// Usa SOLO una base local de pruebas (se borran sus tablas):
//   ML_TEST_DSN='mysql:host=127.0.0.1;port=3306;dbname=portales_ml_test' php tests/portales.php

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Models\InmuebleRepository;

$dsn = getenv('ML_TEST_DSN') ?: '';
if (!preg_match('/^mysql:host=127\.0\.0\.1;port=(\d+);dbname=portales_ml_test$/D', $dsn, $m)) {
    throw new RuntimeException('Usa solo ML_TEST_DSN local de pruebas.');
}
$_ENV += [];
foreach (['DB_HOST' => '127.0.0.1', 'DB_PORT' => $m[1], 'DB_DATABASE' => 'portales_ml_test', 'DB_USERNAME' => 'root', 'DB_PASSWORD' => '',
    'FINCARAIZ_QUOTA' => '2', 'FINCARAIZ_AUTO_MARK' => 'true', 'FINCARAIZ_CLIENT_ID' => ''] as $key => $value) {
    $_ENV[$key] = $value;
}

$checks = 0;
function ok(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
}

$pdo = Database::pdo();
foreach (['inmuebles', 'inmueble_ubicaciones', 'inmueble_contactos', 'inmueble_caracteristicas', 'inmueble_multimedia',
    'proppit_ads', 'proppit_logs', 'proppit_accounts', 'proppit_mapeos', 'app_barrios_catalog', 'wp_jet_cct_inmueble',
    'fincaraiz_ads', 'fincaraiz_logs', 'fincaraiz_location_mappings', 'mercadolibre_ads', 'mercadolibre_logs', 'mercadolibre_account'] as $table) {
    $pdo->exec("DROP TABLE IF EXISTS {$table}");
}
foreach (array_filter(array_map('trim', explode(';', (string) file_get_contents(dirname(__DIR__) . '/database/dev-schema.sql')))) as $sql) {
    if (str_contains($sql, 'CREATE TABLE')) $pdo->exec($sql);
}

$repo = new InmuebleRepository();
$payload = static fn (int $n, array $extra = []): array => $extra + [
    'reference_id' => (string) (700 + $n), 'wp_post_id' => 700 + $n, 'titulo' => "Inmueble de prueba {$n}",
    'descripcion' => 'Descripcion suficientemente larga para la prueba.', 'tipo_inmueble' => 'Apartamento',
    'estado' => 'Disponible', 'precio_venta' => 300000000, 'direccion' => 'Calle 1', 'barrio' => 'Bocagrande',
    'latitud' => 10.4, 'longitud' => -75.5, 'area_construida' => 80,
];
$row = static function (int $id) use ($pdo): array {
    $q = $pdo->prepare('SELECT * FROM inmuebles WHERE id = ?');
    $q->execute([$id]);
    return $q->fetch();
};
$fr = static function (int $id) use ($pdo): ?array {
    $q = $pdo->prepare('SELECT * FROM fincaraiz_ads WHERE inmueble_id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
};

$a = $repo->upsertFromPayload($payload(1));
$b = $repo->upsertFromPayload($payload(2));
$c = $repo->upsertFromPayload($payload(3));
ok((int) $row($a)['publicar_fincaraiz'] === 0, 'Un inmueble nuevo no ocupa cupo de Finca Raiz hasta la auditoria');
ok($fr($a) === null, 'Un inmueble nuevo sin cupo no crea tarea de Finca Raiz');

// Cupo: dos fijados a mano llenan el cupo de 2; el tercero se rechaza.
ok($repo->queueFincaraizAction($a, 'publish'), 'Activar A en Finca Raiz');
ok($repo->queueFincaraizAction($b, 'publish'), 'Activar B en Finca Raiz');
ok((int) $row($a)['fincaraiz_manual'] === 1, 'Activar desde el panel queda fijado');
$rejected = false;
try { $repo->queueFincaraizAction($c, 'publish'); } catch (RuntimeException $e) { $rejected = str_contains($e->getMessage(), 'Cupo de Finca Raiz lleno'); }
ok($rejected, 'Con el cupo lleno de fijados no se puede activar otro');
$status = $repo->fincaraizQuotaStatus();
ok($status['manual_on'] === 2 && $status['quota'] === 2, 'Estado de cupo cuenta los fijados');

// La auditoria automatica respeta los fijados y no agrega mas alla del cupo.
$repo->refreshFincaraizQueueFromInmuebles();
ok((int) $row($c)['publicar_fincaraiz'] === 0, 'La auditoria no mete un automatico cuando los fijados llenan el cupo');

// Fijar un aviso que ya esta activo no crea otro: queda como actualizacion.
$pdo->exec("UPDATE inmuebles SET fincaraiz_manual = NULL WHERE id = {$a}");
$pdo->exec("UPDATE fincaraiz_ads SET external_id = 'FR-A', remote_status = 'active', sync_status = 'synced', desired_action = 'update' WHERE inmueble_id = {$a}");
$before = $row($a)['updated_at'];
ok($repo->queueFincaraizAction($a, 'publish'), 'Fijar un activo');
ok($fr($a)['desired_action'] === 'update' && (int) $row($a)['fincaraiz_manual'] === 1, 'Fijar un activo lo actualiza en vez de crear un duplicado');
ok($row($a)['updated_at'] === $before, 'Fijar en Finca Raiz no marca el inmueble como modificado para otros portales');

// Despublicar libera cupo y queda fijado como "no".
ok($repo->queueFincaraizAction($b, 'pause'), 'Desactivar B en Finca Raiz');
ok((int) $row($b)['fincaraiz_manual'] === 0 && (int) $row($b)['publicar_fincaraiz'] === 0, 'Desactivar queda fijado');
$repo->refreshFincaraizQueueFromInmuebles();
ok((int) $row($b)['publicar_fincaraiz'] === 0, 'La auditoria no vuelve a marcar un inmueble excluido a mano');
ok((int) $row($c)['publicar_fincaraiz'] === 1, 'El cupo liberado lo toma un inmueble automatico');

// WordPress no pisa la decision del panel.
$repo->upsertFromPayload($payload(2, ['titulo' => 'Titulo editado en WordPress']));
ok((int) $row($b)['publicar_fincaraiz'] === 0, 'Guardar desde WordPress no reactiva Finca Raiz fijado en no');

// Proppit: despublicar se respeta en el cron hasta volver a automatico.
ok($repo->queueProppitAction($a, 'delete'), 'Despublicar A en Proppit');
$repo->refreshProppitQueueFromInmuebles();
ok((int) $row($a)['publicar_proppit'] === 0, 'El cron no vuelve a publicar en Proppit lo despublicado a mano');
$repo->upsertFromPayload($payload(1));
ok((int) $row($a)['publicar_proppit'] === 0, 'Guardar desde WordPress respeta la despublicacion de Proppit');
ok($repo->setPortalAuto($a, 'proppit'), 'Volver a automatico');
$repo->refreshProppitQueueFromInmuebles();
ok((int) $row($a)['publicar_proppit'] === 1, 'En automatico el cron vuelve a publicar en Proppit');

// Destacado apagado a mano se mantiene.
$before = (int) $row($c)['is_boosted'];
$repo->toggleProppitFlag($c, 'is_boosted');
ok((int) $row($c)['is_boosted'] === 1 - $before && (int) $row($c)['boosted_manual'] === 1 - $before, 'El destacado manual guarda la decision');
$repo->refreshProppitQueueFromInmuebles();
ok((int) $row($c)['is_boosted'] === 1 - $before, 'El cron no revierte el destacado manual');

// Despublicar: la razon no se guarda como error y una publicacion sin enviar se cancela.
ok((string) ($fr($c)['desired_action'] ?? '') === 'publish' && empty($fr($c)['external_id']), 'C tiene una publicacion de Finca Raiz pendiente sin enviar');
$repo->markForDelete((string) $row($c)['reference_id'], 'Vendido');
ok($row($c)['estado'] === 'no_disponible' && $row($c)['razon_despublicacion'] === 'Vendido', 'La razon queda en el inmueble');
ok($fr($c)['sync_status'] === 'synced' && $fr($c)['desired_action'] === 'pause' && $fr($c)['last_error'] === null, 'La publicacion pendiente se cancela sin marcar error');
$repo->upsertFromPayload($payload(3));
ok($row($c)['estado'] === 'disponible' && $row($c)['razon_despublicacion'] === null, 'Republicar limpia la razon');

// Si la auditoria saca a un automatico del cupo antes de enviarlo, su tarea se cancela.
$pdo->exec("UPDATE inmuebles SET publicar_fincaraiz = 0 WHERE id = {$c}");
$pdo->exec("UPDATE fincaraiz_ads SET desired_action = 'publish', sync_status = 'pending' WHERE inmueble_id = {$c}");
$_ENV['FINCARAIZ_AUTO_MARK'] = 'false';
$repo->refreshFincaraizQueueFromInmuebles();
ok($fr($c)['sync_status'] === 'synced', 'Una publicacion que salio del cupo antes de enviarse no se envia');

echo "OK: {$checks} comprobaciones de portales y cupos. Solo base local de pruebas.\n";
