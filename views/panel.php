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
/* Fondo panel — imagen muy velada, solo da textura */
.content {
  background-image: url('<?= $BASE ?>/assets/img/fondo.jpg') !important;
  background-size: cover !important;
  background-position: center center !important;
  background-attachment: fixed !important;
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
      <?= htmlspecialchars($rolTexto) ?> &middot; Sistema Fuentes Bros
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
        <div class="panel-stat-value" id="count-activas"><?= tareas_contar_activas() ?></div>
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
              <span style="font-size:9.5px;font-weight:700;letter-spacing:.9px;text-transform:uppercase;background:#e8ecf7;color:#1a2b5e;border:1px solid #c5d0e8;border-radius:4px;padding:1px 7px;">Jul 2026</span>
              <span style="font-size:9.5px;font-weight:700;letter-spacing:.9px;text-transform:uppercase;background:#e8f9f7;color:#1fa99d;border:1px solid #b2ede8;border-radius:4px;padding:1px 7px;">5 actualizaciones</span>
            </div>
            <div class="changelog-head-sub">Haz clic para ver qu&eacute; hay de nuevo en el sistema</div>
          </div>
        </div>
        <div class="changelog-toggle"><i class="fa fa-chevron-down"></i></div>
      </div>

      <!-- Cuerpo colapsable -->
      <div class="changelog-body">
        <div class="changelog-cols">

        <!-- Col izquierda -->
        <div class="cl-col">

          <!-- Encargado visible -->
          <div class="cl-col-head">
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
              <div class="cl-col-icon teal"><i class="fa fa-user-tie"></i></div>
              <div style="flex:1;min-width:0;">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                  <span class="cl-col-title">Encargado visible en tablero</span>
                  <span class="cl-badge">Nuevo</span>
                </div>
                <div class="cl-col-ver">ID 01 &middot; Jul 2026</div>
              </div>
            </div>
            <p class="cl-col-desc">El nombre del encargado de cada tarea aparece directamente en el tablero, sin necesidad de abrir el detalle.</p>
          </div>

          <hr class="cl-divider" style="margin:16px 0;">

          <!-- Filtros profesionales -->
          <div class="cl-col-head">
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
              <div class="cl-col-icon blue"><i class="fa fa-sliders"></i></div>
              <div style="flex:1;min-width:0;">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                  <span class="cl-col-title">Filtros profesionales en tablero</span>
                  <span class="cl-badge">Nuevo</span>
                </div>
                <div class="cl-col-ver">ID 02 &middot; Jul 2026</div>
              </div>
            </div>
            <p class="cl-col-desc">Todos los filtros del calendario ahora est&aacute;n disponibles en el tablero principal. Funcionan combinados y el sistema los recuerda durante la sesi&oacute;n.</p>
          </div>
          <div class="cl-group">
            <div class="cl-items">
              <div class="cl-item"><i class="fa fa-user c-blue"></i><span>Encargado &mdash; ver tareas de cualquier persona</span></div>
              <div class="cl-item"><i class="fa fa-folder-open c-teal"></i><span>Grupo o cliente &mdash; filtrar por empresa</span></div>
              <div class="cl-item"><i class="fa fa-flag c-orange"></i><span>Prioridad &mdash; Normal, Importante o Alta</span></div>
              <div class="cl-item"><i class="fa fa-circle-half-stroke c-blue"></i><span>Estado &mdash; Activas, Asignado, En curso, Listo o Terminado</span></div>
              <div class="cl-item"><i class="fa fa-calendar c-purple"></i><span>A&ntilde;o &mdash; 2025, 2026 o 2027</span></div>
              <div class="cl-item"><i class="fa fa-magnifying-glass c-teal"></i><span>B&uacute;squeda libre por descripci&oacute;n, proyecto o cliente</span></div>
            </div>
          </div>

          <hr class="cl-divider" style="margin:16px 0;">

          <!-- Permisos por rol -->
          <div class="cl-col-head">
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
              <div class="cl-col-icon purple"><i class="fa fa-shield-halved"></i></div>
              <div style="flex:1;min-width:0;">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                  <span class="cl-col-title">Panel por rol</span>
                  <span class="cl-badge">Nuevo</span>
                </div>
                <div class="cl-col-ver">Jul 2026</div>
              </div>
            </div>
            <p class="cl-col-desc">Los contadores del panel (tareas activas, pr&oacute;ximas a vencer, completadas) ahora muestran solo las tareas que le corresponden a cada usuario seg&uacute;n su rol.</p>
          </div>
          <div class="cl-group">
            <div class="cl-items">
              <div class="cl-item"><i class="fa fa-crown c-orange"></i><span><strong>Admin</strong> &mdash; ve todos los totales del sistema</span></div>
              <div class="cl-item"><i class="fa fa-users c-blue"></i><span><strong>L&iacute;der</strong> &mdash; ve solo las tareas de su equipo</span></div>
              <div class="cl-item"><i class="fa fa-user c-teal"></i><span><strong>Usuario</strong> &mdash; ve solo sus tareas asignadas</span></div>
            </div>
          </div>

        </div>

        <!-- Col derecha -->
        <div class="cl-col">

          <!-- Reestructuración lista proyectos -->
          <div class="cl-col-head">
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
              <div class="cl-col-icon teal"><i class="fa fa-table-cells-large"></i></div>
              <div style="flex:1;min-width:0;">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                  <span class="cl-col-title">Reestructuraci&oacute;n lista de proyectos</span>
                  <span class="cl-badge">Nuevo</span>
                </div>
                <div class="cl-col-ver">ID 18 &middot; Jul 2026</div>
              </div>
            </div>
            <p class="cl-col-desc">Las tarjetas de proyectos del tablero ahora muestran sem&aacute;foros de estado y se adaptan a cualquier cantidad de proyectos sin cortarse.</p>
          </div>
          <div class="cl-group">
            <div class="cl-items">
              <div class="cl-item"><i class="fa fa-circle c-red"></i><span>Tareas vencidas visibles por proyecto</span></div>
              <div class="cl-item"><i class="fa fa-circle c-green"></i><span>Tareas a tiempo visibles por proyecto</span></div>
              <div class="cl-item"><i class="fa fa-list c-teal"></i><span>Se ven todos los proyectos aunque sean muchos, sin cortar la lista</span></div>
              <div class="cl-item"><i class="fa fa-eye c-blue"></i><span>Solo muestra proyectos con tareas del usuario seg&uacute;n su rol</span></div>
            </div>
          </div>

          <hr class="cl-divider" style="margin:16px 0;">

          <!-- Editar y eliminar proyectos -->
          <div class="cl-col-head">
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
              <div class="cl-col-icon orange"><i class="fa fa-pen-to-square"></i></div>
              <div style="flex:1;min-width:0;">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                  <span class="cl-col-title">Editar y eliminar proyectos y grupos</span>
                  <span class="cl-badge">Nuevo</span>
                </div>
                <div class="cl-col-ver">ID J1 &middot; Jul 2026</div>
              </div>
            </div>
            <p class="cl-col-desc">Ahora puedes corregir nombres de proyectos y grupos ya creados, y eliminar los que ya no se usan.</p>
          </div>
          <div class="cl-group">
            <div class="cl-items">
              <div class="cl-item"><i class="fa fa-pen c-teal"></i><span>Editar nombre directamente desde la lista</span></div>
              <div class="cl-item"><i class="fa fa-trash c-red"></i><span>Eliminar con confirmaci&oacute;n para evitar borrados accidentales</span></div>
              <div class="cl-item"><i class="fa fa-circle-check c-green"></i><span>Disponible para Admin y L&iacute;der en Cat&aacute;logos</span></div>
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
