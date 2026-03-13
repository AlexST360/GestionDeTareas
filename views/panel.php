<?php
require_once __DIR__ . '/../config/config.php';
$BASE = defined('BASE_URL') ? BASE_URL : '/SystemFntsBro';

// ============================================================
// Panel Principal - Sistema Fuentes Bros
// ============================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../app/helpers/auth.php';
require_once __DIR__ . '/../app/helpers/functions.php';

require_login();

$user = auth_user();

// Texto de rol (solo UI)
$rolTexto = 'Usuario';
if (isAdmin()) {
    $rolTexto = 'Administrador';
} elseif (isLider()) {
    $rolTexto = 'Líder';
}

// =======================================
// DEBUG CONTROLADO (solo si ?debug=1)
// =======================================
if (isset($_GET['debug']) && $_GET['debug'] === '1') {
    header('Content-Type: text/plain; charset=utf-8');
    echo "=== DEBUG SESIÓN (Sprint 1 Paso 2) ===\n\n";

    echo "usuario_data:\n";
    print_r($_SESSION['usuario_data'] ?? 'NO DATA');
    echo "\n";

    echo "rol_id: " . ($_SESSION['rol_id'] ?? 'NULL') . "\n";
    echo "leader_id: " . ($_SESSION['leader_id'] ?? 'NULL') . "\n";
    echo "rolTexto(UI): " . $rolTexto . "\n\n";

    echo "session_id: " . session_id() . "\n";
    echo "cookie params:\n";
    print_r(session_get_cookie_params());

    exit;
}

include __DIR__ . '/layouts/header.php';
?>

<div class="page-wrap">

  <div class="page-header">
    <div>
      <h1 class="page-title">
        <i class="fa fa-house"></i>
        Bienvenido, <?= htmlspecialchars($user['nombre']) ?>
      </h1>
      <p class="page-subtitle">Rol: <?= htmlspecialchars($rolTexto) ?> — Panel principal</p>
    </div>
  </div>

  <div class="card-grid">
    <div class="card card-azul">
      <div class="card-icon"><i class="fa fa-list-check"></i></div>
      <div>
        <h3>Tareas activas</h3>
        <p id="count-activas"><?= tareas_contar_estado('En curso') ?></p>
      </div>
    </div>

    <div class="card card-naranja">
      <div class="card-icon"><i class="fa fa-clock"></i></div>
      <div>
        <h3>Próximas a vencer</h3>
        <p id="count-vencen"><?= tareas_por_vencer() ?></p>
      </div>
    </div>

    <div class="card card-verde">
      <div class="card-icon"><i class="fa fa-circle-check"></i></div>
      <div>
        <h3>Completadas</h3>
        <p id="count-completadas">
          <?= tareas_contar_estado('Terminado') + tareas_contar_estado('Listo') ?>
        </p>
      </div>
    </div>
  </div>

  <div class="quick-actions">
    <a class="btn btn-primary" href="/SystemFntsBro/app/controllers/TareasController.php?action=create">
      <i class="fa fa-plus"></i> Nueva tarea
    </a>

    <a class="btn btn-secondary" href="/SystemFntsBro/app/controllers/TareasController.php?action=list">
      <i class="fa fa-list-check"></i> Ver tareas
    </a>

    <?php if (isAdmin()): ?>
      <a class="btn btn-warning" href="/SystemFntsBro/app/controllers/UsuariosController.php?action=list">
        <i class="fa fa-users"></i> Gestionar usuarios
      </a>
    <?php endif; ?>
  </div>

</div>

<script>
function actualizarContadores() {
  fetch('/SystemFntsBro/app/controllers/ajax_dashboard.php')
    .then(r => r.json())
    .then(data => {
      const activas = document.getElementById('count-activas');
      const vencen = document.getElementById('count-vencen');
      const completadas = document.getElementById('count-completadas');

      activas.textContent = data.activas;
      vencen.textContent = data.vencen;
      completadas.textContent = data.completadas;

      [activas, vencen, completadas].forEach(el => {
        el.classList.add('resaltado');
        setTimeout(() => el.classList.remove('resaltado'), 400);
      });
    })
    .catch(err => console.error('Error al actualizar:', err));
}

window.addEventListener('load', actualizarContadores);
setInterval(actualizarContadores, 30000);
</script>

<?php include __DIR__ . '/layouts/footer.php'; ?>
