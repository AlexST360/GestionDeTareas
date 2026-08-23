<?php
// ============================================================
// Controlador de Tareas - Sistema Fuentes Bros (2026)
// Sprint: Roles / Permisos + Participantes + Asignado a + Catálogos Normalizados
// ============================================================

error_reporting(0);
ini_set('display_errors', 0);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Dependencias
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/acl.php';
require_once __DIR__ . '/../models/TareasModel.php';
require_once __DIR__ . '/../models/CatalogosModel.php';
require_once __DIR__ . '/../core/Controller.php';
require_once __DIR__ . '/../models/SubtareasModel.php';
require_once __DIR__ . '/../helpers/mailer.php';

// Sesión nueva obligatoria
require_login();

// Migración segura: añadir subtarea_id a adjuntos si no existe
try { $conn->query("ALTER TABLE adjuntos ADD COLUMN subtarea_id INT NULL DEFAULT NULL"); } catch (Throwable $e) { /* columna ya existe */ }
// Migración segura: añadir creado_por a tareas si no existe
try { $conn->query("ALTER TABLE tareas ADD COLUMN creado_por INT NULL DEFAULT NULL"); } catch (Throwable $e) { /* columna ya existe */ }

// Migración segura: añadir imagen_nombre a comentarios si no existe
try { $conn->query("ALTER TABLE comentarios ADD COLUMN imagen_nombre VARCHAR(255) NULL DEFAULT NULL"); } catch (Throwable $e) { /* columna ya existe */ }

// Migración segura: crear tabla notificaciones si no existe
try {
    $conn->query("CREATE TABLE IF NOT EXISTS notificaciones (
        id INT AUTO_INCREMENT PRIMARY KEY,
        usuario_id INT NOT NULL,
        tipo ENUM('comentario','asignacion','cambio_fecha') NOT NULL,
        tarea_id INT NULL,
        comentario_id INT NULL DEFAULT NULL,
        mensaje VARCHAR(255) NOT NULL,
        leida TINYINT(1) NOT NULL DEFAULT 0,
        creada_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_usuario (usuario_id),
        KEY idx_tarea (tarea_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Throwable $e) { /* tabla ya existe */ }
// Migración segura: agregar comentario_id a notificaciones si no existe
try { $conn->query("ALTER TABLE notificaciones ADD COLUMN comentario_id INT NULL DEFAULT NULL"); } catch (Throwable $e) { /* columna ya existe */ }
// Migración segura: agregar subtarea_id a notificaciones si no existe
try { $conn->query("ALTER TABLE notificaciones ADD COLUMN subtarea_id INT NULL DEFAULT NULL"); } catch (Throwable $e) { /* columna ya existe */ }
// Migración segura: ampliar ENUM notificaciones con 'archivo'
try { $conn->query("ALTER TABLE notificaciones MODIFY COLUMN tipo ENUM('comentario','asignacion','cambio_fecha','archivo') NOT NULL"); } catch (Throwable $e) { /* ya existe */ }

// Migración segura: crear tabla adjuntos_vistos si no existe
try {
    $conn->query("CREATE TABLE IF NOT EXISTS adjuntos_vistos (
        user_id INT NOT NULL,
        tarea_id INT NOT NULL,
        last_seen_adjunto_id INT NOT NULL DEFAULT 0,
        PRIMARY KEY (user_id, tarea_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Throwable $e) { /* tabla ya existe */ }

// Acción actual (por defecto: list)
$action = $_GET['action'] ?? 'list';
// ============================================================
// Usuarios asignables (Admin/Líder)
// ============================================================
function usuarios_asignables(mysqli $conn): array
{
    $rid = (int)($_SESSION['rol_id'] ?? 0);

    // Admin: todos
    if ($rid === 1) {
        $res = $conn->query("SELECT id, nombre FROM usuarios ORDER BY nombre ASC");
        return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    }

    // Líder: todos (rápido / sin gestión de equipos)
    if ($rid === 2) {
        $res = $conn->query("SELECT id, nombre FROM usuarios ORDER BY nombre ASC");
        return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    }

    // Usuario: no asigna
    return [];
}

// ============================================================
// Usuarios permitidos para asignar/reasignar una SUBTAREA
// (participantes de la tarea padre + su encargado; si no es
//  admin/líder, solo él mismo)
// ============================================================
function usuarios_permitidos_subtarea(mysqli $conn, array $tarea, bool $es_admin_lider, int $miId): array
{
    $tarea_id = (int)($tarea['id'] ?? 0);

    if (!$es_admin_lider) {
        $stmtMe = $conn->prepare("SELECT id, nombre FROM usuarios WHERE id = ? LIMIT 1");
        $stmtMe->bind_param("i", $miId);
        $stmtMe->execute();
        $rowMe = $stmtMe->get_result()->fetch_assoc();
        $stmtMe->close();
        return $rowMe ? [$rowMe] : [];
    }

    $stmtU = $conn->prepare("
        SELECT u.id, u.nombre
        FROM tarea_participantes tp
        INNER JOIN usuarios u ON u.id = tp.usuario_id
        WHERE tp.tarea_id = ?
        ORDER BY u.nombre ASC
    ");
    $stmtU->bind_param("i", $tarea_id);
    $stmtU->execute();
    $usuarios_permitidos = $stmtU->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtU->close();

    $enc_id = (int)($tarea['asignado_a'] ?? 0);
    if ($enc_id > 0) {
        $ya = false;
        foreach ($usuarios_permitidos as $u) {
            if ((int)$u['id'] === $enc_id) { $ya = true; break; }
        }
        if (!$ya) {
            $stmtE = $conn->prepare("SELECT id, nombre FROM usuarios WHERE id = ? LIMIT 1");
            $stmtE->bind_param("i", $enc_id);
            $stmtE->execute();
            $rowE = $stmtE->get_result()->fetch_assoc();
            $stmtE->close();
            if ($rowE) $usuarios_permitidos[] = $rowE;
        }
    }

    return $usuarios_permitidos;
}

function validar_asignado_a(mysqli $conn, ?int $asignado_a): ?int
{
    if (!$asignado_a || $asignado_a <= 0) return null;

    foreach (usuarios_asignables($conn) as $u) {
        if ((int)$u['id'] === (int)$asignado_a) {
            return (int)$asignado_a;
        }
    }

    // intentó asignar a alguien fuera de lo permitido
    return null;
}

// ============================================================
// Helpers internos (control real por tarea)
// ============================================================
function tarea_es_visible_para_usuario(mysqli $conn, array $tarea): bool
{
    $uid = (int)($_SESSION['usuario_id'] ?? 0);
    $rid = (int)($_SESSION['rol_id'] ?? 0);

    if ($uid <= 0 || $rid <= 0) return false;

    // Admin ve todo
    if ($rid === 1) return true;

    $tarea_id = (int)($tarea['id'] ?? 0);
    if ($tarea_id <= 0) return false;

    $asignado = (int)($tarea['asignado_a'] ?? 0);

    // Usuario: ve si es responsable o participante
    if ($rid === 3) {
        if ($asignado === $uid) return true;

        $stmt = $conn->prepare("SELECT 1 FROM tarea_participantes WHERE tarea_id=? AND usuario_id=? LIMIT 1");
        $stmt->bind_param("ii", $tarea_id, $uid);
        $stmt->execute();
        $res = $stmt->get_result();
        $ok  = ($res && $res->num_rows > 0);
        $stmt->close();

        return $ok;
    }

    // Líder: puede ver si la tarea es de su equipo (mismo criterio que list())
    // - El responsable (asignado_a) es el Líder mismo o un usuario con leader_id = $uid
    // - O el Líder / alguien de su equipo aparece como participante
    if ($rid === 2) {
        // ¿Soy yo el responsable?
        if ($asignado === $uid) return true;

        // ¿El responsable es un miembro de mi equipo?
        $stmt = $conn->prepare("SELECT 1 FROM usuarios WHERE id = ? AND leader_id = ? LIMIT 1");
        $stmt->bind_param("ii", $asignado, $uid);
        $stmt->execute();
        $ok = ($stmt->get_result()->num_rows > 0);
        $stmt->close();
        if ($ok) return true;

        // ¿Yo o alguien de mi equipo es participante?
        $stmt = $conn->prepare("
            SELECT 1 FROM tarea_participantes tp
            JOIN usuarios u ON u.id = tp.usuario_id
            WHERE tp.tarea_id = ?
              AND (u.id = ? OR u.leader_id = ?)
            LIMIT 1
        ");
        $stmt->bind_param("iii", $tarea_id, $uid, $uid);
        $stmt->execute();
        $ok = ($stmt->get_result()->num_rows > 0);
        $stmt->close();

        return $ok;
    }

    return false;
}

function tarea_requiere_visibilidad(mysqli $conn, int $tarea_id): array
{
    $tarea = tarea_por_id($conn, $tarea_id);
    if (!$tarea || !is_array($tarea)) {
        error_app("Tarea no existe", "La tarea no existe.", 404);
    }

    if (!tarea_es_visible_para_usuario($conn, $tarea)) {
        header("Location: /SystemFntsBro/views/panel.php");
        exit;
    }

    return $tarea;
}

// ============================================================
// Clase Controller
// ============================================================
class TareasController extends Controller
{
    public function list($conn)
    {
        // Guardar URL actual en sesión para que el detalle pueda volver aquí
        $_SESSION['tareas_list_url'] = '/SystemFntsBro/app/controllers/TareasController.php'
            . (empty($_SERVER['QUERY_STRING']) ? '?action=list' : '?' . $_SERVER['QUERY_STRING']);

        // Ciclos recurrentes: generar por calendario los que ya deben existir,
        // para que aparezcan en el tablero aunque nadie abra el módulo recurrentes
        require_once __DIR__ . '/../models/RecurrentesModel.php';
        (new RecurrentesModel($conn))->generarCiclosPendientes();

        $q    = $_GET['q'] ?? null;
        $view = $_GET['view'] ?? 'activas';

        $rid = (int)($_SESSION['rol_id'] ?? 0);
        $uid = (int)($_SESSION['usuario_id'] ?? 0);

        $where  = [];
        $params = [];
        $types  = "";

        if ($view === 'terminadas') {
            $where[] = "t.estado = 'Terminado'";
        } else {
            $where[] = "t.estado != 'Terminado'";
            $view = 'activas';
        }

        if ($rid === 3) {
            $where[] = "(
                t.asignado_a = ?
                OR t.id IN (
                    SELECT tarea_id
                    FROM tarea_participantes
                    WHERE usuario_id = ?
                )
            )";
            $types  .= "ii";
            $params[] = $uid;
            $params[] = $uid;

        } elseif ($rid === 2) {
            $where[] = "(
                t.asignado_a IN (
                    SELECT id
                    FROM usuarios
                    WHERE leader_id = ? OR id = ?
                )
                OR t.id IN (
                    SELECT tp.tarea_id
                    FROM tarea_participantes tp
                    JOIN usuarios u2 ON u2.id = tp.usuario_id
                    WHERE u2.leader_id = ? OR u2.id = ?
                )
            )";
            $types  .= "iiii";
            $params[] = $uid;
            $params[] = $uid;
            $params[] = $uid;
            $params[] = $uid;
        }

        //  FIX: eran 3 LIKE, no 4
        if ($q) {
            $like = "%" . $q . "%";
            $where[] = "(
                t.proyecto_nombre LIKE ?
                OR t.descripcion LIKE ?
                OR t.grupo LIKE ?
            )";
            $types  .= "sss";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        // Filtro encargado
        $filtro_encargado = (int)($_GET['filtro_encargado'] ?? 0);
        if ($filtro_encargado > 0) {
            $where[]   = "t.asignado_a = ?";
            $types    .= "i";
            $params[]  = $filtro_encargado;
        }

        // Filtro proyecto (por proyecto_id del catálogo)
        $filtro_proyecto = (int)($_GET['filtro_proyecto'] ?? 0);
        if ($filtro_proyecto > 0) {
            $where[]   = "t.proyecto_id = ?";
            $types    .= "i";
            $params[]  = $filtro_proyecto;
        }

        // Filtro grupo (por grupo_id del catálogo)
        $filtro_grupo = (int)($_GET['filtro_grupo'] ?? 0);
        if ($filtro_grupo > 0) {
            $where[]   = "t.grupo_id = ?";
            $types    .= "i";
            $params[]  = $filtro_grupo;
        }

        // Filtro estado (solo en vista activas — en terminadas ya hay WHERE fijo)
        $estados_validos = ['Pendiente', 'Asignado', 'En curso', 'Listo', 'Pausado'];
        $filtro_estado = trim($_GET['filtro_estado'] ?? '');
        if ($view === 'activas' && $filtro_estado !== '' && in_array($filtro_estado, $estados_validos, true)) {
            $where[]   = "t.estado = ?";
            $types    .= "s";
            $params[]  = $filtro_estado;
        }

        // Filtro año (por fecha_termino)
        $filtro_anio = (int)($_GET['filtro_anio'] ?? 0);
        if ($filtro_anio > 2000) {
            $where[]   = "YEAR(t.fecha_termino) = ?";
            $types    .= "i";
            $params[]  = $filtro_anio;
        }

        $sql = "SELECT t.*, u.nombre AS asignado_nombre FROM tareas t LEFT JOIN usuarios u ON u.id = t.asignado_a";
        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " ORDER BY t.fecha_termino ASC, t.id DESC";

        // Datos para los selects de filtros
        $usuarios_filtro  = $conn->query("SELECT id, nombre FROM usuarios ORDER BY nombre ASC");
        $proyectos_filtro = $conn->query("SELECT id, nombre FROM proyectos WHERE activo = 1 ORDER BY nombre ASC");
        $grupos_filtro    = $conn->query("SELECT id, nombre FROM grupos WHERE activo = 1 ORDER BY nombre ASC");

        $stmt = $conn->prepare($sql);
        if (!$stmt) error_app("Error SQL: ".$conn->error, "Error interno del servidor.", 500);

        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }

        $stmt->execute();
        $tareas = $stmt->get_result(); // mysqli_result (tu vista sigue igual)
        $stmt->close();

        // ============================
        // NOTIF NIVEL 1: unreadCounts por tarea (comentarios nuevos)
        // - Cuenta comentarios con id > last_seen_comment_id
        // - Se calcula solo para las tareas del listado (para rendimiento)
        // ============================
        $unreadCounts   = [];
        $unreadAdjuntos = [];
        $uidNotif = (int)($_SESSION['usuario_id'] ?? 0);

        if ($tareas && $tareas instanceof mysqli_result && $tareas->num_rows > 0 && $uidNotif > 0) {

            // Sacar IDs sin romper el while del view
            $tareaIds = [];
            while ($rowTmp = $tareas->fetch_assoc()) {
                $tid = (int)($rowTmp['id'] ?? 0);
                if ($tid > 0) $tareaIds[] = $tid;
            }

            // volver al inicio para que la vista pueda iterar normal
            $tareas->data_seek(0);

            $tareaIds = array_values(array_unique($tareaIds));

            if (!empty($tareaIds)) {
                $in = implode(',', array_map('intval', $tareaIds));

                // Comentarios no vistos
                $sqlUnread = "
                    SELECT c.tarea_id, COUNT(*) AS unread_count
                    FROM comentarios c
                    LEFT JOIN comentarios_vistos v
                      ON v.tarea_id = c.tarea_id AND v.user_id = ?
                    WHERE c.tarea_id IN ($in)
                      AND c.id > COALESCE(v.last_seen_comment_id, 0)
                    GROUP BY c.tarea_id
                ";
                $stmtU = $conn->prepare($sqlUnread);
                if ($stmtU) {
                    $stmtU->bind_param("i", $uidNotif);
                    $stmtU->execute();
                    $resU = $stmtU->get_result();
                    while ($r = $resU->fetch_assoc()) {
                        $unreadCounts[(int)$r['tarea_id']] = (int)$r['unread_count'];
                    }
                    $stmtU->close();
                }

                // Adjuntos no vistos
                $unreadAdjuntos = [];
                $sqlUnreadA = "
                    SELECT a.tarea_id, COUNT(*) AS unread_count
                    FROM adjuntos a
                    LEFT JOIN adjuntos_vistos v
                      ON v.tarea_id = a.tarea_id AND v.user_id = ?
                    WHERE a.tarea_id IN ($in)
                      AND a.subtarea_id IS NULL
                      AND a.id > COALESCE(v.last_seen_adjunto_id, 0)
                    GROUP BY a.tarea_id
                ";
                $stmtUA = $conn->prepare($sqlUnreadA);
                if ($stmtUA) {
                    $stmtUA->bind_param("i", $uidNotif);
                    $stmtUA->execute();
                    $resUA = $stmtUA->get_result();
                    while ($r = $resUA->fetch_assoc()) {
                        $unreadAdjuntos[(int)$r['tarea_id']] = (int)$r['unread_count'];
                    }
                    $stmtUA->close();
                }
            }
        }

        $resumen = tareas_resumen_proyectos($conn, 50, $rid, $uid);

        // Convertir resultsets a arrays para los selects
        $usuarios_filtro_arr = [];
        if ($usuarios_filtro) {
            while ($row = $usuarios_filtro->fetch_assoc()) $usuarios_filtro_arr[] = $row;
        }
        $proyectos_filtro_arr = [];
        if ($proyectos_filtro) {
            while ($row = $proyectos_filtro->fetch_assoc()) $proyectos_filtro_arr[] = $row;
        }
        $grupos_filtro_arr = [];
        if ($grupos_filtro) {
            while ($row = $grupos_filtro->fetch_assoc()) $grupos_filtro_arr[] = $row;
        }

        //  pasar unreadCounts y unreadAdjuntos a la vista
        $this->view('tareas/list', compact(
            'tareas', 'resumen', 'view', 'unreadCounts', 'unreadAdjuntos',
            'usuarios_filtro_arr', 'proyectos_filtro_arr', 'grupos_filtro_arr',
            'filtro_encargado', 'filtro_proyecto', 'filtro_grupo', 'filtro_estado', 'filtro_anio'
        ));
    }
}

// ============================================================
// Instancia
// ============================================================
$controller = new TareasController();

// ============================================================
// LISTAR
// ============================================================
if ($action === 'list') {
    $controller->list($conn);
    exit;
}

// ============================================================
// CREAR TAREA (FORM) — Admin y Líder
// ============================================================
if ($action === 'create') {
    require_role([1,2]);

    $tarea = [
        'id' => null,
        'proyecto_id'     => null,
        'proyecto_nombre' => '',
        'descripcion'     => '',
        'grupo_id'        => null,
        'grupo'           => '',
        'fecha_inicio'    => '',
        'fecha_termino'   => '',
        'estado'          => 'Asignado',
        'prioridad'       => 'Normal',
        'asignado_a'      => null,
    ];

    $usuarios_asignables = usuarios_asignables($conn);
    $participantes_actuales = [];

    $proyectos = proyectos_listar($conn, true);
    $grupos    = grupos_listar($conn, true);

    include __DIR__ . '/../../views/tareas/form.php';
    exit;
}

// ============================================================
// GUARDAR NUEVA TAREA — Admin y Líder (GUARDA PARTICIPANTES)
// ============================================================
if ($action === 'store' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role([1,2]);

    if (!csrf_check($_POST['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $asignado_a = validar_asignado_a($conn, (int)($_POST['asignado_a'] ?? 0));

    $participantes = $_POST['participantes'] ?? [];
    if (!is_array($participantes)) $participantes = [];

    //  IDs desde selects
    $proyecto_id = (int)($_POST['proyecto_id'] ?? 0);
    $grupo_id    = (int)($_POST['grupo_id'] ?? 0);

    //  nombres respaldo desde catálogo
    $proy = ($proyecto_id > 0) ? proyecto_por_id($conn, $proyecto_id) : null;
    $grup = ($grupo_id > 0) ? grupo_por_id($conn, $grupo_id) : null;

    $proyecto_nombre = $proy['nombre'] ?? '';
    $grupo_nombre    = $grup['nombre'] ?? '';

    $tarea_id = tarea_crear($conn, [
        'proyecto_id'      => $proyecto_id ?: null,
        'proyecto_nombre'  => $proyecto_nombre,
        'descripcion'      => limpiar($_POST['descripcion']),
        'grupo_id'         => $grupo_id ?: null,
        'grupo'            => $grupo_nombre,
        'fecha_inicio'     => $_POST['fecha_inicio'] ?: null,
        'fecha_termino'    => $_POST['fecha_termino'] ?: null,
        'estado'           => in_array($_POST['estado'] ?? '', ['Pendiente','Asignado','En curso','Terminado','Listo'], true) ? $_POST['estado'] : 'Asignado',
        'prioridad'        => in_array($_POST['prioridad'] ?? '', ['Baja','Normal','Importante','Alta'], true) ? $_POST['prioridad'] : 'Normal',
        'asignado_a'       => $asignado_a,
        'creado_por'       => (int)($_SESSION['usuario_id'] ?? 0),
    ]);

    if (!$tarea_id) error_app('Error crear tarea: '.$conn->error, 'No se pudo crear la tarea.', 500);

    $okp = tarea_participantes_set($conn, (int)$tarea_id, $participantes);
    if (!$okp) error_app('Error participantes: '.$conn->error, 'No se pudo guardar.', 500);

    // Notificación: tarea asignada (campanita interna)
    $actorCrear  = (int)($_SESSION['usuario_id'] ?? 0);
    $descNotif   = mb_strimwidth(trim(limpiar($_POST['descripcion'] ?? '')), 0, 60, '…');
    $descNotif   = $descNotif !== '' ? ' &mdash; ' . htmlspecialchars($descNotif) : '';
    $msgAsig     = "Se te asign&oacute; la tarea &quot;{$proyecto_nombre}&quot;{$descNotif}";
    $notifAsigYa = [$actorCrear]; // nunca notificar al actor
    if ($asignado_a > 0 && !in_array($asignado_a, $notifAsigYa)) {
        notif_crear($conn, $asignado_a, 'asignacion', (int)$tarea_id, $msgAsig);
        $notifAsigYa[] = $asignado_a;
    }
    foreach ($participantes as $pid) {
        $pid = (int)$pid;
        if ($pid > 0 && !in_array($pid, $notifAsigYa)) {
            notif_crear($conn, $pid, 'asignacion', (int)$tarea_id, $msgAsig);
            $notifAsigYa[] = $pid;
        }
    }

    // Correo automático a asignado + participantes
    $tarea_data = tarea_por_id($conn, (int)$tarea_id);
    if ($tarea_data) {
        mail_notificar_tarea_asignada(
            $conn,
            $tarea_data,
            $asignado_a,
            $participantes,
            $actorCrear
        );
    }

    header('Location: /SystemFntsBro/app/controllers/TareasController.php?action=list');
    exit;
}

// ============================================================
// EDITAR — Admin y Líder + cargar participantes actuales
// ============================================================
if ($action === 'edit') {
    require_role([1,2]);

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    $tarea = tarea_requiere_visibilidad($conn, $id);

    $usuarios_asignables = usuarios_asignables($conn);
    $participantes_actuales = tarea_participantes_ids($conn, $id);

    $proyectos = proyectos_listar($conn, true);
    $grupos    = grupos_listar($conn, true);

    $comentarios = comentarios_listar($conn, $id);
    $adjuntos    = adjuntos_listar($conn, $id);

    include __DIR__ . '/../../views/tareas/form.php';
    exit;
}

// ============================================================
// COMENTARIOS — todos, pero la tarea debe ser visible
// ============================================================
if ($action === 'comments_list') {
    $tarea_id = (int)($_GET['tarea_id'] ?? 0);
    if ($tarea_id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);
    $comentarios = comentarios_listar($conn, $tarea_id);

    include __DIR__ . '/../../views/tareas/comentarios.php';
    exit;
}

// ============================================================
// ARCHIVOS — todos, pero la tarea debe ser visible
// ============================================================
if ($action === 'files_list') {
    $tarea_id = (int)($_GET['tarea_id'] ?? 0);
    if ($tarea_id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);
    $adjuntos = adjuntos_listar($conn, $tarea_id);

    include __DIR__ . '/../../views/tareas/archivos.php';
    exit;
}

// ============================================================
// ACTUALIZAR — Admin y Líder (ACTUALIZA PARTICIPANTES)
// ============================================================
if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role([1,2]);

    if (!csrf_check($_POST['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    $tarea = tarea_requiere_visibilidad($conn, $id);

    $asignado_a = validar_asignado_a($conn, (int)($_POST['asignado_a'] ?? 0));

    $participantes = $_POST['participantes'] ?? [];
    if (!is_array($participantes)) $participantes = [];

    $participantes_antes = tarea_participantes_ids($conn, $id); // para detectar nuevos

    $proyecto_id = (int)($_POST['proyecto_id'] ?? 0);
    $grupo_id    = (int)($_POST['grupo_id'] ?? 0);

    $proy = ($proyecto_id > 0) ? proyecto_por_id($conn, $proyecto_id) : null;
    $grup = ($grupo_id > 0) ? grupo_por_id($conn, $grupo_id) : null;

    $proyecto_nombre = $proy['nombre'] ?? '';
    $grupo_nombre    = $grup['nombre'] ?? '';

    $ok = tarea_actualizar($conn, $id, [
        'proyecto_id'      => $proyecto_id ?: null,
        'proyecto_nombre'  => $proyecto_nombre,
        'descripcion'      => limpiar($_POST['descripcion']),
        'grupo_id'         => $grupo_id ?: null,
        'grupo'            => $grupo_nombre,
        'fecha_inicio'     => $_POST['fecha_inicio'] ?: null,
        'fecha_termino'    => $_POST['fecha_termino'] ?: null,
        'estado'           => in_array($_POST['estado'] ?? '', ['Pendiente','Asignado','En curso','Terminado','Listo'], true) ? $_POST['estado'] : 'Asignado',
        'prioridad'        => in_array($_POST['prioridad'] ?? '', ['Baja','Normal','Importante','Alta'], true) ? $_POST['prioridad'] : 'Normal',
        'asignado_a'       => $asignado_a,
    ]);

    if (!$ok) error_app("Error actualizar tarea: ".$conn->error, "No se pudo actualizar la tarea.", 500);

    $okp = tarea_participantes_set($conn, $id, $participantes);
    if (!$okp) error_app("Error participantes: ".$conn->error, "No se pudo guardar.", 500);

    // Ciclo recurrente: si pasó a Terminado, cerrar la instancia y generar el siguiente ciclo
    if (($_POST['estado'] ?? '') === 'Terminado' && ($tarea['estado'] ?? '') !== 'Terminado') {
        require_once __DIR__ . '/../models/RecurrentesModel.php';
        recurrentes_cerrar_por_tarea($conn, $id, (int)($_SESSION['usuario_id'] ?? 0));
    }

    // Notificaciones: cambio de fecha y/o reasignación
    $actorUpd    = (int)($_SESSION['usuario_id'] ?? 0);
    $nombreT     = htmlspecialchars($proyecto_nombre);
    $descNotifE  = mb_strimwidth(trim(limpiar($_POST['descripcion'] ?? '')), 0, 60, '…');
    $descNotifE  = $descNotifE !== '' ? ' &mdash; ' . htmlspecialchars($descNotifE) : '';
    $fechaAntes  = $tarea['fecha_termino'] ?? '';
    $fechaNueva  = $_POST['fecha_termino'] ?? '';
    $asigAntes   = (int)($tarea['asignado_a'] ?? 0);

    if ($fechaAntes !== $fechaNueva && $fechaNueva !== '') {
        $fechaFmt = date('d/m/Y', strtotime($fechaNueva));
        notif_a_encargados($conn, $id, $actorUpd, 'cambio_fecha',
            "Fecha de &quot;{$nombreT}&quot; cambiada a {$fechaFmt}");
    }
    $msgAsigE    = "Se te asign&oacute; la tarea &quot;{$nombreT}&quot;{$descNotifE}";
    $notifAsigE  = [$actorUpd]; // nunca notificar al actor
    if ($asignado_a > 0 && $asignado_a !== $asigAntes && !in_array($asignado_a, $notifAsigE)) {
        notif_crear($conn, $asignado_a, 'asignacion', $id, $msgAsigE);
        $notifAsigE[] = $asignado_a;
    }
    foreach ($participantes as $pid) {
        $pid = (int)$pid;
        if ($pid > 0 && !in_array($pid, $participantes_antes, true) && !in_array($pid, $notifAsigE)) {
            notif_crear($conn, $pid, 'asignacion', $id, $msgAsigE);
            $notifAsigE[] = $pid;
        }
    }

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=list");
    exit;
}

// ============================================================
// ELIMINAR — SOLO ADMIN
// ============================================================
if ($action === 'delete') {
    require_role([1]);

    if (!csrf_check($_GET['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    $tarea = tarea_por_id($conn, $id);
    if (!$tarea) error_app("Tarea no encontrada", "La tarea no existe.", 404);

    tarea_eliminar($conn, $id);

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=list");
    exit;
}

// ============================================================
// AGREGAR COMENTARIO — todos, pero tarea visible
// (soporta hilos con parent_id)
// ============================================================
if ($action === 'comments_add' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_check($_POST['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $tarea_id  = (int)($_POST['tarea_id'] ?? 0);
    $texto     = limpiar($_POST['comentario'] ?? '');
    $parent_id = isset($_POST['parent_id']) && $_POST['parent_id'] !== ''
        ? (int)$_POST['parent_id']
        : null;

    if ($tarea_id <= 0) error_app("ID tarea inválido", "Solicitud incorrecta.", 400);

    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    $usuario_name = $_SESSION['usuario_nombre'] ?? ($_SESSION['usuario_data']['nombre'] ?? 'Usuario');

    // ── Imagen adjunta (opcional) ──────────────────────────
    $imagen_nombre = null;
    if (!empty($_FILES['imagen']['name']) && $_FILES['imagen']['error'] === UPLOAD_ERR_OK) {
        $allowed_img = ['jpg','jpeg','png','gif','webp'];
        $max_img     = 5 * 1024 * 1024; // 5 MB
        $orig        = basename($_FILES['imagen']['name']);
        $ext         = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        $tmp         = $_FILES['imagen']['tmp_name'];
        $size        = (int)$_FILES['imagen']['size'];

        if (in_array($ext, $allowed_img, true) && $size <= $max_img && validar_mime($tmp, $ext)) {
            $dir = __DIR__ . '/../../uploads/comentarios/' . $tarea_id . '/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $imagen_nombre = preg_replace('/[^a-zA-Z0-9_\-.]/', '_', pathinfo($orig, PATHINFO_FILENAME))
                . '__' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (!move_uploaded_file($tmp, $dir . $imagen_nombre)) {
                $imagen_nombre = null;
            }
        }
    }

    // Necesita texto o imagen para guardar
    if ($texto !== '' || $imagen_nombre !== null) {
        comentario_crear($conn, $tarea_id, $usuario_name, $texto, $parent_id, $imagen_nombre);
        $nuevo_com_id = (int)$conn->insert_id;

        $actorId     = (int)($_SESSION['usuario_id'] ?? 0);
        $nombreTarea = htmlspecialchars($tarea['proyecto_nombre'] ?? 'una tarea');
        $descCorta   = mb_strimwidth(trim($tarea['descripcion'] ?? ''), 0, 60, '…');
        $descCorta   = $descCorta !== '' ? ' &mdash; ' . htmlspecialchars($descCorta) : '';

        if ($parent_id > 0) {
            // Es una respuesta: solo notificar al autor del comentario padre (no el genérico "comentó")
            $stPA = $conn->prepare(
                "SELECT u.id FROM comentarios c JOIN usuarios u ON u.nombre = c.usuario
                 WHERE c.id = ? AND c.tarea_id = ? LIMIT 1"
            );
            if ($stPA) {
                $stPA->bind_param("ii", $parent_id, $tarea_id);
                $stPA->execute();
                $rowPA = $stPA->get_result()->fetch_assoc();
                $stPA->close();
                $autor_padre = (int)($rowPA['id'] ?? 0);
                if ($autor_padre > 0 && $autor_padre !== $actorId) {
                    notif_crear($conn, $autor_padre, 'comentario', $tarea_id,
                        "{$usuario_name} respondi&oacute; tu comentario en &quot;{$nombreTarea}&quot;{$descCorta}",
                        $nuevo_com_id);
                }
            }
        } else {
            // Comentario nuevo (no respuesta): notificar a todos los encargados
            notif_a_encargados($conn, $tarea_id, $actorId, 'comentario',
                "{$usuario_name} coment&oacute; en &quot;{$nombreTarea}&quot;{$descCorta}", $nuevo_com_id);
        }

        // Marcar como visto para el autor
        $uidAutor = (int)($_SESSION['usuario_id'] ?? 0);
        if ($uidAutor > 0) {
            $stmtMaxC = $conn->prepare("SELECT MAX(id) AS mid FROM comentarios WHERE tarea_id = ?");
            if ($stmtMaxC) {
                $stmtMaxC->bind_param("i", $tarea_id);
                $stmtMaxC->execute();
                $midC = (int)($stmtMaxC->get_result()->fetch_assoc()['mid'] ?? 0);
                $stmtMaxC->close();
                if ($midC > 0) {
                    $stmtVC = $conn->prepare("INSERT INTO comentarios_vistos (user_id, tarea_id, last_seen_comment_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE last_seen_comment_id = VALUES(last_seen_comment_id)");
                    if ($stmtVC) { $stmtVC->bind_param("iii", $uidAutor, $tarea_id, $midC); $stmtVC->execute(); $stmtVC->close(); }
                }
            }
        }
    }

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$tarea_id}#comentarios");
    exit;
}


// ============================================================
// ELIMINAR COMENTARIO — todos, pero tarea visible
// ============================================================
if ($action === 'comments_delete') {

    if (!csrf_check($_GET['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $tarea_id = (int)($_GET['tarea_id'] ?? 0);
    $id       = (int)($_GET['id'] ?? 0);

    if ($tarea_id <= 0 || $id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    comentario_eliminar($conn, $id, $tarea_id);

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$tarea_id}#comentarios");
    exit;
}

// ============================================================
// SUBIR ARCHIVO — todos, pero tarea visible
// ============================================================
if ($action === 'upload_file' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_check($_POST['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $tarea_id = (int)($_POST['tarea_id'] ?? 0);
    if ($tarea_id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    if (empty($_FILES['archivo']['name'])) {
        header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$tarea_id}#archivos");
        exit;
    }

    $allowed_ext = ['pdf','png','jpg','jpeg','gif','xls','xlsx','csv','doc','docx','ppt','pptx','txt'];
    $max_size    = 10 * 1024 * 1024;

    $orig_name = $_FILES['archivo']['name'];
    $size      = $_FILES['archivo']['size'];
    $tmp       = $_FILES['archivo']['tmp_name'];
    $type      = $_FILES['archivo']['type'];
    $ext       = strtolower(pathinfo($orig_name, PATHINFO_EXTENSION));

    if (!in_array($ext, $allowed_ext)) {
        header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$tarea_id}&err=ext#archivos");
        exit;
    }

    if ($size > $max_size) {
        header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$tarea_id}&err=size#archivos");
        exit;
    }

    if (!validar_mime($tmp, $ext)) {
        header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$tarea_id}&err=mime#archivos");
        exit;
    }

    $upload_dir = __DIR__ . '/../../uploads/tareas/' . $tarea_id . '/';
    if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

    $unique = preg_replace('/[^A-Za-z0-9_\-\.]/', '_', pathinfo($orig_name, PATHINFO_FILENAME))
        . "__" . date('Ymd_His') . "_" . bin2hex(random_bytes(4)) . "." . $ext;

    $dest = $upload_dir . $unique;

    if (!move_uploaded_file($tmp, $dest)) error_app("Error upload", "No se pudo subir el archivo.", 500);

    adjunto_registrar($conn, [
        'tarea_id'        => $tarea_id,
        'nombre_original' => $orig_name,
        'nombre_guardado' => $unique,
        'tipo'            => $type,
        'tamano'          => $size,
    ]);

    // Marcar como visto para el autor (evita que su propio archivo aparezca como no leído)
    $uidUploader = (int)($_SESSION['usuario_id'] ?? 0);
    if ($uidUploader > 0) {
        $stmtMaxA = $conn->prepare("SELECT MAX(id) AS mid FROM adjuntos WHERE tarea_id = ? AND subtarea_id IS NULL");
        if ($stmtMaxA) {
            $stmtMaxA->bind_param("i", $tarea_id);
            $stmtMaxA->execute();
            $midA = (int)($stmtMaxA->get_result()->fetch_assoc()['mid'] ?? 0);
            $stmtMaxA->close();
            if ($midA > 0) {
                $stmtVA = $conn->prepare("INSERT INTO adjuntos_vistos (user_id, tarea_id, last_seen_adjunto_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE last_seen_adjunto_id = VALUES(last_seen_adjunto_id)");
                if ($stmtVA) { $stmtVA->bind_param("iii", $uidUploader, $tarea_id, $midA); $stmtVA->execute(); $stmtVA->close(); }
            }
        }
    }

    // Notificación: archivo subido
    $uploaderName = $_SESSION['usuario_nombre'] ?? ($_SESSION['usuario_data']['nombre'] ?? 'Usuario');
    $nombreTareaUp = htmlspecialchars($tarea['proyecto_nombre'] ?? 'una tarea');
    $nombreArchivoUp = htmlspecialchars(pathinfo($orig_name, PATHINFO_FILENAME));
    notif_a_encargados($conn, $tarea_id, $uidUploader, 'archivo',
        "{$uploaderName} subi&oacute; &quot;{$orig_name}&quot; en &quot;{$nombreTareaUp}&quot;");

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$tarea_id}#archivos");
    exit;
}

// ============================================================
// ELIMINAR ARCHIVO — todos, pero tarea visible
// ============================================================
if ($action === 'delete_file') {

    if (!csrf_check($_GET['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $tarea_id = (int)($_GET['tarea_id'] ?? 0);
    $id       = (int)($_GET['id'] ?? 0);

    if ($tarea_id <= 0 || $id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    $row = adjunto_por_id($conn, $id);

    if ($row && (int)$row['tarea_id'] === $tarea_id) {
        $file_path = __DIR__ . '/../../uploads/tareas/' . $tarea_id . '/' . $row['nombre_guardado'];
        if (is_file($file_path)) @unlink($file_path);
        adjunto_eliminar_registro($conn, $id, $tarea_id);
    }

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$tarea_id}#archivos");
    exit;
}
// ============================================================
// TERMINAR TAREA — Admin y Líder
// - Cambia estado a 'Terminado'
// - Guarda cierre_manual_en = NOW() (si tu columna existe)
// ============================================================
if ($action === 'task_close' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    require_role([1,2]);

    if (!csrf_check($_POST['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $tarea_id = (int)($_POST['tarea_id'] ?? 0);
    if ($tarea_id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    //  Valida visibilidad (Admin pasa siempre; Líder solo si es suya o participa)
    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    // Si ya está terminada, solo vuelve
    if (($tarea['estado'] ?? '') === 'Terminado') {
        header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$tarea_id}");
        exit;
    }

    //  Si tienes columna cierre_manual_en (como usa tu vista), la seteamos.
    // Si NO existe en tu tabla, usa el UPDATE sin esa columna (te dejo abajo).
    $stmt = $conn->prepare("
        UPDATE tareas
        SET estado = 'Terminado',
            cierre_manual_en = NOW()
        WHERE id = ?
        LIMIT 1
    ");
    if (!$stmt) error_app("Error SQL: ".$conn->error, "Error interno del servidor.", 500);

    $stmt->bind_param("i", $tarea_id);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) error_app("Error terminar: ".$conn->error, "No se pudo terminar la tarea.", 500);

    // Ciclo recurrente: cerrar la instancia vinculada y generar el siguiente ciclo
    require_once __DIR__ . '/../models/RecurrentesModel.php';
    recurrentes_cerrar_por_tarea($conn, $tarea_id, (int)($_SESSION['usuario_id'] ?? 0));

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$tarea_id}");
    exit;
}


// ============================================================
// SUBTAREAS — CREAR (multi asignación SOLO al crear)
// - Guarda creado_por
// - Guarda fecha_termino
// - Guarda asignados en subtarea_participantes
// - Admin/Líder: puede asignar a participantes de la tarea
// - Usuario: solo a sí mismo
// ============================================================
if ($action === 'subtask_create') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: /SystemFntsBro/app/controllers/TareasController.php?action=list');
        exit;
    }

    if (!csrf_check($_POST['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $rol_id = (int)($_SESSION['rol_id'] ?? 0);
    $es_admin_lider = in_array($rol_id, [1,2], true);

    $miId = (int)($_SESSION['usuario_id'] ?? 0);
    if ($miId <= 0) error_app('Sesión inválida', 'Debes iniciar sesión.', 403);

    $tarea_id = (int)($_POST['tarea_id'] ?? 0);
    $titulo = trim((string)($_POST['titulo'] ?? ''));
    $fecha_termino = $_POST['fecha_termino'] ?? null;

    if ($tarea_id <= 0 || $titulo === '') {
        $_SESSION['flash_error'] = 'El título de la subtarea es obligatorio.';
        header('Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id=' . $tarea_id . '#subtareas');
        exit;
    }

    $fecha_termino = is_string($fecha_termino) ? trim($fecha_termino) : null;
    if ($fecha_termino === '') $fecha_termino = null;

    // validar visibilidad tarea (tu función ya existe)
    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    // Participantes permitidos para asignar (seguridad)
    $usuarios_permitidos = [];

    if ($es_admin_lider) {
        //  AJUSTA LA COLUMNA: tp.usuario_id vs tp.id_usuario
        // En tu código pusiste tp.usuario_id. Si tu BD es id_usuario, cambia aquí.
        $sqlU = "
            SELECT u.id, u.nombre
            FROM tarea_participantes tp
            INNER JOIN usuarios u ON u.id = tp.usuario_id
            WHERE tp.tarea_id = ?
            ORDER BY u.nombre ASC
        ";
        $stmtU = $conn->prepare($sqlU);
        $stmtU->bind_param("i", $tarea_id);
        $stmtU->execute();
        $usuarios_permitidos = $stmtU->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtU->close();

        // opcional: asegurar encargado
        if (!empty($tarea['asignado_a'])) {
            $enc_id = (int)$tarea['asignado_a'];
            $ya = false;
            foreach ($usuarios_permitidos as $u) {
                if ((int)$u['id'] === $enc_id) { $ya = true; break; }
            }
            if (!$ya && $enc_id > 0) {
                $stmtE = $conn->prepare("SELECT id, nombre FROM usuarios WHERE id = ? LIMIT 1");
                $stmtE->bind_param("i", $enc_id);
                $stmtE->execute();
                $rowE = $stmtE->get_result()->fetch_assoc();
                $stmtE->close();
                if ($rowE) $usuarios_permitidos[] = $rowE;
            }
        }
    } else {
        // Usuario normal: solo él
        $stmtMe = $conn->prepare("SELECT id, nombre FROM usuarios WHERE id = ? LIMIT 1");
        $stmtMe->bind_param("i", $miId);
        $stmtMe->execute();
        $rowMe = $stmtMe->get_result()->fetch_assoc();
        $stmtMe->close();
        if ($rowMe) $usuarios_permitidos[] = $rowMe;
    }

    $idsPermitidos = array_map(fn($p) => (int)$p['id'], $usuarios_permitidos);

    // Leer asignados[] (del form multi)
    $asignados = $_POST['asignados'] ?? [];
    $asignados = array_values(array_unique(array_map('intval', (array)$asignados)));

    // Usuario normal => forzar solo él (aunque manipulen POST)
    if (!$es_admin_lider) $asignados = [$miId];

    if (empty($asignados)) {
        $_SESSION['flash_error'] = 'Debes seleccionar al menos un usuario para asignar la subtarea.';
        header('Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id=' . $tarea_id . '#subtareas');
        exit;
    }

    foreach ($asignados as $uid) {
        if (!in_array($uid, $idsPermitidos, true)) {
            $_SESSION['flash_error'] = 'Asignación inválida: el usuario seleccionado no pertenece a esta tarea.';
            header('Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id=' . $tarea_id . '#subtareas');
            exit;
        }
    }

    // Crear subtarea
    $subModel = new SubtareasModel($conn);
    $subtarea_id = $subModel->crear(
        $tarea_id,
        $titulo,
        null,
        $miId,
        $fecha_termino
    );

    if ($subtarea_id <= 0) {
        $_SESSION['flash_error'] = 'No se pudo crear la subtarea. Intenta de nuevo.';
        header('Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id=' . $tarea_id . '#subtareas');
        exit;
    }

    // Guardar asignados en pivote
    $subModel->asignarUsuarios($subtarea_id, $asignados, $miId);

    // Notificar a cada asignado (excepto quien crea)
    if (!empty($asignados)) {
        $actorName   = $_SESSION['usuario_nombre'] ?? ($_SESSION['usuario_data']['nombre'] ?? 'Usuario');
        $nombreTarea = htmlspecialchars($tarea['proyecto_nombre'] ?? 'una tarea');
        $nombreSub   = htmlspecialchars($titulo);
        $descNotifS  = mb_strimwidth(trim($tarea['descripcion'] ?? ''), 0, 60, '…');
        $descNotifS  = $descNotifS !== '' ? ' &mdash; ' . htmlspecialchars($descNotifS) : '';
        foreach ($asignados as $uid_asig) {
            if ($uid_asig !== $miId) {
                notif_crear($conn, $uid_asig, 'asignacion', $tarea_id,
                    "{$actorName} te asign&oacute; a la subtarea &quot;{$nombreSub}&quot; en &quot;{$nombreTarea}&quot;{$descNotifS}",
                    null, $subtarea_id);
            }
        }
    }

    header('Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id=' . $tarea_id);
    exit;
}

// CAMBIAR ESTADO SUBTAREA — Admin/Líder/Usuario (si la tarea es visible)
if ($action === 'subtask_status' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_check($_POST['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $tarea_id    = (int)($_POST['tarea_id'] ?? 0);
    $subtarea_id = (int)($_POST['subtarea_id'] ?? 0);
    $estado      = $_POST['estado'] ?? 'pendiente';

    if ($tarea_id <= 0 || $subtarea_id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    // tarea visible para el usuario
    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    subtarea_cambiar_estado($conn, $subtarea_id, $estado);
    //tarea_recalcular_progreso_y_estado($conn, $tarea_id);

    // Subtarea de ciclo recurrente: espejar estado en el módulo recurrentes
    require_once __DIR__ . '/../models/RecurrentesModel.php';
    recurrentes_sync_subtarea($conn, $subtarea_id, (int)($_SESSION['usuario_id'] ?? 0));

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$tarea_id}");
    exit;
}

// ============================================================
// REASIGNAR SUBTAREA SIMPLE — 1 encargado, select directo, submit automático
// ============================================================
if ($action === 'subtask_reassign_single' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_check($_POST['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $rol_id = (int)($_SESSION['rol_id'] ?? 0);
    $miId   = (int)($_SESSION['usuario_id'] ?? 0);
    if (!in_array($rol_id, [1, 2], true)) error_app('Sin permiso', 'No tienes permiso.', 403);

    $tarea_id     = (int)($_POST['tarea_id'] ?? 0);
    $subtarea_id  = (int)($_POST['subtarea_id'] ?? 0);
    $encargado_id = (int)($_POST['encargado_id'] ?? 0);
    if ($tarea_id <= 0 || $subtarea_id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);
    $subModel = new SubtareasModel($conn);

    $subModel->limpiarAsignados($subtarea_id);

    if ($encargado_id > 0) {
        $usuarios_perm = usuarios_permitidos_subtarea($conn, $tarea, true, $miId);
        $ids_perm      = array_map(fn($p) => (int)$p['id'], $usuarios_perm);
        if (in_array($encargado_id, $ids_perm, true)) {
            $subModel->asignarUsuarios($subtarea_id, [$encargado_id], $miId);
            // Notificar si no se está asignando a sí mismo
            if ($encargado_id !== $miId) {
                $subtareaInfo = $subModel->detallePorId($subtarea_id, $tarea_id);
                $actorName    = $_SESSION['usuario_nombre'] ?? ($_SESSION['usuario_data']['nombre'] ?? 'Usuario');
                notif_crear($conn, $encargado_id, 'asignacion', $tarea_id,
                    "{$actorName} te asignó a la subtarea \"" . htmlspecialchars($subtareaInfo['titulo'] ?? '') . "\"",
                    null, $subtarea_id);
            }
        }
    }

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=subtask_view&tarea_id={$tarea_id}&subtarea_id={$subtarea_id}");
    exit;
}

// REASIGNAR SUBTAREA — cambia el/los usuario(s) asignados (multi, legacy)
// Solo Admin/Líder (mismo criterio que "Asignar a" en la creación)
// ============================================================
if ($action === 'subtask_reassign' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_check($_POST['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $rol_id = (int)($_SESSION['rol_id'] ?? 0);
    $miId   = (int)($_SESSION['usuario_id'] ?? 0);
    if ($miId <= 0) error_app("Sesión inválida", "Debes iniciar sesión.", 403);

    $es_admin_lider = in_array($rol_id, [1, 2], true);
    if (!$es_admin_lider) error_app('Sin permiso', 'No tienes permiso para reasignar esta subtarea.', 403);

    $tarea_id    = (int)($_POST['tarea_id'] ?? 0);
    $subtarea_id = (int)($_POST['subtarea_id'] ?? 0);
    if ($tarea_id <= 0 || $subtarea_id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    $usuarios_permitidos = usuarios_permitidos_subtarea($conn, $tarea, $es_admin_lider, $miId);
    $idsPermitidos = array_map(fn($p) => (int)$p['id'], $usuarios_permitidos);

    $asignados = $_POST['asignados'] ?? [];
    $asignados = array_values(array_unique(array_map('intval', (array)$asignados)));

    if (empty($asignados)) {
        $_SESSION['flash_error'] = 'Debes seleccionar al menos un usuario para la subtarea.';
        header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=subtask_view&tarea_id={$tarea_id}&subtarea_id={$subtarea_id}");
        exit;
    }

    foreach ($asignados as $uid) {
        if (!in_array($uid, $idsPermitidos, true)) {
            $_SESSION['flash_error'] = 'Asignación inválida: el usuario seleccionado no pertenece a esta tarea.';
            header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=subtask_view&tarea_id={$tarea_id}&subtarea_id={$subtarea_id}");
            exit;
        }
    }

    $subModel      = new SubtareasModel($conn);
    $asignadosAntes = array_map(fn($a) => (int)$a['id'], $subModel->getAsignados($subtarea_id));

    $subModel->limpiarAsignados($subtarea_id);
    $subModel->asignarUsuarios($subtarea_id, $asignados, $miId);

    // Notificar solo a los usuarios nuevos (excepto quien reasigna)
    $nuevos = array_diff($asignados, $asignadosAntes);
    if (!empty($nuevos)) {
        $subtareaInfo = $subModel->detallePorId($subtarea_id, $tarea_id);
        $actorName    = $_SESSION['usuario_nombre'] ?? ($_SESSION['usuario_data']['nombre'] ?? 'Usuario');
        $nombreTarea  = htmlspecialchars($tarea['proyecto_nombre'] ?? 'una tarea');
        $nombreSub    = htmlspecialchars($subtareaInfo['titulo'] ?? 'una subtarea');
        foreach ($nuevos as $uid_asig) {
            if ($uid_asig !== $miId) {
                notif_crear($conn, $uid_asig, 'asignacion', $tarea_id,
                    "{$actorName} te asign&oacute; a la subtarea &quot;{$nombreSub}&quot; en &quot;{$nombreTarea}&quot;",
                    null, $subtarea_id);
            }
        }
    }

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=subtask_view&tarea_id={$tarea_id}&subtarea_id={$subtarea_id}");
    exit;
}


// ============================================================
// DETAIL (vista Asana)
// ============================================================
if ($action === 'detail') {

    $tarea_id = (int)($_GET['tarea_id'] ?? 0);
    if ($tarea_id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    // Subtareas (con creado_por_nombre)
    $subModel  = new SubtareasModel($conn);
    $subtareas = $subModel->listarPorTarea($tarea_id);
    $sub_stats = $subModel->stats($tarea_id);

    // Adjuntos + comentarios
    $comentarios = comentarios_listar($conn, $tarea_id);
    $adjuntos    = adjuntos_listar($conn, $tarea_id);

    // ============================================================
    // NOTIF: calcular no vistos de comentarios y adjuntos
    // Se marca como leído solo cuando el usuario hace clic en el tab (AJAX)
    // ============================================================
    $uid = (int)($_SESSION['usuario_id'] ?? 0);
    $comentariosNoVistos = 0;
    $adjuntosNoVistos    = 0;
    if ($uid > 0) {
        // Comentarios no vistos
        $stmtNV = $conn->prepare("
            SELECT COUNT(*) AS nv
            FROM comentarios c
            LEFT JOIN comentarios_vistos v ON v.tarea_id = c.tarea_id AND v.user_id = ?
            WHERE c.tarea_id = ?
              AND c.id > COALESCE(v.last_seen_comment_id, 0)
        ");
        if ($stmtNV) {
            $stmtNV->bind_param("ii", $uid, $tarea_id);
            $stmtNV->execute();
            $comentariosNoVistos = (int)($stmtNV->get_result()->fetch_assoc()['nv'] ?? 0);
            $stmtNV->close();
        }

        // Adjuntos no vistos (solo de tarea principal, no subtareas)
        $stmtNA = $conn->prepare("
            SELECT COUNT(*) AS nv
            FROM adjuntos a
            LEFT JOIN adjuntos_vistos v ON v.tarea_id = a.tarea_id AND v.user_id = ?
            WHERE a.tarea_id = ?
              AND a.subtarea_id IS NULL
              AND a.id > COALESCE(v.last_seen_adjunto_id, 0)
        ");
        if ($stmtNA) {
            $stmtNA->bind_param("ii", $uid, $tarea_id);
            $stmtNA->execute();
            $adjuntosNoVistos = (int)($stmtNA->get_result()->fetch_assoc()['nv'] ?? 0);
            $stmtNA->close();
        }
    }

    // Participantes para el select "Asignar a..." (solo Admin/Líder)
    $participantes = [];
    $rol_id = (int)($_SESSION['rol_id'] ?? 0);

    if (in_array($rol_id, [1,2], true)) {

        // 1) traer ids participantes de la tarea (tabla pivote)
        $ids = tarea_participantes_ids($conn, (int)$tarea_id);

        // 2) opcional: incluir también al asignado principal si no está en pivote
        $asignado_principal = (int)($tarea['asignado_a'] ?? 0);
        if ($asignado_principal > 0) $ids[] = $asignado_principal;

        // 3) limpiar duplicados
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        // 4) cargar nombres
        if (!empty($ids)) {
            $in = implode(',', $ids);
            $resP = $conn->query("SELECT id, nombre FROM usuarios WHERE id IN ($in) ORDER BY nombre ASC");
            if ($resP) $participantes = $resP->fetch_all(MYSQLI_ASSOC);
        }
    }

    include __DIR__ . '/../../views/tareas/detalle.php';
    exit;
}

/// ============================================================
// VER SUBTAREA (OJITO) — todos si la tarea es visible
// - NO asigna aquí (solo lectura de asignados multi)
// - Carga comentarios de subtarea (con hilos)
// ============================================================
if ($action === 'subtask_view') {

    $tarea_id    = (int)($_GET['tarea_id'] ?? 0);
    $subtarea_id = (int)($_GET['subtarea_id'] ?? 0);

    if ($tarea_id <= 0 || $subtarea_id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    // valida visibilidad tarea
    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    // carga subtarea
    $subModel = new SubtareasModel($conn);
    $subtarea = $subModel->detallePorId($subtarea_id, $tarea_id);
    if (!$subtarea) error_app("Subtarea no encontrada", "La subtarea no existe.", 404);

    // MULTI: carga asignados desde pivote
    $asignadosSubtarea = $subModel->getAsignados($subtarea_id);

    // Datos para poder reasignar (solo admin/líder ven el control editable)
    $rol_id_view    = (int)($_SESSION['rol_id'] ?? 0);
    $miId_view      = (int)($_SESSION['usuario_id'] ?? 0);
    $es_admin_lider = in_array($rol_id_view, [1, 2], true);
    $usuarios_permitidos_reasignar = usuarios_permitidos_subtarea($conn, $tarea, $es_admin_lider, $miId_view);

    // cargar comentarios de esta subtarea
    $comentariosSub = comentarios_subtarea_listar($conn, $tarea_id, $subtarea_id);

    // ============================================================
    // NOTIF: marcar comentarios de ESTA subtarea como vistos
    // (impacta la campanita de la tarea)
    // ============================================================
    $uidV = (int)($_SESSION['usuario_id'] ?? 0);

    if ($uidV > 0) {

        $stmtMaxS = $conn->prepare("
            SELECT MAX(id) AS max_id
            FROM comentarios
            WHERE tarea_id = ?
              AND subtarea_id = ?
        ");

        if ($stmtMaxS) {
            $stmtMaxS->bind_param("ii", $tarea_id, $subtarea_id);
            $stmtMaxS->execute();
            $rowMaxS = $stmtMaxS->get_result()->fetch_assoc();
            $stmtMaxS->close();

            $maxIdS = (int)($rowMaxS['max_id'] ?? 0);

            if ($maxIdS > 0) {
                $stmtUpS = $conn->prepare("
                    INSERT INTO comentarios_vistos (user_id, tarea_id, last_seen_comment_id)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                      last_seen_comment_id = GREATEST(last_seen_comment_id, VALUES(last_seen_comment_id))
                ");

                if ($stmtUpS) {
                    $stmtUpS->bind_param("iii", $uidV, $tarea_id, $maxIdS);
                    $stmtUpS->execute();
                    $stmtUpS->close();
                }
            }
        }
    }

    // cargar adjuntos de la subtarea
    $adjuntosSub = adjuntos_listar_subtarea($conn, $tarea_id, $subtarea_id);

    include __DIR__ . '/../../views/tareas/subtarea_detalle.php';
    exit;
}

// ============================================================
// SUBTAREA: SUBIR ARCHIVO
// ============================================================
if ($action === 'subtask_upload_file' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_check($_POST['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $tarea_id    = (int)($_POST['tarea_id'] ?? 0);
    $subtarea_id = (int)($_POST['subtarea_id'] ?? 0);
    if ($tarea_id <= 0 || $subtarea_id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);
    $redir = "/SystemFntsBro/app/controllers/TareasController.php?action=subtask_view&tarea_id={$tarea_id}&subtarea_id={$subtarea_id}&tab=adjuntos";

    if (empty($_FILES['archivo']['name'])) {
        header("Location: {$redir}");
        exit;
    }

    $allowed_ext = ['pdf','png','jpg','jpeg','gif','xls','xlsx','csv','doc','docx','ppt','pptx','txt'];
    $max_size    = 10 * 1024 * 1024;
    $orig_name   = basename($_FILES['archivo']['name']);
    $size        = (int)$_FILES['archivo']['size'];
    $tmp         = $_FILES['archivo']['tmp_name'];
    $type        = $_FILES['archivo']['type'];
    $ext         = strtolower(pathinfo($orig_name, PATHINFO_EXTENSION));

    if (!in_array($ext, $allowed_ext) || $size > $max_size || !validar_mime($tmp, $ext)) {
        header("Location: {$redir}");
        exit;
    }

    $upload_dir = __DIR__ . '/../../uploads/subtareas/' . $subtarea_id . '/';
    if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

    $unique = preg_replace('/[^a-zA-Z0-9_\-.]/', '_', pathinfo($orig_name, PATHINFO_FILENAME))
            . "__" . date('Ymd_His') . "_" . bin2hex(random_bytes(4)) . "." . $ext;
    $dest = $upload_dir . $unique;

    if (!move_uploaded_file($tmp, $dest)) error_app("Error upload", "No se pudo subir el archivo.", 500);

    adjunto_registrar_subtarea($conn, [
        'tarea_id'        => $tarea_id,
        'subtarea_id'     => $subtarea_id,
        'nombre_original' => $orig_name,
        'nombre_guardado' => $unique,
        'tipo'            => $type,
        'tamano'          => $size,
    ]);

    // Notificación: archivo subido a subtarea
    $uidSubUploader  = (int)($_SESSION['usuario_id'] ?? 0);
    $uploaderNameSub = $_SESSION['usuario_nombre'] ?? ($_SESSION['usuario_data']['nombre'] ?? 'Usuario');
    $nombreTareaSub  = htmlspecialchars($tarea['proyecto_nombre'] ?? 'una tarea');
    $stSN = $conn->prepare("SELECT titulo FROM subtareas WHERE id = ? LIMIT 1");
    $nombreSubSN = '';
    if ($stSN) {
        $stSN->bind_param("i", $subtarea_id);
        $stSN->execute();
        $rowSN = $stSN->get_result()->fetch_assoc();
        $stSN->close();
        $nombreSubSN = htmlspecialchars($rowSN['titulo'] ?? '');
    }
    $contextoSN = $nombreSubSN !== ''
        ? "subtarea &quot;{$nombreSubSN}&quot; de &quot;{$nombreTareaSub}&quot;"
        : "subtarea de &quot;{$nombreTareaSub}&quot;";
    notif_a_encargados($conn, $tarea_id, $uidSubUploader, 'archivo',
        "{$uploaderNameSub} subi&oacute; &quot;{$orig_name}&quot; en {$contextoSN}", null, $subtarea_id);

    header("Location: {$redir}");
    exit;
}

// ============================================================
// SUBTAREA: ELIMINAR ARCHIVO
// ============================================================
if ($action === 'subtask_delete_file') {
    if (!csrf_check($_GET['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $id          = (int)($_GET['id'] ?? 0);
    $tarea_id    = (int)($_GET['tarea_id'] ?? 0);
    $subtarea_id = (int)($_GET['subtarea_id'] ?? 0);

    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);
    $row   = adjunto_subtarea_por_id($conn, $id, $subtarea_id);

    if ($row) {
        $file_path = __DIR__ . '/../../uploads/subtareas/' . $subtarea_id . '/' . $row['nombre_guardado'];
        if (is_file($file_path)) @unlink($file_path);
        adjunto_subtarea_eliminar($conn, $id, $subtarea_id);
    }

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=subtask_view&tarea_id={$tarea_id}&subtarea_id={$subtarea_id}&tab=adjuntos");
    exit;
}

// ============================================================
// SUBTAREA: AGREGAR COMENTARIO — todos si la tarea es visible
// (soporta hilos con parent_id)
// ============================================================
if ($action === 'subtask_comments_add' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_check($_POST['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $tarea_id    = (int)($_POST['tarea_id'] ?? 0);
    $subtarea_id = (int)($_POST['subtarea_id'] ?? 0);
    $texto       = limpiar($_POST['comentario'] ?? '');

    // parent_id opcional para respuestas
    $parent_id = isset($_POST['parent_id']) && $_POST['parent_id'] !== ''
        ? (int)$_POST['parent_id']
        : null;

    if ($tarea_id <= 0 || $subtarea_id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    // valida visibilidad tarea
    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    $usuario_name = $_SESSION['usuario_nombre'] ?? ($_SESSION['usuario_data']['nombre'] ?? 'Usuario');

    // ── Imagen adjunta (opcional) ──────────────────────────
    $imagen_nombre = null;
    if (!empty($_FILES['imagen']['name']) && $_FILES['imagen']['error'] === UPLOAD_ERR_OK) {
        $allowed_img = ['jpg','jpeg','png','gif','webp'];
        $orig = basename($_FILES['imagen']['name']);
        $ext  = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        $tmp  = $_FILES['imagen']['tmp_name'];
        $size = (int)$_FILES['imagen']['size'];
        if (in_array($ext, $allowed_img, true) && $size <= 5*1024*1024 && validar_mime($tmp, $ext)) {
            $dir = __DIR__ . '/../../uploads/comentarios/' . $tarea_id . '/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $imagen_nombre = preg_replace('/[^a-zA-Z0-9_\-.]/', '_', pathinfo($orig, PATHINFO_FILENAME))
                . '__' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (!move_uploaded_file($tmp, $dir . $imagen_nombre)) $imagen_nombre = null;
        }
    }

    if ($texto !== '' || $imagen_nombre !== null) {
        comentario_subtarea_crear($conn, $tarea_id, $subtarea_id, $usuario_name, $texto, $parent_id, $imagen_nombre);
        $nuevo_com_id = (int)$conn->insert_id;

        $actorId     = (int)($_SESSION['usuario_id'] ?? 0);
        $nombreTarea = htmlspecialchars($tarea['proyecto_nombre'] ?? 'una tarea');
        $descCorta   = mb_strimwidth(trim($tarea['descripcion'] ?? ''), 0, 60, '…');
        $descCorta   = $descCorta !== '' ? ' &mdash; ' . htmlspecialchars($descCorta) : '';

        // Obtener nombre de la subtarea
        $stSub = $conn->prepare("SELECT titulo FROM subtareas WHERE id = ? LIMIT 1");
        $nombreSub = '';
        if ($stSub) {
            $stSub->bind_param("i", $subtarea_id);
            $stSub->execute();
            $rowSub = $stSub->get_result()->fetch_assoc();
            $stSub->close();
            $nombreSub = htmlspecialchars($rowSub['titulo'] ?? '');
        }
        $contexto = $nombreSub !== ''
            ? "subtarea &quot;{$nombreSub}&quot; de &quot;{$nombreTarea}&quot;"
            : "subtarea de &quot;{$nombreTarea}&quot;";

        if ($parent_id > 0) {
            // Es una respuesta: solo notificar al autor del comentario padre
            $stPA = $conn->prepare(
                "SELECT u.id FROM comentarios c JOIN usuarios u ON u.nombre = c.usuario
                 WHERE c.id = ? AND c.subtarea_id = ? LIMIT 1"
            );
            if ($stPA) {
                $stPA->bind_param("ii", $parent_id, $subtarea_id);
                $stPA->execute();
                $rowPA = $stPA->get_result()->fetch_assoc();
                $stPA->close();
                $autor_padre = (int)($rowPA['id'] ?? 0);
                if ($autor_padre > 0 && $autor_padre !== $actorId) {
                    notif_crear($conn, $autor_padre, 'comentario', $tarea_id,
                        "{$usuario_name} respondi&oacute; tu comentario en {$contexto}{$descCorta}",
                        $nuevo_com_id, $subtarea_id);
                }
            }
        } else {
            // Comentario nuevo (no respuesta): notificar a todos los encargados
            notif_a_encargados($conn, $tarea_id, $actorId, 'comentario',
                "{$usuario_name} coment&oacute; en {$contexto}{$descCorta}", $nuevo_com_id, $subtarea_id);
        }
    }

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=subtask_view&tarea_id={$tarea_id}&subtarea_id={$subtarea_id}&tab=comentarios");
    exit;
}

// ============================================================
// SUBTAREA: ELIMINAR COMENTARIO — todos si la tarea es visible
// ============================================================
if ($action === 'subtask_comments_delete') {

    if (!csrf_check($_GET['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $tarea_id    = (int)($_GET['tarea_id'] ?? 0);
    $subtarea_id = (int)($_GET['subtarea_id'] ?? 0);
    $id          = (int)($_GET['id'] ?? 0);

    if ($tarea_id <= 0 || $subtarea_id <= 0 || $id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    // valida visibilidad tarea
    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    comentario_subtarea_eliminar($conn, $id, $tarea_id, $subtarea_id);

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=subtask_view&tarea_id={$tarea_id}&subtarea_id={$subtarea_id}&tab=comentarios");
    exit;
}

// ============================================================
// UPDATE SUBTAREA (desde vista subtarea_detalle)
// - titulo, descripcion, estado, fecha_termino
// - Si admin/líder envían asignados[], también actualiza asignación
// ============================================================
if ($action === 'subtask_update' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_check($_POST['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $tarea_id    = (int)($_POST['tarea_id'] ?? 0);
    $subtarea_id = (int)($_POST['subtarea_id'] ?? 0);

    if ($tarea_id <= 0 || $subtarea_id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    $titulo = limpiar($_POST['titulo'] ?? '');
    if ($titulo === '') error_app("Título vacío", "El título no puede estar vacío.", 400);

    $descripcion = trim($_POST['descripcion'] ?? '');
    $descripcion = ($descripcion === '') ? null : $descripcion;

    $estado = $_POST['estado'] ?? 'pendiente';
    $permitidos = ['pendiente','en_curso','terminada'];
    if (!in_array($estado, $permitidos, true)) $estado = 'pendiente';

    $fecha_termino = trim($_POST['fecha_termino'] ?? '');
    $fecha_termino = ($fecha_termino !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_termino))
        ? $fecha_termino
        : null;

    $subModel = new SubtareasModel($conn);
    $subModel->actualizarCompleto($subtarea_id, $tarea_id, $titulo, $descripcion, $estado, $fecha_termino);

    // Subtarea de ciclo recurrente: espejar estado en el módulo recurrentes
    require_once __DIR__ . '/../models/RecurrentesModel.php';
    recurrentes_sync_subtarea($conn, $subtarea_id, (int)($_SESSION['usuario_id'] ?? 0));

    // Si admin/líder cambia el encargado desde el form de edición
    $rol_upd  = (int)($_SESSION['rol_id'] ?? 0);
    $miId_upd = (int)($_SESSION['usuario_id'] ?? 0);
    if (in_array($rol_upd, [1, 2], true) && isset($_POST['encargado_id'])) {
        $encargado_id = (int)$_POST['encargado_id'];
        $usuarios_perm = usuarios_permitidos_subtarea($conn, $tarea, true, $miId_upd);
        $ids_perm      = array_map(fn($p) => (int)$p['id'], $usuarios_perm);
        $subModel->limpiarAsignados($subtarea_id);
        if ($encargado_id > 0 && in_array($encargado_id, $ids_perm, true)) {
            $subModel->asignarUsuarios($subtarea_id, [$encargado_id], $miId_upd);
            if ($encargado_id !== $miId_upd) {
                $subtareaInfo = $subModel->detallePorId($subtarea_id, $tarea_id);
                $actorName    = $_SESSION['usuario_nombre'] ?? ($_SESSION['usuario_data']['nombre'] ?? 'Usuario');
                notif_crear($conn, $encargado_id, 'asignacion', $tarea_id,
                    "{$actorName} te asignó a la subtarea \"" . htmlspecialchars($subtareaInfo['titulo'] ?? '') . "\"",
                    null, $subtarea_id);
            }
        }
    }

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=subtask_view&tarea_id={$tarea_id}&subtarea_id={$subtarea_id}");
    exit;
}

// ============================================================
// ELIMINAR SUBTAREA
// Admin: siempre
// Líder: si la tarea es visible (tarea_requiere_visibilidad ya valida eso)
// Usuario: si la creó (creado_por = miId) O si está asignado (pivote subtarea_participantes)
// ============================================================
if ($action === 'subtask_delete') {

    if (!csrf_check($_GET['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

    $tarea_id    = (int)($_GET['tarea_id'] ?? 0);
    $subtarea_id = (int)($_GET['subtarea_id'] ?? 0);

    if ($tarea_id <= 0 || $subtarea_id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);

    $rol_id = (int)($_SESSION['rol_id'] ?? 0);
    $miId   = (int)($_SESSION['usuario_id'] ?? 0);
    if ($miId <= 0) error_app("Sesión inválida", "Debes iniciar sesión.", 403);

    // valida visibilidad de la tarea (si no corresponde, redirige/exit)
    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    $subModel = new SubtareasModel($conn);
    $subtarea = $subModel->detallePorId($subtarea_id, $tarea_id);
    if (!$subtarea) error_app("Subtarea no encontrada", "La subtarea no existe.", 404);

    // Subtareas de ciclo recurrente NO se eliminan desde el tablero:
    // se gestionan desde el detalle de la tarea recurrente (afectan plantilla y ciclos)
    $stmtRec = $conn->prepare("SELECT subtarea_recurrente_id FROM subtareas WHERE id = ? LIMIT 1");
    $stmtRec->bind_param("i", $subtarea_id);
    $stmtRec->execute();
    $rowRec = $stmtRec->get_result()->fetch_assoc();
    $stmtRec->close();
    if (!empty($rowRec['subtarea_recurrente_id'])) {
        $_SESSION['flash_error'] = 'Esta subtarea es recurrente: elimínala desde el detalle de la tarea recurrente.';
        header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$tarea_id}");
        exit;
    }

    $puede = false;

    // Admin
    if ($rol_id === 1) $puede = true;

    // Líder (si pasó visibilidad, entonces ok)
    if ($rol_id === 2) $puede = true;

    // Usuario: creador O asignado
    if ($rol_id === 3) {
        $creado_por = (int)($subtarea['creado_por'] ?? 0);

        if ($creado_por === $miId) {
            $puede = true;
        } else {
            // asignado por pivote subtarea_participantes
            $stmt = $conn->prepare("SELECT 1 FROM subtarea_participantes WHERE id_subtarea=? AND id_usuario=? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("ii", $subtarea_id, $miId);
                $stmt->execute();
                $res = $stmt->get_result();
                $puede = ($res && $res->num_rows > 0);
                $stmt->close();
            }
        }
    }

    if (!$puede) error_app("Sin permisos", "No tienes permiso para esta acción.", 403);

    // borrar (idealmente el model borra pivote primero)
    $ok = $subModel->eliminar($subtarea_id);
    if (!$ok) error_app("Error eliminar subtarea: ".$conn->error, "No se pudo eliminar.", 500);

    //tarea_recalcular_progreso_y_estado($conn, $tarea_id);

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$tarea_id}");
    exit;
}
// ============================================================
// CALENDARIO (vista) — todos (respeta permisos por rol)
// ============================================================
if ($action === 'calendar') {

    $rol_id = (int)($_SESSION['rol_id'] ?? 0);
    $uid    = (int)($_SESSION['usuario_id'] ?? 0);

    // Catálogo grupos para filtro
    // (tu helper existe: grupos_listar($conn, true))
    $grupos = grupos_listar($conn, true);

    // Usuarios para filtro
    // Admin/Líder: todos
    // Usuario: solo él (y el endpoint de eventos igualmente lo fuerza)
    $usuariosFiltro = [];

    if (in_array($rol_id, [1,2], true)) {
        $resU = $conn->query("SELECT id, nombre FROM usuarios ORDER BY nombre ASC");
        $usuariosFiltro = $resU ? $resU->fetch_all(MYSQLI_ASSOC) : [];
    } else {
        $stmtMe = $conn->prepare("SELECT id, nombre FROM usuarios WHERE id = ? LIMIT 1");
        $stmtMe->bind_param("i", $uid);
        $stmtMe->execute();
        $rowMe = $stmtMe->get_result()->fetch_assoc();
        $stmtMe->close();
        if ($rowMe) $usuariosFiltro = [$rowMe];
    }

    include __DIR__ . '/../../views/tareas/calendario.php';
    exit;
}
// ============================================================
// CALENDARIO (JSON eventos) — respeta permisos + filtros
// GET:
//  start, end (FullCalendar, YYYY-MM-DD, end es EXCLUSIVO)
//  uid (asignado_a), grupo_id, prioridad, estado, year
// Reglas UX:
//  - Por defecto NO muestra Terminado (solo si estado viene explícito)
//  - Filtrado opcional por año completo (year=2026)
// ============================================================
if ($action === 'calendar_events') {

    header('Content-Type: application/json; charset=utf-8');

    $rol_id = (int)($_SESSION['rol_id'] ?? 0);
    $miId   = (int)($_SESSION['usuario_id'] ?? 0);

    $start = $_GET['start'] ?? null; // YYYY-MM-DD
    $end   = $_GET['end'] ?? null;   // YYYY-MM-DD (EXCLUSIVO)

    $f_uid      = isset($_GET['uid']) ? (int)$_GET['uid'] : 0;
    $f_grupo_id = isset($_GET['grupo_id']) ? (int)$_GET['grupo_id'] : 0;
    $f_prior    = trim((string)($_GET['prioridad'] ?? ''));
    $f_estado   = trim((string)($_GET['estado'] ?? ''));
    $f_year     = isset($_GET['year']) ? (int)$_GET['year'] : 0;

    // Normalizador robusto
    $norm = function($s){
        $s = trim((string)$s);
        $s = mb_strtolower($s, 'UTF-8');
        $s = str_replace(['á','é','í','ó','ú','ü','ñ'], ['a','e','i','o','u','u','n'], $s);
        $s = preg_replace('/\s+/', ' ', $s);
        $s = str_replace('_', ' ', $s);
        return $s;
    };

    // FIX IMPORTANTE:
    // Usuario normal (rol 3) NO debe forzar uid,
    // porque si no, se pierden tareas donde participa (no asignado).
    if ($rol_id === 3) {
        $f_uid = 0; // ignora uid del GET y no filtra por asignado_a
    }

    // Opcional recomendado:
    // Líder (rol 2) si intenta filtrar por otro uid, lo limitamos a sí mismo.
    if ($rol_id === 2 && $f_uid > 0 && $f_uid !== $miId) {
        $f_uid = $miId;
    }

    $where  = [];
    $params = [];
    $types  = "";

    // Solo tareas con alguna fecha
    $where[] = "(t.fecha_termino IS NOT NULL OR t.fecha_inicio IS NOT NULL)";

    // Por defecto: NO mostrar Terminadas (solo si el filtro estado viene explícito)
    if ($f_estado === '') {
        $where[] = "t.estado <> 'Terminado'";
    }

    // Filtro AÑO completo (si viene year)
    if ($f_year >= 2000 && $f_year <= 2100) {
        $yearStart = sprintf('%04d-01-01', $f_year);
        $yearEndEx = sprintf('%04d-01-01', $f_year + 1);

        $where[] = "(
            COALESCE(t.fecha_inicio, t.fecha_termino) < ?
            AND
            COALESCE(t.fecha_termino, t.fecha_inicio) >= ?
        )";
        $types  .= "ss";
        $params[] = $yearEndEx;   // exclusivo
        $params[] = $yearStart;   // inclusivo
    } else {
        // Rango calendario (overlap correcto)
        if ($start && $end) {
            $where[] = "(
                (COALESCE(t.fecha_inicio, t.fecha_termino) < ?)
                AND
                (COALESCE(t.fecha_termino, t.fecha_inicio) >= ?)
            )";
            $types  .= "ss";
            $params[] = $end;     // exclusivo
            $params[] = $start;   // inclusivo
        }
    }

    // Filtros
    // OJO: para rol 3, $f_uid se deja en 0 para NO filtrar por asignado_a
    if ($f_uid > 0) {
        $where[] = "t.asignado_a = ?";
        $types  .= "i";
        $params[] = $f_uid;
    }

    if ($f_grupo_id > 0) {
        $where[] = "t.grupo_id = ?";
        $types  .= "i";
        $params[] = $f_grupo_id;
    }

    if ($f_prior !== '') {
        $where[] = "t.prioridad = ?";
        $types  .= "s";
        $params[] = $f_prior;
    }

    // Si el usuario eligió un estado explícito (incluye Terminado), lo aplicamos
    if ($f_estado !== '') {
        $where[] = "t.estado = ?";
        $types  .= "s";
        $params[] = $f_estado;
    }

    // Permisos por rol:
    // - Rol 3 (usuario): solo lo suyo o donde participa
    // - Rol 2 (líder): solo lo suyo o donde participa
    if (in_array($rol_id, [2,3], true)) {
        $where[] = "(
            t.asignado_a = ?
            OR t.id IN (SELECT tarea_id FROM tarea_participantes WHERE usuario_id = ?)
        )";
        $types  .= "ii";
        $params[] = $miId;
        $params[] = $miId;
    }

    $sql = "
      SELECT
        t.id,
        t.proyecto_nombre,
        t.descripcion,
        t.grupo,
        t.fecha_inicio,
        t.fecha_termino,
        t.estado,
        t.prioridad,
        t.asignado_a,
        (SELECT COUNT(*) FROM subtareas s WHERE s.tarea_id = t.id) AS subtareas_count
      FROM tareas t
      " . (!empty($where) ? ("WHERE " . implode(" AND ", $where)) : "") . "
      ORDER BY COALESCE(t.fecha_termino, t.fecha_inicio) ASC, t.id DESC
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) { echo json_encode([], JSON_UNESCAPED_UNICODE); exit; }

    if (!empty($params)) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    $events = [];
    $hoy = date('Y-m-d');

    while ($row = $res->fetch_assoc()) {

        $id = (int)$row['id'];

        // ============================================================
        // Participantes (nombres) para mostrar en calendario
        // - Incluye participantes del pivote tarea_participantes
        // - Incluye también al asignado_a si existe
        // ============================================================
        $partNames = [];

        // 1) Nombres desde pivote tarea_participantes
        $stmtP = $conn->prepare("
          SELECT u.nombre
          FROM tarea_participantes tp
          INNER JOIN usuarios u ON u.id = tp.usuario_id
          WHERE tp.tarea_id = ?
          ORDER BY u.nombre ASC
        ");
        if ($stmtP) {
            $stmtP->bind_param("i", $id);
            $stmtP->execute();
            $rP = $stmtP->get_result();
            while ($p = $rP->fetch_assoc()) {
                $n = trim((string)($p['nombre'] ?? ''));
                if ($n !== '') $partNames[] = $n;
            }
            $stmtP->close();
        }

        // 2) Incluir asignado principal (si existe)
        $asignadoId = (int)($row['asignado_a'] ?? 0);
        if ($asignadoId > 0) {
            $stmtA = $conn->prepare("SELECT nombre FROM usuarios WHERE id = ? LIMIT 1");
            if ($stmtA) {
                $stmtA->bind_param("i", $asignadoId);
                $stmtA->execute();
                $rowA = $stmtA->get_result()->fetch_assoc();
                $stmtA->close();

                $encName = trim((string)($rowA['nombre'] ?? ''));
                if ($encName !== '') $partNames[] = $encName;
            }
        }

        // 3) Quitar duplicados
        $partNames = array_values(array_unique($partNames));

        $inicio  = !empty($row['fecha_inicio'])  ? substr($row['fecha_inicio'], 0, 10)  : null;
        $termino = !empty($row['fecha_termino']) ? substr($row['fecha_termino'], 0, 10) : null;

        $startDate = $inicio ?: ($termino ?: $hoy);
        $endDate   = $termino ?: $startDate;

        // FullCalendar allDay => end exclusivo
        $endExclusive = date('Y-m-d', strtotime($endDate . ' +1 day'));

        // Estado robusto + vencida real
        $estadoRaw  = (string)($row['estado'] ?? '');
        $estadoNorm = $norm($estadoRaw);

        $isDone = in_array($estadoNorm, ['terminado','finalizado','completado'], true);
        $isOverdue = (!$isDone && $endDate < $hoy);

        // Colores robustos (prioridad: vencida > terminada > en curso > azul)
        $color = '#64748b'; // gris default

        if ($isOverdue) {
            $color = '#ef4444'; // rojo
        } elseif ($isDone) {
            $color = '#22c55e'; // verde
        } elseif (in_array($estadoNorm, ['en curso','en progreso','progreso'], true)) {
            $color = '#f59e0b'; // naranja
        } elseif (in_array($estadoNorm, ['asignado','listo','pendiente'], true)) {
            $color = '#3b82f6'; // azul
        }

        $title = trim(($row['proyecto_nombre'] ?? '') . ' • ' . ($row['descripcion'] ?? ''));
        if ($title === '' || $title === '•') $title = 'Tarea #' . $id;

        $events[] = [
            'id'    => (string)$id,
            'title' => $title,
            'start' => $startDate,
            'end'   => $endExclusive,
            'allDay'=> true,

            'backgroundColor' => $color,
            'borderColor'     => $color,
            'textColor'       => '#ffffff',

            'url'   => "/SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$id}",
            'extendedProps' => [
                'estado' => $estadoRaw,
                'prioridad' => $row['prioridad'] ?? '',
                'grupo' => $row['grupo'] ?? '',
                'subtareas_count' => (int)($row['subtareas_count'] ?? 0),
                'participantes' => $partNames,
            ]
        ];
    }

    $stmt->close();
    echo json_encode($events, JSON_UNESCAPED_UNICODE);
    exit;
}


// ============================================================
// CALENDARIO — MOVER / RESIZE (Admin + Líder)
// POST:
//  csrf, tarea_id, start (Y-m-d), end_exclusive (Y-m-d)
// Reglas:
//  - Admin (rol 1): puede mover todo
//  - Líder (rol 2): solo puede mover tareas asignadas a él o donde participa
//  - Actualiza SIEMPRE fecha_inicio y fecha_termino
//  - end_exclusive -> endReal = end_exclusive - 1 day
// ============================================================
if ($action === 'calendar_move' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_check($_POST['csrf'] ?? '')) { http_response_code(403); echo "CSRF"; exit; }

    $rol_id = (int)($_SESSION['rol_id'] ?? 0);
    $miId   = (int)($_SESSION['usuario_id'] ?? 0);

    $tarea_id = (int)($_POST['tarea_id'] ?? 0);
    $start    = trim((string)($_POST['start'] ?? ''));
    $endExcl  = trim((string)($_POST['end_exclusive'] ?? ''));

    if ($tarea_id <= 0) { http_response_code(400); echo "BAD_ID"; exit; }

    //  Solo Admin o Líder
    if (!in_array($rol_id, [1,2], true)) { http_response_code(403); echo "NO_PERM"; exit; }

    //  Si es Líder, validar que la tarea sea suya o participe
    if ($rol_id === 2) {
        $stmtChk = $conn->prepare("
          SELECT 1
          FROM tareas t
          WHERE t.id = ?
            AND (
              t.asignado_a = ?
              OR t.id IN (SELECT tarea_id FROM tarea_participantes WHERE usuario_id = ?)
            )
          LIMIT 1
        ");
        if (!$stmtChk) { http_response_code(500); echo "SQL_CHK"; exit; }
        $stmtChk->bind_param("iii", $tarea_id, $miId, $miId);
        $stmtChk->execute();
        $okChk = ($stmtChk->get_result()->num_rows > 0);
        $stmtChk->close();

        if (!$okChk) { http_response_code(403); echo "NO_PERM_TASK"; exit; }
    }

    // Validar formato fecha
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) { http_response_code(400); echo "BAD_START"; exit; }
    if ($endExcl !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endExcl)) { http_response_code(400); echo "BAD_END"; exit; }

    // end_exclusive -> end real (resta 1 día). Si no viene, asumimos 1 día.
    if ($endExcl === '') {
        $endReal = $start;
    } else {
        $endReal = date('Y-m-d', strtotime($endExcl . ' -1 day'));
    }

    // Seguridad: que no quede end < start
    if ($endReal < $start) $endReal = $start;

    $stmt = $conn->prepare("UPDATE tareas SET fecha_inicio = ?, fecha_termino = ? WHERE id = ? LIMIT 1");
    if (!$stmt) { http_response_code(500); echo "SQL"; exit; }

    $stmt->bind_param("ssi", $start, $endReal, $tarea_id);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) { http_response_code(500); echo "FAIL"; exit; }

    echo "OK";
    exit;
}

// ============================================================
// AJAX: marcar adjuntos como vistos (tab Adjuntos clicado)
// ============================================================
if ($action === 'mark_adjuntos_seen') {
    header('Content-Type: application/json');
    $uid      = (int)($_SESSION['usuario_id'] ?? 0);
    $tarea_id = (int)($_POST['tarea_id'] ?? 0);
    if ($uid <= 0 || $tarea_id <= 0) { echo json_encode(['ok' => false]); exit; }

    $stmtMaxA = $conn->prepare("SELECT MAX(id) AS max_id FROM adjuntos WHERE tarea_id = ? AND subtarea_id IS NULL");
    if ($stmtMaxA) {
        $stmtMaxA->bind_param("i", $tarea_id);
        $stmtMaxA->execute();
        $midA = (int)($stmtMaxA->get_result()->fetch_assoc()['max_id'] ?? 0);
        $stmtMaxA->close();
        if ($midA > 0) {
            $stmtVA = $conn->prepare("INSERT INTO adjuntos_vistos (user_id, tarea_id, last_seen_adjunto_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE last_seen_adjunto_id = VALUES(last_seen_adjunto_id)");
            if ($stmtVA) { $stmtVA->bind_param("iii", $uid, $tarea_id, $midA); $stmtVA->execute(); $stmtVA->close(); }
        }
    }
    echo json_encode(['ok' => true]);
    exit;
}

// ============================================================
// AJAX: marcar comentarios como vistos (tab Comentarios clicado)
// ============================================================
if ($action === 'mark_comments_seen') {
    header('Content-Type: application/json');
    $uid      = (int)($_SESSION['usuario_id'] ?? 0);
    $tarea_id = (int)($_POST['tarea_id'] ?? 0);
    if ($uid <= 0 || $tarea_id <= 0) { echo json_encode(['ok' => false]); exit; }

    $stmtMax = $conn->prepare("SELECT MAX(id) AS max_id FROM comentarios WHERE tarea_id = ?");
    if ($stmtMax) {
        $stmtMax->bind_param("i", $tarea_id);
        $stmtMax->execute();
        $maxRow = $stmtMax->get_result()->fetch_assoc();
        $stmtMax->close();
        $maxId = (int)($maxRow['max_id'] ?? 0);
        if ($maxId > 0) {
            $stmtUp = $conn->prepare("
                INSERT INTO comentarios_vistos (user_id, tarea_id, last_seen_comment_id)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE last_seen_comment_id = VALUES(last_seen_comment_id)
            ");
            if ($stmtUp) {
                $stmtUp->bind_param("iii", $uid, $tarea_id, $maxId);
                $stmtUp->execute();
                $stmtUp->close();
            }
        }
    }
    echo json_encode(['ok' => true]);
    exit;
}

// ============================================================
// ============================================================
// AJAX: notificaciones — contar no leídas
// ============================================================
if ($action === 'notif_count') {
    header('Content-Type: application/json');
    $uid = (int)($_SESSION['usuario_id'] ?? 0);
    echo json_encode(['count' => notif_contar_no_leidas($conn, $uid)]);
    exit;
}

// ============================================================
// AJAX: notificaciones — listar
// ============================================================
if ($action === 'notif_list') {
    header('Content-Type: application/json');
    $uid   = (int)($_SESSION['usuario_id'] ?? 0);
    $items = notif_listar($conn, $uid);
    echo json_encode($items);
    exit;
}

// ============================================================
// AJAX: notificaciones — marcar leída
// ============================================================
if ($action === 'notif_read' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $uid = (int)($_SESSION['usuario_id'] ?? 0);
    $nid = (int)($_POST['id'] ?? 0);
    if ($nid > 0) notif_marcar_leida($conn, $nid, $uid);
    echo json_encode(['ok' => true]);
    exit;
}

// ============================================================
// AJAX: notificaciones — marcar todas leídas
// ============================================================
if ($action === 'notif_read_all' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $uid = (int)($_SESSION['usuario_id'] ?? 0);
    notif_marcar_todas_leidas($conn, $uid);
    echo json_encode(['ok' => true]);
    exit;
}

// ============================================================
// AJAX: notificaciones — marcar no leída
// ============================================================
if ($action === 'notif_unread' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $uid = (int)($_SESSION['usuario_id'] ?? 0);
    $nid = (int)($_POST['id'] ?? 0);
    if ($nid > 0) notif_marcar_no_leida($conn, $nid, $uid);
    echo json_encode(['ok' => true]);
    exit;
}

// ============================================================
// AJAX: notificaciones — vaciar todas
// ============================================================
if ($action === 'notif_clear_all' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $uid = (int)($_SESSION['usuario_id'] ?? 0);
    notif_vaciar($conn, $uid);
    echo json_encode(['ok' => true]);
    exit;
}

// ============================================================
// Acción inválida
// ============================================================
http_response_code(404);
echo "Acción no válida.";
exit;
