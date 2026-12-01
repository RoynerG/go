<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Response;
use App\Core\Url;

abstract class BaseController
{
    /** Exige sesion; en peticiones AJAX responde JSON en lugar de redirigir. */
    protected function requireLogin(): bool
    {
        if (Auth::check()) {
            return true;
        }
        if ($this->wantsJson()) {
            Response::json(['ok' => false, 'type' => 'error', 'message' => 'Sesion vencida. Inicia sesion otra vez.'], 401);
            return false;
        }
        Url::redirect('/panel/login');
        return false;
    }

    protected function requireAdmin(): bool
    {
        if (!$this->requireLogin()) {
            return false;
        }
        if (Auth::isAdmin()) {
            return true;
        }
        if ($this->wantsJson()) {
            Response::json(['ok' => false, 'type' => 'error', 'message' => 'Solo un administrador puede hacer esto.'], 403);
            return false;
        }
        http_response_code(403);
        Response::view('panel/error', ['message' => 'Solo un administrador puede ver esta seccion.']);
        return false;
    }

    protected function requirePost(): bool
    {
        if (Auth::verifyCsrf($_POST['_token'] ?? null)) {
            return true;
        }
        if ($this->wantsJson()) {
            Response::json(['ok' => false, 'type' => 'error', 'message' => 'Token de seguridad invalido. Recarga la pagina.'], 419);
            return false;
        }
        $this->flash('error', 'La sesion expiro. Intenta de nuevo.');
        Url::redirect('/panel/inmuebles');
        return false;
    }

    protected function wantsJson(): bool
    {
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        $requestedWith = (string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
        return stripos($accept, 'application/json') !== false || strtolower($requestedWith) === 'xmlhttprequest';
    }

    protected function flash(string $type, string $message): void
    {
        $_SESSION['panel_flash'] = ['type' => $type, 'message' => $message];
    }

    protected function pullFlash(): ?array
    {
        $flash = $_SESSION['panel_flash'] ?? null;
        unset($_SESSION['panel_flash']);
        return is_array($flash) ? $flash : null;
    }

    protected function page(string $view, string $active, string $title, array $data = []): void
    {
        Response::view('layout/page', $data + [
            'contentView' => $view,
            'activePage' => $active,
            'pageTitle' => $title,
            'flash' => $this->pullFlash(),
        ]);
    }
}
