<?php
require_once __DIR__ . '/../config/config.php';
$BASE = defined('BASE_URL') ? BASE_URL : '/taskflow';

// ============================================================
// Panel Principal - TaskFlow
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
    $rolTexto = "L\u{00ED}der";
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

<style>
/* Fondo panel */
.content {
  position: relative;
}
.content::before {
  content: '';
  position: fixed;
  inset: 0;
  background: rgba(238, 242, 247, 0.92);
  pointer-events: none;
  z-index: 0;
}
.panel-wrap {
  position: relative;
  z-index: 1;
  padding: 32px 32px;
}

/* ── Bienvenida ─────────────────────────────────────── */
.panel-welcome {
  margin-bottom: 28px;
}
.panel-welcome-label {
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 1.5px;
  text-transform: uppercase;
  color: var(--accent);
  margin-bottom: 6px;
  display: flex;
  align-items: center;
  gap: 7px;
}
.panel-welcome-title {
  font-size: 36px;
  font-weight: 800;
  color: var(--text-primary);
  margin: 0 0 6px;
  line-height: 1.2;
}
.panel-welcome-sub {
  font-size: 15.5px;
  font-weight: 500;
  color: var(--text-secondary);
}

/* ── Stat cards ─────────────────────────────────────── */
.panel-stat-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 16px;
  margin-bottom: 28px;
}
.panel-stat-card {
  background: var(--bg-card);
  border-radius: 16px;
  padding: 22px 24px;
  box-shadow: 0 4px 24px rgba(15,30,61,0.08), 0 1px 4px rgba(15,30,61,0.04);
  border: 1.5px solid var(--border);
  display: flex;
  align-items: center;
  gap: 18px;
  transition: box-shadow 0.2s, transform 0.15s, background 0.2s;
}
.panel-stat-card:hover {
  background: rgba(255,255,255,0.97);
  box-shadow: 0 8px 32px rgba(15,30,61,0.14);
  transform: translateY(-2px);
}
.panel-stat-icon {
  width: 50px; height: 50px;
  border-radius: 13px;
  display: flex; align-items: center; justify-content: center;
  font-size: 21px;
  flex-shrink: 0;
}
.panel-stat-icon.teal   { background: #e8f9f7; color: #2ec4b6; }
.panel-stat-icon.orange { background: #FEF3CD; color: #f59e0b; }
.panel-stat-icon.green  { background: #D1FAF0; color: #10b981; }
.panel-stat-label {
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 1.1px;
  text-transform: uppercase;
  color: #1a2b5e;
  margin-bottom: 5px;
}
.panel-stat-value {
  font-size: 40px;
  font-weight: 800;
  color: #0f1e3d;
  line-height: 1;
  transition: color 0.3s;
}
.panel-stat-value.resaltado { color: #2ec4b6; }
.panel-stat-hint {
  font-size: 13px;
  font-weight: 600;
  color: #1a2b5e;
  margin-top: 4px;
}

/* ── Acciones rápidas ───────────────────────────────── */
.panel-actions-glass {
  background: var(--bg-card);
  border-radius: 14px;
  padding: 18px 22px;
  border: 1.5px solid var(--border);
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  box-shadow: 0 2px 12px rgba(26,43,94,0.06);
}

/* ── Novedades / Changelog ──────────────────────────── */
.changelog-section { margin-top: 28px; }
.changelog-wrap {
  background: var(--bg-card);
  border: 1.5px solid var(--border);
  border-radius: 16px;
  overflow: hidden;
  box-shadow: 0 2px 16px rgba(15,30,61,0.06);
}
/* Header siempre visible, clickeable */
.changelog-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 14px 20px;
  background: var(--bg-base);
  cursor: pointer;
  user-select: none;
  transition: background 0.15s;
}
.changelog-head:hover { background: #e4eaf2; }
.changelog-head-left { display: flex; align-items: center; gap: 10px; }
.changelog-dot {
  width: 8px; height: 8px; border-radius: 50%;
  background: var(--accent);
  box-shadow: 0 0 0 3px rgba(46,196,182,0.18);
  flex-shrink: 0;
}
.changelog-head-title { font-size: 13px; font-weight: 700; color: var(--text-primary); }
.changelog-head-sub   { font-size: 11.5px; color: var(--text-muted); margin-top: 2px; }
.changelog-toggle {
  width: 26px; height: 26px; border-radius: 7px;
  background: var(--bg-card); border: 1.5px solid var(--border);
  display: flex; align-items: center; justify-content: center;
  font-size: 11px; color: var(--text-muted);
  transition: transform 0.22s, color 0.15s; flex-shrink: 0;
}
/* Cuerpo colapsable — oculto por defecto */
.changelog-body {
  display: none;
  border-top: 1.5px solid var(--border);
}
.changelog-wrap.open .changelog-toggle { transform: rotate(180deg); color: var(--accent); }
.changelog-wrap.open .changelog-body   { display: block; }
/* Grid de columnas */
.changelog-cols {
  display: grid;
  grid-template-columns: 1fr 1fr;
}
.cl-col { padding: 20px 22px; }
.cl-col + .cl-col { border-left: 1.5px solid var(--border); }
.cl-col-head {
  margin-bottom: 16px;
  padding-bottom: 14px;
  border-bottom: 1px solid var(--border);
}
.cl-col-icon {
  width: 34px; height: 34px; border-radius: 9px;
  display: flex; align-items: center; justify-content: center;
  font-size: 14px; flex-shrink: 0;
}
.cl-col-icon.teal   { background: #e8f9f7; color: #2ec4b6; }
.cl-col-icon.purple { background: #F3F0FF; color: #8b5cf6; }
.cl-col-title { font-size: 13.5px; font-weight: 700; color: var(--text-primary); line-height: 1.2; }
.cl-col-ver { font-family: 'DM Mono', monospace; font-size: 10.5px; color: var(--text-muted); margin-top: 2px; }
.cl-col-desc { font-size: 12px; color: var(--text-secondary); line-height: 1.55; margin: 0; }
.cl-badge {
  font-size: 9.5px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase;
  padding: 2px 8px; border-radius: 20px;
  background: #e8f9f7; color: #1fa99d; border: 1px solid #b2ede8; white-space: nowrap;
}
.cl-group { margin-bottom: 14px; }
.cl-group:last-child { margin-bottom: 0; }
.cl-group-label {
  font-size: 10px; font-weight: 700; letter-spacing: 1.4px;
  text-transform: uppercase; color: var(--text-muted); margin-bottom: 7px;
}
.cl-items { display: flex; flex-direction: column; gap: 5px; }
.cl-item {
  display: flex; align-items: flex-start; gap: 8px;
  font-size: 12.5px; color: var(--text-secondary); line-height: 1.45;
}
.cl-item i {
  font-size: 11px; margin-top: 2px; flex-shrink: 0; width: 13px; text-align: center;
}
.cl-item i.c-green  { color: #10b981; }
.cl-item i.c-teal   { color: #2ec4b6; }
.cl-item i.c-blue   { color: #3b82f6; }
.cl-item i.c-orange { color: #f59e0b; }
.cl-item i.c-purple { color: #8b5cf6; }
.cl-item i.c-red    { color: #e84545; }
.cl-item strong { color: var(--text-primary); font-weight: 600; }
.cl-divider { border: none; border-top: 1.5px solid var(--border); margin: 0; }
@media (max-width: 860px) {
  .changelog-cols { grid-template-columns: 1fr; }
  .cl-col + .cl-col { border-left: none; border-top: 1.5px solid var(--border); }
}
@media (max-width: 768px) {
  .panel-wrap { padding: 20px 16px; }
  .panel-stat-grid { grid-template-columns: 1fr; }
  .panel-welcome-title { font-size: 24px; }
}
</style>

<div class="panel-wrap">

  <!-- Bienvenida -->
  <div class="panel-welcome">
    <div class="panel-welcome-label">
      <i class="fa fa-house"></i> Panel principal
    </div>
    <h1 class="panel-welcome-title">
      Bienvenido, <?= htmlspecialchars($user['nombre']) ?>
    </h1>
    <div class="panel-welcome-sub">
      <?= htmlspecialchars($rolTexto) ?> &middot; TaskFlow
    </div>
  </div>

  <!-- Stat cards -->
  <div class="panel-stat-grid">

    <div class="panel-stat-card">
      <div class="panel-stat-icon teal">
        <i class="fa fa-list-check"></i>
      </div>
      <div>
        <div class="panel-stat-label">Tareas activas</div>
        <div class="panel-stat-value" id="count-activas"><?= tareas_contar_estado('En curso') ?></div>
      </div>
    </div>

    <div class="panel-stat-card">
      <div class="panel-stat-icon orange">
        <i class="fa fa-clock"></i>
      </div>
      <div>
        <div class="panel-stat-label">Pr&oacute;ximas a vencer</div>
        <div class="panel-stat-value" id="count-vencen"><?= tareas_por_vencer() ?></div>
        <div class="panel-stat-hint">En los pr&oacute;ximos 7 d&iacute;as</div>
      </div>
    </div>

    <div class="panel-stat-card">
      <div class="panel-stat-icon green">
        <i class="fa fa-circle-check"></i>
      </div>
      <div>
        <div class="panel-stat-label">Completadas</div>
        <div class="panel-stat-value" id="count-completadas">
          <?= tareas_contar_estado('Terminado') + tareas_contar_estado('Listo') ?>
        </div>
      </div>
    </div>

  </div>

  <!-- Acciones rápidas -->
  <div class="panel-actions-glass">
    <a class="btn btn-primary" href="/taskflow/app/controllers/TareasController.php?action=create">
      <i class="fa fa-plus"></i> Nueva tarea
    </a>
    <a class="btn btn-secondary" href="/taskflow/app/controllers/TareasController.php?action=list">
      <i class="fa fa-list-check"></i> Ver tareas
    </a>
    <?php if (isAdmin()): ?>
      <a class="btn btn-warning" href="/taskflow/app/controllers/UsuariosController.php?action=list">
        <i class="fa fa-users"></i> Gestionar usuarios
      </a>
    <?php endif; ?>
  </div>

  <!-- ── Novedades del sistema ───────────────────────── -->
  <div class="changelog-section">
    <div class="changelog-wrap">

      <!-- Header clickeable -->
      <div class="changelog-head" onclick="toggleChangelog()">
        <div class="changelog-head-left">
          <div class="changelog-dot"></div>
          <div>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
              <span class="changelog-head-title">Novedades del sistema</span>
              <span style="font-size:9.5px;font-weight:700;letter-spacing:.9px;text-transform:uppercase;background:#e8ecf7;color:#1a2b5e;border:1px solid #c5d0e8;border-radius:4px;padding:1px 7px;">Mar 2026</span>
              <span style="font-size:9.5px;font-weight:700;letter-spacing:.9px;text-transform:uppercase;background:#e8f9f7;color:#1fa99d;border:1px solid #b2ede8;border-radius:4px;padding:1px 7px;">2 actualizaciones</span>
            </div>
            <div class="changelog-head-sub">Haz clic para ver qu&eacute; hay de nuevo en el sistema</div>
          </div>
        </div>
        <div class="changelog-toggle"><i class="fa fa-chevron-down"></i></div>
      </div>

      <!-- Cuerpo colapsable -->
      <div class="changelog-body">

        <!-- Grid de columnas -->
        <div class="changelog-cols">

        <!-- Col izquierda: Notificaciones -->
        <div class="cl-col">
          <!-- Cabecera de columna -->
          <div class="cl-col-head">
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
              <div class="cl-col-icon teal"><i class="fa fa-bell"></i></div>
              <div style="flex:1;min-width:0;">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                  <span class="cl-col-title">Centro de notificaciones</span>
                  <span class="cl-badge">Nuevo</span>
                </div>
                <div class="cl-col-ver">v2.4 &middot; Mar 2026</div>
              </div>
            </div>
            <p class="cl-col-desc">La campanita en la barra superior es un m&oacute;dulo completamente nuevo. Avisa en tiempo real cada vez que alguien interact&uacute;a con tus tareas o subtareas.</p>
          </div>

          <!-- Grupo: Tareas -->
          <div class="cl-group">
            <div class="cl-group-label">Tareas</div>
            <div class="cl-items">
              <div class="cl-item">
                <i class="fa fa-user-check c-blue"></i>
                <span>Te asignan a una tarea</span>
              </div>
              <div class="cl-item">
                <i class="fa fa-right-left c-blue"></i>
                <span>Te reasignan una tarea</span>
              </div>
              <div class="cl-item">
                <i class="fa fa-calendar-days c-orange"></i>
                <span>Cambian la fecha de una tarea tuya</span>
              </div>
              <div class="cl-item">
                <i class="fa fa-comment c-teal"></i>
                <span>Comentario nuevo en una tarea</span>
              </div>
              <div class="cl-item">
                <i class="fa fa-reply c-teal"></i>
                <span>Alguien responde tu comentario</span>
              </div>
              <div class="cl-item">
                <i class="fa fa-paperclip c-purple"></i>
                <span>Archivo subido en una tarea</span>
              </div>
            </div>
          </div>

          <!-- Grupo: Subtareas -->
          <div class="cl-group">
            <div class="cl-group-label">Subtareas</div>
            <div class="cl-items">
              <div class="cl-item">
                <i class="fa fa-user-check c-blue"></i>
                <span>Te asignan a una subtarea <span class="cl-item-new">nuevo</span></span>
              </div>
              <div class="cl-item">
                <i class="fa fa-comment c-teal"></i>
                <span>Comentario nuevo en una subtarea</span>
              </div>
              <div class="cl-item">
                <i class="fa fa-reply c-teal"></i>
                <span>Alguien responde en hilo de subtarea</span>
              </div>
              <div class="cl-item">
                <i class="fa fa-paperclip c-purple"></i>
                <span>Archivo subido en una subtarea</span>
              </div>
            </div>
          </div>

          <!-- Grupo: Controles -->
          <div class="cl-group">
            <div class="cl-group-label">Controles del panel</div>
            <div class="cl-items">
              <div class="cl-item">
                <i class="fa fa-trash c-red"></i>
                <span>Vaciar todas las notificaciones <span class="cl-item-new">nuevo</span></span>
              </div>
              <div class="cl-item">
                <i class="fa fa-circle-dot c-teal"></i>
                <span>Marcar como no le&iacute;do <span class="cl-item-new">nuevo</span></span>
              </div>
              <div class="cl-item">
                <i class="fa fa-bolt c-orange"></i>
                <span>Badge actualiza al instante en cada p&aacute;gina <span class="cl-item-new">nuevo</span></span>
              </div>
            </div>
          </div>
        </div>

        <!-- Col derecha: Capturas rápidas -->
        <div class="cl-col">
          <div class="cl-col-head">
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
              <div class="cl-col-icon purple"><i class="fa fa-image"></i></div>
              <div style="flex:1;min-width:0;">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                  <span class="cl-col-title">Capturas r&aacute;pidas en comentarios</span>
                  <span class="cl-badge">Nuevo</span>
                </div>
                <div class="cl-col-ver">v2.3 &middot; Mar 2026</div>
              </div>
            </div>
            <p class="cl-col-desc">Pega im&aacute;genes directamente en cualquier comentario de tarea o subtarea sin salir del flujo de trabajo.</p>
          </div>

          <!-- Grupo: Cómo funciona -->
          <div class="cl-group">
            <div class="cl-group-label">C&oacute;mo funciona</div>
            <div class="cl-items">
              <div class="cl-item">
                <i class="fa fa-keyboard c-purple"></i>
                <span><strong>Ctrl+V</strong> directamente en el campo de comentario para pegar una captura</span>
              </div>
              <div class="cl-item">
                <i class="fa fa-eye c-blue"></i>
                <span>Vista previa inmediata antes de enviar &mdash; conf&iacute;rmala o desch&aacute;zala</span>
              </div>
              <div class="cl-item">
                <i class="fa fa-folder-open c-orange"></i>
                <span>Tambi&eacute;n puedes seleccionar archivo desde el bot&oacute;n adjunto</span>
              </div>
            </div>
          </div>

          <!-- Grupo: Compatibilidad -->
          <div class="cl-group">
            <div class="cl-group-label">Compatibilidad</div>
            <div class="cl-items">
              <div class="cl-item">
                <i class="fa fa-circle-check c-green"></i>
                <span>Comentarios en <strong>tareas</strong></span>
              </div>
              <div class="cl-item">
                <i class="fa fa-circle-check c-green"></i>
                <span>Comentarios en <strong>subtareas</strong></span>
              </div>
              <div class="cl-item">
                <i class="fa fa-circle-check c-green"></i>
                <span>Respuestas dentro de un hilo</span>
              </div>
            </div>
          </div>

          <!-- Grupo: Formatos -->
          <div class="cl-group">
            <div class="cl-group-label">Formatos y l&iacute;mites</div>
            <div class="cl-items">
              <div class="cl-item">
                <i class="fa fa-image c-purple"></i>
                <span>JPG, PNG, GIF, WebP</span>
              </div>
              <div class="cl-item">
                <i class="fa fa-weight-hanging c-teal"></i>
                <span>M&aacute;ximo <strong>5 MB</strong> por imagen</span>
              </div>
              <div class="cl-item">
                <i class="fa fa-shield-halved c-blue"></i>
                <span>Validaci&oacute;n de tipo MIME en servidor</span>
              </div>
            </div>
          </div>
        </div>

        </div><!-- /changelog-cols -->
      </div><!-- /changelog-body -->
    </div><!-- /changelog-wrap -->
  </div>

</div>

<script>
function toggleChangelog() {
  document.querySelector('.changelog-wrap').classList.toggle('open');
}
function actualizarContadores() {
  fetch('/taskflow/app/controllers/ajax_dashboard.php')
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
