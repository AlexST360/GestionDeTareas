<?php
// =========================================================
// 🔹 Conexión a base de datos
// =========================================================
require_once __DIR__ . '/../../config/config.php';

// =========================================================
// 🔹 Funciones generales del sistema Fuentes Bros
// =========================================================

function limpiar($dato) {
    return htmlspecialchars(strip_tags(trim($dato)), ENT_QUOTES, 'UTF-8');
}

// =========================================================
// 🔹 Protección CSRF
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
// 🔹 Funciones Dashboard (Panel principal)
// =========================================================

/**
 * Contar tareas según estado (Ej: 'En curso', 'Terminado', 'Listo')
 */
function tareas_contar_estado($estado) {
    global $conn;
    if (!$conn) return 0;

    $sql = "SELECT COUNT(*) AS total FROM tareas WHERE estado = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $estado);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $res['total'] ?? 0;
}

/**
 * Contar tareas próximas a vencer (2 días o menos)
 */
function tareas_por_vencer() {
    global $conn;
    if (!$conn) return 0;

    $sql = "
        SELECT COUNT(*) AS total 
        FROM tareas 
        WHERE fecha_termino IS NOT NULL 
          AND DATEDIFF(fecha_termino, CURDATE()) BETWEEN 0 AND 2 
          AND estado NOT IN ('Terminado', 'Listo')
    ";
    $res = $conn->query($sql)->fetch_assoc();
    return $res['total'] ?? 0;
}

/**
 * Contar tareas totales
 */
function tareas_total() {
    global $conn;
    if (!$conn) return 0;

    $res = $conn->query("SELECT COUNT(*) AS total FROM tareas")->fetch_assoc();
    return $res['total'] ?? 0;
}

// =========================================================
// 🔹 Formato de fecha
// =========================================================

function formato_fecha($fecha) {
    if (!$fecha) return '-';
    return date('d/m/Y', strtotime($fecha));
}

// =========================================================
// 🔹 Depuración opcional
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
// 🔹 Comentarios (Tareas) — Crear + Listar con Hilos (WhatsApp)
// =========================================================

/**
 * Crea un comentario en una tarea.
 * - Si $parent_id es NULL => comentario padre
 * - Si $parent_id tiene ID => respuesta a comentario padre
 */
function comentario_crear(mysqli $conn, int $tarea_id, string $usuario, string $texto, ?int $parent_id = null): bool
{
    $texto = trim($texto);
    if ($tarea_id <= 0 || $texto === '') return false;

    //  Seguridad mínima: usuario y texto limpios (tu limpiar ya hace strip_tags/htmlspecialchars)
    $usuario = limpiar($usuario);
    $texto   = limpiar($texto);

    if ($parent_id === null) {
        // Padre
        $sql = "INSERT INTO comentarios (tarea_id, usuario, comentario, parent_id) VALUES (?, ?, ?, NULL)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) return false;

        $stmt->bind_param("iss", $tarea_id, $usuario, $texto);
    } else {
        // Respuesta
        //  Validación: el parent_id debe existir y pertenecer a la misma tarea (evita manipulación POST)
        $check = $conn->prepare("SELECT id FROM comentarios WHERE id = ? AND tarea_id = ? LIMIT 1");
        if (!$check) return false;
        $check->bind_param("ii", $parent_id, $tarea_id);
        $check->execute();
        $res = $check->get_result();
        $okParent = ($res && $res->num_rows > 0);
        $check->close();

        if (!$okParent) return false;

        $sql = "INSERT INTO comentarios (tarea_id, usuario, comentario, parent_id) VALUES (?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) return false;

        $stmt->bind_param("issi", $tarea_id, $usuario, $texto, $parent_id);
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
        "SELECT id, tarea_id, subtarea_id, usuario_id, usuario, comentario, fecha, parent_id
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

function comentario_subtarea_crear(mysqli $conn, int $tarea_id, int $subtarea_id, string $usuario, string $texto, ?int $parent_id = null): bool
{
    $texto = trim($texto);
    if ($tarea_id <= 0 || $subtarea_id <= 0 || $texto === '') return false;

    $usuario = limpiar($usuario);
    $texto   = limpiar($texto);

    if ($parent_id === null) {
        $sql = "INSERT INTO comentarios (tarea_id, subtarea_id, usuario, comentario, parent_id)
                VALUES (?, ?, ?, ?, NULL)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) return false;
        $stmt->bind_param("iiss", $tarea_id, $subtarea_id, $usuario, $texto);
    } else {
        $check = $conn->prepare("SELECT id FROM comentarios WHERE id=? AND tarea_id=? AND subtarea_id=? LIMIT 1");
        if (!$check) return false;
        $check->bind_param("iii", $parent_id, $tarea_id, $subtarea_id);
        $check->execute();
        $res = $check->get_result();
        $okParent = ($res && $res->num_rows > 0);
        $check->close();
        if (!$okParent) return false;

        $sql = "INSERT INTO comentarios (tarea_id, subtarea_id, usuario, comentario, parent_id)
                VALUES (?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) return false;
        $stmt->bind_param("iissi", $tarea_id, $subtarea_id, $usuario, $texto, $parent_id);
    }

    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function comentarios_subtarea_listar(mysqli $conn, int $tarea_id, int $subtarea_id)
{
    if ($tarea_id <= 0 || $subtarea_id <= 0) return false;

    $stmt = $conn->prepare(
        "SELECT id, tarea_id, subtarea_id, usuario_id, usuario, comentario, fecha, parent_id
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
