<?php 
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['usuario_data'])) {
    header('Location: /SystemFntsBro/views/login.php');
    exit;
}

include __DIR__ . '/../layouts/header.php';

// ==========================
// Validación obligatoria
// ==========================
if (!isset($tarea) || !is_array($tarea) || empty($tarea['id'])) {
    die("Error: la tarea no existe.");
}
?>

<link rel="stylesheet" href="/SystemFntsBro/assets/css/tareas-theme.css">
<link rel="stylesheet" href="/SystemFntsBro/assets/css/tareas-detalle.css">

<section class="tasks-files">

    <h2>📎 Archivos adjuntos</h2>

    <!-- Botón volver -->
    <a href="/SystemFntsBro/app/controllers/TareasController.php?action=list"
       class="btn-back">⬅ Volver</a>

    <div class="archivos-wrapper">

        <!-- SUBIR ARCHIVO -->
        <form method="POST" enctype="multipart/form-data"
              action="/SystemFntsBro/app/controllers/TareasController.php?action=upload_file"
              style="margin-bottom:20px;">

            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="tarea_id" value="<?= $tarea['id'] ?>">

            <input type="file" name="archivo" required style="margin-bottom:8px; color:white;">

            <button type="submit" class="btn btn-secondary">Subir archivo</button>

            <p style="color:#b5c3d1; font-size:12px; margin-top:5px;">
                Tipos permitidos: pdf, imágenes, excel, word, ppt, csv, txt (máx. 10 MB)
            </p>
        </form>

        <!-- LISTA -->
        <?php if ($adjuntos && $adjuntos->num_rows > 0): ?>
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
                        $url_publica = "/SystemFntsBro/uploads/tareas/" . $tarea['id'] . "/" . rawurlencode($a['nombre_guardado']);
                        $peso = number_format(($a['tamano'] ?? 0)/1024, 1, ',', '.') . ' KB';
                    ?>
                        <tr>
                            <td><a href="<?= $url_publica ?>" target="_blank"><?= htmlspecialchars($a['nombre_original']) ?></a></td>
                            <td><?= $peso ?></td>
                            <td><?= htmlspecialchars($a['fecha_subida']) ?></td>
                            <td style="text-align:right;">
                                <a href="/SystemFntsBro/app/controllers/TareasController.php?action=delete_file&id=<?= $a['id'] ?>&tarea_id=<?= $tarea['id'] ?>&csrf=<?= csrf_token() ?>"
                                   onclick="return confirm('¿Eliminar este archivo?')"
                                   style="color:#ff6b6b;">Eliminar</a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="color:#b5c3d1;">No hay archivos subidos aún.</p>
        <?php endif; ?>

    </div>

</section>

<?php include __DIR__ . '/../layouts/footer.php'; ?>
