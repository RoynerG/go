<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\UserRepository;

final class Auth
{
    private const REFRESH_SECONDS = 60;

    public static function check(): bool
    {
        if (empty($_SESSION['panel_user'])) {
            return false;
        }
        // Revalida periodicamente: un usuario desactivado o con rol cambiado lo nota sin cerrar sesion.
        if (time() - (int) ($_SESSION['panel_user']['checked_at'] ?? 0) > self::REFRESH_SECONDS) {
            try {
                $fresh = (new UserRepository())->find((int) $_SESSION['panel_user']['id']);
            } catch (\Throwable) {
                return true;
            }
            if (!$fresh || (int) $fresh['active'] !== 1) {
                $_SESSION['panel_user'] = null;
                return false;
            }
            $_SESSION['panel_user'] = self::sessionData($fresh);
        }

        return true;
    }

    public static function user(): ?array
    {
        return $_SESSION['panel_user'] ?? null;
    }

    public static function id(): int
    {
        return (int) (self::user()['id'] ?? 0);
    }

    public static function isAdmin(): bool
    {
        return (self::user()['role'] ?? 'admin') === 'admin';
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['panel_user'] = self::sessionData($user);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public static function csrf(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        return is_string($token) && hash_equals($_SESSION['csrf_token'] ?? '', $token);
    }

    private static function sessionData(array $user): array
    {
        return [
            'id' => (int) $user['id'],
            'name' => (string) $user['name'],
            'email' => (string) $user['email'],
            'role' => (string) ($user['role'] ?? 'admin'),
            'checked_at' => time(),
        ];
    }
}
