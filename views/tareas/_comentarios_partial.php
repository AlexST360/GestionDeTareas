<?php
// Partial incrustable (SIN header/footer)
// Requiere: $tarea (array), $comentarios (mysqli_result), csrf_token()

$tarea_id = (int)($tarea['id'] ?? 0);

// Convertir mysqli_result a arrays (para poder hacer hilos)
$padres = [];
$respuestas = [];

if ($comentarios && $comentarios instanceof mysqli_result && $comentarios->num_rows > 0) {
  while ($c = $comentarios->fetch_assoc()) {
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

<div class="asana-block" id="comentarios">
  <h3>Comentarios</h3>

  <div class="comentarios-wrapper">

    <!-- LISTADO -->
    <?php if (!empty($padres)): ?>
      <?php foreach ($padres as $c): ?>
        <?php $cid = (int)($c['id'] ?? 0); ?>

        <div class="comment-item comment-parent">

          <div class="comment-meta">
            <div class="comment-meta-left">
              <strong><?= htmlspecialchars($c['usuario'] ?? '', ENT_QUOTES, 'UTF-8') ?></strong>
              <span><?= htmlspecialchars($c['fecha'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
            </div>

            <a href="/SystemFntsBro/app/controllers/TareasController.php?action=comments_delete&id=<?= $cid ?>&tarea_id=<?= $tarea_id ?>&csrf=<?= csrf_token() ?>"
               onclick="return confirm('¿Eliminar este comentario?')"
               class="link-warn">
              Eliminar
            </a>
          </div>

          <div class="comment-text">
            <?php
              $txt = htmlspecialchars($c['comentario'] ?? '', ENT_QUOTES, 'UTF-8');
              $txt = preg_replace('/(\r?\n){3,}/', "\n\n", $txt);
              echo nl2br($txt);
            ?>
          </div>

          <!-- Acciones -->
          <div class="comment-actions">
            <a href="#" class="btn-responder" data-id="<?= $cid ?>">Responder</a>

            <?php $countResp = isset($respuestas[$cid]) ? count($respuestas[$cid]) : 0; ?>
            <?php if ($countResp > 0): ?>
              <span class="reply-count"><?= $countResp ?> respuesta(s)</span>
            <?php endif; ?>
          </div>

          <!-- Respuestas -->
          <?php if (!empty($respuestas[$cid])): ?>
            <div class="replies-wrap">
              <?php foreach ($respuestas[$cid] as $r): ?>
                <?php $rid = (int)($r['id'] ?? 0); ?>

                <div class="comment-reply">

                  <div class="comment-meta">
                    <div class="comment-meta-left">
                      <strong><?= htmlspecialchars($r['usuario'] ?? '', ENT_QUOTES, 'UTF-8') ?></strong>
                      <span><?= htmlspecialchars($r['fecha'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                    </div>

                    <a href="/SystemFntsBro/app/controllers/TareasController.php?action=comments_delete&id=<?= $rid ?>&tarea_id=<?= $tarea_id ?>&csrf=<?= csrf_token() ?>"
                       onclick="return confirm('¿Eliminar este comentario?')"
                       class="link-warn">
                      Eliminar
                    </a>
                  </div>

                  <div class="comment-text">
                    <?php
                      $txt = htmlspecialchars($r['comentario'] ?? '', ENT_QUOTES, 'UTF-8');
                      $txt = preg_replace('/(\r?\n){3,}/', "\n\n", $txt);
                      echo nl2br($txt);
                    ?>
                  </div>

                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <!-- Form Responder (oculto) -->
          <form method="POST"
                action="/SystemFntsBro/app/controllers/TareasController.php?action=comments_add"
                class="comment-form form-respuesta reply-form"
                data-parent="<?= $cid ?>"
                style="display:none;">

            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="tarea_id" value="<?= $tarea_id ?>">
            <input type="hidden" name="parent_id" value="<?= $cid ?>">

            <textarea name="comentario"
                      placeholder="Responder..."
                      required></textarea>

            <div class="reply-actions">
              <button type="button"
                      class="asana-btn btn-ghost btn-cancelar-respuesta"
                      data-cancel="<?= $cid ?>">
                Cancelar
              </button>

              <button type="submit" class="asana-btn warn">
                Enviar respuesta
              </button>
            </div>

          </form>

        </div>
      <?php endforeach; ?>

    <?php else: ?>
      <p class="muted">Sin comentarios aún.</p>
    <?php endif; ?>

    <!-- NUEVO COMENTARIO (PADRE) -->
    <form method="POST"
          action="/SystemFntsBro/app/controllers/TareasController.php?action=comments_add"
          class="comment-form comment-new">

      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="tarea_id" value="<?= $tarea_id ?>">

      <textarea name="comentario"
                placeholder="Escribe un comentario..."
                required></textarea>

      <button type="submit" class="asana-btn warn">
        Agregar comentario
      </button>

    </form>

  </div>
</div>

<script>
document.addEventListener('click', (e) => {
  const btn = e.target.closest('.btn-responder');
  if (btn) {
    e.preventDefault();
    const id = btn.dataset.id;
    const form = document.querySelector('.form-respuesta[data-parent="'+id+'"]');
    if (form) {
      form.style.display = (form.style.display === 'none' || form.style.display === '') ? 'block' : 'none';
      if (form.style.display === 'block') {
        const ta = form.querySelector('textarea');
        if (ta) ta.focus();
      }
    }
    return;
  }

  const cancel = e.target.closest('.btn-cancelar-respuesta');
  if (cancel) {
    e.preventDefault();
    const id = cancel.dataset.cancel;
    const form = document.querySelector('.form-respuesta[data-parent="'+id+'"]');
    if (form) form.style.display = 'none';
  }
});
</script>
