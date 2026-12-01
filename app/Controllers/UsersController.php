<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Url;
use App\Models\UserRepository;
use InvalidArgumentException;

final class UsersController extends BaseController
{
    public function index(): void
    {
        if (!$this->requireAdmin()) return;
        $this->page('panel/usuarios', 'usuarios', 'Usuarios', [
            'users' => (new UserRepository())->all(),
            'roles' => UserRepository::ROLES,
        ]);
    }

    public function store(): void
    {
        if (!$this->requireAdmin() || !$this->requirePost()) return;
        try {
            (new UserRepository())->create($_POST);
            $this->flash('success', 'Usuario creado. Comparte la contrasena por un canal seguro.');
        } catch (InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
        }
        Url::redirect('/panel/usuarios');
    }

    public function update(string $id): void
    {
        if (!$this->requireAdmin() || !$this->requirePost()) return;
        try {
            (new UserRepository())->update((int) $id, $_POST, Auth::id());
            $this->flash('success', 'Usuario actualizado.');
        } catch (InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
        }
        Url::redirect('/panel/usuarios');
    }

    public function account(): void
    {
        if (!$this->requireLogin()) return;
        $this->page('panel/cuenta', 'cuenta', 'Mi cuenta', ['user' => Auth::user()]);
    }

    public function changePassword(): void
    {
        if (!$this->requireLogin() || !$this->requirePost()) return;
        $users = new UserRepository();
        $user = $users->find(Auth::id());
        try {
            if (!$user || !password_verify((string) ($_POST['current_password'] ?? ''), $user['password_hash'])) {
                throw new InvalidArgumentException('La contrasena actual no es correcta.');
            }
            if ((string) ($_POST['password'] ?? '') !== (string) ($_POST['password_confirmation'] ?? '')) {
                throw new InvalidArgumentException('Las contrasenas nuevas no coinciden.');
            }
            $users->setPassword(Auth::id(), (string) $_POST['password']);
            $this->flash('success', 'Contrasena actualizada.');
        } catch (InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
        }
        Url::redirect('/panel/cuenta');
    }
}
