<?php

declare(strict_types=1);

use App\Controllers\ApiInmuebleController;
use App\Controllers\AuthController;
use App\Controllers\CronController;
use App\Controllers\MediaController;
use App\Controllers\MercadolibreController;
use App\Controllers\PanelController;
use App\Controllers\PropertyFormController;
use App\Controllers\UsersController;
use App\Core\Env;
use App\Core\Router;

require dirname(__DIR__) . '/app/bootstrap.php';

Env::loadProject(dirname(__DIR__));
date_default_timezone_set(Env::get('APP_TIMEZONE', 'America/Bogota'));

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}

$router = new Router();

// Acceso
$router->get('/', [PanelController::class, 'index']);
$router->get('/panel/login', [AuthController::class, 'showLogin']);
$router->post('/panel/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout']);

// Inmuebles (las rutas fijas van antes de /panel/inmuebles/{id})
$router->get('/panel/inmuebles', [PanelController::class, 'index']);
$router->get('/panel/inmuebles/nuevo', [PropertyFormController::class, 'create']);
$router->post('/panel/inmuebles/nuevo', [PropertyFormController::class, 'store']);
$router->get('/panel/inmuebles/{id}', [PanelController::class, 'show']);
$router->get('/panel/inmuebles/{id}/editar', [PropertyFormController::class, 'edit']);
$router->post('/panel/inmuebles/{id}/editar', [PropertyFormController::class, 'update']);
$router->post('/panel/inmuebles/{id}/disponibilidad', [PropertyFormController::class, 'availability']);
$router->post('/panel/contactos/{type}', [PropertyFormController::class, 'contact']);
$router->post('/panel/media', [PropertyFormController::class, 'media']);

// Acciones por portal
$router->post('/panel/inmuebles/{id}/publicar', [PanelController::class, 'publish']);
$router->post('/panel/inmuebles/{id}/actualizar', [PanelController::class, 'updateInProppit']);
$router->post('/panel/inmuebles/{id}/despublicar', [PanelController::class, 'unpublishInProppit']);
$router->post('/panel/inmuebles/{id}/no-publicar', [PanelController::class, 'unpublishInProppit']);
$router->post('/panel/inmuebles/{id}/destacado', [PanelController::class, 'toggleBoosted']);
$router->post('/panel/inmuebles/{id}/exclusivo', [PanelController::class, 'toggleExclusive']);
$router->post('/panel/inmuebles/{id}/fincaraiz/publicar', [PanelController::class, 'publishInFincaraiz']);
$router->post('/panel/inmuebles/{id}/fincaraiz/actualizar', [PanelController::class, 'updateInFincaraiz']);
$router->post('/panel/inmuebles/{id}/fincaraiz/despublicar', [PanelController::class, 'unpublishInFincaraiz']);
$router->post('/panel/inmuebles/{id}/fincaraiz/verificar', [PanelController::class, 'verifyInFincaraiz']);
$router->post('/panel/inmuebles/{id}/{portal}/automatico', [PanelController::class, 'portalAuto']);
$router->post('/panel/inmuebles/{id}/mercadolibre/{action}', [MercadolibreController::class, 'action']);

// Operaciones, cupos y conexiones
$router->get('/panel/operaciones', [PanelController::class, 'queuePage']);
$router->get('/panel/cola-cron', [PanelController::class, 'queuePage']);
$router->get('/panel/logs', [PanelController::class, 'logsPage']);
$router->get('/panel/estados', [PanelController::class, 'statesPage']);
$router->get('/panel/operacion/estado', [PanelController::class, 'operationStatus']);
$router->get('/panel/cupos', [PanelController::class, 'quotasPage']);
$router->get('/panel/automatizacion', [PanelController::class, 'automationPage']);
$router->get('/panel/conexiones', [PanelController::class, 'automationPage']);
$router->get('/panel/publicados', [PanelController::class, 'publishedPage']);
$router->get('/panel/eliminados', [PanelController::class, 'deletedPage']);
$router->get('/panel/errores', [PanelController::class, 'errorsPage']);
$router->post('/panel/proppit/procesar-cola', [PanelController::class, 'processQueue']);
$router->post('/panel/fincaraiz/procesar-cola', [PanelController::class, 'processFincaraizQueue']);

// Mercado Libre
$router->post('/panel/mercadolibre/conectar', [MercadolibreController::class, 'connect']);
$router->get('/panel/mercadolibre/callback', [MercadolibreController::class, 'callback']);
$router->get('/panel/mercadolibre/estado', [MercadolibreController::class, 'status']);
$router->post('/panel/mercadolibre/paquetes', [MercadolibreController::class, 'packs']);
$router->post('/panel/mercadolibre/procesar-cola', [MercadolibreController::class, 'process']);

// Usuarios
$router->get('/panel/usuarios', [UsersController::class, 'index']);
$router->post('/panel/usuarios', [UsersController::class, 'store']);
$router->post('/panel/usuarios/{id}', [UsersController::class, 'update']);
$router->get('/panel/cuenta', [UsersController::class, 'account']);
$router->post('/panel/cuenta', [UsersController::class, 'changePassword']);

// Medios publicos, API de WordPress y cron
$router->get('/media/fincaraiz/{id}', [MediaController::class, 'fincaraizImage']);
$router->post('/api/inmuebles', [ApiInmuebleController::class, 'store']);
$router->put('/api/inmuebles/{reference_id}', [ApiInmuebleController::class, 'update']);
$router->post('/api/inmuebles/{reference_id}/despublicar', [ApiInmuebleController::class, 'unpublish']);
$router->post('/api/inmuebles/{reference_id}/publicar', [ApiInmuebleController::class, 'publish']);
$router->post('/cron/proppit-sync', [CronController::class, 'sync']);
$router->post('/cron/fincaraiz-sync', [CronController::class, 'syncFincaraiz']);
$router->post('/cron/portales-sync', [CronController::class, 'syncAll']);
$router->post('/cron/mercadolibre-sync', [CronController::class, 'syncMercadolibre']);

$router->dispatch($_SERVER['REQUEST_METHOD'], parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
