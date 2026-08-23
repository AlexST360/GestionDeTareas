<?php
// ========================================================================
// Controlador de Comentarios - Sistema Fuentes Bros
// ========================================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../models/ComentarioModel.php';

// Solo aceptamos POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /SystemFntsBro/views/panel.php');
    exit;
}

// Validar login
if (!isset($_SESSION['usuario_nombre'])) {
    error_app("Sin sesión", "Debes iniciar sesión.", 403);
}

// Datos del formulario
$tareaId   = isset($_POST['tarea_id']) ? (int)$_POST['tarea_id'] : 0;
$texto     = trim($_POST['comentario'] ?? '');

// Datos desde la sesión
$usuarioId     = isset($_SESSION['usuario_id']) ? (int)$_SESSION['usuario_id'] : null;
$usuarioNombre = $_SESSION['usuario_nombre'];

// Validación básica
if ($tareaId <= 0 || $texto === '') {
    error_app("Datos incompletos", "Datos incompletos.", 400);
}

// Guardar comentario
if (crearComentario($conn, $tareaId, $usuarioId, $usuarioNombre, $texto)) {
    // Ajusta "comments" por la acción que uses para ver los comentarios
    header("Location: /SystemFntsBro/app/controllers/TareasController.php?action=comments&id=" . $tareaId);
    exit;
} else {
    error_app("Error guardar comentario", "No se pudo guardar el comentario.", 500);
}
