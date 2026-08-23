<?php
// ============================================================
// ACL / Permisos - Sistema Fuentes Bros
// ============================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/auth.php';

/**
 * Requiere que el usuario tenga uno de estos roles (rol_id)
 * Ej: require_role([1]) -> solo admin
 *     require_role([1,2]) -> admin o líder
 */
function require_role(array $roles): void {
    $rol_id = $_SESSION['rol_id'] ?? null;

    if ($rol_id === null || !in_array((int)$rol_id, $roles, true)) {
        header("Location: /SystemFntsBro/views/panel.php");
        exit;
    }
}

/**
 * Verifica si el usuario puede ver una tarea según rol.
 * Solo usar cuando NO hay conexión a BD disponible (casos sin $conn).
 * Para la comprobación real con equipo del Líder usar tarea_es_visible_para_usuario() en TareasController.
 *
 * Reglas:
 * - Admin (1): ve todo
 * - Líder (2): solo tareas donde es responsable directo (sin verificar equipo — usar la función con $conn para eso)
 * - Usuario (3): solo tareas asignadas a él
 */
function user_can_view_task(array $tarea): bool {
    $uid = (int)($_SESSION['usuario_id'] ?? 0);
    $rid = (int)($_SESSION['rol_id'] ?? 0);

    if ($uid <= 0 || $rid <= 0) return false;

    if ($rid === 1) return true;

    // Líder y Usuario: solo si es el responsable directo
    return isset($tarea['asignado_a']) && (int)$tarea['asignado_a'] === $uid;
}
