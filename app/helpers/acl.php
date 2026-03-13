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
 * Reglas base:
 * - Admin (1): ve todo
 * - Usuario (3): solo tareas asignadas a él (asignado_a)
 *
 * Nota: la regla completa de Líder (2) la cerramos en el Sprint 1 Paso 4
 * con query real de equipo (leader_id).
 */
function user_can_view_task(array $tarea): bool {
    $uid = (int)($_SESSION['usuario_id'] ?? 0);
    $rid = (int)($_SESSION['rol_id'] ?? 0);

    if ($uid <= 0 || $rid <= 0) return false;

    if ($rid === 1) return true; // admin

    if ($rid === 3) {
        return isset($tarea['asignado_a']) && (int)$tarea['asignado_a'] === $uid;
    }

    // Líder (2) lo dejamos abierto por ahora; se define exacto con SQL en Paso 4
    if ($rid === 2) return true;

    return false;
}
