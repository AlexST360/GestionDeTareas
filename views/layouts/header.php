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

// Forzar UTF-8 via HTTP header (necesario en servidores que no lo configuran por defecto)
if (!headers_sent()) {
    header('Content-Type: text/html; charset=utf-8');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
  <title>Fuentes Bros | Sistema Interno</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <!-- Fuente corporativa Jost (Google Fonts) -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Jost:wght@300;400;500;600;700&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">

  <!-- Estilos del sistema (globales — consistencia en todas las páginas) -->
  <link rel="stylesheet" href="<?= $BASE ?>/assets/css/panel-theme.css?v=28">
  <link rel="stylesheet" href="<?= $BASE ?>/assets/css/tareas-theme.css?v=28">
  <link rel="stylesheet" href="<?= $BASE ?>/assets/css/tareas-detalle.css?v=33">
  <link rel="stylesheet" href="<?= $BASE ?>/assets/css/modal-descripcion.css?v=24">
  <link rel="stylesheet" href="<?= $BASE ?>/assets/css/usuarios.css?v=24">
  <link rel="stylesheet" href="<?= $BASE ?>/assets/css/usuarios-form.css?v=24">
  <link rel="stylesheet" href="<?= $BASE ?>/assets/css/usuarios-reset.css?v=24">

  <!-- FontAwesome -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<div class="main-layout">
  <?php if ($nombreUI !== ''): ?>
    <aside class="sidebar">

      <!-- Logo en sidebar -->
      <a href="<?= $BASE ?>/views/panel.php" class="sidebar-logo">
        <img src="<?= $BASE ?>/assets/img/navegacion.jpg" alt="Fuentes Bros" class="sidebar-logo-img">
      </a>

      <p class="sidebar-title">Navegaci&oacute;n</p>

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
            <a href="<?= $BASE ?>/app/controllers/RecurrentesController.php?action=list">
              <i class="fa fa-rotate"></i> Recurrentes
            </a>
          </li>
        <?php endif; ?>

        <?php if (in_array($rol_id, [1,2], true)): ?>
          <li>
            <a href="<?= $BASE ?>/app/controllers/CatalogosController.php?action=list">
              <i class="fa fa-folder-open"></i> Cat&aacute;logos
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

  <?php if ($nombreUI !== ''): ?>
  <?php
    $diasES  = ['Domingo','Lunes','Martes','Mi&eacute;rcoles','Jueves','Viernes','S&aacute;bado'];
    $mesesES = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
    $hoy     = new DateTime();
    $topbarFecha = $diasES[(int)$hoy->format('w')] . ', ' . $hoy->format('j') . ' de ' . $mesesES[(int)$hoy->format('n')-1] . ' ' . $hoy->format('Y');
    $topbarHora  = $hoy->format('H:i:s');
    $inicial     = strtoupper(mb_substr($nombreUI, 0, 1));
  ?>
  <?php
    $uid_notif   = (int)($_SESSION['usuario_id'] ?? 0);
    $notif_count = 0;
    if ($uid_notif > 0 && isset($conn) && $conn instanceof mysqli) {
        try {
            // Crear tabla si no existe (por si header.php se carga antes que TareasController)
            $conn->query("CREATE TABLE IF NOT EXISTS notificaciones (
                id INT AUTO_INCREMENT PRIMARY KEY,
                usuario_id INT NOT NULL,
                tipo ENUM('comentario','asignacion','cambio_fecha') NOT NULL,
                tarea_id INT NULL,
                comentario_id INT NULL DEFAULT NULL,
                mensaje VARCHAR(255) NOT NULL,
                leida TINYINT(1) NOT NULL DEFAULT 0,
                creada_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_usuario (usuario_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            try { $conn->query("ALTER TABLE notificaciones ADD COLUMN comentario_id INT NULL DEFAULT NULL"); } catch (Throwable $e2) {}
            try { $conn->query("ALTER TABLE notificaciones ADD COLUMN subtarea_id INT NULL DEFAULT NULL"); } catch (Throwable $e3) {}
            try { $conn->query("ALTER TABLE notificaciones MODIFY COLUMN tipo ENUM('comentario','asignacion','cambio_fecha','archivo') NOT NULL"); } catch (Throwable $e4) {}
            $notif_count = notif_contar_no_leidas($conn, $uid_notif);
        } catch (Throwable $e) { $notif_count = 0; }
    }
  ?>
  <header class="topbar">
    <div class="topbar-left">
      <span class="topbar-fecha"><?= $topbarFecha ?></span>
      <span class="topbar-hora" id="topbar-clock"><?= $topbarHora ?></span>
    </div>

    <!-- Campanita de notificaciones -->
    <div class="notif-wrap" id="notif-wrap">
      <button class="notif-btn" id="notif-btn" onclick="toggleNotifDropdown()" title="Notificaciones">
        <i class="fa fa-bell"></i>
        <span class="notif-badge" id="notif-badge" style="<?= $notif_count === 0 ? 'display:none' : '' ?>"><?= $notif_count ?></span>
      </button>

      <div class="notif-dropdown" id="notif-dropdown" style="display:none;">
        <div class="notif-dropdown-head">
          <span>Notificaciones</span>
          <div class="notif-head-actions">
            <button class="notif-mark-all" onclick="marcarTodasLeidas()">Marcar le&iacute;das</button>
            <button class="notif-clear-btn" onclick="vaciarNotificaciones()" title="Eliminar todas">Vaciar</button>
          </div>
        </div>
        <div class="notif-list" id="notif-list">
          <div class="notif-loading"><i class="fa fa-spinner fa-spin"></i></div>
        </div>
      </div>
    </div>

    <div class="topbar-user">
      <div class="topbar-avatar"><?= htmlspecialchars($inicial) ?></div>
      <span class="topbar-nombre"><?= htmlspecialchars($nombreUI, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
  </header>

  <script>
  (function(){
    var BASE = '<?= $BASE ?>';

    // ── Reloj ─────────────────────────────────────────────
    function pad(n){ return n < 10 ? '0'+n : n; }
    function tick(){
      var d = new Date();
      var el = document.getElementById('topbar-clock');
      if(el) el.textContent = pad(d.getHours())+':'+pad(d.getMinutes())+':'+pad(d.getSeconds());
    }
    tick(); setInterval(tick, 1000);

    // ── Iconos por tipo ───────────────────────────────────
    var iconos = {
      comentario:   '<i class="fa fa-comment" style="color:#2ec4b6"></i>',
      asignacion:   '<i class="fa fa-user-check" style="color:#3b82f6"></i>',
      cambio_fecha: '<i class="fa fa-calendar-days" style="color:#f59e0b"></i>',
      archivo:      '<i class="fa fa-paperclip" style="color:#8b5cf6"></i>'
    };

    // ── Toggle dropdown ───────────────────────────────────
    window.toggleNotifDropdown = function() {
      var dd = document.getElementById('notif-dropdown');
      var open = dd.style.display !== 'none';
      dd.style.display = open ? 'none' : 'block';
      if (!open) cargarNotificaciones();
    };

    // Cerrar al clic fuera
    document.addEventListener('click', function(e) {
      var wrap = document.getElementById('notif-wrap');
      if (wrap && !wrap.contains(e.target)) {
        document.getElementById('notif-dropdown').style.display = 'none';
      }
    });

    // ── Cargar lista ──────────────────────────────────────
    function cargarNotificaciones() {
      var list = document.getElementById('notif-list');
      list.innerHTML = '<div class="notif-loading"><i class="fa fa-spinner fa-spin"></i></div>';
      fetch(BASE + '/app/controllers/TareasController.php?action=notif_list')
        .then(r => r.json())
        .then(function(items) {
          if (!items.length) {
            list.innerHTML = '<div class="notif-empty">Sin notificaciones</div>';
            return;
          }
          list.innerHTML = items.map(function(n) {
            var icono = iconos[n.tipo] || '<i class="fa fa-bell"></i>';
            var fecha = n.creada_en ? n.creada_en.substring(0,16).replace('T',' ') : '';
            var url;
            if (n.subtarea_id) {
              url = BASE + '/app/controllers/TareasController.php?action=subtask_view&tarea_id=' + n.tarea_id + '&subtarea_id=' + n.subtarea_id + '&tab=' + (n.tipo === 'archivo' ? 'adjuntos' : 'comentarios');
              if (n.comentario_id) url += '#com-' + n.comentario_id;
            } else {
              url = BASE + '/app/controllers/TareasController.php?action=detail&tarea_id=' + n.tarea_id;
              if (n.tipo === 'archivo') url += '#archivos';
              else if (n.comentario_id) url += '#com-' + n.comentario_id;
              else if (n.tipo === 'comentario') url += '#comentarios';
            }
            var urlEsc = url.replace(/'/g, '%27');
            var noLeidaBtn = n.leida == 1
              ? '<button class="notif-unread-btn" onclick="marcarNoLeida(' + n.id + ');event.stopPropagation();" title="Marcar como no le\u00eddo"><i class="fa fa-circle-dot"></i></button>'
              : '';
            return '<div class="notif-item' + (n.leida == 1 ? ' leida' : '') + '" data-id="' + n.id + '">'
              + '<div class="notif-item-icon">' + icono + '</div>'
              + '<div class="notif-item-body">'
              + '<a class="notif-item-msg" href="' + url + '" onclick="marcarLeida(' + n.id + ',\'' + urlEsc + '\');return false;">' + n.mensaje + '</a>'
              + '<span class="notif-item-ts">' + fecha + '</span>'
              + '</div>'
              + (noLeidaBtn ? '<div class="notif-item-actions">' + noLeidaBtn + '</div>' : '')
              + '</div>';
          }).join('');
        })
        .catch(function() { list.innerHTML = '<div class="notif-empty">Error al cargar</div>'; });
    }

    // ── Marcar leída individual y navegar ─────────────────
    window.marcarLeida = function(id, destUrl) {
      fetch(BASE + '/app/controllers/TareasController.php?action=notif_read', {
        method: 'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body: 'id=' + id
      }).then(actualizarBadge);
      var el = document.querySelector('.notif-item[data-id="' + id + '"]');
      if (el) el.classList.add('leida');
      document.getElementById('notif-dropdown').style.display = 'none';
      if (destUrl) window.location.href = destUrl;
    };

    // ── Marcar todas leídas ───────────────────────────────
    window.marcarTodasLeidas = function() {
      fetch(BASE + '/app/controllers/TareasController.php?action=notif_read_all', {
        method: 'POST'
      }).then(function() {
        actualizarBadge();
        document.querySelectorAll('.notif-item').forEach(function(el) { el.classList.add('leida'); });
        // Quitar botones "marcar no leído" de los ya leídos
        document.querySelectorAll('.notif-item-actions').forEach(function(el) { el.remove(); });
        cargarNotificaciones();
      });
    };

    // ── Marcar no leída ───────────────────────────────────
    window.marcarNoLeida = function(id) {
      fetch(BASE + '/app/controllers/TareasController.php?action=notif_unread', {
        method: 'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body: 'id=' + id
      }).then(function() {
        actualizarBadge();
        var el = document.querySelector('.notif-item[data-id="' + id + '"]');
        if (el) el.classList.remove('leida');
        cargarNotificaciones();
      });
    };

    // ── Vaciar todas ──────────────────────────────────────
    window.vaciarNotificaciones = function() {
      if (!confirm('¿Eliminar todas las notificaciones?')) return;
      fetch(BASE + '/app/controllers/TareasController.php?action=notif_clear_all', {
        method: 'POST'
      }).then(function() {
        actualizarBadge();
        var list = document.getElementById('notif-list');
        if (list) list.innerHTML = '<div class="notif-empty">Sin notificaciones</div>';
      });
    };

    // ── Actualizar badge ──────────────────────────────────
    function actualizarBadge() {
      fetch(BASE + '/app/controllers/TareasController.php?action=notif_count')
        .then(r => r.json())
        .then(function(data) {
          var badge = document.getElementById('notif-badge');
          if (!badge) return;
          if (data.count > 0) {
            badge.textContent = data.count;
            badge.style.display = '';
          } else {
            badge.style.display = 'none';
          }
        });
    }

    // Actualizar al cargar y luego cada 30s
    actualizarBadge();
    setInterval(actualizarBadge, 30000);
  })();
  </script>
  <?php endif; ?>

