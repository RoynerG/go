<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Env;
use App\Core\Response;
use App\Core\Url;
use App\Models\InmuebleRepository;
use App\Models\MercadolibreRepository;
use App\Models\OperationsRepository;
use App\Services\FincaraizSyncService;
use App\Services\ProppitSyncService;
use Throwable;

final class PanelController extends BaseController
{
    private const PER_PAGE = 20;

    public function index(): void
    {
        if (!$this->requireLogin()) return;
        try {
            $repository = new InmuebleRepository();
            $filters = $this->filters();
            $total = $repository->panelCount($filters);
            $totalPages = max(1, (int) ceil($total / self::PER_PAGE));
            $page = min(max(1, (int) ($_GET['page'] ?? 1)), $totalPages);
            $this->page('panel/inmuebles', 'inmuebles', 'Inmuebles', [
                'rows' => $repository->panelRows($filters, $page, self::PER_PAGE),
                'filters' => $filters,
                'options' => $repository->filterOptions(),
                'summary' => $this->summary($repository),
                'pagination' => ['page' => $page, 'per_page' => self::PER_PAGE, 'total' => $total, 'total_pages' => $totalPages],
            ]);
        } catch (Throwable $exception) {
            $this->failPage($exception);
        }
    }

    /** Rutas antiguas: se conservan como accesos directos con filtros del listado. */
    public function publishedPage(): void { $this->legacyList('publicado'); }
    public function deletedPage(): void { $this->legacyList('retirado'); }
    public function errorsPage(): void { $this->legacyList('error'); }

    public function show(string $id): void
    {
        if (!$this->requireLogin()) return;
        $repository = new InmuebleRepository();
        $inmueble = $repository->findFull((int) $id);
        if (!$inmueble) {
            http_response_code(404);
            $this->page('panel/error-inline', 'inmuebles', 'Inmueble no encontrado', ['message' => 'Inmueble no encontrado.']);
            return;
        }
        $ml = new MercadolibreRepository();
        $razones = [];
        if (\App\Services\WordpressClient::configured()) {
            try {
                $razones = (new \App\Services\WordpressClient())->options()['razones'] ?? [];
            } catch (Throwable) {
                // Sin WordPress la razon se escribe a mano.
            }
        }
        $this->page('panel/ficha', 'inmuebles', (string) $inmueble['titulo'], [
            'razones' => $razones,
            'inmueble' => $inmueble,
            'mercadolibre' => $ml->ad((int) $id),
            'mlReady' => $this->mercadolibreReady($ml),
            'fincaraizQuota' => $repository->fincaraizQuotaStatus(),
        ]);
    }

    public function queuePage(): void
    {
        if (!$this->requireLogin()) return;
        try {
            $repository = new InmuebleRepository();
            $this->page('panel/operaciones', 'operaciones', 'Operaciones', [
                'activity' => (new OperationsRepository())->page($_GET),
                'operation' => $this->operation($repository),
            ]);
        } catch (Throwable $exception) {
            $this->failPage($exception);
        }
    }

    public function logsPage(): void
    {
        $_GET['view'] = 'history';
        $this->queuePage();
    }

    public function statesPage(): void
    {
        $_GET['view'] = 'errors';
        $this->queuePage();
    }

    public function automationPage(): void
    {
        if (!$this->requireAdmin()) return;
        try {
            $repository = new InmuebleRepository();
            $this->page('panel/conexiones', 'conexiones', 'Conexiones', ['operation' => $this->operation($repository)]);
        } catch (Throwable $exception) {
            $this->failPage($exception);
        }
    }

    public function quotasPage(): void
    {
        if (!$this->requireLogin()) return;
        try {
            $repository = new InmuebleRepository();
            $ml = new MercadolibreRepository();
            $portal = in_array($_GET['portal'] ?? '', ['fincaraiz', 'proppit'], true) ? $_GET['portal'] : 'fincaraiz';
            $filters = ['sort' => $portal, 'disponibilidad' => 'disponible', 'direccion' => trim((string) ($_GET['q'] ?? ''))];
            $total = $repository->panelCount($filters);
            $pages = max(1, (int) ceil($total / 48));
            $page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
            $this->page('panel/cupos', 'cupos', 'Cupos y portales', [
                'fincaraiz' => $repository->fincaraizQuotaStatus(),
                'proppit' => $repository->proppitQuotaStatus(),
                'mlQueue' => $ml->overview()['queue'],
                'mlReady' => $this->mercadolibreReady($ml),
                'mlConnected' => $ml->account() !== null,
                'portal' => $portal,
                'search' => $filters['direccion'],
                'rows' => $repository->panelRows($filters, $page, 48),
                'pagination' => ['page' => $page, 'pages' => $pages, 'total' => $total],
            ]);
        } catch (Throwable $exception) {
            $this->failPage($exception);
        }
    }

    public function operationStatus(): void
    {
        header('Cache-Control: no-store');
        if (!$this->requireLogin()) return;
        session_write_close();
        try {
            $data = ['ok' => true, 'operation' => $this->operation(new InmuebleRepository())];
            if (isset($_GET['activity'])) {
                $activity = (new OperationsRepository())->page($_GET);
                ob_start();
                Response::view('panel/activity-results', ['activity' => $activity]);
                $data['activity_html'] = ob_get_clean();
            }
            Response::json($data);
        } catch (Throwable $e) {
            Response::json(['ok' => false, 'message' => 'No se pudo consultar la actividad.'], 500);
        }
    }

    public function publish(string $id): void { $this->handleProppitAction((int) $id, 'publish'); }
    public function updateInProppit(string $id): void { $this->handleProppitAction((int) $id, 'update'); }
    public function unpublishInProppit(string $id): void { $this->handleProppitAction((int) $id, 'delete'); }
    public function publishInFincaraiz(string $id): void { $this->handleFincaraizAction((int) $id, 'publish'); }
    public function updateInFincaraiz(string $id): void { $this->handleFincaraizAction((int) $id, 'update'); }
    public function unpublishInFincaraiz(string $id): void { $this->handleFincaraizAction((int) $id, 'pause'); }
    public function verifyInFincaraiz(string $id): void { $this->handleFincaraizAction((int) $id, 'verify'); }
    public function toggleBoosted(string $id): void { $this->handleFlagToggle((int) $id, 'is_boosted', 'Destacado actualizado.'); }
    public function toggleExclusive(string $id): void { $this->handleFlagToggle((int) $id, 'is_exclusive', 'Exclusivo actualizado.'); }

    public function portalAuto(string $id, string $portal): void
    {
        if (!$this->requireLogin() || !$this->requirePost()) return;
        $repository = new InmuebleRepository();
        $ok = in_array($portal, ['proppit', 'fincaraiz'], true) && $repository->setPortalAuto((int) $id, $portal);
        $audit = $ok ? ($portal === 'proppit' ? $repository->refreshProppitQueueFromInmuebles() : $repository->refreshFincaraizQueueFromInmuebles()) : [];
        $this->finish($ok ? 'success' : 'warning', $ok
            ? 'El portal vuelve a modo automatico: el cron decide segun disponibilidad y cupo.'
            : 'El inmueble ya estaba en modo automatico.', ['audit' => $audit]);
    }

    public function processQueue(): void
    {
        if (!$this->requireLogin() || !$this->requirePost()) return;
        session_write_close();
        try {
            $repository = new InmuebleRepository();
            $audit = $repository->refreshProppitQueueFromInmuebles();
            $sync = (new ProppitSyncService())->run(max(1, min(50, (int) ($_POST['limit'] ?? 10))));
            $failed = ($sync['failed'] ?? 0) > 0;
            $this->finish($failed ? 'warning' : 'success', sprintf(
                'Proppit: %d procesados, %d confirmados, %d con error.', $sync['processed'] ?? 0, $sync['synced'] ?? 0, $sync['failed'] ?? 0
            ), ['audit' => $audit, 'sync' => $sync]);
        } catch (Throwable $exception) {
            $this->finish('error', $this->errorMessage($exception, 'No se pudo procesar la cola de Proppit.'));
        }
    }

    public function processFincaraizQueue(): void
    {
        if (!$this->requireLogin() || !$this->requirePost()) return;
        session_write_close();
        try {
            $repository = new InmuebleRepository();
            $service = new FincaraizSyncService();
            $remote = $service->reconcileRemoteListings();
            $audit = $repository->refreshFincaraizQueueFromInmuebles();
            $sync = $service->run(max(1, min(50, (int) ($_POST['limit'] ?? 10))));
            $failed = ($sync['failed'] ?? 0) > 0;
            $this->finish($failed ? 'warning' : 'success', sprintf(
                'Finca Raiz: %d procesados, %d confirmados, %d en verificacion, %d con error.',
                $sync['processed'] ?? 0, $sync['synced'] ?? 0, $sync['queued'] ?? 0, $sync['failed'] ?? 0
            ), ['remote' => $remote, 'audit' => $audit, 'sync' => $sync]);
        } catch (Throwable $exception) {
            $this->finish('error', $this->errorMessage($exception, 'No se pudo procesar la cola de Finca Raiz.'));
        }
    }

    private function handleProppitAction(int $id, string $action): void
    {
        if (!$this->requireLogin() || !$this->requirePost()) return;
        session_write_close();
        try {
            $repository = new InmuebleRepository();
            if (!$repository->queueProppitAction($id, $action)) {
                $this->finish('error', 'No se pudo preparar la accion. Revisa si el inmueble existe o esta no disponible.');
                return;
            }
            $result = (new ProppitSyncService())->runInmueble($id);
            if (($result['failed'] ?? 0) > 0) {
                $this->finish('error', 'Proppit rechazo la accion: ' . ($this->lastError('proppit_ads', $id) ?: 'revisa el detalle del portal.'));
                return;
            }
            $labels = ['publish' => 'publicado', 'update' => 'actualizado', 'delete' => 'despublicado'];
            $this->finish('success', 'Inmueble ' . ($labels[$action] ?? 'sincronizado') . ' en Proppit.');
        } catch (Throwable $exception) {
            $this->finish('error', $this->errorMessage($exception, 'No se pudo conectar con Proppit.'));
        }
    }

    private function handleFincaraizAction(int $id, string $action): void
    {
        if (!$this->requireLogin() || !$this->requirePost()) return;
        session_write_close();
        try {
            $repository = new InmuebleRepository();
            if (!$repository->queueFincaraizAction($id, $action)) {
                $this->finish('error', 'No se pudo preparar la accion para Finca Raiz. Revisa si el inmueble existe o esta no disponible.');
                return;
            }
            $result = (new FincaraizSyncService())->runInmueble($id);
            if (($result['failed'] ?? 0) > 0) {
                $this->finish('error', 'Finca Raiz rechazo la accion: ' . ($this->lastError('fincaraiz_ads', $id) ?: 'revisa el detalle del portal.'));
                return;
            }
            $labels = ['publish' => 'enviado a publicar', 'update' => 'actualizado', 'pause' => 'despublicado', 'verify' => 'verificado', 'activate' => 'reactivado'];
            $suffix = ($result['queued'] ?? 0) > 0 ? ' Finca Raiz lo esta procesando; se verificara en el siguiente ciclo.' : '';
            $this->finish('success', 'Inmueble ' . ($labels[$action] ?? 'sincronizado') . ' en Finca Raiz.' . $suffix);
        } catch (\RuntimeException $exception) {
            $this->finish('error', $exception->getMessage());
        } catch (Throwable $exception) {
            $this->finish('error', $this->errorMessage($exception, 'No se pudo conectar con Finca Raiz.'));
        }
    }

    private function handleFlagToggle(int $id, string $flag, string $message): void
    {
        if (!$this->requireLogin() || !$this->requirePost()) return;
        try {
            $ok = (new InmuebleRepository())->toggleProppitFlag($id, $flag);
            $this->finish($ok ? 'success' : 'error', $ok ? $message . ' Se enviara a Proppit en el siguiente ciclo.' : 'No se pudo actualizar esa opcion.');
        } catch (Throwable $exception) {
            $this->finish('error', $this->errorMessage($exception, 'No se pudo actualizar esa opcion.'));
        }
    }

    private function finish(string $type, string $message, array $extra = []): void
    {
        if ($this->wantsJson()) {
            Response::json(['ok' => $type !== 'error', 'type' => $type, 'message' => $message, 'reload' => true] + $extra, $type === 'error' ? 422 : 200);
            return;
        }
        $this->flash($type, $message);
        $redirect = (string) ($_POST['_redirect'] ?? '');
        if ($redirect === '' || !str_starts_with($redirect, '/') || str_starts_with($redirect, '//')) {
            $redirect = Url::to('/panel/inmuebles');
        }
        header('Location: ' . $redirect);
        exit;
    }

    private function lastError(string $table, int $id): string
    {
        $statement = \App\Core\Database::pdo()->prepare("SELECT last_error FROM {$table} WHERE inmueble_id = ?");
        $statement->execute([$id]);
        return trim((string) $statement->fetchColumn());
    }

    private function filters(): array
    {
        $value = static fn (string $key): string => trim((string) ($_GET[$key] ?? ''));
        $filters = [
            'direccion' => $value('q') ?: $value('direccion'),
            'codigo' => $value('codigo'),
            'tipo_inmueble' => $value('tipo_inmueble'),
            'categoria' => $value('categoria'),
            'destinacion' => $value('destinacion'),
            'barrio' => $value('barrio'),
            'disponibilidad' => $value('disponibilidad'),
            'portal' => in_array($value('portal'), ['proppit', 'fincaraiz', 'mercadolibre'], true) ? $value('portal') : '',
            'estado_portal' => in_array($value('estado_portal'), ['publicado', 'pendiente', 'error', 'retirado', 'sin_publicar'], true) ? $value('estado_portal') : '',
        ];
        // El estado del portal se traduce a los filtros que entiende el repositorio.
        $portal = $filters['portal'];
        if ($portal !== '' && $filters['estado_portal'] !== '') {
            $filters += $this->portalStateFilter($portal, $filters['estado_portal']);
        }
        return $filters;
    }

    private function portalStateFilter(string $portal, string $state): array
    {
        $map = [
            'proppit' => ['publicado' => ['proppit_estado' => 'published'], 'error' => ['proppit_cola' => 'failed'],
                'pendiente' => ['proppit_cola' => 'pending'], 'retirado' => ['proppit_estado' => 'deleted'], 'sin_publicar' => ['proppit_estado' => 'not_sent']],
            'fincaraiz' => ['publicado' => ['fincaraiz_estado' => 'active'], 'error' => ['fincaraiz_cola' => 'failed'],
                'pendiente' => ['fincaraiz_cola' => 'pending'], 'retirado' => ['fincaraiz_estado' => 'disabled'], 'sin_publicar' => ['fincaraiz_estado' => 'not_sent']],
            'mercadolibre' => ['publicado' => ['mercadolibre_estado' => 'active'], 'error' => ['mercadolibre_cola' => 'failed'],
                'pendiente' => ['mercadolibre_cola' => 'pending'], 'retirado' => ['mercadolibre_estado' => 'paused'], 'sin_publicar' => ['mercadolibre_estado' => 'not_sent']],
        ];
        return $map[$portal][$state] ?? [];
    }

    private function legacyList(string $state): void
    {
        $portal = in_array($_GET['portal'] ?? '', ['proppit', 'fincaraiz', 'mercadolibre'], true) ? $_GET['portal'] : 'proppit';
        Url::redirect('/panel/inmuebles?' . http_build_query(['portal' => $portal, 'estado_portal' => $state === 'retirado' ? 'retirado' : $state]));
    }

    private function summary(InmuebleRepository $repository): array
    {
        $operation = $repository->operationSummary();
        $ml = (new MercadolibreRepository())->overview()['queue'] ?? [];
        return [
            'inventory' => $operation['inventory'] ?? [],
            'proppit' => $operation['portals']['proppit']['queue'] ?? [],
            'fincaraiz' => $operation['portals']['fincaraiz']['queue'] ?? [],
            'mercadolibre' => $ml,
        ];
    }

    private function operation(InmuebleRepository $repository): array
    {
        $operation = $repository->operationSummary();
        $mlRepo = new MercadolibreRepository();
        $operation['portals']['mercadolibre'] = $mlRepo->overview();
        $operation['mercadolibre_connected'] = $mlRepo->account() !== null;
        return $operation;
    }

    private function mercadolibreReady(MercadolibreRepository $ml): bool
    {
        return \App\Services\MercadolibreClient::configured() && Env::bool('MERCADOLIBRE_ENABLED') && $ml->account() !== null;
    }

    private function errorMessage(Throwable $exception, string $fallback): string
    {
        return Env::bool('APP_DEBUG', false) ? $exception->getMessage() : $fallback;
    }

    private function failPage(Throwable $exception): void
    {
        http_response_code(500);
        $this->page('panel/error-inline', 'inmuebles', 'Error del panel', [
            'message' => $this->errorMessage($exception, 'No se pudo cargar el panel. Revisa la configuracion de base de datos.'),
        ]);
    }
}
