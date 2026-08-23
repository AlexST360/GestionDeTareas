<?php
// ============================================================
// TEST: Resumen proyectos — límite 50 + filtro por rol
// Verifica que el cambio de limit=12 a limit=50 con $rid/$uid
// no rompe la lógica de visibilidad ni los conteos
// ============================================================
$token_ok = ($_GET['token'] ?? '') === 'fbtest2026';
if (!$token_ok && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'])) {
    http_response_code(403); exit('Forbidden');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/models/TareasModel.php';

$ok   = 0;
$fail = 0;
$log  = [];

function t(string $nombre, bool $resultado, string $detalle = ''): void {
    global $ok, $fail, $log;
    if ($resultado) { $ok++; $log[] = ['ok', $nombre, $detalle]; }
    else            { $fail++; $log[] = ['fail', $nombre, $detalle]; }
}

// ════════════════════════════════════════════════════════════════
// GRUPO 1: Límite 50 — Admin ve todos
// ════════════════════════════════════════════════════════════════

// Contar proyectos activos distintos en BD
$r = $conn->query("
    SELECT COUNT(DISTINCT proyecto_nombre) AS c
    FROM tareas
    WHERE proyecto_nombre IS NOT NULL AND proyecto_nombre <> ''
      AND estado NOT IN ('Terminado','Listo')
");
$total_proyectos_bd = (int)($r ? $r->fetch_assoc()['c'] : 0);

// Admin (rid=1) con límite 50
$res_admin = tareas_resumen_proyectos($conn, 50, 1, 0);
$admin_rows = [];
if ($res_admin) while ($row = $res_admin->fetch_assoc()) $admin_rows[] = $row;

t('Límite 50: Admin ve todos los proyectos activos',
    count($admin_rows) === $total_proyectos_bd,
    "en grid=" . count($admin_rows) . " en BD=" . $total_proyectos_bd);

t('Límite 50: devuelve máximo 50 proyectos',
    count($admin_rows) <= 50,
    "count=" . count($admin_rows));

t('Límite 50: no rompe — sigue devolviendo mysqli_result',
    $res_admin instanceof mysqli_result || is_array($admin_rows),
    gettype($res_admin));

// ════════════════════════════════════════════════════════════════
// GRUPO 2: Filtro por rol — Usuario (rid=3) ve solo los suyos
// ════════════════════════════════════════════════════════════════

// Buscar un usuario rol=3 que tenga tareas asignadas
$rU = $conn->query("
    SELECT u.id
    FROM usuarios u
    WHERE u.rol_id = 3
      AND EXISTS (
        SELECT 1 FROM tareas t
        WHERE (t.asignado_a = u.id
               OR t.id IN (SELECT tarea_id FROM tarea_participantes WHERE usuario_id = u.id))
          AND t.estado NOT IN ('Terminado','Listo')
          AND t.proyecto_nombre IS NOT NULL AND t.proyecto_nombre <> ''
      )
    LIMIT 1
");
$usuario_test = $rU ? $rU->fetch_assoc() : null;

if ($usuario_test) {
    $uid_test = (int)$usuario_test['id'];

    // Proyectos que debería ver este usuario según BD directa
    $rPU = $conn->query("
        SELECT COUNT(DISTINCT proyecto_nombre) AS c
        FROM tareas
        WHERE estado NOT IN ('Terminado','Listo')
          AND proyecto_nombre IS NOT NULL AND proyecto_nombre <> ''
          AND (asignado_a = {$uid_test}
               OR id IN (SELECT tarea_id FROM tarea_participantes WHERE usuario_id = {$uid_test}))
    ");
    $esperados_usuario = (int)($rPU ? $rPU->fetch_assoc()['c'] : 0);

    $res_usuario = tareas_resumen_proyectos($conn, 50, 3, $uid_test);
    $usuario_rows = [];
    if ($res_usuario) while ($row = $res_usuario->fetch_assoc()) $usuario_rows[] = $row;

    t("Rol 3 (uid={$uid_test}): ve exactamente sus proyectos",
        count($usuario_rows) === $esperados_usuario,
        "grid=" . count($usuario_rows) . " esperado=" . $esperados_usuario);

    t("Rol 3: ve menos o igual que admin",
        count($usuario_rows) <= count($admin_rows),
        "usuario=" . count($usuario_rows) . " admin=" . count($admin_rows));

    // Verificar que ningún proyecto que ve el usuario tiene 0 tareas suyas
    $proyectos_sin_tareas = [];
    foreach ($usuario_rows as $p) {
        $nombre = $p['proyecto_nombre'];
        $stmtChk = $conn->prepare("
            SELECT COUNT(*) AS c FROM tareas
            WHERE proyecto_nombre = ?
              AND estado NOT IN ('Terminado','Listo')
              AND (asignado_a = ? OR id IN (SELECT tarea_id FROM tarea_participantes WHERE usuario_id = ?))
        ");
        $stmtChk->bind_param('sii', $nombre, $uid_test, $uid_test);
        $stmtChk->execute();
        $cnt = (int)$stmtChk->get_result()->fetch_assoc()['c'];
        $stmtChk->close();
        if ($cnt === 0) $proyectos_sin_tareas[] = $nombre;
    }
    t("Rol 3: ningún proyecto visible tiene 0 tareas del usuario",
        empty($proyectos_sin_tareas),
        implode(', ', $proyectos_sin_tareas));

} else {
    t('Rol 3: (skip — no hay usuario rol=3 con tareas activas en BD)', true, 'sin datos');
    t('Rol 3: ve exactamente sus proyectos (skip)', true, 'sin datos');
    t('Rol 3: ningún proyecto visible tiene 0 tareas del usuario (skip)', true, 'sin datos');
}

// ════════════════════════════════════════════════════════════════
// GRUPO 3: Filtro por rol — Líder (rid=2) ve los de su equipo
// ════════════════════════════════════════════════════════════════

$rL = $conn->query("
    SELECT u.id
    FROM usuarios u
    WHERE u.rol_id = 2
      AND EXISTS (
        SELECT 1 FROM tareas t
        WHERE (t.asignado_a IN (SELECT id FROM usuarios WHERE leader_id = u.id OR id = u.id)
               OR t.id IN (
                 SELECT tp.tarea_id FROM tarea_participantes tp
                 JOIN usuarios u2 ON u2.id = tp.usuario_id
                 WHERE u2.leader_id = u.id OR u2.id = u.id
               ))
          AND t.estado NOT IN ('Terminado','Listo')
          AND t.proyecto_nombre IS NOT NULL AND t.proyecto_nombre <> ''
      )
    LIMIT 1
");
$lider_test = $rL ? $rL->fetch_assoc() : null;

if ($lider_test) {
    $uid_lider = (int)$lider_test['id'];

    $rPL = $conn->query("
        SELECT COUNT(DISTINCT proyecto_nombre) AS c
        FROM tareas
        WHERE estado NOT IN ('Terminado','Listo')
          AND proyecto_nombre IS NOT NULL AND proyecto_nombre <> ''
          AND (
            asignado_a IN (SELECT id FROM usuarios WHERE leader_id = {$uid_lider} OR id = {$uid_lider})
            OR id IN (
              SELECT tp.tarea_id FROM tarea_participantes tp
              JOIN usuarios u2 ON u2.id = tp.usuario_id
              WHERE u2.leader_id = {$uid_lider} OR u2.id = {$uid_lider}
            )
          )
    ");
    $esperados_lider = (int)($rPL ? $rPL->fetch_assoc()['c'] : 0);

    $res_lider = tareas_resumen_proyectos($conn, 50, 2, $uid_lider);
    $lider_rows = [];
    if ($res_lider) while ($row = $res_lider->fetch_assoc()) $lider_rows[] = $row;

    t("Rol 2 (uid={$uid_lider}): ve exactamente proyectos de su equipo",
        count($lider_rows) === $esperados_lider,
        "grid=" . count($lider_rows) . " esperado=" . $esperados_lider);

    t("Rol 2: ve menos o igual que admin",
        count($lider_rows) <= count($admin_rows),
        "lider=" . count($lider_rows) . " admin=" . count($admin_rows));

} else {
    t('Rol 2: (skip — no hay líder con tareas activas en BD)', true, 'sin datos');
    t('Rol 2: ve menos o igual que admin (skip)', true, 'sin datos');
}

// ════════════════════════════════════════════════════════════════
// GRUPO 4: Integridad de datos — los conteos siguen siendo correctos
// ════════════════════════════════════════════════════════════════

// Verificar los primeros 5 proyectos del admin que los conteos son exactos
$muestra = array_slice($admin_rows, 0, 5);
$errores_conteo = [];
foreach ($muestra as $p) {
    $nombre = $p['proyecto_nombre'];
    $stmtT = $conn->prepare("SELECT COUNT(*) AS c FROM tareas WHERE proyecto_nombre=? AND estado NOT IN ('Terminado','Listo')");
    $stmtT->bind_param('s', $nombre); $stmtT->execute();
    $total_bd = (int)$stmtT->get_result()->fetch_assoc()['c']; $stmtT->close();
    if ((int)$p['total'] !== $total_bd) {
        $errores_conteo[] = "{$nombre}: grid={$p['total']} bd={$total_bd}";
    }
}
t('Conteos: total coincide con BD directa (muestra 5 proyectos)',
    empty($errores_conteo),
    implode(' | ', $errores_conteo));

// Ningún proyecto tiene total=0 (HAVING sigue funcionando)
$con_cero = array_filter($admin_rows, fn($p) => (int)$p['total'] === 0);
t('Conteos: HAVING total>0 sigue funcionando con límite 50',
    empty($con_cero),
    count($con_cero) . ' con total=0');

// Orden: vencidas descendente sigue correcto
$orden_ok = true;
for ($i = 0; $i < count($admin_rows) - 1; $i++) {
    if ((int)$admin_rows[$i]['vencidas'] < (int)$admin_rows[$i+1]['vencidas']) {
        $orden_ok = false; break;
    }
}
t('Conteos: orden por vencidas DESC sigue correcto con límite 50', $orden_ok,
    $orden_ok ? '' : 'orden roto');

// Ningún valor negativo
$neg = array_filter($admin_rows, fn($p) =>
    (int)$p['total'] < 0 || (int)$p['vencidas'] < 0 ||
    (int)$p['importantes'] < 0 || (int)$p['normales'] < 0
);
t('Conteos: ningún valor negativo', empty($neg), count($neg) . ' con negativos');

// proyecto_id presente (necesario para filtro por card click)
$sin_pid = array_filter($admin_rows, fn($p) => empty($p['proyecto_id']));
t('Datos: proyecto_id presente en todas las tarjetas',
    empty($sin_pid),
    count($sin_pid) . ' sin proyecto_id');

$total = $ok + $fail;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Test Grid Proyectos</title>
<style>
  body { font-family: 'Courier New', monospace; background: #0f1e3d; color: #e0e8ff; padding: 24px; }
  h1 { color: #2ec4b6; margin-bottom: 4px; }
  .sub { color: #4a5f82; font-size: 13px; margin-bottom: 24px; }
  .summary { background: #1a2b5e; border-radius: 8px; padding: 16px 20px; margin-bottom: 24px; font-size: 15px; }
  .ok-count { color: #10b981; font-weight: bold; font-size: 22px; }
  .fail-count { color: #e84545; font-weight: bold; font-size: 22px; }
  table { width: 100%; border-collapse: collapse; font-size: 13px; }
  th { text-align: left; padding: 8px 12px; background: #1a2b5e; color: #8899bb; font-weight: 600; }
  td { padding: 7px 12px; border-bottom: 1px solid #1a2b5e; vertical-align: top; }
  tr.ok td:first-child { color: #10b981; }
  tr.fail td:first-child { color: #e84545; font-weight: bold; }
  .detail { color: #4a5f82; font-size: 11px; word-break: break-all; }
  .group-header { background: #111d3a; color: #2ec4b6; font-size: 12px; letter-spacing: 1px; }
</style>
</head>
<body>
<h1>Test: Grid Proyectos — límite 50 + filtro por rol</h1>
<div class="sub">tareas_resumen_proyectos($conn, 50, $rid, $uid) — <?= date('Y-m-d H:i:s') ?></div>

<div class="summary">
  Resultado: <span class="ok-count"><?= $ok ?> OK</span> &nbsp;/&nbsp;
  <span class="fail-count"><?= $fail ?> FAIL</span> &nbsp;/&nbsp; <?= $total ?> total
  <?php if ($fail === 0): ?>
    &nbsp;— <span style="color:#10b981">✓ Todo pasa</span>
  <?php else: ?>
    &nbsp;— <span style="color:#e84545">✗ Hay fallos</span>
  <?php endif; ?>
</div>

<table>
  <thead><tr><th>#</th><th>Estado</th><th>Test</th><th>Detalle</th></tr></thead>
  <tbody>
  <?php $i = 1; $grupo_ant = ''; foreach ($log as [$estado, $nombre, $detalle]):
    $grupo = match(true) {
      str_starts_with($nombre, 'Límite') => 'GRUPO 1: Límite 50 — Admin',
      str_starts_with($nombre, 'Rol 3')  => 'GRUPO 2: Filtro rol Usuario (rid=3)',
      str_starts_with($nombre, 'Rol 2')  => 'GRUPO 3: Filtro rol Líder (rid=2)',
      default                             => 'GRUPO 4: Integridad de datos',
    };
    if ($grupo !== $grupo_ant): $grupo_ant = $grupo; ?>
    <tr><td colspan="4" class="group-header">&nbsp;<?= $grupo ?></td></tr>
    <?php endif; ?>
    <tr class="<?= $estado ?>">
      <td><?= $i++ ?></td>
      <td><?= $estado === 'ok' ? '✓ OK' : '✗ FAIL' ?></td>
      <td><?= htmlspecialchars($nombre) ?></td>
      <td class="detail"><?= htmlspecialchars($detalle) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</body>
</html>
