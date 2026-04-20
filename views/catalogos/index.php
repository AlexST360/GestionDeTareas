<?php
// views/catalogos/index.php

$rol_id = (int)($_SESSION['rol_id'] ?? 0);
if (!in_array($rol_id, [1,2], true)) {
  echo "<div class='page-wrap'><p style='color:#b3b3b3;'>Sin permisos.</p></div>";
  return;
}

// Convertir resultados a arrays para poder contar
$listaProyectos = [];
if ($proyectos && $proyectos->num_rows > 0) {
  while ($r = $proyectos->fetch_assoc()) $listaProyectos[] = $r;
}
$listaGrupos = [];
if ($grupos && $grupos->num_rows > 0) {
  while ($r = $grupos->fetch_assoc()) $listaGrupos[] = $r;
}

$pActivos   = count(array_filter($listaProyectos, fn($r) => (int)$r['activo'] === 1));
$pInactivos = count($listaProyectos) - $pActivos;
$gActivos   = count(array_filter($listaGrupos,    fn($r) => (int)$r['activo'] === 1));
$gInactivos = count($listaGrupos)    - $gActivos;
?>

<div class="page-wrap">

  <div class="page-header">
    <div>
      <h1 class="page-title"><i class="fa fa-folder-open"></i> Catálogos</h1>
      <p class="page-subtitle">Gestión de proyectos y grupos del sistema</p>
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

  <div class="cat-grid">

    <!-- ── PROYECTOS ─────────────────────────────────────── -->
    <div class="cat-card">
      <div class="cat-card-head">
        <div class="cat-card-icon" style="background:#FEF9EC; color:#d97706;">
          <i class="fa fa-folder"></i>
        </div>
        <div>
          <div class="cat-card-title">Proyectos</div>
          <div class="cat-card-sub">
            <?= $pActivos ?> activo<?= $pActivos !== 1 ? 's' : '' ?>
            <?php if ($pInactivos > 0): ?> · <?= $pInactivos ?> inactivo<?= $pInactivos !== 1 ? 's' : '' ?><?php endif; ?>
          </div>
        </div>
      </div>

      <form method="POST"
            action="/taskflow/app/controllers/CatalogosController.php?action=create_project"
            class="cat-add-form">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <input type="text" name="nombre" placeholder="Nuevo proyecto..." required>
        <button type="submit" class="cat-add-btn">Agregar</button>
      </form>

      <div class="cat-list">
        <?php if (empty($listaProyectos)): ?>
          <div class="cat-empty">Sin proyectos registrados</div>
        <?php else: ?>
          <?php foreach ($listaProyectos as $p):
            $activo = (int)$p['activo'] === 1;
          ?>
          <div class="cat-row <?= $activo ? '' : 'cat-row-inactive' ?>">
            <span class="cat-row-name"><?= htmlspecialchars($p['nombre'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
            <div class="cat-row-right">
              <span class="cat-status-badge <?= $activo ? 'cat-badge-active' : 'cat-badge-inactive' ?>">
                <?= $activo ? 'Activo' : 'Inactivo' ?>
              </span>
              <form method="POST"
                    action="/taskflow/app/controllers/CatalogosController.php?action=toggle_project"
                    style="margin:0;">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <button type="submit"
                        class="cat-toggle-btn"
                        title="<?= $activo ? 'Desactivar' : 'Activar' ?>">
                  <i class="fa <?= $activo ? 'fa-circle-xmark' : 'fa-rotate-right' ?>"></i>
                </button>
              </form>
            </div>
          </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <!-- ── GRUPOS (Clientes) ──────────────────────────────── -->
    <div class="cat-card">
      <div class="cat-card-head">
        <div class="cat-card-icon" style="background:#EBF5FF; color:#1d4ed8;">
          <i class="fa fa-building"></i>
        </div>
        <div>
          <div class="cat-card-title">Grupos</div>
          <div class="cat-card-sub">
            <?= $gActivos ?> activo<?= $gActivos !== 1 ? 's' : '' ?>
            <?php if ($gInactivos > 0): ?> · <?= $gInactivos ?> inactivo<?= $gInactivos !== 1 ? 's' : '' ?><?php endif; ?>
          </div>
        </div>
      </div>

      <form method="POST"
            action="/taskflow/app/controllers/CatalogosController.php?action=create_group"
            class="cat-add-form">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <input type="text" name="nombre" placeholder="Nuevo grupo..." required>
        <button type="submit" class="cat-add-btn">Agregar</button>
      </form>

      <div class="cat-list">
        <?php if (empty($listaGrupos)): ?>
          <div class="cat-empty">Sin grupos registrados</div>
        <?php else: ?>
          <?php foreach ($listaGrupos as $g):
            $activo = (int)$g['activo'] === 1;
          ?>
          <div class="cat-row <?= $activo ? '' : 'cat-row-inactive' ?>">
            <span class="cat-row-name"><?= htmlspecialchars($g['nombre'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
            <div class="cat-row-right">
              <span class="cat-status-badge <?= $activo ? 'cat-badge-active' : 'cat-badge-inactive' ?>">
                <?= $activo ? 'Activo' : 'Inactivo' ?>
              </span>
              <form method="POST"
                    action="/taskflow/app/controllers/CatalogosController.php?action=toggle_group"
                    style="margin:0;">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
                <button type="submit"
                        class="cat-toggle-btn"
                        title="<?= $activo ? 'Desactivar' : 'Activar' ?>">
                  <i class="fa <?= $activo ? 'fa-circle-xmark' : 'fa-rotate-right' ?>"></i>
                </button>
              </form>
            </div>
          </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

  </div><!-- /cat-grid -->

</div><!-- /page-wrap -->

<style>
.cat-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 20px;
  align-items: start;
}
@media (max-width: 768px) { .cat-grid { grid-template-columns: 1fr; } }

/* Card */
.cat-card {
  background: #fff;
  border: 1.5px solid #D8E2EE;
  border-radius: 14px;
  overflow: hidden;
  box-shadow: 0 1px 4px rgba(26,43,94,0.07);
}

/* Cabecera del card */
.cat-card-head {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 18px 20px 14px;
  border-bottom: 1px solid #D8E2EE;
}
.cat-card-icon {
  width: 38px; height: 38px;
  border-radius: 9px;
  display: flex; align-items: center; justify-content: center;
  font-size: 16px; flex-shrink: 0;
}
.cat-card-title {
  font-size: 15px; font-weight: 700; color: #0f1e3d;
  font-family: 'Jost', sans-serif;
}
.cat-card-sub {
  font-size: 12px; color: #8899bb; margin-top: 1px;
  font-family: 'Jost', sans-serif;
}

/* Formulario agregar */
.cat-add-form {
  display: flex;
  gap: 8px;
  padding: 14px 16px;
  border-bottom: 1px solid #D8E2EE;
  background: #F8FAFC;
}
.cat-add-form input[type="text"] {
  flex: 1;
  padding: 8px 12px;
  border: 1.5px solid #D8E2EE;
  border-radius: 7px;
  background: #fff;
  font-family: 'Jost', sans-serif;
  font-size: 13.5px;
  color: #0f1e3d;
  outline: none;
  transition: border-color 0.15s;
}
.cat-add-form input[type="text"]::placeholder { color: #aab8cc; }
.cat-add-form input[type="text"]:focus { border-color: #2ec4b6; box-shadow: 0 0 0 3px rgba(46,196,182,0.08); }
.cat-add-btn {
  padding: 8px 20px;
  background: #2ec4b6; color: #fff;
  border: none; border-radius: 7px;
  font-family: 'Jost', sans-serif;
  font-size: 13.5px; font-weight: 600;
  cursor: pointer; white-space: nowrap;
  transition: background 0.15s;
  box-shadow: 0 2px 6px rgba(46,196,182,0.25);
}
.cat-add-btn:hover { background: #1fa99d; }

/* Lista de items */
.cat-list { padding: 4px 0; }
.cat-empty { padding: 20px; text-align: center; color: #8899bb; font-size: 13.5px; }

/* Fila */
.cat-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 11px 16px;
  border-bottom: 1px solid #EEF2F7;
  transition: background 0.1s;
}
.cat-row:last-child { border-bottom: none; }
.cat-row:hover { background: #F8FAFC; }
.cat-row-inactive .cat-row-name { color: #aab8cc !important; }

.cat-row-name {
  font-size: 13.5px; font-weight: 500; color: #0f1e3d;
  font-family: 'Jost', sans-serif;
  flex: 1; min-width: 0;
}
.cat-row-right {
  display: flex; align-items: center; gap: 8px; flex-shrink: 0;
}

/* Badge activo/inactivo */
.cat-status-badge {
  display: inline-flex; align-items: center;
  padding: 5px 14px; border-radius: 20px;
  font-size: 13px; font-weight: 600;
  font-family: 'Jost', sans-serif; white-space: nowrap;
  letter-spacing: 0.1px;
}
.cat-badge-active  { background: #2ec4b6; color: #fff; border: 1.5px solid #1fa99d; }
.cat-badge-inactive{ background: #8899bb; color: #fff; border: 1.5px solid #6b7fa0; }

/* Botón toggle icono */
.cat-toggle-btn {
  width: 34px; height: 34px;
  border-radius: 50%;
  border: 1.5px solid #D8E2EE;
  background: #fff;
  display: flex; align-items: center; justify-content: center;
  cursor: pointer; color: #8899bb; font-size: 15px;
  transition: all 0.15s;
  flex-shrink: 0;
}
.cat-toggle-btn:hover { border-color: #2ec4b6; color: #2ec4b6; background: rgba(46,196,182,0.08); }

/* Fila un poco más alta para que respire */
.cat-row { padding: 13px 16px; }
</style>
