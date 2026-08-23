<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['usuario_data'])) {
    header('Location: /SystemFntsBro/views/login.php'); exit;
}

$BASE   = defined('BASE_URL') ? BASE_URL : '/SystemFntsBro';
$rol_id = (int)($_SESSION['rol_id'] ?? 0);

$etiquetaFrecuencia = [
    'diaria'      => 'Diaria',
    'semanal'     => 'Semanal',
    'quincenal'   => 'Quincenal',
    'mensual'     => 'Mensual',
    'trimestral'  => 'Trimestral',
    'semestral'   => 'Semestral',
    'anual'       => 'Anual',
];

$paquetesArr = is_array($paquetes ?? null) ? $paquetes : [];
?>
<link rel="stylesheet" href="<?= $BASE ?>/assets/css/recurrentes.css?v=16">

<div class="page-wrap">

  <div class="page-header">
    <div>
      <h1 class="page-title"><i class="fa fa-box-archive"></i> Paquetes de Tareas Recurrentes</h1>
      <p class="page-subtitle">Catálogo administrable de subtareas predefinidas — se aplican al crear una tarea recurrente</p>
    </div>
    <div class="page-actions">
      <a href="<?= $BASE ?>/app/controllers/RecurrentesController.php?action=list" class="btn btn-outline">
        <i class="fa fa-arrow-left"></i> Volver a Recurrentes
      </a>
      <button class="btn btn-primary" onclick="abrirModalNuevoPaquete()">
        <i class="fa fa-plus"></i> Nuevo paquete
      </button>
    </div>
  </div>

  <?php if (empty($paquetesArr)): ?>
    <div class="rec-empty">
      <i class="fa fa-box-archive"></i>
      <p>Todavía no hay paquetes creados. Crea el primero para reutilizar sus subtareas al crear tareas recurrentes.</p>
    </div>
  <?php else: ?>
    <div class="paq-grid">
      <?php foreach ($paquetesArr as $p): ?>
        <?php
          $pid    = (int)$p['id'];
          $activo = (bool)$p['activo'];
        ?>
        <div class="paq-card <?= $activo ? '' : 'inactivo' ?>" id="paq-card-<?= $pid ?>">
          <div class="paq-card-hd">
            <div class="paq-icon"><i class="fa fa-box-archive"></i></div>
            <?php if (!$activo): ?>
              <span class="paq-badge-inactivo">Inactivo</span>
            <?php endif; ?>
          </div>
          <div class="paq-nombre"><?= htmlspecialchars($p['nombre'], ENT_QUOTES, 'UTF-8') ?></div>
          <div class="paq-desc"><?= htmlspecialchars($p['descripcion'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
          <div class="paq-foot">
            <span class="paq-count">
              <i class="fa fa-list-check" style="font-size:10px;"></i>
              <?= (int)$p['total_subtareas'] ?> subtarea<?= (int)$p['total_subtareas'] !== 1 ? 's' : '' ?>
            </span>
            <div style="display:flex;gap:6px;">
              <a href="<?= $BASE ?>/app/controllers/RecurrentesController.php?action=paquete_detalle&id=<?= $pid ?>"
                 class="btn-accion ver" title="Ver / editar subtareas">
                <i class="fa fa-pen"></i>
              </a>
              <button class="btn-accion" title="<?= $activo ? 'Desactivar' : 'Activar' ?>"
                      onclick="toggleActivoPaquete(<?= $pid ?>, this)">
                <i class="fa <?= $activo ? 'fa-eye-slash' : 'fa-eye' ?>"></i>
              </button>
              <button class="btn-accion del" title="Eliminar paquete"
                      onclick="eliminarPaquete(<?= $pid ?>, '<?= htmlspecialchars(addslashes($p['nombre']), ENT_QUOTES, 'UTF-8') ?>', this)">
                <i class="fa fa-trash"></i>
              </button>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

</div><!-- /page-wrap -->

<!-- ══ MODAL: NUEVO PAQUETE ══ -->
<div class="rec-modal-bg" id="modal-nuevo-paquete">
  <div class="rec-modal-box">
    <div class="rec-modal-hd">
      <h3><i class="fa fa-box-archive" style="color:var(--accent);margin-right:8px;"></i> Nuevo paquete</h3>
      <button onclick="cerrarModal('modal-nuevo-paquete')"
              style="background:none;border:1px solid var(--border);border-radius:6px;
                     width:30px;height:30px;cursor:pointer;font-size:16px;
                     color:var(--text-muted);line-height:1;">×</button>
    </div>
    <form method="POST" action="<?= $BASE ?>/app/controllers/RecurrentesController.php?action=paquete_store">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <div class="rec-modal-bd">
        <div class="form-group" style="margin-bottom:14px;">
          <label>Nombre del paquete</label>
          <input type="text" name="nombre" placeholder="Ej. Contabilidad" required>
        </div>
        <div class="form-group" style="margin-bottom:16px;">
          <label>Descripción (opcional)</label>
          <input type="text" name="descripcion" placeholder="Ej. Cierre contable mensual">
        </div>

        <div style="font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:var(--text-muted);margin-bottom:10px;">
          Subtareas del paquete
        </div>
        <div id="np-subs"></div>
        <button type="button" class="rec-sub-add-btn" id="np-sub-add">
          <i class="fa fa-plus" style="font-size:10px;"></i> Agregar subtarea
        </button>
      </div>
      <div class="rec-modal-ft">
        <button type="button" onclick="cerrarModal('modal-nuevo-paquete')" class="btn btn-outline">Cancelar</button>
        <button type="submit" class="btn btn-primary"><i class="fa fa-check"></i> Crear paquete</button>
      </div>
    </form>
  </div>
</div>

<script>
(function(){
  var BASE = '<?= $BASE ?>';

  window.cerrarModal = function(id) { document.getElementById(id).classList.remove('open'); };
  document.querySelectorAll('.rec-modal-bg').forEach(function(bg){
    bg.addEventListener('click', function(e){ if (e.target === bg) bg.classList.remove('open'); });
  });

  window.abrirModalNuevoPaquete = function() {
    document.getElementById('modal-nuevo-paquete').classList.add('open');
  };

  // ── Filas de subtarea del formulario "Nuevo paquete" ────────
  var wrap = document.getElementById('np-subs');
  var addBtn = document.getElementById('np-sub-add');
  function addRow(valor) {
    var row = document.createElement('div');
    row.className = 'rec-create-sub-row';
    row.style.gridTemplateColumns = '1fr 36px';
    row.innerHTML =
      '<input type="text" name="sub_nombre[]" placeholder="Nombre de la subtarea…" value="' + (valor ? valor.replace(/"/g,'&quot;') : '') + '">' +
      '<button type="button" class="rec-create-sub-del" title="Quitar"><i class="fa fa-xmark"></i></button>';
    wrap.appendChild(row);
    row.querySelector('.rec-create-sub-del').addEventListener('click', function(){ row.remove(); });
  }
  addBtn.addEventListener('click', function(){ addRow(); });
  addRow(); addRow();

  // ── Activar / desactivar paquete ────────────────────────────
  window.toggleActivoPaquete = function(id, btn) {
    btn.disabled = true;
    fetch(BASE + '/app/controllers/RecurrentesController.php?action=ajax_paquete_activo', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'paquete_id=' + id
    })
    .then(function(r){ return r.json(); })
    .then(function(data){
      if (data.ok) { window.location.reload(); }
      else { alert(data.msg || 'Error'); btn.disabled = false; }
    })
    .catch(function(){ alert('Error de red.'); btn.disabled = false; });
  };

  // ── Eliminar paquete ─────────────────────────────────────────
  window.eliminarPaquete = function(id, nombre, btn) {
    if (!confirm('¿Eliminar el paquete "' + nombre + '"?\n\nEsto no afecta las tareas recurrentes ya creadas con este paquete, solo deja de ofrecerse para nuevas.')) return;
    btn.disabled = true;
    fetch(BASE + '/app/controllers/RecurrentesController.php?action=ajax_paquete_eliminar', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'paquete_id=' + id
    })
    .then(function(r){ return r.json(); })
    .then(function(data){
      if (data.ok) {
        var card = document.getElementById('paq-card-' + id);
        if (card) card.remove();
      } else { alert(data.msg || 'Error al eliminar'); btn.disabled = false; }
    })
    .catch(function(){ alert('Error de red.'); btn.disabled = false; });
  };
})();
</script>
