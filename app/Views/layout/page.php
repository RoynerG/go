<?php
/** @var string $contentView @var string $activePage @var string $pageTitle @var array|null $flash */
$user = \App\Core\Auth::user();
$isAdmin = \App\Core\Auth::isAdmin();
$nav = [
    ['inmuebles', '/panel/inmuebles', 'Inmuebles', 'M3 11.5 12 4l9 7.5M5 10v10h14V10'],
    ['cupos', '/panel/cupos', 'Cupos y portales', 'M4 19V9m6 10V5m6 14v-7m4 7H2'],
    ['operaciones', '/panel/operaciones', 'Operaciones', 'M4 12h4l3-8 4 16 3-8h2'],
];
$adminNav = [
    ['conexiones', '/panel/conexiones', 'Conexiones', 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1'],
    ['usuarios', '/panel/usuarios', 'Usuarios', 'M16 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1M9 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6m13 9v-1a4 4 0 0 0-3-3.9M16 4.1a3 3 0 0 1 0 5.8'],
];
$icon = static fn (string $d): string => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' . e($d) . '"/></svg>';
$initials = strtoupper(implode('', array_map(static fn ($p) => mb_substr($p, 0, 1), array_slice(preg_split('/\s+/', trim((string) ($user['name'] ?? 'U'))) ?: ['U'], 0, 2))));
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> · Portales Go</title>
  <link rel="icon" href="https://gocartagenarealestate.com/wp-content/uploads/2025/01/cropped-favicon_1.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(asset('assets.css')) ?>">
  <script>try{if(localStorage.getItem('pg-theme')==='dark')document.documentElement.classList.add('theme-dark')}catch(e){}</script>
</head>
<body>
<div class="app" data-csrf="<?= e(\App\Core\Auth::csrf()) ?>">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="<?= e(url('/panel/inmuebles')) ?>">
      <img src="https://gocartagenarealestate.com/wp-content/uploads/2025/01/cropped-favicon_1.png" alt="">
      <span><strong>Portales Go</strong><small>Go Cartagena</small></span>
    </a>
    <nav class="nav" aria-label="Menu principal">
      <?php foreach ($nav as [$key, $href, $label, $path]): ?>
        <a href="<?= e(url($href)) ?>"<?= $activePage === $key ? ' class="is-active" aria-current="page"' : '' ?>><?= $icon($path) ?><span><?= e($label) ?></span></a>
      <?php endforeach; ?>
      <?php if ($isAdmin): ?>
        <p class="nav-label">Administracion</p>
        <?php foreach ($adminNav as [$key, $href, $label, $path]): ?>
          <a href="<?= e(url($href)) ?>"<?= $activePage === $key ? ' class="is-active" aria-current="page"' : '' ?>><?= $icon($path) ?><span><?= e($label) ?></span></a>
        <?php endforeach; ?>
      <?php endif; ?>
    </nav>
    <div class="sidebar-foot">
      <a class="btn btn-primary btn-block" href="<?= e(url('/panel/inmuebles/nuevo')) ?>">+ Nuevo inmueble</a>
    </div>
  </aside>

  <div class="main">
    <header class="topbar">
      <button class="icon-btn menu-toggle" type="button" data-menu-toggle aria-label="Abrir menu" aria-controls="sidebar">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
      </button>
      <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
      <div class="topbar-actions">
        <button class="icon-btn" type="button" data-theme-toggle aria-label="Cambiar entre tema claro y oscuro">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
        </button>
        <details class="user-menu">
          <summary><span class="avatar"><?= e($initials) ?></span><span class="user-name"><?= e($user['name'] ?? '') ?><small><?= e(\App\Models\UserRepository::ROLES[$user['role'] ?? 'admin'] ?? '') ?></small></span></summary>
          <div class="menu">
            <a href="<?= e(url('/panel/cuenta')) ?>">Mi cuenta</a>
            <form method="post" action="<?= e(url('/logout')) ?>"><?= csrf_field() ?><button type="submit">Cerrar sesion</button></form>
          </div>
        </details>
      </div>
    </header>

    <main class="content">
      <?php if (!empty($flash)): ?>
        <div class="alert alert-<?= e($flash['type'] ?? 'info') ?>" role="status"><?= e($flash['message'] ?? '') ?></div>
      <?php endif; ?>
      <?php require dirname(__DIR__) . '/' . $contentView . '.php'; ?>
    </main>
  </div>
</div>
<div class="toast-stack" aria-live="polite" data-toasts></div>
<script src="<?= e(asset('panel.js')) ?>"></script>
</body>
</html>
