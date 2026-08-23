<?php
// ============================================================
// RecurrentesController.php — Módulo Tareas Recurrentes
// Sistema Fuentes Bros 2026
// ============================================================

error_reporting(0);
ini_set('display_errors', 0);

if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/acl.php';
require_once __DIR__ . '/../models/RecurrentesModel.php';
require_once __DIR__ . '/../models/CatalogosModel.php';
require_once __DIR__ . '/../core/Controller.php';

require_login();

// Módulo exclusivo de admin y líder — los usuarios trabajan los ciclos
// desde el tablero principal (tareas y subtareas materializadas)
require_role([1, 2]);

$action = $_GET['action'] ?? 'list';

class RecurrentesController extends Controller
{
    // ── TABLERO ───────────────────────────────────────────────────────────────

    public function list($conn): void
    {
        $this->requireLogin();
        $model = new RecurrentesModel($conn);

        // Generar por calendario los ciclos cuya fecha ya llegó
        $model->generarCiclosPendientes();

        $filtros = [
            'frecuencia'   => $_GET['frecuencia']    ?? '',
            'encargado_id' => (int)($_GET['encargado_id'] ?? 0),
            'semaforo'     => $_GET['semaforo']       ?? '',
            'q'            => trim($_GET['q']         ?? ''),
        ];

        $proyectos = $model->getTablero($filtros);
        $usuarios  = $model->getUsuariosAsignables();

        $this->view('recurrentes/list', compact('proyectos', 'usuarios', 'filtros'));
    }

    // ── DETALLE DE INSTANCIA ──────────────────────────────────────────────────

    public function detalle($conn): void
    {
        $this->requireLogin();
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) $this->redirect('/SystemFntsBro/app/controllers/RecurrentesController.php?action=list');

        $model     = new RecurrentesModel($conn);
        $instancia = $model->getInstancia($id);

        if (!$instancia) {
            http_response_code(404);
            $this->view('recurrentes/list', ['proyectos' => [], 'usuarios' => [], 'filtros' => []]);
            return;
        }

        $subtareas = $model->getSubtareasInstancia($id);
        $historial = $model->getHistorial((int)$instancia['recurrente_id']);
        $proxima   = $model->getProximaInstancia((int)$instancia['recurrente_id'], $instancia['fecha_termino']);
        $usuarios  = $model->getUsuariosAsignables();

        $this->view('recurrentes/detalle', compact('instancia', 'subtareas', 'historial', 'proxima', 'usuarios'));
    }

    // ── NUEVA PLANTILLA: FORMULARIO ───────────────────────────────────────────

    public function create($conn): void
    {
        $this->requireLogin();
        require_role([1, 2]);

        $model     = new RecurrentesModel($conn);
        $proyectos = proyectos_listar($conn);
        $grupos    = grupos_listar($conn);
        $usuarios  = $model->getUsuariosAsignables();
        $paquetes  = $model->listarPaquetes();

        $this->view('recurrentes/create', compact('proyectos', 'grupos', 'usuarios', 'paquetes'));
    }

    // ── NUEVA PLANTILLA: GUARDAR ───────────────────────────────────────────────

    public function store($conn): void
    {
        $this->requireLogin();
        require_role([1, 2]);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/SystemFntsBro/app/controllers/RecurrentesController.php?action=create');
        }

        if (!csrf_check($_POST['csrf'] ?? '')) {
            error_app('CSRF inválido en RecurrentesController::store', 'Solicitud inválida.', 403);
        }

        $nombre       = trim($_POST['nombre'] ?? '');
        $descripcion  = trim($_POST['descripcion'] ?? '');
        $proyectoId   = (int)($_POST['proyecto_id'] ?? 0);
        $grupoId      = (int)($_POST['grupo_id'] ?? 0);
        $paqueteId    = (int)($_POST['paquete_id'] ?? 0);
        $frecuencia   = $_POST['frecuencia'] ?? '';
        $duracionDias = (int)($_POST['duracion_dias'] ?? 0);
        $encargadoId  = (int)($_POST['encargado_id'] ?? 0);
        $prioridad    = in_array($_POST['prioridad'] ?? '', ['Normal', 'Importante', 'Alta'], true)
                        ? $_POST['prioridad'] : 'Normal';
        $fechaInicio  = $_POST['fecha_inicio'] ?? '';
        $participantes = array_map('intval', (array)($_POST['participantes'] ?? []));

        $freqValidas = ['diaria', 'semanal', 'quincenal', 'mensual', 'trimestral', 'semestral', 'anual'];

        if ($nombre === '' || $proyectoId <= 0 || !in_array($frecuencia, $freqValidas, true)
            || $duracionDias <= 0 || $encargadoId <= 0 || $fechaInicio === '') {
            error_app('Datos inválidos al crear plantilla recurrente', 'Completa todos los campos obligatorios.', 400);
        }

        $subNombres = $_POST['sub_nombre'] ?? [];
        $subEncs    = $_POST['sub_encargado'] ?? [];
        $subtareas  = [];
        foreach ($subNombres as $i => $subNombre) {
            $subtareas[] = [
                'nombre'       => trim($subNombre),
                'encargado_id' => (int)($subEncs[$i] ?? 0),
            ];
        }

        $model = new RecurrentesModel($conn);
        $model->crearPlantilla([
            'nombre'        => $nombre,
            'descripcion'   => $descripcion,
            'proyecto_id'   => $proyectoId,
            'grupo_id'      => $grupoId,
            'paquete_id'    => $paqueteId,
            'frecuencia'    => $frecuencia,
            'duracion_dias' => $duracionDias,
            'encargado_id'  => $encargadoId,
            'prioridad'     => $prioridad,
            'participantes' => $participantes,
            'creado_por'    => (int)($_SESSION['usuario_id'] ?? 0),
            'fecha_inicio'  => $fechaInicio,
        ], $subtareas);

        $this->redirect('/SystemFntsBro/app/controllers/RecurrentesController.php?action=list');
    }

    // ── AJAX: CERRAR INSTANCIA ────────────────────────────────────────────────

    public function ajax_cerrar($conn): void
    {
        $this->requireLogin();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'msg' => 'Método inválido']);
            exit;
        }

        $instanciaId = (int)($_POST['instancia_id'] ?? 0);
        $notas       = trim($_POST['notas'] ?? '');
        $usuarioId   = (int)($_SESSION['usuario_id'] ?? 0);

        if ($instanciaId <= 0) {
            echo json_encode(['ok' => false, 'msg' => 'ID inválido']);
            exit;
        }

        $model = new RecurrentesModel($conn);

        // Verificar que el usuario puede cerrar (admin, líder, o encargado de la instancia)
        $inst = $model->getInstancia($instanciaId);
        $rid  = (int)($_SESSION['rol_id'] ?? 0);
        if (!$inst || ($rid === 3 && (int)$inst['encargado_id'] !== $usuarioId)) {
            echo json_encode(['ok' => false, 'msg' => 'Sin permiso']);
            exit;
        }

        $ok = $model->cerrarInstancia($instanciaId, $usuarioId, $notas);
        echo json_encode(['ok' => $ok, 'msg' => $ok ? 'Instancia cerrada' : 'Error al cerrar']);
        exit;
    }

    // ── AJAX: REASIGNAR ENCARGADO ─────────────────────────────────────────────

    public function ajax_reasignar($conn): void
    {
        $this->requireLogin();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'msg' => 'Método inválido']);
            exit;
        }

        $instanciaId = (int)($_POST['instancia_id']  ?? 0);
        $nuevoEncId  = (int)($_POST['encargado_id']   ?? 0);
        $alcance     = in_array($_POST['alcance'] ?? '', ['puntual', 'permanente'])
                       ? $_POST['alcance'] : 'puntual';
        $rid         = (int)($_SESSION['rol_id'] ?? 0);

        if ($instanciaId <= 0 || $nuevoEncId <= 0) {
            echo json_encode(['ok' => false, 'msg' => 'Parámetros inválidos']);
            exit;
        }

        // Solo admin y líder pueden reasignar
        if ($rid === 3) {
            echo json_encode(['ok' => false, 'msg' => 'Sin permiso']);
            exit;
        }

        $model = new RecurrentesModel($conn);
        $ok    = $model->reasignarEncargado($instanciaId, $nuevoEncId, $alcance);
        echo json_encode(['ok' => $ok]);
        exit;
    }

    // ── AJAX: ELIMINAR INSTANCIA ──────────────────────────────────────────────

    public function ajax_eliminar($conn): void
    {
        $this->requireLogin();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'msg' => 'Método inválido']);
            exit;
        }

        $rid = (int)($_SESSION['rol_id'] ?? 0);
        if ($rid === 3) {
            echo json_encode(['ok' => false, 'msg' => 'Sin permiso']);
            exit;
        }

        $instanciaId = (int)($_POST['instancia_id'] ?? 0);
        if ($instanciaId <= 0) {
            echo json_encode(['ok' => false, 'msg' => 'ID inválido']);
            exit;
        }

        $model = new RecurrentesModel($conn);
        $ok    = $model->eliminarInstancia($instanciaId);
        echo json_encode(['ok' => $ok, 'msg' => $ok ? 'Eliminada' : 'Error al eliminar']);
        exit;
    }

    // ── AJAX: ELIMINAR TAREA RECURRENTE COMPLETA (plantilla + todos los ciclos) ─

    public function ajax_eliminar_plantilla($conn): void
    {
        $this->requireLogin();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'msg' => 'Método inválido']);
            exit;
        }

        $rid = (int)($_SESSION['rol_id'] ?? 0);
        if ($rid === 3) {
            echo json_encode(['ok' => false, 'msg' => 'Sin permiso']);
            exit;
        }

        $recurrenteId = (int)($_POST['recurrente_id'] ?? 0);
        if ($recurrenteId <= 0) {
            echo json_encode(['ok' => false, 'msg' => 'ID inválido']);
            exit;
        }

        $model = new RecurrentesModel($conn);
        $ok    = $model->eliminarPlantilla($recurrenteId);
        echo json_encode(['ok' => $ok, 'msg' => $ok ? 'Tarea recurrente eliminada por completo' : 'Error al eliminar']);
        exit;
    }

    // ── AJAX: SUBTAREAS DEL EXPAND (listado rápido) ───────────────────────────

    public function ajax_subs($conn): void
    {
        $this->requireLogin();
        header('Content-Type: application/json');

        $id    = (int)($_GET['id'] ?? 0);
        $model = new RecurrentesModel($conn);
        $subs  = $model->getSubtareasInstancia($id);

        echo json_encode(array_map(fn($s) => [
            'id'               => $s['id'],
            'nombre'           => $s['nombre'],
            'estado'           => $s['estado'],
            'encargado_id'     => (int)($s['encargado_id'] ?? 0),
            'encargado_nombre' => $s['encargado_nombre'] ?? '—',
            'fecha_termino'    => $s['tablero_fecha_termino']
                                  ? date('d/m/Y', strtotime($s['tablero_fecha_termino'])) : null,
        ], $subs));
        exit;
    }

    // ── AJAX: CREAR SUBTAREA DEL CICLO ────────────────────────────────────────

    public function ajax_sub_crear($conn): void
    {
        $this->requireLogin();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'msg' => 'Método inválido']);
            exit;
        }

        $instanciaId = (int)($_POST['instancia_id'] ?? 0);
        $nombre      = trim($_POST['nombre'] ?? '');
        $encargadoId = (int)($_POST['encargado_id'] ?? 0);

        if ($instanciaId <= 0 || $nombre === '') {
            echo json_encode(['ok' => false, 'msg' => 'Datos incompletos']);
            exit;
        }

        $model = new RecurrentesModel($conn);

        // Permiso: admin/líder, o encargado del ciclo
        $inst = $model->getInstancia($instanciaId);
        $rid  = (int)($_SESSION['rol_id'] ?? 0);
        $uid  = (int)($_SESSION['usuario_id'] ?? 0);
        if (!$inst || ($rid === 3 && (int)$inst['encargado_id'] !== $uid)) {
            echo json_encode(['ok' => false, 'msg' => 'Sin permiso']);
            exit;
        }

        echo json_encode($model->crearSubtareaCiclo($instanciaId, $nombre, $encargadoId, $uid));
        exit;
    }

    // ── AJAX: ACTIVAR / DESACTIVAR SUBTAREA DEL CICLO ─────────────────────────

    public function ajax_sub_activo($conn): void
    {
        $this->requireLogin();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'msg' => 'Método inválido']);
            exit;
        }

        // Solo admin y líder pueden activar/desactivar (afecta la plantilla)
        $rid = (int)($_SESSION['rol_id'] ?? 0);
        if ($rid === 3) {
            echo json_encode(['ok' => false, 'msg' => 'Sin permiso']);
            exit;
        }

        $subRecId = (int)($_POST['subtarea_id'] ?? 0);
        if ($subRecId <= 0) {
            echo json_encode(['ok' => false, 'msg' => 'ID inválido']);
            exit;
        }

        $model = new RecurrentesModel($conn);
        echo json_encode($model->toggleActivoSubtareaCiclo($subRecId));
        exit;
    }

    // ── AJAX: ELIMINAR SUBTAREA DEL CICLO (permanente) ────────────────────────

    public function ajax_sub_eliminar($conn): void
    {
        $this->requireLogin();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'msg' => 'Método inválido']);
            exit;
        }

        // Solo admin y líder (afecta plantilla, ciclos futuros y tablero)
        $rid = (int)($_SESSION['rol_id'] ?? 0);
        if ($rid === 3) {
            echo json_encode(['ok' => false, 'msg' => 'Sin permiso']);
            exit;
        }

        $subRecId = (int)($_POST['subtarea_id'] ?? 0);
        if ($subRecId <= 0) {
            echo json_encode(['ok' => false, 'msg' => 'ID inválido']);
            exit;
        }

        $model = new RecurrentesModel($conn);
        echo json_encode($model->eliminarSubtareaCiclo($subRecId));
        exit;
    }

    // ── AJAX: REASIGNAR ENCARGADO DE SUBTAREA ─────────────────────────────────

    public function ajax_sub_reasignar($conn): void
    {
        $this->requireLogin();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'msg' => 'Método inválido']);
            exit;
        }

        // Solo admin y líder (afecta la plantilla y ciclos futuros)
        $rid = (int)($_SESSION['rol_id'] ?? 0);
        if ($rid === 3) {
            echo json_encode(['ok' => false, 'msg' => 'Sin permiso']);
            exit;
        }

        $subRecId = (int)($_POST['subtarea_id']  ?? 0);
        $nuevoEnc = (int)($_POST['encargado_id'] ?? 0);
        if ($subRecId <= 0 || $nuevoEnc <= 0) {
            echo json_encode(['ok' => false, 'msg' => 'Parámetros inválidos']);
            exit;
        }

        $model = new RecurrentesModel($conn);
        echo json_encode($model->reasignarSubtareaCiclo($subRecId, $nuevoEnc));
        exit;
    }

    // ── AJAX: TOGGLE SUBTAREA ─────────────────────────────────────────────────

    public function ajax_toggle_sub($conn): void
    {
        $this->requireLogin();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false]);
            exit;
        }

        $subtareaId = (int)($_POST['subtarea_id'] ?? 0);
        $usuarioId  = (int)($_SESSION['usuario_id'] ?? 0);

        if ($subtareaId <= 0) {
            echo json_encode(['ok' => false, 'msg' => 'ID inválido']);
            exit;
        }

        $model  = new RecurrentesModel($conn);
        $result = $model->toggleSubtarea($subtareaId, $usuarioId);
        echo json_encode($result);
        exit;
    }

    // ════════════════════════════════════════════════════════════════════════
    // SECCIÓN 3.1 · CATÁLOGO DE PAQUETES DE TAREAS RECURRENTES
    // ════════════════════════════════════════════════════════════════════════

    // ── VISTA: LISTADO / ADMINISTRACIÓN DE PAQUETES ───────────────────────────

    public function paquetes($conn): void
    {
        $this->requireLogin();
        require_role([1, 2]);

        $model    = new RecurrentesModel($conn);
        $paquetes = $model->listarPaquetes(false); // incluye inactivos para poder reactivarlos

        $this->view('recurrentes/paquetes', compact('paquetes'));
    }

    // ── VISTA: DETALLE / EDICIÓN DE UN PAQUETE ─────────────────────────────────

    public function paquete_detalle($conn): void
    {
        $this->requireLogin();
        require_role([1, 2]);

        $id = (int)($_GET['id'] ?? 0);
        $model   = new RecurrentesModel($conn);
        $paquete = $model->getPaquete($id);

        if (!$paquete) {
            $this->redirect('/SystemFntsBro/app/controllers/RecurrentesController.php?action=paquetes');
        }

        $etiquetaFrecuencia = [
            'diaria' => 'Diaria', 'semanal' => 'Semanal', 'quincenal' => 'Quincenal',
            'mensual' => 'Mensual', 'trimestral' => 'Trimestral',
            'semestral' => 'Semestral', 'anual' => 'Anual',
        ];

        $this->view('recurrentes/paquete_detalle', compact('paquete', 'etiquetaFrecuencia'));
    }

    // ── GUARDAR: NUEVO PAQUETE ─────────────────────────────────────────────────

    public function paquete_store($conn): void
    {
        $this->requireLogin();
        require_role([1, 2]);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/SystemFntsBro/app/controllers/RecurrentesController.php?action=paquetes');
        }
        if (!csrf_check($_POST['csrf'] ?? '')) {
            error_app('CSRF inválido en RecurrentesController::paquete_store', 'Solicitud inválida.', 403);
        }

        $nombre       = trim($_POST['nombre'] ?? '');
        $descripcion  = trim($_POST['descripcion'] ?? '');
        $subtareas    = array_map('trim', (array)($_POST['sub_nombre'] ?? []));

        if ($nombre === '') {
            error_app('Nombre de paquete vacío', 'El paquete necesita un nombre.', 400);
        }

        $model = new RecurrentesModel($conn);
        $model->crearPaquete($nombre, $descripcion ?: null, $subtareas, (int)($_SESSION['usuario_id'] ?? 0));

        $this->redirect('/SystemFntsBro/app/controllers/RecurrentesController.php?action=paquetes');
    }

    // ── GUARDAR: EDITAR DATOS DEL PAQUETE ──────────────────────────────────────

    public function paquete_editar($conn): void
    {
        $this->requireLogin();
        require_role([1, 2]);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/SystemFntsBro/app/controllers/RecurrentesController.php?action=paquetes');
        }
        if (!csrf_check($_POST['csrf'] ?? '')) {
            error_app('CSRF inválido', 'Solicitud inválida.', 403);
        }

        $id           = (int)($_POST['id'] ?? 0);
        $nombre       = trim($_POST['nombre'] ?? '');
        $descripcion  = trim($_POST['descripcion'] ?? '');

        $model = new RecurrentesModel($conn);
        $model->editarPaquete($id, $nombre, $descripcion ?: null);

        $this->redirect('/SystemFntsBro/app/controllers/RecurrentesController.php?action=paquete_detalle&id=' . $id);
    }

    // ── AJAX: ACTIVAR / DESACTIVAR PAQUETE ─────────────────────────────────────

    public function ajax_paquete_activo($conn): void
    {
        $this->requireLogin();
        header('Content-Type: application/json');
        require_role([1, 2]);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'msg' => 'Método inválido']);
            exit;
        }

        $id = (int)($_POST['paquete_id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['ok' => false, 'msg' => 'ID inválido']);
            exit;
        }

        $model = new RecurrentesModel($conn);
        echo json_encode($model->toggleActivoPaquete($id));
        exit;
    }

    // ── AJAX: ELIMINAR PAQUETE ──────────────────────────────────────────────────

    public function ajax_paquete_eliminar($conn): void
    {
        $this->requireLogin();
        header('Content-Type: application/json');
        require_role([1, 2]);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'msg' => 'Método inválido']);
            exit;
        }

        $id = (int)($_POST['paquete_id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['ok' => false, 'msg' => 'ID inválido']);
            exit;
        }

        $model = new RecurrentesModel($conn);
        $ok    = $model->eliminarPaquete($id);
        echo json_encode(['ok' => $ok, 'msg' => $ok ? 'Eliminado' : 'Error al eliminar']);
        exit;
    }

    // ── AJAX: AGREGAR SUBTAREA AL CATÁLOGO DE UN PAQUETE ───────────────────────

    public function ajax_paquete_sub_crear($conn): void
    {
        $this->requireLogin();
        header('Content-Type: application/json');
        require_role([1, 2]);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'msg' => 'Método inválido']);
            exit;
        }

        $paqueteId = (int)($_POST['paquete_id'] ?? 0);
        $nombre    = trim($_POST['nombre'] ?? '');

        $model = new RecurrentesModel($conn);
        echo json_encode($model->agregarSubtareaPaquete($paqueteId, $nombre));
        exit;
    }

    // ── AJAX: EDITAR SUBTAREA DEL CATÁLOGO ─────────────────────────────────────

    public function ajax_paquete_sub_editar($conn): void
    {
        $this->requireLogin();
        header('Content-Type: application/json');
        require_role([1, 2]);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'msg' => 'Método inválido']);
            exit;
        }

        $subId  = (int)($_POST['sub_id'] ?? 0);
        $nombre = trim($_POST['nombre'] ?? '');

        $model = new RecurrentesModel($conn);
        $ok    = $model->editarSubtareaPaquete($subId, $nombre);
        echo json_encode(['ok' => $ok]);
        exit;
    }

    // ── AJAX: ELIMINAR SUBTAREA DEL CATÁLOGO ───────────────────────────────────

    public function ajax_paquete_sub_eliminar($conn): void
    {
        $this->requireLogin();
        header('Content-Type: application/json');
        require_role([1, 2]);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'msg' => 'Método inválido']);
            exit;
        }

        $subId = (int)($_POST['sub_id'] ?? 0);
        $model = new RecurrentesModel($conn);
        $ok    = $model->eliminarSubtareaPaquete($subId);
        echo json_encode(['ok' => $ok]);
        exit;
    }

    // ── AJAX: OBTENER SUBTAREAS DE UN PAQUETE (para el selector al crear) ─────

    public function ajax_paquete_subs($conn): void
    {
        $this->requireLogin();
        header('Content-Type: application/json');

        $id    = (int)($_GET['id'] ?? 0);
        $model = new RecurrentesModel($conn);
        $paquete = $model->getPaquete($id);

        if (!$paquete) {
            echo json_encode(['ok' => false, 'msg' => 'No encontrado']);
            exit;
        }

        echo json_encode([
            'ok' => true,
            'nombre' => $paquete['nombre'],
            'subtareas' => array_map(fn($s) => $s['nombre'], $paquete['subtareas']),
        ]);
        exit;
    }
}

// ── DISPATCH ──────────────────────────────────────────────────────────────────
$controller = new RecurrentesController();

$allowed = [
    'list', 'detalle', 'create', 'store', 'ajax_cerrar', 'ajax_reasignar', 'ajax_toggle_sub', 'ajax_subs',
    'ajax_eliminar', 'ajax_eliminar_plantilla', 'ajax_sub_crear', 'ajax_sub_activo', 'ajax_sub_reasignar', 'ajax_sub_eliminar',
    // Sección 3.1 · Catálogo de paquetes
    'paquetes', 'paquete_detalle', 'paquete_store', 'paquete_editar',
    'ajax_paquete_activo', 'ajax_paquete_eliminar', 'ajax_paquete_sub_crear',
    'ajax_paquete_sub_editar', 'ajax_paquete_sub_eliminar', 'ajax_paquete_subs',
];
if (!in_array($action, $allowed, true)) {
    http_response_code(404);
    exit;
}

$controller->$action($conn);
