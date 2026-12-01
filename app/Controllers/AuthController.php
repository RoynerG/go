<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Response;
use App\Core\Url;
use App\Models\UserRepository;
use Throwable;

final class AuthController
{
    public function showLogin(): void
    {
        if (Auth::check()) {
            Url::redirect('/panel/inmuebles');
        }

        Response::view('auth/login', ['error' => null]);
    }

    public function login(): void
    {
        if (!Auth::verifyCsrf($_POST['_token'] ?? null)) {
            Response::view('auth/login', ['error' => 'La sesion expiro. Intenta de nuevo.']);
            return;
        }

        $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
        $attemptKey = $email . '|' . ($_SERVER['REMOTE_ADDR'] ?? '');

        try {
            $users = new UserRepository();
            if ($users->tooManyAttempts($attemptKey)) {
                Response::view('auth/login', ['error' => 'Demasiados intentos. Espera 15 minutos e intenta de nuevo.']);
                return;
            }
            $users->ensureDefaultAdmin();
            $user = $users->findByEmail($email);

            if (!$user || !password_verify((string) ($_POST['password'] ?? ''), $user['password_hash'])) {
                $users->recordFailure($attemptKey);
                Response::view('auth/login', ['error' => 'Correo o contrasena incorrectos.']);
                return;
            }

            $users->clearFailures($attemptKey);
            Auth::login($user);
            $users->markLogin((int) $user['id']);
            Url::redirect('/panel/inmuebles');
        } catch (Throwable $exception) {
            Response::view('auth/login', ['error' => 'No se pudo iniciar sesion. Revisa la base de datos.']);
        }
    }

    public function logout(): void
    {
        if (Auth::verifyCsrf($_POST['_token'] ?? null)) {
            Auth::logout();
        }

        Url::redirect('/panel/login');
    }
}
