<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['usuario_data'])) {
  header('Location: /taskflow/views/login.php');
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
  $nombres = array_map(fn($a) => $a['nombre'] ?? '', $asignadosSubtarea);
  $nombres = array_values(array_filter($nombres));
  if (!empty($nombres)) $asignadosTexto = implode(', ', $nombres);
} elseif (!empty($subtarea['asignado_nombre'])) {
  $asignadosTexto = $subtarea['asignado_nombre'];
}

// Estado label y clase badge
$estVal = strtolower(trim($subtarea['estado'] ?? ''));
$estLabel = match($estVal) {
  'terminada'   => 'Terminada',
  'en_curso'    => 'En curso',
  'pendiente'   => 'Pendiente',
  default       => ucfirst($subtarea['estado'] ?? '—'),
};
$estBadgeClass = match($estVal) {
  'terminada'            => 'inline-estado-badge inline-terminada',
  'en_curso', 'en curso' => 'inline-estado-badge inline-en_curso',
  default                => 'inline-estado-badge inline-pendiente',
};

// Fechas formateadas
$fTermino  = !empty($subtarea['fecha_termino'])  ? date('d/m/Y', strtotime($subtarea['fecha_termino']))  : '—';
$fComplet  = !empty($subtarea['completed_at'])   ? date('d/m/Y', strtotime($subtarea['completed_at']))   : '—';
$fCreada   = !empty($subtarea['creado_en'])      ? $subtarea['creado_en']                                : '—';

include __DIR__ . '/../layouts/header.php';
?>

<div class="page-wrap">
<div class="detail-wrap">

  <!-- BREADCRUMB -->
  <nav class="breadcrumb">
    <a href="/taskflow/app/controllers/TareasController.php?action=list">Tareas</a>
    <span class="sep">›</span>
    <span><?= htmlspecialchars($tarea['proyecto_nombre'] ?? '—', ENT_QUOTES, 'UTF-8') ?></span>
    <span class="sep">›</span>
    <a href="/taskflow/app/controllers/TareasController.php?action=detail&tarea_id=<?= (int)$tarea['id'] ?>">
      <?= htmlspecialchars(mb_strimwidth($tarea['descripcion'] ?? '—', 0, 60, '...'), ENT_QUOTES, 'UTF-8') ?>
    </a>
    <span class="sep">›</span>
    <span class="bc-current">
      <?= htmlspecialchars(mb_strimwidth($subtarea['titulo'] ?? 'Subtarea', 0, 50, '...'), ENT_QUOTES, 'UTF-8') ?>
    </span>
  </nav>

  <!-- BANNER TAREA PADRE -->
  <div class="parent-task-banner">
    <div class="parent-icon"><i class="fa fa-list-check"></i></div>
    <div>
      <div class="parent-label">Tarea principal</div>
      <div class="parent-name">
        <?= htmlspecialchars(mb_strimwidth($tarea['descripcion'] ?? '—', 0, 120, '...'), ENT_QUOTES, 'UTF-8') ?>
      </div>
      <div class="parent-meta">
        <?= htmlspecialchars($tarea['proyecto_nombre'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
        · <?= htmlspecialchars($tarea['grupo'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
      </div>
    </div>
    <a href="/taskflow/app/controllers/TareasController.php?action=detail&tarea_id=<?= (int)$tarea['id'] ?>"
       class="parent-link">Ver tarea <span>→</span></a>
  </div>

  <!-- HEADER SUBTAREA -->
  <div class="sub-header-card">
    <div class="sub-header-top">
      <div class="sub-header-title-row">
        <span class="subtask-type-badge">
          <i class="fa fa-diagram-successor" style="font-size:10px;"></i> Subtarea
        </span>
        <h1 class="sub-title">
          <?= htmlspecialchars($subtarea['titulo'] ?? 'Subtarea', ENT_QUOTES, 'UTF-8') ?>
        </h1>
      </div>
      <div class="sub-header-btns">
        <button type="button" id="btn-edit-toggle" class="btn btn-edit-sub">
          <i class="fa fa-pen"></i> Editar
        </button>
        <a href="/taskflow/app/controllers/TareasController.php?action=detail&tarea_id=<?= (int)$tarea['id'] ?>"
           class="btn btn-back-sub">
          <i class="fa fa-arrow-left"></i> Volver
        </a>
        <?php if ($isAdminLider): ?>
          <a href="/taskflow/app/controllers/TareasController.php?action=subtask_delete&tarea_id=<?= (int)$tarea['id'] ?>&subtarea_id=<?= (int)$subtarea['id'] ?>&csrf=<?= csrf_token() ?>"
             onclick="return confirm('¿Eliminar esta subtarea?')"
             class="btn btn-del-sub">
            <i class="fa fa-trash"></i> Eliminar
          </a>
        <?php endif; ?>
      </div>
    </div>

    <!-- Info grid -->
    <div class="sub-info-grid">
      <div class="sub-info-item">
        <span class="sub-info-label">Estado</span>
        <span class="<?= $estBadgeClass ?>"><?= htmlspecialchars($estLabel, ENT_QUOTES, 'UTF-8') ?></span>
      </div>
      <div class="sub-info-item">
        <span class="sub-info-label">Creada por</span>
        <span class="sub-info-value"><?= htmlspecialchars($subtarea['creado_por_nombre'] ?? '—', ENT_QUOTES, 'UTF-8') ?></span>
      </div>
      <div class="sub-info-item">
        <span class="sub-info-label">Asignado</span>
        <span class="sub-info-value"><?= htmlspecialchars($asignadosTexto, ENT_QUOTES, 'UTF-8') ?></span>
      </div>
      <div class="sub-info-item">
        <span class="sub-info-label">Fecha término</span>
        <span class="sub-info-value" style="font-family:'DM Mono',monospace;font-size:13px;">
          <?= htmlspecialchars($fTermino, ENT_QUOTES, 'UTF-8') ?>
        </span>
      </div>
      <div class="sub-info-item">
        <span class="sub-info-label">Completada</span>
        <span class="sub-info-value" style="font-family:'DM Mono',monospace;font-size:13px;<?= $fComplet !== '—' ? 'color:#0a6647;font-weight:600;' : '' ?>">
          <?= htmlspecialchars($fComplet, ENT_QUOTES, 'UTF-8') ?>
        </span>
      </div>
    </div>
  </div>

  <!-- Formulario edición (oculto) -->
  <div class="subtarea-edit-form" id="subtarea-edit-form" style="display:none;">
    <form method="POST"
          action="/taskflow/app/controllers/TareasController.php?action=subtask_update">
      <input type="hidden" name="csrf"        value="<?= csrf_token() ?>">
      <input type="hidden" name="tarea_id"    value="<?= (int)$tarea['id'] ?>">
      <input type="hidden" name="subtarea_id" value="<?= (int)$subtarea['id'] ?>">
      <div class="edit-grid">
        <div>
          <label class="sub-info-label">Título</label>
          <input class="asana-input" type="text" name="titulo" maxlength="180"
                 value="<?= htmlspecialchars($subtarea['titulo'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
        </div>
        <div>
          <label class="sub-info-label">Estado</label>
          <select name="estado" class="asana-input" style="height:42px;">
            <option value="pendiente" <?= ($subtarea['estado'] ?? '') === 'pendiente' ? 'selected' : '' ?>>Pendiente</option>
            <option value="en_curso"  <?= ($subtarea['estado'] ?? '') === 'en_curso'  ? 'selected' : '' ?>>En curso</option>
            <option value="terminada" <?= ($subtarea['estado'] ?? '') === 'terminada' ? 'selected' : '' ?>>Terminada</option>
          </select>
        </div>
        <div>
          <label class="sub-info-label">Fecha de término</label>
          <input class="asana-input" type="date" name="fecha_termino"
                 value="<?= htmlspecialchars($subtarea['fecha_termino'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        </div>
      </div>
      <div class="edit-actions">
        <button type="submit" class="btn btn-primary btn-sm">
          <i class="fa fa-save"></i> Guardar cambios
        </button>
        <button type="button" id="btn-edit-cancel" class="btn btn-outline btn-sm">Cancelar</button>
      </div>
    </form>
  </div>

  <!-- GRID PRINCIPAL -->
  <div class="subtask-grid">

    <!-- Columna izquierda -->
    <div>

      <!-- Módulo: Adjuntos -->
      <div class="sub-module-card <?= isset($_GET['tab']) && $_GET['tab']==='adjuntos' ? '' : 'collapsed' ?>" id="mod-adjuntos">
        <div class="sub-module-header" onclick="toggleModule('mod-adjuntos')">
          <div style="display:flex; align-items:center; gap:12px;">
            <div class="sub-module-icon" style="background:#EBF5FF; color:#1d4ed8;">
              <i class="fa fa-paperclip"></i>
            </div>
            <div>
              <div class="sub-module-title">Adjuntos</div>
              <div class="sub-module-sub">Archivos adjuntos de la subtarea</div>
            </div>
          </div>
          <span class="sub-module-chevron">›</span>
        </div>
        <div class="sub-module-body">

          <!-- Subir archivo -->
          <form method="POST"
                enctype="multipart/form-data"
                action="/taskflow/app/controllers/TareasController.php?action=subtask_upload_file"
                class="upload-row">
            <input type="hidden" name="csrf"        value="<?= csrf_token() ?>">
            <input type="hidden" name="tarea_id"    value="<?= (int)$tarea['id'] ?>">
            <input type="hidden" name="subtarea_id" value="<?= (int)$subtarea['id'] ?>">
            <input type="file" name="archivo" required>
            <button type="submit" class="asana-btn">Subir archivo</button>
            <p class="muted">Tipos permitidos: pdf, imágenes, excel, word, ppt, csv, txt (máx. 10 MB)</p>
          </form>

          <!-- Listado archivos -->
          <?php
            $adjSubArr = [];
            if (isset($adjuntosSub) && $adjuntosSub instanceof mysqli_result) {
              while ($af = $adjuntosSub->fetch_assoc()) $adjSubArr[] = $af;
            }
          ?>
          <?php if (!empty($adjSubArr)): ?>
            <table class="table-archivos" style="margin-top:14px;">
              <thead>
                <tr>
                  <th>Archivo</th>
                  <th>Tamaño</th>
                  <th>Fecha</th>
                  <th style="text-align:right;">Acción</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($adjSubArr as $af):
                  $url  = "/taskflow/uploads/subtareas/" . (int)$subtarea['id'] . "/" . rawurlencode($af['nombre_guardado']);
                  $peso = number_format(((int)($af['tamano'] ?? 0)) / 1024, 1, ',', '.') . ' KB';
                ?>
                  <tr>
                    <td><a href="<?= $url ?>" target="_blank"><?= htmlspecialchars($af['nombre_original'] ?? '', ENT_QUOTES, 'UTF-8') ?></a></td>
                    <td><?= $peso ?></td>
                    <td><?= htmlspecialchars($af['fecha_subida'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                    <td style="text-align:right;">
                      <a href="/taskflow/app/controllers/TareasController.php?action=subtask_delete_file&id=<?= (int)$af['id'] ?>&tarea_id=<?= (int)$tarea['id'] ?>&subtarea_id=<?= (int)$subtarea['id'] ?>&csrf=<?= csrf_token() ?>"
                         onclick="return confirm('¿Eliminar este archivo?')"
                         class="link-warn">Eliminar</a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php else: ?>
            <div style="text-align:center; padding:20px 0 10px; color:#8899bb; font-size:13.5px;">
              <i class="fa fa-paperclip" style="font-size:20px; opacity:0.3; display:block; margin-bottom:8px;"></i>
              Sin archivos adjuntos.
            </div>
          <?php endif; ?>

        </div>
      </div>

      <!-- Módulo: Comentarios -->
      <div class="sub-module-card <?= isset($_GET['tab']) && $_GET['tab']==='comentarios' ? '' : 'collapsed' ?>" id="mod-comentarios">
        <div class="sub-module-header" onclick="toggleModule('mod-comentarios')">
          <div style="display:flex; align-items:center; gap:12px;">
            <div class="sub-module-icon" style="background:#F3F0FF; color:#6d28d9;">
              <i class="fa fa-comments"></i>
            </div>
            <div>
              <div class="sub-module-title">Comentarios</div>
              <div class="sub-module-sub">Discusión de la subtarea</div>
            </div>
          </div>
          <span class="sub-module-chevron">›</span>
        </div>
        <div class="sub-module-body">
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

            <?php
            // Helper URL imagen subtarea (mismo directorio que tarea principal)
            $sub_tarea_id = (int)($tarea['id'] ?? 0);
            function img_url_sub(int $tid, string $n): string {
              return '/taskflow/uploads/comentarios/' . $tid . '/' . rawurlencode($n);
            }
            ?>

            <!-- Modal lightbox subtarea -->
            <div id="sub-img-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.82);z-index:9999;align-items:center;justify-content:center;flex-direction:column;gap:12px;">
              <button onclick="document.getElementById('sub-img-modal').style.display='none'"
                      style="position:absolute;top:18px;right:24px;background:none;border:none;color:#fff;font-size:28px;cursor:pointer;">&times;</button>
              <img id="sub-img-modal-src" src="" alt="Imagen" style="max-width:90vw;max-height:82vh;border-radius:10px;box-shadow:0 8px 40px rgba(0,0,0,0.5);">
              <a id="sub-img-modal-dl" href="" download style="color:#2ec4b6;font-size:13px;font-family:Jost,sans-serif;text-decoration:none;"><i class="fa fa-download"></i> Descargar</a>
            </div>

            <?php if (!empty($padres)): ?>
              <?php foreach ($padres as $c): ?>
                <?php $cimg = $c['imagen_nombre'] ?? null; ?>
                <div class="comment-item">
                  <div class="comment-avatar">
                    <?= strtoupper(mb_substr($c['usuario'] ?? '?', 0, 2)) ?>
                  </div>
                  <div style="flex:1; min-width:0;">
                    <div class="comment-meta">
                      <strong><?= htmlspecialchars($c['usuario'] ?? '', ENT_QUOTES, 'UTF-8') ?></strong>
                      <span><?= htmlspecialchars($c['fecha'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                      <a class="link-warn"
                         href="/taskflow/app/controllers/TareasController.php?action=subtask_comments_delete&id=<?= (int)$c['id'] ?>&tarea_id=<?= (int)$tarea['id'] ?>&subtarea_id=<?= (int)$subtarea['id'] ?>&csrf=<?= csrf_token() ?>"
                         onclick="return confirm('&iquest;Eliminar este comentario?')">Eliminar</a>
                    </div>
                    <?php if (trim($c['comentario'] ?? '') !== ''): ?>
                    <div class="comment-text">
                      <?php $txt = htmlspecialchars($c['comentario'] ?? '', ENT_QUOTES, 'UTF-8'); echo nl2br(preg_replace('/(\r?\n){3,}/', "\n\n", $txt)); ?>
                    </div>
                    <?php endif; ?>
                    <?php if ($cimg): ?>
                    <div style="margin:6px 0;">
                      <img src="<?= img_url_sub($sub_tarea_id, $cimg) ?>" alt="Imagen"
                           style="max-width:280px;max-height:200px;border-radius:8px;border:1.5px solid #D8E2EE;cursor:zoom-in;display:block;object-fit:cover;"
                           onclick="abrirSubImgModal('<?= img_url_sub($sub_tarea_id, $cimg) ?>')">
                    </div>
                    <?php endif; ?>
                    <div class="comment-actions">
                      <button type="button" class="btn-responder btn-reply" data-parent="<?= (int)$c['id'] ?>">
                        <i class="fa fa-reply"></i> Responder
                      </button>
                      <?php if (!empty($respuestas[(int)$c['id']])): ?>
                        <span class="reply-count"><?= count($respuestas[(int)$c['id']]) ?> respuesta(s)</span>
                      <?php endif; ?>
                    </div>

                    <!-- Formulario respuesta -->
                    <form method="POST" enctype="multipart/form-data"
                          action="/taskflow/app/controllers/TareasController.php?action=subtask_comments_add"
                          class="reply-form" data-parent="<?= (int)$c['id'] ?>"
                          style="display:none; margin-top:10px;">
                      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                      <input type="hidden" name="tarea_id" value="<?= (int)$tarea['id'] ?>">
                      <input type="hidden" name="subtarea_id" value="<?= (int)$subtarea['id'] ?>">
                      <input type="hidden" name="parent_id" value="<?= (int)$c['id'] ?>">
                      <textarea name="comentario" placeholder="Escribe una respuesta..."
                                style="width:100%; min-height:70px; background:#F8FAFC; border:1.5px solid #D8E2EE; border-radius:6px; padding:10px 12px; font-family:'Jost',sans-serif; font-size:14px; outline:none; resize:vertical;"></textarea>
                      <div style="display:flex;align-items:center;gap:8px;margin:6px 0;">
                        <label style="display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:6px;border:1.5px solid #D8E2EE;background:#fff;color:#4a5f82;font-size:12.5px;font-weight:600;cursor:pointer;" title="Adjuntar imagen">
                          <i class="fa fa-image"></i>
                          <input type="file" name="imagen" accept="image/jpeg,image/png,image/gif,image/webp" style="display:none;" onchange="previewSubReplyImg(this)">
                        </label>
                        <span class="sub-reply-img-name" style="font-size:12px;color:#4a5f82;display:none;"></span>
                      </div>
                      <div class="reply-actions">
                        <button type="button" class="asana-btn btn-ghost btn-cancel-reply" data-parent="<?= (int)$c['id'] ?>">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-paper-plane"></i> Enviar</button>
                      </div>
                    </form>

                    <!-- Respuestas anidadas -->
                    <?php if (!empty($respuestas[(int)$c['id']])): ?>
                      <div class="replies-wrap">
                        <?php foreach ($respuestas[(int)$c['id']] as $r): ?>
                          <?php $rimg = $r['imagen_nombre'] ?? null; ?>
                          <div class="comment-reply">
                            <div class="comment-meta">
                              <strong><?= htmlspecialchars($r['usuario'] ?? '', ENT_QUOTES, 'UTF-8') ?></strong>
                              <span><?= htmlspecialchars($r['fecha'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                              <a class="link-warn"
                                 href="/taskflow/app/controllers/TareasController.php?action=subtask_comments_delete&id=<?= (int)$r['id'] ?>&tarea_id=<?= (int)$tarea['id'] ?>&subtarea_id=<?= (int)$subtarea['id'] ?>&csrf=<?= csrf_token() ?>"
                                 onclick="return confirm('&iquest;Eliminar?')">Eliminar</a>
                            </div>
                            <?php if (trim($r['comentario'] ?? '') !== ''): ?>
                            <div class="comment-text">
                              <?php $txt = htmlspecialchars($r['comentario'] ?? '', ENT_QUOTES, 'UTF-8'); echo nl2br(preg_replace('/(\r?\n){3,}/', "\n\n", $txt)); ?>
                            </div>
                            <?php endif; ?>
                            <?php if ($rimg): ?>
                            <div style="margin:6px 0;">
                              <img src="<?= img_url_sub($sub_tarea_id, $rimg) ?>" alt="Imagen"
                                   style="max-width:240px;max-height:170px;border-radius:7px;border:1.5px solid #D8E2EE;cursor:zoom-in;display:block;object-fit:cover;"
                                   onclick="abrirSubImgModal('<?= img_url_sub($sub_tarea_id, $rimg) ?>')">
                            </div>
                            <?php endif; ?>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php else: ?>
              <p class="muted">Sin comentarios a&uacute;n.</p>
            <?php endif; ?>

            <!-- Nuevo comentario -->
            <form method="POST" enctype="multipart/form-data"
                  action="/taskflow/app/controllers/TareasController.php?action=subtask_comments_add"
                  id="sub-new-comment-form"
                  style="margin-top:16px; padding-top:16px; border-top:1px solid #D8E2EE;">
              <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
              <input type="hidden" name="tarea_id" value="<?= (int)$tarea['id'] ?>">
              <input type="hidden" name="subtarea_id" value="<?= (int)$subtarea['id'] ?>">
              <div id="sub-drop-zone" style="position:relative;">
                <textarea name="comentario" id="sub-new-textarea"
                          placeholder="Escribe un comentario... (o pega / arrastra una imagen)"
                          style="width:100%; min-height:80px; background:#F8FAFC; border:1.5px solid #D8E2EE; border-radius:6px; padding:10px 14px; font-family:'Jost',sans-serif; font-size:14px; outline:none; resize:vertical; box-sizing:border-box;"></textarea>
              </div>
              <div id="sub-new-img-preview" style="display:none;margin:6px 0;align-items:center;gap:8px;"></div>
              <div style="margin-top:10px;display:flex;align-items:center;gap:8px;">
                <label style="display:inline-flex;align-items:center;gap:6px;padding:7px 13px;border-radius:6px;border:1.5px solid #D8E2EE;background:#fff;color:#4a5f82;font-size:13px;font-weight:600;cursor:pointer;transition:border-color .15s,color .15s;" title="Adjuntar imagen">
                  <i class="fa fa-image"></i> Imagen
                  <input type="file" name="imagen" id="sub-new-comment-img" accept="image/jpeg,image/png,image/gif,image/webp" style="display:none;" onchange="previewSubNewImg(this)">
                </label>
                <button type="submit" class="btn btn-primary btn-sm">
                  <i class="fa fa-paper-plane"></i> Agregar comentario
                </button>
              </div>
            </form>

            <script>
            function abrirSubImgModal(url) {
              var m = document.getElementById('sub-img-modal');
              document.getElementById('sub-img-modal-src').src = url;
              document.getElementById('sub-img-modal-dl').href = url;
              m.style.display = 'flex';
            }
            document.getElementById('sub-img-modal').addEventListener('click', function(e) {
              if (e.target === this) this.style.display = 'none';
            });

            function setSubImgInput(file, inputId, previewFn) {
              if (!file || !file.type.startsWith('image/')) return;
              var input = document.getElementById(inputId);
              if (!input) return;
              try { var dt = new DataTransfer(); dt.items.add(file); input.files = dt.files; previewFn(input); } catch(e) {}
            }

            function previewSubNewImg(input) {
              var wrap = document.getElementById('sub-new-img-preview');
              if (!input.files || !input.files[0]) { wrap.style.display='none'; wrap.innerHTML=''; return; }
              var url = URL.createObjectURL(input.files[0]);
              wrap.innerHTML = '<img src="'+url+'" style="max-width:180px;max-height:120px;border-radius:7px;border:1.5px solid #D8E2EE;cursor:zoom-in;" onclick="abrirSubImgModal(this.src)">'
                + '<button type="button" onclick="quitarSubImgNueva()" style="background:none;border:none;color:#e84545;font-size:18px;cursor:pointer;">&times;</button>';
              wrap.style.display = 'flex';
            }
            function quitarSubImgNueva() {
              var input = document.getElementById('sub-new-comment-img');
              try { input.files = new DataTransfer().files; } catch(e) {}
              var wrap = document.getElementById('sub-new-img-preview');
              wrap.style.display='none'; wrap.innerHTML='';
            }
            function previewSubReplyImg(input) {
              var span = input.closest('div').parentElement.querySelector('.sub-reply-img-name');
              if (span) { span.textContent = input.files[0] ? input.files[0].name : ''; span.style.display = input.files[0] ? 'inline' : 'none'; }
            }

            // Paste en textarea subtarea
            document.getElementById('sub-new-textarea').addEventListener('paste', function(e) {
              var items = (e.clipboardData || e.originalEvent.clipboardData).items;
              for (var i = 0; i < items.length; i++) {
                if (items[i].type.startsWith('image/')) {
                  e.preventDefault();
                  setSubImgInput(items[i].getAsFile(), 'sub-new-comment-img', previewSubNewImg);
                  break;
                }
              }
            });

            // Drag & drop subtarea
            var subDrop = document.getElementById('sub-drop-zone');
            subDrop.addEventListener('dragover', function(e) { e.preventDefault(); this.querySelector('textarea').style.borderColor='#2ec4b6'; });
            subDrop.addEventListener('dragleave', function(e) { if (!this.contains(e.relatedTarget)) this.querySelector('textarea').style.borderColor='#D8E2EE'; });
            subDrop.addEventListener('drop', function(e) {
              e.preventDefault();
              this.querySelector('textarea').style.borderColor = '#D8E2EE';
              var file = e.dataTransfer.files[0];
              if (file && file.type.startsWith('image/')) setSubImgInput(file, 'sub-new-comment-img', previewSubNewImg);
            });
            </script>

          </div>
        </div>
      </div>

    </div><!-- /col izquierda -->

    <!-- Columna derecha: sidebar -->
    <div>

      <!-- Card: Estado rápido -->
      <div class="sidebar-info-card">
        <div class="sic-header">Estado</div>
        <div class="sic-body">
          <form method="POST"
                action="/taskflow/app/controllers/TareasController.php?action=subtask_update">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="tarea_id" value="<?= (int)$tarea['id'] ?>">
            <input type="hidden" name="subtarea_id" value="<?= (int)$subtarea['id'] ?>">
            <input type="hidden" name="titulo" value="<?= htmlspecialchars($subtarea['titulo'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="fecha_termino" value="<?= htmlspecialchars($subtarea['fecha_termino'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <select name="estado" class="status-select" onchange="this.form.submit()">
              <option value="pendiente" <?= ($subtarea['estado'] ?? '') === 'pendiente' ? 'selected' : '' ?>>Pendiente</option>
              <option value="en_curso"  <?= ($subtarea['estado'] ?? '') === 'en_curso'  ? 'selected' : '' ?>>En curso</option>
              <option value="terminada" <?= ($subtarea['estado'] ?? '') === 'terminada' ? 'selected' : '' ?>>Terminada</option>
            </select>
          </form>
        </div>
      </div>

      <!-- Card: Asignados -->
      <div class="sidebar-info-card">
        <div class="sic-header">Asignación</div>
        <div class="sic-body">
          <?php if (!empty($asignadosSubtarea)): ?>
            <?php foreach ($asignadosSubtarea as $a): ?>
              <div class="assignee-row">
                <div class="comment-avatar">
                  <?= strtoupper(mb_substr($a['nombre'] ?? '?', 0, 2)) ?>
                </div>
                <div>
                  <div class="assignee-name"><?= htmlspecialchars($a['nombre'] ?? '—', ENT_QUOTES, 'UTF-8') ?></div>
                  <?php if (!empty($a['rol'])): ?>
                    <div class="assignee-role"><?= htmlspecialchars($a['rol'], ENT_QUOTES, 'UTF-8') ?></div>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          <?php else: ?>
            <p class="muted" style="font-size:13px; margin:0;">Sin asignados.</p>
          <?php endif; ?>
        </div>
      </div>

      <!-- Card: Actividad -->
      <div class="sidebar-info-card">
        <div class="sic-header">Actividad</div>
        <div class="sic-body">
          <div class="timeline-item">
            <div class="tl-dot accent"><i class="fa fa-plus" style="font-size:10px;"></i></div>
            <div>
              <div class="tl-text"><strong>Subtarea creada</strong></div>
              <div class="tl-time"><?= htmlspecialchars($fCreada, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
          </div>
          <?php if (!empty($subtarea['completed_at'])): ?>
            <div class="timeline-item">
              <div class="tl-dot green"><i class="fa fa-check" style="font-size:10px;"></i></div>
              <div>
                <div class="tl-text"><strong>Completada</strong></div>
                <div class="tl-time"><?= htmlspecialchars($fComplet, ENT_QUOTES, 'UTF-8') ?></div>
              </div>
            </div>
          <?php endif; ?>
        </div>
      </div>

    </div><!-- /sidebar -->

  </div><!-- /subtask-grid -->

</div><!-- /detail-wrap -->
</div><!-- /page-wrap -->

<script>
(function(){
  // Toggle formulario edición
  var btnEdit   = document.getElementById('btn-edit-toggle');
  var btnCancel = document.getElementById('btn-edit-cancel');
  var editForm  = document.getElementById('subtarea-edit-form');

  if (btnEdit && editForm) {
    btnEdit.addEventListener('click', function(){
      var visible = editForm.style.display !== 'none';
      editForm.style.display = visible ? 'none' : 'block';
      btnEdit.innerHTML = visible
        ? '<i class="fa fa-pen"></i> Editar'
        : '<i class="fa fa-xmark"></i> Cancelar';
    });
  }
  if (btnCancel && editForm) {
    btnCancel.addEventListener('click', function(){
      editForm.style.display = 'none';
      if (btnEdit) btnEdit.innerHTML = '<i class="fa fa-pen"></i> Editar';
    });
  }

  // Toggle módulos colapsables
  window.toggleModule = function(id) {
    var card = document.getElementById(id);
    if (card) card.classList.toggle('collapsed');
  };

  // Botones responder comentario
  document.querySelectorAll('.btn-reply').forEach(function(btn){
    btn.addEventListener('click', function(){
      var pid  = btn.getAttribute('data-parent');
      var form = document.querySelector('.reply-form[data-parent="'+pid+'"]');
      if (!form) return;
      var visible = form.style.display !== 'none' && form.style.display !== '';
      form.style.display = visible ? 'none' : 'block';
      if (!visible) { var ta = form.querySelector('textarea'); if (ta) ta.focus(); }
    });
  });

  document.querySelectorAll('.btn-cancel-reply').forEach(function(btn){
    btn.addEventListener('click', function(){
      var pid  = btn.getAttribute('data-parent');
      var form = document.querySelector('.reply-form[data-parent="'+pid+'"]');
      if (!form) return;
      form.style.display = 'none';
      var ta = form.querySelector('textarea'); if (ta) ta.value = '';
    });
  });
})();
</script>

<?php include __DIR__ . '/../layouts/footer.php'; ?>
