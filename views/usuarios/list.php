<?php
if (session_status() === PHP_SESSION_NONE) session_start();

// Solo administrador
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
  header('Location: /SystemFntsBro/views/login.php');
  exit;
}

include __DIR__ . '/../layouts/header.php';
?>

<div class="page-wrap">

  <div class="page-header">
    <div>
      <h1 class="page-title"><i class="fa fa-users"></i> Gestión de usuarios</h1>
      <p class="page-subtitle">Total: <?= $usuarios->num_rows ?> usuario<?= $usuarios->num_rows !== 1 ? 's' : '' ?> registrado<?= $usuarios->num_rows !== 1 ? 's' : '' ?></p>
    </div>
    <div class="page-actions">
      <a href="/SystemFntsBro/app/controllers/UsuariosController.php?action=create" class="btn btn-primary">
        <i class="fa fa-user-plus"></i> Nuevo usuario
      </a>
    </div>
  </div>

  <?php if (isset($_GET['msg'])): ?>
    <div class="page-alert <?= $_GET['msg'] === 'ok' ? 'success' : 'error' ?>">
      <?= $_GET['msg'] === 'ok'
        ? '<i class="fa fa-circle-check"></i> Operación realizada correctamente.'
        : '<i class="fa fa-triangle-exclamation"></i> Ocurrió un error al procesar la solicitud.' ?>
    </div>
  <?php endif; ?>

<section class="usuarios-list" style="padding:0;">

  <div class="table-container">
    <table class="table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Nombre</th>
          <th>Email</th>
          <th>Rol</th>
          <th>Creado</th>
          <th style="text-align:center;">Acciones</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($usuarios->num_rows === 0): ?>
          <tr>
            <td colspan="6" style="text-align:center; color:#aaa;">Sin usuarios registrados</td>
          </tr>
        <?php else: ?>
          <?php while ($u = $usuarios->fetch_assoc()): ?>
            <tr>
              <td><?= (int)$u['id'] ?></td>
              <td><?= htmlspecialchars($u['nombre']) ?></td>
              <td><?= htmlspecialchars($u['email']) ?></td>
              <td><?= htmlspecialchars($u['rol']) ?></td>
              <td><?= htmlspecialchars($u['creado_en']) ?></td>
              <td class="acciones">
                <a class="btn-sm btn-edit"
                   href="/SystemFntsBro/app/controllers/UsuariosController.php?action=edit&id=<?= (int)$u['id'] ?>"
                   title="Editar"><i class="fa fa-pen-to-square"></i></a>
                <a class="btn-sm btn-reset"
                   href="/SystemFntsBro/app/controllers/UsuariosController.php?action=reset&id=<?= (int)$u['id'] ?>"
                   title="Restablecer contraseña"><i class="fa fa-key"></i></a>
                <a class="btn-sm btn-delete"
                   href="/SystemFntsBro/app/controllers/UsuariosController.php?action=delete&id=<?= (int)$u['id'] ?>&csrf=<?= csrf_token() ?>"
                   onclick="return confirm('¿Eliminar este usuario?')"
                   title="Eliminar"><i class="fa fa-trash"></i></a>
              </td>
            </tr>
          <?php endwhile; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

</section>
</div><!-- /page-wrap -->

<?php include __DIR__ . '/../layouts/footer.php'; ?>

