<?php
/** @var array $users @var array $roles */
$me = \App\Core\Auth::id();
?>
<section class="split">
  <div class="card">
    <h3>Usuarios del panel</h3>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Usuario</th><th>Rol</th><th>Estado</th><th>Ultimo ingreso</th><th><span class="sr-only">Editar</span></th></tr></thead>
        <tbody>
        <?php foreach ($users as $user): ?>
          <tr class="<?= (int) $user['active'] ? '' : 'is-unavailable' ?>">
            <td><strong><?= e($user['name']) ?><?= (int) $user['id'] === $me ? ' <span class="muted">(tu)</span>' : '' ?></strong><small class="muted"><?= e($user['email']) ?></small></td>
            <td><?= e($roles[$user['role']] ?? $user['role']) ?></td>
            <td><span class="badge badge-<?= (int) $user['active'] ? 'success' : 'muted' ?>"><?= (int) $user['active'] ? 'Activo' : 'Desactivado' ?></span></td>
            <td class="nowrap"><?= e(when($user['last_login_at'])) ?></td>
            <td class="right"><button class="btn btn-sm btn-ghost" type="button" data-edit-user='<?= e(json_encode(['id' => (int) $user['id'], 'name' => $user['name'], 'email' => $user['email'], 'role' => $user['role'], 'active' => (int) $user['active']])) ?>'>Editar</button></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <h3>Nuevo usuario</h3>
    <form class="stack-form" method="post" action="<?= e(url('/panel/usuarios')) ?>">
      <?= csrf_field() ?>
      <label class="field"><span>Nombre</span><input name="name" required maxlength="120" autocomplete="off"></label>
      <label class="field"><span>Correo</span><input name="email" type="email" required maxlength="180" autocomplete="off"></label>
      <label class="field"><span>Rol</span>
        <select name="role"><?php foreach ($roles as $value => $label): ?><option value="<?= e($value) ?>"<?= $value === 'asesor' ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
        <small class="help">Asesor: gestiona inmuebles y portales. Administrador: ademas usuarios y conexiones.</small>
      </label>
      <label class="field"><span>Contrasena inicial</span>
        <span class="input-with-action"><input name="password" type="text" required minlength="10" autocomplete="new-password" data-password><button class="btn btn-ghost" type="button" data-generate-password>Generar</button></span>
        <small class="help">Minimo 10 caracteres. Compartela por un canal seguro.</small>
      </label>
      <button class="btn btn-primary" type="submit">Crear usuario</button>
    </form>
  </div>
</section>

<dialog class="dialog" id="user-dialog">
  <form method="post" data-user-form>
    <?= csrf_field() ?>
    <h3>Editar usuario</h3>
    <label class="field"><span>Nombre</span><input name="name" required maxlength="120"></label>
    <label class="field"><span>Correo</span><input name="email" type="email" required maxlength="180"></label>
    <label class="field"><span>Rol</span><select name="role"><?php foreach ($roles as $value => $label): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach; ?></select></label>
    <label class="check-line"><input type="checkbox" name="active" value="1"> Usuario activo</label>
    <label class="field"><span>Nueva contrasena <small>(dejar vacio para no cambiarla)</small></span><input name="password" type="text" minlength="10" autocomplete="new-password"></label>
    <div class="dialog-actions">
      <button class="btn btn-ghost" type="button" data-close-dialog>Cancelar</button>
      <button class="btn btn-primary" type="submit">Guardar</button>
    </div>
  </form>
</dialog>
