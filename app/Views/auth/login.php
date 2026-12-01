<?php
$bg = \App\Core\Env::get('PANEL_LOGIN_BACKGROUND_URL', '');
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Acceso · Portales Go</title>
  <link rel="icon" href="https://gocartagenarealestate.com/wp-content/uploads/2025/01/cropped-favicon_1.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(asset('assets.css')) ?>">
</head>
<body class="login-page"<?= $bg ? ' style="--login-bg:url(\'' . e($bg) . '\')"' : '' ?>>
  <main class="login-shell">
    <section class="login-card">
      <div class="brand brand-login">
        <img src="https://gocartagenarealestate.com/wp-content/uploads/2025/01/cropped-favicon_1.png" alt="">
        <span><strong>Portales Go</strong><small>Go Cartagena Real Estate</small></span>
      </div>
      <h1>Ingresa al panel</h1>
      <p class="muted">Publica y controla tus inmuebles en todos los portales.</p>

      <?php if ($error): ?>
        <div class="alert alert-error" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <form class="stack-form" method="post" action="<?= e(url('/panel/login')) ?>">
        <?= csrf_field() ?>
        <label class="field"><span>Correo</span><input type="email" name="email" autocomplete="username" required autofocus></label>
        <label class="field"><span>Contrasena</span><input type="password" name="password" autocomplete="current-password" required></label>
        <button class="btn btn-primary btn-block btn-lg" type="submit">Ingresar</button>
      </form>
    </section>
  </main>
</body>
</html>
