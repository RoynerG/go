<?php

declare(strict_types=1);

use App\Core\PortalDisplay;
use App\Core\Url;

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('url')) {
    function url(string $path, array $query = []): string
    {
        $query = array_filter($query, static fn ($v) => $v !== '' && $v !== null);
        return Url::to($path) . ($query ? '?' . http_build_query($query) : '');
    }
}

if (!function_exists('money')) {
    function money($value): string
    {
        $number = (float) $value;
        return $number > 0 ? '$' . number_format($number, 0, ',', '.') : 'Sin precio';
    }
}

if (!function_exists('area')) {
    function area($value): string
    {
        $number = (float) $value;
        return $number > 0 ? rtrim(rtrim(number_format($number, 1, ',', '.'), '0'), ',') . ' m²' : '—';
    }
}

if (!function_exists('when')) {
    function when(?string $datetime): string
    {
        if (!$datetime) {
            return 'Nunca';
        }
        $time = strtotime($datetime);
        if (!$time) {
            return (string) $datetime;
        }
        $diff = time() - $time;
        return match (true) {
            $diff < 60 => 'Hace un momento',
            $diff < 3600 => 'Hace ' . floor($diff / 60) . ' min',
            $diff < 86400 => 'Hace ' . floor($diff / 3600) . ' h',
            $diff < 604800 => 'Hace ' . floor($diff / 86400) . ' d',
            default => date('d/m/Y', $time),
        };
    }
}

if (!function_exists('portal_status')) {
    /**
     * Estado de un portal resumido para una persona: etiqueta y tono de color.
     * La cola (pendiente/error) tiene prioridad sobre el estado remoto.
     *
     * @return array{label:string, tone:string, detail:string}
     */
    function portal_status(string $portal, ?string $remote, ?string $sync, ?string $action = null): array
    {
        $remote = (string) $remote;
        $sync = (string) $sync;
        $action = (string) $action;
        $actionLabel = PortalDisplay::action($action);

        if ($sync === 'failed') {
            return ['label' => 'Con error', 'tone' => 'danger', 'detail' => 'Fallo al ' . mb_strtolower($actionLabel)];
        }
        if (in_array($sync, ['pending', 'processing'], true) && $action !== '') {
            if ($remote === 'not_yet_active') {
                return ['label' => 'Activando', 'tone' => 'warning', 'detail' => 'Mercado Libre procesa el anuncio'];
            }
            $isRemoval = in_array($action, ['delete', 'pause'], true);
            $published = in_array($remote, ['published', 'active'], true);
            // Quitar algo que no esta publicado no es trabajo pendiente para la persona.
            if (!($isRemoval && !$published)) {
                return ['label' => $sync === 'processing' ? 'Procesando' : 'En cola', 'tone' => 'warning', 'detail' => $actionLabel];
            }
        }

        return match ($remote) {
            'published', 'active' => ['label' => 'Publicado', 'tone' => 'success', 'detail' => ''],
            'paused', 'disabled' => ['label' => 'Pausado', 'tone' => 'muted', 'detail' => ''],
            'deleted', 'closed' => ['label' => 'Retirado', 'tone' => 'muted', 'detail' => ''],
            'under_review' => ['label' => 'En revision', 'tone' => 'warning', 'detail' => 'Moderacion de Mercado Libre'],
            'not_yet_active', 'pending' => ['label' => 'Activando', 'tone' => 'warning', 'detail' => ''],
            'error' => ['label' => 'Con error', 'tone' => 'danger', 'detail' => ''],
            default => ['label' => 'Sin publicar', 'tone' => 'neutral', 'detail' => ''],
        };
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(\App\Core\Auth::csrf()) . '">';
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        $file = dirname(__DIR__) . '/public/' . ltrim($path, '/');
        $version = is_file($file) ? (string) filemtime($file) : '1';
        return Url::to($path) . '?v=' . $version;
    }
}
