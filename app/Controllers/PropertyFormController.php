<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Core\Url;
use App\Models\InmuebleRepository;
use App\Services\WordpressClient;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Crear, editar, despublicar y republicar inmuebles desde el panel.
 * Todo se guarda en WordPress (fuente de la web) y luego se refleja aqui.
 */
final class PropertyFormController extends BaseController
{
    private const MAX_GALLERY = 20;
    private const MAX_IMAGE_BYTES = 3 * 1024 * 1024;
    private const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    public function create(): void
    {
        if (!$this->requireLogin()) return;
        $this->renderForm(null, $this->defaults(), null);
    }

    public function edit(string $id): void
    {
        if (!$this->requireLogin()) return;
        $local = (new InmuebleRepository())->findFull((int) $id);
        if (!$local) {
            http_response_code(404);
            $this->page('panel/error-inline', 'inmuebles', 'Inmueble no encontrado', ['message' => 'Inmueble no encontrado.']);
            return;
        }
        $postId = (int) ($local['wp_post_id'] ?: $local['reference_id']);
        $values = $this->defaults();
        $error = null;
        try {
            $values = array_merge($values, (new WordpressClient())->property($postId)['inmueble'] ?? []);
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
        $this->renderForm($local, $values, $error);
    }

    public function store(): void
    {
        if (!$this->requireLogin() || !$this->requirePost()) return;
        $this->save(null);
    }

    public function update(string $id): void
    {
        if (!$this->requireLogin() || !$this->requirePost()) return;
        $local = (new InmuebleRepository())->findFull((int) $id);
        if (!$local) {
            Response::json(['ok' => false, 'message' => 'Inmueble no encontrado.'], 404);
            return;
        }
        $this->save($local);
    }

    /** Despublicar (no disponible, con razon) o volver a publicar en la web y portales. */
    public function availability(string $id): void
    {
        if (!$this->requireLogin() || !$this->requirePost()) return;
        $repository = new InmuebleRepository();
        $local = $repository->findFull((int) $id);
        if (!$local) {
            Response::json(['ok' => false, 'type' => 'error', 'message' => 'Inmueble no encontrado.'], 404);
            return;
        }
        $available = ($_POST['estado'] ?? '') === 'disponible';
        $reason = trim((string) ($_POST['razon'] ?? ''));
        try {
            if (!$available && $reason === '') {
                throw new InvalidArgumentException('Elige la razon de la despublicacion.');
            }
            $postId = (int) ($local['wp_post_id'] ?: $local['reference_id']);
            $result = (new WordpressClient())->setAvailability($postId, $available, $reason ?: null);
            if ($available) {
                $repository->upsertFromPayload($this->payloadFrom($result, $local));
            } else {
                $repository->markForDelete((string) $local['reference_id'], $reason);
            }
            $message = $available
                ? 'Inmueble publicado de nuevo en la web. Los portales se actualizaran en el siguiente ciclo.'
                : 'Inmueble despublicado de la web. Se retirara de los portales en el siguiente ciclo.';
            Response::json(['ok' => true, 'type' => 'success', 'message' => $message, 'reload' => true]);
        } catch (Throwable $e) {
            Response::json(['ok' => false, 'type' => 'error', 'message' => $e->getMessage()], 422);
        }
    }

    /** Sube una foto a WordPress apenas se elige, para no enviar 60 MB en un solo formulario. */
    public function media(): void
    {
        if (!$this->requireLogin() || !$this->requirePost()) return;
        try {
            $files = $this->uploadedFiles('file');
            if (count($files) !== 1) {
                throw new InvalidArgumentException('Envia una foto a la vez.');
            }
            $result = $this->upload(new WordpressClient(), $files[0]);
            Response::json(['ok' => true, 'id' => (int) $result['id'], 'url' => (string) ($result['url'] ?? '')]);
        } catch (InvalidArgumentException $e) {
            Response::json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            Response::json(['ok' => false, 'message' => 'No se pudo subir la foto: ' . $e->getMessage()], 502);
        }
    }

    /** Crea un propietario o consultor en WordPress sin salir del formulario. */
    public function contact(string $type): void
    {
        if (!$this->requireLogin() || !$this->requirePost()) return;
        try {
            $data = [
                'nombre' => trim((string) ($_POST['nombre'] ?? '')),
                'correo' => trim((string) ($_POST['correo'] ?? '')),
                'celular' => trim((string) ($_POST['celular'] ?? '')),
            ];
            if ($data['nombre'] === '') {
                throw new InvalidArgumentException('Escribe el nombre.');
            }
            if ($data['correo'] !== '' && !filter_var($data['correo'], FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('El correo no es valido.');
            }
            $result = (new WordpressClient())->createContact($type, $data);
            Response::json(['ok' => true, 'contact' => ['id' => (int) ($result['id'] ?? 0)] + $data]);
        } catch (Throwable $e) {
            Response::json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    private function save(?array $local): void
    {
        try {
            $data = $this->validated($_POST);
            $client = new WordpressClient();

            $data['portada_id'] = (int) ($_POST['portada_id'] ?? 0) ?: null;
            if ($upload = $this->uploadedFiles('portada_file')) {
                $data['portada_id'] = $this->upload($client, $upload[0])['id'];
            }
            if (!$data['portada_id']) {
                throw new InvalidArgumentException('Agrega una foto de portada.');
            }

            $gallery = array_values(array_filter(array_map('intval', (array) ($_POST['galeria_ids'] ?? []))));
            $newImages = $this->uploadedFiles('galeria_files');
            if (count($gallery) + count($newImages) > self::MAX_GALLERY) {
                throw new InvalidArgumentException('La galeria admite maximo ' . self::MAX_GALLERY . ' fotos.');
            }
            foreach ($newImages as $file) {
                $gallery[] = $this->upload($client, $file)['id'];
            }
            $data['galeria_ids'] = $gallery;

            if ($local) {
                $postId = (int) ($local['wp_post_id'] ?: $local['reference_id']);
                $result = $client->updateProperty($postId, $data);
            } else {
                $result = $client->createProperty($data);
            }

            $id = (new InmuebleRepository())->upsertFromPayload($this->payloadFrom($result, $local));
            $this->flash('success', $local ? 'Inmueble actualizado en la web. Los portales se actualizaran en el siguiente ciclo.' : 'Inmueble creado en la web y en el panel.');
            Response::json(['ok' => true, 'type' => 'success', 'redirect' => Url::to('/panel/inmuebles/' . $id)]);
        } catch (InvalidArgumentException $e) {
            Response::json(['ok' => false, 'type' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            Response::json(['ok' => false, 'type' => 'error', 'message' => 'No se pudo guardar: ' . $e->getMessage()], 502);
        }
    }

    private function payloadFrom(array $result, ?array $local): array
    {
        $payload = $result['payload'] ?? null;
        if (!is_array($payload) || empty($payload['reference_id'])) {
            throw new RuntimeException('WordPress guardo el inmueble pero no devolvio sus datos para sincronizar.');
        }
        if ($local) {
            // Se conserva la referencia con la que el inmueble ya existe en los portales.
            $payload['reference_id'] = (string) $local['reference_id'];
        }
        return $payload;
    }

    private function validated(array $input): array
    {
        $text = static fn (string $key): string => trim((string) ($input[$key] ?? ''));
        $number = static function (string $key) use ($input): ?float {
            // Los campos son type=number: llegan con punto decimal y sin separadores de miles.
            $raw = str_replace([' ', '$'], '', trim((string) ($input[$key] ?? '')));
            $raw = str_replace(',', '.', $raw);
            return $raw === '' ? null : (is_numeric($raw) ? (float) $raw : throw new InvalidArgumentException("El campo {$key} debe ser un numero."));
        };

        $data = [
            'titulo' => $text('titulo'),
            'texto_corto' => $text('texto_corto'),
            'descripcion' => $text('descripcion'),
            'tipo_inmueble' => (int) ($input['tipo_inmueble'] ?? 0),
            'categoria' => (int) ($input['categoria'] ?? 0),
            'destinacion' => (int) ($input['destinacion'] ?? 0),
            'barrio' => (int) ($input['barrio'] ?? 0),
            'direccion' => $text('direccion'),
            'referencia_catastral' => $text('referencia_catastral'),
            'ano_construccion' => (int) ($input['ano_construccion'] ?? 0) ?: null,
            'precio_venta' => $number('precio_venta'),
            'precio_arriendo' => $number('precio_arriendo'),
            'precio_iva' => $number('precio_iva'),
            'precio_admin' => $number('precio_admin'),
            'area_construida' => $number('area_construida'),
            'area_privada' => $number('area_privada'),
            'area_terreno' => $number('area_terreno'),
            'habitaciones' => (int) ($input['habitaciones'] ?? 0),
            'banos' => (int) ($input['banos'] ?? 0),
            'pisos' => ($input['pisos'] ?? '') === '' ? null : (int) $input['pisos'],
            'parqueaderos' => (int) ($input['parqueaderos'] ?? 0),
            'depositos' => (int) ($input['depositos'] ?? 0),
            'estrato' => $text('estrato'),
            'internas' => array_values(array_filter(array_map('strval', (array) ($input['internas'] ?? [])))),
            'externas' => array_values(array_filter(array_map('strval', (array) ($input['externas'] ?? [])))),
            'id_propietario' => (int) ($input['id_propietario'] ?? 0) ?: null,
            'fue_captado' => ($input['fue_captado'] ?? 'No') === 'Si' ? 'Si' : 'No',
            'id_consultor' => (int) ($input['id_consultor'] ?? 0) ?: null,
        ];

        $length = static fn (string $value): int => mb_strlen($value);
        if ($length($data['titulo']) < 10 || $length($data['titulo']) > 100) {
            throw new InvalidArgumentException('El titulo debe tener entre 10 y 100 caracteres.');
        }
        if ($length($data['descripcion']) < 30) {
            throw new InvalidArgumentException('La descripcion debe tener al menos 30 caracteres.');
        }
        if ($data['texto_corto'] !== '' && $length($data['texto_corto']) > 160) {
            throw new InvalidArgumentException('El texto corto admite maximo 160 caracteres.');
        }
        foreach (['tipo_inmueble' => 'el tipo de inmueble', 'categoria' => 'la categoria', 'destinacion' => 'la destinacion', 'barrio' => 'el barrio'] as $key => $label) {
            if ($data[$key] <= 0) {
                throw new InvalidArgumentException("Selecciona {$label}.");
            }
        }
        if ($data['direccion'] === '') {
            throw new InvalidArgumentException('Escribe la direccion.');
        }
        if (!$data['precio_venta'] && !$data['precio_arriendo']) {
            throw new InvalidArgumentException('Escribe el precio de venta o el de arriendo.');
        }
        if (!$data['area_construida'] || $data['area_construida'] <= 0) {
            throw new InvalidArgumentException('Escribe el area construida.');
        }
        $year = (int) date('Y');
        if ($data['ano_construccion'] !== null && ($data['ano_construccion'] < 1800 || $data['ano_construccion'] > $year + 3)) {
            throw new InvalidArgumentException('El ano de construccion no es valido.');
        }
        if ($data['estrato'] === '') {
            throw new InvalidArgumentException('Selecciona el estrato.');
        }
        if ($data['fue_captado'] === 'No') {
            $data['id_consultor'] = null;
        }
        return $data;
    }

    /** @return array<int, array{tmp_name:string,name:string,type:string,size:int}> */
    private function uploadedFiles(string $field): array
    {
        $files = $_FILES[$field] ?? null;
        if (!$files) {
            return [];
        }
        $list = [];
        $names = (array) $files['name'];
        foreach (array_keys($names) as $i) {
            $error = (int) ((array) $files['error'])[$i];
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($error !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException('No se pudo recibir una foto (codigo ' . $error . '). Revisa que pese menos de 3 MB.');
            }
            $list[] = [
                'tmp_name' => (string) ((array) $files['tmp_name'])[$i],
                'name' => (string) $names[$i],
                'size' => (int) ((array) $files['size'])[$i],
            ];
        }
        return $list;
    }

    private function upload(WordpressClient $client, array $file): array
    {
        if ($file['size'] > self::MAX_IMAGE_BYTES) {
            throw new InvalidArgumentException('La foto "' . $file['name'] . '" pesa mas de 3 MB.');
        }
        // El tipo se verifica por el contenido real del archivo, no por el nombre.
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset(self::IMAGE_TYPES[$mime]) || @getimagesize($file['tmp_name']) === false) {
            throw new InvalidArgumentException('El archivo "' . $file['name'] . '" no es una imagen JPG, PNG, WEBP o GIF.');
        }
        $base = preg_replace('/[^a-z0-9_-]+/i', '-', pathinfo($file['name'], PATHINFO_FILENAME)) ?: 'foto';
        $result = $client->uploadImage($file['tmp_name'], substr($base, 0, 60) . '.' . self::IMAGE_TYPES[$mime], $mime);
        if (empty($result['id'])) {
            throw new RuntimeException('WordPress no devolvio el ID de la imagen subida.');
        }
        return $result;
    }

    private function defaults(): array
    {
        return [
            'titulo' => '', 'texto_corto' => '', 'descripcion' => '', 'tipo_inmueble' => '', 'categoria' => '',
            'destinacion' => '', 'barrio' => '', 'direccion' => '', 'referencia_catastral' => '', 'ano_construccion' => '',
            'precio_venta' => '', 'precio_arriendo' => '', 'precio_iva' => '', 'precio_admin' => '',
            'area_construida' => '', 'area_privada' => '', 'area_terreno' => '', 'habitaciones' => '', 'banos' => '',
            'pisos' => '', 'parqueaderos' => '', 'depositos' => '', 'estrato' => '', 'internas' => [], 'externas' => [],
            'id_propietario' => '', 'fue_captado' => 'No', 'id_consultor' => '', 'portada' => null, 'galeria' => [],
        ];
    }

    private function renderForm(?array $local, array $values, ?string $error): void
    {
        $options = [];
        try {
            $options = (new WordpressClient())->options();
        } catch (Throwable $e) {
            $error ??= $e->getMessage();
        }
        $this->page('panel/form', 'inmuebles', $local ? 'Editar inmueble' : 'Nuevo inmueble', [
            'local' => $local,
            'values' => $values,
            'options' => $options,
            'loadError' => $error,
        ]);
    }
}
