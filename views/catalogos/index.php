<?php
// views/catalogos/index.php
// OJO: NO incluir header/footer aquí (lo hace Controller->view)

$rol_id = (int)($_SESSION['rol_id'] ?? 0);
if (!in_array($rol_id, [1,2], true)) {
  echo "<div class='page-wrap'><p style='color:#b3b3b3;'>Sin permisos.</p></div>";
  return;
}
?>

<div class="page-wrap">

  <div class="page-header">
    <div>
      <h1 class="page-title"><i class="fa fa-folder-open"></i> Catálogos</h1>
      <p class="page-subtitle">Gestión de proyectos y grupos del sistema</p>
    </div>
    <div class="page-actions">
      <a class="btn btn-secondary" href="/SystemFntsBro/app/controllers/TareasController.php?action=list">
        <i class="fa fa-arrow-left"></i> Volver
      </a>
    </div>
  </div>

  <?php if (!empty($msg)): ?>
    <div class="page-alert success">
      <i class="fa fa-circle-check"></i> <?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?>
    </div>
  <?php endif; ?>

  <?php if (!empty($err)): ?>
    <div class="page-alert error">
      <i class="fa fa-triangle-exclamation"></i> <?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?>
    </div>
  <?php endif; ?>

  <div class="catalogos-grid">

    <!-- PROYECTOS -->
    <div class="form-card">
      <h3 class="catalogos-card-title">Proyectos</h3>
      <form method="POST" action="/SystemFntsBro/app/controllers/CatalogosController.php?action=create_project" class="catalogos-add-form">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <input type="text" name="nombre" placeholder="Nuevo proyecto..." required>
        <button class="btn btn-primary" type="submit"><i class="fa fa-plus"></i> Agregar</button>
      </form>
      <div class="table-container">
        <table class="table">
          <thead>
            <tr><th>Nombre</th><th>Estado</th><th>Acción</th></tr>
          </thead>
          <tbody>
          <?php if (!$proyectos || $proyectos->num_rows === 0): ?>
            <tr><td colspan="3" style="text-align:center;color:#b3b3b3;">Sin proyectos registrados</td></tr>
          <?php else: ?>
            <?php while($p = $proyectos->fetch_assoc()): ?>
              <tr>
                <td><?= htmlspecialchars($p['nombre'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                <td>
                  <?php if ((int)$p['activo'] === 1): ?>
                    <span class="badge green">Activo</span>
                  <?php else: ?>
                    <span class="badge gray">Inactivo</span>
                  <?php endif; ?>
                </td>
                <td>
                  <form method="POST" action="/SystemFntsBro/app/controllers/CatalogosController.php?action=toggle_project">
                    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                    <button class="btn btn-secondary catalogos-toggle-btn" type="submit">
                      <?= ((int)$p['activo'] === 1) ? 'Desactivar' : 'Activar' ?>
                    </button>
                  </form>
                </td>
              </tr>
            <?php endwhile; ?>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- GRUPOS -->
    <div class="form-card">
      <h3 class="catalogos-card-title">Grupos</h3>
      <form method="POST" action="/SystemFntsBro/app/controllers/CatalogosController.php?action=create_group" class="catalogos-add-form">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <input type="text" name="nombre" placeholder="Nuevo grupo..." required>
        <button class="btn btn-primary" type="submit"><i class="fa fa-plus"></i> Agregar</button>
      </form>
      <div class="table-container">
        <table class="table">
          <thead>
            <tr><th>Nombre</th><th>Estado</th><th>Acción</th></tr>
          </thead>
          <tbody>
          <?php if (!$grupos || $grupos->num_rows === 0): ?>
            <tr><td colspan="3" style="text-align:center;color:#b3b3b3;">Sin grupos registrados</td></tr>
          <?php else: ?>
            <?php while($g = $grupos->fetch_assoc()): ?>
              <tr>
                <td><?= htmlspecialchars($g['nombre'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                <td>
                  <?php if ((int)$g['activo'] === 1): ?>
                    <span class="badge green">Activo</span>
                  <?php else: ?>
                    <span class="badge gray">Inactivo</span>
                  <?php endif; ?>
                </td>
                <td>
                  <form method="POST" action="/SystemFntsBro/app/controllers/CatalogosController.php?action=toggle_group">
                    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                    <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
                    <button class="btn btn-secondary catalogos-toggle-btn" type="submit">
                      <?= ((int)$g['activo'] === 1) ? 'Desactivar' : 'Activar' ?>
                    </button>
                  </form>
                </td>
              </tr>
            <?php endwhile; ?>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

  </div>

</div><!-- /page-wrap -->

<style>
.catalogos-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 20px;
  align-items: start;
}
.catalogos-card-title {
  font-size: 13px;
  font-weight: 700;
  color: #309499;
  text-transform: uppercase;
  letter-spacing: 1px;
  margin: 0 0 14px 0;
}
.catalogos-add-form {
  display: flex;
  gap: 8px;
  margin-bottom: 16px;
}
.catalogos-add-form input[type="text"] {
  flex: 1;
  padding: 9px 12px;
  border-radius: 8px;
  border: 1px solid rgba(48,148,153,0.28);
  background: rgba(12,5,59,.80);
  color: #fff;
  font-family: 'Jost', sans-serif;
  font-size: 14px;
}
.catalogos-add-form input:focus {
  border-color: #309499;
  outline: none;
  box-shadow: 0 0 0 3px rgba(48,148,153,.20);
}
.catalogos-toggle-btn {
  padding: 6px 12px;
  font-size: 13px;
  border-radius: 6px;
}
@media (max-width: 768px) {
  .catalogos-grid { grid-template-columns: 1fr; }
}
</style>
