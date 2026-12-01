<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Env;
use RuntimeException;

/**
 * Habla con el plugin "Portales Go Sync" (v2+) de WordPress, que es la fuente
 * de verdad de los inmuebles que se muestran en la web.
 */
final class WordpressClient
{
    private string $baseUrl;
    private string $secret;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) Env::get('WP_API_URL', ''), '/');
        $this->secret = (string) Env::get('API_SHARED_SECRET', '');
    }

    public static function configured(): bool
    {
        return trim((string) Env::get('WP_API_URL', '')) !== '' && (string) Env::get('API_SHARED_SECRET', '') !== '';
    }

    public function options(): array
    {
        return $this->request('GET', '/opciones');
    }

    public function property(int $postId): array
    {
        return $this->request('GET', '/inmuebles/' . $postId);
    }

    public function createProperty(array $data): array
    {
        return $this->request('POST', '/inmuebles', $data);
    }

    public function updateProperty(int $postId, array $data): array
    {
        return $this->request('POST', '/inmuebles/' . $postId, $data);
    }

    public function setAvailability(int $postId, bool $available, ?string $reason = null): array
    {
        return $this->request('POST', '/inmuebles/' . $postId . '/estado', [
            'estado' => $available ? 'disponible' : 'no_disponible',
            'razon' => $reason,
        ]);
    }

    public function createContact(string $type, array $data): array
    {
        if (!in_array($type, ['propietarios', 'consultores'], true)) {
            throw new RuntimeException('Tipo de contacto no valido.');
        }
        return $this->request('POST', '/' . $type, $data);
    }

    /** Sube una imagen a la biblioteca de medios de WordPress y devuelve ['id' => int, 'url' => string]. */
    public function uploadImage(string $path, string $filename, string $mime): array
    {
        return $this->request('POST', '/media', null, ['file' => new \CURLFile($path, $mime, $filename)]);
    }

    private function request(string $method, string $path, ?array $json = null, ?array $multipart = null): array
    {
        if (!self::configured()) {
            throw new RuntimeException('Configura WP_API_URL y API_SHARED_SECRET para conectar con WordPress.');
        }
        if (!function_exists('curl_init')) {
            throw new RuntimeException('La extension cURL de PHP no esta disponible.');
        }

        $headers = ['Accept: application/json', 'X-Api-Key: ' . $this->secret];
        $handle = curl_init($this->baseUrl . $path);
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $multipart ? 120 : 45,
        ];
        if ($json !== null) {
            $headers[] = 'Content-Type: application/json';
            $options[CURLOPT_POSTFIELDS] = json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } elseif ($multipart !== null) {
            $options[CURLOPT_POSTFIELDS] = $multipart;
        }
        $options[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($handle, $options);

        $raw = curl_exec($handle);
        $error = curl_error($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        if ($error !== '') {
            throw new RuntimeException('No se pudo conectar con WordPress: ' . $error);
        }
        $body = is_string($raw) ? json_decode($raw, true) : null;
        if ($status === 404 && (!is_array($body) || ($body['code'] ?? '') === 'rest_no_route')) {
            throw new RuntimeException('WordPress no tiene la version 2 del plugin Portales Go Sync. Actualiza el plugin.');
        }
        if ($status < 200 || $status >= 300 || !is_array($body)) {
            $message = is_array($body) ? (string) ($body['message'] ?? $body['error'] ?? '') : '';
            throw new RuntimeException('WordPress respondio HTTP ' . $status . ($message !== '' ? ': ' . $message : '.'));
        }

        return $body;
    }
}
