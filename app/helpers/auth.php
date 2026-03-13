<?php
// ============================================================
// Helpers de Autenticación - Sistema Fuentes Bros
// ============================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function auth_user() {
    return $_SESSION['usuario_data'] ?? null;
}

function require_login(): void {
    if (!isset($_SESSION['usuario_data'])) {
        header('Location: /SystemFntsBro/views/login.php');
        exit;
    }
}

function isAdmin(): bool {
    return isset($_SESSION['rol_id']) && (int)$_SESSION['rol_id'] === 1;
}

function isLider(): bool {
    return isset($_SESSION['rol_id']) && (int)$_SESSION['rol_id'] === 2;
}

function isUsuario(): bool {
    return isset($_SESSION['rol_id']) && (int)$_SESSION['rol_id'] === 3;
}
