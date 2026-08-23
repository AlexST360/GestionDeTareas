<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['usuario_data'])) {
    header('Location: /SystemFntsBro/views/login.php'); exit;
}

$BASE   = defined('BASE_URL') ? BASE_URL : '/SystemFntsBro';
$rol_id = (int)($_SESSION['rol_id'] ?? 0);

$etiquetaFrecuencia = [
    'diaria'      => 'Diaria',
    'semanal'     => 'Semanal',
    'quincenal'   => 'Quincenal',
    'mensual'     => 'Mensual',
    'trimestral'  => 'Trimestral',
    'semestral'   => 'Semestral',
    'anual'       => 'Anual',
];

function rec_sem_class(string $sem): string {
    return match($sem) {
        'vencida'    => 'sr-red',
        'por_vencer' => 'sr-orange',
        'cerrada'    => 'sr-cerrada',
        default      => 'sr-green',
    };
}
function rec_sem_label(string $sem): string {
    return match($sem) {
        'vencida'    => '<i class="fa fa-clock"></i> Vencida',
        'por_vencer' => '<i class="fa fa-triangle-exclamation"></i> Por vencer',
        'cerrada'    => '<i class="fa fa-check-circle"></i> Terminada',
        default      => '<i class="fa fa-check-circle"></i> A tiempo',
    };
}
function rec_sem_css(string $sem): string {
    return match($sem) {
        'vencida'    => 's-vencida',
        'por_vencer' => 's-por_vencer',
        'cerrada'    => 's-cerrada',
        default      => 's-a_tiempo',
    };
}
function rec_fc_class(string $freq): string {
    return 'fc-' . $freq;
}

// Formato de fecha legible
function rec_fmt(string $fecha): string {
    return date('d/m/Y', strtotime($fecha));
}
?>
<link rel="stylesheet" href="<?= $BASE ?>/assets/css/recurrentes.css?v=16">

<div class="page-wrap">

  <div class="page-header">
    <div>
      <h1 class="page-title"><i class="fa fa-rotate"></i> Tareas Recurrentes</h1>
      <p class="page-subtitle">Ciclos activos agrupados por proyecto</p>
    </div>
    <?php if (in_array($rol_id, [1, 2], true)): ?>
      <div class="page-actions">
        <a href="<?= $BASE ?>/app/controllers/RecurrentesController.php?action=paquetes" class="btn btn-outline">
          <i class="fa fa-box-archive"></i> Paquetes
        </a>
        <a href="<?= $BASE ?>/app/controllers/RecurrentesController.php?action=create" class="btn btn-primary">
          <i class="fa fa-plus"></i> Nueva tarea recurrente
        </a>
      </div>
    <?php endif; ?>
  </div>

  <!-- ── FILTROS ────────────────────────────────────────────── -->
  <form method="GET"
        action="<?= $BASE ?>/app/controllers/RecurrentesController.php"
        class="filter-form">
    <input type="hidden" name="action" value="list">

    <select name="frecuencia" onchange="this.form.submit()" title="Frecuencia">
      <option value="">Frecuencia</option>
      <?php foreach ($etiquetaFrecuencia as $val => $lbl): ?>
        <option value="<?= $val ?>" <?= ($filtros['frecuencia'] === $val) ? 'selected' : '' ?>>
          <?= $lbl ?>
        </option>
      <?php endforeach; ?>
    </select>

    <?php if ($rol_id <= 2): ?>
      <select name="encargado_id" onchange="this.form.submit()" title="Encargado">
        <option value="">Encargado</option>
        <?php foreach ($usuarios as $u): ?>
          <option value="<?= (int)$u['id'] ?>"
            <?= ($filtros['encargado_id'] === (int)$u['id']) ? 'selected' : '' ?>>
            <?= htmlspecialchars($u['nombre'], ENT_QUOTES, 'UTF-8') ?>
          </option>
        <?php endforeach; ?>
      </select>
    <?php endif; ?>

    <select name="semaforo" onchange="this.form.submit()" title="Semáforo">
      <option value="">Semáforo</option>
      <option value="vencida"    <?= ($filtros['semaforo'] === 'vencida')    ? 'selected' : '' ?>>Vencidas</option>
      <option value="por_vencer" <?= ($filtros['semaforo'] === 'por_vencer') ? 'selected' : '' ?>>Por vencer</option>
      <option value="a_tiempo"   <?= ($filtros['semaforo'] === 'a_tiempo')   ? 'selected' : '' ?>>A tiempo</option>
    </select>

    <input type="text" name="q" placeholder="Buscar tarea..."
           value="<?= htmlspecialchars($filtros['q'], ENT_QUOTES, 'UTF-8') ?>">
    <button type="submit"><i class="fa fa-magnifying-glass"></i></button>

    <?php
      $hayFiltros = !empty($filtros['frecuencia']) || !empty($filtros['encargado_id'])
                 || !empty($filtros['semaforo'])   || !empty($filtros['q']);
    ?>
    <?php if ($hayFiltros): ?>
      <a href="<?= $BASE ?>/app/controllers/RecurrentesController.php?action=list"
         class="btn btn-outline btn-sm" style="white-space:nowrap;">Limpiar</a>
    <?php endif; ?>
  </form>

  <!-- ── PROYECTOS ──────────────────────────────────────────── -->
  <?php if (empty($proyectos)): ?>
    <div class="rec-empty">
      <i class="fa fa-rotate"></i>
      <p>No hay instancias activas<?= $hayFiltros ? ' con estos filtros' : '' ?>.</p>
    </div>
  <?php else: ?>

    <div id="rec-proyectos">
    <?php foreach ($proyectos as $proy): ?>

      <?php
        $pid          = (int)$proy['proyecto_id'];
        $cntVencidas  = (int)$proy['cnt_vencidas'];
        $cntPorVencer = (int)$proy['cnt_por_vencer'];
        $cntATiempo   = (int)$proy['cnt_a_tiempo'];
        $totalInst    = count($proy['instancias']);

        // Color consistente por proyecto (misma técnica que los avatares)
        $pPaleta = ['var(--accent-navy)', 'var(--accent)', 'var(--purple)', 'var(--orange)', 'var(--blue)'];
        $pColor  = $pPaleta[$pid % count($pPaleta)];
      ?>

      <div class="rec-proyecto-bloque" id="rp-<?= $pid ?>"
           style="border-left:4px solid <?= $pColor ?>;">

        <!-- Cabecera del proyecto (toggle) -->
        <div class="rec-proyecto-hd" onclick="recToggleP('rp-<?= $pid ?>')">
          <div class="rec-phd-left">
            <span style="width:32px;height:32px;border-radius:8px;background:<?= $pColor ?>;
                         display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;">
              <i class="fa fa-folder" style="font-size:14px;color:#fff;"></i>
            </span>
            <div>
              <div class="rec-phd-nombre">
                <?= htmlspecialchars($proy['proyecto_nombre'], ENT_QUOTES, 'UTF-8') ?>
              </div>
              <div class="rec-phd-meta">
                <?= $totalInst ?> instancia<?= $totalInst !== 1 ? 's' : '' ?> activa<?= $totalInst !== 1 ? 's' : '' ?>
              </div>
            </div>
          </div>
          <div class="rec-phd-right">
            <?php if ($cntVencidas > 0): ?>
              <span class="rec-cnt-badge b-red">
                <i class="fa fa-circle" style="font-size:7px;"></i>
                <?= $cntVencidas ?> vencida<?= $cntVencidas > 1 ? 's' : '' ?>
              </span>
            <?php endif; ?>
            <?php if ($cntPorVencer > 0): ?>
              <span class="rec-cnt-badge b-orange">
                <i class="fa fa-circle" style="font-size:7px;"></i>
                <?= $cntPorVencer ?> por vencer
              </span>
            <?php endif; ?>
            <?php if ($cntATiempo > 0): ?>
              <span class="rec-cnt-badge b-green">
                <i class="fa fa-circle" style="font-size:7px;"></i>
                <?= $cntATiempo ?> a tiempo
              </span>
            <?php endif; ?>
            <?php $cntCerradas = (int)($proy['cnt_cerradas'] ?? 0); if ($cntCerradas > 0): ?>
              <span class="rec-cnt-badge b-gray">
                <i class="fa fa-check" style="font-size:8px;"></i>
                <?= $cntCerradas ?> terminada<?= $cntCerradas > 1 ? 's' : '' ?>
              </span>
            <?php endif; ?>
            <i class="fa fa-chevron-right rec-phd-chevron"></i>
          </div>
        </div>

        <!-- Cuerpo: tabla de instancias -->
        <div class="rec-proyecto-body">
          <!-- Encabezado columnas -->
          <div class="rec-t-head">
            <div></div>
            <div>Tarea</div>
            <div>Frec.</div>
            <div>Grupo</div>
            <div>Encargado</div>
            <div>Instancia actual</div>
            <div>Próxima</div>
            <div></div>
          </div>

          <?php foreach ($proy['instancias'] as $inst): ?>
            <?php
              $iid      = (int)$inst['instancia_id'];
              $sem      = $inst['semaforo'];
              $semClass = rec_sem_class($sem);
              $semLabel = rec_sem_label($sem);
              $semCss   = rec_sem_css($sem);
              $freq     = $inst['frecuencia'];
              $fcClass  = rec_fc_class($freq);
              $etFreq   = $etiquetaFrecuencia[$freq] ?? ucfirst($freq);
              $total    = (int)$inst['total_sub'];
              $hecho    = (int)$inst['completadas_sub'];
              $encNom   = htmlspecialchars($inst['encargado_nombre'] ?? '—', ENT_QUOTES, 'UTF-8');
              $inicial  = mb_strtoupper(mb_substr($inst['encargado_nombre'] ?? '?', 0, 2));

              // Color avatar encargado (consistente por ID)
              $colores = ['var(--accent-navy)', 'var(--accent)', 'var(--purple)', 'var(--orange)', 'var(--blue)'];
              $avColor = $colores[($inst['encargado_id'] ?? 0) % count($colores)];

              // Fecha próxima — proyectada con la duración real del ciclo
              $durCiclo   = max(1, (int)($inst['duracion_dias'] ?? 30));
              $fTermino   = new DateTime($inst['fecha_termino']);
              $proxInicio = (clone $fTermino)->modify('+1 day');
              $proxFin    = (clone $proxInicio)->modify('+' . ($durCiclo - 1) . ' days');
            ?>
            <div class="rec-t-row <?= $semClass ?>" id="row-<?= $iid ?>"
                 data-freq="<?= htmlspecialchars($freq) ?>"
                 data-enc="<?= htmlspecialchars($encNom) ?>"
                 data-sem="<?= $sem ?>"
                 data-name="<?= htmlspecialchars(mb_strtolower($inst['tarea_nombre']), ENT_QUOTES, 'UTF-8') ?>">

              <div class="rec-t-row-main" onclick="recToggle('row-<?= $iid ?>')">

                <!-- Chevron -->
                <div class="rec-chevron"><i class="fa fa-chevron-right"></i></div>

                <!-- Nombre + ID -->
                <div>
                  <div class="rec-nombre">
                    <?= htmlspecialchars($inst['tarea_nombre'], ENT_QUOTES, 'UTF-8') ?>
                  </div>
                  <div class="rec-id-chip">
                    #<?= $inst['recurrente_id'] ?>
                    <?php if ($inst['generada_auto']): ?>
                      &nbsp;·&nbsp; <i class="fa fa-wand-magic-sparkles" style="font-size:9px;color:var(--accent-dark);"></i>
                    <?php endif; ?>
                  </div>
                </div>

                <!-- Frecuencia -->
                <div>
                  <span class="rec-freq-chip <?= $fcClass ?>">
                    <i class="fa fa-rotate" style="font-size:9px;"></i>
                    <?= $etFreq ?>
                  </span>
                </div>

                <!-- Grupo -->
                <div>
                  <?php if (!empty($inst['grupo_nombre'])): ?>
                    <span class="rec-grupo-chip" title="<?= htmlspecialchars($inst['grupo_nombre'], ENT_QUOTES, 'UTF-8') ?>">
                      <?= htmlspecialchars($inst['grupo_nombre'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                  <?php else: ?>
                    <span class="rec-grupo-chip" style="color:var(--text-muted);">—</span>
                  <?php endif; ?>
                </div>

                <!-- Encargado -->
                <div class="rec-enc-cell">
                  <span class="rec-av" style="background:<?= $avColor ?>;"><?= $inicial ?></span>
                  <span class="rec-enc-name"><?= $encNom ?></span>
                </div>

                <!-- Instancia actual -->
                <div class="rec-inst-cell">
                  <div class="rec-inst-dates" style="<?= $sem === 'vencida' ? 'color:var(--red);' : '' ?>">
                    <?= rec_fmt($inst['fecha_inicio']) ?> &rarr; <?= rec_fmt($inst['fecha_termino']) ?>
                  </div>
                  <div class="rec-inst-estado <?= $semCss ?>">
                    <?= $semLabel ?> &nbsp;·&nbsp; <?= $hecho ?>/<?= $total ?>
                  </div>
                </div>

                <!-- Próxima -->
                <div class="rec-inst-cell">
                  <?php if ($sem === 'cerrada'): ?>
                    <div class="rec-inst-dates" style="color:var(--accent-dark);">
                      <?= $proxInicio->format('d/m/Y') ?> &rarr; <?= $proxFin->format('d/m/Y') ?>
                    </div>
                    <div style="font-size:10.5px;font-weight:600;color:var(--accent-dark);margin-top:3px;">
                      <i class="fa fa-wand-magic-sparkles" style="font-size:9px;"></i>
                      Se genera el <?= $proxInicio->format('d/m/Y') ?>
                    </div>
                  <?php else: ?>
                    <div class="rec-inst-dates" style="color:var(--text-muted);">
                      <?= $proxInicio->format('d/m/Y') ?> &rarr; <?= $proxFin->format('d/m/Y') ?>
                    </div>
                  <?php endif; ?>
                </div>

                <!-- Acciones -->
                <div class="rec-actions" onclick="event.stopPropagation()">
                  <div class="rec-act-wrap" id="act-wrap-<?= $iid ?>">
                    <a href="<?= $BASE ?>/app/controllers/RecurrentesController.php?action=detalle&id=<?= $iid ?>"
                       class="btn-accion ver" title="Ver detalle">
                      <i class="fa fa-eye"></i>
                    </a>
                    <?php if ($rol_id <= 2): ?>
                      <button class="btn-accion del"
                              title="Eliminar tarea recurrente (todos los ciclos)"
                              onclick="eliminarPlantilla(<?= (int)$inst['recurrente_id'] ?>, '<?= htmlspecialchars(addslashes($inst['tarea_nombre']), ENT_QUOTES, 'UTF-8') ?>', this)">
                        <i class="fa fa-trash"></i>
                      </button>
                    <?php endif; ?>
                  </div>
                </div>

              </div><!-- /rec-t-row-main -->

              <!-- Panel expandido: subtareas del ciclo -->
              <div class="rec-expand-panel" id="exp-<?= $iid ?>">
                <?php if ($sem === 'vencida'): ?>
                  <div class="rec-alert warn" style="margin-bottom:12px;">
                    <i class="fa fa-clock" style="flex-shrink:0;"></i>
                    Este ciclo venció el <strong><?= rec_fmt($inst['fecha_termino']) ?></strong> y aún no se ha cerrado.
                    <a href="<?= $BASE ?>/app/controllers/RecurrentesController.php?action=detalle&id=<?= $iid ?>"
                       style="margin-left:8px;font-weight:700;color:var(--red);text-decoration:underline;">
                      Ver detalle
                    </a>
                  </div>
                <?php endif; ?>

                <div class="rec-sub-section-title">
                  Subtareas · <?= $hecho ?>/<?= $total ?> completadas
                </div>

                <?php
                  // Cargar subtareas vía AJAX inline al expandir (las precargamos en PHP)
                  // Por performance, mostramos solo el resumen aquí
                  // El detalle completo está en la vista detalle.php
                ?>
                <div id="subs-<?= $iid ?>" class="rec-sub-list">
                  <div style="font-size:12px;color:var(--text-muted);padding:6px 0;">
                    <i class="fa fa-spinner fa-spin" style="margin-right:4px;"></i>
                    Cargando subtareas...
                  </div>
                </div>

              </div><!-- /rec-expand-panel -->

            </div><!-- /rec-t-row -->
          <?php endforeach; ?>
        </div><!-- /rec-proyecto-body -->

      </div><!-- /rec-proyecto-bloque -->
    <?php endforeach; ?>
    </div><!-- /rec-proyectos -->

  <?php endif; ?>
</div><!-- /page-wrap -->

<script>
(function(){
  var BASE = '<?= $BASE ?>';

  /* ── Toggle proyecto ────────────────────────────────── */
  window.recToggleP = function(id) {
    var bloque = document.getElementById(id);
    if (!bloque) return;
    var hd   = bloque.querySelector('.rec-proyecto-hd');
    var body = bloque.querySelector('.rec-proyecto-body');
    hd.classList.toggle('collapsed');
    body.classList.toggle('collapsed');
  };

  /* ── Toggle fila instancia (expande + carga subs) ─── */
  window.recToggle = function(rowId) {
    var row = document.getElementById(rowId);
    if (!row) return;
    var isExpanded = row.classList.contains('expanded');

    // Cerrar todos los abiertos del mismo proyecto
    var bloque = row.closest('.rec-proyecto-bloque');
    if (bloque) {
      bloque.querySelectorAll('.rec-t-row.expanded').forEach(function(r) {
        if (r !== row) r.classList.remove('expanded');
      });
    }

    row.classList.toggle('expanded', !isExpanded);

    if (!isExpanded) {
      // Cargar subtareas si aún no se cargaron
      var iid  = rowId.replace('row-', '');
      var cont = document.getElementById('subs-' + iid);
      if (cont && cont.innerHTML.indexOf('fa-spinner') !== -1) {
        cargarSubs(iid, cont);
      }
    }
  };

  /* ── Carga AJAX de subtareas del expand ─────────────── */
  function cargarSubs(instanciaId, contenedor) {
    fetch(BASE + '/app/controllers/RecurrentesController.php?action=ajax_subs&id=' + instanciaId)
      .then(function(r){ return r.json(); })
      .then(function(subs) {
        if (!subs.length) {
          contenedor.innerHTML = '<div style="font-size:12px;color:var(--text-muted);">Sin subtareas registradas.</div>';
          return;
        }
        var colores = ['var(--accent-navy)', 'var(--accent)', 'var(--purple)', 'var(--orange)', 'var(--blue)'];
        contenedor.innerHTML = subs.map(function(s) {
          var done   = s.estado === 'completada';
          var desact = s.estado === 'desactivada';
          var icon = done
            ? '<i class="fa fa-check-circle" style="color:var(--green);font-size:16px;flex-shrink:0;"></i>'
            : (desact
              ? '<i class="fa fa-ban" style="color:var(--text-muted);font-size:14px;flex-shrink:0;"></i>'
              : '<i class="fa fa-circle" style="color:var(--text-muted);font-size:12px;flex-shrink:0;"></i>');

          // Nombre (tachado si terminó o está desactivada)
          var nameStyle = (done || desact) ? 'text-decoration:line-through;color:var(--text-muted);' : '';

          // Fecha término (del tablero)
          var fecha = s.fecha_termino
            ? '<span style="display:inline-flex;align-items:center;gap:4px;font-size:11px;'
              + 'font-family:\'DM Mono\',monospace;font-weight:500;white-space:nowrap;'
              + 'color:' + (done ? 'var(--green)' : 'var(--text-secondary)') + ';">'
              + '<i class="fa fa-calendar-check" style="font-size:9px;color:var(--text-muted);"></i>'
              + s.fecha_termino + '</span>'
            : '';

          // Encargado con avatar
          var ini = (s.encargado_nombre || '?').substring(0, 2).toUpperCase();
          var col = colores[(s.encargado_id || 0) % colores.length];
          var enc = '<span style="display:inline-flex;align-items:center;gap:6px;flex-shrink:0;">'
            + '<span style="width:20px;height:20px;border-radius:50%;background:' + col + ';'
            + 'display:inline-flex;align-items:center;justify-content:center;color:#fff;'
            + 'font-size:8px;font-weight:700;line-height:1;">' + escHtml(ini) + '</span>'
            + '<span style="font-size:12px;color:var(--text-secondary);white-space:nowrap;">'
            + escHtml(s.encargado_nombre || '—') + '</span>'
            + '</span>';

          var badgeOff = desact
            ? '<span style="font-size:9.5px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;'
              + 'background:var(--orange-bg);color:#92400e;border:1px solid #fcd34d;'
              + 'border-radius:20px;padding:2px 8px;white-space:nowrap;">Desactivada</span>'
            : '';

          return '<div class="rec-sub-item ' + (done ? 'done' : 'pend') + '"'
            + (desact ? ' style="border-style:dashed;background:var(--bg-base);"' : '') + '>'
            + icon
            + '<span class="rec-sub-name" style="' + nameStyle + '">' + escHtml(s.nombre) + '</span>'
            + badgeOff
            + fecha
            + enc
            + '</div>';
        }).join('');
      })
      .catch(function() {
        contenedor.innerHTML = '<div style="font-size:12px;color:var(--red);">Error al cargar.</div>';
      });
  }

  function escHtml(str) {
    var d = document.createElement('div');
    d.textContent = str;
    return d.innerHTML;
  }

  /* ── Eliminar tarea recurrente COMPLETA (plantilla + todos sus ciclos) ── */
  window.eliminarPlantilla = function(recurrenteId, nombre, btn) {
    if (!confirm(
      '¿Eliminar por completo la tarea recurrente "' + nombre + '"?\n\n' +
      'Esto borra la plantilla y TODOS sus ciclos (el actual y el historial), ' +
      'incluyendo sus tareas en el tablero principal. No se generarán más ciclos.\n\n' +
      'Esta acción no se puede deshacer.'
    )) return;

    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i>';

    fetch(BASE + '/app/controllers/RecurrentesController.php?action=ajax_eliminar_plantilla', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'recurrente_id=' + recurrenteId
    })
    .then(function(r){ return r.json(); })
    .then(function(data) {
      if (data.ok) {
        // La tarea recurrente puede tener varias filas visibles (una por ciclo) —
        // se quitan todas, ya que la plantilla completa dejó de existir.
        document.querySelectorAll('.rec-t-row').forEach(function(row) {
          var idChip = row.querySelector('.rec-id-chip');
          if (idChip && idChip.textContent.indexOf('#' + recurrenteId) !== -1) {
            row.style.transition = 'opacity .3s, max-height .3s';
            row.style.opacity = '0';
            row.style.overflow = 'hidden';
            setTimeout(function(){ row.remove(); }, 320);
          }
        });
      } else {
        alert(data.msg || 'Error al eliminar');
        btn.disabled = false;
        btn.innerHTML = '<i class="fa fa-trash"></i>';
      }
    })
    .catch(function() {
      alert('Error de red. Intenta de nuevo.');
      btn.disabled = false;
      btn.innerHTML = '<i class="fa fa-trash"></i>';
    });
  };

})();
</script>
