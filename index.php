<?php
// ============================================================
// index.php
// Punto de entrada principal - TaskFlow
// ============================================================
// Este archivo:
// 1. Conecta la base de datos
// 2. Carga el Router central (que administra las rutas limpias)
// 3. En caso de no haber sesión, redirige al login
// 4. Mantiene compatibilidad con la versión actual
// ============================================================

// 1. Cargar configuración y conexión a la base de datos
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';

// 2. Cargar funciones generales del sistema
require_once __DIR__ . '/app/helpers/functions.php';

// 3. Cargar el Router (núcleo de ruteo)
require_once __DIR__ . '/app/core/Router.php';

// 4. Iniciar sesión si no existe
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 5. Si el usuario no está logeado → mostrar login
if (!isset($_SESSION['usuario_data'])) {
    include __DIR__ . '/views/login.php';
    exit;
}

// 6. Si el usuario sí está logeado → usar el Router
//    Esto permitirá manejar rutas tipo:
//    - /taskflow/tareas/list
//    - /taskflow/tareas/create
//    - /taskflow/tareas/edit/5
//    sin afectar las rutas antiguas (?action=list)
Router::handle($conn);

// ============================================================
// NOTAS IMPORTANTES:
// - Este archivo sigue permitiendo usar tus URLs clásicas como:
//   /taskflow/app/controllers/TareasController.php?action=list
// - Pero además, ya puedes comenzar a usar rutas limpias:
//   /taskflow/tareas/list
//   /taskflow/tareas/create
//   /taskflow/tareas/edit/3
// - En HostingPlus no necesitas .htaccess si tus enlaces apuntan
//   directamente a index.php (el servidor ya direcciona correctamente).
// ============================================================
?>
