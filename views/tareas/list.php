<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['usuario_data'])) {
  header('Location: /SystemFntsBro/views/login.php');
  exit;
}

// Aseguramos que $view exista (por si acaso)
$view = $view ?? ($_GET['view'] ?? 'activas');

// Fallback por si el controller aún no lo pasa
$unreadCounts   = $unreadCounts   ?? [];
$unreadAdjuntos = $unreadAdjuntos ?? [];
?>
<div class="page-wrap">

<div class="page-header">
  <div>
    <h1 class="page-title"><i class="fa fa-list-check"></i> Gestión de Tareas</h1>
    <p class="page-subtitle">Listado de tareas asignadas y en curso</p>
  </div>
  <div class="page-actions">
    <a href="/SystemFntsBro/app/controllers/RecurrentesController.php?action=list" class="btn btn-outline">
      <i class="fa fa-rotate"></i> Recurrentes
    </a>
    <a href="/SystemFntsBro/app/controllers/TareasController.php?action=create" class="btn btn-primary">
      <i class="fa fa-plus"></i> Nueva tarea
    </a>
  </div>
</div>

<!-- Botones vista: Activas / Terminadas -->
<div class="tareas-filtros-estado">
  <a href="/SystemFntsBro/app/controllers/TareasController.php?action=list&view=activas"
     class="btn-filtro-estado <?= ($view === 'activas') ? 'activo' : '' ?>">
    Tareas activas
  </a>

  <a href="/SystemFntsBro/app/controllers/TareasController.php?action=list&view=terminadas"
     class="btn-filtro-estado <?= ($view === 'terminadas') ? 'activo' : '' ?>">
    Terminadas
  </a>
</div>

<?php if (isset($resumen) && $resumen instanceof mysqli_result && $resumen->num_rows > 0): ?>
  <div class="resumen-proyectos">
    <h3>Proyectos</h3>
    <div class="proyectos-grid">
      <?php while ($r = $resumen->fetch_assoc()):
        $vencidas = (int)$r['vencidas'];
        $a_tiempo = (int)$r['a_tiempo'];
        $pid        = (int)$r['proyecto_id'];
        $activa     = ($filtro_proyecto === $pid && $pid > 0);
      ?>
        <a class="card-proyecto<?= $activa ? ' active' : '' ?>"
           href="/SystemFntsBro/app/controllers/TareasController.php?action=list&view=<?= urlencode($view) ?>&filtro_proyecto=<?= $pid ?>">
          <strong><?= htmlspecialchars($r['proyecto_nombre'] ?? 'Sin nombre', ENT_QUOTES, 'UTF-8') ?></strong>
          <span class="pill"><?= (int)$r['total'] ?> tarea<?= (int)$r['total'] !== 1 ? 's' : '' ?></span>
          <div class="card-proyecto-badges">
            <?php if ($vencidas > 0): ?>
              <span class="cp-badge cp-badge-red"><?= $vencidas ?> vencida<?= $vencidas > 1 ? 's' : '' ?></span>
            <?php endif; ?>
            <?php if ($a_tiempo > 0): ?>
              <span class="cp-badge cp-badge-green"><?= $a_tiempo ?> a tiempo</span>
            <?php endif; ?>
          </div>
        </a>
      <?php endwhile; ?>

      <?php if ($filtro_proyecto > 0): ?>
        <a class="card-proyecto limpiar"
           href="/SystemFntsBro/app/controllers/TareasController.php?action=list&view=<?= urlencode($view) ?>">
          Ver todas
        </a>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<!-- Filtros tablero principal -->
<form method="GET" action="/SystemFntsBro/app/controllers/TareasController.php" class="filter-form">
  <input type="hidden" name="action" value="list">
  <input type="hidden" name="view" value="<?= htmlspecialchars($view, ENT_QUOTES, 'UTF-8') ?>">

  <!-- Semáforo -->
  <select name="filtro_color" id="filtro_color" onchange="this.form.submit()" title="Semáforo">
    <option value="">Semáforo</option>
    <option value="green"  <?= ($_GET['filtro_color'] ?? '') === 'green'  ? 'selected' : '' ?>>A tiempo</option>
    <option value="orange" <?= ($_GET['filtro_color'] ?? '') === 'orange' ? 'selected' : '' ?>>Por vencer</option>
    <option value="red"    <?= ($_GET['filtro_color'] ?? '') === 'red'    ? 'selected' : '' ?>>Vencidas</option>
  </select>

  <!-- Encargado -->
  <select name="filtro_encargado" title="Encargado" onchange="this.form.submit()">
    <option value="">Encargado</option>
    <?php foreach ($usuarios_filtro_arr as $u): ?>
      <option value="<?= (int)$u['id'] ?>" <?= $filtro_encargado === (int)$u['id'] ? 'selected' : '' ?>>
        <?= htmlspecialchars($u['nombre'], ENT_QUOTES, 'UTF-8') ?>
      </option>
    <?php endforeach; ?>
  </select>

  <!-- Proyecto -->
  <select name="filtro_proyecto" title="Proyecto" onchange="this.form.submit()">
    <option value="">Proyecto</option>
    <?php foreach ($proyectos_filtro_arr as $p): ?>
      <option value="<?= (int)$p['id'] ?>" <?= $filtro_proyecto === (int)$p['id'] ? 'selected' : '' ?>>
        <?= htmlspecialchars($p['nombre'], ENT_QUOTES, 'UTF-8') ?>
      </option>
    <?php endforeach; ?>
  </select>

  <!-- Grupo -->
  <select name="filtro_grupo" title="Grupo" onchange="this.form.submit()">
    <option value="">Grupo</option>
    <?php foreach ($grupos_filtro_arr as $g): ?>
      <option value="<?= (int)$g['id'] ?>"
              <?= $filtro_grupo === (int)$g['id'] ? 'selected' : '' ?>>
        <?= htmlspecialchars($g['nombre'], ENT_QUOTES, 'UTF-8') ?>
      </option>
    <?php endforeach; ?>
  </select>

  <!-- Estado (sin Terminado) -->
  <select name="filtro_estado" title="Estado" onchange="this.form.submit()">
    <option value="">Estado</option>
    <?php
      $estados_opciones = ['Pendiente', 'Asignado', 'En curso', 'Listo', 'Pausado'];
      foreach ($estados_opciones as $est):
    ?>
      <option value="<?= $est ?>" <?= $filtro_estado === $est ? 'selected' : '' ?>><?= $est ?></option>
    <?php endforeach; ?>
  </select>

  <!-- Año -->
  <select name="filtro_anio" title="Año" onchange="this.form.submit()">
    <option value="">Año</option>
    <?php for ($y = (int)date('Y'); $y >= 2023; $y--): ?>
      <option value="<?= $y ?>" <?= $filtro_anio === $y ? 'selected' : '' ?>><?= $y ?></option>
    <?php endfor; ?>
  </select>

  <!-- Búsqueda texto -->
  <input type="text" name="q" placeholder="Buscar tarea..."
         value="<?= htmlspecialchars($_GET['q'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
  <button type="submit"><i class="fa fa-magnifying-glass"></i></button>

  <?php
    $hay_filtros = !empty($_GET['filtro_color'])    || !empty($_GET['filtro_encargado'])
                || !empty($_GET['filtro_proyecto']) || !empty($_GET['filtro_grupo'])
                || !empty($_GET['filtro_estado'])   || !empty($_GET['filtro_anio'])
                || !empty($_GET['q']);
  ?>
  <?php if ($hay_filtros): ?>
    <a href="/SystemFntsBro/app/controllers/TareasController.php?action=list&view=<?= urlencode($view) ?>"
       class="btn btn-outline btn-sm" style="white-space:nowrap;">Limpiar filtros</a>
  <?php endif; ?>
</form>

<div class="table-container">
  <table class="table">
    <thead>
      <tr>
        <th>Proyecto</th>
        <th>Descripción</th>
        <th>Grupo</th>
        <th>Encargado</th>
        <th>Inicio</th>
        <th>Término</th>
        <th>Semáforo</th>
        <th>Estado</th>
        <th>Prioridad</th>
        <th>Acciones</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$tareas || $tareas->num_rows === 0): ?>
        <tr><td colspan="10" style="text-align:center; color:#ccc;">No hay tareas registradas</td></tr>
      <?php else: ?>
        <?php while ($t = $tareas->fetch_assoc()): ?>
          <?php
            // =====================================================
            // Semáforo (CONGELADO al cerrar)
            // =====================================================
            $color = 'gray';

            $fechaTermino = $t['fecha_termino'] ?? null;
            if (!empty($fechaTermino)) {

              $fin = new DateTime($fechaTermino);

              $estado = strtolower(trim($t['estado'] ?? ''));
              $estaCerrada = in_array($estado, ['terminado','listo'], true)
                          || !empty($t['cierre_manual_en'])
                          || ((int)($t['cierre_manual'] ?? 0) === 1);

              if ($estaCerrada) {
                $refStr = $t['cierre_manual_en'] ?? ($t['updated_at'] ?? null);
                $ref = $refStr ? new DateTime($refStr) : new DateTime();
              } else {
                $ref = new DateTime();
              }

              if ($ref > $fin) {
                $color = 'red';
              } else {
                $diff = $ref->diff($fin)->days;
                $color = ($diff <= 2) ? 'orange' : 'green';
              }
            }

            // Filtro por color
            if (!empty($_GET['filtro_color']) && $_GET['filtro_color'] !== $color) {
              continue;
            }

            $descripcion = trim($t['descripcion'] ?? '');
            $descripcionCorta = mb_strimwidth($descripcion, 0, 80, '...');
            $mostrarVerMas = (mb_strlen($descripcion) > 80) || (substr_count($descripcion, "\n") > 0);

            // =========================
            // NOTIF NIVEL 1: unread badges
            // =========================
            $tid            = (int)($t['id'] ?? 0);
            $unread         = (int)($unreadCounts[$tid]   ?? 0);
            $unreadAdj      = (int)($unreadAdjuntos[$tid] ?? 0);
          ?>
          <tr>
            <td><?= htmlspecialchars($t['proyecto_nombre'] ?? 'Sin nombre', ENT_QUOTES, 'UTF-8') ?></td>

            <td>
              <div class="desc-container">
                <?php if (!empty($t['instancia_recurrente_id'])): ?>
                  <span title="Tarea recurrente — al terminarla se genera el siguiente ciclo"
                        style="display:inline-flex;align-items:center;gap:4px;background:var(--accent-light);color:var(--accent-dark);border-radius:20px;padding:2px 8px;font-size:10.5px;font-weight:700;margin-bottom:3px;">
                    <i class="fa fa-rotate" style="font-size:9px;"></i> Recurrente
                  </span>
                <?php endif; ?>
                <div class="desc-limitada">
                  <?= nl2br(htmlspecialchars($descripcionCorta, ENT_QUOTES, 'UTF-8')) ?>
                </div>
                <?php if ($mostrarVerMas): ?>
                  <span class="ver-mas"
                        onclick="mostrarModal('<?= htmlspecialchars(addslashes($t['proyecto_nombre'] ?? 'Sin nombre'), ENT_QUOTES, 'UTF-8') ?>',
                                             '<?= htmlspecialchars(addslashes($descripcion), ENT_QUOTES, 'UTF-8') ?>')">
                        Ver más
                  </span>
                <?php endif; ?>
              </div>
            </td>

            <?php
              // Formato de fechas dd/mm/aaaa
              $fInicio  = $t['fecha_inicio']  ? date('d/m/Y', strtotime($t['fecha_inicio']))  : '—';
              $fTermino = $t['fecha_termino'] ? date('d/m/Y', strtotime($t['fecha_termino'])) : '—';

              // Etiqueta semáforo en español
              $semaforoLabel = match($color) {
                'red'    => 'Vencida',
                'orange' => 'Por vencer',
                'green'  => 'A tiempo',
                default  => 'Sin fecha',
              };

              // Clase badge para estado
              $estadoVal  = strtolower(trim($t['estado'] ?? ''));
              $estadoClase = match(true) {
                in_array($estadoVal, ['en curso'])          => 'estado-encurso',
                in_array($estadoVal, ['asignado'])          => 'estado-asignado',
                in_array($estadoVal, ['terminado','listo']) => 'estado-listo',
                in_array($estadoVal, ['pausado'])           => 'estado-pausado',
                default                                     => 'estado-otro',
              };

              // Clase badge prioridad
              $prioridadVal   = strtolower(trim($t['prioridad'] ?? ''));
              $prioridadClase = match($prioridadVal) {
                'importante', 'alta' => 'prio-alta',
                'urgente'            => 'prio-urgente',
                'normal'             => 'prio-normal',
                'baja'               => 'prio-baja',
                default              => 'prio-normal',
              };
            ?>
            <td><?= htmlspecialchars($t['grupo'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars($t['asignado_nombre'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
            <td class="td-fecha"><?= $fInicio ?></td>
            <td class="td-fecha"><?= $fTermino ?></td>

            <td><span class="badge <?= $color ?>"><?= $semaforoLabel ?></span></td>
            <td><span class="estado-badge <?= $estadoClase ?>"><?= htmlspecialchars($t['estado'] ?? '', ENT_QUOTES, 'UTF-8') ?></span></td>
            <td><span class="prio-badge <?= $prioridadClase ?>"><?= htmlspecialchars($t['prioridad'] ?? '', ENT_QUOTES, 'UTF-8') ?></span></td>

            <!-- ACCIONES -->
            <td>
              <div class="actions">

                <!-- Editar -->
                <a href="/SystemFntsBro/app/controllers/TareasController.php?action=edit&id=<?= $tid ?>"
                   class="btn-accion editar" title="Editar tarea">
                  <i class="fa fa-pen"></i>
                </a>

                <!-- Ver detalle + badges -->
                <a href="/SystemFntsBro/app/controllers/TareasController.php?action=detail&tarea_id=<?= $tid ?>"
                   class="btn-accion ver btn-ojo" title="Ver detalle">
                  <i class="fa fa-eye"></i>
                  <?php if ($unread > 0 || $unreadAdj > 0): ?>
                    <span class="badge-unread"><?= $unread + $unreadAdj ?></span>
                  <?php endif; ?>
                </a>

                <!-- Eliminar -->
                <a href="/SystemFntsBro/app/controllers/TareasController.php?action=delete&id=<?= $tid ?>&csrf=<?= csrf_token() ?>"
                   onclick="return confirm('¿Eliminar esta tarea?')"
                   class="btn-accion eliminar" title="Eliminar tarea">
                  <i class="fa fa-trash"></i>
                </a>
              </div>
            </td>
          </tr>
        <?php endwhile; ?>
      <?php endif; ?>
    </tbody>
  </table>
</div>

</div><!-- /page-wrap -->

<!-- Modal descripción -->
<div id="modalDescripcion" class="modal">
  <div class="modal-content">
    <span class="close" onclick="cerrarModal()">&times;</span>
    <h3 id="modalTitulo"></h3>
    <div id="contenidoModal"></div>
  </div>
</div>

<script>
function mostrarModal(proyecto, texto) {
  document.getElementById('modalTitulo').innerText = proyecto;
  document.getElementById('contenidoModal').innerText = texto;
  document.getElementById('modalDescripcion').style.display = 'flex';
}
function cerrarModal() {
  document.getElementById('modalDescripcion').style.display = 'none';
}
window.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') cerrarModal();
});
</script>
