<?php
// ============================================================
// Header principal - Fuentes Bros (V2)
// Archivo: /views/layouts/header.php
// ============================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$cfg = __DIR__ . '/../../config/config.php';
if (file_exists($cfg)) {
    require_once $cfg;
}

$BASE = defined('BASE_URL') ? BASE_URL : '/SystemFntsBro';

$rol_id = (int)($_SESSION['rol_id'] ?? 0);

$nombreUI = '';
if (isset($_SESSION['usuario_data']) && is_array($_SESSION['usuario_data'])) {
    $nombreUI = (string)($_SESSION['usuario_data']['nombre'] ?? '');
}
if ($nombreUI === '' && isset($_SESSION['usuario'])) {
    $nombreUI = (string)$_SESSION['usuario'];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Fuentes Bros | Sistema Interno</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <!-- Fuente corporativa Jost (Google Fonts) -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Jost:wght@300;400;500;600;700&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">

  <!-- Estilos del sistema (globales — consistencia en todas las páginas) -->
  <link rel="stylesheet" href="<?= $BASE ?>/assets/css/panel-theme.css?v=22">
  <link rel="stylesheet" href="<?= $BASE ?>/assets/css/tareas-theme.css?v=23">
  <link rel="stylesheet" href="<?= $BASE ?>/assets/css/tareas-detalle.css?v=22">
  <link rel="stylesheet" href="<?= $BASE ?>/assets/css/modal-descripcion.css?v=22">
  <link rel="stylesheet" href="<?= $BASE ?>/assets/css/usuarios.css?v=22">
  <link rel="stylesheet" href="<?= $BASE ?>/assets/css/usuarios-form.css?v=22">
  <link rel="stylesheet" href="<?= $BASE ?>/assets/css/usuarios-reset.css?v=22">

  <!-- FontAwesome -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<header class="topbar">
  <a href="<?= $BASE ?>/views/panel.php" class="logo">
    <div class="logo-icon">FB</div>
    <div class="logo-text">
      <span class="logo-main">Fuentes Bros</span>
      <span class="logo-sub">Auditores Consultores</span>
    </div>
  </a>

  <?php if ($nombreUI !== ''): ?>
    <div class="user-info">
      <i class="fa fa-circle-user"></i>
      <span><?= htmlspecialchars($nombreUI, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
  <?php endif; ?>
</header>

<div class="main-layout">
  <?php if ($nombreUI !== ''): ?>
    <aside class="sidebar">
      <p class="sidebar-title">Navegación</p>

      <ul class="sidebar-menu">
        <li>
          <a href="<?= $BASE ?>/views/panel.php">
            <i class="fa fa-house"></i> Inicio
          </a>
        </li>

        <li>
          <a href="<?= $BASE ?>/app/controllers/TareasController.php?action=list">
            <i class="fa fa-list-check"></i> Tareas
          </a>
        </li>

        <li>
          <a href="<?= $BASE ?>/app/controllers/TareasController.php?action=calendar">
            <i class="fa fa-calendar-days"></i> Calendario
          </a>
        </li>

        <?php if (in_array($rol_id, [1,2], true)): ?>
          <li>
            <a href="<?= $BASE ?>/app/controllers/CatalogosController.php?action=list">
              <i class="fa fa-folder-open"></i> Catálogos
            </a>
          </li>
        <?php endif; ?>

        <?php if ($rol_id === 1): ?>
          <li>
            <a href="<?= $BASE ?>/app/controllers/UsuariosController.php?action=list">
              <i class="fa fa-users"></i> Usuarios
            </a>
          </li>
        <?php endif; ?>
      </ul>

      <div class="sidebar-bottom">
        <a href="<?= $BASE ?>/app/controllers/logout.php">
          <i class="fa fa-arrow-right-from-bracket"></i> Cerrar sesión
        </a>
      </div>
    </aside>
  <?php endif; ?>

  <main class="content">
