<?php
// ========================================================================
// Sistema Fuentes Bros - Controlador de Login
// ========================================================================

// Mostrar errores (solo en desarrollo)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Iniciar sesión lo más arriba posible (antes de cualquier salida)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Incluir dependencias
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../models/UserModel.php';

// Procesar formulario solo si se envía por POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Limpiar y recibir datos del formulario
    $email    = limpiar($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Buscar usuario en base de datos
    $user = buscarUsuarioPorEmail($conn, $email);

    // Validar usuario y contraseña
    if ($user && password_verify($password, $user['password'])) {

        // ==================================================
        // MAPEO ROL TEXTO -> rol_id (OFICIAL)
        // admin=1, lider=2, usuario=3
        // ==================================================
        $rolTxt = strtolower(trim($user['rol'] ?? 'usuario'));
        $mapRol = [
            'admin'   => 1,
            'lider'   => 2,
            'usuario' => 3,
        ];
        $rolId = $mapRol[$rolTxt] ?? 3;

        // ==================================================
        // SESIÓN LEGACY (NO SE TOCA → compatibilidad actual)
        // ==================================================
        $_SESSION['usuario'] = $user['nombre'];  // nombre visible en vistas actuales
        $_SESSION['rol']     = $rolTxt;          // admin / lider / usuario (texto)

        // ==================================================
        // SESIÓN NUEVA (MODELO OFICIAL)
        // ==================================================
        $_SESSION['usuario_id'] = (int)$user['id'];
        $_SESSION['rol_id']     = $rolId;

        // Si no existe leader_id en tu tabla, esto quedará null y no rompe
        $_SESSION['leader_id']  = isset($user['leader_id']) && $user['leader_id'] !== null ? (int)$user['leader_id'] : null;

        // Array estructurado para permisos, filtros y vistas
        $_SESSION['usuario_data'] = [
            'id'        => (int)$user['id'],
            'nombre'    => $user['nombre'],
            'email'     => $user['email'] ?? null,
            'rol'       => $rolTxt,
            'rol_id'    => $rolId,
            'leader_id' => isset($user['leader_id']) && $user['leader_id'] !== null ? (int)$user['leader_id'] : null,
        ];

        // ==================================================
        // Redirección
        // ==================================================
        header('Location: /SystemFntsBro/views/panel.php');
        exit;

    } else {
        // Credenciales incorrectas
        $error = "Usuario o contraseña incorrectos";
        include __DIR__ . '/../../views/login.php';
        exit;
    }

} else {
    // Si accede directo al controlador, volver al login
    header('Location: /SystemFntsBro/views/login.php');
    exit;
}
