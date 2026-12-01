<?php
/**
 * Plugin Name: Portales Go Sync
 * Description: Sincroniza los inmuebles de WordPress con el panel Portales Go y le permite crear, editar y despublicar inmuebles.
 * Version: 2.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Definir en wp-config.php (no en este archivo):
//   define('PG_MVC_URL', 'https://gocartagenarealestate.com/portales-go/public');
//   define('PG_MVC_SECRET', 'mismo-valor-que-API_SHARED_SECRET-del-panel');
if (!defined('PG_MVC_URL')) {
    define('PG_MVC_URL', 'https://gocartagenarealestate.com/portales-go/public');
}
if (!defined('PG_MVC_SECRET')) {
    define('PG_MVC_SECRET', getenv('PG_MVC_SECRET') ?: '');
}

// IDs de JetEngine usados por los formularios originales.
if (!defined('PG_GLOSSARY_ESTRATO')) define('PG_GLOSSARY_ESTRATO', 43);
if (!defined('PG_GLOSSARY_RAZONES')) define('PG_GLOSSARY_RAZONES', 44);
if (!defined('PG_QUERY_INTERNAS')) define('PG_QUERY_INTERNAS', 26);
if (!defined('PG_QUERY_EXTERNAS')) define('PG_QUERY_EXTERNAS', 27);
if (!defined('PG_RELATION_PROPIETARIO')) define('PG_RELATION_PROPIETARIO', 32);
if (!defined('PG_RELATION_CONSULTOR')) define('PG_RELATION_CONSULTOR', 31);

add_action('jet-form-builder/custom-action/sync_inmueble_cct', 'pg_sync_inmueble_cct', 10, 1);
add_action('jet-form-builder/custom-action/despublicar_inmueble_cct', 'pg_despublicar_inmueble_cct', 10, 1);
add_action('jet-form-builder/custom-action/publicar_inmueble_cct', 'pg_publicar_inmueble_cct', 10, 1);
add_action('admin_post_pg_sync_all_inmuebles', 'pg_sync_all_inmuebles');
add_action('admin_post_nopriv_pg_sync_all_inmuebles', 'pg_sync_all_inmuebles');
add_action('rest_api_init', 'pg_register_panel_routes');

/* =====================================================================
 * Formularios JetFormBuilder -> panel (comportamiento existente)
 * ===================================================================== */

if (!function_exists('pg_sync_inmueble_cct')) {
    function pg_sync_inmueble_cct(array $request): void
    {
        $postId = (int) ($request['inserted_post_id'] ?? $request['id_inmueble'] ?? 0);
        if ($postId <= 0) {
            return;
        }

        $payload = pg_build_inmueble_payload($postId, $request);
        $reference = $payload['reference_id'];
        $isNew = !empty($request['inserted_post_id']) && empty($request['id_inmueble']);
        $method = $isNew ? 'POST' : 'PUT';
        $path = $method === 'POST' ? '/api/inmuebles' : '/api/inmuebles/' . rawurlencode($reference);

        pg_mvc_request($method, $path, $payload);
    }
}

if (!function_exists('pg_despublicar_inmueble_cct')) {
    function pg_despublicar_inmueble_cct(array $request): void
    {
        $postId = (int) ($request['id_inmueble'] ?? 0);
        if ($postId <= 0) {
            return;
        }

        $reference = pg_reference_from_request($request, $postId);
        pg_mvc_request('POST', '/api/inmuebles/' . rawurlencode($reference) . '/despublicar', [
            'reference_id' => $reference,
            'id_inmueble' => $postId,
            'estado' => 'No disponible',
            'publicar_proppit' => 'No',
            'publicar_fincaraiz' => 'No',
            'razon_despublicacion' => $request['razon-despublicacion'] ?? null,
        ]);
    }
}

if (!function_exists('pg_publicar_inmueble_cct')) {
    function pg_publicar_inmueble_cct(array $request): void
    {
        $postId = (int) ($request['id_inmueble'] ?? 0);
        if ($postId <= 0) {
            return;
        }

        pg_mark_available($postId);
        $reference = pg_reference_from_request($request, $postId);
        $payload = pg_build_inmueble_payload($postId, $request);
        $payload['reference_id'] = $reference;

        pg_mvc_request('POST', '/api/inmuebles/' . rawurlencode($reference) . '/publicar', $payload);
    }
}

if (!function_exists('pg_mark_available')) {
    function pg_mark_available(int $postId): void
    {
        // Deja WordPress consistente para que sincronizaciones posteriores no lo reviertan.
        update_post_meta($postId, 'estado', 'Disponible');
        update_post_meta($postId, 'publicar_proppit', 'Si');
        update_post_meta($postId, 'publicar_fincaraiz', 'Si');
        delete_post_meta($postId, 'razon-despublicacion');
    }
}

/* =====================================================================
 * API REST para el panel: /wp-json/portales-go/v1/...
 * Autenticacion servidor a servidor con el header X-Api-Key = PG_MVC_SECRET.
 * ===================================================================== */

if (!function_exists('pg_register_panel_routes')) {
    function pg_register_panel_routes(): void
    {
        $namespace = 'portales-go/v1';
        $auth = 'pg_panel_authorized';

        register_rest_route($namespace, '/opciones', ['methods' => 'GET', 'callback' => 'pg_api_options', 'permission_callback' => $auth]);
        register_rest_route($namespace, '/inmuebles', ['methods' => 'POST', 'callback' => 'pg_api_create_property', 'permission_callback' => $auth]);
        register_rest_route($namespace, '/inmuebles/(?P<id>\d+)', [
            ['methods' => 'GET', 'callback' => 'pg_api_get_property', 'permission_callback' => $auth],
            ['methods' => 'POST', 'callback' => 'pg_api_update_property', 'permission_callback' => $auth],
        ]);
        register_rest_route($namespace, '/inmuebles/(?P<id>\d+)/estado', ['methods' => 'POST', 'callback' => 'pg_api_set_state', 'permission_callback' => $auth]);
        register_rest_route($namespace, '/media', ['methods' => 'POST', 'callback' => 'pg_api_upload_media', 'permission_callback' => $auth]);
        register_rest_route($namespace, '/(?P<type>propietarios|consultores)', ['methods' => 'POST', 'callback' => 'pg_api_create_contact', 'permission_callback' => $auth]);
    }
}

if (!function_exists('pg_panel_authorized')) {
    function pg_panel_authorized(WP_REST_Request $request): bool
    {
        $secret = (string) PG_MVC_SECRET;
        $given = (string) $request->get_header('x-api-key');
        return strlen($secret) >= 20 && $given !== '' && hash_equals($secret, $given);
    }
}

if (!function_exists('pg_api_options')) {
    function pg_api_options(): WP_REST_Response
    {
        return rest_ensure_response([
            'ok' => true,
            'tipos' => pg_terms_options('tipo-inmueble'),
            'categorias' => pg_terms_options('categoria'),
            'destinaciones' => pg_terms_options('destinacion'),
            'barrios' => pg_terms_options('barrio'),
            'estratos' => pg_glossary_options(PG_GLOSSARY_ESTRATO, ['1', '2', '3', '4', '5', '6']),
            'razones' => pg_glossary_options(PG_GLOSSARY_RAZONES, ['Vendido', 'Arrendado', 'Retirado por el propietario', 'Otro']),
            'internas' => pg_query_options(PG_QUERY_INTERNAS, 'caracteristicas_internas'),
            'externas' => pg_query_options(PG_QUERY_EXTERNAS, 'caracteristicas_externas'),
            'propietarios' => pg_cct_contacts('propietarios'),
            'consultores' => pg_cct_contacts('consultores'),
        ]);
    }
}

if (!function_exists('pg_api_get_property')) {
    function pg_api_get_property(WP_REST_Request $request)
    {
        $postId = (int) $request['id'];
        $post = get_post($postId);
        if (!$post || $post->post_type !== 'inmuebles') {
            return new WP_Error('pg_not_found', 'Inmueble no encontrado en WordPress.', ['status' => 404]);
        }

        $meta = static fn (string $key) => get_post_meta($postId, $key, true);
        $termId = static function (string $taxonomy) use ($postId) {
            $terms = get_the_terms($postId, $taxonomy);
            return $terms && !is_wp_error($terms) ? (int) $terms[0]->term_id : '';
        };
        $thumbId = (int) get_post_thumbnail_id($postId);
        $gallery = [];
        foreach (pg_list_value($meta('galeria')) as $item) {
            $id = is_numeric($item) ? (int) $item : (int) attachment_url_to_postid($item);
            $url = $id ? wp_get_attachment_image_url($id, 'medium') : null;
            if ($id && $url) {
                $gallery[] = ['id' => $id, 'url' => $url];
            }
        }

        return rest_ensure_response(['ok' => true, 'inmueble' => [
            'id' => $postId,
            'titulo' => $post->post_title,
            'texto_corto' => $post->post_excerpt,
            'descripcion' => wp_strip_all_tags($post->post_content),
            'tipo_inmueble' => $termId('tipo-inmueble'),
            'categoria' => $termId('categoria'),
            'destinacion' => $termId('destinacion'),
            'barrio' => $termId('barrio'),
            'direccion' => $meta('direccion'),
            'referencia_catastral' => $meta('referencia_catrastral'),
            'ano_construccion' => $meta('ano_construccion'),
            'precio_venta' => $meta('precio_venta'),
            'precio_arriendo' => $meta('precio_arriendo'),
            'precio_iva' => $meta('precio_iva'),
            'precio_admin' => $meta('precio_admin'),
            'area_construida' => $meta('area_construida'),
            'area_privada' => $meta('area_privada'),
            'area_terreno' => $meta('area_terreno'),
            'habitaciones' => $meta('habitaciones'),
            'banos' => $meta('banos'),
            'pisos' => $meta('pisos'),
            'parqueaderos' => $meta('parqueaderos'),
            'depositos' => $meta('depositos'),
            'estrato' => $meta('estrato'),
            'internas' => pg_list_value($meta('caracteristicas_internas')),
            'externas' => pg_list_value($meta('caracteristicas_externas')),
            'id_propietario' => $meta('id_propietario'),
            'fue_captado' => $meta('tiene_consultor') ?: 'No',
            'id_consultor' => $meta('id_consultor'),
            'estado' => $meta('estado') ?: 'Disponible',
            'portada' => $thumbId ? ['id' => $thumbId, 'url' => wp_get_attachment_image_url($thumbId, 'medium')] : null,
            'galeria' => $gallery,
        ]]);
    }
}

if (!function_exists('pg_api_create_property')) {
    function pg_api_create_property(WP_REST_Request $request)
    {
        $data = (array) $request->get_json_params();
        $postId = wp_insert_post([
            'post_type' => 'inmuebles',
            'post_status' => 'publish',
            'post_title' => sanitize_text_field($data['titulo'] ?? ''),
            'post_excerpt' => sanitize_textarea_field($data['texto_corto'] ?? ''),
            'post_content' => sanitize_textarea_field($data['descripcion'] ?? ''),
        ], true);
        if (is_wp_error($postId)) {
            return new WP_Error('pg_insert_failed', $postId->get_error_message(), ['status' => 500]);
        }

        // Valores por defecto del formulario "Anadir inmueble".
        update_post_meta($postId, 'estado', 'Disponible');
        update_post_meta($postId, 'esta_redes', 'No');
        update_post_meta($postId, 'esta_portal', 'No');
        pg_save_property_fields((int) $postId, $data);

        return rest_ensure_response(['ok' => true, 'id' => (int) $postId, 'payload' => pg_build_inmueble_payload((int) $postId, [])]);
    }
}

if (!function_exists('pg_api_update_property')) {
    function pg_api_update_property(WP_REST_Request $request)
    {
        $postId = (int) $request['id'];
        $post = get_post($postId);
        if (!$post || $post->post_type !== 'inmuebles') {
            return new WP_Error('pg_not_found', 'Inmueble no encontrado en WordPress.', ['status' => 404]);
        }

        $data = (array) $request->get_json_params();
        $result = wp_update_post([
            'ID' => $postId,
            'post_title' => sanitize_text_field($data['titulo'] ?? $post->post_title),
            'post_excerpt' => sanitize_textarea_field($data['texto_corto'] ?? $post->post_excerpt),
            'post_content' => sanitize_textarea_field($data['descripcion'] ?? $post->post_content),
        ], true);
        if (is_wp_error($result)) {
            return new WP_Error('pg_update_failed', $result->get_error_message(), ['status' => 500]);
        }
        pg_save_property_fields($postId, $data);

        return rest_ensure_response(['ok' => true, 'id' => $postId, 'payload' => pg_build_inmueble_payload($postId, [])]);
    }
}

if (!function_exists('pg_save_property_fields')) {
    function pg_save_property_fields(int $postId, array $data): void
    {
        foreach (['tipo_inmueble' => 'tipo-inmueble', 'categoria' => 'categoria', 'destinacion' => 'destinacion', 'barrio' => 'barrio'] as $field => $taxonomy) {
            if (!empty($data[$field])) {
                wp_set_object_terms($postId, [(int) $data[$field]], $taxonomy, false);
            }
        }

        $numeric = ['precio_venta', 'precio_arriendo', 'precio_iva', 'precio_admin', 'area_construida', 'area_privada',
            'area_terreno', 'habitaciones', 'banos', 'pisos', 'parqueaderos', 'depositos', 'ano_construccion'];
        foreach ($numeric as $field) {
            if (array_key_exists($field, $data)) {
                $value = $data[$field];
                update_post_meta($postId, $field, ($value === null || $value === '') ? '' : (string) (0 + $value));
            }
        }
        if (!empty($data['ano_construccion'])) {
            update_post_meta($postId, 'edad_inmueble', max(0, (int) date('Y') - (int) $data['ano_construccion']));
        }
        foreach (['direccion' => 'direccion', 'estrato' => 'estrato', 'referencia_catastral' => 'referencia_catrastral'] as $field => $metaKey) {
            if (array_key_exists($field, $data)) {
                update_post_meta($postId, $metaKey, sanitize_text_field((string) $data[$field]));
            }
        }
        foreach (['internas' => 'caracteristicas_internas', 'externas' => 'caracteristicas_externas'] as $field => $metaKey) {
            if (array_key_exists($field, $data)) {
                update_post_meta($postId, $metaKey, array_values(array_map('sanitize_text_field', (array) $data[$field])));
            }
        }

        if (!empty($data['portada_id']) && get_post((int) $data['portada_id'])) {
            set_post_thumbnail($postId, (int) $data['portada_id']);
        }
        if (array_key_exists('galeria_ids', $data)) {
            $ids = array_values(array_filter(array_map('intval', (array) $data['galeria_ids'])));
            update_post_meta($postId, 'galeria', implode(',', $ids));
        }

        pg_save_contact_fields($postId, 'propietario', (int) ($data['id_propietario'] ?? 0), PG_RELATION_PROPIETARIO);
        $captado = ($data['fue_captado'] ?? 'No') === 'Si' ? 'Si' : 'No';
        update_post_meta($postId, 'tiene_consultor', $captado);
        pg_save_contact_fields($postId, 'consultor', $captado === 'Si' ? (int) ($data['id_consultor'] ?? 0) : 0, PG_RELATION_CONSULTOR);
    }
}

if (!function_exists('pg_save_contact_fields')) {
    function pg_save_contact_fields(int $postId, string $role, int $contactId, int $relationId): void
    {
        $table = $role === 'propietario' ? 'propietarios' : 'consultores';
        $contact = $contactId > 0 ? pg_cct_contact($table, $contactId) : null;

        update_post_meta($postId, 'id_' . $role, $contact ? $contactId : '');
        update_post_meta($postId, 'nombre_' . $role, $contact['nombre'] ?? '');
        update_post_meta($postId, 'celular_' . $role, $contact['celular'] ?? '');
        update_post_meta($postId, 'correo_' . $role, $contact['correo'] ?? '');

        if (!function_exists('jet_engine') || !isset(jet_engine()->relations)) {
            return;
        }
        $relation = jet_engine()->relations->get_active_relations($relationId);
        if (!$relation) {
            return;
        }
        // Un inmueble tiene un solo propietario/consultor: se reemplaza la relacion anterior.
        if (method_exists($relation, 'delete_rows')) {
            $relation->delete_rows(false, $postId);
        }
        if ($contact && method_exists($relation, 'update')) {
            $relation->update($contactId, $postId);
        }
    }
}

if (!function_exists('pg_api_set_state')) {
    function pg_api_set_state(WP_REST_Request $request)
    {
        $postId = (int) $request['id'];
        $post = get_post($postId);
        if (!$post || $post->post_type !== 'inmuebles') {
            return new WP_Error('pg_not_found', 'Inmueble no encontrado en WordPress.', ['status' => 404]);
        }
        $data = (array) $request->get_json_params();
        if (($data['estado'] ?? '') === 'disponible') {
            pg_mark_available($postId);
        } else {
            update_post_meta($postId, 'estado', 'No disponible');
            update_post_meta($postId, 'razon-despublicacion', sanitize_text_field((string) ($data['razon'] ?? '')));
        }

        return rest_ensure_response(['ok' => true, 'id' => $postId, 'payload' => pg_build_inmueble_payload($postId, [])]);
    }
}

if (!function_exists('pg_api_upload_media')) {
    function pg_api_upload_media(WP_REST_Request $request)
    {
        $files = $request->get_file_params();
        if (empty($files['file'])) {
            return new WP_Error('pg_no_file', 'No se recibio ninguna imagen.', ['status' => 400]);
        }
        $file = $files['file'];
        if ((int) $file['size'] > 3 * 1024 * 1024) {
            return new WP_Error('pg_file_size', 'La imagen supera 3 MB.', ['status' => 400]);
        }
        $check = wp_check_filetype_and_ext($file['tmp_name'], $file['name']);
        if (!in_array($check['type'] ?? '', ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            return new WP_Error('pg_file_type', 'Solo se permiten imagenes JPG, PNG, WEBP o GIF.', ['status' => 400]);
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $_FILES['pg_upload'] = $file;
        $attachmentId = media_handle_upload('pg_upload', 0, [], ['test_form' => false]);
        if (is_wp_error($attachmentId)) {
            return new WP_Error('pg_upload_failed', $attachmentId->get_error_message(), ['status' => 500]);
        }

        return rest_ensure_response([
            'ok' => true,
            'id' => (int) $attachmentId,
            'url' => wp_get_attachment_image_url($attachmentId, 'medium') ?: wp_get_attachment_url($attachmentId),
        ]);
    }
}

if (!function_exists('pg_api_create_contact')) {
    function pg_api_create_contact(WP_REST_Request $request)
    {
        global $wpdb;
        $type = $request['type'] === 'consultores' ? 'consultores' : 'propietarios';
        $data = (array) $request->get_json_params();
        $item = [
            'nombre' => sanitize_text_field($data['nombre'] ?? ''),
            'correo' => sanitize_email($data['correo'] ?? ''),
            'celular' => sanitize_text_field($data['celular'] ?? ''),
        ];
        if ($item['nombre'] === '') {
            return new WP_Error('pg_contact_name', 'El nombre es obligatorio.', ['status' => 400]);
        }

        $id = 0;
        // Preferir la API de JetEngine (dispara sus hooks); si no existe, insertar en la tabla CCT.
        if (class_exists('\Jet_Engine\Modules\Custom_Content_Types\Module')) {
            $contentType = \Jet_Engine\Modules\Custom_Content_Types\Module::instance()->manager->get_content_types($type);
            if ($contentType) {
                $id = (int) $contentType->get_item_handler()->update_item($item + ['cct_status' => 'publish']);
            }
        }
        if ($id <= 0) {
            $now = current_time('mysql');
            $wpdb->insert($wpdb->prefix . 'jet_cct_' . $type, $item + [
                'cct_status' => 'publish', 'cct_author_id' => 0, 'cct_created' => $now, 'cct_modified' => $now,
            ]);
            $id = (int) $wpdb->insert_id;
        }
        if ($id <= 0) {
            return new WP_Error('pg_contact_failed', 'No se pudo guardar el contacto.', ['status' => 500]);
        }

        return rest_ensure_response(['ok' => true, 'id' => $id]);
    }
}

if (!function_exists('pg_terms_options')) {
    function pg_terms_options(string $taxonomy): array
    {
        $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'orderby' => 'name']);
        if (is_wp_error($terms)) {
            return [];
        }
        return array_map(static fn ($term) => ['id' => (int) $term->term_id, 'name' => html_entity_decode($term->name)], $terms);
    }
}

if (!function_exists('pg_glossary_options')) {
    function pg_glossary_options(int $glossaryId, array $fallback): array
    {
        $fields = [];
        if (function_exists('jet_engine') && isset(jet_engine()->glossaries)) {
            $glossaries = jet_engine()->glossaries;
            if (isset($glossaries->data) && method_exists($glossaries->data, 'get_item_for_edit')) {
                $glossary = $glossaries->data->get_item_for_edit($glossaryId);
                $fields = is_array($glossary['fields'] ?? null) ? $glossary['fields'] : [];
            }
        }
        $options = [];
        foreach ($fields as $field) {
            if (isset($field['value'])) {
                $options[] = ['value' => (string) $field['value'], 'label' => (string) ($field['label'] ?? $field['value'])];
            }
        }
        if ($options === []) {
            foreach ($fallback as $value) {
                $options[] = ['value' => (string) $value, 'label' => (string) $value];
            }
        }
        return $options;
    }
}

if (!function_exists('pg_query_options')) {
    /** Opciones de caracteristicas: Query Builder de JetEngine o, si no esta, los valores ya usados. */
    function pg_query_options(int $queryId, string $metaKey): array
    {
        $options = [];
        if (class_exists('\Jet_Engine\Query_Builder\Manager')) {
            $query = \Jet_Engine\Query_Builder\Manager::instance()->get_query_by_id($queryId);
            if ($query) {
                foreach ((array) $query->get_items() as $item) {
                    $item = (array) $item;
                    $value = (string) ($item['valor'] ?? '');
                    if ($value !== '') {
                        $options[$value] = ['value' => $value, 'label' => (string) ($item['label'] ?? $value)];
                    }
                }
            }
        }
        if ($options === []) {
            global $wpdb;
            $rows = $wpdb->get_col($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 2000", $metaKey));
            foreach ($rows as $row) {
                foreach (pg_list_value(maybe_unserialize($row)) as $value) {
                    $options[$value] = ['value' => $value, 'label' => $value];
                }
            }
            ksort($options);
        }
        return array_values($options);
    }
}

if (!function_exists('pg_cct_contacts')) {
    function pg_cct_contacts(string $type): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'jet_cct_' . $type;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return [];
        }
        $rows = $wpdb->get_results("SELECT _ID, nombre, celular, correo FROM {$table} WHERE cct_status = 'publish' ORDER BY nombre", ARRAY_A);
        return array_map(static fn ($row) => [
            'id' => (int) $row['_ID'], 'nombre' => (string) $row['nombre'],
            'celular' => (string) $row['celular'], 'correo' => (string) $row['correo'],
        ], $rows ?: []);
    }
}

if (!function_exists('pg_cct_contact')) {
    function pg_cct_contact(string $type, int $id): ?array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'jet_cct_' . $type;
        $row = $wpdb->get_row($wpdb->prepare("SELECT nombre, celular, correo FROM {$table} WHERE _ID = %d", $id), ARRAY_A);
        return is_array($row) ? $row : null;
    }
}

/* =====================================================================
 * Construccion del payload que recibe el panel
 * ===================================================================== */

if (!function_exists('pg_build_inmueble_payload')) {
    function pg_build_inmueble_payload(int $postId, array $request): array
    {
        $post = get_post($postId);
        $meta = function (string $key, $default = null) use ($postId, $request) {
            $value = get_post_meta($postId, $key, true);
            if ($value !== '' && $value !== null && $value !== false) {
                return $value;
            }
            return $request[$key] ?? $default;
        };

        $barrio = pg_term_name($request['barrio'] ?? null, 'barrio', $postId);
        $barrioData = pg_barrio_catalog_data($barrio);
        $estado = $meta('estado', 'Disponible');
        $publish = pg_publish_value($meta('publicar_proppit', 'Si'), $estado);

        return [
            'wp_post_id' => $postId,
            'id_inmueble' => $postId,
            'reference_id' => (string) $postId,
            'titulo' => $request['titulo'] ?? ($post ? $post->post_title : ''),
            'texto_corto' => $request['texto-corto'] ?? ($post ? $post->post_excerpt : ''),
            'descripcion' => $request['descripcion'] ?? ($post ? $post->post_content : ''),
            'tipo_inmueble' => pg_term_name($request['tipo_inmueble'] ?? null, 'tipo-inmueble', $postId),
            'categoria' => pg_term_name($request['categoria'] ?? null, 'categoria', $postId),
            'destinacion' => pg_term_name($request['destinacion'] ?? null, 'destinacion', $postId),
            'estado' => $estado,
            'precio_venta' => $meta('precio_venta'),
            'precio_arriendo' => $meta('precio_arriendo'),
            'precio_iva' => $meta('precio_iva'),
            'precio_admin' => $meta('precio_admin', $request['precio_administracion'] ?? null),
            'area_construida' => $meta('area_construida'),
            'area_privada' => $meta('area_privada'),
            'area_terreno' => $meta('area_terreno'),
            'habitaciones' => $meta('habitaciones', 0),
            'banos' => $meta('banos', 0),
            'pisos' => $meta('pisos'),
            'estrato' => $meta('estrato'),
            'parqueaderos' => $meta('parqueaderos', 0),
            'depositos' => $meta('depositos', 0),
            'ano_construccion' => $meta('ano_construccion'),
            'edad_inmueble' => $meta('edad_inmueble'),
            'direccion' => $meta('direccion'),
            'barrio' => $barrio,
            'ciudad' => $meta('ciudad', $barrioData['ciudad'] ?? 'Cartagena'),
            'departamento' => $meta('departamento', $barrioData['departamento'] ?? 'Bolivar'),
            'pais' => $meta('pais', 'CO'),
            'codigo_postal' => $meta('codigo_postal', $barrioData['codigo_postal'] ?? null),
            'latitud' => $meta('latitud', $barrioData['latitud'] ?? null),
            'longitud' => $meta('longitud', $barrioData['longitud'] ?? null),
            'visibilidad_proppit' => $meta('visibilidad_proppit', 'approximate'),
            'publicar_proppit' => $publish,
            'publicar_fincaraiz' => pg_publish_value($meta('publicar_fincaraiz', $publish), $estado),
            'isBoosted' => $meta('isBoosted', $meta('is_boosted', 'Si')),
            'isExclusive' => $meta('isExclusive', $meta('is_exclusive', $request['exclusivo'] ?? 'No')),
            'nombre_propietario' => $meta('nombre_propietario'),
            'celular_propietario' => $meta('celular_propietario'),
            'correo_propietario' => $meta('correo_propietario'),
            'nombre_consultor' => $meta('nombre_consultor'),
            'celular_consultor' => $meta('celular_consultor'),
            'correo_consultor' => $meta('correo_consultor'),
            'internas' => pg_list_value($meta('caracteristicas_internas', $request['internas'] ?? [])),
            'externas' => pg_list_value($meta('caracteristicas_externas', $request['externas'] ?? [])),
            'servicios' => pg_list_value($meta('caracteristicas_servicios', $meta('servicios', $request['servicios'] ?? $request['instalaciones'] ?? []))),
            'instalaciones' => pg_list_value($meta('caracteristicas_instalaciones', $meta('instalaciones', $request['instalaciones'] ?? $request['amenities'] ?? []))),
            'cerca_de' => pg_list_value($meta('caracteristicas_cerca_de', $meta('cerca_de', $request['cerca'] ?? $request['nearbyLocations'] ?? []))),
            'portada_url' => pg_attachment_url($meta('_thumbnail_id', $request['portada'] ?? null)),
            'galeria_urls' => pg_attachment_urls($meta('galeria', $request['galeria'] ?? [])),
            'planos_urls' => pg_attachment_urls($meta('planos', $request['planos'] ?? [])),
            'tour_url' => $meta('virtual-tour', $meta('virtual_tour', $request['virtual-tour'] ?? null)),
        ];
    }
}

if (!function_exists('pg_sync_all_inmuebles')) {
    function pg_sync_all_inmuebles(): void
    {
        if (!pg_bulk_sync_allowed()) {
            status_header(403);
            wp_send_json(['ok' => false, 'error' => 'No autorizado'], 403);
        }

        $limit = max(1, min(50, (int) ($_GET['limit'] ?? 20)));
        $offset = max(0, (int) ($_GET['offset'] ?? 0));
        $dryRun = isset($_GET['dry_run']) && (string) $_GET['dry_run'] === '1';

        $query = new WP_Query([
            'post_type' => 'inmuebles',
            'post_status' => ['publish', 'pending', 'draft', 'private'],
            'posts_per_page' => $limit,
            'offset' => $offset,
            'orderby' => 'ID',
            'order' => 'ASC',
            'fields' => 'ids',
            'no_found_rows' => false,
        ]);

        $results = [];
        foreach ($query->posts as $postId) {
            $postId = (int) $postId;
            $payload = pg_build_inmueble_payload($postId, ['id_inmueble' => $postId]);
            $reference = $payload['reference_id'];

            if ($dryRun) {
                $results[] = [
                    'id' => $postId,
                    'reference_id' => $reference,
                    'estado' => $payload['estado'] ?? null,
                    'publicar_proppit' => $payload['publicar_proppit'] ?? null,
                    'publicar_fincaraiz' => $payload['publicar_fincaraiz'] ?? null,
                    'galeria' => count($payload['galeria_urls'] ?? []),
                ];
                continue;
            }

            $response = pg_mvc_request('PUT', '/api/inmuebles/' . rawurlencode($reference), $payload);
            $results[] = [
                'id' => $postId,
                'reference_id' => $reference,
                'ok' => !is_wp_error($response) && (int) wp_remote_retrieve_response_code($response) < 400,
                'status' => is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response),
                'error' => is_wp_error($response) ? $response->get_error_message() : null,
            ];
        }

        $processed = count($query->posts);
        $total = (int) $query->found_posts;
        $nextOffset = $offset + $processed;

        wp_send_json([
            'ok' => true,
            'dry_run' => $dryRun,
            'limit' => $limit,
            'offset' => $offset,
            'processed' => $processed,
            'total' => $total,
            'next_offset' => $nextOffset < $total ? $nextOffset : null,
            'done' => $nextOffset >= $total,
            'results' => $results,
        ]);
    }
}

if (!function_exists('pg_reference_from_request')) {
    function pg_reference_from_request(array $request, int $postId): string
    {
        $reference = pg_clean_reference_id($request['codigo_completo'] ?? '');
        if ($reference === '0') {
            $reference = pg_clean_reference_id($request['reference_id'] ?? '');
        }
        if ($reference === '0') {
            $reference = (string) $postId;
        }
        return $reference;
    }
}

if (!function_exists('pg_bulk_sync_allowed')) {
    function pg_bulk_sync_allowed(): bool
    {
        if (is_user_logged_in() && current_user_can('manage_options')) {
            return true;
        }

        $secret = (string) ($_GET['secret'] ?? '');
        return $secret !== '' && (string) PG_MVC_SECRET !== '' && hash_equals((string) PG_MVC_SECRET, $secret);
    }
}

if (!function_exists('pg_clean_reference_id')) {
    function pg_clean_reference_id($value): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';
        $value = preg_replace('/^INM-/i', '', $value);
        return $value !== '' ? $value : '0';
    }
}

if (!function_exists('pg_mvc_request')) {
    function pg_mvc_request(string $method, string $path, array $payload)
    {
        if ((string) PG_MVC_SECRET === '') {
            return new WP_Error('pg_no_secret', 'Define PG_MVC_SECRET en wp-config.php.');
        }
        return wp_remote_request(rtrim((string) PG_MVC_URL, '/') . $path, [
            'method' => $method,
            'timeout' => 30,
            'headers' => [
                'Content-Type' => 'application/json',
                'X-Api-Key' => (string) PG_MVC_SECRET,
            ],
            'body' => wp_json_encode($payload),
        ]);
    }
}

if (!function_exists('pg_publish_value')) {
    function pg_publish_value($value, $estado = null): string
    {
        $estado = strtolower(trim((string) $estado));
        if (in_array($estado, ['0', 'no disponible', 'no_disponible', 'deleted'], true)) {
            return 'No';
        }

        $value = strtolower(trim((string) $value));
        if (in_array($value, ['0', 'no', 'false', 'off', 'no disponible', 'no_disponible'], true)) {
            return 'No';
        }
        return 'Si';
    }
}

if (!function_exists('pg_term_name')) {
    function pg_term_name($value, string $taxonomy, int $postId): ?string
    {
        if ($value && is_numeric($value)) {
            $term = get_term((int) $value, $taxonomy);
            return $term && !is_wp_error($term) ? $term->name : null;
        }

        $terms = get_the_terms($postId, $taxonomy);
        if ($terms && !is_wp_error($terms)) {
            return $terms[0]->name;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }
}

if (!function_exists('pg_barrio_catalog_data')) {
    function pg_barrio_catalog_data(?string $barrio): ?array
    {
        if (!$barrio) {
            return null;
        }

        global $wpdb;
        $norm = pg_normalize_barrio($barrio);
        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT barrio_nombre, ciudad, departamento, pais, codigo_postal, latitud, longitud, fincaraiz_location_id
                 FROM app_barrios_catalog
                 WHERE barrio_norm = %s AND activo = 1
                 LIMIT 1',
                $norm
            ),
            ARRAY_A
        );

        return is_array($row) ? $row : null;
    }
}

if (!function_exists('pg_normalize_barrio')) {
    function pg_normalize_barrio(string $value): string
    {
        if (function_exists('remove_accents')) {
            $value = remove_accents($value);
        }

        $value = strtolower(trim($value));
        $value = preg_replace('/\s+/', ' ', $value);

        return [
            'morros' => 'morros',
            'barcelona' => 'barcelona',
            'chambacu' => 'chambacu',
            'chambacú' => 'chambacu',
            'anillo vial' => 'anillovial',
            'anillo vial cartagena' => 'anillovial',
        ][$value] ?? $value;
    }
}

if (!function_exists('pg_attachment_url')) {
    function pg_attachment_url($value): ?string
    {
        $items = pg_list_value($value);
        $first = $items[0] ?? null;
        if (!$first) {
            return null;
        }
        if (filter_var($first, FILTER_VALIDATE_URL)) {
            return $first;
        }
        $url = wp_get_attachment_url((int) $first);
        return $url ?: null;
    }
}

if (!function_exists('pg_attachment_urls')) {
    function pg_attachment_urls($value): array
    {
        $urls = [];
        foreach (pg_list_value($value) as $item) {
            if (filter_var($item, FILTER_VALIDATE_URL)) {
                $urls[] = $item;
                continue;
            }
            $url = wp_get_attachment_url((int) $item);
            if ($url) {
                $urls[] = $url;
            }
        }

        return $urls;
    }
}

if (!function_exists('pg_list_value')) {
    function pg_list_value($value): array
    {
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return [];
            }
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                return pg_list_value($decoded);
            }
            $unserialized = @unserialize($trimmed, ['allowed_classes' => false]);
            if (is_array($unserialized)) {
                return pg_list_value($unserialized);
            }
            if (strpos($trimmed, ',') !== false) {
                return array_values(array_filter(array_map('trim', explode(',', $trimmed))));
            }
        }
        if (is_array($value)) {
            $items = [];
            foreach ($value as $item) {
                if (is_array($item)) {
                    $items = array_merge($items, pg_list_value($item));
                    continue;
                }
                if (is_scalar($item) && trim((string) $item) !== '') {
                    $items[] = trim((string) $item);
                }
            }
            return array_values(array_unique($items));
        }
        return is_scalar($value) && trim((string) $value) !== '' ? [trim((string) $value)] : [];
    }
}
