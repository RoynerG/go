<?php

// Simulador local del plugin Portales Go Sync v2 (solo desarrollo).
// Implementa el mismo contrato REST que wordpress/portales-go-sync.php y guarda en storage/dev-wp/.
//   php tools/dev/serve.php wp-mock   -> http://127.0.0.1:8098/wp-json/portales-go/v1

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$dir = $root . '/storage/dev-wp';
@mkdir($dir . '/media', 0777, true);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';

if (preg_match('#^/media/([a-z0-9._-]+)$#i', $path, $m) && is_file($dir . '/media/' . $m[1])) {
    header('Content-Type: ' . mime_content_type($dir . '/media/' . $m[1]));
    readfile($dir . '/media/' . $m[1]);
    return;
}

$secret = 'dev-shared-secret-local';
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['HTTP_X_API_KEY'] ?? '') !== $secret) {
    http_response_code(401);
    echo json_encode(['code' => 'rest_forbidden', 'message' => 'No autorizado']);
    return;
}

$dbFile = $dir . '/db.json';
$db = is_file($dbFile) ? json_decode((string) file_get_contents($dbFile), true) : null;
if (!is_array($db)) {
    $db = ['next_id' => 9100, 'posts' => [], 'media' => [], 'propietarios' => [
        ['id' => 1, 'nombre' => 'Maria Perez', 'celular' => '3001112233', 'correo' => 'maria@example.com'],
        ['id' => 2, 'nombre' => 'Carlos Gomez', 'celular' => '3004445566', 'correo' => 'carlos@example.com'],
    ], 'consultores' => [
        ['id' => 1, 'nombre' => 'Laura Asesora', 'celular' => '3007778899', 'correo' => 'laura@example.com'],
    ]];
}
$save = static function () use (&$db, $dbFile): void { file_put_contents($dbFile, json_encode($db, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); };
$terms = [
    'tipos' => ['Apartamento', 'Apartaestudio', 'Casa', 'Local', 'Oficina', 'Lote', 'Bodega'],
    'categorias' => ['Venta', 'Arriendo', 'Venta y arriendo'],
    'destinaciones' => ['Vivienda', 'Comercial', 'Turistico'],
    'barrios' => ['Bocagrande', 'Castillogrande', 'Manga', 'El Cabrero', 'Crespo', 'Zona norte', 'Getsemani', 'San Diego'],
];
$termList = static fn (string $key, int $offset): array => array_map(static fn ($n, $i) => ['id' => $offset + $i, 'name' => $n], $terms[$key], array_keys($terms[$key]));
$termName = static function (string $key, int $offset, $id) use ($terms): ?string { return $terms[$key][(int) $id - $offset] ?? null; };
$json = static fn (): array => json_decode((string) file_get_contents('php://input'), true) ?: [];
$respond = static function (array $data, int $status = 200): void { http_response_code($status); echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); };
$base = 'http://127.0.0.1:8098';

$payload = static function (array $p) use ($termName, $db, $base): array {
    $urls = static fn (array $ids): array => array_values(array_filter(array_map(static fn ($id) => isset($db['media'][$id]) ? $base . '/media/' . $db['media'][$id] : null, $ids)));
    $contact = static fn (string $type, $id) => array_values(array_filter($db[$type], static fn ($c) => (int) $c['id'] === (int) $id))[0] ?? [];
    $owner = $contact('propietarios', $p['id_propietario'] ?? 0);
    $agent = ($p['fue_captado'] ?? 'No') === 'Si' ? $contact('consultores', $p['id_consultor'] ?? 0) : [];
    return [
        'wp_post_id' => $p['id'], 'id_inmueble' => $p['id'], 'reference_id' => (string) $p['id'],
        'titulo' => $p['titulo'], 'texto_corto' => $p['texto_corto'] ?? '', 'descripcion' => $p['descripcion'],
        'tipo_inmueble' => $termName('tipos', 10, $p['tipo_inmueble'] ?? 0), 'categoria' => $termName('categorias', 30, $p['categoria'] ?? 0),
        'destinacion' => $termName('destinaciones', 50, $p['destinacion'] ?? 0), 'barrio' => $termName('barrios', 70, $p['barrio'] ?? 0),
        'estado' => $p['estado'] ?? 'Disponible',
        'precio_venta' => $p['precio_venta'] ?? null, 'precio_arriendo' => $p['precio_arriendo'] ?? null,
        'precio_iva' => $p['precio_iva'] ?? null, 'precio_admin' => $p['precio_admin'] ?? null,
        'area_construida' => $p['area_construida'] ?? null, 'area_privada' => $p['area_privada'] ?? null, 'area_terreno' => $p['area_terreno'] ?? null,
        'habitaciones' => $p['habitaciones'] ?? 0, 'banos' => $p['banos'] ?? 0, 'pisos' => $p['pisos'] ?? null, 'estrato' => $p['estrato'] ?? null,
        'parqueaderos' => $p['parqueaderos'] ?? 0, 'depositos' => $p['depositos'] ?? 0, 'ano_construccion' => $p['ano_construccion'] ?? null,
        'direccion' => $p['direccion'] ?? '', 'ciudad' => 'Cartagena', 'departamento' => 'Bolivar', 'pais' => 'CO',
        'nombre_propietario' => $owner['nombre'] ?? null, 'celular_propietario' => $owner['celular'] ?? null, 'correo_propietario' => $owner['correo'] ?? null,
        'nombre_consultor' => $agent['nombre'] ?? null, 'celular_consultor' => $agent['celular'] ?? null, 'correo_consultor' => $agent['correo'] ?? null,
        'internas' => $p['internas'] ?? [], 'externas' => $p['externas'] ?? [],
        'portada_url' => $urls([$p['portada_id'] ?? 0])[0] ?? null, 'galeria_urls' => $urls($p['galeria_ids'] ?? []),
    ];
};

$route = preg_replace('#^/wp-json/portales-go/v1#', '', $path);
$method = $_SERVER['REQUEST_METHOD'];

if ($route === '/opciones' && $method === 'GET') {
    $respond(['ok' => true, 'tipos' => $termList('tipos', 10), 'categorias' => $termList('categorias', 30),
        'destinaciones' => $termList('destinaciones', 50), 'barrios' => $termList('barrios', 70),
        'estratos' => array_map(static fn ($n) => ['value' => (string) $n, 'label' => 'Estrato ' . $n], range(1, 6)),
        'razones' => array_map(static fn ($r) => ['value' => $r, 'label' => $r], ['Vendido', 'Arrendado', 'Retirado por el propietario', 'Otro']),
        'internas' => array_map(static fn ($v) => ['value' => $v, 'label' => $v], ['Aire acondicionado', 'Balcon', 'Cocina integral', 'Amoblado', 'Calentador', 'Closets', 'Estudio', 'Vista al mar']),
        'externas' => array_map(static fn ($v) => ['value' => $v, 'label' => $v], ['Piscina', 'Gimnasio', 'Ascensor', 'Vigilancia', 'Zona de BBQ', 'Salon comunal', 'Parque infantil']),
        'propietarios' => $db['propietarios'], 'consultores' => $db['consultores']]);
    return;
}
if ($route === '/media' && $method === 'POST') {
    $file = $_FILES['file'] ?? null;
    if (!$file || $file['error'] !== UPLOAD_ERR_OK) { $respond(['code' => 'pg_no_file', 'message' => 'No se recibio la imagen'], 400); return; }
    $id = count($db['media']) + 500;
    $name = $id . '-' . preg_replace('/[^a-z0-9._-]/i', '', $file['name']);
    move_uploaded_file($file['tmp_name'], $dir . '/media/' . $name);
    $db['media'][$id] = $name;
    $save();
    $respond(['ok' => true, 'id' => $id, 'url' => $base . '/media/' . $name]);
    return;
}
if (preg_match('#^/(propietarios|consultores)$#', $route, $m) && $method === 'POST') {
    $data = $json();
    $id = count($db[$m[1]]) + 1;
    $db[$m[1]][] = ['id' => $id, 'nombre' => $data['nombre'] ?? '', 'celular' => $data['celular'] ?? '', 'correo' => $data['correo'] ?? ''];
    $save();
    $respond(['ok' => true, 'id' => $id]);
    return;
}
if ($route === '/inmuebles' && $method === 'POST') {
    $data = $json();
    $id = $db['next_id']++;
    $db['posts'][$id] = $data + ['id' => $id, 'estado' => 'Disponible'];
    $save();
    $respond(['ok' => true, 'id' => $id, 'payload' => $payload($db['posts'][$id])]);
    return;
}
if (preg_match('#^/inmuebles/(\d+)(/estado)?$#', $route, $m)) {
    $id = (int) $m[1];
    if (!isset($db['posts'][$id])) {
        // Inmuebles sembrados en la base local: se crean con datos minimos para poder editarlos.
        $db['posts'][$id] = ['id' => $id, 'titulo' => 'Inmueble ' . $id . ' importado', 'descripcion' => 'Descripcion de prueba importada del panel local para editar.',
            'tipo_inmueble' => 10, 'categoria' => 30, 'destinacion' => 50, 'barrio' => 70, 'estrato' => '4', 'direccion' => 'Calle de prueba',
            'precio_venta' => 450000000, 'area_construida' => 90, 'habitaciones' => 2, 'banos' => 2, 'parqueaderos' => 1, 'estado' => 'Disponible'];
    }
    if (!empty($m[2]) && $method === 'POST') {
        $data = $json();
        $db['posts'][$id]['estado'] = ($data['estado'] ?? '') === 'disponible' ? 'Disponible' : 'No disponible';
        $save();
        $respond(['ok' => true, 'id' => $id, 'payload' => $payload($db['posts'][$id])]);
        return;
    }
    if ($method === 'POST') {
        $db['posts'][$id] = $json() + ['id' => $id, 'estado' => $db['posts'][$id]['estado'] ?? 'Disponible'];
        $save();
        $respond(['ok' => true, 'id' => $id, 'payload' => $payload($db['posts'][$id])]);
        return;
    }
    $p = $db['posts'][$id];
    $media = static fn ($mid) => isset($db['media'][$mid]) ? ['id' => (int) $mid, 'url' => $base . '/media/' . $db['media'][$mid]] : null;
    $respond(['ok' => true, 'inmueble' => array_merge($p, [
        'portada' => $media($p['portada_id'] ?? 0),
        'galeria' => array_values(array_filter(array_map($media, $p['galeria_ids'] ?? []))),
    ])]);
    return;
}

$respond(['code' => 'rest_no_route', 'message' => 'Ruta no encontrada'], 404);
