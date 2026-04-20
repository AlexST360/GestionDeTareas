<?php
// ============================================================
// Tests: Permisos por rol — user_can_view_task()
// ============================================================

require_once __DIR__ . '/TestRunner.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/auth.php';
require_once __DIR__ . '/../app/helpers/acl.php';

$t = new TestRunner('Permisos por Rol');

// Guardar sesión original para restaurarla al terminar
$_session_backup = [
    'usuario_id' => $_SESSION['usuario_id'] ?? null,
    'rol_id'     => $_SESSION['rol_id']     ?? null,
];

// Helper para simular sesión
function set_session(int $uid, int $rol_id): void {
    $_SESSION['usuario_id'] = $uid;
    $_SESSION['rol_id']     = $rol_id;
}

// ─── ADMIN (rol_id = 1) ───────────────────────────────────────
set_session(1, 1);

$tarea_ajena   = ['asignado_a' => 99];
$tarea_propia  = ['asignado_a' => 1];
$tarea_sin_asig = [];

$t->assert(user_can_view_task($tarea_ajena),    'Admin: puede ver tarea asignada a otro');
$t->assert(user_can_view_task($tarea_propia),   'Admin: puede ver su propia tarea');
$t->assert(user_can_view_task($tarea_sin_asig), 'Admin: puede ver tarea sin asignar');

// ─── LÍDER (rol_id = 2) ───────────────────────────────────────
set_session(2, 2);

$tarea_de_lider = ['asignado_a' => 2];
$tarea_de_otro  = ['asignado_a' => 5];

$t->assert(user_can_view_task($tarea_de_lider), 'Líder: puede ver tarea asignada a sí mismo');
$t->assert(!user_can_view_task($tarea_de_otro), 'Líder: NO puede ver tarea asignada a otro usuario');
$t->assert(!user_can_view_task([]),             'Líder: NO puede ver tarea sin asignado_a');

// ─── USUARIO (rol_id = 3) ─────────────────────────────────────
set_session(3, 3);

$tarea_del_usuario = ['asignado_a' => 3];
$tarea_de_admin    = ['asignado_a' => 1];

$t->assert(user_can_view_task($tarea_del_usuario), 'Usuario: puede ver su propia tarea');
$t->assert(!user_can_view_task($tarea_de_admin),   'Usuario: NO puede ver tarea de admin');
$t->assert(!user_can_view_task([]),                'Usuario: NO puede ver tarea sin asignado_a');

// ─── SIN SESIÓN ───────────────────────────────────────────────
unset($_SESSION['usuario_id'], $_SESSION['rol_id']);

$t->assert(!user_can_view_task(['asignado_a' => 1]), 'Sin sesión: no puede ver ninguna tarea');

// ─── SESIÓN INVÁLIDA ──────────────────────────────────────────
set_session(0, 0);
$t->assert(!user_can_view_task(['asignado_a' => 1]), 'Sesión con uid=0: retorna false');

// Restaurar sesión original — si había valores válidos los devuelve, si no los limpia
if ($_session_backup['usuario_id'] !== null) {
    $_SESSION['usuario_id'] = $_session_backup['usuario_id'];
} else {
    unset($_SESSION['usuario_id']);
}
if ($_session_backup['rol_id'] !== null) {
    $_SESSION['rol_id'] = $_session_backup['rol_id'];
} else {
    unset($_SESSION['rol_id']);
}

return $t;
