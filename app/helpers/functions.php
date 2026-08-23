<?php
// =========================================================
//  Conexión a base de datos
// =========================================================
require_once __DIR__ . '/../../config/config.php';

// =========================================================
//  Funciones generales del sistema Fuentes Bros
// =========================================================

// =========================================================
//  Manejo centralizado de errores
// =========================================================

/**
 * Detiene la ejecución con un error logeado y una página amigable.
 * Usar en lugar de die() en todos los controladores.
 *
 * @param string $log_msg   Mensaje completo para el log (puede incluir datos sensibles)
 * @param string $user_msg  Mensaje que verá el usuario (nunca datos técnicos)
 * @param int    $code      HTTP status code (400, 403, 404, 500…)
 */
function error_app(string $log_msg, string $user_msg = 'Ha ocurrido un error. Intenta de nuevo.', int $code = 400): never
{
    error_log('[SystemFntsBro] ' . $log_msg);
    http_response_code($code);
    $safe = htmlspecialchars($user_msg, ENT_QUOTES, 'UTF-8');
    $back = htmlspecialchars($_SERVER['HTTP_REFERER'] ?? '/SystemFntsBro/views/panel.php', ENT_QUOTES, 'UTF-8');
    echo "<!DOCTYPE html><html lang='es'><head><meta charset='UTF-8'>
<title>Error — Fuentes Bros</title>
<link href='https://fonts.googleapis.com/css2?family=Jost:wght@400;600&display=swap' rel='stylesheet'>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:Jost,sans-serif;background:#EEF2F7;display:flex;align-items:center;justify-content:center;min-height:100vh}
.box{background:#fff;border-radius:10px;padding:40px 48px;border:1px solid #D8E2EE;text-align:center;max-width:420px;width:90%}
.code{font-size:48px;font-weight:800;color:#D8E2EE;margin-bottom:8px}
h2{color:#1a2b5e;font-size:18px;font-weight:600;margin-bottom:10px}
p{color:#4a5f82;font-size:14px;margin-bottom:24px;line-height:1.6}
a{display:inline-block;background:#2ec4b6;color:#fff;text-decoration:none;padding:10px 24px;border-radius:6px;font-size:14px;font-weight:600}
a:hover{background:#1fa99d}
</style></head>
<body><div class='box'>
<div class='code'>{$code}</div>
<h2>Algo salió mal</h2>
<p>{$safe}</p>
<a href='{$back}'>← Volver</a>
</div></body></html>";
    exit;
}

function limpiar($dato) {
    return htmlspecialchars(strip_tags(trim($dato)), ENT_QUOTES, 'UTF-8');
}

// =========================================================
//  Validación MIME real para uploads
// =========================================================

function validar_mime(string $tmp, string $ext): bool
{
    $map = [
        'pdf'  => ['application/pdf', 'application/x-pdf', 'application/octet-stream'],
        'png'  => ['image/png', 'application/octet-stream'],
        'jpg'  => ['image/jpeg', 'image/jpg', 'image/pjpeg', 'application/octet-stream'],
        'jpeg' => ['image/jpeg', 'image/jpg', 'image/pjpeg', 'application/octet-stream'],
        'gif'  => ['image/gif', 'application/octet-stream'],
        'xls'  => ['application/vnd.ms-excel', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'csv'  => ['text/csv', 'text/plain', 'application/csv', 'text/x-csv', 'application/octet-stream'],
        'doc'  => ['application/msword', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'ppt'  => ['application/vnd.ms-powerpoint', 'application/octet-stream'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
        'txt'  => ['text/plain', 'text/x-log', 'inode/x-empty', 'application/octet-stream'],
    ];
    if (!isset($map[$ext])) return false;
    if (!class_exists('finfo')) return true;
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    return in_array($mime, $map[$ext], true);
}

// =========================================================
//  Protección CSRF
// =========================================================

function csrf_token() {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_check($token) {
    if (session_status() === PHP_SESSION_NONE) session_start();
    return isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token ?? '');
}

// =========================================================
//  Funciones Dashboard (Panel principal)
// =========================================================

function _dashboard_rol_where(string &$types, array &$params): string
{
    $rid = (int)($_SESSION['rol_id'] ?? 0);
    $uid = (int)($_SESSION['usuario_id'] ?? 0);

    if ($rid === 3) {
        $types .= 'ii';
        $params[] = $uid;
        $params[] = $uid;
        return "AND (t.asignado_a = ? OR t.id IN (SELECT tarea_id FROM tarea_participantes WHERE usuario_id = ?))";
    }
    if ($rid === 2) {
        $types .= 'iiii';
        $params[] = $uid; $params[] = $uid;
        $params[] = $uid; $params[] = $uid;
        return "AND (
            t.asignado_a IN (SELECT id FROM usuarios WHERE leader_id = ? OR id = ?)
            OR t.id IN (
                SELECT tp.tarea_id FROM tarea_participantes tp
                JOIN usuarios u2 ON u2.id = tp.usuario_id
                WHERE u2.leader_id = ? OR u2.id = ?
            )
        )";
    }
    return ''; // Admin: sin filtro
}

function tareas_contar_estado($estado) {
    global $conn;
    if (!$conn) return 0;

    $types  = 's';
    $params = [$estado];
    $extra  = _dashboard_rol_where($types, $params);

    $sql  = "SELECT COUNT(*) AS total FROM tareas t WHERE t.estado = ? $extra";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return 0;
    if (!empty($params)) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int)($res['total'] ?? 0);
}

function tareas_contar_activas() {
    global $conn;
    if (!$conn) return 0;

    $types  = '';
    $params = [];
    $extra  = _dashboard_rol_where($types, $params);

    $sql = "SELECT COUNT(*) AS total FROM tareas t
            WHERE t.estado NOT IN ('Terminado','Listo') $extra";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return 0;
    if (!empty($params)) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int)($res['total'] ?? 0);
}

function tareas_por_vencer() {
    global $conn;
    if (!$conn) return 0;

    $types  = '';
    $params = [];
    $extra  = _dashboard_rol_where($types, $params);

    $sql = "
        SELECT COUNT(*) AS total
        FROM tareas t
        WHERE t.fecha_termino IS NOT NULL
          AND DATEDIFF(t.fecha_termino, CURDATE()) BETWEEN 0 AND 7
          AND t.estado NOT IN ('Terminado', 'Listo')
          $extra
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return 0;
    if (!empty($params)) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int)($res['total'] ?? 0);
}

function tareas_total() {
    global $conn;
    if (!$conn) return 0;

    $types  = '';
    $params = [];
    $extra  = _dashboard_rol_where($types, $params);

    $sql  = "SELECT COUNT(*) AS total FROM tareas t WHERE 1=1 $extra";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return 0;
    if (!empty($params)) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int)($res['total'] ?? 0);
}

// =========================================================
//  Formato de fecha
// =========================================================

function formato_fecha($fecha) {
    if (!$fecha) return '-';
    return date('d/m/Y', strtotime($fecha));
}

// =========================================================
//  Depuración opcional
// =========================================================

function debug($data) {
    echo "<pre style='background:#111;color:#0f0;padding:10px;border-radius:5px'>";
    print_r($data);
    echo "</pre>";
}


function tarea_estado_plazo(array $tarea): array {
    // Retorna:
    // ['key' => 'ok'|'late'|'due_today'|'open'|'no_deadline', 'label' => '...', 'color' => '...']
    // color lo adaptas a tu CSS (ej: green, red, yellow, etc.)

    $plazo = trim((string)($tarea['fecha_termino'] ?? ''));
    $cerrada = (($tarea['estado'] ?? '') === 'Terminado');

    // fecha real de cierre: prioriza cierre_manual_en si existe
    $cierre = trim((string)($tarea['cierre_manual_en'] ?? ''));

    // Si NO hay plazo
    if ($plazo === '' || $plazo === '0000-00-00') {
        return [
            'key' => 'no_deadline',
            'label' => $cerrada ? 'Terminada' : 'Sin plazo',
            'color' => $cerrada ? 'green' : 'gray'
        ];
    }

    // Normaliza a fechas (Y-m-d)
    $plazo_date = substr($plazo, 0, 10);

    // Si está cerrada, comparar cierre_real vs plazo_objetivo
    if ($cerrada) {
        if ($cierre !== '' && $cierre !== '0000-00-00 00:00:00') {
            $cierre_date = substr($cierre, 0, 10);

            if ($cierre_date <= $plazo_date) {
                return ['key'=>'ok','label'=>'Terminada a tiempo','color'=>'green'];
            }
            return ['key'=>'late','label'=>'Terminada fuera de plazo','color'=>'red'];
        }

        // Si por alguna razón no hay cierre_manual_en, igual marca terminada sin juicio
        return ['key'=>'ok','label'=>'Terminada','color'=>'green'];
    }

    // Si está abierta, comparar HOY vs plazo_objetivo
    $hoy = date('Y-m-d');

    if ($hoy < $plazo_date)  return ['key'=>'open','label'=>'En plazo','color'=>'blue'];
    if ($hoy === $plazo_date) return ['key'=>'due_today','label'=>'Vence hoy','color'=>'yellow'];
    return ['key'=>'late','label'=>'Atrasada','color'=>'red'];
}

// =========================================================
//  Comentarios (Tareas) — Crear + Listar con Hilos (WhatsApp)
// =========================================================

/**
 * Crea un comentario en una tarea.
 * - Si $parent_id es NULL => comentario padre
 * - Si $parent_id tiene ID => respuesta a comentario padre
 */
function comentario_crear(mysqli $conn, int $tarea_id, string $usuario, string $texto, ?int $parent_id = null, ?string $imagen_nombre = null): bool
{
    $texto = trim($texto);
    // Permitir comentario vacío si trae imagen
    if ($tarea_id <= 0 || ($texto === '' && $imagen_nombre === null)) return false;

    $usuario = limpiar($usuario);
    if ($texto !== '') $texto = limpiar($texto);

    if ($parent_id === null) {
        $sql = "INSERT INTO comentarios (tarea_id, usuario, comentario, parent_id, imagen_nombre) VALUES (?, ?, ?, NULL, ?)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) return false;
        $stmt->bind_param("isss", $tarea_id, $usuario, $texto, $imagen_nombre);
    } else {
        $check = $conn->prepare("SELECT id FROM comentarios WHERE id = ? AND tarea_id = ? LIMIT 1");
        if (!$check) return false;
        $check->bind_param("ii", $parent_id, $tarea_id);
        $check->execute();
        $okParent = ($check->get_result()->num_rows > 0);
        $check->close();
        if (!$okParent) return false;

        $sql = "INSERT INTO comentarios (tarea_id, usuario, comentario, parent_id, imagen_nombre) VALUES (?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) return false;
        $stmt->bind_param("issis", $tarea_id, $usuario, $texto, $parent_id, $imagen_nombre);
    }

    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

/**
 * Lista comentarios de una tarea con orden listo para render de hilos.
 * Padres primero (parent_id NULL), luego respuestas por parent_id, y fecha ascendente.
 */
function comentarios_listar(mysqli $conn, int $tarea_id)
{
    if ($tarea_id <= 0) return false;

    $stmt = $conn->prepare(
        "SELECT id, tarea_id, subtarea_id, usuario_id, usuario, comentario, fecha, parent_id, imagen_nombre
         FROM comentarios
         WHERE tarea_id = ?
           AND (subtarea_id IS NULL OR subtarea_id = 0)
         ORDER BY
           (parent_id IS NOT NULL),
           parent_id ASC,
           fecha ASC, id ASC"
    );

    if (!$stmt) return false;

    $stmt->bind_param("i", $tarea_id);
    $stmt->execute();
    return $stmt->get_result();
}


// =========================================================
// 🔹 Comentarios (Subtareas) — Crear + Listar + Eliminar (con hilos)
// =========================================================

function comentario_subtarea_crear(mysqli $conn, int $tarea_id, int $subtarea_id, string $usuario, string $texto, ?int $parent_id = null, ?string $imagen_nombre = null): bool
{
    $texto = trim($texto);
    if ($tarea_id <= 0 || $subtarea_id <= 0 || ($texto === '' && $imagen_nombre === null)) return false;

    $usuario = limpiar($usuario);
    if ($texto !== '') $texto = limpiar($texto);

    if ($parent_id === null) {
        $sql = "INSERT INTO comentarios (tarea_id, subtarea_id, usuario, comentario, parent_id, imagen_nombre)
                VALUES (?, ?, ?, ?, NULL, ?)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) return false;
        $stmt->bind_param("iisss", $tarea_id, $subtarea_id, $usuario, $texto, $imagen_nombre);
    } else {
        $check = $conn->prepare("SELECT id FROM comentarios WHERE id=? AND tarea_id=? AND subtarea_id=? LIMIT 1");
        if (!$check) return false;
        $check->bind_param("iii", $parent_id, $tarea_id, $subtarea_id);
        $check->execute();
        $okParent = ($check->get_result()->num_rows > 0);
        $check->close();
        if (!$okParent) return false;

        $sql = "INSERT INTO comentarios (tarea_id, subtarea_id, usuario, comentario, parent_id, imagen_nombre)
                VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) return false;
        $stmt->bind_param("iissis", $tarea_id, $subtarea_id, $usuario, $texto, $parent_id, $imagen_nombre);
    }

    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function comentarios_subtarea_listar(mysqli $conn, int $tarea_id, int $subtarea_id)
{
    if ($tarea_id <= 0 || $subtarea_id <= 0) return false;

    $stmt = $conn->prepare(
        "SELECT id, tarea_id, subtarea_id, usuario_id, usuario, comentario, fecha, parent_id, imagen_nombre
         FROM comentarios
         WHERE tarea_id = ?
           AND subtarea_id = ?
         ORDER BY
           (parent_id IS NOT NULL),
           parent_id ASC,
           fecha ASC, id ASC"
    );

    if (!$stmt) return false;

    $stmt->bind_param("ii", $tarea_id, $subtarea_id);
    $stmt->execute();
    return $stmt->get_result();
}


function comentario_subtarea_eliminar(mysqli $conn, int $id, int $tarea_id, int $subtarea_id): bool
{
    if ($id <= 0 || $tarea_id <= 0 || $subtarea_id <= 0) return false;

    $stmt = $conn->prepare("DELETE FROM comentarios WHERE id=? AND tarea_id=? AND subtarea_id=? LIMIT 1");
    if (!$stmt) return false;

    $stmt->bind_param("iii", $id, $tarea_id, $subtarea_id);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

// =========================================================
//  NOTIFICACIONES INTERNAS
// =========================================================

function notif_crear(mysqli $conn, int $usuario_id, string $tipo, int $tarea_id, string $mensaje, ?int $comentario_id = null, ?int $subtarea_id = null): void
{
    if ($usuario_id <= 0) return;
    $stmt = $conn->prepare(
        "INSERT INTO notificaciones (usuario_id, tipo, tarea_id, mensaje, comentario_id, subtarea_id) VALUES (?, ?, ?, ?, ?, ?)"
    );
    if (!$stmt) return;
    $stmt->bind_param("isisii", $usuario_id, $tipo, $tarea_id, $mensaje, $comentario_id, $subtarea_id);
    $stmt->execute();
    $stmt->close();
}

function notif_contar_no_leidas(mysqli $conn, int $usuario_id): int
{
    if ($usuario_id <= 0) return 0;
    $stmt = $conn->prepare("SELECT COUNT(*) FROM notificaciones WHERE usuario_id = ? AND leida = 0");
    if (!$stmt) return 0;
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
    return (int)$count;
}

function notif_listar(mysqli $conn, int $usuario_id, int $limit = 25): array
{
    if ($usuario_id <= 0) return [];
    $stmt = $conn->prepare(
        "SELECT id, tipo, tarea_id, subtarea_id, comentario_id, mensaje, leida, creada_en
         FROM notificaciones WHERE usuario_id = ?
         ORDER BY creada_en DESC LIMIT ?"
    );
    if (!$stmt) return [];
    $stmt->bind_param("ii", $usuario_id, $limit);
    $stmt->execute();
    $rows = [];
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) $rows[] = $r;
    $stmt->close();
    return $rows;
}

function notif_marcar_leida(mysqli $conn, int $notif_id, int $usuario_id): void
{
    $stmt = $conn->prepare("UPDATE notificaciones SET leida = 1 WHERE id = ? AND usuario_id = ?");
    if ($stmt) { $stmt->bind_param("ii", $notif_id, $usuario_id); $stmt->execute(); $stmt->close(); }
}

function notif_marcar_todas_leidas(mysqli $conn, int $usuario_id): void
{
    $stmt = $conn->prepare("UPDATE notificaciones SET leida = 1 WHERE usuario_id = ?");
    if ($stmt) { $stmt->bind_param("i", $usuario_id); $stmt->execute(); $stmt->close(); }
}

function notif_marcar_no_leida(mysqli $conn, int $notif_id, int $usuario_id): void
{
    $stmt = $conn->prepare("UPDATE notificaciones SET leida = 0 WHERE id = ? AND usuario_id = ?");
    if ($stmt) { $stmt->bind_param("ii", $notif_id, $usuario_id); $stmt->execute(); $stmt->close(); }
}

function notif_vaciar(mysqli $conn, int $usuario_id): void
{
    $stmt = $conn->prepare("DELETE FROM notificaciones WHERE usuario_id = ?");
    if ($stmt) { $stmt->bind_param("i", $usuario_id); $stmt->execute(); $stmt->close(); }
}

// Notifica a encargados de una tarea (creador + asignado + participantes), excepto el actor
function notif_a_encargados(mysqli $conn, int $tarea_id, int $actor_id, string $tipo, string $mensaje, ?int $comentario_id = null, ?int $subtarea_id = null): void
{
    $st = $conn->prepare("SELECT asignado_a, creado_por FROM tareas WHERE id = ?");
    if (!$st) return;
    $st->bind_param("i", $tarea_id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();

    $notificados = [$actor_id];

    // Notificar al creador de la tarea
    $creador = (int)($row['creado_por'] ?? 0);
    if ($creador > 0 && !in_array($creador, $notificados)) {
        notif_crear($conn, $creador, $tipo, $tarea_id, $mensaje, $comentario_id, $subtarea_id);
        $notificados[] = $creador;
    }

    $asignado = (int)($row['asignado_a'] ?? 0);
    if ($asignado > 0 && !in_array($asignado, $notificados)) {
        notif_crear($conn, $asignado, $tipo, $tarea_id, $mensaje, $comentario_id, $subtarea_id);
        $notificados[] = $asignado;
    }

    $st2 = $conn->prepare("SELECT usuario_id FROM tarea_participantes WHERE tarea_id = ?");
    if (!$st2) return;
    $st2->bind_param("i", $tarea_id);
    $st2->execute();
    $res2 = $st2->get_result();
    while ($p = $res2->fetch_assoc()) {
        $uid = (int)$p['usuario_id'];
        if (!in_array($uid, $notificados)) {
            notif_crear($conn, $uid, $tipo, $tarea_id, $mensaje, $comentario_id, $subtarea_id);
            $notificados[] = $uid;
        }
    }
    $st2->close();
}
