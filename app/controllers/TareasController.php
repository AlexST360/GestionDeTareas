<?php
// ============================================================
// Controlador de Tareas - Sistema Fuentes Bros (2026)
// Sprint: Roles / Permisos + Participantes + Asignado a + Catálogos Normalizados
// ============================================================

error_reporting(E_ALL);
ini_set('display_errors', 1);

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

// Sesión nueva obligatoria
require_login();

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

    // Líder: con “líder ve todos”, la visibilidad debe ser:
    // - si soy responsable
    // - o si estoy como participante
    if ($rid === 2) {
        if ($asignado === $uid) return true;

        $stmt = $conn->prepare("SELECT 1 FROM tarea_participantes WHERE tarea_id=? AND usuario_id=? LIMIT 1");
        $stmt->bind_param("ii", $tarea_id, $uid);
        $stmt->execute();
        $res = $stmt->get_result();
        $ok  = ($res && $res->num_rows > 0);
        $stmt->close();

        return $ok;
    }

    return false;
}

function tarea_requiere_visibilidad(mysqli $conn, int $tarea_id): array
{
    $tarea = tarea_por_id($conn, $tarea_id);
    if (!$tarea || !is_array($tarea)) {
        die("Error: la tarea no existe.");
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
        $q    = $_GET['q'] ?? null;
        $view = $_GET['view'] ?? 'activas';

        $rid = (int)($_SESSION['rol_id'] ?? 0);
        $uid = (int)($_SESSION['usuario_id'] ?? 0);

        $where  = [];
        $params = [];
        $types  = "";

        if ($view === 'terminadas') {
            $where[] = "estado = 'Terminado'";
        } else {
            $where[] = "estado != 'Terminado'";
            $view = 'activas';
        }

        if ($rid === 3) {
            $where[] = "(
                asignado_a = ?
                OR id IN (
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
                asignado_a IN (
                    SELECT id
                    FROM usuarios
                    WHERE leader_id = ? OR id = ?
                )
                OR id IN (
                    SELECT tp.tarea_id
                    FROM tarea_participantes tp
                    JOIN usuarios u ON u.id = tp.usuario_id
                    WHERE u.leader_id = ? OR u.id = ?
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
                proyecto_nombre LIKE ?
                OR descripcion LIKE ?
                OR grupo LIKE ?
            )";
            $types  .= "sss";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $sql = "SELECT * FROM tareas";
        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " ORDER BY fecha_termino ASC, id DESC";

        $stmt = $conn->prepare($sql);
        if (!$stmt) die("Error SQL: " . $conn->error);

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
        $unreadCounts = [];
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
            }
        }

        $resumen = tareas_resumen_proyectos($conn, 12);

        //  pasar unreadCounts a la vista
        $this->view('tareas/list', compact('tareas', 'resumen', 'view', 'unreadCounts'));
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

    if (!csrf_check($_POST['csrf'] ?? '')) die('Token CSRF inválido.');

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
        'estado'           => $_POST['estado'],
        'prioridad'        => $_POST['prioridad'],
        'asignado_a'       => $asignado_a,
    ]);

    if (!$tarea_id) die('Error al crear la tarea: ' . $conn->error);

    $okp = tarea_participantes_set($conn, (int)$tarea_id, $participantes);
    if (!$okp) die('Error guardando participantes: ' . $conn->error);

    header('Location: /SystemFntsBro/app/controllers/TareasController.php?action=list');
    exit;
}

// ============================================================
// EDITAR — Admin y Líder + cargar participantes actuales
// ============================================================
if ($action === 'edit') {
    require_role([1,2]);

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) die("ID inválido.");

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
    if ($tarea_id <= 0) die("ID inválido.");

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
    if ($tarea_id <= 0) die("ID inválido.");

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

    if (!csrf_check($_POST['csrf'] ?? '')) die('Token CSRF inválido.');

    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) die("ID inválido.");

    $tarea = tarea_requiere_visibilidad($conn, $id);

    $asignado_a = validar_asignado_a($conn, (int)($_POST['asignado_a'] ?? 0));

    $participantes = $_POST['participantes'] ?? [];
    if (!is_array($participantes)) $participantes = [];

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
        'estado'           => $_POST['estado'],
        'prioridad'        => $_POST['prioridad'],
        'asignado_a'       => $asignado_a,
    ]);

    if (!$ok) die("Error al actualizar tarea: " . $conn->error);

    $okp = tarea_participantes_set($conn, $id, $participantes);
    if (!$okp) die("Error guardando participantes: " . $conn->error);

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=list");
    exit;
}

// ============================================================
// ELIMINAR — SOLO ADMIN
// ============================================================
if ($action === 'delete') {
    require_role([1]);

    if (!csrf_check($_GET['csrf'] ?? '')) die('Token CSRF inválido.');

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) die("ID inválido.");

    $tarea = tarea_por_id($conn, $id);
    if (!$tarea) die("Tarea no encontrada.");

    tarea_eliminar($conn, $id);

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=list");
    exit;
}

// ============================================================
// AGREGAR COMENTARIO — todos, pero tarea visible
// (soporta hilos con parent_id)
// ============================================================
if ($action === 'comments_add' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_check($_POST['csrf'] ?? '')) die('Token CSRF inválido.');

    $tarea_id = (int)($_POST['tarea_id'] ?? 0);
    $texto    = limpiar($_POST['comentario'] ?? '');

    //  NUEVO: si viene parent_id => es respuesta
    $parent_id = isset($_POST['parent_id']) && $_POST['parent_id'] !== ''
        ? (int)$_POST['parent_id']
        : null;

    if ($tarea_id <= 0) die("ID de tarea inválido.");

    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    $usuario_name = $_SESSION['usuario_nombre'] ?? ($_SESSION['usuario_data']['nombre'] ?? 'Usuario');

    if ($texto !== '') {
        //  NUEVO: pasa parent_id para soportar hilos
        comentario_crear($conn, $tarea_id, $usuario_name, $texto, $parent_id);
    }

    //  SIEMPRE volver a la vista unificada
    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$tarea_id}#comentarios");
    exit;
}


// ============================================================
// ELIMINAR COMENTARIO — todos, pero tarea visible
// ============================================================
if ($action === 'comments_delete') {

    if (!csrf_check($_GET['csrf'] ?? '')) die('Token CSRF inválido.');

    $tarea_id = (int)($_GET['tarea_id'] ?? 0);
    $id       = (int)($_GET['id'] ?? 0);

    if ($tarea_id <= 0 || $id <= 0) die("ID inválido.");

    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    comentario_eliminar($conn, $id, $tarea_id);

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$tarea_id}#comentarios");
    exit;
}

// ============================================================
// SUBIR ARCHIVO — todos, pero tarea visible
// ============================================================
if ($action === 'upload_file' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_check($_POST['csrf'] ?? '')) die('Token CSRF inválido.');

    $tarea_id = (int)($_POST['tarea_id'] ?? 0);
    if ($tarea_id <= 0) die("ID inválido.");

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

    $upload_dir = __DIR__ . '/../../uploads/tareas/' . $tarea_id . '/';
    if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

    $unique = preg_replace('/[^A-Za-z0-9_\-\.]/', '_', pathinfo($orig_name, PATHINFO_FILENAME))
        . "__" . date('Ymd_His') . "_" . bin2hex(random_bytes(4)) . "." . $ext;

    $dest = $upload_dir . $unique;

    if (!move_uploaded_file($tmp, $dest)) die("Error subiendo archivo");

    adjunto_registrar($conn, [
        'tarea_id'        => $tarea_id,
        'nombre_original' => $orig_name,
        'nombre_guardado' => $unique,
        'tipo'            => $type,
        'tamano'          => $size,
    ]);

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$tarea_id}#archivos");
    exit;
}

// ============================================================
// ELIMINAR ARCHIVO — todos, pero tarea visible
// ============================================================
if ($action === 'delete_file') {

    if (!csrf_check($_GET['csrf'] ?? '')) die('Token CSRF inválido.');

    $tarea_id = (int)($_GET['tarea_id'] ?? 0);
    $id       = (int)($_GET['id'] ?? 0);

    if ($tarea_id <= 0 || $id <= 0) die("ID inválido.");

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

    if (!csrf_check($_POST['csrf'] ?? '')) die('Token CSRF inválido.');

    $tarea_id = (int)($_POST['tarea_id'] ?? 0);
    if ($tarea_id <= 0) die("ID inválido.");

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
    if (!$stmt) die("Error SQL: " . $conn->error);

    $stmt->bind_param("i", $tarea_id);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) die("No se pudo terminar la tarea: " . $conn->error);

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

    if (!csrf_check($_POST['csrf'] ?? '')) die('Token CSRF inválido.');

    $rol_id = (int)($_SESSION['rol_id'] ?? 0);
    $es_admin_lider = in_array($rol_id, [1,2], true);

    $miId = (int)($_SESSION['usuario_id'] ?? 0);
    if ($miId <= 0) die('Sesión inválida');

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

    header('Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id=' . $tarea_id);
    exit;
}

// CAMBIAR ESTADO SUBTAREA — Admin/Líder/Usuario (si la tarea es visible)
if ($action === 'subtask_status' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_check($_POST['csrf'] ?? '')) die('Token CSRF inválido.');

    $tarea_id    = (int)($_POST['tarea_id'] ?? 0);
    $subtarea_id = (int)($_POST['subtarea_id'] ?? 0);
    $estado      = $_POST['estado'] ?? 'pendiente';

    if ($tarea_id <= 0 || $subtarea_id <= 0) die("ID inválido.");

    // tarea visible para el usuario
    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    subtarea_cambiar_estado($conn, $subtarea_id, $estado);
    //tarea_recalcular_progreso_y_estado($conn, $tarea_id);

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id={$tarea_id}");
    exit;
}


// ============================================================
// DETAIL (vista Asana)
// ============================================================
if ($action === 'detail') {

    $tarea_id = (int)($_GET['tarea_id'] ?? 0);
    if ($tarea_id <= 0) die("ID inválido.");

    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    // Subtareas (con creado_por_nombre)
    $subModel  = new SubtareasModel($conn);
    $subtareas = $subModel->listarPorTarea($tarea_id);
    $sub_stats = $subModel->stats($tarea_id);

    // Adjuntos + comentarios
    $comentarios = comentarios_listar($conn, $tarea_id);
    $adjuntos    = adjuntos_listar($conn, $tarea_id);

    // ============================================================
    // NOTIF NIVEL 1: marcar comentarios como vistos al entrar al detalle
    // (user_id + tarea_id => last_seen_comment_id = MAX(comentarios.id))
    // ============================================================
    $uid = (int)($_SESSION['usuario_id'] ?? 0);
    if ($uid > 0) {
        $stmtMax = $conn->prepare("SELECT MAX(id) AS max_id FROM comentarios WHERE tarea_id = ?");
        if ($stmtMax) {
            $stmtMax->bind_param("i", $tarea_id);
            $stmtMax->execute();
            $maxRow = $stmtMax->get_result()->fetch_assoc();
            $stmtMax->close();

            $maxId = (int)($maxRow['max_id'] ?? 0);

            // Solo guardamos si existe al menos 1 comentario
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

    if ($tarea_id <= 0 || $subtarea_id <= 0) die("ID inválido.");

    // valida visibilidad tarea
    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    // carga subtarea
    $subModel = new SubtareasModel($conn);
    $subtarea = $subModel->detallePorId($subtarea_id, $tarea_id);
    if (!$subtarea) die("Subtarea no encontrada.");

    // MULTI: carga asignados desde pivote
    $asignadosSubtarea = $subModel->getAsignados($subtarea_id);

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

    include __DIR__ . '/../../views/tareas/subtarea_detalle.php';
    exit;
}

// ============================================================
// SUBTAREA: AGREGAR COMENTARIO — todos si la tarea es visible
// (soporta hilos con parent_id)
// ============================================================
if ($action === 'subtask_comments_add' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_check($_POST['csrf'] ?? '')) die('Token CSRF inválido.');

    $tarea_id    = (int)($_POST['tarea_id'] ?? 0);
    $subtarea_id = (int)($_POST['subtarea_id'] ?? 0);
    $texto       = limpiar($_POST['comentario'] ?? '');

    // parent_id opcional para respuestas
    $parent_id = isset($_POST['parent_id']) && $_POST['parent_id'] !== ''
        ? (int)$_POST['parent_id']
        : null;

    if ($tarea_id <= 0 || $subtarea_id <= 0) die("ID inválido.");

    // valida visibilidad tarea
    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    $usuario_name = $_SESSION['usuario_nombre'] ?? ($_SESSION['usuario_data']['nombre'] ?? 'Usuario');

    if ($texto !== '') {
        comentario_subtarea_crear($conn, $tarea_id, $subtarea_id, $usuario_name, $texto, $parent_id);
    }

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=subtask_view&tarea_id={$tarea_id}&subtarea_id={$subtarea_id}#comentarios");
    exit;
}

// ============================================================
// SUBTAREA: ELIMINAR COMENTARIO — todos si la tarea es visible
// ============================================================
if ($action === 'subtask_comments_delete') {

    if (!csrf_check($_GET['csrf'] ?? '')) die('Token CSRF inválido.');

    $tarea_id    = (int)($_GET['tarea_id'] ?? 0);
    $subtarea_id = (int)($_GET['subtarea_id'] ?? 0);
    $id          = (int)($_GET['id'] ?? 0);

    if ($tarea_id <= 0 || $subtarea_id <= 0 || $id <= 0) die("ID inválido.");

    // valida visibilidad tarea
    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    comentario_subtarea_eliminar($conn, $id, $tarea_id, $subtarea_id);

    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=subtask_view&tarea_id={$tarea_id}&subtarea_id={$subtarea_id}#comentarios");
    exit;
}

// ============================================================
// UPDATE SUBTAREA (desde vista subtarea_detalle)
// - NO asigna aquí
// - Solo: titulo, descripcion, estado
// ============================================================
if ($action === 'subtask_update' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_check($_POST['csrf'] ?? '')) die('Token CSRF inválido.');

    $tarea_id    = (int)($_POST['tarea_id'] ?? 0);
    $subtarea_id = (int)($_POST['subtarea_id'] ?? 0);

    if ($tarea_id <= 0 || $subtarea_id <= 0) die("ID inválido.");

    // valida visibilidad tarea
    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    $titulo = limpiar($_POST['titulo'] ?? '');
    if ($titulo === '') die("Título inválido.");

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

    if (!csrf_check($_GET['csrf'] ?? '')) die('Token CSRF inválido.');

    $tarea_id    = (int)($_GET['tarea_id'] ?? 0);
    $subtarea_id = (int)($_GET['subtarea_id'] ?? 0);

    if ($tarea_id <= 0 || $subtarea_id <= 0) die("ID inválido.");

    $rol_id = (int)($_SESSION['rol_id'] ?? 0);
    $miId   = (int)($_SESSION['usuario_id'] ?? 0);
    if ($miId <= 0) die("Sesión inválida.");

    // valida visibilidad de la tarea (si no corresponde, redirige/exit)
    $tarea = tarea_requiere_visibilidad($conn, $tarea_id);

    $subModel = new SubtareasModel($conn);
    $subtarea = $subModel->detallePorId($subtarea_id, $tarea_id);
    if (!$subtarea) die("Subtarea no encontrada.");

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

    if (!$puede) die("Sin permisos para eliminar esta subtarea.");

    // borrar (idealmente el model borra pivote primero)
    $ok = $subModel->eliminar($subtarea_id);
    if (!$ok) die("No se pudo eliminar la subtarea.");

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

    // ✅ Solo Admin o Líder
    if (!in_array($rol_id, [1,2], true)) { http_response_code(403); echo "NO_PERM"; exit; }

    // ✅ Si es Líder, validar que la tarea sea suya o participe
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
// Acción inválida
// ============================================================
http_response_code(404);
echo "Acción no válida.";
exit;
