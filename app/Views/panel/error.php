<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Error · Portales Go</title>
  <link rel="icon" href="https://gocartagenarealestate.com/wp-content/uploads/2025/01/cropped-favicon_1.png">
  <link rel="stylesheet" href="<?= e(asset('assets.css')) ?>">
</head>
<body class="login-page">
  <main class="login-shell">
    <section class="login-card">
      <h1>Algo no salio bien</h1>
      <p><?= e($message ?? 'Error desconocido.') ?></p>
      <a class="btn btn-primary" href="<?= e(url('/panel/inmuebles')) ?>">Volver al panel</a>
    </section>
  </main>
</body>
</html>
