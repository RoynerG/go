<?php /** @var array $user */ ?>
<section class="card narrow">
  <h3>Mi cuenta</h3>
  <dl class="facts">
    <div><dt>Nombre</dt><dd><?= e($user['name'] ?? '') ?></dd></div>
    <div><dt>Correo</dt><dd><?= e($user['email'] ?? '') ?></dd></div>
    <div><dt>Rol</dt><dd><?= e(\App\Models\UserRepository::ROLES[$user['role'] ?? 'admin'] ?? '') ?></dd></div>
  </dl>
  <h3>Cambiar contrasena</h3>
  <form class="stack-form" method="post" action="<?= e(url('/panel/cuenta')) ?>">
    <?= csrf_field() ?>
    <label class="field"><span>Contrasena actual</span><input type="password" name="current_password" required autocomplete="current-password"></label>
    <label class="field"><span>Nueva contrasena</span><input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
    <label class="field"><span>Repite la nueva contrasena</span><input type="password" name="password_confirmation" required minlength="10" autocomplete="new-password"></label>
    <button class="btn btn-primary" type="submit">Actualizar contrasena</button>
  </form>
</section>
