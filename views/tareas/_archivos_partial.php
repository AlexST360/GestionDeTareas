<?php
// Partial incrustable (SIN header/footer)
// Requiere: $tarea (array), $adjuntos (mysqli_result), csrf_token()
?>

<div class="asana-block">
  <h3>Adjuntos</h3>

  <div class="archivos-wrapper">

    <?php
    $uploadErr = $_GET['err'] ?? '';
    if ($uploadErr !== ''): ?>
      <div style="background:#FEE8E8;border:1px solid #e84545;border-radius:8px;padding:10px 14px;margin-bottom:12px;font-size:13px;color:#c0392b;display:flex;align-items:center;gap:8px;">
        <i class="fa fa-triangle-exclamation"></i>
        <?php
          echo match($uploadErr) {
            'ext'  => 'Tipo de archivo no permitido.',
            'size' => 'El archivo supera el máximo de 10 MB.',
            'mime' => 'El contenido del archivo no coincide con su extensión.',
            default => 'No se pudo subir el archivo.',
          };
        ?>
      </div>
    <?php endif; ?>

    <!-- SUBIR ARCHIVO -->
    <form method="POST"
          enctype="multipart/form-data"
          action="/SystemFntsBro/app/controllers/TareasController.php?action=upload_file"
          class="upload-row">

      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="tarea_id" value="<?= (int)$tarea['id'] ?>">

      <input type="file" name="archivo" required>

      <button type="submit" class="asana-btn">
        Subir archivo
      </button>

      <p class="muted">
        Tipos permitidos: pdf, imágenes, excel, word, ppt, csv, txt (máx. 10 MB)
      </p>
    </form>

    <!-- LISTADO -->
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
          <?php while ($a = $adjuntos->fetch_assoc()):
            $url = "/SystemFntsBro/uploads/tareas/" . (int)$tarea['id'] . "/" . rawurlencode($a['nombre_guardado']);
            $peso = number_format(((int)($a['tamano'] ?? 0)) / 1024, 1, ',', '.') . ' KB';
          ?>
            <tr>
              <td>
                <a href="<?= $url ?>" target="_blank">
                  <?= htmlspecialchars($a['nombre_original'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                </a>
              </td>
              <td><?= $peso ?></td>
              <td><?= htmlspecialchars($a['fecha_subida'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
              <td style="text-align:right;">
                <a href="/SystemFntsBro/app/controllers/TareasController.php?action=delete_file&id=<?= (int)$a['id'] ?>&tarea_id=<?= (int)$tarea['id'] ?>&csrf=<?= csrf_token() ?>"
                   onclick="return confirm('¿Eliminar este archivo?')"
                   class="link-warn">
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
