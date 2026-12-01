<?php

declare(strict_types=1);

// Usuarios del panel: roles, ultimo administrador y limite de intentos.
//   ML_TEST_DSN='mysql:host=127.0.0.1;port=3306;dbname=portales_ml_test' php tests/users.php

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Models\UserRepository;

$dsn = getenv('ML_TEST_DSN') ?: '';
if (!preg_match('/^mysql:host=127\.0\.0\.1;port=\d+;dbname=portales_ml_test$/D', $dsn)) {
    throw new RuntimeException('Usa solo ML_TEST_DSN local de pruebas.');
}
$pdo = new PDO($dsn, 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$pdo->exec('DROP TABLE IF EXISTS panel_users');
$pdo->exec('DROP TABLE IF EXISTS panel_login_attempts');
// Tabla anterior a los roles: la migracion debe agregar la columna y dejar a los existentes como admin.
$pdo->exec("CREATE TABLE panel_users (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, email VARCHAR(180) NOT NULL,
    password_hash VARCHAR(255) NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1, last_login_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq (email))");
$pdo->exec("INSERT INTO panel_users (name, email, password_hash) VALUES ('Antiguo', 'antiguo@example.com', 'x')");

$checks = 0;
function ok(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
}
function rejects(callable $fn, string $text): void
{
    try { $fn(); } catch (InvalidArgumentException $e) { ok(str_contains($e->getMessage(), $text), 'Mensaje esperado: ' . $text); return; }
    throw new RuntimeException('FAIL: no se rechazo: ' . $text);
}

$users = new UserRepository($pdo);
ok($users->find(1)['role'] === 'admin', 'Usuarios existentes quedan como administradores');

$asesor = $users->create(['name' => 'Asesora', 'email' => 'Asesora@Example.com', 'role' => 'asesor', 'password' => 'clave-segura-1']);
ok($users->find($asesor)['email'] === 'asesora@example.com', 'El correo se guarda en minusculas');
ok(password_verify('clave-segura-1', $users->find($asesor)['password_hash']), 'La contrasena se guarda con hash');
rejects(fn () => $users->create(['name' => 'Otra', 'email' => 'asesora@example.com', 'role' => 'asesor', 'password' => 'clave-segura-2']), 'Ya existe');
rejects(fn () => $users->create(['name' => 'Corta', 'email' => 'corta@example.com', 'role' => 'asesor', 'password' => '123']), '10 caracteres');
rejects(fn () => $users->create(['name' => 'Rol', 'email' => 'rol@example.com', 'role' => 'superadmin', 'password' => 'clave-segura-3']), 'Rol no valido');

rejects(fn () => $users->update(1, ['name' => 'Antiguo', 'email' => 'antiguo@example.com', 'role' => 'admin'], 1), 'No puedes desactivarte');
rejects(fn () => $users->update(1, ['name' => 'Antiguo', 'email' => 'antiguo@example.com', 'role' => 'admin', 'active' => '0'], $asesor), 'al menos un administrador');
$users->update($asesor, ['name' => 'Asesora', 'email' => 'asesora@example.com', 'role' => 'admin', 'active' => '1'], 1);
$users->update(1, ['name' => 'Antiguo', 'email' => 'antiguo@example.com', 'role' => 'asesor', 'active' => '1'], $asesor);
ok($users->find(1)['role'] === 'asesor', 'Con otro admin activo se puede cambiar el rol');
$users->update($asesor, ['name' => 'Asesora', 'email' => 'asesora@example.com', 'role' => 'admin', 'active' => '1', 'password' => 'nueva-clave-123'], $asesor);
ok(password_verify('nueva-clave-123', $users->find($asesor)['password_hash']), 'El admin puede cambiar una contrasena');

$key = 'ataque@example.com|127.0.0.1';
for ($i = 0; $i < 5; $i++) {
    ok(!$users->tooManyAttempts($key), 'Intento permitido ' . ($i + 1));
    $users->recordFailure($key);
}
ok($users->tooManyAttempts($key), 'Bloqueo tras 5 intentos fallidos');
ok(!$users->tooManyAttempts('otro@example.com|127.0.0.1'), 'El bloqueo es por correo e IP');
$users->clearFailures($key);
ok(!$users->tooManyAttempts($key), 'Un ingreso correcto limpia los intentos');

echo "OK: {$checks} comprobaciones de usuarios. Solo base local de pruebas.\n";
