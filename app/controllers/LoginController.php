<?php
// ========================================================================
// Sistema Fuentes Bros - Controlador de Login
// ========================================================================

// Mostrar errores (solo en desarrollo)
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Iniciar sesión lo más arriba posible (antes de cualquier salida)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Incluir dependencias
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../models/UserModel.php';

// --- Rate limiting: tabla login_attempts (idempotente) ---
$conn->query("CREATE TABLE IF NOT EXISTS login_attempts (
    ip VARCHAR(45) NOT NULL,
    attempts INT NOT NULL DEFAULT 0,
    last_attempt DATETIME NOT NULL,
    PRIMARY KEY (ip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Procesar formulario solo si se envía por POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Limpiar y recibir datos del formulario
    $email    = limpiar($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // --- Verificar rate limiting por IP ---
    $ip            = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $MAX_ATTEMPTS  = 5;
    $LOCKOUT_MINS  = 15;

    $stmtRl = $conn->prepare("SELECT attempts, last_attempt FROM login_attempts WHERE ip = ?");
    $stmtRl->bind_param("s", $ip);
    $stmtRl->execute();
    $rlRow = $stmtRl->get_result()->fetch_assoc();
    $stmtRl->close();

    if ($rlRow) {
        $diffMins = (time() - strtotime($rlRow['last_attempt'])) / 60;
        if ($diffMins >= $LOCKOUT_MINS) {
            // Periodo expirado — resetear
            $stmtDel = $conn->prepare("DELETE FROM login_attempts WHERE ip = ?");
            $stmtDel->bind_param("s", $ip); $stmtDel->execute(); $stmtDel->close();
            $rlRow = null;
        } elseif ($rlRow['attempts'] >= $MAX_ATTEMPTS) {
            $remaining = ceil($LOCKOUT_MINS - $diffMins);
            $error = "Demasiados intentos fallidos. Espera {$remaining} minuto(s) antes de intentar de nuevo.";
            include __DIR__ . '/../../views/login.php';
            exit;
        }
    }

    // Buscar usuario en base de datos
    $user = buscarUsuarioPorEmail($conn, $email);

    // Validar usuario y contraseña
    if ($user && password_verify($password, $user['password'])) {

        // Limpiar intentos fallidos al lograr éxito
        $stmtClr = $conn->prepare("DELETE FROM login_attempts WHERE ip = ?");
        $stmtClr->bind_param("s", $ip); $stmtClr->execute(); $stmtClr->close();

        // Regenerar ID de sesión para prevenir session fixation
        session_regenerate_id(true);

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
        // Credenciales incorrectas — registrar intento fallido
        $stmtFail = $conn->prepare(
            "INSERT INTO login_attempts (ip, attempts, last_attempt) VALUES (?, 1, NOW())
             ON DUPLICATE KEY UPDATE attempts = attempts + 1, last_attempt = NOW()"
        );
        $stmtFail->bind_param("s", $ip); $stmtFail->execute(); $stmtFail->close();

        $error = "Usuario o contraseña incorrectos";
        include __DIR__ . '/../../views/login.php';
        exit;
    }

} else {
    // Si accede directo al controlador, volver al login
    header('Location: /SystemFntsBro/views/login.php');
    exit;
}
