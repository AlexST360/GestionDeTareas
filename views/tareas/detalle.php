<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['usuario_data'])) {
  header('Location: /SystemFntsBro/views/login.php');
  exit;
}

if (!isset($tarea) || !is_array($tarea) || empty($tarea['id'])) {
  die("Error: la tarea no existe.");
}

include __DIR__ . '/../layouts/header.php';

$rol_id       = (int)($_SESSION['rol_id'] ?? 0);
$es_admin_lider = in_array($rol_id, [1,2], true);
$esta_terminada = (($tarea['estado'] ?? '') === 'Terminado');

if (!isset($participantes) || !is_array($participantes)) $participantes = [];

$miId = (int)($_SESSION['usuario_id'] ?? $_SESSION['id'] ?? 0);

// Cierre real
$cierre_manual_en = trim((string)($tarea['cierre_manual_en'] ?? ''));
$cierre_dt = null;
if ($esta_terminada && $cierre_manual_en !== '' && $cierre_manual_en !== '0000-00-00 00:00:00') {
  try { $cierre_dt = new DateTime($cierre_manual_en); } catch (Exception $e) { $cierre_dt = null; }
}

// Semáforo
$semaforoLabel = '';
$semaforoCls   = '';
if (!$esta_terminada && !empty($tarea['fecha_termino']) && $tarea['fecha_termino'] !== '0000-00-00') {
  try {
    $hoy = new DateTime('today');
    $fin = new DateTime($tarea['fecha_termino']);
    $diff = (int)$hoy->diff($fin)->days * ($hoy > $fin ? -1 : 1);
    if ($diff < 0) {
      $semaforoLabel = 'Vencida';  $semaforoCls = 'dh-badge-rojo';
    } elseif ($diff <= 3) {
      $semaforoLabel = 'Por vencer'; $semaforoCls = 'dh-badge-naranja';
    } else {
      $semaforoLabel = 'A tiempo'; $semaforoCls = 'dh-badge-verde';
    }
  } catch (Exception $e) {}
} elseif ($esta_terminada) {
  $semaforoLabel = 'Terminada'; $semaforoCls = 'dh-badge-verde';
}

// Progreso
$total = 0; $done = 0; $pct = 0;
if (isset($sub_stats) && is_array($sub_stats) && (int)$sub_stats['total'] > 0) {
  $total = (int)$sub_stats['total'];
  $done  = (int)$sub_stats['terminadas'];
  $pct   = (int) round(($done / max($total, 1)) * 100);
}

// Subtask model
if (!isset($subModel) || !is_object($subModel)) {
  if (isset($conn) && $conn instanceof mysqli) {
    $subModel = new SubtareasModel($conn);
  }
}
?>

<?php if (!empty($_SESSION['flash_error'])): ?>
<div style="padding: 14px 24px 0;">
  <div style="
    background:rgba(230,57,70,0.12);border:1px solid rgba(230,57,70,0.45);
    border-left:4px solid #e63946;border-radius:12px;padding:13px 18px;
    color:#ff8080;font-family:'Jost',sans-serif;font-size:14px;font-weight:600;
    display:flex;align-items:center;gap:10px;">
    <i class="fa fa-circle-exclamation" style="font-size:16px;flex-shrink:0;"></i>
    <?= htmlspecialchars($_SESSION['flash_error'], ENT_QUOTES, 'UTF-8') ?>
  </div>
</div>
<?php unset($_SESSION['flash_error']); endif; ?>

<div style="padding: 18px 24px 0;">
<div class="detail-wrap">

  <!-- ── HEADER NAVY ──────────────────────────────────────── -->
  <div class="detail-header">
    <div class="detail-header-meta">
      <?= htmlspecialchars($tarea['proyecto_nombre'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
      &nbsp;·&nbsp;
      <?= htmlspecialchars($tarea['grupo'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
      &nbsp;·&nbsp;
      <?= htmlspecialchars($tarea['asignado_nombre'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
    </div>

    <div class="detail-header-badges">
      <?php if ($semaforoLabel !== ''): ?>
        <span class="dh-badge <?= $semaforoCls ?>">
          <i class="fa fa-circle" style="font-size:7px;"></i>
          <?= htmlspecialchars($semaforoLabel) ?>
        </span>
      <?php endif; ?>

      <?php
        $estadoVal = $tarea['estado'] ?? '—';
        $estadoBadgeCls = match($estadoVal) {
          'Terminado' => 'dh-badge-verde',
          'En curso'  => 'dh-badge-azul',
          'Listo'     => 'dh-badge-verde',
          'Asignado'  => 'dh-badge-gris',
          default     => 'dh-badge-gris',
        };
        $estadoIcon = match($estadoVal) {
          'Terminado' => 'fa-circle-check',
          'En curso'  => 'fa-spinner',
          'Listo'     => 'fa-circle-check',
          'Asignado'  => 'fa-circle-dot',
          default     => 'fa-circle-dot',
        };
      ?>
      <span class="dh-badge <?= $estadoBadgeCls ?>">
        <i class="fa <?= $estadoIcon ?>" style="font-size:10px;"></i>
        <?= htmlspecialchars($estadoVal, ENT_QUOTES, 'UTF-8') ?>
      </span>

      <?php if (!empty($tarea['prioridad'])): ?>
        <span class="dh-badge dh-badge-prioridad">
          <i class="fa fa-flag" style="font-size:10px;"></i>
          <?= htmlspecialchars($tarea['prioridad'], ENT_QUOTES, 'UTF-8') ?>
        </span>
      <?php endif; ?>
    </div>

    <h1 class="detail-header-title">
      <?= htmlspecialchars($tarea['descripcion'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
    </h1>
  </div>

  <!-- ── BARRA DE ACCIONES ─────────────────────────────── -->
  <div class="detail-actions-bar">
    <?php if ($es_admin_lider): ?>
      <?php if (!$esta_terminada): ?>
        <form method="POST"
              action="/SystemFntsBro/app/controllers/TareasController.php?action=task_close"
              style="display:inline-flex;margin:0;">
          <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
          <input type="hidden" name="tarea_id" value="<?= (int)$tarea['id'] ?>">
          <button type="submit" class="btn-primary"
                  onclick="return confirm('¿Terminar esta tarea?')">
            <i class="fa fa-check"></i> Terminar tarea
          </button>
        </form>
      <?php else: ?>
        <span class="btn-primary" style="opacity:.65;cursor:default;">
          <i class="fa fa-check"></i> Terminada
        </span>
      <?php endif; ?>
    <?php endif; ?>

    <a href="<?= htmlspecialchars($_SESSION['tareas_list_url'] ?? '/SystemFntsBro/app/controllers/TareasController.php?action=list', ENT_QUOTES, 'UTF-8') ?>"
       class="btn-outline">
      <i class="fa fa-arrow-left"></i> Volver
    </a>
  </div>

  <!-- ── 4 TARJETAS INFO ───────────────────────────────── -->
  <div class="asana-fields">
    <div class="field">
      <div class="label">Estado</div>
      <div class="value">
        <?php
          $eVal = $tarea['estado'] ?? '—';
          $eCls = match($eVal) {
            'Terminado','Listo' => 'inline-terminada',
            'En curso'          => 'inline-en_curso',
            'Asignado'          => 'inline-pendiente',
            default             => 'inline-pendiente',
          };
        ?>
        <span class="inline-estado-badge <?= $eCls ?>"><?= htmlspecialchars($eVal, ENT_QUOTES, 'UTF-8') ?></span>
      </div>
    </div>
    <div class="field">
      <div class="label">Prioridad</div>
      <div class="value">
        <?php
          $pVal = $tarea['prioridad'] ?? '—';
          $pCls = match($pVal) {
            'Alta'       => 'inline-prioridad-alta',
            'Importante' => 'inline-prioridad-importante',
            default      => 'inline-prioridad-normal',
          };
        ?>
        <span class="inline-estado-badge <?= $pCls ?>"><?= htmlspecialchars($pVal, ENT_QUOTES, 'UTF-8') ?></span>
      </div>
    </div>
    <div class="field">
      <div class="label">Fecha inicio</div>
      <div class="value" style="font-family:'DM Mono',monospace;font-size:13px;">
        <?php
          $fi = $tarea['fecha_inicio'] ?? '';
          echo htmlspecialchars($fi && $fi !== '0000-00-00' ? date('d-m-Y', strtotime($fi)) : '—', ENT_QUOTES, 'UTF-8');
        ?>
      </div>
    </div>
    <div class="field">
      <div class="label">Fecha término</div>
      <div class="value" style="font-family:'DM Mono',monospace;font-size:13px;">
        <?php if ($cierre_dt): ?>
          <?= htmlspecialchars($cierre_dt->format('d-m-Y H:i'), ENT_QUOTES, 'UTF-8') ?>
          <span style="font-size:10px;color:#8899bb;font-family:'Jost',sans-serif;margin-left:4px;">cierre</span>
        <?php else:
          $ft = $tarea['fecha_termino'] ?? '';
          echo htmlspecialchars($ft && $ft !== '0000-00-00' ? date('d-m-Y', strtotime($ft)) : '—', ENT_QUOTES, 'UTF-8');
        endif; ?>
      </div>
    </div>
  </div>

  <!-- ── PROGRESO ──────────────────────────────────────── -->
  <?php if ($total > 0): ?>
  <div class="detail-progress-block">
    <div class="detail-progress-label">
      Progreso subtareas — <?= $done ?>/<?= $total ?>
    </div>
    <div class="detail-progress-bar">
      <div class="detail-progress-fill" style="width:<?= $pct ?>%;"></div>
    </div>
    <div class="detail-progress-pct"><?= $pct ?>%</div>
  </div>
  <?php endif; ?>

  <!-- ── COLUMNAS: TABS + SIDEBAR ─────────────────────── -->
  <div class="detail-two-col">

    <!-- IZQUIERDA: Tabs -->
    <div class="detail-main">
      <div class="detail-tabs-wrap">

        <?php
          $totalComentarios = ($comentarios instanceof mysqli_result) ? (int)$comentarios->num_rows : 0;
          $totalAdjuntos    = ($adjuntos    instanceof mysqli_result) ? (int)$adjuntos->num_rows    : 0;
          $nvComentarios    = (int)($comentariosNoVistos ?? 0);
          $nvAdjuntos       = (int)($adjuntosNoVistos    ?? 0);
        ?>
        <div class="detail-tabs-bar">
          <button class="detail-tab-btn active" data-tab="subtareas">
            <i class="fa fa-list-check"></i>
            Subtareas
            <?php if ($total > 0): ?>
              <span class="detail-tab-pill"><?= $done ?>/<?= $total ?></span>
            <?php endif; ?>
          </button>
          <button class="detail-tab-btn" data-tab="adjuntos">
            <i class="fa fa-paperclip"></i>
            Adjuntos
            <?php if ($totalAdjuntos > 0): ?>
              <span class="detail-tab-pill <?= $nvAdjuntos > 0 ? 'unread' : '' ?>" id="adjuntos-pill" data-total="<?= $totalAdjuntos ?>">
                <?= $nvAdjuntos > 0 ? $nvAdjuntos : $totalAdjuntos ?>
              </span>
            <?php endif; ?>
          </button>
          <button class="detail-tab-btn" data-tab="comentarios">
            <i class="fa fa-comment"></i>
            Comentarios
            <?php if ($totalComentarios > 0): ?>
              <span class="detail-tab-pill <?= $nvComentarios > 0 ? 'unread' : '' ?>" id="comentarios-pill" data-total="<?= $totalComentarios ?>">
                <?= $nvComentarios > 0 ? $nvComentarios : $totalComentarios ?>
              </span>
            <?php endif; ?>
          </button>
        </div>

        <!-- TAB: Subtareas -->
        <div class="detail-tab-panel active" id="dtab-subtareas">
          <div class="subtasks-list">
            <?php if (empty($subtareas)): ?>
              <div class="muted">Aún no hay subtareas.</div>
            <?php else: ?>
              <?php foreach ($subtareas as $s): ?>
                <?php
                  $puede_borrar = false;
                  if ($rol_id === 1 || $rol_id === 2) {
                    $puede_borrar = true;
                  } elseif ($rol_id === 3) {
                    $creado_por = (int)($s['creado_por'] ?? 0);
                    if ($creado_por > 0 && $creado_por === $miId) {
                      $puede_borrar = true;
                    } else {
                      $sid = (int)($s['id'] ?? 0);
                      if ($sid > 0 && $miId > 0 && isset($subModel) && is_object($subModel)) {
                        $puede_borrar = $subModel->usuarioEstaAsignado($sid, $miId);
                      }
                    }
                  }
                ?>
                <div class="subtask-row <?= ($s['estado'] ?? '') === 'terminada' ? 'terminada' : '' ?>">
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
                    <?php if (!empty($s['subtarea_recurrente_id'])): ?>
                      <span title="Subtarea recurrente — se repite en cada ciclo"
                            style="display:inline-flex;align-items:center;gap:3px;background:var(--purple-bg);
                                   color:var(--purple);border-radius:5px;padding:1px 7px;font-size:10.5px;
                                   font-weight:700;vertical-align:middle;margin-left:5px;white-space:nowrap;">
                        <i class="fa fa-rotate" style="font-size:8px;"></i> Recurrente
                      </span>
                    <?php elseif (!empty($tarea['instancia_recurrente_id'])): ?>
                      <!-- Solo dentro de tareas recurrentes: distingue las que no se repiten -->
                      <span title="Subtarea solo de este ciclo — no se repite"
                            style="display:inline-flex;align-items:center;background:var(--orange-bg);
                                   color:#92400e;border-radius:5px;padding:1px 7px;font-size:10.5px;
                                   font-weight:700;vertical-align:middle;margin-left:5px;white-space:nowrap;">
                        Temporal
                      </span>
                    <?php endif; ?>
                    <div class="subtask-meta">
                      Creada por: <?= htmlspecialchars($s['creado_por_nombre'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
                      <?php $asigTxt = $s['asignados_texto'] ?? ''; if ($asigTxt && $asigTxt !== '—'): ?>
                        · Asignado: <?= htmlspecialchars($asigTxt, ENT_QUOTES, 'UTF-8') ?>
                      <?php endif; ?>
                      <?php if (!empty($s['fecha_termino']) && $s['fecha_termino'] !== '0000-00-00'): ?>
                        <br>Vence: <?= htmlspecialchars(date('d-m-Y', strtotime($s['fecha_termino'])), ENT_QUOTES, 'UTF-8') ?>
                      <?php endif; ?>
                    </div>
                  </div>

                  <a class="subtask-eye"
                     href="/SystemFntsBro/app/controllers/TareasController.php?action=subtask_view&tarea_id=<?= (int)$tarea['id'] ?>&subtarea_id=<?= (int)($s['id'] ?? 0) ?>"
                     title="Ver detalle">
                    <i class="fa fa-eye"></i> Ver
                  </a>

                  <?php if ($puede_borrar && empty($s['subtarea_recurrente_id'])): ?>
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

          <!-- Agregar subtarea -->
          <div id="subtask-error-msg" style="display:none;margin:0 0 10px;padding:10px 14px;background:rgba(232,69,69,.1);border:1px solid rgba(232,69,69,.4);border-radius:6px;color:#e84545;font-size:13px;font-weight:600;">
            <i class="fa fa-circle-exclamation"></i> Debes seleccionar al menos una persona para asignar la subtarea.
          </div>
          <form method="POST"
                action="/SystemFntsBro/app/controllers/TareasController.php?action=subtask_create"
                class="subtask-add subtask-add-grid"
                id="form-subtask-create"
                onsubmit="return validarSubtareaForm(this)">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="tarea_id" value="<?= (int)$tarea['id'] ?>">

            <div class="subtask-col">
              <input type="text" name="titulo" placeholder="Agregar subtarea…" required class="subtask-title-input">
            </div>
            <div class="subtask-col">
              <div class="subtask-date-group">
                <label for="subtask_fecha_termino" class="subtask-date-label">Fecha de término</label>
                <input type="date" id="subtask_fecha_termino" name="fecha_termino"
                       class="subtask-date-input" aria-label="Fecha de término de la subtarea">
              </div>
            </div>
            <div class="subtask-col">
              <button type="submit" class="subtask-add-btn">Agregar</button>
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
                <span class="muted" style="font-size:12px;opacity:.8;">Asignado: Yo</span>
              </div>
            <?php endif; ?>
          </form>
        </div><!-- /dtab-subtareas -->

        <!-- TAB: Adjuntos -->
        <div class="detail-tab-panel" id="dtab-adjuntos">
          <?php include __DIR__ . '/_archivos_partial.php'; ?>
        </div>

        <!-- TAB: Comentarios -->
        <div class="detail-tab-panel" id="dtab-comentarios">
          <?php include __DIR__ . '/_comentarios_partial.php'; ?>
        </div>

      </div><!-- /detail-tabs-wrap -->
    </div><!-- /detail-main -->

    <!-- DERECHA: Sidebar -->
    <aside class="detail-sidebar">

      <!-- Descripción completa -->
      <div class="detail-sidebar-card">
        <div class="detail-sidebar-title">Descripción completa</div>
        <div class="detail-sidebar-body">
          <?= nl2br(htmlspecialchars($tarea['descripcion'] ?? '', ENT_QUOTES, 'UTF-8')) ?>
        </div>
      </div>

      <!-- Asignación / Participantes -->
      <?php if (!empty($participantes)): ?>
      <div class="detail-sidebar-card">
        <div class="detail-sidebar-title">Asignación</div>
        <div class="detail-sidebar-body" style="padding-top:6px;padding-bottom:6px;">
          <?php foreach ($participantes as $p): ?>
            <?php $inicial = strtoupper(mb_substr($p['nombre'] ?? '?', 0, 1)); ?>
            <div class="detail-sidebar-assignee">
              <div class="detail-sidebar-avatar"><?= htmlspecialchars($inicial) ?></div>
              <div class="detail-sidebar-name">
                <?= htmlspecialchars($p['nombre'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- Actividad -->
      <div class="detail-sidebar-card">
        <div class="detail-sidebar-title">Actividad</div>
        <div class="detail-sidebar-body" style="padding-top:8px; padding-bottom:8px;">
          <?php
            $actFecha  = !empty($tarea['creado_en'])        ? $tarea['creado_en']        : null;
            $actCierre = !empty($tarea['closed_at'])        ? $tarea['closed_at']        : null;
            if (!$actCierre && !empty($tarea['cierre_manual_en'])) $actCierre = $tarea['cierre_manual_en'];
            $actInicio = !empty($tarea['fecha_inicio'])     ? $tarea['fecha_inicio']     : null;
            $totalComentariosAct = ($totalComentarios ?? 0);
            $totalSubtareasAct   = ($total ?? 0);
          ?>
          <div class="timeline-item">
            <div class="tl-dot accent"><i class="fa fa-plus" style="font-size:10px;"></i></div>
            <div>
              <div class="tl-text"><strong>Tarea creada</strong></div>
              <?php if ($actFecha): ?>
                <div class="tl-time"><?= htmlspecialchars($actFecha, ENT_QUOTES, 'UTF-8') ?></div>
              <?php endif; ?>
            </div>
          </div>

          <?php if ($actInicio && in_array($tarea['estado'] ?? '', ['En curso','Listo','Terminado'])): ?>
          <div class="timeline-item">
            <div class="tl-dot blue"><i class="fa fa-play" style="font-size:9px;"></i></div>
            <div>
              <div class="tl-text"><strong>Inicio</strong></div>
              <div class="tl-time"><?= htmlspecialchars(date('d/m/Y', strtotime($actInicio)), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
          </div>
          <?php endif; ?>

          <?php if ($totalSubtareasAct > 0): ?>
          <div class="timeline-item">
            <div class="tl-dot" style="background:#F3F0FF; border-color:rgba(139,92,246,0.25); color:#6d28d9;">
              <i class="fa fa-list-check" style="font-size:9px;"></i>
            </div>
            <div>
              <div class="tl-text"><strong><?= $done ?>/<?= $totalSubtareasAct ?></strong> subtareas completadas</div>
            </div>
          </div>
          <?php endif; ?>

          <?php if ($totalComentariosAct > 0): ?>
          <div class="timeline-item">
            <div class="tl-dot" style="background:#EEF2F7; border-color:#D8E2EE; color:#8899bb;">
              <i class="fa fa-comment" style="font-size:9px;"></i>
            </div>
            <div>
              <div class="tl-text"><strong><?= $totalComentariosAct ?></strong> comentario<?= $totalComentariosAct !== 1 ? 's' : '' ?></div>
            </div>
          </div>
          <?php endif; ?>

          <?php if ($actCierre): ?>
          <div class="timeline-item">
            <div class="tl-dot green"><i class="fa fa-check" style="font-size:10px;"></i></div>
            <div>
              <div class="tl-text"><strong>Terminada</strong></div>
              <div class="tl-time"><?= htmlspecialchars($actCierre, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
          </div>
          <?php endif; ?>
        </div>
      </div>

    </aside><!-- /detail-sidebar -->
  </div><!-- /detail-two-col -->

</div><!-- /detail-wrap -->
</div><!-- /padding -->

<script>
// Activa tab por nombre
function activarTab(tabName) {
  document.querySelectorAll('.detail-tab-btn').forEach(b => b.classList.remove('active'));
  document.querySelectorAll('.detail-tab-panel').forEach(p => p.classList.remove('active'));
  const btn   = document.querySelector('.detail-tab-btn[data-tab="' + tabName + '"]');
  const panel = document.getElementById('dtab-' + tabName);
  if (btn)   btn.classList.add('active');
  if (panel) panel.classList.add('active');
}

// Click en tabs — activa panel y marca como leído si aplica
(function(){
  const TAREA_ID = '<?= (int)($tarea['id'] ?? 0) ?>';
  const BASE     = '/SystemFntsBro/app/controllers/TareasController.php';

  function markSeen(action, pillId) {
    const pill = document.getElementById(pillId);
    if (!pill || !pill.classList.contains('unread')) return;
    fetch(BASE + '?action=' + action, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'tarea_id=' + TAREA_ID
    }).then(() => {
      pill.classList.remove('unread');
      // Mostrar total (num_rows) al marcar como leído
      pill.dataset.total && (pill.textContent = pill.dataset.total);
    });
  }

  document.querySelectorAll('.detail-tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      activarTab(btn.dataset.tab);
      if (btn.dataset.tab === 'comentarios') markSeen('mark_comments_seen', 'comentarios-pill');
      if (btn.dataset.tab === 'adjuntos')    markSeen('mark_adjuntos_seen',  'adjuntos-pill');
    });
  });
})();

// Restaurar tab desde hash — al cargar y al cambiar hash (navegación desde notificación)
function aplicarHashTab() {
  const map  = { '#comentarios': 'comentarios', '#archivos': 'adjuntos', '#subtareas': 'subtareas' };
  const hash = window.location.hash;
  const tab  = map[hash];
  if (tab) {
    activarTab(tab);
  } else if (hash.startsWith('#com-')) {
    activarTab('comentarios');
  }
  if (hash) {
    setTimeout(() => {
      const el = document.querySelector(hash);
      if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
      } else {
        window.scrollTo({ top: document.querySelector('.detail-tabs-wrap')?.offsetTop - 80 || 0, behavior: 'smooth' });
      }
    }, 120);
  }
}
aplicarHashTab();
window.addEventListener('hashchange', aplicarHashTab);

// Subtareas seleccionar/limpiar
document.addEventListener('click', (e) => {
  const b = e.target.closest('.asignados-actions [data-action]');
  if (!b) return;
  const box = b.closest('.asignados-box');
  const checks = box.querySelectorAll('input[type="checkbox"][name="asignados[]"]');
  const on = b.dataset.action === 'all';
  checks.forEach(c => c.checked = on);
});

// Validar subtarea antes de enviar
function validarSubtareaForm(form) {
  const checks = form.querySelectorAll('input[type="checkbox"][name="asignados[]"]');
  // Si no hay checkboxes (rol usuario con hidden input), siempre válido
  if (checks.length === 0) return true;
  const alguno = Array.from(checks).some(c => c.checked);
  const errMsg = document.getElementById('subtask-error-msg');
  if (!alguno) {
    if (errMsg) errMsg.style.display = 'block';
    form.querySelector('input[name="titulo"]')?.focus();
    return false;
  }
  if (errMsg) errMsg.style.display = 'none';
  return true;
}
</script>

<?php include __DIR__ . '/../layouts/footer.php'; ?>
