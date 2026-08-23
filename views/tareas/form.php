<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_data'])) {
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
