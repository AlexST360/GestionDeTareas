<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['usuario_data'])) {
    header('Location: /SystemFntsBro/views/login.php'); exit;
}

$BASE      = defined('BASE_URL') ? BASE_URL : '/SystemFntsBro';
$rol_id    = (int)($_SESSION['rol_id']    ?? 0);
$uid       = (int)($_SESSION['usuario_id'] ?? 0);

// Semáforo
$sem = $instancia['semaforo'] ?? 'a_tiempo';

$semColor = match($sem) {
    'vencida'    => 'var(--red)',
    'por_vencer' => 'var(--orange)',
    'cerrada'    => 'var(--text-muted)',
    default      => 'var(--green)',
};
$semLabel = match($sem) {
    'vencida'    => 'Vencido',
    'por_vencer' => 'Por vencer',
    'cerrada'    => 'Cerrado',
    default      => 'A tiempo',
};

$etFreq = [
    'diaria' => 'Diaria', 'semanal' => 'Semanal', 'quincenal' => 'Quincenal',
    'mensual' => 'Mensual', 'trimestral' => 'Trimestral',
    'semestral' => 'Semestral', 'anual' => 'Anual',
];

function det_fmt(string $f): string { return date('d/m/Y', strtotime($f)); }

$iid        = (int)$instancia['id'];
$rid_inst   = (int)$instancia['recurrente_id'];
// Las desactivadas no cuentan para el progreso
$totalSub   = count(array_filter($subtareas, fn($s) => $s['estado'] !== 'desactivada'));
$hechoSub   = count(array_filter($subtareas, fn($s) => $s['estado'] === 'completada'));
$puedeEditar = $rol_id <= 2 || $uid === (int)$instancia['encargado_id'];
?>
<link rel="stylesheet" href="<?= $BASE ?>/assets/css/recurrentes.css?v=16">

<div class="page-wrap">

  <!-- ── HEADER ─────────────────────────────────────────────── -->
  <div class="page-header">
    <div>
      <h1 class="page-title">
        <i class="fa fa-rotate" style="color:<?= $semColor ?>;"></i>
        <?= htmlspecialchars($instancia['tarea_nombre'], ENT_QUOTES, 'UTF-8') ?>
      </h1>
      <p class="page-subtitle">
        <?= htmlspecialchars($instancia['proyecto_nombre'], ENT_QUOTES, 'UTF-8') ?>
        &nbsp;·&nbsp;
        <span class="rec-freq-chip fc-<?= $instancia['frecuencia'] ?>" style="vertical-align:middle;">
          <i class="fa fa-rotate"></i>
          <?= $etFreq[$instancia['frecuencia']] ?? ucfirst($instancia['frecuencia']) ?>
        </span>
      </p>
    </div>
    <div class="page-actions">
      <?php if ($rol_id <= 2): ?>
        <button class="btn btn-outline"
                style="border-color:var(--red);color:var(--red);"
                title="Elimina la tarea recurrente completa: todos los ciclos, no solo este"
                onclick="eliminarDesdeDetalle(<?= $rid_inst ?>, '<?= htmlspecialchars(addslashes($instancia['tarea_nombre']), ENT_QUOTES, 'UTF-8') ?>')">
          <i class="fa fa-trash"></i> Eliminar
        </button>
      <?php endif; ?>
      <a href="<?= $BASE ?>/app/controllers/RecurrentesController.php?action=list"
         class="btn btn-outline">
        <i class="fa fa-arrow-left"></i> Volver
      </a>
    </div>
  </div>

  <!-- ── ALERTA VENCIDA ─────────────────────────────────────── -->
  <?php if ($sem === 'vencida'): ?>
    <div class="rec-alert warn">
      <i class="fa fa-triangle-exclamation" style="flex-shrink:0;margin-top:1px;"></i>
      <div>
        Este ciclo venció el <strong><?= det_fmt($instancia['fecha_termino']) ?></strong>
        y aún no se ha cerrado. Completa las subtareas pendientes y cierra la instancia.
      </div>
    </div>
  <?php endif; ?>

  <!-- ── KPIs ───────────────────────────────────────────────── -->
  <div style="display:flex;gap:12px;margin-bottom:20px;flex-wrap:wrap;">

    <div style="display:flex;align-items:center;gap:10px;padding:12px 18px;
                background:var(--bg-card);border:1.5px solid var(--border);
                border-radius:8px;flex:1;min-width:140px;">
      <div style="width:36px;height:36px;border-radius:8px;flex-shrink:0;
                  display:flex;align-items:center;justify-content:center;
                  background:<?= $sem === 'vencida' ? 'var(--red-bg)' : 'var(--green-bg)' ?>;">
        <i class="fa fa-<?= $sem === 'vencida' ? 'clock' : 'check-double' ?>"
           style="color:<?= $semColor ?>;font-size:15px;"></i>
      </div>
      <div>
        <div style="font-size:20px;font-weight:700;color:<?= $semColor ?>;line-height:1;">
          <?= $semLabel ?>
        </div>
        <div class="det-kpi-label">Estado del ciclo</div>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:10px;padding:12px 18px;
                background:var(--bg-card);border:1.5px solid var(--border);
                border-radius:8px;flex:1;min-width:140px;">
      <div style="width:36px;height:36px;border-radius:8px;background:var(--blue-bg);
                  flex-shrink:0;display:flex;align-items:center;justify-content:center;">
        <i class="fa fa-list-check" style="color:var(--blue);font-size:15px;"></i>
      </div>
      <div>
        <div style="font-size:20px;font-weight:700;color:var(--text-primary);line-height:1;">
          <?= $hechoSub ?><span style="font-size:13px;color:var(--text-muted);">/<?= $totalSub ?></span>
        </div>
        <div class="det-kpi-label">Subtareas completadas</div>
      </div>
    </div>

    <?php
      $encNom    = htmlspecialchars($instancia['encargado_nombre'] ?? '—', ENT_QUOTES, 'UTF-8');
      $inicial   = mb_strtoupper(mb_substr($instancia['encargado_nombre'] ?? '?', 0, 2));
      $colores   = ['var(--accent-navy)', 'var(--accent)', 'var(--purple)', 'var(--orange)', 'var(--blue)'];
      $avColor   = $colores[((int)$instancia['encargado_id']) % count($colores)];
    ?>
    <div style="display:flex;align-items:center;gap:10px;padding:12px 18px;
                background:var(--bg-card);border:1.5px solid var(--border);
                border-radius:8px;flex:1;min-width:180px;">
      <div class="det-av" style="background:<?= $avColor ?>;width:36px;height:36px;
                              font-size:12px;"><?= $inicial ?></div>
      <div>
        <div style="font-size:14px;font-weight:600;color:var(--text-primary);line-height:1.2;">
          <?= $encNom ?>
        </div>
        <div class="det-kpi-label">Encargado del ciclo</div>
      </div>
    </div>

  </div>

  <!-- ── GRID PRINCIPAL ─────────────────────────────────────── -->
  <div class="rec-det-grid">

    <!-- ── COLUMNA IZQUIERDA: subtareas ─────────────────────── -->
    <div class="form-card" style="padding:22px 24px;">
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:18px;">
        <div class="det-titulo-seccion">
          <i class="fa fa-list-check" style="font-size:10px;margin-right:4px;"></i>Subtareas del ciclo
        </div>
        <div style="font-size:12px;font-family:'DM Mono',monospace;font-weight:500;color:var(--text-secondary);">
          <?= det_fmt($instancia['fecha_inicio']) ?> &rarr; <?= det_fmt($instancia['fecha_termino']) ?>
        </div>
      </div>

      <?php if (empty($subtareas)): ?>
        <p style="font-size:13px;color:var(--text-muted);text-align:center;padding:24px 0;">
          Sin subtareas registradas para este ciclo.
        </p>
      <?php else: ?>
        <div id="det-sub-list" style="display:flex;flex-direction:column;gap:6px;">
          <?php foreach ($subtareas as $sub): ?>
            <?php
              $sid      = (int)$sub['id'];
              $done     = $sub['estado'] === 'completada';
              $desact   = $sub['estado'] === 'desactivada';
              $subNom   = htmlspecialchars($sub['nombre'], ENT_QUOTES, 'UTF-8');
              $subEncNom= htmlspecialchars($sub['encargado_nombre'] ?? '—', ENT_QUOTES, 'UTF-8');
              $subInic  = mb_strtoupper(mb_substr($sub['encargado_nombre'] ?? '?', 0, 2));
              $subAvCol = $colores[((int)$sub['encargado_id']) % count($colores)];
            ?>
            <div class="det-sub-row" id="sub-row-<?= $sid ?>"
                 style="display:flex;align-items:center;gap:10px;padding:10px 13px;
                        border-radius:7px;
                        border:1.5px <?= $desact ? 'dashed' : 'solid' ?> var(--border);
                        background:<?= $done ? 'var(--green-bg)' : ($desact ? 'var(--bg-base)' : 'var(--bg-card)') ?>;
                        <?= $done ? 'border-color:#6ee7b7;' : '' ?>
                        transition:background .15s;">

              <!-- Checkbox toggle -->
              <?php if ($puedeEditar && !$desact): ?>
                <button onclick="toggleSub(<?= $sid ?>, this)"
                        title="<?= $done ? 'Marcar pendiente' : 'Marcar completada' ?>"
                        style="background:none;border:none;cursor:pointer;padding:0;flex-shrink:0;">
                  <i class="fa <?= $done ? 'fa-check-circle' : 'fa-circle' ?>"
                     style="font-size:16px;color:<?= $done ? 'var(--green)' : 'var(--border)' ?>;"
                     id="sub-icon-<?= $sid ?>"></i>
                </button>
              <?php else: ?>
                <i class="fa <?= $done ? 'fa-check-circle' : ($desact ? 'fa-ban' : 'fa-circle') ?>"
                   style="font-size:16px;color:<?= $done ? 'var(--green)' : 'var(--border)' ?>;flex-shrink:0;"></i>
              <?php endif; ?>

              <!-- Nombre -->
              <span style="flex:1;font-size:13.5px;font-weight:500;
                           <?= $done ? 'text-decoration:line-through;color:var(--text-muted);'
                              : ($desact ? 'text-decoration:line-through;color:var(--text-secondary);'
                              : 'color:var(--text-primary);') ?>
                           "><?= $subNom ?></span>

              <?php if ($desact): ?>
                <span class="det-sub-badge-off"><i class="fa fa-ban" style="font-size:8px;"></i> Desactivada</span>
              <?php endif; ?>

              <!-- Encargado (admin/líder: selector para reasignar) -->
              <div style="display:flex;align-items:center;gap:6px;flex-shrink:0;">
                <div class="det-av" style="background:<?= $subAvCol ?>;width:22px;height:22px;
                                       font-size:8.5px;"><?= $subInic ?></div>
                <?php if ($rol_id <= 2 && $instancia['estado'] !== 'cerrada'): ?>
                  <select class="det-sub-enc-select"
                          title="Cambiar encargado de esta subtarea"
                          onchange="reasignarSub(<?= $sid ?>, this)">
                    <?php foreach ($usuarios as $u): ?>
                      <option value="<?= (int)$u['id'] ?>"
                        <?= (int)$u['id'] === (int)$sub['encargado_id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($u['nombre'], ENT_QUOTES, 'UTF-8') ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                <?php else: ?>
                  <span style="font-size:12px;color:var(--text-secondary);"><?= $subEncNom ?></span>
                <?php endif; ?>
              </div>

              <?php if ($done && $sub['completada_en']): ?>
                <span style="font-size:10.5px;font-family:'DM Mono',monospace;
                             color:var(--green);">
                  <?= date('d/m H:i', strtotime($sub['completada_en'])) ?>
                </span>
              <?php endif; ?>

              <!-- Activar / desactivar (admin y líder) -->
              <?php if ($rol_id <= 2 && $instancia['estado'] !== 'cerrada'): ?>
                <button onclick="toggleActivoSub(<?= $sid ?>, this)"
                        class="btn-accion"
                        title="<?= $desact ? 'Activar subtarea (vuelve a los ciclos)' : 'Desactivar subtarea (se omite en los ciclos)' ?>"
                        style="width:26px;height:26px;font-size:11px;">
                  <i class="fa <?= $desact ? 'fa-rotate-left' : 'fa-ban' ?>"></i>
                </button>
                <button onclick="eliminarSub(<?= $sid ?>, '<?= htmlspecialchars(addslashes($sub['nombre']), ENT_QUOTES, 'UTF-8') ?>', this)"
                        class="btn-accion del"
                        title="Eliminar subtarea recurrente (permanente)"
                        style="width:26px;height:26px;font-size:11px;">
                  <i class="fa fa-trash"></i>
                </button>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <!-- Nueva subtarea recurrente -->
      <?php if ($puedeEditar && $instancia['estado'] !== 'cerrada'): ?>
        <div style="margin-top:14px;padding-top:14px;border-top:1.5px solid var(--border);">
          <div class="det-titulo-seccion" style="margin-bottom:9px;">
            <i class="fa fa-plus" style="font-size:9px;margin-right:4px;"></i>Nueva subtarea recurrente
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <input type="text" id="nueva-sub-nombre" placeholder="Nombre de la subtarea…"
                   style="flex:1;min-width:180px;height:38px;padding:0 12px;border:1.5px solid var(--border);
                          border-radius:6px;background:var(--bg-input);font-family:'Jost',sans-serif;
                          font-size:13px;color:var(--text-primary);outline:none;">
            <select id="nueva-sub-enc"
                    style="height:38px;padding:0 10px;border:1.5px solid var(--border);border-radius:6px;
                           background:var(--bg-input);font-family:'Jost',sans-serif;font-size:13px;
                           color:var(--text-primary);outline:none;max-width:180px;">
              <option value="0">Encargado del ciclo</option>
              <?php foreach ($usuarios as $u): ?>
                <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
              <?php endforeach; ?>
            </select>
            <button onclick="crearSub(this)" class="btn btn-primary btn-sm" id="btn-crear-sub"
                    style="height:38px;">
              <i class="fa fa-plus"></i> Agregar
            </button>
          </div>
          <div style="font-size:12px;font-weight:500;color:var(--text-secondary);margin-top:7px;">
            <i class="fa fa-rotate" style="font-size:9px;color:var(--accent-dark);"></i>
            Se agrega a este ciclo, a los ciclos futuros y a la tarea del tablero principal.
          </div>
          <div id="crear-sub-error" style="display:none;margin-top:8px;" class="rec-alert danger">
            <i class="fa fa-circle-exclamation" style="flex-shrink:0;"></i>
            <span id="crear-sub-error-msg"></span>
          </div>
        </div>
      <?php endif; ?>
    </div><!-- /col izquierda -->

    <!-- ── COLUMNA DERECHA: info ciclo + historial ───────────── -->
    <div style="display:flex;flex-direction:column;gap:14px;">

      <!-- Tarjeta ciclo activo -->
      <div class="rec-ciclo-card <?= $sem ?>">
        <div style="font-size:10px;font-weight:700;letter-spacing:.8px;
                    text-transform:uppercase;color:<?= $semColor ?>;margin-bottom:6px;">
          Ciclo activo — <?= $semLabel ?>
        </div>
        <div style="font-size:13px;font-weight:700;font-family:'DM Mono',monospace;
                    color:var(--text-primary);margin-bottom:3px;">
          <?= det_fmt($instancia['fecha_inicio']) ?> &rarr; <?= det_fmt($instancia['fecha_termino']) ?>
        </div>
        <div style="font-size:12.5px;font-weight:500;color:var(--text-secondary);margin-bottom:14px;">
          <i class="fa fa-user" style="font-size:10px;color:var(--text-muted);"></i> <?= $encNom ?>
          &nbsp;·&nbsp; <?= $hechoSub ?>/<?= $totalSub ?> subtareas
        </div>

        <?php if ($instancia['estado'] !== 'cerrada'): ?>
          <?php if ($puedeEditar): ?>
            <button onclick="abrirModalCerrar(<?= $iid ?>)"
                    class="btn btn-primary btn-sm"
                    style="width:100%;justify-content:center;">
              <i class="fa fa-check"></i> Terminar tarea
            </button>
          <?php endif; ?>

          <?php if ($rol_id <= 2): ?>
            <button onclick="abrirModalReasignar(<?= $iid ?>, <?= (int)$instancia['encargado_id'] ?>)"
                    class="btn btn-outline btn-sm"
                    style="width:100%;justify-content:center;margin-top:6px;">
              <i class="fa fa-user-pen"></i> Cambiar encargado
            </button>
          <?php endif; ?>
        <?php else: ?>
          <div style="font-size:12px;color:var(--text-muted);display:flex;align-items:center;gap:6px;">
            <i class="fa fa-lock" style="color:var(--green);"></i>
            Cerrada el <?= $instancia['cerrada_en'] ? det_fmt($instancia['cerrada_en']) : '—' ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- Próxima instancia (real si ya existe, proyectada si aún no llega su fecha) -->
      <?php if ($proxima): ?>
        <div class="form-card" style="padding:14px 16px;border-left:3px solid var(--green);">
          <div style="font-size:10px;font-weight:700;letter-spacing:.8px;
                      text-transform:uppercase;color:var(--green);margin-bottom:5px;">
            Próximo ciclo
          </div>
          <div style="font-size:12.5px;font-family:'DM Mono',monospace;
                      font-weight:600;color:var(--text-primary);">
            <?= det_fmt($proxima['fecha_inicio']) ?> &rarr; <?= det_fmt($proxima['fecha_termino']) ?>
          </div>
          <div style="font-size:11.5px;color:var(--text-muted);margin-top:4px;">
            <?= htmlspecialchars($proxima['encargado_nombre'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
            &nbsp;·&nbsp;
            <i class="fa fa-wand-magic-sparkles" style="font-size:9px;color:var(--accent-dark);"></i>
            Generado automáticamente
          </div>
        </div>
      <?php else: ?>
        <?php
          $durCiclo   = max(1, (int)($instancia['duracion_dias'] ?? 30));
          $projInicio = (new DateTime($instancia['fecha_termino']))->modify('+1 day');
          $projFin    = (clone $projInicio)->modify('+' . ($durCiclo - 1) . ' days');
        ?>
        <div class="form-card" style="padding:14px 16px;border-left:3px solid var(--border);">
          <div style="font-size:10px;font-weight:700;letter-spacing:.8px;
                      text-transform:uppercase;color:var(--text-muted);margin-bottom:5px;">
            Próximo ciclo — programado
          </div>
          <div style="font-size:12.5px;font-family:'DM Mono',monospace;
                      font-weight:600;color:var(--text-primary);">
            <?= $projInicio->format('d/m/Y') ?> &rarr; <?= $projFin->format('d/m/Y') ?>
          </div>
          <div style="font-size:11.5px;color:var(--text-muted);margin-top:4px;">
            <i class="fa fa-wand-magic-sparkles" style="font-size:9px;color:var(--accent-dark);"></i>
            Se generará automáticamente el <?= $projInicio->format('d/m/Y') ?>,
            se haya terminado o no este ciclo
          </div>
        </div>
      <?php endif; ?>

      <!-- Historial de ciclos -->
      <div class="form-card" style="padding:16px 18px;">
        <div class="det-titulo-seccion" style="margin-bottom:14px;">
          <i class="fa fa-clock-rotate-left" style="font-size:10px;margin-right:4px;"></i>Historial
        </div>
        <div class="rec-timeline">
          <?php $historialCrono = array_reverse($historial); foreach ($historialCrono as $i => $h):
            $hSem  = $h['semaforo'];
            $hDotClass = match(true) {
              $h['id'] === $iid       => 'tld-active',
              $hSem === 'cerrada'     => 'tld-done',
              $hSem === 'vencida'     => 'tld-vencida',
              $hSem === 'a_tiempo'    => 'tld-active',
              default                 => 'tld-future',
            };
            $hCardClass = match(true) {
              $h['id'] === $iid       => 'tl-active',
              $hSem === 'cerrada'     => 'tl-done',
              $hSem === 'vencida'     => 'tl-vencida',
              default                 => '',
            };
            $isLast = $i === count($historialCrono) - 1;
          ?>
            <div class="rec-tl-item">
              <div class="rec-tl-line">
                <div class="rec-tl-dot <?= $hDotClass ?>">
                  <?php if ($hSem === 'cerrada'): ?>
                    <i class="fa fa-check" style="font-size:6px;"></i>
                  <?php elseif ($h['id'] === $iid): ?>
                    <i class="fa fa-circle" style="font-size:5px;"></i>
                  <?php endif; ?>
                </div>
                <?php if (!$isLast): ?>
                  <div class="rec-tl-connector"></div>
                <?php endif; ?>
              </div>
              <div class="rec-tl-card <?= $hCardClass ?>" style="margin-bottom:<?= $isLast ? '0' : '8px' ?>;">
                <div style="display:flex;align-items:center;justify-content:space-between;
                            margin-bottom:3px;gap:6px;flex-wrap:wrap;">
                  <div style="font-size:12px;font-family:'DM Mono',monospace;font-weight:500;">
                    <?= det_fmt($h['fecha_inicio']) ?> &rarr; <?= det_fmt($h['fecha_termino']) ?>
                  </div>
                  <div style="display:flex;gap:4px;">
                    <?php if ($hSem === 'vencida'): ?>
                      <span class="badge red" style="font-size:10px;">Vencida</span>
                    <?php elseif ($hSem === 'cerrada'): ?>
                      <span class="badge green" style="font-size:10px;">Cerrada</span>
                    <?php elseif ($h['id'] === $iid): ?>
                      <span class="estado-badge estado-encurso" style="font-size:10px;">En curso</span>
                    <?php endif; ?>
                  </div>
                </div>
                <div style="font-size:11.5px;color:var(--text-secondary);">
                  <?= htmlspecialchars($h['encargado_nombre'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
                  &nbsp;·&nbsp; <?= (int)$h['completadas_sub'] ?>/<?= (int)$h['total_sub'] ?> subtareas
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

    </div><!-- /col derecha -->
  </div><!-- /rec-det-grid -->
</div><!-- /page-wrap -->


<!-- ════════════════════════════════════════════════════════════
     MODAL: ELIMINAR SUBTAREA RECURRENTE
     ════════════════════════════════════════════════════════════ -->
<div class="rec-modal-bg" id="modal-del-sub">
  <div class="rec-modal-box">
    <div class="rec-modal-hd">
      <h3><i class="fa fa-trash" style="color:var(--red);margin-right:8px;"></i>
        Eliminar subtarea recurrente</h3>
      <button onclick="cerrarModal('modal-del-sub')"
              style="background:none;border:1px solid var(--border);border-radius:6px;
                     width:30px;height:30px;cursor:pointer;font-size:16px;
                     color:var(--text-muted);line-height:1;">×</button>
    </div>
    <div class="rec-modal-bd">
      <div style="display:flex;align-items:center;gap:10px;padding:11px 14px;margin-bottom:16px;
                  background:var(--bg-base);border:1.5px solid var(--border);border-radius:8px;">
        <i class="fa fa-list-check" style="color:var(--text-muted);font-size:14px;flex-shrink:0;"></i>
        <span id="del-sub-nombre"
              style="font-size:14px;font-weight:600;color:var(--text-primary);"></span>
      </div>

      <div class="rec-alert danger" style="margin-bottom:14px;">
        <i class="fa fa-triangle-exclamation" style="flex-shrink:0;margin-top:1px;"></i>
        <div>
          Esta acción es <strong>permanente</strong> y eliminará la subtarea de:
          <ul style="margin:6px 0 0;padding-left:18px;list-style:disc;">
            <li>Este ciclo</li>
            <li>Todos los ciclos futuros (plantilla)</li>
            <li>La tarea del tablero principal</li>
          </ul>
        </div>
      </div>

      <p style="font-size:12.5px;color:var(--text-muted);margin:0;display:flex;align-items:center;gap:6px;">
        <i class="fa fa-clock-rotate-left" style="font-size:11px;"></i>
        Los ciclos ya cerrados conservan su historial.
      </p>
    </div>
    <div class="rec-modal-ft">
      <button onclick="cerrarModal('modal-del-sub')" class="btn btn-outline">Cancelar</button>
      <button onclick="confirmarEliminarSub()" class="btn" id="btn-confirmar-del-sub"
              style="background:var(--red);border-color:var(--red);color:#fff;">
        <i class="fa fa-trash"></i> Eliminar definitivamente
      </button>
    </div>
  </div>
</div>


<!-- ════════════════════════════════════════════════════════════
     MODAL: CERRAR INSTANCIA
     ════════════════════════════════════════════════════════════ -->
<div class="rec-modal-bg" id="modal-cerrar">
  <div class="rec-modal-box">
    <div class="rec-modal-hd">
      <h3><i class="fa fa-check" style="color:var(--accent);margin-right:8px;"></i>
        Terminar tarea</h3>
      <button onclick="cerrarModal('modal-cerrar')"
              style="background:none;border:1px solid var(--border);border-radius:6px;
                     width:30px;height:30px;cursor:pointer;font-size:16px;
                     color:var(--text-muted);line-height:1;">×</button>
    </div>
    <div class="rec-modal-bd">
      <p style="font-size:13.5px;color:var(--text-secondary);margin:0 0 16px;">
        La tarea de este ciclo quedará como <strong>Terminada</strong> en el tablero principal.
        El siguiente ciclo se genera automáticamente en su fecha programada,
        independiente de si este se terminó o no.
      </p>
      <div id="cerrar-error" style="display:none;" class="rec-alert danger">
        <i class="fa fa-circle-exclamation" style="flex-shrink:0;"></i>
        <span id="cerrar-error-msg"></span>
      </div>
    </div>
    <div class="rec-modal-ft">
      <button onclick="cerrarModal('modal-cerrar')" class="btn btn-outline">Cancelar</button>
      <button onclick="confirmarCerrar()" class="btn btn-primary" id="btn-confirmar-cerrar">
        <i class="fa fa-check"></i> Terminar tarea
      </button>
    </div>
  </div>
</div>


<!-- ════════════════════════════════════════════════════════════
     MODAL: CAMBIAR ENCARGADO
     ════════════════════════════════════════════════════════════ -->
<div class="rec-modal-bg" id="modal-reasignar">
  <div class="rec-modal-box">
    <div class="rec-modal-hd">
      <h3><i class="fa fa-user-pen" style="color:var(--accent);margin-right:8px;"></i>
        Cambiar encargado</h3>
      <button onclick="cerrarModal('modal-reasignar')"
              style="background:none;border:1px solid var(--border);border-radius:6px;
                     width:30px;height:30px;cursor:pointer;font-size:16px;
                     color:var(--text-muted);line-height:1;">×</button>
    </div>
    <div class="rec-modal-bd">

      <?php if ($sem === 'vencida'): ?>
        <div class="rec-alert warn" style="margin-bottom:18px;">
          <i class="fa fa-triangle-exclamation" style="flex-shrink:0;"></i>
          Este ciclo está <strong>vencido pero activo</strong>. Puedes cambiar el encargado igual.
        </div>
      <?php endif; ?>

      <!-- Encargado actual -->
      <div style="margin-bottom:18px;">
        <div style="font-size:10.5px;font-weight:700;text-transform:uppercase;
                    letter-spacing:.7px;color:var(--text-muted);margin-bottom:8px;">
          Encargado actual
        </div>
        <div style="display:flex;align-items:center;gap:10px;padding:11px 14px;
                    background:var(--bg-base);border:1.5px solid var(--border);border-radius:8px;">
          <div class="det-av" id="ra-enc-av"
               style="background:<?= $avColor ?>;width:32px;height:32px;font-size:11px;">
            <?= $inicial ?>
          </div>
          <div>
            <div style="font-size:14px;font-weight:600;color:var(--text-primary);"><?= $encNom ?></div>
            <div style="font-size:11px;color:var(--text-muted);">Encargado del ciclo actual</div>
          </div>
        </div>
      </div>

      <!-- Nuevo encargado -->
      <div style="margin-bottom:18px;">
        <label style="font-size:10.5px;font-weight:700;text-transform:uppercase;
                      letter-spacing:.7px;color:var(--text-muted);display:block;margin-bottom:8px;">
          ¿Quién toma este ciclo?
        </label>
        <select id="ra-nuevo-enc" onchange="raUpdateAv(this)"
                style="width:100%;padding:9px 12px;border:1.5px solid var(--accent);
                       border-radius:7px;font-size:13.5px;font-family:'Jost',sans-serif;
                       color:var(--text-primary);background:#fff;outline:none;">
          <?php foreach ($usuarios as $u):
            if ((int)$u['id'] === (int)$instancia['encargado_id']) continue;
          ?>
            <option value="<?= (int)$u['id'] ?>">
              <?= htmlspecialchars($u['nombre'], ENT_QUOTES, 'UTF-8') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- Alcance -->
      <div style="margin-bottom:6px;">
        <div style="font-size:10.5px;font-weight:700;text-transform:uppercase;
                    letter-spacing:.7px;color:var(--text-muted);margin-bottom:10px;">
          ¿Por cuánto tiempo?
        </div>
        <div class="rec-radio-opts">
          <label class="rec-radio-opt sel" onclick="raSelOpt(this, 'puntual')">
            <input type="radio" name="ra_alcance" value="puntual" checked style="margin-top:3px;flex-shrink:0;accent-color:var(--accent);">
            <div>
              <div class="rec-radio-opt-title">Solo este ciclo</div>
              <div class="rec-radio-opt-sub">
                El siguiente ciclo vuelve al encargado original. No toca la plantilla.
              </div>
            </div>
          </label>
          <label class="rec-radio-opt" onclick="raSelOpt(this, 'permanente')">
            <input type="radio" name="ra_alcance" value="permanente" style="margin-top:3px;flex-shrink:0;accent-color:var(--accent);">
            <div>
              <div class="rec-radio-opt-title">Este ciclo y todos los siguientes</div>
              <div class="rec-radio-opt-sub">
                Queda como encargado fijo desde ahora. Los ciclos futuros se generan con él/ella.
              </div>
            </div>
          </label>
        </div>
      </div>

      <div id="ra-error" style="display:none;margin-top:12px;" class="rec-alert danger">
        <i class="fa fa-circle-exclamation" style="flex-shrink:0;"></i>
        <span id="ra-error-msg"></span>
      </div>
    </div>
    <div class="rec-modal-ft">
      <button onclick="cerrarModal('modal-reasignar')" class="btn btn-outline">Cancelar</button>
      <button onclick="confirmarReasignar()" class="btn btn-primary" id="btn-confirmar-ra">
        <i class="fa fa-check"></i> Aplicar cambio
      </button>
    </div>
  </div>
</div>


<script>
(function(){
  var BASE         = '<?= $BASE ?>';
  var instanciaId  = <?= $iid ?>;
  var alcanceActual = 'puntual';

  /* ── Modales ──────────────────────────────────────────────── */
  window.cerrarModal = function(id) {
    document.getElementById(id).classList.remove('open');
  };

  // Cerrar al click fuera
  document.querySelectorAll('.rec-modal-bg').forEach(function(bg) {
    bg.addEventListener('click', function(e) {
      if (e.target === bg) bg.classList.remove('open');
    });
  });

  /* ── Modal Cerrar instancia ─────────────────────────────── */
  window.abrirModalCerrar = function(id) {
    instanciaId = id;
    document.getElementById('cerrar-error').style.display = 'none';
    document.getElementById('modal-cerrar').classList.add('open');
  };

  window.confirmarCerrar = function() {
    var btn = document.getElementById('btn-confirmar-cerrar');
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Terminando...';

    fetch(BASE + '/app/controllers/RecurrentesController.php?action=ajax_cerrar', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'instancia_id=' + instanciaId
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
      if (data.ok) {
        cerrarModal('modal-cerrar');
        // Redirigir al tablero con mensaje de éxito
        window.location.href = BASE + '/app/controllers/RecurrentesController.php?action=list&msg=cerrada';
      } else {
        document.getElementById('cerrar-error').style.display = 'flex';
        document.getElementById('cerrar-error-msg').textContent = data.msg || 'Error al cerrar';
        btn.disabled = false;
        btn.innerHTML = '<i class="fa fa-check"></i> Terminar tarea';
      }
    })
    .catch(function() {
      document.getElementById('cerrar-error').style.display = 'flex';
      document.getElementById('cerrar-error-msg').textContent = 'Error de red. Intenta de nuevo.';
      btn.disabled = false;
      btn.innerHTML = '<i class="fa fa-flag-checkered"></i> Confirmar cierre';
    });
  };

  /* ── Modal Reasignar encargado ──────────────────────────── */
  window.abrirModalReasignar = function(id, encActualId) {
    instanciaId = id;
    alcanceActual = 'puntual';
    // Resetear radio a "puntual"
    var opts = document.querySelectorAll('.rec-radio-opt');
    opts.forEach(function(o) { o.classList.remove('sel'); });
    if (opts[0]) opts[0].classList.add('sel');
    var radios = document.querySelectorAll('input[name="ra_alcance"]');
    if (radios[0]) radios[0].checked = true;

    document.getElementById('ra-error').style.display = 'none';
    document.getElementById('modal-reasignar').classList.add('open');
  };

  window.raSelOpt = function(label, val) {
    document.querySelectorAll('.rec-radio-opt').forEach(function(o) { o.classList.remove('sel'); });
    label.classList.add('sel');
    label.querySelector('input').checked = true;
    alcanceActual = val;
  };

  window.raUpdateAv = function(sel) {
    // Podría actualizar un avatar preview si quisieras
  };

  window.confirmarReasignar = function() {
    var nuevoEncId = document.getElementById('ra-nuevo-enc').value;
    if (!nuevoEncId) {
      document.getElementById('ra-error').style.display = 'flex';
      document.getElementById('ra-error-msg').textContent = 'Selecciona un encargado.';
      return;
    }
    var btn = document.getElementById('btn-confirmar-ra');
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Guardando...';

    fetch(BASE + '/app/controllers/RecurrentesController.php?action=ajax_reasignar', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'instancia_id=' + instanciaId
          + '&encargado_id=' + nuevoEncId
          + '&alcance=' + alcanceActual
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
      if (data.ok) {
        cerrarModal('modal-reasignar');
        window.location.reload();
      } else {
        document.getElementById('ra-error').style.display = 'flex';
        document.getElementById('ra-error-msg').textContent = data.msg || 'Error al reasignar';
        btn.disabled = false;
        btn.innerHTML = '<i class="fa fa-check"></i> Aplicar cambio';
      }
    })
    .catch(function() {
      document.getElementById('ra-error').style.display = 'flex';
      document.getElementById('ra-error-msg').textContent = 'Error de red. Intenta de nuevo.';
      btn.disabled = false;
      btn.innerHTML = '<i class="fa fa-check"></i> Aplicar cambio';
    });
  };

  /* ── Toggle subtarea ────────────────────────────────────── */
  window.toggleSub = function(subtareaId, btn) {
    btn.disabled = true;

    fetch(BASE + '/app/controllers/RecurrentesController.php?action=ajax_toggle_sub', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'subtarea_id=' + subtareaId
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
      if (!data.ok) { btn.disabled = false; return; }

      var done   = data.estado === 'completada';
      var row    = document.getElementById('sub-row-' + subtareaId);
      var icon   = document.getElementById('sub-icon-' + subtareaId);

      if (row) {
        row.style.background   = done ? 'var(--green-bg)'  : 'var(--bg-card)';
        row.style.borderColor  = done ? '#6ee7b7' : 'var(--border)';
        // Tachado del nombre
        var nombre = row.querySelector('span[style*="flex:1"]');
        if (nombre) {
          nombre.style.textDecoration = done ? 'line-through' : '';
          nombre.style.color = done ? 'var(--text-muted)' : 'var(--text-primary)';
        }
      }
      if (icon) {
        icon.className = 'fa ' + (done ? 'fa-check-circle' : 'fa-circle');
        icon.style.color = done ? 'var(--green)' : 'var(--border)';
      }

      btn.title    = done ? 'Marcar pendiente' : 'Marcar completada';
      btn.disabled = false;
    })
    .catch(function() { btn.disabled = false; });
  };

  /* ── Crear subtarea recurrente ──────────────────────────── */
  window.crearSub = function(btn) {
    var nombre = document.getElementById('nueva-sub-nombre').value.trim();
    var encId  = document.getElementById('nueva-sub-enc').value;
    var errBox = document.getElementById('crear-sub-error');
    errBox.style.display = 'none';

    if (!nombre) {
      errBox.style.display = 'flex';
      document.getElementById('crear-sub-error-msg').textContent = 'Escribe el nombre de la subtarea.';
      return;
    }

    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i>';

    fetch(BASE + '/app/controllers/RecurrentesController.php?action=ajax_sub_crear', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'instancia_id=' + instanciaId
          + '&nombre=' + encodeURIComponent(nombre)
          + '&encargado_id=' + encId
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
      if (data.ok) {
        window.location.reload();
      } else {
        errBox.style.display = 'flex';
        document.getElementById('crear-sub-error-msg').textContent = data.msg || 'Error al crear';
        btn.disabled = false;
        btn.innerHTML = '<i class="fa fa-plus"></i> Agregar';
      }
    })
    .catch(function() {
      errBox.style.display = 'flex';
      document.getElementById('crear-sub-error-msg').textContent = 'Error de red. Intenta de nuevo.';
      btn.disabled = false;
      btn.innerHTML = '<i class="fa fa-plus"></i> Agregar';
    });
  };

  /* ── Eliminar subtarea recurrente (permanente, con modal) ── */
  var delSubId = 0;

  window.eliminarSub = function(subId, nombre) {
    delSubId = subId;
    document.getElementById('del-sub-nombre').textContent = nombre;
    var btn = document.getElementById('btn-confirmar-del-sub');
    btn.disabled = false;
    btn.innerHTML = '<i class="fa fa-trash"></i> Eliminar definitivamente';
    document.getElementById('modal-del-sub').classList.add('open');
  };

  window.confirmarEliminarSub = function() {
    if (delSubId <= 0) return;
    var btn = document.getElementById('btn-confirmar-del-sub');
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Eliminando...';

    fetch(BASE + '/app/controllers/RecurrentesController.php?action=ajax_sub_eliminar', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'subtarea_id=' + delSubId
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
      if (data.ok) { window.location.reload(); }
      else {
        alert(data.msg || 'Error al eliminar');
        btn.disabled = false;
        btn.innerHTML = '<i class="fa fa-trash"></i> Eliminar definitivamente';
      }
    })
    .catch(function() {
      alert('Error de red. Intenta de nuevo.');
      btn.disabled = false;
      btn.innerHTML = '<i class="fa fa-trash"></i> Eliminar definitivamente';
    });
  };

  /* ── Reasignar encargado de subtarea recurrente ─────────── */
  window.reasignarSub = function(subId, sel) {
    sel.disabled = true;
    fetch(BASE + '/app/controllers/RecurrentesController.php?action=ajax_sub_reasignar', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'subtarea_id=' + subId + '&encargado_id=' + sel.value
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
      if (data.ok) { window.location.reload(); }
      else { alert(data.msg || 'Error al reasignar'); sel.disabled = false; }
    })
    .catch(function() { alert('Error de red. Intenta de nuevo.'); sel.disabled = false; });
  };

  /* ── Activar / desactivar subtarea recurrente ───────────── */
  window.toggleActivoSub = function(subId, btn) {
    btn.disabled = true;
    fetch(BASE + '/app/controllers/RecurrentesController.php?action=ajax_sub_activo', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'subtarea_id=' + subId
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
      if (data.ok) { window.location.reload(); }
      else { alert(data.msg || 'Error'); btn.disabled = false; }
    })
    .catch(function() { alert('Error de red. Intenta de nuevo.'); btn.disabled = false; });
  };

  /* ── Eliminar tarea recurrente COMPLETA desde el detalle ── */
  window.eliminarDesdeDetalle = function(recurrenteId, nombre) {
    if (!confirm(
      '¿Eliminar por completo la tarea recurrente "' + nombre + '"?\n\n' +
      'Esto borra la plantilla y TODOS sus ciclos (el actual y el historial), ' +
      'incluyendo sus tareas en el tablero principal. No se generarán más ciclos.\n\n' +
      'Esta acción no se puede deshacer.'
    )) return;
    fetch(BASE + '/app/controllers/RecurrentesController.php?action=ajax_eliminar_plantilla', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'recurrente_id=' + recurrenteId
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
      if (data.ok) {
        window.location.href = BASE + '/app/controllers/RecurrentesController.php?action=list';
      } else {
        alert(data.msg || 'Error al eliminar');
      }
    })
    .catch(function() { alert('Error de red. Intenta de nuevo.'); });
  };

})();
</script>
