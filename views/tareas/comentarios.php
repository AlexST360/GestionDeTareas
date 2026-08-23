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

<section class="tasks-comments">
    
    <h2>🗨️ Comentarios de la tarea</h2>

    <!-- Botón volver -->
    <a href="/SystemFntsBro/app/controllers/TareasController.php?action=list"
       class="btn-back">⬅ Volver</a>

    <div class="comentarios-wrapper">

        <!-- LISTADO -->
        <?php if ($comentarios && $comentarios->num_rows > 0): ?>
            <?php while($c = $comentarios->fetch_assoc()): ?>
                <div class="comment-item">
                    <div class="comment-meta">
                        <strong><?= htmlspecialchars($c['usuario']) ?></strong>
                        <span><?= htmlspecialchars($c['fecha'] ?? '') ?></span>
                        <a href="/SystemFntsBro/app/controllers/TareasController.php?action=comments_delete&id=<?= $c['id'] ?>&tarea_id=<?= $tarea['id'] ?>&csrf=<?= csrf_token() ?>"
                           onclick="return confirm('¿Eliminar este comentario?')"
                           style="color:#ff6b6b;">Eliminar</a>
                    </div>
                    <div class="comment-text">
                        <?= nl2br(htmlspecialchars($c['comentario'])) ?>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <p style="color:#b5c3d1;">Sin comentarios aún.</p>
        <?php endif; ?>

        <!-- NUEVO COMENTARIO -->
        <form method="POST" action="/SystemFntsBro/app/controllers/TareasController.php?action=comments_add" style="margin-top:20px;">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="tarea_id" value="<?= $tarea['id'] ?>">

            <textarea name="comentario" rows="3" placeholder="Escribe un comentario..." required
                      style="width:100%; background:#111827; border:1px solid #374151; border-radius:8px; padding:10px; color:white;"></textarea>

            <button type="submit" class="btn btn-primary" style="margin-top:8px;">
                Agregar comentario
            </button>
        </form>

    </div>
</section>

<?php include __DIR__ . '/../layouts/footer.php'; ?>


