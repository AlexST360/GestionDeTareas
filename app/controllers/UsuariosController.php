<?php
// ============================================================
// Controlador de Usuarios (solo admin) - Sistema Fuentes Bros
// ============================================================

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

if (session_status() === PHP_SESSION_NONE) session_start();

// Dependencias
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../models/UsuariosModel.php';

// -----------------------
// Helpers Flash + Redirect
// -----------------------
function redirect_to(string $url): void {
    header("Location: {$url}");
    exit;
}
function flash_set(string $key, $value): void {
    $_SESSION['_flash'][$key] = $value;
}
function flash_pull_all(): array {
    $flash = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $flash;
}
function validate_password_policy(string $pass): bool {
    if (strlen($pass) < 10) return false;
    if (!preg_match('/[A-Z]/', $pass)) return false;
    if (!preg_match('/\d/', $pass)) return false;
    if (!preg_match('/[^A-Za-z0-9]/', $pass)) return false;
    return true;
}

// Verificar sesión
if (!isset($_SESSION['usuario_data'])) {
    redirect_to('/SystemFntsBro/views/login.php');
}

// Verificar rol de administrador
$rolSesion = $_SESSION['rol'] ?? ($_SESSION['usuario_data']['rol'] ?? null);
if ($rolSesion !== 'admin') {
    http_response_code(403);
    echo "Acceso denegado. Solo administradores.";
    exit;
}

$action = $_GET['action'] ?? 'list';

// Listado
if ($action === 'list') {
    $flash = flash_pull_all(); // para mostrar success/error en list si quieres
    $usuarios = usuarios_listar($conn);
    include __DIR__ . '/../../views/usuarios/list.php';
    exit;
}

// Crear (formulario)
if ($action === 'create') {
    $flash = flash_pull_all();

    $old     = $flash['old'] ?? [];
    $error   = $flash['error'] ?? '';
    $success = $flash['success'] ?? '';

    $usuario = [
        'id'     => null,
        'nombre' => $old['nombre'] ?? '',
        'email'  => $old['email'] ?? '',
        'rol'    => $old['rol'] ?? 'usuario',
    ];

    // ⚠️ Ajusta el nombre si tu archivo se llama distinto
    include __DIR__ . '/../../views/usuarios/form.php';
    exit;
}

// Guardar nuevo
if ($action === 'store' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? '')) {
        flash_set('error', 'Token CSRF inválido.');
        redirect_to('/SystemFntsBro/app/controllers/UsuariosController.php?action=create');
    }

    $nombre = limpiar($_POST['nombre'] ?? '');
    $email  = limpiar($_POST['email'] ?? '');

    //  Permitir admin / lider / usuario
    $rol = strtolower(trim($_POST['rol'] ?? 'usuario'));
    $permitidos = ['admin', 'lider', 'usuario'];
    if (!in_array($rol, $permitidos, true)) $rol = 'usuario';

    $pass = (string)($_POST['password'] ?? '');

    // Guardar old (NO password)
    flash_set('old', [
        'nombre' => $nombre,
        'email'  => $email,
        'rol'    => $rol
    ]);

    if ($nombre === '' || $email === '' || $pass === '') {
        flash_set('error', 'Faltan datos obligatorios.');
        redirect_to('/SystemFntsBro/app/controllers/UsuariosController.php?action=create');
    }

    if (!validate_password_policy($pass)) {
        flash_set('error', 'La contraseña no cumple la política mínima (10+ chars, 1 mayúscula, 1 dígito, 1 especial).');
        redirect_to('/SystemFntsBro/app/controllers/UsuariosController.php?action=create');
    }

    $hash = password_hash($pass, PASSWORD_DEFAULT);

    $ok = usuario_crear($conn, [
        'nombre'   => $nombre,
        'email'    => $email,
        'password' => $hash,
        'rol'      => $rol
    ]);

    if (!$ok) {
        flash_set('error', 'Error al crear usuario: ' . $conn->error);
        redirect_to('/SystemFntsBro/app/controllers/UsuariosController.php?action=create');
    }

    flash_set('success', 'Usuario creado correctamente.');
    redirect_to('/SystemFntsBro/app/controllers/UsuariosController.php?action=list');
}

// Editar (formulario)
if ($action === 'edit') {
    $flash = flash_pull_all();

    $id = (int)($_GET['id'] ?? 0);
    $usuario = usuario_por_id($conn, $id);

    if (!$usuario) {
        flash_set('error', 'Usuario no encontrado.');
        redirect_to('/SystemFntsBro/app/controllers/UsuariosController.php?action=list');
    }

    // Para mostrar mensajes en el form si vienes de un redirect
    $error   = $flash['error'] ?? '';
    $success = $flash['success'] ?? '';

    include __DIR__ . '/../../views/usuarios/form.php';
    exit;
}

// Actualizar (sin password)
if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? '')) {
        flash_set('error', 'Token CSRF inválido.');
        redirect_to('/SystemFntsBro/app/controllers/UsuariosController.php?action=list');
    }

    $id     = (int)($_POST['id'] ?? 0);
    $nombre = limpiar($_POST['nombre'] ?? '');
    $email  = limpiar($_POST['email'] ?? '');

    // Permitir admin / lider / usuario
    $rol = strtolower(trim($_POST['rol'] ?? 'usuario'));
    $permitidos = ['admin', 'lider', 'usuario'];
    if (!in_array($rol, $permitidos, true)) $rol = 'usuario';

    if ($id <= 0 || $nombre === '' || $email === '') {
        flash_set('error', 'Datos inválidos.');
        redirect_to("/SystemFntsBro/app/controllers/UsuariosController.php?action=edit&id={$id}");
    }

    $ok = usuario_actualizar($conn, $id, [
        'nombre' => $nombre,
        'email'  => $email,
        'rol'    => $rol
    ]);

    if (!$ok) {
        flash_set('error', 'Error al actualizar usuario: ' . $conn->error);
        redirect_to("/SystemFntsBro/app/controllers/UsuariosController.php?action=edit&id={$id}");
    }

    flash_set('success', 'Usuario actualizado correctamente.');
    redirect_to('/SystemFntsBro/app/controllers/UsuariosController.php?action=list');
}

// Restablecer contraseña (formulario)
if ($action === 'reset') {
    $flash = flash_pull_all();

    $id = (int)($_GET['id'] ?? 0);
    $usuario = usuario_por_id($conn, $id);

    if (!$usuario) {
        flash_set('error', 'Usuario no encontrado.');
        redirect_to('/SystemFntsBro/app/controllers/UsuariosController.php?action=list');
    }

    $error   = $flash['error'] ?? '';
    $success = $flash['success'] ?? '';

    include __DIR__ . '/../../views/usuarios/reset.php';
    exit;
}

// Guardar nueva contraseña
if ($action === 'reset_save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? '')) {
        flash_set('error', 'Token CSRF inválido.');
        redirect_to('/SystemFntsBro/app/controllers/UsuariosController.php?action=list');
    }

    $id   = (int)($_POST['id'] ?? 0);
    $pass = (string)($_POST['password'] ?? '');

    if ($id <= 0 || $pass === '') {
        flash_set('error', 'Datos inválidos.');
        redirect_to("/SystemFntsBro/app/controllers/UsuariosController.php?action=reset&id={$id}");
    }

    if (!validate_password_policy($pass)) {
        flash_set('error', 'La contraseña no cumple la política mínima (10+ chars, 1 mayúscula, 1 dígito, 1 especial).');
        redirect_to("/SystemFntsBro/app/controllers/UsuariosController.php?action=reset&id={$id}");
    }

    $hash = password_hash($pass, PASSWORD_DEFAULT);

    $ok = usuario_actualizar_password($conn, $id, $hash);
    if (!$ok) {
        flash_set('error', 'Error al actualizar contraseña: ' . $conn->error);
        redirect_to("/SystemFntsBro/app/controllers/UsuariosController.php?action=reset&id={$id}");
    }

    flash_set('success', 'Contraseña actualizada correctamente.');
    redirect_to('/SystemFntsBro/app/controllers/UsuariosController.php?action=list');
}

// Eliminar
if ($action === 'delete') {
    if (!csrf_check($_GET['csrf'] ?? '')) {
        flash_set('error', 'Token CSRF inválido.');
        redirect_to('/SystemFntsBro/app/controllers/UsuariosController.php?action=list');
    }

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        flash_set('error', 'ID inválido.');
        redirect_to('/SystemFntsBro/app/controllers/UsuariosController.php?action=list');
    }

    // Evitar que el usuario actual se elimine a sí mismo (admin incluido)
    $usuarioActualId = (int)($_SESSION['usuario_id'] ?? 0);
    if ($usuarioActualId === $id) {
        flash_set('error', 'No puedes eliminar tu propio usuario.');
        redirect_to('/SystemFntsBro/app/controllers/UsuariosController.php?action=list');
    }

    $bloqueo = usuario_bloqueo_eliminar($conn, $id);
    if ($bloqueo !== null) {
        flash_set('error', $bloqueo);
        redirect_to('/SystemFntsBro/app/controllers/UsuariosController.php?action=list');
    }

    // Desasociar tareas terminadas para que la FK no bloquee el DELETE
    usuario_limpiar_tareas_terminadas($conn, $id);

    $ok = usuario_eliminar($conn, $id);
    if (!$ok) {
        flash_set('error', 'No se pudo eliminar el usuario: ' . ($conn->error ?: 'error desconocido'));
        redirect_to('/SystemFntsBro/app/controllers/UsuariosController.php?action=list');
    }

    flash_set('success', 'Usuario eliminado correctamente.');
    redirect_to('/SystemFntsBro/app/controllers/UsuariosController.php?action=list');
}

// Acción no válida
http_response_code(404);
echo "Acción no válida.";
