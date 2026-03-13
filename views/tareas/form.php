<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario'])) {
    header('Location: /SystemFntsBro/views/login.php');
    exit;
}

include __DIR__ . '/../layouts/header.php';

$editing = !empty($tarea['id']);
$action  = $editing ? 'update' : 'store';

$rol_id  = (int)($_SESSION['rol_id'] ?? 0);
$uid     = (int)($_SESSION['usuario_id'] ?? 0);
?>

<div class="page-wrap">

<div class="page-header">
  <div>
    <h1 class="page-title">
      <i class="fa fa-<?= $editing ? 'pen-to-square' : 'plus-circle' ?>"></i>
      <?= $editing ? 'Editar tarea' : 'Nueva tarea' ?>
    </h1>
    <p class="page-subtitle"><?= $editing ? 'Modifica los campos de la tarea seleccionada' : 'Completa los datos para crear una nueva tarea' ?></p>
  </div>
  <div class="page-actions">
    <a href="/SystemFntsBro/app/controllers/TareasController.php?action=list" class="btn btn-secondary">
      <i class="fa fa-arrow-left"></i> Volver
    </a>
  </div>
</div>

<section class="tasks-form">

  <div class="form-card">
    <form method="POST" action="/SystemFntsBro/app/controllers/TareasController.php?action=<?= $action ?>">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">

      <?php if ($editing): ?>
        <input type="hidden" name="id" value="<?= (int)$tarea['id'] ?>">
      <?php endif; ?>

      <div class="form-grid">

        <!-- PROYECTO (NORMALIZADO: ENVÍA ID) -->
        <div class="form-group">
          <label>Proyecto</label>
          <select name="proyecto_id" required>
            <option value="">— Seleccionar proyecto —</option>

            <?php if (!empty($proyectos) && $proyectos instanceof mysqli_result): ?>
              <?php while ($p = $proyectos->fetch_assoc()): ?>
                <option value="<?= (int)$p['id'] ?>"
                  <?= ((int)($tarea['proyecto_id'] ?? 0) === (int)$p['id']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($p['nombre'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                </option>
              <?php endwhile; ?>
            <?php endif; ?>
          </select>
        </div>

        <!-- DESCRIPCIÓN -->
        <div class="form-group">
          <label>Descripción</label>
          <textarea name="descripcion" rows="4"><?= htmlspecialchars($tarea['descripcion'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>

        <!-- GRUPO (NORMALIZADO: ENVÍA ID) -->
        <div class="form-group">
          <label>Grupo</label>
          <select name="grupo_id">
            <option value="">— Seleccionar grupo —</option>

            <?php if (!empty($grupos) && $grupos instanceof mysqli_result): ?>
              <?php while ($g = $grupos->fetch_assoc()): ?>
                <option value="<?= (int)$g['id'] ?>"
                  <?= ((int)($tarea['grupo_id'] ?? 0) === (int)$g['id']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($g['nombre'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                </option>
              <?php endwhile; ?>
            <?php endif; ?>
          </select>
        </div>

        <!-- ASIGNADO + PARTICIPANTES -->
        <?php if ($rol_id === 1 || $rol_id === 2): ?>

        <div class="form-group">
          <label>Asignado a</label>
          <select name="asignado_a" required>
            <option value="">— Seleccionar usuario —</option>
            <?php foreach ($usuarios_asignables as $u): ?>
              <option value="<?= (int)$u['id'] ?>"
                <?= ((int)($tarea['asignado_a'] ?? 0) === (int)$u['id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($u['nombre'] ?? '', ENT_QUOTES, 'UTF-8') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <?php
          $selNames = [];
          if (!empty($participantes_actuales) && is_array($participantes_actuales)) {
            foreach ($usuarios_asignables as $u) {
              if (in_array((int)$u['id'], $participantes_actuales, true)) {
                $selNames[] = $u['nombre'];
              }
            }
          }
        ?>

        <div class="form-group">
          <label>Participantes</label>

          <!-- Select oculto — envía los valores al servidor -->
          <select name="participantes[]" multiple id="participantes-select" style="display:none;">
            <?php foreach ($usuarios_asignables as $u): ?>
              <option value="<?= (int)$u['id'] ?>"
                <?= (!empty($participantes_actuales) && in_array((int)$u['id'], $participantes_actuales, true)) ? 'selected' : '' ?>>
                <?= htmlspecialchars($u['nombre'] ?? '', ENT_QUOTES, 'UTF-8') ?>
              </option>
            <?php endforeach; ?>
          </select>

          <!-- Pills clickeables -->
          <div class="participantes-pills" id="participantes-pills">
            <?php foreach ($usuarios_asignables as $u):
              $seleccionado = (!empty($participantes_actuales) && in_array((int)$u['id'], $participantes_actuales, true));
            ?>
              <button type="button"
                      class="pill-user<?= $seleccionado ? ' activo' : '' ?>"
                      data-uid="<?= (int)$u['id'] ?>">
                <i class="fa fa-check pill-check"></i>
                <?= htmlspecialchars($u['nombre'] ?? '', ENT_QUOTES, 'UTF-8') ?>
              </button>
            <?php endforeach; ?>
          </div>

          <small class="participantes-resumen">
            <b>Seleccionados:</b> <span id="participantes-texto"><?= !empty($selNames) ? htmlspecialchars(implode(', ', $selNames), ENT_QUOTES, 'UTF-8') : 'ninguno' ?></span>
          </small>
        </div>

        <?php endif; ?>

        <!-- FECHAS -->
        <div class="form-group">
          <label>Fecha inicio</label>
          <input type="date" name="fecha_inicio" value="<?= htmlspecialchars($tarea['fecha_inicio'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="form-group">
          <label>Fecha término</label>
          <input type="date" name="fecha_termino" value="<?= htmlspecialchars($tarea['fecha_termino'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <!-- ESTADO -->
        <div class="form-group">
          <label>Estado</label>
          <select name="estado">
            <?php foreach(['Asignado','En curso','Listo','Terminado'] as $estado): ?>
              <option value="<?= $estado ?>"
                <?= ($tarea['estado'] ?? '') === $estado ? 'selected' : '' ?>>
                <?= $estado ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <!-- PRIORIDAD -->
        <div class="form-group">
          <label>Prioridad</label>
          <select name="prioridad">
            <?php foreach(['Normal','Importante','Alta'] as $prioridad): ?>
              <option value="<?= $prioridad ?>"
                <?= ($tarea['prioridad'] ?? '') === $prioridad ? 'selected' : '' ?>>
                <?= $prioridad ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

      </div>

      <div class="form-actions">
        <button class="btn btn-primary" type="submit">
          <?= $editing ? 'Actualizar' : 'Crear' ?>
        </button>

        <a class="btn btn-secondary"
           href="/SystemFntsBro/app/controllers/TareasController.php?action=list">
          Cancelar
        </a>
      </div>

    </form>
  </div>
</section>

<?php if ($editing): ?>
  <?php
    // Subtareas
    $subs  = subtareas_listar_por_tarea($conn, (int)$tarea['id']);
    $st    = subtareas_stats($conn, (int)$tarea['id']);
    $total = (int)($st['total'] ?? 0);
    $done  = (int)($st['terminadas'] ?? 0);
    $porc  = ($total > 0) ? (int)round(($done / $total) * 100) : 0;

    // Adjuntos / Comentarios (si tu controller los carga en edit, se usan)
    $adjuntos    = $adjuntos ?? null;
    $comentarios = $comentarios ?? null;

    $adjCount  = ($adjuntos instanceof mysqli_result) ? (int)$adjuntos->num_rows : 0;
    $comCount  = ($comentarios instanceof mysqli_result) ? (int)$comentarios->num_rows : 0;

    // Key por tarea para recordar tab
    $tabKey = 'fb_task_tab_' . (int)$tarea['id'];
  ?>

  <section class="asana-wrap" style="margin-top:16px;">

    <!-- TABS -->
    <div class="asana-tabs" data-tabkey="<?= htmlspecialchars($tabKey, ENT_QUOTES, 'UTF-8') ?>">
      <button type="button" class="asana-tab-btn active" data-tab="tab-subtareas">
        Subtareas <span class="asana-tab-pill"><?= $done ?>/<?= $total ?></span>
      </button>

      <button type="button" class="asana-tab-btn" data-tab="tab-adjuntos">
        Adjuntos <span class="asana-tab-pill"><?= $adjCount ?></span>
      </button>

      <button type="button" class="asana-tab-btn" data-tab="tab-comentarios">
        Comentarios <span class="asana-tab-pill"><?= $comCount ?></span>
      </button>
    </div>

    <!-- PANEL: SUBTAREAS -->
    <div id="tab-subtareas" class="asana-tab-panel active">
      <div class="asana-block">
        <h3>Subtareas</h3>

        <?php if ($total > 0): ?>
          <div class="muted" style="margin-bottom:10px;">
            Progreso: <strong><?= $porc ?>%</strong>
          </div>
          <div style="height:10px;background:rgba(255,255,255,.06);border-radius:999px;overflow:hidden;margin-bottom:14px;">
            <div style="height:10px;width:<?= $porc ?>%;background:#22c55e;"></div>
          </div>
        <?php else: ?>
          <div class="muted" style="margin-bottom:14px;">Aún no hay subtareas.</div>
        <?php endif; ?>

        <form method="POST"
              action="/SystemFntsBro/app/controllers/TareasController.php?action=subtask_create"
              class="subtask-add">

          <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
          <input type="hidden" name="tarea_id" value="<?= (int)$tarea['id'] ?>">

          <input
            type="text"
            name="titulo"
            class="asana-input"
            placeholder="Agregar subtarea..."
            required
            maxlength="180"
          >

          <button type="submit" class="asana-btn primary">Agregar</button>
        </form>

        <div class="subtasks-list" style="margin-top:12px;">
          <?php if ($subs && $subs instanceof mysqli_result && $subs->num_rows > 0): ?>
            <?php while ($s = $subs->fetch_assoc()): ?>
              <div class="subtask-row">

                <form method="POST"
                      action="/SystemFntsBro/app/controllers/TareasController.php?action=subtask_status">
                  <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                  <input type="hidden" name="tarea_id" value="<?= (int)$tarea['id'] ?>">
                  <input type="hidden" name="subtarea_id" value="<?= (int)$s['id'] ?>">

                  <select name="estado" class="subtask-status" onchange="this.form.submit()">
                    <option value="pendiente" <?= (($s['estado'] ?? '') === 'pendiente') ? 'selected' : '' ?>>Pendiente</option>
                    <option value="en_curso"  <?= (($s['estado'] ?? '') === 'en_curso')  ? 'selected' : '' ?>>En curso</option>
                    <option value="terminada" <?= (($s['estado'] ?? '') === 'terminada') ? 'selected' : '' ?>>Terminada</option>
                  </select>
                </form>

                <div class="subtask-title" style="<?= (($s['estado'] ?? '') === 'terminada') ? 'text-decoration:line-through;opacity:.7;' : '' ?>">
                  <?= htmlspecialchars($s['titulo'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                </div>

                <a class="subtask-del"
                   href="/SystemFntsBro/app/controllers/TareasController.php?action=subtask_delete&tarea_id=<?= (int)$tarea['id'] ?>&subtarea_id=<?= (int)$s['id'] ?>&csrf=<?= urlencode(csrf_token()) ?>"
                   onclick="return confirm('¿Eliminar subtarea?')"
                   title="Eliminar">
                  🗑
                </a>

              </div>
            <?php endwhile; ?>
          <?php else: ?>
            <div class="muted">No hay subtareas todavía.</div>
          <?php endif; ?>
        </div>

      </div>
    </div>

    <!-- PANEL: ADJUNTOS -->
    <div id="tab-adjuntos" class="asana-tab-panel">
      <div class="asana-block">
        <h3>Adjuntos</h3>

        <div class="archivos-wrapper">
          <form method="POST"
                enctype="multipart/form-data"
                action="/SystemFntsBro/app/controllers/TareasController.php?action=upload_file"
                class="upload-row">

            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="tarea_id" value="<?= (int)$tarea['id'] ?>">

            <input type="file" name="archivo" required>
            <button type="submit" class="btn btn-secondary">Subir archivo</button>
            <span class="muted">Máx. 10 MB — pdf, imágenes, excel, word, ppt, csv, txt</span>
          </form>

          <?php if ($adjuntos && $adjuntos instanceof mysqli_result && $adjuntos->num_rows > 0): ?>
            <table class="table-archivos">
              <thead>
                <tr>
                  <th>Archivo</th>
                  <th>Tamaño</th>
                  <th>Fecha</th>
                  <th style="text-align:right;">Acciones</th>
                </tr>
              </thead>
              <tbody>
                <?php while($a = $adjuntos->fetch_assoc()):
                  $url_publica = "/SystemFntsBro/uploads/tareas/" . (int)$tarea['id'] . "/" . rawurlencode($a['nombre_guardado'] ?? '');
                  $peso = number_format(((int)($a['tamano'] ?? 0))/1024, 1, ',', '.') . ' KB';
                ?>
                  <tr>
                    <td>
                      <a href="<?= $url_publica ?>" target="_blank">
                        <?= htmlspecialchars($a['nombre_original'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                      </a>
                    </td>
                    <td><?= $peso ?></td>
                    <td><?= htmlspecialchars($a['fecha_subida'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                    <td style="text-align:right;">
                      <a class="link-warn"
                         href="/SystemFntsBro/app/controllers/TareasController.php?action=delete_file&id=<?= (int)$a['id'] ?>&tarea_id=<?= (int)$tarea['id'] ?>&csrf=<?= csrf_token() ?>"
                         onclick="return confirm('¿Eliminar este archivo?')">
                        Eliminar
                      </a>
                    </td>
                  </tr>
                <?php endwhile; ?>
              </tbody>
            </table>
          <?php else: ?>
            <p class="muted">No hay archivos subidos aún.</p>
          <?php endif; ?>
        </div>

      </div>
    </div>

    <!-- PANEL: COMENTARIOS -->
    <div id="tab-comentarios" class="asana-tab-panel">
      <div class="asana-block">
        <h3>Comentarios</h3>

        <div class="comentarios-wrapper">
          <?php if ($comentarios && $comentarios instanceof mysqli_result && $comentarios->num_rows > 0): ?>
            <?php while($c = $comentarios->fetch_assoc()): ?>
              <div class="comment-item">
                <div class="comment-meta">
                  <strong><?= htmlspecialchars($c['usuario'] ?? '', ENT_QUOTES, 'UTF-8') ?></strong>
                  <span><?= htmlspecialchars($c['fecha'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>

                  <a class="link-warn"
                     href="/SystemFntsBro/app/controllers/TareasController.php?action=comments_delete&id=<?= (int)$c['id'] ?>&tarea_id=<?= (int)$tarea['id'] ?>&csrf=<?= csrf_token() ?>"
                     onclick="return confirm('¿Eliminar este comentario?')">
                    Eliminar
                  </a>
                </div>

                <div class="comment-text">
                  <?= nl2br(htmlspecialchars($c['comentario'] ?? '', ENT_QUOTES, 'UTF-8')) ?>
                </div>
              </div>
            <?php endwhile; ?>
          <?php else: ?>
            <p class="muted">Sin comentarios aún.</p>
          <?php endif; ?>

          <form method="POST"
                action="/SystemFntsBro/app/controllers/TareasController.php?action=comments_add"
                style="margin-top:12px;">

            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="tarea_id" value="<?= (int)$tarea['id'] ?>">

            <textarea name="comentario" placeholder="Escribe un comentario..." required></textarea>

            <div style="margin-top:10px;">
              <button type="submit" class="btn btn-primary">Agregar comentario</button>
            </div>
          </form>
        </div>

      </div>
    </div>

  </section>

  <!-- JS Tabs + Persistencia -->
  <script>
    (function(){
      const tabsWrap = document.querySelector('.asana-tabs');
      if(!tabsWrap) return;

      const key = tabsWrap.getAttribute('data-tabkey') || 'fb_task_tab_default';
      const btns = document.querySelectorAll('.asana-tab-btn');
      const panels = document.querySelectorAll('.asana-tab-panel');

      function activate(tabId){
        btns.forEach(b => b.classList.toggle('active', b.dataset.tab === tabId));
        panels.forEach(p => p.classList.toggle('active', p.id === tabId));
        try { localStorage.setItem(key, tabId); } catch(e){}
      }

      btns.forEach(b => {
        b.addEventListener('click', () => activate(b.dataset.tab));
      });

      // Restore
      let saved = null;
      try { saved = localStorage.getItem(key); } catch(e){}
      if(saved && document.getElementById(saved)) activate(saved);
    })();
  </script>

<?php endif; ?>

</div><!-- /page-wrap -->

<script>
(function(){
  const pills   = document.getElementById('participantes-pills');
  const select  = document.getElementById('participantes-select');
  const resumen = document.getElementById('participantes-texto');
  if (!pills || !select) return;

  function sync() {
    const activos = pills.querySelectorAll('.pill-user.activo');
    // Deselect all options, then select active ones
    Array.from(select.options).forEach(o => o.selected = false);
    const names = [];
    activos.forEach(btn => {
      const uid = btn.dataset.uid;
      const opt = select.querySelector('option[value="' + uid + '"]');
      if (opt) { opt.selected = true; names.push(btn.textContent.trim()); }
    });
    resumen.textContent = names.length ? names.join(', ') : 'ninguno';
  }

  pills.addEventListener('click', function(e) {
    const btn = e.target.closest('.pill-user');
    if (!btn) return;
    btn.classList.toggle('activo');
    sync();
  });
})();
</script>

<?php include __DIR__ . '/../layouts/footer.php'; ?>
