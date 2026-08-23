<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['usuario_data'])) {
    header('Location: /SystemFntsBro/views/login.php'); exit;
}

$BASE   = defined('BASE_URL') ? BASE_URL : '/SystemFntsBro';
$rol_id = (int)($_SESSION['rol_id'] ?? 0);
$pid    = (int)$paquete['id'];
?>
<link rel="stylesheet" href="<?= $BASE ?>/assets/css/recurrentes.css?v=16">

<div class="page-wrap">

  <div class="page-header">
    <div>
      <h1 class="page-title">
        <i class="fa fa-box-archive"></i> <?= htmlspecialchars($paquete['nombre'], ENT_QUOTES, 'UTF-8') ?>
      </h1>
      <p class="page-subtitle">Editar datos del paquete y su catálogo de subtareas</p>
    </div>
    <div class="page-actions">
      <a href="<?= $BASE ?>/app/controllers/RecurrentesController.php?action=paquetes" class="btn btn-outline">
        <i class="fa fa-arrow-left"></i> Volver a Paquetes
      </a>
    </div>
  </div>

  <div class="rec-det-grid">

    <!-- ── COLUMNA IZQUIERDA: subtareas del catálogo ─────────── -->
    <div class="form-card" style="padding:22px 24px;">
      <div class="det-titulo-seccion" style="margin-bottom:16px;">
        <i class="fa fa-list-check" style="font-size:10px;margin-right:4px;"></i>
        Subtareas del paquete
      </div>

      <?php if (empty($paquete['subtareas'])): ?>
        <p style="font-size:13px;color:var(--text-muted);text-align:center;padding:24px 0;">
          Este paquete todavía no tiene subtareas.
        </p>
      <?php else: ?>
        <div id="paq-sub-list">
          <?php foreach ($paquete['subtareas'] as $i => $sub): ?>
            <div class="paq-sub-row" id="paq-sub-<?= (int)$sub['id'] ?>">
              <span class="paq-sub-num"><?= $i + 1 ?></span>
              <span class="paq-sub-nombre" contenteditable="true"
                    data-original="<?= htmlspecialchars($sub['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                    onblur="guardarSubtarea(<?= (int)$sub['id'] ?>, this)"
                    onkeydown="if(event.key==='Enter'){event.preventDefault();this.blur();}"
                    ><?= htmlspecialchars($sub['nombre'], ENT_QUOTES, 'UTF-8') ?></span>
              <button class="btn-accion del" title="Quitar del catálogo"
                      onclick="eliminarSubtareaPaquete(<?= (int)$sub['id'] ?>, this)"
                      style="width:26px;height:26px;font-size:11px;flex-shrink:0;">
                <i class="fa fa-trash"></i>
              </button>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div style="margin-top:14px;padding-top:14px;border-top:1.5px solid var(--border);">
        <div style="display:flex;gap:8px;">
          <input type="text" id="nueva-sub-paq" placeholder="Nombre de la nueva subtarea…"
                 style="flex:1;height:38px;padding:0 12px;border:1.5px solid var(--border);
                        border-radius:6px;background:var(--bg-input);font-family:'Jost',sans-serif;
                        font-size:13px;color:var(--text-primary);outline:none;"
                 onkeydown="if(event.key==='Enter'){event.preventDefault();crearSubtareaPaquete();}">
          <button onclick="crearSubtareaPaquete()" class="btn btn-primary btn-sm" style="height:38px;">
            <i class="fa fa-plus"></i> Agregar
          </button>
        </div>
        <div style="font-size:11.5px;color:var(--text-muted);margin-top:7px;">
          Los cambios aquí solo afectan al catálogo — no modifican tareas recurrentes ya creadas con este paquete.
        </div>
      </div>
    </div><!-- /col izquierda -->

    <!-- ── COLUMNA DERECHA: datos del paquete ────────────────── -->
    <div style="display:flex;flex-direction:column;gap:14px;">
      <div class="form-card" style="padding:20px 22px;">
        <div class="det-titulo-seccion" style="margin-bottom:14px;">
          <i class="fa fa-pen" style="font-size:10px;margin-right:4px;"></i> Datos del paquete
        </div>
        <form method="POST" action="<?= $BASE ?>/app/controllers/RecurrentesController.php?action=paquete_editar">
          <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
          <input type="hidden" name="id" value="<?= $pid ?>">

          <div class="form-group" style="margin-bottom:12px;">
            <label>Nombre</label>
            <input type="text" name="nombre" value="<?= htmlspecialchars($paquete['nombre'], ENT_QUOTES, 'UTF-8') ?>" required>
          </div>
          <div class="form-group" style="margin-bottom:16px;">
            <label>Descripción</label>
            <input type="text" name="descripcion" value="<?= htmlspecialchars($paquete['descripcion'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
          </div>

          <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;">
            <i class="fa fa-check"></i> Guardar cambios
          </button>
        </form>
      </div>

      <div class="form-card" style="padding:16px 18px;">
        <div style="font-size:12.5px;color:var(--text-secondary);line-height:1.6;">
          <i class="fa fa-circle-info" style="color:var(--accent-dark);margin-right:5px;"></i>
          Este paquete está disponible en el selector al <strong>crear una nueva tarea recurrente</strong>.
          Al elegirlo, sus subtareas se copian como checklist inicial — desde ahí se pueden
          seguir editando, desactivar o reasignar por ciclo, igual que cualquier subtarea recurrente.
        </div>
      </div>
    </div>
  </div>

</div><!-- /page-wrap -->

<script>
(function(){
  var BASE = '<?= $BASE ?>';

  window.crearSubtareaPaquete = function() {
    var input = document.getElementById('nueva-sub-paq');
    var nombre = input.value.trim();
    if (!nombre) return;

    fetch(BASE + '/app/controllers/RecurrentesController.php?action=ajax_paquete_sub_crear', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'paquete_id=<?= $pid ?>&nombre=' + encodeURIComponent(nombre)
    })
    .then(function(r){ return r.json(); })
    .then(function(data){
      if (data.ok) { window.location.reload(); }
      else { alert(data.msg || 'Error al agregar'); }
    })
    .catch(function(){ alert('Error de red.'); });
  };

  window.guardarSubtarea = function(subId, el) {
    var nuevo = el.textContent.trim();
    var original = el.dataset.original;
    if (nuevo === '' ) { el.textContent = original; return; }
    if (nuevo === original) return;

    fetch(BASE + '/app/controllers/RecurrentesController.php?action=ajax_paquete_sub_editar', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'sub_id=' + subId + '&nombre=' + encodeURIComponent(nuevo)
    })
    .then(function(r){ return r.json(); })
    .then(function(data){
      if (data.ok) { el.dataset.original = nuevo; }
      else { el.textContent = original; alert('No se pudo guardar.'); }
    })
    .catch(function(){ el.textContent = original; alert('Error de red.'); });
  };

  window.eliminarSubtareaPaquete = function(subId, btn) {
    if (!confirm('¿Quitar esta subtarea del catálogo del paquete?')) return;
    btn.disabled = true;
    fetch(BASE + '/app/controllers/RecurrentesController.php?action=ajax_paquete_sub_eliminar', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'sub_id=' + subId
    })
    .then(function(r){ return r.json(); })
    .then(function(data){
      if (data.ok) {
        var row = document.getElementById('paq-sub-' + subId);
        if (row) row.remove();
      } else { alert(data.msg || 'Error al eliminar'); btn.disabled = false; }
    })
    .catch(function(){ alert('Error de red.'); btn.disabled = false; });
  };
})();
</script>
