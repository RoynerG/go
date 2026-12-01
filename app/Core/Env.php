<?php

declare(strict_types=1);

namespace App\Core;

final class Env
{
    /**
     * Carga el .env del proyecto. En desarrollo, PORTALES_ENV_FILE puede apuntar
     * a otro archivo .env.* de la raiz (por ejemplo .env.dev) para no tocar produccion.
     */
    public static function loadProject(string $root): void
    {
        $file = '.env';
        $override = getenv('PORTALES_ENV_FILE');
        if (is_string($override) && preg_match('/^\.env\.[a-z0-9_-]+$/i', $override)) {
            $file = $override;
        }
        self::load(rtrim($root, '/\\') . '/' . $file);
    }

    public static function load(string $path): void
    {
        if (!is_file($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || self::startsWith($line, '#') || strpos($line, '=') === false) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value, " \t\n\r\0\x0B\"'");
            $_ENV[$key] = $value;
            putenv($key . '=' . $value);
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $value = $_ENV[$key] ?? getenv($key);
        return $value === false || $value === null ? $default : (string) $value;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::get($key);
        if ($value === null) {
            return $default;
        }

        return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
    }

    private static function startsWith(string $value, string $prefix): bool
    {
        return strncmp($value, $prefix, strlen($prefix)) === 0;
    }
}
