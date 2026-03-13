<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['usuario'])) {
  header('Location: /SystemFntsBro/views/login.php');
  exit;
}

// Validación obligatoria
if (!isset($tarea) || !is_array($tarea) || empty($tarea['id'])) {
  die("Error: la tarea no existe.");
}

include __DIR__ . '/../layouts/header.php';

// Permisos
$rol_id = (int)($_SESSION['rol_id'] ?? 0);
$es_admin_lider = in_array($rol_id, [1,2], true);
$esta_terminada = (($tarea['estado'] ?? '') === 'Terminado');

// PARTICIPANTES (debe venir del controller)
if (!isset($participantes) || !is_array($participantes)) {
  $participantes = [];
}

// Ajusta si tu sesión usa otro nombre para el id
$miId = (int)($_SESSION['usuario_id'] ?? $_SESSION['id'] ?? 0);

// Cierre real (fecha + hora) si existe
$cierre_manual_en = trim((string)($tarea['cierre_manual_en'] ?? ''));
$cierre_dt = null;
if ($esta_terminada && $cierre_manual_en !== '' && $cierre_manual_en !== '0000-00-00 00:00:00') {
  try { $cierre_dt = new DateTime($cierre_manual_en); } catch (Exception $e) { $cierre_dt = null; }
}

// Si por algún motivo no viene el model, lo instanciamos (usa $conn que viene del controlador)
if (!isset($subModel) || !is_object($subModel)) {
  if (isset($conn) && $conn instanceof mysqli) {
    $subModel = new SubtareasModel($conn);
  }
}
?>

<?php if (!empty($_SESSION['flash_error'])): ?>
<div style="padding: 14px 24px 0;">
  <div style="
    background: rgba(230,57,70,0.12);
    border: 1px solid rgba(230,57,70,0.45);
    border-left: 4px solid #e63946;
    border-radius: 12px;
    padding: 13px 18px;
    color: #ff8080;
    font-family: 'Jost', sans-serif;
    font-size: 14px;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 10px;
  ">
    <i class="fa fa-circle-exclamation" style="font-size:16px;flex-shrink:0;"></i>
    <?= htmlspecialchars($_SESSION['flash_error'], ENT_QUOTES, 'UTF-8') ?>
  </div>
</div>
<?php unset($_SESSION['flash_error']); endif; ?>

<div style="padding: 18px 24px 0;">
<div class="asana-wrap">

  <div class="asana-header">
    <div class="asana-header-left">

      <!--  TITULO GRANDE: Proyecto • Grupo • Encargado -->
      <div class="asana-title">
        <?= htmlspecialchars($tarea['proyecto_nombre'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
        • <?= htmlspecialchars($tarea['grupo'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
        • <?= htmlspecialchars($tarea['asignado_nombre'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
      </div>

      <!--  SUBTITULO CHICO: Descripción -->
      <div class="asana-subtitle">
        <?= htmlspecialchars(mb_strimwidth($tarea['descripcion'] ?? '—', 0, 160, '...'), ENT_QUOTES, 'UTF-8') ?>
      </div>

    </div>

    <div class="asana-header-right" style="display:flex; gap:10px; align-items:center;">
      <?php if ($es_admin_lider): ?>
        <?php if (!$esta_terminada): ?>
          <form method="POST"
                action="/SystemFntsBro/app/controllers/TareasController.php?action=task_close"
                style="display:inline-flex; margin:0;">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="tarea_id" value="<?= (int)$tarea['id'] ?>">
            <button type="submit" class="btn"
                    onclick="return confirm('¿Terminar esta tarea?')">
              Terminar tarea
            </button>
          </form>
        <?php else: ?>
          <span class="btn" style="opacity:.75; cursor:default;">Terminada</span>
        <?php endif; ?>
      <?php endif; ?>

      <a href="/SystemFntsBro/app/controllers/TareasController.php?action=list" class="btn-back">Volver</a>
    </div>
  </div>

  <div class="asana-fields">
    <div class="field">
      <div class="label">Estado</div>
      <div class="value"><?= htmlspecialchars($tarea['estado'] ?? '—', ENT_QUOTES, 'UTF-8') ?></div>
    </div>

    <div class="field">
      <div class="label">Prioridad</div>
      <div class="value"><?= htmlspecialchars($tarea['prioridad'] ?? '—', ENT_QUOTES, 'UTF-8') ?></div>
    </div>

    <div class="field">
      <div class="label">Inicio</div>
      <div class="value"><?= htmlspecialchars($tarea['fecha_inicio'] ?? '—', ENT_QUOTES, 'UTF-8') ?></div>
    </div>

    <div class="field">
      <div class="label">Término</div>
      <div class="value"><?= htmlspecialchars($tarea['fecha_termino'] ?? '—', ENT_QUOTES, 'UTF-8') ?></div>
    </div>

    <?php if ($cierre_dt): ?>
      <div class="field">
        <div class="label">Cerrada el</div>
        <div class="value"><?= htmlspecialchars($cierre_dt->format('d/m/Y H:i'), ENT_QUOTES, 'UTF-8') ?></div>
      </div>
    <?php endif; ?>

    <?php if (isset($sub_stats) && is_array($sub_stats) && (int)$sub_stats['total'] > 0): ?>
      <?php
        $total = (int)$sub_stats['total'];
        $done  = (int)$sub_stats['terminadas'];
        $pct   = (int) round(($done / max($total, 1)) * 100);
      ?>
      <div class="field">
        <div class="label">Progreso</div>
        <div class="value"><?= $done ?>/<?= $total ?> (<?= $pct ?>%)</div>
      </div>
    <?php endif; ?>
  </div>

  <div class="asana-block">
    <h3>Descripción</h3>
    <div class="asana-desc">
      <?= nl2br(htmlspecialchars($tarea['descripcion'] ?? '', ENT_QUOTES, 'UTF-8')) ?>
    </div>
  </div>

  <div class="asana-block">
    <h3>
      Subtareas
      <?php if (isset($sub_stats) && is_array($sub_stats)): ?>
        <span style="color:#9ca3af; font-weight:400;">
          (<?= (int)$sub_stats['terminadas'] ?>/<?= (int)$sub_stats['total'] ?>)
        </span>
      <?php endif; ?>
    </h3>

    <div class="subtasks-list">
      <?php if (empty($subtareas)): ?>
        <div class="muted">Aún no hay subtareas.</div>
      <?php else: ?>
        <?php foreach ($subtareas as $s): ?>
          <?php
            // Permiso borrar subtarea:
            // Admin: siempre
            // Líder: si está viendo la tarea (ya validado por backend), entonces sí
            // Usuario: si la creó (creado_por) o si está asignado (pivote)
            $puede_borrar = false;

            if ($rol_id === 1 || $rol_id === 2) {
              $puede_borrar = true;
            } elseif ($rol_id === 3) {
              $creado_por = (int)($s['creado_por'] ?? 0);

              if ($creado_por > 0 && $creado_por === $miId) {
                $puede_borrar = true;
              } else {
                //  ROBUSTO: usar el model (sin SQL en la vista)
                $sid = (int)($s['id'] ?? 0);
                if ($sid > 0 && $miId > 0 && isset($subModel) && is_object($subModel)) {
                  $puede_borrar = $subModel->usuarioEstaAsignado($sid, $miId);
                } else {
                  $puede_borrar = false;
                }
              }
            }
          ?>

          <div class="subtask-row">

            <form method="POST"
                  action="/SystemFntsBro/app/controllers/TareasController.php?action=subtask_status"
                  class="subtask-form">
              <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
              <input type="hidden" name="tarea_id" value="<?= (int)$tarea['id'] ?>">
              <input type="hidden" name="subtarea_id" value="<?= (int)($s['id'] ?? 0) ?>">

              <select name="estado" onchange="this.form.submit()" class="subtask-status">
                <option value="pendiente" <?= ($s['estado'] ?? '') === 'pendiente' ? 'selected' : '' ?>>Pendiente</option>
                <option value="en_curso"  <?= ($s['estado'] ?? '') === 'en_curso'  ? 'selected' : '' ?>>En curso</option>
                <option value="terminada" <?= ($s['estado'] ?? '') === 'terminada' ? 'selected' : '' ?>>Terminada</option>
              </select>
            </form>

            <div class="subtask-title">
              <?= htmlspecialchars($s['titulo'] ?? '', ENT_QUOTES, 'UTF-8') ?>

              <div class="subtask-meta" style="font-size:12px; opacity:.75; margin-top:2px;">
                Creada por: <?= htmlspecialchars($s['creado_por_nombre'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
                <?php if (!empty($s['fecha_termino'])): ?>
                  • Vence: <?= htmlspecialchars($s['fecha_termino'], ENT_QUOTES, 'UTF-8') ?>
                <?php endif; ?>
              </div>
            </div>

            <a class="subtask-eye"
               href="/SystemFntsBro/app/controllers/TareasController.php?action=subtask_view&tarea_id=<?= (int)$tarea['id'] ?>&subtarea_id=<?= (int)($s['id'] ?? 0) ?>"
               title="Ver detalle de la subtarea">
              <i class="fa fa-eye"></i> Ver
            </a>

            <?php if ($puede_borrar): ?>
              <a class="subtask-del"
                 href="/SystemFntsBro/app/controllers/TareasController.php?action=subtask_delete&tarea_id=<?= (int)$tarea['id'] ?>&subtarea_id=<?= (int)($s['id'] ?? 0) ?>&csrf=<?= csrf_token() ?>"
                 onclick="return confirm('¿Eliminar subtarea?')">
                <i class="fa fa-trash"></i> Eliminar
              </a>
            <?php endif; ?>

          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <form method="POST"
          action="/SystemFntsBro/app/controllers/TareasController.php?action=subtask_create"
          class="subtask-add subtask-add-grid">

      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="tarea_id" value="<?= (int)$tarea['id'] ?>">

      <div class="subtask-col">
        <input type="text"
               name="titulo"
               placeholder="Agregar subtarea…"
               required
               class="subtask-title-input">
      </div>

      <!--  FECHA (CLARA): Fecha de término -->
      <div class="subtask-col">
        <div class="subtask-date-group">
          <label for="subtask_fecha_termino" class="subtask-date-label">Fecha de término</label>
          <input type="date"
                 id="subtask_fecha_termino"
                 name="fecha_termino"
                 class="subtask-date-input"
                 aria-label="Fecha de término de la subtarea"
                 title="Fecha de término de la subtarea">
        </div>
      </div>

      <div class="subtask-col">
        <button type="submit" class="btn subtask-add-btn">Agregar</button>
      </div>

      <?php if ($es_admin_lider): ?>
        <div class="subtask-assign-row">
          <div class="asignados-box asignados-box-wide">
            <div class="asignados-title">Asignar a</div>

            <div class="asignados-actions">
              <button type="button" class="btn-mini" data-action="all">Seleccionar todos</button>
              <button type="button" class="btn-mini" data-action="none">Limpiar</button>
            </div>

            <div class="asignados-list">
              <?php foreach ($participantes as $p): ?>
                <label class="asignado-item">
                  <input type="checkbox" name="asignados[]" value="<?= (int)$p['id'] ?>">
                  <span><?= htmlspecialchars($p['nombre'] ?? '—', ENT_QUOTES, 'UTF-8') ?></span>
                </label>
              <?php endforeach; ?>
            </div>

            <div class="muted asignados-help">Selecciona al menos 1 persona.</div>
          </div>
        </div>

      <?php else: ?>
        <input type="hidden" name="asignados[]" value="<?= (int)$miId ?>">
        <div class="subtask-assign-row">
          <span class="muted" style="font-size:12px; opacity:.8;">Asignado: Yo</span>
        </div>
      <?php endif; ?>

    </form>

  </div>

  <?php include __DIR__ . '/_archivos_partial.php'; ?>
  <?php include __DIR__ . '/_comentarios_partial.php'; ?>

</div>

<script>
document.addEventListener('click', (e) => {
  const b = e.target.closest('.asignados-actions [data-action]');
  if (!b) return;
  const box = b.closest('.asignados-box');
  const checks = box.querySelectorAll('input[type="checkbox"][name="asignados[]"]');
  const on = b.dataset.action === 'all';
  checks.forEach(c => c.checked = on);
});
</script>

</div><!-- /asana-wrap wrapper -->
</div><!-- /padding wrapper -->

<?php include __DIR__ . '/../layouts/footer.php'; ?>
