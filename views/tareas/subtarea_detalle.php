<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['usuario'])) {
  header('Location: /SystemFntsBro/views/login.php');
  exit;
}

if (!isset($tarea) || empty($tarea['id']) || !isset($subtarea) || empty($subtarea['id'])) {
  die("Error: subtarea no existe.");
}

$rol_id = (int)($_SESSION['rol_id'] ?? 0);
$isAdminLider = ($rol_id === 1 || $rol_id === 2);

if (!isset($asignadosSubtarea) || !is_array($asignadosSubtarea)) {
  $asignadosSubtarea = [];
}

if (!isset($comentariosSub)) {
  $comentariosSub = null;
}

$asignadosTexto = 'Sin asignar';
if (!empty($asignadosSubtarea)) {
  $nombres = array_map(function ($a) { return $a['nombre'] ?? ''; }, $asignadosSubtarea);
  $nombres = array_values(array_filter($nombres));
  if (!empty($nombres)) $asignadosTexto = implode(', ', $nombres);
} elseif (!empty($subtarea['asignado_nombre'])) {
  $asignadosTexto = $subtarea['asignado_nombre'];
}

include __DIR__ . '/../layouts/header.php';
?>

<div class="page-wrap">

  <div class="page-header">
    <div>
      <h1 class="page-title">
        <i class="fa fa-list-check"></i>
        <?= htmlspecialchars(mb_strimwidth($subtarea['titulo'] ?? 'Subtarea', 0, 80, '...'), ENT_QUOTES, 'UTF-8') ?>
      </h1>
      <p class="page-subtitle">
        <?= htmlspecialchars($tarea['proyecto_nombre'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
        &bull; <?= htmlspecialchars($tarea['grupo'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
        &bull; <?= htmlspecialchars(mb_strimwidth($tarea['descripcion'] ?? '—', 0, 80, '...'), ENT_QUOTES, 'UTF-8') ?>
      </p>
    </div>
    <div class="page-actions">
      <?php if ($isAdminLider): ?>
        <a class="btn btn-secondary"
           style="color:#e63946; border-color:rgba(230,57,70,.35);"
           href="/SystemFntsBro/app/controllers/TareasController.php?action=subtask_delete&tarea_id=<?= (int)$tarea['id'] ?>&subtarea_id=<?= (int)$subtarea['id'] ?>&csrf=<?= csrf_token() ?>"
           onclick="return confirm('¿Eliminar esta subtarea?')">
          <i class="fa fa-trash"></i> Eliminar
        </a>
      <?php endif; ?>
      <a href="/SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id=<?= (int)$tarea['id'] ?>" class="btn btn-secondary">
        <i class="fa fa-arrow-left"></i> Volver a tarea
      </a>
    </div>
  </div>

  <div class="asana-wrap">

    <!-- Campos de resumen -->
    <div class="asana-fields">
      <div class="field">
        <div class="label">Estado</div>
        <div class="value"><?= htmlspecialchars($subtarea['estado'] ?? '—', ENT_QUOTES, 'UTF-8') ?></div>
      </div>
      <div class="field">
        <div class="label">Creada por</div>
        <div class="value"><?= htmlspecialchars($subtarea['creado_por_nombre'] ?? '—', ENT_QUOTES, 'UTF-8') ?></div>
      </div>
      <div class="field">
        <div class="label">Asignados</div>
        <div class="value"><?= htmlspecialchars($asignadosTexto, ENT_QUOTES, 'UTF-8') ?></div>
      </div>
      <div class="field">
        <div class="label">Fecha término</div>
        <div class="value"><?= htmlspecialchars($subtarea['fecha_termino'] ?? '—', ENT_QUOTES, 'UTF-8') ?></div>
      </div>
      <div class="field">
        <div class="label">Creada</div>
        <div class="value"><?= htmlspecialchars($subtarea['creado_en'] ?? '—', ENT_QUOTES, 'UTF-8') ?></div>
      </div>
      <div class="field">
        <div class="label">Completada</div>
        <div class="value"><?= htmlspecialchars($subtarea['completed_at'] ?? '—', ENT_QUOTES, 'UTF-8') ?></div>
      </div>
    </div>

    <!-- Editar subtarea -->
    <div class="asana-block">
      <h3>Editar subtarea</h3>

      <form method="POST" action="/SystemFntsBro/app/controllers/TareasController.php?action=subtask_update" class="subtarea-form">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="tarea_id" value="<?= (int)$tarea['id'] ?>">
        <input type="hidden" name="subtarea_id" value="<?= (int)$subtarea['id'] ?>">
        <input type="hidden" name="descripcion" value="<?= htmlspecialchars($subtarea['descripcion'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

        <div class="subtarea-form-grid">
          <div>
            <label class="muted subtarea-label">Título</label>
            <input class="asana-input" type="text" name="titulo" maxlength="180"
                   value="<?= htmlspecialchars($subtarea['titulo'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
          </div>
          <div>
            <label class="muted subtarea-label">Estado</label>
            <select name="estado" class="subtask-status subtarea-select">
              <option value="pendiente" <?= (($subtarea['estado'] ?? '') === 'pendiente') ? 'selected' : '' ?>>Pendiente</option>
              <option value="en_curso"  <?= (($subtarea['estado'] ?? '') === 'en_curso')  ? 'selected' : '' ?>>En curso</option>
              <option value="terminada" <?= (($subtarea['estado'] ?? '') === 'terminada') ? 'selected' : '' ?>>Terminada</option>
            </select>
          </div>
          <div>
            <label class="muted subtarea-label">Fecha de término</label>
            <input class="asana-input" type="date" name="fecha_termino"
                   value="<?= htmlspecialchars($subtarea['fecha_termino'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
          </div>
        </div>

        <div class="subtarea-form-actions">
          <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Guardar cambios</button>
          <a class="btn btn-secondary"
             href="/SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id=<?= (int)$tarea['id'] ?>">
            Cancelar
          </a>
        </div>
      </form>
    </div>

    <!-- Comentarios -->
    <div class="asana-block" id="comentarios">
      <h3>Comentarios</h3>

      <div class="comentarios-wrapper">

        <?php
        $padres = [];
        $respuestas = [];

        if (!empty($comentariosSub) && $comentariosSub instanceof mysqli_result && $comentariosSub->num_rows > 0) {
          while ($c = $comentariosSub->fetch_assoc()) {
            $pid = $c['parent_id'] ?? null;
            if ($pid === null || $pid === '') {
              $padres[] = $c;
            } else {
              $pid = (int)$pid;
              if (!isset($respuestas[$pid])) $respuestas[$pid] = [];
              $respuestas[$pid][] = $c;
            }
          }
        }
        ?>

        <?php if (!empty($padres)): ?>
          <?php foreach ($padres as $c): ?>
            <div class="comment-item">
              <div class="comment-meta">
                <strong><?= htmlspecialchars($c['usuario'] ?? '', ENT_QUOTES, 'UTF-8') ?></strong>
                <span><?= htmlspecialchars($c['fecha'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                <a class="link-warn"
                   href="/SystemFntsBro/app/controllers/TareasController.php?action=subtask_comments_delete&id=<?= (int)$c['id'] ?>&tarea_id=<?= (int)$tarea['id'] ?>&subtarea_id=<?= (int)$subtarea['id'] ?>&csrf=<?= csrf_token() ?>"
                   onclick="return confirm('¿Eliminar este comentario?')">
                  Eliminar
                </a>
              </div>

              <div class="comment-text">
                <?php $txt = htmlspecialchars($c['comentario'] ?? '', ENT_QUOTES, 'UTF-8'); echo nl2br(preg_replace('/(\r?\n){3,}/', "\n\n", $txt)); ?>
              </div>

              <button type="button" class="btn btn-secondary btn-reply" data-parent="<?= (int)$c['id'] ?>">
                <i class="fa fa-reply"></i> Responder
              </button>

              <form method="POST"
                    action="/SystemFntsBro/app/controllers/TareasController.php?action=subtask_comments_add"
                    class="reply-form comment-reply"
                    data-parent="<?= (int)$c['id'] ?>"
                    style="display:none;">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="tarea_id" value="<?= (int)$tarea['id'] ?>">
                <input type="hidden" name="subtarea_id" value="<?= (int)$subtarea['id'] ?>">
                <input type="hidden" name="parent_id" value="<?= (int)$c['id'] ?>">
                <textarea name="comentario" placeholder="Escribe una respuesta..." required></textarea>
                <div class="comment-reply-actions">
                  <button type="submit" class="btn btn-primary">Enviar</button>
                  <button type="button" class="btn btn-secondary btn-cancel-reply" data-parent="<?= (int)$c['id'] ?>">Cancelar</button>
                </div>
              </form>

              <?php if (!empty($respuestas[(int)$c['id']])): ?>
                <div class="replies">
                  <?php foreach ($respuestas[(int)$c['id']] as $r): ?>
                    <div class="comment-item comment-reply">
                      <div class="comment-meta">
                        <strong><?= htmlspecialchars($r['usuario'] ?? '', ENT_QUOTES, 'UTF-8') ?></strong>
                        <span><?= htmlspecialchars($r['fecha'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                        <a class="link-warn"
                           href="/SystemFntsBro/app/controllers/TareasController.php?action=subtask_comments_delete&id=<?= (int)$r['id'] ?>&tarea_id=<?= (int)$tarea['id'] ?>&subtarea_id=<?= (int)$subtarea['id'] ?>&csrf=<?= csrf_token() ?>"
                           onclick="return confirm('¿Eliminar este comentario?')">
                          Eliminar
                        </a>
                      </div>
                      <div class="comment-text">
                        <?php $txt = htmlspecialchars($r['comentario'] ?? '', ENT_QUOTES, 'UTF-8'); echo nl2br(preg_replace('/(\r?\n){3,}/', "\n\n", $txt)); ?>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <p class="muted">Sin comentarios aún.</p>
        <?php endif; ?>

        <!-- Nuevo comentario -->
        <form method="POST"
              action="/SystemFntsBro/app/controllers/TareasController.php?action=subtask_comments_add"
              class="comment-new-form">
          <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
          <input type="hidden" name="tarea_id" value="<?= (int)$tarea['id'] ?>">
          <input type="hidden" name="subtarea_id" value="<?= (int)$subtarea['id'] ?>">
          <textarea name="comentario" placeholder="Escribe un comentario..." required></textarea>
          <div class="comment-new-actions">
            <button type="submit" class="btn btn-primary"><i class="fa fa-paper-plane"></i> Agregar comentario</button>
          </div>
        </form>

      </div>
    </div>

  </div><!-- /asana-wrap -->

</div><!-- /page-wrap -->

<style>
.subtarea-form { display:flex; flex-direction:column; gap:12px; }
.subtarea-form-grid { display:grid; grid-template-columns:1fr 200px 180px; gap:12px; align-items:end; }
.subtarea-label { display:block; margin-bottom:6px; font-size:12px; }
.subtarea-select { width:100%; }
.subtarea-form-actions { display:flex; gap:10px; }
.replies { margin-top:10px; padding-left:18px; }
.comment-reply { border-left:4px solid rgba(48,148,153,.50); padding-left:12px; margin-top:10px; }
.comment-reply-actions { margin-top:8px; display:flex; gap:8px; }
.comment-new-form { margin-top:12px; }
.comment-new-actions { margin-top:10px; }
@media (max-width:700px) {
  .subtarea-form-grid { grid-template-columns:1fr; }
}
</style>

<script>
(function(){
  document.querySelectorAll('.btn-reply').forEach(btn => {
    btn.addEventListener('click', () => {
      const pid = btn.getAttribute('data-parent');
      const form = document.querySelector('.reply-form[data-parent="'+pid+'"]');
      if (!form) return;
      form.style.display = (form.style.display === 'none' || form.style.display === '') ? 'block' : 'none';
      if (form.style.display === 'block') {
        const ta = form.querySelector('textarea');
        if (ta) ta.focus();
      }
    });
  });

  document.querySelectorAll('.btn-cancel-reply').forEach(btn => {
    btn.addEventListener('click', () => {
      const pid = btn.getAttribute('data-parent');
      const form = document.querySelector('.reply-form[data-parent="'+pid+'"]');
      if (!form) return;
      form.style.display = 'none';
      const ta = form.querySelector('textarea');
      if (ta) ta.value = '';
    });
  });
})();
</script>

<?php include __DIR__ . '/../layouts/footer.php'; ?>
