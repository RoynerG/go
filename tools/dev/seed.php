<?php

declare(strict_types=1);

// Datos de prueba SOLO para la base local. Uso:
//   PORTALES_ENV_FILE=.env.dev php tools/dev/seed.php

use App\Core\Database;
use App\Core\Env;
use App\Models\InmuebleRepository;

require dirname(__DIR__, 2) . '/app/bootstrap.php';

if (getenv('PORTALES_ENV_FILE') !== '.env.dev') {
    fwrite(STDERR, "Ejecuta con PORTALES_ENV_FILE=.env.dev para no tocar produccion.\n");
    exit(1);
}
Env::loadProject(dirname(__DIR__, 2));
if (Env::get('DB_HOST') !== '127.0.0.1' || !str_ends_with((string) Env::get('DB_DATABASE'), '_dev')) {
    fwrite(STDERR, "La base configurada no es local de desarrollo.\n");
    exit(1);
}

$pdo = Database::pdo();
$barrios = [
    ['Bocagrande', 10.3997, -75.5546], ['Castillogrande', 10.3925, -75.5530], ['Manga', 10.4120, -75.5390],
    ['El Cabrero', 10.4335, -75.5440], ['Crespo', 10.4430, -75.5150], ['Zona norte', 10.4900, -75.4900],
    ['Getsemani', 10.4210, -75.5470], ['San Diego', 10.4280, -75.5480],
];
foreach ($barrios as [$name, $lat, $lng]) {
    $pdo->prepare('INSERT IGNORE INTO app_barrios_catalog (barrio_nombre, barrio_norm, latitud, longitud, activo) VALUES (?,?,?,?,1)')
        ->execute([$name, strtolower($name), (string) $lat, (string) $lng]);
}

$repo = new InmuebleRepository();
$tipos = ['Apartamento', 'Casa', 'Apartaestudio', 'Local', 'Oficina', 'Lote'];
$features = [['Aire acondicionado', 'Balcon', 'Cocina integral', 'Amoblado'], ['Piscina', 'Gimnasio', 'Ascensor', 'Vigilancia', 'Zona de BBQ']];
for ($i = 1; $i <= 18; $i++) {
    [$barrio] = $barrios[$i % count($barrios)];
    $tipo = $tipos[$i % count($tipos)];
    $rent = $i % 3 === 0;
    $repo->upsertFromPayload([
        'wp_post_id' => 9000 + $i,
        'reference_id' => (string) (9000 + $i),
        'titulo' => "{$tipo} en {$barrio} con vista #{$i}",
        'descripcion' => "Hermoso {$tipo} ubicado en {$barrio}, cerca de la playa y de zonas comerciales. Ideal para vivir o invertir.",
        'tipo_inmueble' => $tipo,
        'categoria' => $rent ? 'Arriendo' : 'Venta',
        'destinacion' => $i % 4 === 0 ? 'Comercial' : 'Vivienda',
        'estado' => $i % 7 === 0 ? 'No disponible' : 'Disponible',
        'precio_venta' => $rent ? null : 350000000 + $i * 25000000,
        'precio_arriendo' => $rent ? 3500000 + $i * 100000 : null,
        'precio_admin' => 450000,
        'area_construida' => 60 + $i * 7,
        'habitaciones' => 1 + $i % 4,
        'banos' => 1 + $i % 3,
        'parqueaderos' => $i % 2,
        'estrato' => 3 + $i % 4,
        'ano_construccion' => 2005 + $i % 15,
        'direccion' => "Carrera {$i} # " . (10 + $i) . '-' . (20 + $i),
        'barrio' => $barrio,
        'nombre_consultor' => 'Asesor Demo', 'celular_consultor' => '3000000000', 'correo_consultor' => 'asesor@local.test',
        'internas' => $features[0], 'externas' => array_slice($features[1], 0, 1 + $i % 5),
        'portada_url' => "https://picsum.photos/seed/pg{$i}/900/600",
        'galeria_urls' => ["https://picsum.photos/seed/pg{$i}a/900/600", "https://picsum.photos/seed/pg{$i}b/900/600"],
    ]);
}

// Estados variados para ver el panel con datos realistas.
$pdo->exec("UPDATE proppit_ads SET remote_status='published', sync_status='synced', last_synced_at=NOW() WHERE inmueble_id % 2 = 0");
$pdo->exec("UPDATE proppit_ads SET sync_status='failed', last_error='Proppit: el campo bedrooms es invalido' WHERE inmueble_id = 3");
$pdo->exec("UPDATE fincaraiz_ads SET remote_status='active', sync_status='synced', external_id=CONCAT('FR-', inmueble_id), last_synced_at=NOW() WHERE inmueble_id IN (2,4,5)");
$pdo->exec("UPDATE fincaraiz_ads SET sync_status='failed', remote_status='error', last_error='Falta FINCARAIZ_CONTACT_EMAIL' WHERE inmueble_id = 6");

echo "OK: 18 inmuebles de prueba en " . Env::get('DB_DATABASE') . PHP_EOL;
