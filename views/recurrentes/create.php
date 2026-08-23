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

// Normaliza usuarios a array para JS de subtareas
$usuariosArr = is_array($usuarios ?? null) ? $usuarios : [];
$paquetesArr = is_array($paquetes ?? null) ? $paquetes : [];
?>
<link rel="stylesheet" href="<?= $BASE ?>/assets/css/recurrentes.css?v=16">

<div class="page-wrap">

  <div class="page-header">
    <div>
      <h1 class="page-title"><i class="fa fa-rotate"></i> Nueva tarea recurrente</h1>
      <p class="page-subtitle">Define la plantilla y el primer ciclo se crea automáticamente</p>
    </div>
    <div class="page-actions">
      <a href="<?= $BASE ?>/app/controllers/RecurrentesController.php?action=list" class="btn btn-outline">
        <i class="fa fa-arrow-left"></i> Volver
      </a>
    </div>
  </div>

  <section class="tasks-form">
    <div class="form-card">
      <form method="POST" action="<?= $BASE ?>/app/controllers/RecurrentesController.php?action=store" id="rec-create-form">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">

        <div class="form-grid">

          <!-- PROYECTO -->
          <div class="form-group">
            <label><i class="fa fa-folder"></i> Proyecto</label>
            <select name="proyecto_id" required>
              <option value="">— Seleccionar proyecto —</option>
              <?php if (!empty($proyectos) && $proyectos instanceof mysqli_result): ?>
                <?php while ($p = $proyectos->fetch_assoc()): ?>
                  <option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endwhile; ?>
              <?php endif; ?>
            </select>
          </div>

          <!-- GRUPO -->
          <div class="form-group">
            <label><i class="fa fa-tag"></i> Grupo</label>
            <select name="grupo_id">
              <option value="">— Seleccionar grupo —</option>
              <?php if (!empty($grupos) && $grupos instanceof mysqli_result): ?>
                <?php while ($g = $grupos->fetch_assoc()): ?>
                  <option value="<?= (int)$g['id'] ?>"><?= htmlspecialchars($g['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endwhile; ?>
              <?php endif; ?>
            </select>
          </div>

          <!-- DESCRIPCIÓN (es el nombre visible de la tarea) -->
          <div class="form-group" style="grid-column:1 / -1;">
            <label><i class="fa fa-align-left"></i> Descripción</label>
            <input type="text" name="nombre" placeholder="Ej. Revisión F29 — Montoya" required>
          </div>

          <!-- PAQUETE DE SUBTAREAS (Sección 3.2) -->
          <div class="form-group" style="grid-column:1 / -1;">
            <label><i class="fa fa-box-archive"></i> Paquete de subtareas <span style="font-weight:400;color:var(--text-muted);">(opcional)</span></label>
            <div class="paq-select-row">
              <select name="paquete_id" id="rec-paquete">
                <option value="">— Sin paquete, armar subtareas manualmente —</option>
                <?php foreach ($paquetesArr as $pq): ?>
                  <option value="<?= (int)$pq['id'] ?>">
                    <?= htmlspecialchars($pq['nombre'], ENT_QUOTES, 'UTF-8') ?> (<?= (int)$pq['total_subtareas'] ?> subtareas)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="paq-preview" id="paq-preview">
              <div>Al crear la tarea, se generará este checklist inicial (editable luego desde el detalle):</div>
              <ul id="paq-preview-list"></ul>
            </div>
          </div>

          <!-- Contenedor oculto: aquí se inyectan sub_nombre[] al elegir un paquete -->
          <div id="paq-subs-hidden" style="display:none;"></div>

          <!-- ASIGNADO A -->
          <div class="form-group">
            <label><i class="fa fa-user"></i> Asignado a</label>
            <select name="encargado_id" id="rec-encargado" required>
              <option value="">— Seleccionar encargado —</option>
              <?php foreach ($usuariosArr as $u): ?>
                <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- PRIORIDAD -->
          <div class="form-group">
            <label><i class="fa fa-flag"></i> Prioridad</label>
            <select name="prioridad">
              <?php foreach (['Normal', 'Importante', 'Alta'] as $pr): ?>
                <option value="<?= $pr ?>"><?= $pr ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- PARTICIPANTES -->
          <div class="form-group" style="grid-column:1 / -1;">
            <label><i class="fa fa-users"></i> Participantes</label>

            <!-- Select oculto — envía los valores al servidor -->
            <select name="participantes[]" multiple id="participantes-select" style="display:none;">
              <?php foreach ($usuariosArr as $u): ?>
                <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
              <?php endforeach; ?>
            </select>

            <!-- Pills clickeables -->
            <div class="participantes-pills" id="participantes-pills">
              <?php foreach ($usuariosArr as $u): ?>
                <button type="button" class="pill-user" data-uid="<?= (int)$u['id'] ?>">
                  <i class="fa fa-check pill-check"></i>
                  <?= htmlspecialchars($u['nombre'], ENT_QUOTES, 'UTF-8') ?>
                </button>
              <?php endforeach; ?>
            </div>

            <small class="participantes-resumen">
              <b>Seleccionados:</b> <span id="participantes-texto">ninguno</span>
            </small>
          </div>

        </div>

        <!-- RECURRENCIA (estilo prototipo) -->
        <div class="rec-box">
          <div class="rec-box-title">
            <i class="fa fa-rotate" style="font-size:13px;"></i>
            Recurrencia
          </div>
          <p class="rec-pregunta">¿Con qué frecuencia se repite esta tarea?</p>

          <input type="hidden" name="frecuencia" id="rec-frecuencia" value="mensual">

          <div class="freq-opts" id="freq-opts">
            <?php foreach ($etiquetaFrecuencia as $val => $lbl): ?>
              <button type="button"
                      class="freq-btn<?= $val === 'mensual' ? ' sel' : '' ?>"
                      data-freq="<?= $val ?>"><?= $lbl ?></button>
            <?php endforeach; ?>
          </div>

          <div class="rec-cfg">
            <div class="rec-cfg-label">¿Cuándo inicia el primer ciclo?</div>
            <div class="rec-cfg-row">
              <label>El</label>
              <input type="date" name="fecha_inicio" id="rec-fecha-inicio" required>
              <label>con una duración de</label>
              <input type="number" name="duracion_dias" id="rec-duracion" min="1" value="30" required>
              <label>días por ciclo</label>
            </div>
          </div>

          <div class="rec-preview" id="rec-preview">
            <i class="fa fa-circle-info rec-preview-icon"></i>
            <div id="rec-preview-body">Selecciona la fecha de inicio para ver las próximas instancias.</div>
          </div>
        </div>

        <div class="form-actions">
          <button class="btn btn-primary" type="submit" id="rec-create-submit"><i class="fa fa-check"></i> Crear tarea recurrente</button>
          <a class="btn btn-outline" href="<?= $BASE ?>/app/controllers/RecurrentesController.php?action=list">Cancelar</a>
        </div>

      </form>
    </div>
  </section>

</div><!-- /page-wrap -->

<script>
(function(){
  var BASE = '<?= $BASE ?>';

  // ── Participantes (pills) ──────────────────────────────────
  var pills    = document.getElementById('participantes-pills');
  var sel      = document.getElementById('participantes-select');
  var resumen  = document.getElementById('participantes-texto');
  var encSelect = document.getElementById('rec-encargado');

  function syncParticipantes() {
    if (!pills || !sel) return;
    var activos = pills.querySelectorAll('.pill-user.activo');
    Array.prototype.forEach.call(sel.options, function(o){ o.selected = false; });
    var names = [];
    activos.forEach(function(btn){
      var uid = btn.dataset.uid;
      var opt = sel.querySelector('option[value="' + uid + '"]');
      if (opt) { opt.selected = true; names.push(btn.textContent.trim()); }
    });
    resumen.textContent = names.length ? names.join(', ') : 'ninguno';
  }

  if (pills) {
    pills.addEventListener('click', function(e){
      var btn = e.target.closest('.pill-user');
      if (!btn) return;
      btn.classList.toggle('activo');
      syncParticipantes();
    });
  }

  // Evita que el "Asignado a" quede también como participante (visual)
  if (encSelect) {
    encSelect.addEventListener('change', function(){
      var encId = encSelect.value;
      pills && pills.querySelectorAll('.pill-user').forEach(function(btn){
        if (btn.dataset.uid === encId) {
          btn.classList.remove('activo');
          btn.style.display = 'none';
        } else {
          btn.style.display = '';
        }
      });
      syncParticipantes();
    });
  }

  // ── Recurrencia: botones de frecuencia + preview ───────────
  var freqInput   = document.getElementById('rec-frecuencia');
  var freqOpts    = document.getElementById('freq-opts');
  var fechaInicio = document.getElementById('rec-fecha-inicio');
  var duracion    = document.getElementById('rec-duracion');
  var prevBody    = document.getElementById('rec-preview-body');

  // Duración sugerida por frecuencia (editable después)
  var duracionSugerida = {
    diaria: 1, semanal: 7, quincenal: 14, mensual: 30,
    trimestral: 90, semestral: 180, anual: 365
  };
  var patronTexto = {
    diaria:     'Se repite <strong>cada día</strong>',
    semanal:    'Se repite <strong>cada semana</strong>',
    quincenal:  'Se repite <strong>cada 15 días</strong>',
    mensual:    'Se repite <strong>cada mes</strong>',
    trimestral: 'Se repite <strong>cada 3 meses</strong>',
    semestral:  'Se repite <strong>cada 6 meses</strong>',
    anual:      'Se repite <strong>cada año</strong>'
  };

  function pad2(n){ return n < 10 ? '0' + n : String(n); }
  function fmt(d){ return pad2(d.getDate()) + '/' + pad2(d.getMonth() + 1) + '/' + d.getFullYear(); }

  function recRender() {
    if (!prevBody) return;
    var freq   = freqInput.value;
    var dur    = Math.max(1, parseInt(duracion.value) || 1);
    var patron = patronTexto[freq] || '';

    // Si la duración no coincide con la sugerida, decir la verdad: manda la duración
    if (duracionSugerida[freq] && dur !== duracionSugerida[freq]) {
      patron = 'Se repite <strong>cada ' + (dur === 1 ? 'día' : dur + ' días') + '</strong>'
             + ' <span style="font-size:11.5px;color:var(--text-muted);">(duración personalizada)</span>';
    }

    var val = fechaInicio.value;
    if (!val) {
      prevBody.innerHTML = patron + '<div style="margin-top:6px;font-size:12px;color:var(--text-muted);">Selecciona la fecha de inicio para ver las próximas instancias.</div>';
      return;
    }

    // Cada ciclo dura `dur` días y el siguiente empieza al día siguiente de terminar
    // (misma lógica que el backend: inicio → inicio+dur-1, siguiente = fin+1)
    var parts = val.split('-');
    var d = new Date(parseInt(parts[0]), parseInt(parts[1]) - 1, parseInt(parts[2]));
    var pills = [];
    for (var i = 0; i < 3; i++) {
      var fin = new Date(d.getTime());
      fin.setDate(fin.getDate() + dur - 1);
      pills.push('<span class="rec-date-pill">' + fmt(d) + (dur > 1 ? ' → ' + fmt(fin) : '') + '</span>');
      d = new Date(fin.getTime());
      d.setDate(d.getDate() + 1);
    }

    prevBody.innerHTML = patron
      + '<div class="rec-preview-dates">'
      + '<span style="font-size:12px;color:var(--text-muted);">Próximos ciclos:</span>'
      + pills.join('<span class="rec-date-sep">·</span>')
      + '<span style="color:var(--text-muted);font-size:13px;">…</span>'
      + '</div>';
  }

  if (freqOpts) {
    freqOpts.addEventListener('click', function(e){
      var btn = e.target.closest('.freq-btn');
      if (!btn) return;
      freqOpts.querySelectorAll('.freq-btn').forEach(function(b){ b.classList.remove('sel'); });
      btn.classList.add('sel');
      freqInput.value = btn.dataset.freq;
      if (duracionSugerida[btn.dataset.freq]) duracion.value = duracionSugerida[btn.dataset.freq];
      recRender();
    });
  }
  if (fechaInicio) fechaInicio.addEventListener('change', recRender);
  if (duracion)    duracion.addEventListener('input', recRender);
  recRender();

  // ── Paquete de subtareas (Sección 3.2): al elegir uno, se
  // consultan sus subtareas y se inyectan como sub_nombre[] ocultos
  // para que store() las use exactamente igual que si se hubieran
  // escrito a mano — no cambia nada del backend de creación.
  var paqueteSelect = document.getElementById('rec-paquete');
  var paqPreview     = document.getElementById('paq-preview');
  var paqPreviewList = document.getElementById('paq-preview-list');
  var paqHidden       = document.getElementById('paq-subs-hidden');
  var createForm      = document.getElementById('rec-create-form');
  var submitBtn        = document.getElementById('rec-create-submit');
  var submitBtnHtml     = submitBtn ? submitBtn.innerHTML : '';

  // Evita el "race condition": si el usuario elige un paquete y da clic en
  // Crear antes de que termine de llegar la respuesta del servidor, el
  // formulario se enviaría SIN las subtareas (bug reportado). Mientras
  // haya una carga de paquete pendiente, se bloquea el envío.
  var cargandoPaquete = false;

  function limpiarPaqueteHidden() {
    paqHidden.innerHTML = '';
    paqPreview.classList.remove('visible');
    paqPreviewList.innerHTML = '';
  }

  function setCargandoPaquete(on) {
    cargandoPaquete = on;
    if (!submitBtn) return;
    submitBtn.disabled = on;
    submitBtn.innerHTML = on
      ? '<i class="fa fa-spinner fa-spin"></i> Cargando subtareas del paquete…'
      : submitBtnHtml;
  }

  if (paqueteSelect) {
    paqueteSelect.addEventListener('change', function(){
      var id = paqueteSelect.value;
      limpiarPaqueteHidden();
      if (!id) return;

      setCargandoPaquete(true);
      fetch(BASE + '/app/controllers/RecurrentesController.php?action=ajax_paquete_subs&id=' + id)
        .then(function(r){ return r.json(); })
        .then(function(data){
          if (!data.ok) { alert(data.msg || 'No se pudo cargar el paquete'); paqueteSelect.value = ''; return; }

          // El paquete solo aporta subtareas — la frecuencia/duración del ciclo
          // la define siempre esta tarea recurrente, nunca el paquete.

          // Inyectar subtareas ocultas (mismo formato que el form manual: sub_nombre[])
          data.subtareas.forEach(function(nombre){
            var inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'sub_nombre[]';
            inp.value = nombre;
            paqHidden.appendChild(inp);
          });

          // Preview visible para el usuario
          if (data.subtareas.length) {
            paqPreviewList.innerHTML = data.subtareas.map(function(n){ return '<li>' + n.replace(/</g,'&lt;') + '</li>'; }).join('');
            paqPreview.classList.add('visible');
          }
        })
        .catch(function(){ alert('Error de red al cargar el paquete. Vuelve a seleccionarlo antes de crear la tarea.'); paqueteSelect.value = ''; })
        .finally(function(){ setCargandoPaquete(false); });
    });
  }

  // Cinturón de seguridad: si por lo que sea el submit ocurre mientras
  // la carga sigue en curso, se detiene en vez de mandar el form incompleto.
  if (createForm) {
    createForm.addEventListener('submit', function(e){
      if (cargandoPaquete) {
        e.preventDefault();
        alert('Espera un momento — todavía se están cargando las subtareas del paquete elegido.');
      }
    });
  }
})();
</script>
