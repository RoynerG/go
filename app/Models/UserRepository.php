<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Env;
use InvalidArgumentException;
use PDO;

final class UserRepository
{
    public const ROLES = ['admin' => 'Administrador', 'asesor' => 'Asesor'];

    private PDO $pdo;
    private static bool $migrated = false;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::pdo();
        $this->migrate();
    }

    public function migrate(): void
    {
        if (self::$migrated) {
            return;
        }
        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS panel_users (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              name VARCHAR(120) NOT NULL,
              email VARCHAR(180) NOT NULL,
              password_hash VARCHAR(255) NOT NULL,
              role VARCHAR(20) NOT NULL DEFAULT 'admin',
              active TINYINT(1) NOT NULL DEFAULT 1,
              last_login_at DATETIME NULL,
              created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              UNIQUE KEY uq_panel_users_email (email)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        // Usuarios creados antes de existir roles conservan acceso total.
        if (!$this->pdo->query("SHOW COLUMNS FROM panel_users LIKE 'role'")->fetch()) {
            try {
                $this->pdo->exec("ALTER TABLE panel_users ADD COLUMN role VARCHAR(20) NOT NULL DEFAULT 'admin' AFTER password_hash");
            } catch (\PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) !== 1060) {
                    throw $e;
                }
            }
        }
        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS panel_login_attempts (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              attempt_key CHAR(64) NOT NULL,
              created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              KEY idx_login_attempt (attempt_key, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        self::$migrated = true;
    }

    public function ensureDefaultAdmin(): void
    {
        $count = (int) $this->pdo->query('SELECT COUNT(*) FROM panel_users')->fetchColumn();
        if ($count > 0) {
            return;
        }

        $email = trim((string) Env::get('PANEL_ADMIN_EMAIL', ''));
        $password = (string) Env::get('PANEL_ADMIN_PASSWORD', '');
        // Sin credenciales iniciales configuradas no se crea un administrador con clave conocida.
        if ($email === '' || strlen($password) < 10) {
            return;
        }
        $this->create(['name' => 'Administrador', 'email' => $email, 'role' => 'admin', 'password' => $password]);
    }

    public function findByEmail(string $email): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM panel_users WHERE email = :email AND active = 1 LIMIT 1');
        $statement->execute(['email' => mb_strtolower(trim($email))]);
        $user = $statement->fetch();
        return $user ?: null;
    }

    public function find(int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM panel_users WHERE id = ? LIMIT 1');
        $statement->execute([$id]);
        return $statement->fetch() ?: null;
    }

    public function all(): array
    {
        return $this->pdo->query('SELECT id, name, email, role, active, last_login_at, created_at FROM panel_users ORDER BY active DESC, name')->fetchAll();
    }

    public function create(array $data): int
    {
        $clean = $this->validate($data, null);
        if (strlen((string) ($data['password'] ?? '')) < 10) {
            throw new InvalidArgumentException('La contrasena debe tener al menos 10 caracteres.');
        }
        $statement = $this->pdo->prepare(
            'INSERT INTO panel_users (name, email, role, active, password_hash) VALUES (?, ?, ?, 1, ?)'
        );
        $statement->execute([$clean['name'], $clean['email'], $clean['role'], password_hash((string) $data['password'], PASSWORD_DEFAULT)]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $data, int $actingUserId): void
    {
        $current = $this->find($id);
        if (!$current) {
            throw new InvalidArgumentException('Usuario no encontrado.');
        }
        $clean = $this->validate($data, $id);
        $active = !empty($data['active']) ? 1 : 0;

        if ($id === $actingUserId && ($active === 0 || $clean['role'] !== 'admin')) {
            throw new InvalidArgumentException('No puedes desactivarte ni quitarte el rol de administrador.');
        }
        if ($current['role'] === 'admin' && (int) $current['active'] === 1 && ($clean['role'] !== 'admin' || $active === 0)
            && $this->activeAdmins() <= 1) {
            throw new InvalidArgumentException('Debe quedar al menos un administrador activo.');
        }

        $this->pdo->prepare('UPDATE panel_users SET name = ?, email = ?, role = ?, active = ? WHERE id = ?')
            ->execute([$clean['name'], $clean['email'], $clean['role'], $active, $id]);

        $password = (string) ($data['password'] ?? '');
        if ($password !== '') {
            $this->setPassword($id, $password);
        }
    }

    public function setPassword(int $id, string $password): void
    {
        if (strlen($password) < 10) {
            throw new InvalidArgumentException('La contrasena debe tener al menos 10 caracteres.');
        }
        $this->pdo->prepare('UPDATE panel_users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
    }

    public function markLogin(int $id): void
    {
        $statement = $this->pdo->prepare('UPDATE panel_users SET last_login_at = NOW() WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    public function tooManyAttempts(string $key, int $max = 5, int $minutes = 15): bool
    {
        $this->pdo->exec('DELETE FROM panel_login_attempts WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
        $statement = $this->pdo->prepare(
            "SELECT COUNT(*) FROM panel_login_attempts WHERE attempt_key = ? AND created_at > DATE_SUB(NOW(), INTERVAL {$minutes} MINUTE)"
        );
        $statement->execute([hash('sha256', $key)]);
        return (int) $statement->fetchColumn() >= $max;
    }

    public function recordFailure(string $key): void
    {
        $this->pdo->prepare('INSERT INTO panel_login_attempts (attempt_key) VALUES (?)')->execute([hash('sha256', $key)]);
    }

    public function clearFailures(string $key): void
    {
        $this->pdo->prepare('DELETE FROM panel_login_attempts WHERE attempt_key = ?')->execute([hash('sha256', $key)]);
    }

    private function activeAdmins(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM panel_users WHERE role = 'admin' AND active = 1")->fetchColumn();
    }

    private function validate(array $data, ?int $id): array
    {
        $name = trim((string) ($data['name'] ?? ''));
        $email = mb_strtolower(trim((string) ($data['email'] ?? '')));
        $role = (string) ($data['role'] ?? 'asesor');
        if ($name === '' || mb_strlen($name) > 120) {
            throw new InvalidArgumentException('Escribe un nombre (maximo 120 caracteres).');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Escribe un correo valido.');
        }
        if (!isset(self::ROLES[$role])) {
            throw new InvalidArgumentException('Rol no valido.');
        }
        $statement = $this->pdo->prepare('SELECT id FROM panel_users WHERE email = ? AND id <> ? LIMIT 1');
        $statement->execute([$email, $id ?? 0]);
        if ($statement->fetch()) {
            throw new InvalidArgumentException('Ya existe un usuario con ese correo.');
        }
        return ['name' => $name, 'email' => $email, 'role' => $role];
    }
}
