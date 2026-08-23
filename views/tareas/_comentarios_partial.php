<?php
// Partial incrustable (SIN header/footer)
// Requiere: $tarea (array), $comentarios (mysqli_result), csrf_token()

$tarea_id = (int)($tarea['id'] ?? 0);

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

// Helper: URL de imagen de comentario
function img_url_comentario(int $tarea_id, string $nombre): string {
  return '/SystemFntsBro/uploads/comentarios/' . $tarea_id . '/' . rawurlencode($nombre);
}
?>

<!-- Modal lightbox para imagen -->
<div id="img-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.82);z-index:9999;align-items:center;justify-content:center;flex-direction:column;gap:12px;">
  <button onclick="document.getElementById('img-modal').style.display='none'"
          style="position:absolute;top:18px;right:24px;background:none;border:none;color:#fff;font-size:28px;cursor:pointer;line-height:1;">&times;</button>
  <img id="img-modal-src" src="" alt="Imagen"
       style="max-width:90vw;max-height:82vh;border-radius:10px;box-shadow:0 8px 40px rgba(0,0,0,0.5);">
  <a id="img-modal-dl" href="" download
     style="color:#2ec4b6;font-size:13px;font-family:Jost,sans-serif;text-decoration:none;display:flex;align-items:center;gap:6px;">
    <i class="fa fa-download"></i> Descargar imagen
  </a>
</div>

<div class="asana-block" id="comentarios">

  <!-- LISTADO -->
  <div class="comments-list">
    <?php if (!empty($padres)): ?>
      <?php foreach ($padres as $c): ?>
        <?php
          $cid    = (int)($c['id'] ?? 0);
          $nombre = $c['usuario'] ?? '';
          $partes = explode(' ', trim($nombre));
          $init1  = strtoupper(mb_substr($partes[0] ?? '?', 0, 1));
          $init2  = strtoupper(mb_substr($partes[1] ?? '',  0, 1));
          $iniciales = $init1 . $init2;
          $img    = $c['imagen_nombre'] ?? null;
        ?>
        <div class="comment-card" id="com-<?= $cid ?>">

          <div class="comment-card-head">
            <div class="comment-av"><?= htmlspecialchars($iniciales, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="comment-who">
              <span class="comment-name"><?= htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8') ?></span>
              <span class="comment-ts"><?= htmlspecialchars($c['fecha'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <a href="/SystemFntsBro/app/controllers/TareasController.php?action=comments_delete&id=<?= $cid ?>&tarea_id=<?= $tarea_id ?>&csrf=<?= csrf_token() ?>"
               onclick="return confirm('&iquest;Eliminar este comentario?')"
               class="comment-del">
              <i class="fa fa-trash-can"></i> Eliminar
            </a>
          </div>

          <?php if (trim($c['comentario'] ?? '') !== ''): ?>
          <div class="comment-body">
            <?php
              $txt = htmlspecialchars($c['comentario'] ?? '', ENT_QUOTES, 'UTF-8');
              echo nl2br(preg_replace('/(\r?\n){3,}/', "\n\n", $txt));
            ?>
          </div>
          <?php endif; ?>

          <?php if ($img): ?>
          <div class="comment-img-wrap">
            <img src="<?= img_url_comentario($tarea_id, $img) ?>"
                 alt="Imagen adjunta"
                 class="comment-thumb"
                 onclick="abrirImgModal('<?= img_url_comentario($tarea_id, $img) ?>')">
          </div>
          <?php endif; ?>

          <div class="comment-foot">
            <button type="button" class="btn-responder-new" data-id="<?= $cid ?>">
              <i class="fa fa-reply"></i> Responder
            </button>
            <?php $cnt = isset($respuestas[$cid]) ? count($respuestas[$cid]) : 0; ?>
            <?php if ($cnt > 0): ?>
              <span class="reply-count-badge"><?= $cnt ?> respuesta<?= $cnt > 1 ? 's' : '' ?></span>
            <?php endif; ?>
          </div>

          <!-- Formulario respuesta (oculto) -->
          <form method="POST"
                enctype="multipart/form-data"
                action="/SystemFntsBro/app/controllers/TareasController.php?action=comments_add"
                class="reply-form-new"
                data-parent="<?= $cid ?>"
                style="display:none;">
            <input type="hidden" name="csrf"      value="<?= csrf_token() ?>">
            <input type="hidden" name="tarea_id"  value="<?= $tarea_id ?>">
            <input type="hidden" name="parent_id" value="<?= $cid ?>">
            <textarea name="comentario" placeholder="Escribe una respuesta..."></textarea>
            <div class="comment-img-attach">
              <label class="btn-img-attach" title="Adjuntar imagen">
                <i class="fa fa-image"></i>
                <input type="file" name="imagen" accept="image/jpeg,image/png,image/gif,image/webp" style="display:none;" onchange="previewImgComentario(this)">
              </label>
              <span class="img-preview-name" style="display:none;"></span>
            </div>
            <div class="reply-form-actions">
              <button type="button" class="btn-cancel-reply-new" data-cancel="<?= $cid ?>">Cancelar</button>
              <button type="submit" class="btn-send-reply"><i class="fa fa-paper-plane"></i> Enviar</button>
            </div>
          </form>

          <!-- Respuestas anidadas -->
          <?php if (!empty($respuestas[$cid])): ?>
            <div class="replies-nest">
              <?php foreach ($respuestas[$cid] as $r): ?>
                <?php
                  $rid    = (int)($r['id'] ?? 0);
                  $rnomb  = $r['usuario'] ?? '';
                  $rparts = explode(' ', trim($rnomb));
                  $ri1    = strtoupper(mb_substr($rparts[0] ?? '?', 0, 1));
                  $ri2    = strtoupper(mb_substr($rparts[1] ?? '',  0, 1));
                  $rimg   = $r['imagen_nombre'] ?? null;
                ?>
                <div class="reply-card" id="com-<?= $rid ?>">
                  <div class="comment-card-head">
                    <div class="comment-av comment-av-sm"><?= htmlspecialchars($ri1.$ri2) ?></div>
                    <div class="comment-who">
                      <span class="comment-name"><?= htmlspecialchars($rnomb, ENT_QUOTES, 'UTF-8') ?></span>
                      <span class="comment-ts"><?= htmlspecialchars($r['fecha'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <a href="/SystemFntsBro/app/controllers/TareasController.php?action=comments_delete&id=<?= $rid ?>&tarea_id=<?= $tarea_id ?>&csrf=<?= csrf_token() ?>"
                       onclick="return confirm('&iquest;Eliminar?')"
                       class="comment-del">
                      <i class="fa fa-trash-can"></i> Eliminar
                    </a>
                  </div>
                  <?php if (trim($r['comentario'] ?? '') !== ''): ?>
                  <div class="comment-body">
                    <?php
                      $txt = htmlspecialchars($r['comentario'] ?? '', ENT_QUOTES, 'UTF-8');
                      echo nl2br(preg_replace('/(\r?\n){3,}/', "\n\n", $txt));
                    ?>
                  </div>
                  <?php endif; ?>
                  <?php if ($rimg): ?>
                  <div class="comment-img-wrap">
                    <img src="<?= img_url_comentario($tarea_id, $rimg) ?>"
                         alt="Imagen adjunta"
                         class="comment-thumb"
                         onclick="abrirImgModal('<?= img_url_comentario($tarea_id, $rimg) ?>')">
                  </div>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

        </div><!-- /comment-card -->
      <?php endforeach; ?>
    <?php else: ?>
      <div class="comments-empty">
        <i class="fa fa-comment-slash"></i>
        <p>Sin comentarios a&uacute;n.</p>
      </div>
    <?php endif; ?>
  </div>

  <!-- NUEVO COMENTARIO -->
  <form method="POST"
        enctype="multipart/form-data"
        action="/SystemFntsBro/app/controllers/TareasController.php?action=comments_add"
        class="comment-new-form"
        id="new-comment-form">
    <input type="hidden" name="csrf"     value="<?= csrf_token() ?>">
    <input type="hidden" name="tarea_id" value="<?= $tarea_id ?>">

    <div class="comment-drop-zone" id="comment-drop-zone">
      <textarea name="comentario" id="new-comment-textarea"
                placeholder="Escribe un comentario... (o pega / arrastra una imagen)"></textarea>
      <div class="drop-hint" id="drop-hint">
        <i class="fa fa-image"></i> Suelta la imagen aqu&iacute;
      </div>
    </div>

    <!-- Preview imagen seleccionada -->
    <div id="new-img-preview" style="display:none;margin:6px 0 0;"></div>

    <div class="comment-new-actions">
      <label class="btn-img-attach" title="Adjuntar imagen (jpg, png, gif, webp · m&aacute;x. 5 MB)">
        <i class="fa fa-image"></i> Imagen
        <input type="file" name="imagen" id="new-comment-img" accept="image/jpeg,image/png,image/gif,image/webp" style="display:none;" onchange="previewNewImg(this)">
      </label>
      <button type="submit" class="btn-comment-submit">
        <i class="fa fa-paper-plane"></i> Agregar comentario
      </button>
    </div>
  </form>

</div>

<style>
/* ── Imagen en comentario ─────────────────────────── */
.comment-img-wrap {
  margin: 8px 0 4px;
}
.comment-thumb {
  max-width: 320px;
  max-height: 220px;
  border-radius: 8px;
  border: 1.5px solid var(--border, #D8E2EE);
  cursor: zoom-in;
  display: block;
  object-fit: cover;
  transition: opacity 0.15s;
}
.comment-thumb:hover { opacity: 0.88; }

/* ── Botón adjuntar imagen ────────────────────────── */
.btn-img-attach {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 7px 13px;
  border-radius: 6px;
  border: 1.5px solid var(--border, #D8E2EE);
  background: #fff;
  color: var(--text-secondary, #4a5f82);
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  transition: border-color 0.15s, color 0.15s;
}
.btn-img-attach:hover {
  border-color: #2ec4b6;
  color: #2ec4b6;
}

/* ── Fila adjuntar en reply ───────────────────────── */
.comment-img-attach {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 6px 0;
}
.img-preview-name {
  font-size: 12px;
  color: #4a5f82;
}

/* ── Acciones nuevo comentario ───────────────────── */
.comment-new-actions {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-top: 8px;
}

/* ── Drop zone ───────────────────────────────────── */
.comment-drop-zone {
  position: relative;
}
.comment-drop-zone.drag-over textarea {
  border-color: #2ec4b6;
  background: #f0fffe;
}
.drop-hint {
  display: none;
  position: absolute;
  inset: 0;
  background: rgba(46,196,182,0.10);
  border: 2px dashed #2ec4b6;
  border-radius: 8px;
  align-items: center;
  justify-content: center;
  font-size: 15px;
  font-weight: 600;
  color: #1fa99d;
  pointer-events: none;
  gap: 8px;
}
.comment-drop-zone.drag-over .drop-hint {
  display: flex;
}
</style>

<script>
// ── Modal lightbox ────────────────────────────────
function abrirImgModal(url) {
  var m = document.getElementById('img-modal');
  document.getElementById('img-modal-src').src = url;
  document.getElementById('img-modal-dl').href  = url;
  m.style.display = 'flex';
}
document.getElementById('img-modal').addEventListener('click', function(e) {
  if (e.target === this) this.style.display = 'none';
});
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') document.getElementById('img-modal').style.display = 'none';
});

// ── Asignar archivo al file input via DataTransfer ─
function setImgInput(file, inputId, previewFn) {
  if (!file || !file.type.startsWith('image/')) return;
  var input = document.getElementById(inputId);
  if (!input) return;
  try {
    var dt = new DataTransfer();
    dt.items.add(file);
    input.files = dt.files;
    previewFn(input);
  } catch(e) { console.warn('DataTransfer no soportado', e); }
}

// ── Preview imagen formulario principal ──────────
function previewNewImg(input) {
  var wrap = document.getElementById('new-img-preview');
  if (!input.files || !input.files[0]) { wrap.style.display = 'none'; wrap.innerHTML = ''; return; }
  var file = input.files[0];
  var url  = URL.createObjectURL(file);
  wrap.innerHTML = '<img src="' + url + '" style="max-width:200px;max-height:140px;border-radius:7px;border:1.5px solid #D8E2EE;cursor:zoom-in;" onclick="abrirImgModal(this.src)">'
    + '<button type="button" onclick="quitarImgNueva()" style="background:none;border:none;color:#e84545;font-size:18px;cursor:pointer;margin-left:6px;" title="Quitar">&times;</button>';
  wrap.style.display = 'flex';
  wrap.style.alignItems = 'center';
  wrap.style.gap = '8px';
}

function quitarImgNueva() {
  var input = document.getElementById('new-comment-img');
  try { input.files = new DataTransfer().files; } catch(e) {}
  var wrap = document.getElementById('new-img-preview');
  wrap.style.display = 'none'; wrap.innerHTML = '';
}

// ── Preview imagen en reply ───────────────────────
function previewImgComentario(input) {
  var attach = input.closest('.comment-img-attach');
  var span   = attach ? attach.querySelector('.img-preview-name') : null;
  if (span) {
    span.textContent = input.files[0] ? input.files[0].name : '';
    span.style.display = input.files[0] ? 'inline' : 'none';
  }
}

// ── PEGAR (Ctrl+V) en textarea principal ─────────
document.getElementById('new-comment-textarea').addEventListener('paste', function(e) {
  var items = (e.clipboardData || e.originalEvent.clipboardData).items;
  for (var i = 0; i < items.length; i++) {
    if (items[i].type.startsWith('image/')) {
      e.preventDefault();
      var file = items[i].getAsFile();
      if (file) setImgInput(file, 'new-comment-img', previewNewImg);
      break;
    }
  }
});

// ── DRAG & DROP en zona de comentario principal ───
var dropZone = document.getElementById('comment-drop-zone');

dropZone.addEventListener('dragover', function(e) {
  e.preventDefault();
  if (e.dataTransfer.types.includes('Files')) {
    this.classList.add('drag-over');
  }
});
dropZone.addEventListener('dragleave', function(e) {
  if (!this.contains(e.relatedTarget)) this.classList.remove('drag-over');
});
dropZone.addEventListener('drop', function(e) {
  e.preventDefault();
  this.classList.remove('drag-over');
  var file = e.dataTransfer.files[0];
  if (file && file.type.startsWith('image/')) {
    setImgInput(file, 'new-comment-img', previewNewImg);
  }
});

// ── PEGAR (Ctrl+V) en textareas de respuesta ─────
document.addEventListener('paste', function(e) {
  var ta = e.target;
  if (!ta || ta.tagName !== 'TEXTAREA') return;
  var form = ta.closest('.reply-form-new');
  if (!form) return;

  var items = (e.clipboardData || e.originalEvent.clipboardData).items;
  for (var i = 0; i < items.length; i++) {
    if (items[i].type.startsWith('image/')) {
      e.preventDefault();
      var file = items[i].getAsFile();
      if (!file) break;
      var input = form.querySelector('input[type="file"]');
      if (!input) break;
      try {
        var dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;
        previewImgComentario(input);
      } catch(err) { console.warn('DataTransfer no soportado', err); }
      break;
    }
  }
});

// ── Responder: abrir/cancelar ─────────────────────
document.addEventListener('click', function(e) {
  const btnR = e.target.closest('.btn-responder-new');
  if (btnR) {
    const id   = btnR.dataset.id;
    const form = document.querySelector('.reply-form-new[data-parent="' + id + '"]');
    if (!form) return;
    const open = form.style.display !== 'none' && form.style.display !== '';
    form.style.display = open ? 'none' : 'block';
    if (!open) { const ta = form.querySelector('textarea'); if (ta) ta.focus(); }
  }
  const btnC = e.target.closest('.btn-cancel-reply-new');
  if (btnC) {
    const id   = btnC.dataset.cancel;
    const form = document.querySelector('.reply-form-new[data-parent="' + id + '"]');
    if (form) { form.style.display = 'none'; const ta = form.querySelector('textarea'); if (ta) ta.value = ''; }
  }
});
</script>
